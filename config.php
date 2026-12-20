<?php
declare(strict_types=1);

$host = '127.0.0.1';
$dbname = 'office_stationery';
$username = 'root';
$password = ''; // Для локального XAMPP часто пустой пароль.
                // Если у вас другой пароль — укажите его здесь.

$dsn = "mysql:host={$host};dbname={$dbname};charset=utf8mb4";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        ['error' => 'Не удалось подключиться к базе данных. Проверьте config.php и MySQL.'],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}