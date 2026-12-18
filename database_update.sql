USE christmas_stall;

-- Keep existing orders, but standardize any old Guest labels to Employee.
UPDATE orders SET customer_type = 'Employee' WHERE customer_type <> 'Employee';
ALTER TABLE orders MODIFY customer_type ENUM('Employee') NOT NULL DEFAULT 'Employee';

-- Add the public team profiles used by the POS page and admin team editor.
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

-- Discount wheel eligibility and editable rewards.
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

ALTER TABLE discount_wheel_prizes
  ADD COLUMN IF NOT EXISTS reward_type ENUM('discount','free_product','none') NOT NULL DEFAULT 'discount' AFTER label,
  ADD COLUMN IF NOT EXISTS free_product_id INT UNSIGNED NULL AFTER discount_percent,
  ADD COLUMN IF NOT EXISTS free_product_quantity INT UNSIGNED NOT NULL DEFAULT 1 AFTER free_product_id;

ALTER TABLE order_items ADD COLUMN IF NOT EXISTS is_free TINYINT(1) NOT NULL DEFAULT 0 AFTER subtotal;

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS subtotal_amount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER customer_type,
  ADD COLUMN IF NOT EXISTS discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER subtotal_amount,
  ADD COLUMN IF NOT EXISTS discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER discount_percent,
  ADD COLUMN IF NOT EXISTS discount_label VARCHAR(60) NOT NULL DEFAULT '' AFTER discount_amount;

UPDATE orders SET subtotal_amount = total_amount WHERE subtotal_amount = 0 AND discount_amount = 0;
INSERT INTO discount_wheel_settings (id, is_enabled, qualifying_unit, qualifying_quantity, minimum_order_amount)
VALUES (1, 1, 'Plate', 2, 0)
ON DUPLICATE KEY UPDATE id = VALUES(id);

INSERT INTO discount_wheel_prizes (label, discount_percent, color, weight, display_order)
SELECT defaults.label, defaults.discount_percent, defaults.color, defaults.weight, defaults.display_order
FROM (
  SELECT '2% off' AS label, 2.00 AS discount_percent, '#1D7651' AS color, 40 AS weight, 1 AS display_order
  UNION ALL SELECT '5% off', 5.00, '#CB9E39', 25, 2
  UNION ALL SELECT '10% off', 10.00, '#C45752', 10, 3
  UNION ALL SELECT 'Try again next time', 0.00, '#4C7291', 25, 4
) AS defaults
WHERE NOT EXISTS (SELECT 1 FROM discount_wheel_prizes LIMIT 1);

-- Replace the existing drink name while preserving its price and unit.
UPDATE products
SET name = 'Masala Chass'
WHERE name = 'Nimbu Soda';

-- Spin reuse table for tracking wheel spins and prizes.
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
