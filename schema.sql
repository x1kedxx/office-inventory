CREATE DATABASE IF NOT EXISTS office_stationery
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE office_stationery;

CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    unit VARCHAR(30) NOT NULL,
    minimum_stock INT UNSIGNED NOT NULL DEFAULT 0,
    active BOOLEAN NOT NULL DEFAULT TRUE,

    UNIQUE KEY uq_product_category_name (category_id, name),

    CONSTRAINT fk_products_categories
        FOREIGN KEY (category_id)
        REFERENCES categories(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS employees (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    department VARCHAR(100)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS suppliers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    phone VARCHAR(40)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS movements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    movement_type ENUM('in', 'out') NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    movement_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    supplier_id INT UNSIGNED NULL,
    employee_id INT UNSIGNED NULL,
    note VARCHAR(255) NULL,

    INDEX idx_movements_product_date (product_id, movement_date),

    CONSTRAINT fk_movements_products
        FOREIGN KEY (product_id)
        REFERENCES products(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT fk_movements_suppliers
        FOREIGN KEY (supplier_id)
        REFERENCES suppliers(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT fk_movements_employees
        FOREIGN KEY (employee_id)
        REFERENCES employees(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT chk_movement_quantity
        CHECK (quantity > 0),

    CONSTRAINT chk_movement_party
        CHECK (
            (movement_type = 'in'
             AND supplier_id IS NOT NULL
             AND employee_id IS NULL)
            OR
            (movement_type = 'out'
             AND employee_id IS NOT NULL
             AND supplier_id IS NULL)
        )
) ENGINE=InnoDB;

INSERT IGNORE INTO categories (name) VALUES
    ('Бумага'),
    ('Письменные принадлежности'),
    ('Папки и файлы'),
    ('Прочее');

INSERT IGNORE INTO employees (full_name, department) VALUES
    ('Иванов Иван Иванович', 'Администрация'),
    ('Петрова Анна Сергеевна', 'Бухгалтерия');

INSERT IGNORE INTO suppliers (name, phone) VALUES
    ('Тестовый поставщик', '');