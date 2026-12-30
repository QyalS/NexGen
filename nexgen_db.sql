CREATE DATABASE IF NOT EXISTS nexgen_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE nexgen_db;

CREATE TABLE IF NOT EXISTS users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  staff_code VARCHAR(20) UNIQUE NULL,
  full_name VARCHAR(100) NOT NULL,
  email_phone VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('customer','staff','admin') NOT NULL DEFAULT 'customer',
  avatar_id TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;


CREATE TABLE IF NOT EXISTS password_reset_otps (
  otp_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  channel ENUM('email','sms') NOT NULL,
  otp_hash VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
  INDEX idx_password_reset_user_channel (user_id, channel, created_at),
  INDEX idx_password_reset_expiry (expires_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categories (
  category_id INT AUTO_INCREMENT PRIMARY KEY,
  category_name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS menu_items (
  item_id INT AUTO_INCREMENT PRIMARY KEY,
  category_id INT NOT NULL,
  item_name VARCHAR(120) NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  stock_quantity INT UNSIGNED NOT NULL DEFAULT 0,
  is_available TINYINT(1) NOT NULL DEFAULT 1,
  is_hidden TINYINT(1) NOT NULL DEFAULT 0,
  image_path VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_menu_category FOREIGN KEY (category_id) REFERENCES categories(category_id),
  CONSTRAINT chk_menu_price CHECK (price >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
  order_id INT AUTO_INCREMENT PRIMARY KEY,
  order_number VARCHAR(30) NOT NULL UNIQUE,
  customer_id INT NOT NULL,
  order_status ENUM('Preparing','Ready','Completed','Cancelled') NOT NULL DEFAULT 'Preparing',
  payment_method ENUM('Cash','Cards','QR') NOT NULL DEFAULT 'Cash',
  pickup_option ENUM('Standard','Priority','Schedule') NOT NULL DEFAULT 'Standard',
  order_note TEXT NULL,
  total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  ordered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES users(user_id),
  INDEX idx_orders_customer (customer_id),
  INDEX idx_orders_status (order_status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
  order_item_id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  item_id INT NULL,
  item_name VARCHAR(120) NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  quantity INT NOT NULL,
  line_total DECIMAL(10,2) NOT NULL,
  CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
  CONSTRAINT fk_order_items_menu FOREIGN KEY (item_id) REFERENCES menu_items(item_id) ON DELETE SET NULL,
  CONSTRAINT chk_order_quantity CHECK (quantity > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS feedback (
  feedback_id INT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL,
  order_id INT NULL,
  comment TEXT NULL,
  submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_feedback_customer FOREIGN KEY (customer_id) REFERENCES users(user_id),
  CONSTRAINT fk_feedback_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS feedback_ratings (
  rating_id INT AUTO_INCREMENT PRIMARY KEY,
  feedback_id INT NOT NULL,
  question_no TINYINT NOT NULL,
  rating TINYINT NOT NULL,
  CONSTRAINT fk_ratings_feedback FOREIGN KEY (feedback_id) REFERENCES feedback(feedback_id) ON DELETE CASCADE,
  CONSTRAINT uq_feedback_question UNIQUE (feedback_id, question_no),
  CONSTRAINT chk_question_no CHECK (question_no BETWEEN 1 AND 5),
  CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;

INSERT IGNORE INTO categories (category_name) VALUES
('Food'),('Beverage'),('Special'),('Add on');

INSERT INTO menu_items (category_id,item_name,price,stock_quantity,is_available,is_hidden)
SELECT c.category_id, m.item_name, m.price, 999, 1, 0
FROM categories c
JOIN (
 SELECT 'Food' category_name,'Nasi Lemak' item_name,3.50 price UNION ALL
 SELECT 'Food','Ayam Masak Merah',4.50 UNION ALL
 SELECT 'Food','Ayam Goreng',3.00 UNION ALL
 SELECT 'Food','Kari Ayam',4.00 UNION ALL
 SELECT 'Beverage','Teh O Ais',1.50 UNION ALL
 SELECT 'Beverage','Kopi Ais',2.00 UNION ALL
 SELECT 'Beverage','Sirap Limau',1.80 UNION ALL
 SELECT 'Beverage','Air Mineral',1.00 UNION ALL
 SELECT 'Special','Set Nasi Ayam Special',6.50 UNION ALL
 SELECT 'Special','Mee Goreng Mamak',5.00 UNION ALL
 SELECT 'Add on','Telur Mata',1.20 UNION ALL
 SELECT 'Add on','Sambal Extra',1.00
) m ON m.category_name = c.category_name
WHERE NOT EXISTS (SELECT 1 FROM menu_items x WHERE x.item_name=m.item_name);
