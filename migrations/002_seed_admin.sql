-- Optional SQL-based seeding for the admin user.
-- Prefer using migrations/seed_admin.php which hashes password securely at runtime.

INSERT INTO users (first_name, middle_name, last_name, email, gender, age, address, password_hash, role, is_active, must_reset_password)
VALUES ('Admin', NULL, 'User', 'admin@example.com', 'Other', 30, 'Head Office',
        '$2b$10$A4bijGXkPuMbN0iNSKKXYuDyRgwU.5pkg05ympnwld5PbIZFHPZdi',
        'admin', 1, 0)
ON DUPLICATE KEY UPDATE email = email;

