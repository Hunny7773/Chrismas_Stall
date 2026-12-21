CREATE DATABASE IF NOT EXISTS christmas_stall CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE christmas_stall;

CREATE TABLE IF NOT EXISTS admin (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  unit VARCHAR(30) NOT NULL DEFAULT 'Piece',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_products_active (is_active),
  UNIQUE KEY uq_products_name_unit (name, unit)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  setting_key VARCHAR(80) NOT NULL UNIQUE,
  setting_value TEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_number VARCHAR(30) NOT NULL UNIQUE,
  request_token VARCHAR(64) NOT NULL UNIQUE,
  customer_name VARCHAR(100) NOT NULL DEFAULT 'Walk-in',
  customer_type ENUM('Employee') NOT NULL DEFAULT 'Employee',
  subtotal_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount_label VARCHAR(60) NOT NULL DEFAULT '',
  total_amount DECIMAL(10,2) NOT NULL,
  payment_method ENUM('Cash','UPI') NOT NULL,
  payment_status ENUM('Paid','Pending','Cancelled') NOT NULL DEFAULT 'Paid',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_orders_created (created_at),
  INDEX idx_orders_status_method (payment_status, payment_method)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  product_name VARCHAR(120) NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  is_free TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_order_items_product FOREIGN KEY (product_id) REFERENCES products(id),
  INDEX idx_order_items_product (product_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS team_members (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  role VARCHAR(100) NOT NULL DEFAULT '',
  bio TEXT NOT NULL,
  photo VARCHAR(255) NOT NULL DEFAULT '',
  display_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_team_visible_order (is_active, display_order, name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS discount_wheel_settings (
  id TINYINT UNSIGNED PRIMARY KEY,
  is_enabled TINYINT(1) NOT NULL DEFAULT 0,
  qualifying_unit VARCHAR(30) NOT NULL DEFAULT 'Plate',
  qualifying_quantity INT UNSIGNED NOT NULL DEFAULT 2,
  minimum_order_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS discount_wheel_prizes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(60) NOT NULL,
  reward_type ENUM('discount','free_product','none') NOT NULL DEFAULT 'discount',
  discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
  free_product_id INT UNSIGNED NULL,
  free_product_quantity INT UNSIGNED NOT NULL DEFAULT 1,
  color CHAR(7) NOT NULL DEFAULT '#2F855A',
  weight INT UNSIGNED NOT NULL DEFAULT 1,
  display_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_wheel_prizes_active_order (is_active, display_order, id),
  CONSTRAINT fk_wheel_prize_product FOREIGN KEY (free_product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wheel_spins (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_token CHAR(64) NOT NULL UNIQUE,
  customer_name VARCHAR(100) NOT NULL,
  prize_id INT UNSIGNED NULL,
  prize_label VARCHAR(60) NOT NULL,
  cart_hash CHAR(64) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_wheel_spins_prize FOREIGN KEY (prize_id) REFERENCES discount_wheel_prizes(id) ON DELETE SET NULL,
  INDEX idx_wheel_spins_order (order_token)
) ENGINE=InnoDB;

INSERT INTO products (name, price, unit, is_active) VALUES
  ('Bhajiya', 50.00, 'Plate', 1),
  ('Masala Chass', 20.00, 'Glass', 1)
ON DUPLICATE KEY UPDATE
  price = VALUES(price),
  unit = VALUES(unit),
  is_active = VALUES(is_active);
INSERT INTO settings (setting_key, setting_value) VALUES
  ('stall_name', 'Girnari Bhajiya'),
  ('upi_qr_image', '')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

INSERT INTO discount_wheel_settings (id, is_enabled, qualifying_unit, qualifying_quantity, minimum_order_amount)
VALUES (1, 1, 'Plate', 2, 0)
ON DUPLICATE KEY UPDATE id = VALUES(id);
INSERT INTO discount_wheel_prizes (label, discount_percent, color, weight, display_order)
SELECT '2% off', 2, '#1D7651', 40, 1 WHERE NOT EXISTS (SELECT 1 FROM discount_wheel_prizes WHERE label = '2% off');
INSERT INTO discount_wheel_prizes (label, discount_percent, color, weight, display_order)
SELECT '5% off', 5, '#CB9E39', 25, 2 WHERE NOT EXISTS (SELECT 1 FROM discount_wheel_prizes WHERE label = '5% off');
INSERT INTO discount_wheel_prizes (label, discount_percent, color, weight, display_order)
SELECT '10% off', 10, '#C45752', 10, 3 WHERE NOT EXISTS (SELECT 1 FROM discount_wheel_prizes WHERE label = '10% off');
INSERT INTO discount_wheel_prizes (label, discount_percent, color, weight, display_order)
SELECT 'Try again next time', 0, '#4C7291', 25, 4 WHERE NOT EXISTS (SELECT 1 FROM discount_wheel_prizes WHERE label = 'Try again next time');
