CREATE DATABASE IF NOT EXISTS product_portal;
USE product_portal;

-- ======================
-- USERS
-- ======================
CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin','member') DEFAULT 'member',
    phone VARCHAR(20),
    profile_photo VARCHAR(255),
    reset_token VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ======================
-- CATEGORY
-- ======================
CREATE TABLE category (
    CategoryId INT AUTO_INCREMENT PRIMARY KEY,
    CategoryName VARCHAR(100) NOT NULL
);

-- ======================
-- PRODUCTS
-- ======================
CREATE TABLE products (
    product_id INT AUTO_INCREMENT PRIMARY KEY,
    product_name VARCHAR(150) NOT NULL,
    description TEXT,
    price DECIMAL(10,2) NOT NULL,
    stock INT DEFAULT 0,
    CategoryId INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (CategoryId) REFERENCES category(CategoryId) ON DELETE SET NULL
);

-- ======================
-- PRODUCT PHOTOS
-- ======================
CREATE TABLE product_photos (
    photo_id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    photo_path VARCHAR(255),
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
);

-- ======================
-- CART
-- ======================
CREATE TABLE cart (
    cart_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- ======================
-- CART ITEMS
-- ======================
CREATE TABLE cart_items (
    cart_item_id INT AUTO_INCREMENT PRIMARY KEY,
    cart_id INT,
    product_id INT,
    quantity INT DEFAULT 1,
    FOREIGN KEY (cart_id) REFERENCES cart(cart_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
);

-- ======================
-- ORDERS
-- ======================
CREATE TABLE orders (
    order_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    total_price DECIMAL(10,2),
    order_status VARCHAR(50) DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- ======================
-- ORDER ITEMS
-- ======================
CREATE TABLE order_items (
    order_item_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT,
    product_id INT,
    quantity INT,
    price DECIMAL(10,2),
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
);

-- ======================
-- DEFAULT ADMIN (password: admin123)
-- ======================
INSERT INTO users (username, email, password, role)
VALUES (
    'admin',
    'admin@gmail.com',
    '$2y$10$8B8z8F8g8g8g8g8g8g8g8uPq8q8q8q8q8q8q8q8q8q8q8q8q8q8q8q.',
    'admin'
);

-- ======================
-- SAMPLE CATEGORY
-- ======================
INSERT INTO category (CategoryName) VALUES
('Electronics'),
('Clothing'),
('Food');

-- ======================
-- SAMPLE PRODUCTS
-- ======================
INSERT INTO products (product_name, description, price, stock, CategoryId)
VALUES
('iPhone 15', 'Apple smartphone', 4999.00, 10, 1),
('T-Shirt', 'Cotton shirt', 29.90, 50, 2),
('Chocolate', 'Sweet snack', 5.50, 100, 3);
