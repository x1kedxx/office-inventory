<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config.php';

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function readJson(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);

    if (!is_array($data)) {
        respond(['error' => 'Некорректный формат запроса.'], 400);
    }

    return $data;
}

function currentStock(PDO $pdo, int $productId): int
{
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(
            CASE
                WHEN movement_type = 'in' THEN quantity
                WHEN movement_type = 'out' THEN -quantity
                ELSE 0
            END
        ), 0)
        FROM movements
        WHERE product_id = :product_id"
    );

    $stmt->execute(['product_id' => $productId]);
    return (int)$stmt->fetchColumn();
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

try {
    if ($method === 'GET' && $action === 'init') {
        $categories = $pdo->query(
            'SELECT id, name FROM categories ORDER BY name'
        )->fetchAll();

        $employees = $pdo->query(
            'SELECT id, full_name, department
             FROM employees
             ORDER BY full_name'
        )->fetchAll();

        $suppliers = $pdo->query(
            'SELECT id, name
             FROM suppliers
             ORDER BY name'
        )->fetchAll();

        $products = $pdo->query(
            "SELECT
                p.id,
                p.name,
                p.category_id,
                c.name AS category_name,
                p.unit,
                p.minimum_stock,
                COALESCE(SUM(
                    CASE
                        WHEN m.movement_type = 'in' THEN m.quantity
                        WHEN m.movement_type = 'out' THEN -m.quantity
                        ELSE 0
                    END
                ), 0) AS current_stock
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN movements m ON m.product_id = p.id
            WHERE p.active = 1
            GROUP BY
                p.id, p.name, p.category_id, c.name,
                p.unit, p.minimum_stock
            ORDER BY p.name"
        )->fetchAll();

        $movements = $pdo->query(
            "SELECT
                m.id,
                m.movement_type,
                m.quantity,
                m.movement_date,
                m.note,
                p.name AS product_name,
                s.name AS supplier_name,
                e.full_name AS employee_name
            FROM movements m
            JOIN products p ON p.id = m.product_id
            LEFT JOIN suppliers s ON s.id = m.supplier_id
            LEFT JOIN employees e ON e.id = m.employee_id
            ORDER BY m.movement_date DESC, m.id DESC
            LIMIT 100"
        )->fetchAll();

        respond([
            'categories' => $categories,
            'employees' => $employees,
            'suppliers' => $suppliers,
            'products' => $products,
            'movements' => $movements,
        ]);
    }

    if ($method !== 'POST') {
        respond(['error' => 'Метод запроса не поддерживается.'], 405);
    }

    $input = readJson();
    $action = $input['action'] ?? '';

    if ($action === 'create_product') {
        $name = trim((string)($input['name'] ?? ''));
        $unit = trim((string)($input['unit'] ?? ''));
        $categoryId = filter_var(
            $input['category_id'] ?? null,
            FILTER_VALIDATE_INT
        );
        $minimum = filter_var(
            $input['minimum_stock'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($name === '' || $unit === '' || !$categoryId || $minimum === false || $minimum < 0) {
            respond(['error' => 'Проверьте заполнение полей товара.'], 400);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO products (name, category_id, unit, minimum_stock)
             VALUES (:name, :category_id, :unit, :minimum_stock)'
        );

        $stmt->execute([
            'name' => $name,
            'category_id' => $categoryId,
            'unit' => $unit,
            'minimum_stock' => $minimum,
        ]);

        respond(['message' => 'Товар добавлен.']);
    }

    if ($action === 'create_movement') {
        $type = (string)($input['movement_type'] ?? '');
        $productId = filter_var(
            $input['product_id'] ?? null,
            FILTER_VALIDATE_INT
        );
        $quantity = filter_var(
            $input['quantity'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!in_array($type, ['in', 'out'], true) ||
            !$productId ||
            $quantity === false ||
            $quantity <= 0) {
            respond(['error' => 'Проверьте тип операции, товар и количество.'], 400);
        }

        $supplierId = null;
        $employeeId = null;

        if ($type === 'in') {
            $supplierId = filter_var(
                $input['supplier_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$supplierId) {
                respond(['error' => 'Выберите поставщика.'], 400);
            }
        } else {
            $employeeId = filter_var(
                $input['employee_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$employeeId) {
                respond(['error' => 'Выберите сотрудника-получателя.'], 400);
            }
        }

        $note = trim((string)($input['note'] ?? ''));

        $pdo->beginTransaction();

        // Блокируем запись товара на время проверки и регистрации операции.
        // Это уменьшает риск одновременной выдачи одного и того же остатка.
        $lock = $pdo->prepare(
            'SELECT id FROM products WHERE id = :id AND active = 1 FOR UPDATE'
        );
        $lock->execute(['id' => $productId]);

        if (!$lock->fetch()) {
            $pdo->rollBack();
            respond(['error' => 'Товар не найден или отключён.'], 404);
        }

        if ($type === 'out') {
            $balance = currentStock($pdo, $productId);

            if ($quantity > $balance) {
                $pdo->rollBack();
                respond([
                    'error' => "Недостаточно товара. Доступно: {$balance}."
                ], 400);
            }
        }

        $insert = $pdo->prepare(
            'INSERT INTO movements
                (product_id, movement_type, quantity, supplier_id, employee_id, note)
             VALUES
                (:product_id, :movement_type, :quantity, :supplier_id, :employee_id, :note)'
        );

        $insert->execute([
            'product_id' => $productId,
            'movement_type' => $type,
            'quantity' => $quantity,
            'supplier_id' => $supplierId,
            'employee_id' => $employeeId,
            'note' => $note !== '' ? $note : null,
        ]);

        $pdo->commit();

        respond(['message' => 'Операция зарегистрирована.']);
    }

    respond(['error' => 'Неизвестная операция.'], 400);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Технические подробности ошибки не отправляются в браузер.
    error_log($e->getMessage());
    respond(['error' => 'Ошибка базы данных. Проверьте введённые данные.'], 500);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());
    respond(['error' => 'Внутренняя ошибка приложения.'], 500);
}