-- KrafBorneo, Sarawak Craft Online Store
-- WARNING: Fresh installations only. Running this file deletes existing store tables.
-- MySQL 8.0.16+ | Run this script in phpMyAdmin or MySQL Workbench.
-- IMPORTANT: Change the database name if your group uses a different name.

-- Select your database in phpMyAdmin first, then import this file.
-- (No USE line: the database name is different on every host.)
SET NAMES utf8mb4;
ALTER DATABASE CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
SET time_zone = '+08:00';

-- Drop tables in child-to-parent order when rebuilding the database.
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS email_log;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS inquiries;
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. CATEGORIES
CREATE TABLE categories (
    category_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    CONSTRAINT chk_product_description CHECK (CHAR_LENGTH(description) BETWEEN 20 AND 1000),
    CONSTRAINT fk_products_category
        FOREIGN KEY (category_id) REFERENCES categories(category_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_products_category (category_id),
    INDEX idx_products_price (price),
    INDEX idx_products_availability (availability)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. ORDERS
CREATE TABLE orders (
    order_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    order_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,      -- items only
    shipping_fee DECIMAL(8,2) NOT NULL DEFAULT 0.00,   -- business rule BR2
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,  -- subtotal + shipping_fee
    status ENUM(
        'Pending Payment', 'Confirmed', 'Processing',
        'Completed', 'Cancelled', 'Failed'
    ) NOT NULL DEFAULT 'Pending Payment',
    delivery_address VARCHAR(200) NOT NULL,
    postcode CHAR(5) NOT NULL,
    city VARCHAR(80) NOT NULL,
    state VARCHAR(50) NOT NULL,
    CONSTRAINT chk_order_total CHECK (total_amount >= 0 AND total_amount = subtotal + shipping_fee),
    CONSTRAINT fk_orders_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_orders_user_date (user_id, order_date),
    INDEX idx_orders_status (status),
    INDEX idx_orders_date (order_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. INQUIRIES: messages sent from the footer form (moved here from db/krafborneo_update.sql).
CREATE TABLE inquiries (
    inquiry_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_inquiries_user FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. LOGIN ATTEMPTS: used by business rule BR4 (lock after 5 wrong passwords).
CREATE TABLE login_attempts (
    attempt_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    success BOOLEAN NOT NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempts_email (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. EMAIL LOG: every receipt / status email, with delivery status (evidence for F4).
CREATE TABLE email_log (
    email_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NULL,
    to_email VARCHAR(100) NOT NULL,
    subject VARCHAR(150) NOT NULL,
    body TEXT NOT NULL,
    status ENUM('saved', 'sent', 'failed') NOT NULL DEFAULT 'saved',
    error VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_email_log_user FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_email_log_order FOREIGN KEY (order_id) REFERENCES orders(order_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_email_log_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- TEST ACCOUNTS for marking (also listed in README):
--   admin@krafborneo.com  / Admin@Kraf2026!
--   member@krafborneo.com / Member@Kraf2026!
INSERT INTO users (full_name, email, password_hash, phone, delivery_address, postcode, city, state, role) VALUES
('Site Administrator', 'admin@krafborneo.com', '$2y$10$f8q5OpIH1JWV/NpX5pCpZOB6dpO3zFv8t4BArBtbGKZGeLbbJt8BG', '0128765432', 'Lot 1, Jalan Padungan, Kuching', '93100', 'Kuching', 'Sarawak', 'admin'),
('Siti Aminah binti Ali', 'member@krafborneo.com', '$2y$10$VWmPo6XCdztRVBl9Dp6hCuXZYqfHwhADuiKK9fVFYKrsCjddym99.', '0128765433', 'Lot 12, Jalan Muara Tuang, Kota Samarahan', '94300', 'Kota Samarahan', 'Sarawak', 'member');

-- SAMPLE ORDERS (40) so the dashboard, reports and member order history show live data.
INSERT INTO orders (order_id, user_id, order_date, subtotal, shipping_fee, total_amount, status, delivery_address, postcode, city, state) VALUES
(1, 3, NOW() - INTERVAL 34 DAY - INTERVAL 1352 MINUTE, 110.00, 8.00, 118.00, 'Cancelled', 'No. 9, Taman Desa Ilmu', '94300', 'Kota Samarahan', 'Sarawak'),
(2, 3, NOW() - INTERVAL 69 DAY - INTERVAL 409 MINUTE, 846.00, 0.00, 846.00, 'Completed', 'No. 9, Taman Desa Ilmu', '94300', 'Kota Samarahan', 'Sarawak'),
(3, 4, NOW() - INTERVAL 45 DAY - INTERVAL 458 MINUTE, 455.00, 0.00, 455.00, 'Completed', 'Lot 45, Jalan Tun Ahmad Zaidi', '93100', 'Kuching', 'Sarawak'),
(4, 9, NOW() - INTERVAL 68 DAY - INTERVAL 647 MINUTE, 780.00, 0.00, 780.00, 'Completed', 'Lot 12, Jalan Muara Tuang, Kota Samarahan', '94300', 'Kota Samarahan', 'Sarawak'),
(5, 3, NOW() - INTERVAL 36 DAY - INTERVAL 1006 MINUTE, 598.00, 0.00, 598.00, 'Completed', 'No. 9, Taman Desa Ilmu', '94300', 'Kota Samarahan', 'Sarawak'),
(6, 6, NOW() - INTERVAL 18 DAY - INTERVAL 436 MINUTE, 645.00, 0.00, 645.00, 'Completed', 'Lot 7, Jalan Serian Kuching', '94700', 'Serian', 'Sarawak'),
(7, 3, NOW() - INTERVAL 81 DAY - INTERVAL 873 MINUTE, 220.00, 8.00, 228.00, 'Completed', 'No. 9, Taman Desa Ilmu', '94300', 'Kota Samarahan', 'Sarawak'),
(8, 6, NOW() - INTERVAL 78 DAY - INTERVAL 336 MINUTE, 130.00, 8.00, 138.00, 'Completed', 'Lot 7, Jalan Serian Kuching', '94700', 'Serian', 'Sarawak'),
(9, 4, NOW() - INTERVAL 51 DAY - INTERVAL 240 MINUTE, 45.00, 8.00, 53.00, 'Completed', 'Lot 45, Jalan Tun Ahmad Zaidi', '93100', 'Kuching', 'Sarawak'),
(10, 4, NOW() - INTERVAL 46 DAY - INTERVAL 1353 MINUTE, 390.00, 0.00, 390.00, 'Completed', 'Lot 45, Jalan Tun Ahmad Zaidi', '93100', 'Kuching', 'Sarawak'),
(11, 5, NOW() - INTERVAL 9 DAY - INTERVAL 1010 MINUTE, 480.00, 0.00, 480.00, 'Confirmed', 'No. 21, Lorong Stapok Utama', '93250', 'Kuching', 'Sarawak'),
(12, 6, NOW() - INTERVAL 15 DAY - INTERVAL 1084 MINUTE, 1058.00, 0.00, 1058.00, 'Completed', 'Lot 7, Jalan Serian Kuching', '94700', 'Serian', 'Sarawak'),
(13, 3, NOW() - INTERVAL 82 DAY - INTERVAL 1365 MINUTE, 80.00, 8.00, 88.00, 'Completed', 'No. 9, Taman Desa Ilmu', '94300', 'Kota Samarahan', 'Sarawak'),
(14, 9, NOW() - INTERVAL 75 DAY - INTERVAL 1268 MINUTE, 139.00, 8.00, 147.00, 'Completed', 'Lot 12, Jalan Muara Tuang, Kota Samarahan', '94300', 'Kota Samarahan', 'Sarawak'),
(15, 6, NOW() - INTERVAL 38 DAY - INTERVAL 801 MINUTE, 500.00, 0.00, 500.00, 'Completed', 'Lot 7, Jalan Serian Kuching', '94700', 'Serian', 'Sarawak'),
(16, 6, NOW() - INTERVAL 32 DAY - INTERVAL 463 MINUTE, 540.00, 0.00, 540.00, 'Completed', 'Lot 7, Jalan Serian Kuching', '94700', 'Serian', 'Sarawak'),
(17, 6, NOW() - INTERVAL 62 DAY - INTERVAL 235 MINUTE, 535.00, 0.00, 535.00, 'Completed', 'Lot 7, Jalan Serian Kuching', '94700', 'Serian', 'Sarawak'),
(18, 5, NOW() - INTERVAL 47 DAY - INTERVAL 330 MINUTE, 490.00, 0.00, 490.00, 'Completed', 'No. 21, Lorong Stapok Utama', '93250', 'Kuching', 'Sarawak'),
(19, 5, NOW() - INTERVAL 27 DAY - INTERVAL 903 MINUTE, 299.00, 8.00, 307.00, 'Completed', 'No. 21, Lorong Stapok Utama', '93250', 'Kuching', 'Sarawak'),
(20, 5, NOW() - INTERVAL 72 DAY - INTERVAL 460 MINUTE, 260.00, 8.00, 268.00, 'Completed', 'No. 21, Lorong Stapok Utama', '93250', 'Kuching', 'Sarawak'),
(21, 5, NOW() - INTERVAL 29 DAY - INTERVAL 863 MINUTE, 200.00, 8.00, 208.00, 'Completed', 'No. 21, Lorong Stapok Utama', '93250', 'Kuching', 'Sarawak'),
(22, 6, NOW() - INTERVAL 56 DAY - INTERVAL 1024 MINUTE, 220.00, 8.00, 228.00, 'Completed', 'Lot 7, Jalan Serian Kuching', '94700', 'Serian', 'Sarawak'),
(23, 5, NOW() - INTERVAL 14 DAY - INTERVAL 689 MINUTE, 70.00, 8.00, 78.00, 'Completed', 'No. 21, Lorong Stapok Utama', '93250', 'Kuching', 'Sarawak'),
(24, 9, NOW() - INTERVAL 37 DAY - INTERVAL 150 MINUTE, 370.00, 0.00, 370.00, 'Completed', 'Lot 12, Jalan Muara Tuang, Kota Samarahan', '94300', 'Kota Samarahan', 'Sarawak'),
(25, 6, NOW() - INTERVAL 48 DAY - INTERVAL 868 MINUTE, 150.00, 8.00, 158.00, 'Completed', 'Lot 7, Jalan Serian Kuching', '94700', 'Serian', 'Sarawak'),
(26, 5, NOW() - INTERVAL 31 DAY - INTERVAL 737 MINUTE, 285.00, 8.00, 293.00, 'Completed', 'No. 21, Lorong Stapok Utama', '93250', 'Kuching', 'Sarawak'),
(27, 5, NOW() - INTERVAL 36 DAY - INTERVAL 1287 MINUTE, 560.00, 0.00, 560.00, 'Cancelled', 'No. 21, Lorong Stapok Utama', '93250', 'Kuching', 'Sarawak'),
(28, 6, NOW() - INTERVAL 41 DAY - INTERVAL 39 MINUTE, 305.00, 0.00, 305.00, 'Completed', 'Lot 7, Jalan Serian Kuching', '94700', 'Serian', 'Sarawak'),
(29, 6, NOW() - INTERVAL 38 DAY - INTERVAL 563 MINUTE, 590.00, 0.00, 590.00, 'Cancelled', 'Lot 7, Jalan Serian Kuching', '94700', 'Serian', 'Sarawak'),
(30, 4, NOW() - INTERVAL 48 DAY - INTERVAL 14 MINUTE, 110.00, 8.00, 118.00, 'Completed', 'Lot 45, Jalan Tun Ahmad Zaidi', '93100', 'Kuching', 'Sarawak'),
(31, 5, NOW() - INTERVAL 61 DAY - INTERVAL 407 MINUTE, 449.80, 0.00, 449.80, 'Completed', 'No. 21, Lorong Stapok Utama', '93250', 'Kuching', 'Sarawak'),
(32, 5, NOW() - INTERVAL 40 DAY - INTERVAL 887 MINUTE, 459.00, 0.00, 459.00, 'Completed', 'No. 21, Lorong Stapok Utama', '93250', 'Kuching', 'Sarawak'),
(33, 9, NOW() - INTERVAL 13 DAY - INTERVAL 1046 MINUTE, 220.00, 8.00, 228.00, 'Completed', 'Lot 12, Jalan Muara Tuang, Kota Samarahan', '94300', 'Kota Samarahan', 'Sarawak'),
(34, 9, NOW() - INTERVAL 72 DAY - INTERVAL 322 MINUTE, 665.00, 0.00, 665.00, 'Completed', 'Lot 12, Jalan Muara Tuang, Kota Samarahan', '94300', 'Kota Samarahan', 'Sarawak'),
(35, 4, NOW() - INTERVAL 41 DAY - INTERVAL 423 MINUTE, 589.00, 0.00, 589.00, 'Completed', 'Lot 45, Jalan Tun Ahmad Zaidi', '93100', 'Kuching', 'Sarawak'),
(36, 3, NOW() - INTERVAL 37 DAY - INTERVAL 1092 MINUTE, 335.00, 0.00, 335.00, 'Cancelled', 'No. 9, Taman Desa Ilmu', '94300', 'Kota Samarahan', 'Sarawak'),
(37, 4, NOW() - INTERVAL 85 DAY - INTERVAL 250 MINUTE, 65.00, 8.00, 73.00, 'Completed', 'Lot 45, Jalan Tun Ahmad Zaidi', '93100', 'Kuching', 'Sarawak'),
(38, 9, NOW() - INTERVAL 49 DAY - INTERVAL 553 MINUTE, 315.00, 0.00, 315.00, 'Completed', 'Lot 12, Jalan Muara Tuang, Kota Samarahan', '94300', 'Kota Samarahan', 'Sarawak'),
(39, 5, NOW() - INTERVAL 9 DAY - INTERVAL 308 MINUTE, 410.00, 0.00, 410.00, 'Confirmed', 'No. 21, Lorong Stapok Utama', '93250', 'Kuching', 'Sarawak'),
(40, 3, NOW() - INTERVAL 64 DAY - INTERVAL 556 MINUTE, 204.00, 8.00, 212.00, 'Cancelled', 'No. 9, Taman Desa Ilmu', '94300', 'Kota Samarahan', 'Sarawak');

INSERT INTO order_items (order_id, product_id, quantity, unit_price, subtotal) VALUES
(1, 15, 2, 55.00, 110.00),
(2, 3, 2, 89.00, 178.00),
(2, 5, 2, 299.00, 598.00),
(2, 19, 1, 70.00, 70.00),
(3, 9, 1, 15.00, 15.00),
(3, 14, 2, 220.00, 440.00),
(4, 2, 2, 250.00, 500.00),
(4, 17, 2, 85.00, 170.00),
(4, 20, 1, 110.00, 110.00),
(5, 5, 2, 299.00, 598.00),
(6, 2, 2, 250.00, 500.00),
(6, 13, 1, 65.00, 65.00),
(6, 18, 2, 40.00, 80.00),
(7, 20, 2, 110.00, 220.00),
(8, 13, 2, 65.00, 130.00),
(9, 10, 1, 45.00, 45.00),
(10, 15, 2, 55.00, 110.00),
(10, 17, 2, 85.00, 170.00),
(10, 20, 1, 110.00, 110.00),
(11, 4, 1, 120.00, 120.00),
(11, 12, 2, 95.00, 190.00),
(11, 17, 2, 85.00, 170.00),
(12, 4, 2, 120.00, 240.00),
(12, 5, 2, 299.00, 598.00),
(12, 20, 2, 110.00, 220.00),
(13, 18, 2, 40.00, 80.00),
(14, 3, 1, 89.00, 89.00),
(14, 8, 1, 35.00, 35.00),
(14, 9, 1, 15.00, 15.00),
(15, 2, 2, 250.00, 500.00),
(16, 2, 1, 250.00, 250.00),
(16, 9, 2, 15.00, 30.00),
(16, 16, 2, 130.00, 260.00),
(17, 2, 2, 250.00, 500.00),
(17, 8, 1, 35.00, 35.00),
(18, 11, 2, 180.00, 360.00),
(18, 13, 2, 65.00, 130.00),
(19, 5, 1, 299.00, 299.00),
(20, 16, 2, 130.00, 260.00),
(21, 8, 2, 35.00, 70.00),
(21, 13, 2, 65.00, 130.00),
(22, 6, 2, 75.00, 150.00),
(22, 19, 1, 70.00, 70.00),
(23, 8, 2, 35.00, 70.00),
(24, 16, 2, 130.00, 260.00),
(24, 20, 1, 110.00, 110.00),
(25, 7, 1, 25.00, 25.00),
(25, 17, 1, 85.00, 85.00),
(25, 18, 1, 40.00, 40.00),
(26, 4, 1, 120.00, 120.00),
(26, 6, 1, 75.00, 75.00),
(26, 10, 2, 45.00, 90.00),
(27, 4, 1, 120.00, 120.00),
(27, 14, 2, 220.00, 440.00),
(28, 9, 2, 15.00, 30.00),
(28, 12, 2, 95.00, 190.00),
(28, 17, 1, 85.00, 85.00),
(29, 2, 2, 250.00, 500.00),
(29, 10, 2, 45.00, 90.00),
(30, 15, 2, 55.00, 110.00),
(31, 1, 2, 189.90, 379.80),
(31, 8, 2, 35.00, 70.00),
(32, 3, 1, 89.00, 89.00),
(32, 6, 2, 75.00, 150.00),
(32, 20, 2, 110.00, 220.00),
(33, 14, 1, 220.00, 220.00),
(34, 2, 2, 250.00, 500.00),
(34, 6, 2, 75.00, 150.00),
(34, 9, 1, 15.00, 15.00),
(35, 2, 2, 250.00, 500.00),
(35, 3, 1, 89.00, 89.00),
(36, 4, 1, 120.00, 120.00),
(36, 8, 1, 35.00, 35.00),
(36, 11, 1, 180.00, 180.00),
(37, 13, 1, 65.00, 65.00),
(38, 14, 1, 220.00, 220.00),
(38, 15, 1, 55.00, 55.00),
(38, 18, 1, 40.00, 40.00),
(39, 14, 1, 220.00, 220.00),
(39, 15, 2, 55.00, 110.00),
(39, 18, 2, 40.00, 80.00),
(40, 3, 1, 89.00, 89.00),
(40, 6, 1, 75.00, 75.00),
(40, 18, 1, 40.00, 40.00);

INSERT INTO payments (order_id, amount, payment_method, payment_status, payment_date, transaction_reference) VALUES
(1, 118.00, 'FPX Online Banking', 'Refunded', NOW() - INTERVAL 34 DAY - INTERVAL 1352 MINUTE, 'KB-DEMO000001'),
(2, 846.00, 'DuitNow QR', 'Successful', NOW() - INTERVAL 69 DAY - INTERVAL 409 MINUTE, 'KB-DEMO000002'),
(3, 455.00, 'DuitNow QR', 'Successful', NOW() - INTERVAL 45 DAY - INTERVAL 458 MINUTE, 'KB-DEMO000003'),
(4, 780.00, 'DuitNow QR', 'Successful', NOW() - INTERVAL 68 DAY - INTERVAL 647 MINUTE, 'KB-DEMO000004'),
(5, 598.00, 'DuitNow QR', 'Successful', NOW() - INTERVAL 36 DAY - INTERVAL 1006 MINUTE, 'KB-DEMO000005'),
(6, 645.00, 'DuitNow QR', 'Successful', NOW() - INTERVAL 18 DAY - INTERVAL 436 MINUTE, 'KB-DEMO000006'),
(7, 228.00, 'E-Wallet', 'Successful', NOW() - INTERVAL 81 DAY - INTERVAL 873 MINUTE, 'KB-DEMO000007'),
(8, 138.00, 'DuitNow QR', 'Successful', NOW() - INTERVAL 78 DAY - INTERVAL 336 MINUTE, 'KB-DEMO000008'),
(9, 53.00, 'FPX Online Banking', 'Successful', NOW() - INTERVAL 51 DAY - INTERVAL 240 MINUTE, 'KB-DEMO000009'),
(10, 390.00, 'E-Wallet', 'Successful', NOW() - INTERVAL 46 DAY - INTERVAL 1353 MINUTE, 'KB-DEMO000010'),
(11, 480.00, 'Credit/Debit Card', 'Successful', NOW() - INTERVAL 9 DAY - INTERVAL 1010 MINUTE, 'KB-DEMO000011'),
(12, 1058.00, 'Credit/Debit Card', 'Successful', NOW() - INTERVAL 15 DAY - INTERVAL 1084 MINUTE, 'KB-DEMO000012'),
(13, 88.00, 'DuitNow QR', 'Successful', NOW() - INTERVAL 82 DAY - INTERVAL 1365 MINUTE, 'KB-DEMO000013'),
(14, 147.00, 'FPX Online Banking', 'Successful', NOW() - INTERVAL 75 DAY - INTERVAL 1268 MINUTE, 'KB-DEMO000014'),
(15, 500.00, 'FPX Online Banking', 'Successful', NOW() - INTERVAL 38 DAY - INTERVAL 801 MINUTE, 'KB-DEMO000015'),
(16, 540.00, 'E-Wallet', 'Successful', NOW() - INTERVAL 32 DAY - INTERVAL 463 MINUTE, 'KB-DEMO000016'),
(17, 535.00, 'DuitNow QR', 'Successful', NOW() - INTERVAL 62 DAY - INTERVAL 235 MINUTE, 'KB-DEMO000017'),
(18, 490.00, 'DuitNow QR', 'Successful', NOW() - INTERVAL 47 DAY - INTERVAL 330 MINUTE, 'KB-DEMO000018'),
(19, 307.00, 'Credit/Debit Card', 'Successful', NOW() - INTERVAL 27 DAY - INTERVAL 903 MINUTE, 'KB-DEMO000019'),
(20, 268.00, 'Credit/Debit Card', 'Successful', NOW() - INTERVAL 72 DAY - INTERVAL 460 MINUTE, 'KB-DEMO000020'),
(21, 208.00, 'FPX Online Banking', 'Successful', NOW() - INTERVAL 29 DAY - INTERVAL 863 MINUTE, 'KB-DEMO000021'),
(22, 228.00, 'FPX Online Banking', 'Successful', NOW() - INTERVAL 56 DAY - INTERVAL 1024 MINUTE, 'KB-DEMO000022'),
(23, 78.00, 'E-Wallet', 'Successful', NOW() - INTERVAL 14 DAY - INTERVAL 689 MINUTE, 'KB-DEMO000023'),
(24, 370.00, 'E-Wallet', 'Successful', NOW() - INTERVAL 37 DAY - INTERVAL 150 MINUTE, 'KB-DEMO000024'),
(25, 158.00, 'DuitNow QR', 'Successful', NOW() - INTERVAL 48 DAY - INTERVAL 868 MINUTE, 'KB-DEMO000025'),
(26, 293.00, 'E-Wallet', 'Successful', NOW() - INTERVAL 31 DAY - INTERVAL 737 MINUTE, 'KB-DEMO000026'),
(27, 560.00, 'Credit/Debit Card', 'Refunded', NOW() - INTERVAL 36 DAY - INTERVAL 1287 MINUTE, 'KB-DEMO000027'),
(28, 305.00, 'DuitNow QR', 'Successful', NOW() - INTERVAL 41 DAY - INTERVAL 39 MINUTE, 'KB-DEMO000028'),
(29, 590.00, 'FPX Online Banking', 'Refunded', NOW() - INTERVAL 38 DAY - INTERVAL 563 MINUTE, 'KB-DEMO000029'),
(30, 118.00, 'FPX Online Banking', 'Successful', NOW() - INTERVAL 48 DAY - INTERVAL 14 MINUTE, 'KB-DEMO000030'),
(31, 449.80, 'Credit/Debit Card', 'Successful', NOW() - INTERVAL 61 DAY - INTERVAL 407 MINUTE, 'KB-DEMO000031'),
(32, 459.00, 'DuitNow QR', 'Successful', NOW() - INTERVAL 40 DAY - INTERVAL 887 MINUTE, 'KB-DEMO000032'),
(33, 228.00, 'E-Wallet', 'Successful', NOW() - INTERVAL 13 DAY - INTERVAL 1046 MINUTE, 'KB-DEMO000033'),
(34, 665.00, 'FPX Online Banking', 'Successful', NOW() - INTERVAL 72 DAY - INTERVAL 322 MINUTE, 'KB-DEMO000034'),
(35, 589.00, 'FPX Online Banking', 'Successful', NOW() - INTERVAL 41 DAY - INTERVAL 423 MINUTE, 'KB-DEMO000035'),
(36, 335.00, 'FPX Online Banking', 'Refunded', NOW() - INTERVAL 37 DAY - INTERVAL 1092 MINUTE, 'KB-DEMO000036'),
(37, 73.00, 'E-Wallet', 'Successful', NOW() - INTERVAL 85 DAY - INTERVAL 250 MINUTE, 'KB-DEMO000037'),
(38, 315.00, 'Credit/Debit Card', 'Successful', NOW() - INTERVAL 49 DAY - INTERVAL 553 MINUTE, 'KB-DEMO000038'),
(39, 410.00, 'E-Wallet', 'Successful', NOW() - INTERVAL 9 DAY - INTERVAL 308 MINUTE, 'KB-DEMO000039'),
(40, 212.00, 'DuitNow QR', 'Refunded', NOW() - INTERVAL 64 DAY - INTERVAL 556 MINUTE, 'KB-DEMO000040');

-- A few audit entries so the audit log is not empty on first visit.
INSERT INTO audit_logs (admin_id, action, details, created_at) VALUES
(8, 'UPDATE_PRODUCT', 'Pua Kumbu Wall Hanging (#2): price RM230.00 -> RM250.00, stock 8 -> 8', NOW() - INTERVAL 12 DAY),
(8, 'UPDATE_PRODUCT', 'Traditional Wooden Shield (#14): price RM220.00 -> RM220.00, stock 10 -> 4', NOW() - INTERVAL 3 DAY);

-- Optional verification queries
SELECT * FROM categories;
SELECT product_id, product_name, price, stock, category_id FROM products;
SELECT COUNT(*) AS total_categories FROM categories;
SELECT COUNT(*) AS total_products FROM products;