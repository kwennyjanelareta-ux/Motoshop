-- ============================================================
-- MotoShop E-Commerce & POS System - Complete Database Schema
-- Database: motoshop_db
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- ============================================================
--
-- LOCAL XAMPP ONLY.
-- This file contains DROP DATABASE / CREATE DATABASE / USE.
-- InfinityFree and most shared hosts block those statements.
-- For live hosting import: database/motoshop_infinityfree.sql
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+08:00";
SET NAMES utf8mb4;
SET CHARACTER SET utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
-- Create & Select Database
-- ============================================================
DROP DATABASE IF EXISTS `motoshop_db`;
CREATE DATABASE `motoshop_db`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE `motoshop_db`;

-- ============================================================
-- 1. Table: users
-- ============================================================
CREATE TABLE `users` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(100) NOT NULL,
  `email`      VARCHAR(150) NOT NULL,
  `password`   VARCHAR(255) NOT NULL,
  `phone`      VARCHAR(20)  DEFAULT NULL,
  `address`    TEXT         DEFAULT NULL,
  `role`       ENUM('admin','cashier','rider','customer') NOT NULL DEFAULT 'customer',
  `avatar`     VARCHAR(255) DEFAULT NULL,
  `status`     ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 2. Table: categories
-- ============================================================
CREATE TABLE `categories` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(100) NOT NULL,
  `slug`        VARCHAR(120) NOT NULL,
  `description` TEXT         DEFAULT NULL,
  `image`       VARCHAR(255) DEFAULT NULL,
  `status`      ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_slug` (`slug`),
  KEY `idx_categories_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3. Table: brands
-- ============================================================
CREATE TABLE `brands` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(100) NOT NULL,
  `slug`        VARCHAR(120) NOT NULL,
  `description` TEXT         DEFAULT NULL,
  `logo`        VARCHAR(255) DEFAULT NULL,
  `status`      ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_brands_slug` (`slug`),
  KEY `idx_brands_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 4. Table: products
