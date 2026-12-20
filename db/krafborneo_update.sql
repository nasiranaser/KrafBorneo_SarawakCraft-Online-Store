-- Run AFTER krafborneo_database.sql
USE sarawak_craft_store;
CREATE TABLE IF NOT EXISTS inquiries (
    inquiry_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_inquiries_user FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- Test accounts (change these passwords before final deployment).
-- admin@krafborneo.com  / Admin@Kraf2026!
-- member@krafborneo.com / Member@Kraf2026!
INSERT IGNORE INTO users (full_name, email, password_hash, phone, delivery_address, postcode, city, state, role) VALUES
('Site Administrator', 'admin@krafborneo.com', '$2y$10$f8q5OpIH1JWV/NpX5pCpZOB6dpO3zFv8t4BArBtbGKZGeLbbJt8BG', '0128765432', 'Lot 1, Jalan Padungan, Kuching', '93100', 'Kuching', 'Sarawak', 'admin'),
('Siti Aminah binti Ali', 'member@krafborneo.com', '$2y$10$VWmPo6XCdztRVBl9Dp6hCuXZYqfHwhADuiKK9fVFYKrsCjddym99.', '0128765433', 'Lot 12, Jalan Muara Tuang, Kota Samarahan', '94300', 'Kota Samarahan', 'Sarawak', 'member');
