-- KrafBorneo, Sarawak Craft Online Store
-- WARNING: Fresh installations only. Running this file deletes existing store tables.
-- MySQL 8.0.16+ | Run this script in phpMyAdmin or MySQL Workbench.
-- IMPORTANT: Change the database name if your group uses a different name.

-- CREATE DATABASE IF NOT EXISTS krafborneo
-- CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- USE krafborneo;
USE `4809792_krafborneo`;

-- Drop tables in child-to-parent order when rebuilding the database.
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS cart_items;
DROP TABLE IF EXISTS carts;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. USERS: members and administrators are distinguished by role.
CREATE TABLE users (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    phone VARCHAR(13) NOT NULL,
    delivery_address VARCHAR(200) NOT NULL,
    postcode CHAR(5) NOT NULL,
    city VARCHAR(80) NOT NULL,
    state VARCHAR(50) NOT NULL,
    role ENUM('member', 'admin') NOT NULL DEFAULT 'member',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. CATEGORIES
CREATE TABLE categories (
    category_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT NULL
) ENGINE=InnoDB;

-- 3. PRODUCTS
CREATE TABLE products (
    product_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    product_name VARCHAR(100) NOT NULL,
    description VARCHAR(1000) NOT NULL,
    price DECIMAL(8,2) NOT NULL,
    stock INT UNSIGNED NOT NULL DEFAULT 0,
    image VARCHAR(255) NOT NULL,
    availability BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_product_name_category UNIQUE (category_id, product_name),
    CONSTRAINT chk_product_price CHECK (price > 0 AND price <= 99999.99),
    CONSTRAINT chk_product_stock CHECK (stock <= 9999),
    CONSTRAINT fk_products_category
        FOREIGN KEY (category_id) REFERENCES categories(category_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_products_category (category_id),
    INDEX idx_products_price (price),
    INDEX idx_products_availability (availability)
) ENGINE=InnoDB;

-- 4. CARTS
-- user_id is NULL for a guest cart; session_id identifies the guest session.
CREATE TABLE carts (
    cart_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    session_id VARCHAR(128) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_carts_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_carts_user (user_id),
    INDEX idx_carts_session (session_id)
) ENGINE=InnoDB;

-- 5. CART ITEMS
CREATE TABLE cart_items (
    cart_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cart_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    CONSTRAINT uq_cart_product UNIQUE (cart_id, product_id),
    CONSTRAINT chk_cart_item_quantity CHECK (quantity >= 1),
    CONSTRAINT fk_cart_items_cart
        FOREIGN KEY (cart_id) REFERENCES carts(cart_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_cart_items_product
        FOREIGN KEY (product_id) REFERENCES products(product_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_cart_items_product (product_id)
) ENGINE=InnoDB;

-- 6. ORDERS
CREATE TABLE orders (
    order_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    order_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status ENUM(
        'Pending Payment', 'Confirmed', 'Processing',
        'Completed', 'Cancelled', 'Failed'
    ) NOT NULL DEFAULT 'Pending Payment',
    delivery_address VARCHAR(200) NOT NULL,
    postcode CHAR(5) NOT NULL,
    city VARCHAR(80) NOT NULL,
    state VARCHAR(50) NOT NULL,
    CONSTRAINT chk_order_total CHECK (total_amount >= 0),
    CONSTRAINT fk_orders_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_orders_user_date (user_id, order_date),
    INDEX idx_orders_status (status),
    INDEX idx_orders_date (order_date)
) ENGINE=InnoDB;

-- 7. ORDER ITEMS
-- unit_price preserves the product price at the time of purchase.
CREATE TABLE order_items (
    order_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_price DECIMAL(8,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    CONSTRAINT chk_order_item_quantity CHECK (quantity >= 1),
    CONSTRAINT chk_order_item_price CHECK (unit_price > 0),
    CONSTRAINT chk_order_item_subtotal CHECK (subtotal >= 0),
    CONSTRAINT fk_order_items_order
        FOREIGN KEY (order_id) REFERENCES orders(order_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_order_items_product
        FOREIGN KEY (product_id) REFERENCES products(product_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_order_items_product (product_id)
) ENGINE=InnoDB;

-- 8. PAYMENTS: one order can have more than one payment attempt.
CREATE TABLE payments (
    payment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method VARCHAR(50) NOT NULL,
    payment_status ENUM('Pending', 'Successful', 'Failed', 'Refunded')
        NOT NULL DEFAULT 'Pending',
    payment_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    transaction_reference VARCHAR(100) NULL UNIQUE,
    CONSTRAINT chk_payment_amount CHECK (amount > 0),
    CONSTRAINT fk_payments_order
        FOREIGN KEY (order_id) REFERENCES orders(order_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_payments_order (order_id),
    INDEX idx_payments_status (payment_status)
) ENGINE=InnoDB;

-- 9. AUDIT LOGS: admin_id references users.user_id.
-- Application code must verify that this user has role='admin'.
CREATE TABLE audit_logs (
    log_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    action VARCHAR(100) NOT NULL,
    details TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_logs_admin
        FOREIGN KEY (admin_id) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_audit_logs_admin_date (admin_id, created_at)
) ENGINE=InnoDB;

-- SAMPLE DATA: 4 categories and 20 Sarawak craft products.
INSERT INTO categories (category_name, description) VALUES
('Pua Kumbu', 'Traditional Iban woven textiles and products.'),
('Beadwork', 'Traditional bead accessories and decorations.'),
('Wood Carvings', 'Handcrafted wooden ornaments and souvenirs.'),
('Pottery', 'Handmade pottery, bowls and decorative items.');

INSERT INTO products
(category_id, product_name, description, price, stock, image, availability)
VALUES
(1, 'Pua Kumbu Table Runner', 'Traditional woven table runner with Iban-inspired motifs.', 189.90, 15, 'pua-kumbu-runner.jpg', TRUE),
(1, 'Pua Kumbu Wall Hanging', 'Decorative woven textile for home display.', 250.00, 8, 'pua-kumbu-wall.jpg', TRUE),
(1, 'Pua Kumbu Cushion Cover', 'Handwoven cushion cover featuring traditional patterns.', 89.00, 20, 'pua-kumbu-cushion.jpg', TRUE),
(1, 'Pua Kumbu Small Textile', 'Small traditional textile suitable as a souvenir.', 120.00, 12, 'pua-kumbu-small.jpg', TRUE),
(1, 'Pua Kumbu Gift Set', 'Gift set featuring a traditional woven textile.', 299.00, 5, 'pua-kumbu-gift.jpg', TRUE),

(2, 'Traditional Beaded Necklace', 'Handmade necklace with colourful traditional bead patterns.', 75.00, 25, 'bead-necklace.jpg', TRUE),
(2, 'Beaded Bracelet', 'Handcrafted bracelet made with decorative beads.', 25.00, 40, 'bead-bracelet.jpg', TRUE),
(2, 'Beaded Earrings', 'Lightweight handmade traditional bead earrings.', 35.00, 30, 'bead-earrings.jpg', TRUE),
(2, 'Beaded Keychain', 'Small colourful beaded keychain souvenir.', 15.00, 50, 'bead-keychain.jpg', TRUE),
(2, 'Beaded Bag Decoration', 'Decorative bead accessory for bags.', 45.00, 18, 'bead-bag-decoration.jpg', TRUE),

(3, 'Wooden Tribal Mask', 'Decorative wooden mask inspired by Sarawak heritage.', 180.00, 7, 'wooden-mask.jpg', TRUE),
(3, 'Hand-carved Wooden Bowl', 'Handcrafted wooden bowl for display or serving.', 95.00, 14, 'wooden-bowl.jpg', TRUE),
(3, 'Wooden Orangutan Figure', 'Small carved wooden orangutan souvenir.', 65.00, 16, 'wooden-orangutan.jpg', TRUE),
(3, 'Traditional Wooden Shield', 'Decorative miniature shield with traditional motifs.', 220.00, 4, 'wooden-shield.jpg', TRUE),
(3, 'Wooden Key Holder', 'Handcrafted wall-mounted wooden key holder.', 55.00, 22, 'wooden-key-holder.jpg', TRUE),

(4, 'Handmade Pottery Vase', 'Decorative handmade ceramic vase.', 130.00, 10, 'pottery-vase.jpg', TRUE),
(4, 'Traditional Clay Pot', 'Handcrafted clay pot for decorative use.', 85.00, 12, 'clay-pot.jpg', TRUE),
(4, 'Ceramic Souvenir Cup', 'Handmade ceramic cup with a Sarawak-inspired design.', 40.00, 28, 'ceramic-cup.jpg', TRUE),
(4, 'Decorative Pottery Bowl', 'Handmade bowl for home decoration.', 70.00, 17, 'pottery-bowl.jpg', TRUE),
(4, 'Mini Pottery Set', 'A set of small decorative handmade pottery pieces.', 110.00, 9, 'mini-pottery-set.jpg', TRUE);

-- Seven demo accounts (3 admins, 4 members). Assign individual passwords before public use.
INSERT INTO users
(full_name, email, password_hash, phone, delivery_address, postcode, city, state, role)
VALUES
('Mcmannement Essau Backhem Anak Putra Ganti', 'mcmannement.102677@krafborneo.my', '$2y$12$6Z3wXKRVia4qeLbV6UR8MeTZBysSl3a40Yh/4WNlMYY3zKruJjxjG', '0123223123', 'No. 14, Lorong Stampin Barat 5', '93350', 'Kuching', 'Sarawak', 'admin'),
('Nur Nasira Binti Naser', 'nasira.105685@krafborneo.my', '$2y$12$UC7O5HpkWOPGbSZtp/00d.iWNDdW4vTc/fETCLSmDEosew3ibC.ei', '0133223234', 'Lot 28, Jalan Datuk Mohd Musa', '94300', 'Kota Samarahan', 'Sarawak', 'admin'),
('Mirza Syahmina Binti Mustafar', 'mirza.102686@krafborneo.my', '$2y$12$W.CbkgucCrdIohRnUSOckuxi8l6wSEB0DMvT7f5wuKZOi8MqtImcy', '0143223345', 'No. 9, Taman Desa Ilmu', '94300', 'Kota Samarahan', 'Sarawak', 'member'),
('Mohammad Armin Bin Eramlee', 'armin.105054@krafborneo.my', '$2y$12$l.A8Fzd3Z5azG.9jIBc3d.DS9TCZTA4LSdF9S.NaQRJ0DOnlsv2ly', '0153223456', 'Lot 45, Jalan Tun Ahmad Zaidi', '93100', 'Kuching', 'Sarawak', 'member'),
('Ell Ezzra binti Tazrin', 'ellezzra.103954@krafborneo.my', '$2y$12$0puXA5VGfARCwE1P7XR3Gu.PQNjyV216ElROYfyQ0vgmljs7zzWCa', '0163223567', 'No. 21, Lorong Stapok Utama', '93250', 'Kuching', 'Sarawak', 'member'),
('Muhammad Asyraf bin Ismawi', 'asyraf.102726@krafborneo.my', '$2y$12$tjobs3K4Zud4BjAR0nSaf.GYRYdArTiu5ghHNyZQ3XWG5xya51xCG', '0173223678', 'Lot 7, Jalan Serian Kuching', '94700', 'Serian', 'Sarawak', 'member'),
('Mohamad Irman bin Bally', 'irman.105019@krafborneo.my', '$2y$12$77aAfs0H.mckfYRlPAhux.oBW8BITlV7V1D5g3f5VrHjP.eMTh9Ym', '0113223321', 'No. 33, Jalan Pujut 7', '98000', 'Miri', 'Sarawak', 'admin');

-- Optional verification queries
SELECT * FROM categories;
SELECT product_id, product_name, price, stock, category_id FROM products;
SELECT COUNT(*) AS total_categories FROM categories;
SELECT COUNT(*) AS total_products FROM products;