-- ============================================================
CREATE TABLE `products` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `product_code` VARCHAR(50)   NOT NULL,
  `name`         VARCHAR(200)  NOT NULL,
  `slug`         VARCHAR(220)  NOT NULL,
  `description`  TEXT          DEFAULT NULL,
  `category_id`  INT UNSIGNED  NOT NULL,
  `brand_id`     INT UNSIGNED  NOT NULL,
  `price`        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `sale_price`   DECIMAL(12,2) DEFAULT NULL,
  `stock`        INT           NOT NULL DEFAULT 0,
  `image`        VARCHAR(255)  DEFAULT NULL,
  `images`       JSON          DEFAULT NULL COMMENT 'Additional product images as JSON array',
  `status`       ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `featured`     TINYINT(1)    NOT NULL DEFAULT 0,
  `created_at`   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_code` (`product_code`),
  UNIQUE KEY `uq_products_slug` (`slug`),
  KEY `idx_products_category` (`category_id`),
  KEY `idx_products_brand` (`brand_id`),
  KEY `idx_products_status` (`status`),
  KEY `idx_products_featured` (`featured`),
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_products_brand`    FOREIGN KEY (`brand_id`)    REFERENCES `brands`     (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 5. Table: product_images
-- ============================================================
CREATE TABLE `product_images` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `image`      VARCHAR(255) NOT NULL,
  `sort_order` INT          NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_product_images_product` (`product_id`),
  CONSTRAINT `fk_product_images_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 6. Table: carts
-- ============================================================
CREATE TABLE `carts` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED DEFAULT NULL COMMENT 'NULL for guest carts',
  `session_id` VARCHAR(100) DEFAULT NULL COMMENT 'PHP session ID for guest carts',
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_carts_user` (`user_id`),
  KEY `idx_carts_session` (`session_id`),
  CONSTRAINT `fk_carts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 7. Table: cart_items
-- ============================================================
CREATE TABLE `cart_items` (
  `id`         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `cart_id`    INT UNSIGNED  NOT NULL,
  `product_id` INT UNSIGNED  NOT NULL,
  `quantity`   INT           NOT NULL DEFAULT 1,
  `price`      DECIMAL(12,2) NOT NULL,
  `created_at` TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cart_product` (`cart_id`, `product_id`),
  KEY `idx_cart_items_cart` (`cart_id`),
  KEY `idx_cart_items_product` (`product_id`),
  CONSTRAINT `fk_cart_items_cart`    FOREIGN KEY (`cart_id`)    REFERENCES `carts`    (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_cart_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 8. Table: orders
-- ============================================================
CREATE TABLE `orders` (
  `id`                INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `order_number`      VARCHAR(30)   NOT NULL,
  `user_id`           INT UNSIGNED  DEFAULT NULL,
  `rider_id`          INT UNSIGNED  DEFAULT NULL,
  `subtotal`          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `shipping_fee`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount`          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax`               DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total`             DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_method`    ENUM('gcash','cod') NOT NULL DEFAULT 'cod',
  `payment_status`    ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
  `order_status`      ENUM('pending','confirmed','processing','ready_for_pickup','out_for_delivery','completed','cancelled') NOT NULL DEFAULT 'pending',
  `shipping_name`     VARCHAR(100)  NOT NULL,
  `shipping_phone`    VARCHAR(20)   NOT NULL,
  `shipping_address`  TEXT          NOT NULL,
  `shipping_city`     VARCHAR(100)  NOT NULL,
  `shipping_province` VARCHAR(100)  NOT NULL,
  `shipping_zip`      VARCHAR(10)   DEFAULT NULL,
  `notes`             TEXT          DEFAULT NULL,
  `created_at`        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_orders_number` (`order_number`),
  KEY `idx_orders_user` (`user_id`),
  KEY `idx_orders_payment_status` (`payment_status`),
  KEY `idx_orders_order_status` (`order_status`),
  KEY `idx_orders_created` (`created_at`),
  CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 9. Table: order_items
-- ============================================================
CREATE TABLE `order_items` (
  `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `order_id`      INT UNSIGNED  NOT NULL,
  `product_id`    INT UNSIGNED  DEFAULT NULL,
  `product_name`  VARCHAR(200)  NOT NULL,
  `product_code`  VARCHAR(50)   NOT NULL,
  `product_image` VARCHAR(255)  DEFAULT NULL,
  `quantity`      INT           NOT NULL DEFAULT 1,
  `price`         DECIMAL(12,2) NOT NULL,
  `subtotal`      DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order_items_order` (`order_id`),
  KEY `idx_order_items_product` (`product_id`),
  CONSTRAINT `fk_order_items_order`   FOREIGN KEY (`order_id`)   REFERENCES `orders`   (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_order_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 10. Table: payments
-- ============================================================
CREATE TABLE `payments` (
  `id`               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `order_id`         INT UNSIGNED  NOT NULL,
  `payment_method`   VARCHAR(50)   NOT NULL,
  `amount`           DECIMAL(12,2) NOT NULL,
  `reference_number` VARCHAR(100)  DEFAULT NULL,
  `proof_image`      VARCHAR(255)  DEFAULT NULL,
  `status`           ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `verified_by`      INT UNSIGNED  DEFAULT NULL,
  `verified_at`      TIMESTAMP     NULL DEFAULT NULL,
  `notes`            TEXT          DEFAULT NULL,
  `created_at`       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payments_order` (`order_id`),
  KEY `idx_payments_status` (`status`),
  KEY `idx_payments_verified_by` (`verified_by`),
  CONSTRAINT `fk_payments_order`       FOREIGN KEY (`order_id`)    REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_payments_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users`  (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 11. Table: transactions (POS / Walk-in Sales)
-- ============================================================
CREATE TABLE `transactions` (
  `id`                 INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `transaction_number` VARCHAR(30)   NOT NULL,
  `cashier_id`         INT UNSIGNED  NOT NULL,
  `customer_name`      VARCHAR(100)  DEFAULT 'Walk-in Customer',
  `subtotal`           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount`           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax`                DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total`              DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `amount_paid`        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `change_amount`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_method`     VARCHAR(50)   NOT NULL DEFAULT 'cash',
  `status`             ENUM('completed','voided','refunded') NOT NULL DEFAULT 'completed',
  `notes`              TEXT          DEFAULT NULL,
  `created_at`         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transactions_number` (`transaction_number`),
  KEY `idx_transactions_cashier` (`cashier_id`),
  KEY `idx_transactions_status` (`status`),
  KEY `idx_transactions_created` (`created_at`),
  CONSTRAINT `fk_transactions_cashier` FOREIGN KEY (`cashier_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 12. Table: transaction_items
-- ============================================================
CREATE TABLE `transaction_items` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `transaction_id` INT UNSIGNED  NOT NULL,
  `product_id`     INT UNSIGNED  DEFAULT NULL,
  `product_name`   VARCHAR(200)  NOT NULL,
  `product_code`   VARCHAR(50)   NOT NULL,
  `quantity`       INT           NOT NULL DEFAULT 1,
  `price`          DECIMAL(12,2) NOT NULL,
  `subtotal`       DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_transaction_items_txn` (`transaction_id`),
  KEY `idx_transaction_items_product` (`product_id`),
  CONSTRAINT `fk_transaction_items_txn`     FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_transaction_items_product` FOREIGN KEY (`product_id`)     REFERENCES `products`     (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 13. Table: inventory_logs
-- ============================================================
CREATE TABLE `inventory_logs` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id`     INT UNSIGNED NOT NULL,
  `type`           ENUM('in','out','adjustment') NOT NULL,
  `quantity`       INT          NOT NULL,
  `before_stock`   INT          NOT NULL,
  `after_stock`    INT          NOT NULL,
  `reference_type` VARCHAR(50)  DEFAULT NULL COMMENT 'initial, order, transaction, manual, etc.',
  `reference_id`   INT UNSIGNED DEFAULT NULL,
  `notes`          TEXT         DEFAULT NULL,
  `created_by`     INT UNSIGNED DEFAULT NULL,
  `created_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_inventory_logs_product` (`product_id`),
  KEY `idx_inventory_logs_type` (`type`),
  KEY `idx_inventory_logs_created_by` (`created_by`),
  KEY `idx_inventory_logs_created` (`created_at`),
  CONSTRAINT `fk_inventory_logs_product`    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_inventory_logs_created_by` FOREIGN KEY (`created_by`) REFERENCES `users`    (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 14. Table: settings
-- ============================================================
CREATE TABLE `settings` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `key`         VARCHAR(100) NOT NULL,
  `value`       TEXT         DEFAULT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `updated_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_settings_key` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 15. Table: activity_logs
-- ============================================================
CREATE TABLE `activity_logs` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED DEFAULT NULL,
  `action`      VARCHAR(100) NOT NULL,
  `description` TEXT         DEFAULT NULL,
  `ip_address`  VARCHAR(45)  DEFAULT NULL,
  `user_agent`  VARCHAR(500) DEFAULT NULL,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_activity_logs_user` (`user_id`),
  KEY `idx_activity_logs_action` (`action`),
  KEY `idx_activity_logs_created` (`created_at`),
  CONSTRAINT `fk_activity_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 16. Table: notifications
-- ============================================================
CREATE TABLE `notifications` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `title`      VARCHAR(200) NOT NULL,
  `message`    TEXT         NOT NULL,
  `type`       VARCHAR(50)  NOT NULL DEFAULT 'info' COMMENT 'info, success, warning, error, order, payment',
  `is_read`    TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user` (`user_id`),
  KEY `idx_notifications_is_read` (`is_read`),
  KEY `idx_notifications_created` (`created_at`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEED DATA
-- ============================================================

-- ------------------------------------------------------------
-- Users (3 rows)
-- NOTE: The bcrypt hash '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'
--       maps to the default password 'password'.
--       Admins and staff should change their passwords after installation.
-- ------------------------------------------------------------
INSERT INTO `users` (`id`, `name`, `email`, `password`, `phone`, `address`, `role`, `status`) VALUES
(1, 'Administrator',  'admin@motoshop.com',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '+63 917 000 0001', '123 Motorcyle Ave, Makati City, Metro Manila', 'admin',    'active'),
(2, 'Juan Cashier',   'cashier@motoshop.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '+63 917 000 0002', '123 Motorcyle Ave, Makati City, Metro Manila', 'cashier',  'active'),
(3, 'Maria Customer', 'customer@motoshop.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '+63 917 000 0003', '456 Ayala Ave, Makati City, Metro Manila',      'customer', 'active'),
(4, 'Mark Rider',     'rider@motoshop.com',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '+63 917 000 0004', 'Mati, San Miguel, Zamboanga del Sur',          'rider',    'active');

-- ------------------------------------------------------------
-- Categories (10 rows)
-- ------------------------------------------------------------
INSERT INTO `categories` (`id`, `name`, `slug`, `description`, `status`) VALUES
(1,  'Helmets',            'helmets',            'Full-face, modular, and open-face motorcycle helmets for maximum rider protection.', 'active'),
(2,  'Tires',              'tires',              'High-grip front and rear motorcycle tires for street, touring, and sport riding.',    'active'),
(3,  'Engine Oil',         'engine-oil',         'Synthetic and semi-synthetic 4T engine oils for optimal engine lubrication.',          'active'),
(4,  'Brake Pads',         'brake-pads',         'OEM and sintered performance brake pads for reliable stopping power.',               'active'),
(5,  'Chains & Sprockets', 'chains-and-sprockets', 'Heavy-duty drive chains, O-ring chains, and sprocket kits.',                       'active'),
(6,  'Batteries',          'batteries',          'Maintenance-free AGM and gel motorcycle batteries for dependable starting power.',   'active'),
(7,  'Side Mirrors',       'side-mirrors',       'Classic round, bar-end, and LED turn-signal motorcycle side mirrors.',               'active'),
(8,  'Headlights',         'headlights',         'OEM headlight assemblies and high-output LED headlight bulbs.',                      'active'),
(9,  'Accessories',        'accessories',        'Phone mounts, waterproof covers, riding gear, and everyday motorcycle accessories.',   'active'),
(10, 'Spare Parts',        'spare-parts',        'Genuine air filters, spark plugs, and essential replacement spare parts.',           'active');

-- ------------------------------------------------------------
-- Brands (10 rows)
-- ------------------------------------------------------------
INSERT INTO `brands` (`id`, `name`, `slug`, `description`, `status`) VALUES
(1,  'Honda',       'honda',       'Genuine Honda motorcycle parts, accessories, and components.',              'active'),
(2,  'Yamaha',      'yamaha',      'Genuine Yamaha parts and performance accessories.',                         'active'),
(3,  'Suzuki',      'suzuki',      'Reliable Suzuki OEM parts and drivetrain components.',                      'active'),
(4,  'Kawasaki',    'kawasaki',    'Kawasaki genuine performance and replacement motorcycle parts.',            'active'),
(5,  'Shoei',       'shoei',       'Premium Japanese motorcycle helmet manufacturer engineered for safety.',    'active'),
(6,  'AGV',         'agv',         'Italian racing and street motorcycle helmet brand.',                        'active'),
(7,  'Bridgestone', 'bridgestone', 'World-class sport touring and street motorcycle tires.',                    'active'),
(8,  'Michelin',    'michelin',    'High-mileage wet and dry performance motorcycle tires.',                    'active'),
(9,  'Motul',       'motul',       'High-performance synthetic motorcycle lubricants and maintenance fluids.',  'active'),
(10, 'Shell',       'shell',       'Shell Advance motorcycle oils formulated for cleaner, smoother engines.',   'active');

-- ------------------------------------------------------------
-- Products (20 rows)
-- ------------------------------------------------------------
INSERT INTO `products` (`id`, `product_code`, `name`, `slug`, `description`, `category_id`, `brand_id`, `price`, `sale_price`, `stock`, `status`, `featured`) VALUES
(1,  'HLM-001', 'Shoei RF-1400 Helmet',                            'shoei-rf-1400-helmet',                            'Lightweight aerodynamic full-face helmet with Pinlock-ready visor and advanced ventilation.',                  1, 5,  15999.00, NULL, 25,  'active', 1),
(2,  'HLM-002', 'AGV K6 S Helmet',                                 'agv-k6-s-helmet',                                 'Carbon-aramid fiber street helmet designed for comfort, low weight, and wide field of view.',                  1, 6,  12500.00, NULL, 18,  'active', 1),
(3,  'TIR-001', 'Bridgestone Battlax Sport Touring T32 Front Tire', 'bridgestone-battlax-sport-touring-t32-front-tire', 'Sport touring front tire with enhanced wet grip and stable cornering feedback.',                              2, 7,  4800.00,  NULL, 30,  'active', 1),
(4,  'TIR-002', 'Michelin Pilot Road 5 Rear Tire',                 'michelin-pilot-road-5-rear-tire',                 'Dual-compound sport touring rear tire delivering confident wet braking and long tread life.',                  2, 8,  5200.00,  NULL, 22,  'active', 1),
(5,  'OIL-001', 'Motul 7100 4T 10W-40 1L',                         'motul-7100-4t-10w-40-1l',                         '100% synthetic ester-based 4-stroke motorcycle engine oil for high-performance protection.',                     3, 9,  580.00,   NULL, 100, 'active', 1),
(6,  'OIL-002', 'Shell Advance Ultra 10W-40 1L',                   'shell-advance-ultra-10w-40-1l',                   'Fully synthetic motorcycle oil engineered to keep engines clean and responsive.',                               3, 10, 420.00,   NULL, 150, 'active', 0),
(7,  'BRK-001', 'Honda Genuine Brake Pad Set Front',               'honda-genuine-brake-pad-set-front',               'OEM Honda front disc brake pad set for smooth, consistent stopping power.',                                   4, 1,  680.00,   NULL, 45,  'active', 0),
(8,  'BRK-002', 'EBC HH Sintered Brake Pads',                      'ebc-hh-sintered-brake-pads',                      'High-friction sintered metal brake pads built for street and spirited riding.',                               4, 1,  950.00,   NULL, 35,  'active', 1),
(9,  'CHN-001', 'DID 428 Chain and Sprocket Kit',                  'did-428-chain-and-sprocket-kit',                  'Complete 428 heavy-duty drive chain and hardened steel sprocket kit.',                                          5, 2,  1800.00,  NULL, 20,  'active', 0),
(10, 'CHN-002', 'RK Excel Chain 520 O-Ring',                       'rk-excel-chain-520-o-ring',                       'Sealed 520 O-ring motorcycle drive chain for reduced stretch and extended service life.',                      5, 3,  2200.00,  NULL, 15,  'active', 0),
(11, 'BAT-001', 'Yuasa YTZ7S Battery 12V',                         'yuasa-ytz7s-battery-12v',                         'Factory-activated 12V AGM maintenance-free motorcycle battery with strong cranking power.',                    6, 1,  1950.00,  NULL, 30,  'active', 0),
(12, 'BAT-002', 'Motobatt MBTX7U Battery',                         'motobatt-mbtx7u-battery',                         'QuadFlex AGM 12V motorcycle battery with high cold cranking amps and low self-discharge.',                     6, 2,  1650.00,  NULL, 25,  'active', 0),
(13, 'MIR-001', 'Universal Motorcycle Side Mirror Round Chrome',   'universal-motorcycle-side-mirror-round-chrome',   'Classic round chrome-plated motorcycle side mirrors with universal 10mm mounting threads.',                    7, 1,  350.00,   NULL, 60,  'active', 0),
(14, 'MIR-002', 'LED Motorcycle Side Mirror with Turn Signal',     'led-motorcycle-side-mirror-with-turn-signal',     'Aerodynamic side mirrors featuring integrated amber LED turn signal indicators.',                              7, 2,  890.00,   NULL, 40,  'active', 1),
(15, 'HDL-001', 'Honda Genuine Headlight Assembly',                'honda-genuine-headlight-assembly',                'OEM Honda replacement headlight housing and reflector assembly for crisp beam pattern.',                        8, 1,  2500.00,  NULL, 15,  'active', 0),
(16, 'HDL-002', 'Universal LED Headlight H4 60W',                  'universal-led-headlight-h4-60w',                  'Bright 60W 6000K H4 LED motorcycle headlight bulb with built-in cooling fan.',                                8, 2,  1200.00,  NULL, 35,  'active', 1),
(17, 'ACC-001', 'Motorcycle Phone Holder Mount',                   'motorcycle-phone-holder-mount',                   'Shock-absorbing aluminum handlebar phone mount with secure four-corner grip.',                                 9, 1,  450.00,   NULL, 80,  'active', 0),
(18, 'ACC-002', 'Motorcycle Cover Waterproof XL',                  'motorcycle-cover-waterproof-xl',                  'Heavy-duty UV-resistant waterproof motorcycle cover with elastic hem and lock holes.',                         9, 2,  750.00,   NULL, 50,  'active', 0),
(19, 'SPR-001', 'Honda Genuine Air Filter CB150R',                 'honda-genuine-air-filter-cb150r',                 'OEM pleated air filter element designed for Honda CB150R airflow and engine protection.',                     10, 1, 380.00,   NULL, 40,  'active', 0),
(20, 'SPR-002', 'Yamaha Genuine Spark Plug Set',                   'yamaha-genuine-spark-plug-set',                   'Genuine Yamaha OEM spark plug set for reliable ignition and fuel efficiency.',                                10, 2, 320.00,   NULL, 55,  'active', 0);

-- ------------------------------------------------------------
-- Inventory Logs (20 initial 'in' entries, one per product)
-- ------------------------------------------------------------
INSERT INTO `inventory_logs` (`product_id`, `type`, `quantity`, `before_stock`, `after_stock`, `reference_type`, `reference_id`, `notes`, `created_by`) VALUES
(1,  'in', 25,  0, 25,  'initial', NULL, 'Initial stock for HLM-001 - Shoei RF-1400 Helmet', 1),
(2,  'in', 18,  0, 18,  'initial', NULL, 'Initial stock for HLM-002 - AGV K6 S Helmet', 1),
(3,  'in', 30,  0, 30,  'initial', NULL, 'Initial stock for TIR-001 - Bridgestone Battlax Sport Touring T32 Front Tire', 1),
(4,  'in', 22,  0, 22,  'initial', NULL, 'Initial stock for TIR-002 - Michelin Pilot Road 5 Rear Tire', 1),
(5,  'in', 100, 0, 100, 'initial', NULL, 'Initial stock for OIL-001 - Motul 7100 4T 10W-40 1L', 1),
(6,  'in', 150, 0, 150, 'initial', NULL, 'Initial stock for OIL-002 - Shell Advance Ultra 10W-40 1L', 1),
(7,  'in', 45,  0, 45,  'initial', NULL, 'Initial stock for BRK-001 - Honda Genuine Brake Pad Set Front', 1),
(8,  'in', 35,  0, 35,  'initial', NULL, 'Initial stock for BRK-002 - EBC HH Sintered Brake Pads', 1),
(9,  'in', 20,  0, 20,  'initial', NULL, 'Initial stock for CHN-001 - DID 428 Chain and Sprocket Kit', 1),
(10, 'in', 15,  0, 15,  'initial', NULL, 'Initial stock for CHN-002 - RK Excel Chain 520 O-Ring', 1),
(11, 'in', 30,  0, 30,  'initial', NULL, 'Initial stock for BAT-001 - Yuasa YTZ7S Battery 12V', 1),
(12, 'in', 25,  0, 25,  'initial', NULL, 'Initial stock for BAT-002 - Motobatt MBTX7U Battery', 1),
(13, 'in', 60,  0, 60,  'initial', NULL, 'Initial stock for MIR-001 - Universal Motorcycle Side Mirror Round Chrome', 1),
(14, 'in', 40,  0, 40,  'initial', NULL, 'Initial stock for MIR-002 - LED Motorcycle Side Mirror with Turn Signal', 1),
(15, 'in', 15,  0, 15,  'initial', NULL, 'Initial stock for HDL-001 - Honda Genuine Headlight Assembly', 1),
(16, 'in', 35,  0, 35,  'initial', NULL, 'Initial stock for HDL-002 - Universal LED Headlight H4 60W', 1),
(17, 'in', 80,  0, 80,  'initial', NULL, 'Initial stock for ACC-001 - Motorcycle Phone Holder Mount', 1),
(18, 'in', 50,  0, 50,  'initial', NULL, 'Initial stock for ACC-002 - Motorcycle Cover Waterproof XL', 1),
(19, 'in', 40,  0, 40,  'initial', NULL, 'Initial stock for SPR-001 - Honda Genuine Air Filter CB150R', 1),
(20, 'in', 55,  0, 55,  'initial', NULL, 'Initial stock for SPR-002 - Yamaha Genuine Spark Plug Set', 1);

-- ------------------------------------------------------------
-- Settings (12 rows)
-- ------------------------------------------------------------
INSERT INTO `settings` (`key`, `value`, `description`) VALUES
('shop_name',       'Moto Parts Shop',                              'Storefront and receipt shop name'),
('shop_tagline',    'Your #1 Motorcycle Parts Store',               'Storefront tagline'),
('shop_email',      'info@motoshop.com',                            'Primary shop contact email'),
('shop_phone',      '+63 912 345 6789',                             'Primary shop contact phone'),
('shop_address',    'Mati, San Miguel, Zamboanga del Sur', 'Physical shop address'),
('gcash_name',      'Moto Parts Shop',                              'GCash account holder name'),
('gcash_number',    '09123456789',                                  'GCash mobile number'),
('gcash_qr',        '',                                             'GCash QR code image path'),
('currency_symbol', '₱',                                            'Currency symbol displayed across the site'),
('shipping_fee',    '150.00',                                       'Default flat shipping fee'),
('tax_rate',        '0',                                            'Tax rate percentage'),
('cod_enabled',     '1',                                            'Enable Cash on Delivery (1=enabled, 0=disabled)');

SET FOREIGN_KEY_CHECKS = 1;
