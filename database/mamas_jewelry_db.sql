-- ============================================================================
-- Mama's Jewelry Shop Management System (JSMS) - Kumasi, Ghana
-- Database Schema & Realistic Sample Data
-- Compatible with MySQL 8.0+ / MariaDB 10.4+ (XAMPP phpMyAdmin)
-- ============================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

CREATE DATABASE IF NOT EXISTS `mamas_jewelry_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `mamas_jewelry_db`;

-- ----------------------------------------------------------------------------
-- 1. roles
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `system_settings`;
DROP TABLE IF EXISTS `login_attempts`;
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `insurance_claims`;
DROP TABLE IF EXISTS `stock_movements`;
DROP TABLE IF EXISTS `purchase_order_items`;
DROP TABLE IF EXISTS `purchase_orders`;
DROP TABLE IF EXISTS `suppliers`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `sale_items`;
DROP TABLE IF EXISTS `sales`;
DROP TABLE IF EXISTS `order_materials`;
DROP TABLE IF EXISTS `custom_orders`;
DROP TABLE IF EXISTS `jewelry_certifications`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `customers`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `roles`;

CREATE TABLE `roles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(50) NOT NULL,
  `slug` VARCHAR(50) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. users
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` INT UNSIGNED NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `username` VARCHAR(60) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `status` ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
  `last_login_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role_id`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. login_attempts (Brute-force protection)
-- ----------------------------------------------------------------------------
CREATE TABLE `login_attempts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `identifier` VARCHAR(150) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `attempted_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `success` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_login_attempts_lookup` (`identifier`, `ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. customers
-- ----------------------------------------------------------------------------
CREATE TABLE `customers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `customer_code` VARCHAR(30) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(30) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `city` VARCHAR(80) NOT NULL DEFAULT 'Kumasi',
  `ghana_card_no` VARCHAR(40) DEFAULT NULL,
  `consent_data_processing` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Ghana Data Protection Act 2012 (Act 843)',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customers_code` (`customer_code`),
  UNIQUE KEY `uq_customers_phone` (`phone`),
  UNIQUE KEY `uq_customers_email` (`email`),
  KEY `idx_customers_user` (`user_id`),
  KEY `idx_customers_name` (`full_name`),
  CONSTRAINT `fk_customers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_customers_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. categories
-- ----------------------------------------------------------------------------
CREATE TABLE `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `slug` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. products
-- ----------------------------------------------------------------------------
CREATE TABLE `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_code` VARCHAR(30) NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `design_style` VARCHAR(100) DEFAULT NULL,
  `material` VARCHAR(80) NOT NULL DEFAULT 'Gold',
  `gold_purity` VARCHAR(30) DEFAULT NULL COMMENT 'e.g. 916, 750, 999',
  `karat` VARCHAR(20) DEFAULT NULL COMMENT 'e.g. 24K, 22K, 18K, 14K',
  `weight_grams` DECIMAL(8,3) NOT NULL DEFAULT 0.000,
  `gemstone_type` VARCHAR(80) DEFAULT NULL,
  `gemstone_carat` DECIMAL(6,2) DEFAULT NULL,
  `price` DECIMAL(12,2) NOT NULL,
  `cost_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `quantity` INT NOT NULL DEFAULT 0,
  `min_stock_level` INT NOT NULL DEFAULT 3,
  `image_path` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('active','discontinued') NOT NULL DEFAULT 'active',
  `last_sold_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_code` (`product_code`),
  KEY `idx_products_category` (`category_id`),
  KEY `idx_products_stock` (`quantity`, `min_stock_level`),
  KEY `idx_products_name` (`name`),
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. jewelry_certifications
-- ----------------------------------------------------------------------------
CREATE TABLE `jewelry_certifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED DEFAULT NULL,
  `certificate_number` VARCHAR(60) NOT NULL,
  `issuing_body` VARCHAR(120) NOT NULL COMMENT 'e.g. GIA, IGI, Ghana Standards Authority',
  `gemstone_or_metal` VARCHAR(100) NOT NULL,
  `grade_or_purity` VARCHAR(80) NOT NULL,
  `issued_date` DATE DEFAULT NULL,
  `verified_by` INT UNSIGNED DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cert_number` (`certificate_number`),
  KEY `idx_cert_product` (`product_id`),
  CONSTRAINT `fk_cert_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_cert_verifier` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. custom_orders
-- ----------------------------------------------------------------------------
CREATE TABLE `custom_orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_code` VARCHAR(30) NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `goldsmith_id` INT UNSIGNED DEFAULT NULL,
  `jewelry_type` VARCHAR(100) NOT NULL,
  `design_description` TEXT NOT NULL,
  `preferred_materials` VARCHAR(150) NOT NULL,
  `gold_purity` VARCHAR(30) DEFAULT NULL,
  `karat` VARCHAR(20) DEFAULT NULL,
  `gemstone_type` VARCHAR(80) DEFAULT NULL,
  `gemstone_certification` VARCHAR(100) DEFAULT NULL,
  `estimated_weight_grams` DECIMAL(8,3) DEFAULT NULL,
  `actual_weight_grams` DECIMAL(8,3) DEFAULT NULL,
  `estimated_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `final_price` DECIMAL(12,2) DEFAULT NULL,
  `design_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('Pending','Approved','In Progress','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
  `due_date` DATE DEFAULT NULL,
  `completed_at` TIMESTAMP NULL DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_custom_orders_code` (`order_code`),
  KEY `idx_custom_orders_customer` (`customer_id`),
  KEY `idx_custom_orders_goldsmith` (`goldsmith_id`),
  KEY `idx_custom_orders_status` (`status`),
  CONSTRAINT `fk_co_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_co_goldsmith` FOREIGN KEY (`goldsmith_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_co_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. order_materials
-- ----------------------------------------------------------------------------
CREATE TABLE `order_materials` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `custom_order_id` INT UNSIGNED NOT NULL,
  `material_name` VARCHAR(100) NOT NULL,
  `purity_or_grade` VARCHAR(50) DEFAULT NULL,
  `quantity_grams` DECIMAL(8,3) NOT NULL DEFAULT 0.000,
  `unit_cost` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `recorded_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_om_order` (`custom_order_id`),
  CONSTRAINT `fk_om_order` FOREIGN KEY (`custom_order_id`) REFERENCES `custom_orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_om_recorder` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. sales
-- ----------------------------------------------------------------------------
CREATE TABLE `sales` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `receipt_number` VARCHAR(40) NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `attendant_id` INT UNSIGNED NOT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL,
  `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(12,2) NOT NULL,
  `payment_status` ENUM('Pending','Paid','Failed','Refunded') NOT NULL DEFAULT 'Pending',
  `sale_date` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sales_receipt` (`receipt_number`),
  KEY `idx_sales_customer` (`customer_id`),
  KEY `idx_sales_attendant` (`attendant_id`),
  KEY `idx_sales_date` (`sale_date`),
  KEY `idx_sales_status` (`payment_status`),
  CONSTRAINT `fk_sales_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sales_attendant` FOREIGN KEY (`attendant_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. sale_items
-- ----------------------------------------------------------------------------
CREATE TABLE `sale_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sale_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` INT NOT NULL,
  `unit_price` DECIMAL(12,2) NOT NULL,
  `line_total` DECIMAL(12,2) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_si_sale` (`sale_id`),
  KEY `idx_si_product` (`product_id`),
  CONSTRAINT `fk_si_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_si_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. payments
-- ----------------------------------------------------------------------------
CREATE TABLE `payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sale_id` INT UNSIGNED NOT NULL,
  `transaction_ref` VARCHAR(80) NOT NULL,
  `payment_method` ENUM('cash','card','mobile_money','insurance','paystack') NOT NULL,
  `provider` VARCHAR(60) DEFAULT NULL COMMENT 'e.g. Paystack, MTN MoMo, Telecel Cash, Cash',
  `amount` DECIMAL(12,2) NOT NULL,
  `currency` VARCHAR(10) NOT NULL DEFAULT 'GHS',
  `status` ENUM('pending','success','failed') NOT NULL DEFAULT 'pending',
  `gateway_response` TEXT DEFAULT NULL,
  `paid_at` TIMESTAMP NULL DEFAULT NULL,
  `verified_on_server` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payments_ref` (`transaction_ref`),
  KEY `idx_payments_sale` (`sale_id`),
  KEY `idx_payments_status` (`status`),
  CONSTRAINT `fk_payments_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. suppliers
-- ----------------------------------------------------------------------------
CREATE TABLE `suppliers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_code` VARCHAR(30) NOT NULL,
  `company_name` VARCHAR(150) NOT NULL,
  `contact_person` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(30) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `specialty` VARCHAR(120) DEFAULT NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_suppliers_code` (`supplier_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. purchase_orders
-- ----------------------------------------------------------------------------
CREATE TABLE `purchase_orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `po_number` VARCHAR(40) NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `ordered_by` INT UNSIGNED NOT NULL,
  `status` ENUM('Draft','Ordered','Delivered','Cancelled') NOT NULL DEFAULT 'Ordered',
  `total_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `expected_date` DATE DEFAULT NULL,
  `delivered_at` TIMESTAMP NULL DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_po_number` (`po_number`),
  KEY `idx_po_supplier` (`supplier_id`),
  KEY `idx_po_status` (`status`),
  CONSTRAINT `fk_po_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_po_user` FOREIGN KEY (`ordered_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. purchase_order_items
-- ----------------------------------------------------------------------------
CREATE TABLE `purchase_order_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `purchase_order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity_ordered` INT NOT NULL,
  `quantity_received` INT NOT NULL DEFAULT 0,
  `unit_cost` DECIMAL(12,2) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_poi_po` (`purchase_order_id`),
  KEY `idx_poi_product` (`product_id`),
  CONSTRAINT `fk_poi_po` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_poi_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. stock_movements
-- ----------------------------------------------------------------------------
CREATE TABLE `stock_movements` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `movement_type` ENUM('IN','OUT','ADJUSTMENT') NOT NULL,
  `quantity_change` INT NOT NULL,
  `previous_qty` INT NOT NULL,
  `new_qty` INT NOT NULL,
  `reference_type` VARCHAR(40) DEFAULT NULL COMMENT 'sale, purchase_order, manual',
  `reference_id` INT UNSIGNED DEFAULT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `performed_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sm_product` (`product_id`),
  KEY `idx_sm_created` (`created_at`),
  CONSTRAINT `fk_sm_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_sm_user` FOREIGN KEY (`performed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 17. insurance_claims
-- ----------------------------------------------------------------------------
CREATE TABLE `insurance_claims` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `claim_code` VARCHAR(35) NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED DEFAULT NULL,
  `insurance_company` VARCHAR(120) NOT NULL,
  `policy_number` VARCHAR(60) NOT NULL,
  `jewelry_description` TEXT NOT NULL,
  `incident_type` ENUM('Theft','Loss','Damage','Other') NOT NULL DEFAULT 'Damage',
  `incident_date` DATE NOT NULL,
  `claim_amount` DECIMAL(12,2) NOT NULL,
  `approved_amount` DECIMAL(12,2) DEFAULT NULL,
  `settled_amount` DECIMAL(12,2) DEFAULT NULL,
  `supporting_document` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('Pending','Submitted','Approved','Rejected','Settled') NOT NULL DEFAULT 'Pending',
  `decision_notes` TEXT DEFAULT NULL,
  `decision_date` DATE DEFAULT NULL,
  `external_claim_ref` VARCHAR(80) DEFAULT NULL,
  `processed_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_claim_code` (`claim_code`),
  KEY `idx_claims_customer` (`customer_id`),
  KEY `idx_claims_status` (`status`),
  CONSTRAINT `fk_ic_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_ic_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_ic_processor` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 18. notifications
-- ----------------------------------------------------------------------------
CREATE TABLE `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `channel` ENUM('email','sms','in_app') NOT NULL DEFAULT 'in_app',
  `recipient` VARCHAR(150) NOT NULL,
  `subject` VARCHAR(160) NOT NULL,
  `message` TEXT NOT NULL,
  `status` ENUM('queued','sent','failed') NOT NULL DEFAULT 'sent',
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user` (`user_id`),
  KEY `idx_notif_customer` (`customer_id`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_notif_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 19. audit_logs
-- ----------------------------------------------------------------------------
CREATE TABLE `audit_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(100) NOT NULL,
  `entity_type` VARCHAR(60) DEFAULT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `details` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_created` (`created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SAMPLE DATA FOR MAMA'S JEWELRY SHOP (KUMASI, GHANA)
-- Default password for all seeded users: Password123!
-- ============================================================================

INSERT INTO `roles` (`id`, `name`, `slug`, `description`) VALUES
(1, 'Shop Manager / Owner', 'manager', 'Full access to all modules, user management, reports, and approvals.'),
(2, 'Sales Attendant', 'sales_attendant', 'Register customers, process POS sales, record payments, and print receipts.'),
(3, 'Goldsmith / Jeweler', 'goldsmith', 'Manage custom jewelry orders, verify designs, record materials/weights, and update status.'),
(4, 'Inventory Manager', 'inventory_manager', 'Manage jewelry products, stock levels, suppliers, and purchase orders.'),
(5, 'Customer', 'customer', 'View personal profile, submit custom requests, track orders, view receipts, and file insurance claims.');

INSERT INTO `users` (`id`, `role_id`, `full_name`, `username`, `email`, `phone`, `password_hash`, `status`) VALUES
(1, 1, 'Mama Akosua Mensah', 'mama_owner', 'owner@mamasjewelry.com.gh', '+233244100101', '$2y$10$hT2m47kxNI61q6C0w5B4LuW3zn3ufV9k0zF0.MDFdcYYhOqIfK0Z.', 'active'),
(2, 2, 'Kwame Boateng', 'kwame_sales', 'sales@mamasjewelry.com.gh', '+233244100102', '$2y$10$hT2m47kxNI61q6C0w5B4LuW3zn3ufV9k0zF0.MDFdcYYhOqIfK0Z.', 'active'),
(3, 3, 'Kofi Agyemang', 'kofi_goldsmith', 'goldsmith@mamasjewelry.com.gh', '+233244100103', '$2y$10$hT2m47kxNI61q6C0w5B4LuW3zn3ufV9k0zF0.MDFdcYYhOqIfK0Z.', 'active'),
(4, 4, 'Abena Osei-Bonsu', 'abena_inventory', 'inventory@mamasjewelry.com.gh', '+233244100104', '$2y$10$hT2m47kxNI61q6C0w5B4LuW3zn3ufV9k0zF0.MDFdcYYhOqIfK0Z.', 'active'),
(5, 5, 'Yaw Asante', 'yaw_customer', 'yaw.asante@example.com', '+233208551234', '$2y$10$hT2m47kxNI61q6C0w5B4LuW3zn3ufV9k0zF0.MDFdcYYhOqIfK0Z.', 'active'),
(6, 5, 'Efua Owusu', 'efua_customer', 'efua.owusu@example.com', '+233554229876', '$2y$10$hT2m47kxNI61q6C0w5B4LuW3zn3ufV9k0zF0.MDFdcYYhOqIfK0Z.', 'active');

INSERT INTO `customers` (`id`, `user_id`, `customer_code`, `full_name`, `phone`, `email`, `address`, `city`, `ghana_card_no`, `created_by`) VALUES
(1, 5, 'CUST-1001', 'Yaw Asante', '+233208551234', 'yaw.asante@example.com', 'Plot 14, Nhyiaeso Residential Area', 'Kumasi', 'GHA-723491821-4', 2),
(2, 6, 'CUST-1002', 'Efua Owusu', '+233554229876', 'efua.owusu@example.com', 'House 8B, Ahodwo Roundabout', 'Kumasi', 'GHA-882193412-1', 2),
(3, NULL, 'CUST-1003', 'Nana Ama Serwaa', '+233244778899', 'nana.serwaa@example.com', 'Prempeh II Street, Adum', 'Kumasi', 'GHA-619283746-9', 2),
(4, NULL, 'CUST-1004', 'Kojo Darko', '+233277334455', 'kojo.darko@example.com', 'KNUST Campus, Bomso', 'Kumasi', 'GHA-512398475-2', 2);

INSERT INTO `categories` (`id`, `name`, `slug`, `description`) VALUES
(1, 'Rings', 'rings', 'Engagement rings, wedding bands, and Ashanti signet rings'),
(2, 'Necklaces & Pendants', 'necklaces', '22K/18K gold chains and Adinkra symbol pendants'),
(3, 'Bracelets & Bangles', 'bracelets', 'Traditional Ashanti bangles and modern gold bracelets'),
(4, 'Earrings', 'earrings', 'Gold studs, hoops, and gemstone drop earrings'),
(5, 'Bridal Sets', 'bridal-sets', 'Complete traditional and white wedding jewelry sets');

INSERT INTO `products` (`id`, `product_code`, `category_id`, `name`, `description`, `design_style`, `material`, `gold_purity`, `karat`, `weight_grams`, `gemstone_type`, `gemstone_carat`, `price`, `cost_price`, `quantity`, `min_stock_level`, `image_path`, `status`, `last_sold_at`) VALUES
(1, 'JWL-2001', 1, 'Gye Nyame 22K Gold Signet Ring', 'Handcrafted Ashanti 22K gold signet ring featuring the Gye Nyame symbol.', 'Traditional Adinkra', 'Yellow Gold', '916', '22K', 12.500, NULL, NULL, 9800.00, 7600.00, 6, 3, 'uploads/products/jwl-2001.jpg', 'active', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 'JWL-2002', 1, 'Kumasi Royal Diamond Solitaire Ring', '18K yellow gold solitaire engagement ring with GIA certified diamond.', 'Classic Solitaire', 'Yellow Gold', '750', '18K', 5.200, 'Diamond', 0.75, 14500.00, 11200.00, 2, 3, 'uploads/products/jwl-2002.jpg', 'active', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 'JWL-2003', 2, 'Sankofa 22K Gold Pendant & Chain', '22K pure Ashanti gold chain with detailed Sankofa bird pendant.', 'Heritage Adinkra', 'Yellow Gold', '916', '22K', 18.400, NULL, NULL, 15200.00, 12100.00, 5, 2, 'uploads/products/jwl-2003.jpg', 'active', DATE_SUB(NOW(), INTERVAL 4 DAY)),
(4, 'JWL-2004', 3, 'Asantehemaa Twisted Gold Bangle', 'Heavy solid 22K gold twisted bangle crafted in Kumasi.', 'Royal Twisted', 'Yellow Gold', '916', '22K', 28.000, NULL, NULL, 22400.00, 18000.00, 3, 2, 'uploads/products/jwl-2004.jpg', 'active', DATE_SUB(NOW(), INTERVAL 7 DAY)),
(5, 'JWL-2005', 4, 'Emerald & 18K Gold Drop Earrings', 'Elegant 18K gold drop earrings set with natural green emeralds.', 'Contemporary', 'Yellow Gold', '750', '18K', 6.800, 'Emerald', 1.20, 7900.00, 5800.00, 1, 3, 'uploads/products/jwl-2005.jpg', 'active', DATE_SUB(NOW(), INTERVAL 12 DAY)),
(6, 'JWL-2006', 5, 'Ohemaa 24K Bridal Necklace & Earring Set', 'Complete 24K gold bridal suite for traditional Ghanaian engagements.', 'Royal Bridal', 'Yellow Gold', '999', '24K', 45.000, 'Ruby', 2.10, 38500.00, 31000.00, 2, 2, 'uploads/products/jwl-2006.jpg', 'active', DATE_SUB(NOW(), INTERVAL 95 DAY)),
(7, 'JWL-2007', 2, '14K Rose Gold Infinity Bracelet', 'Delicate 14K rose gold infinity bracelet with cubic zirconia accents.', 'Modern Minimalist', 'Rose Gold', '585', '14K', 4.500, 'Zirconia', 0.40, 3200.00, 2100.00, 9, 4, 'uploads/products/jwl-2007.jpg', 'active', NULL);

INSERT INTO `jewelry_certifications` (`product_id`, `certificate_number`, `issuing_body`, `gemstone_or_metal`, `grade_or_purity`, `issued_date`, `verified_by`, `notes`) VALUES
(2, 'GIA-648291047', 'Gemological Institute of America (GIA)', 'Natural Diamond', '0.75ct / VVS2 / Color F', '2026-04-12', 3, 'Laser inscribed girdle verified by goldsmith.'),
(1, 'GSA-AU-916-0041', 'Ghana Standards Authority', '22K Ashanti Gold', '916 Fineness', '2026-05-03', 3, 'Hallmarked at Kumasi assay office.'),
(5, 'IGI-EM-882104', 'International Gemological Institute (IGI)', 'Natural Emerald', '1.20ct / Vivid Green', '2026-06-18', 3, 'Matched pair certification.');

INSERT INTO `custom_orders` (`id`, `order_code`, `customer_id`, `goldsmith_id`, `jewelry_type`, `design_description`, `preferred_materials`, `gold_purity`, `karat`, `gemstone_type`, `gemstone_certification`, `estimated_weight_grams`, `actual_weight_grams`, `estimated_price`, `final_price`, `design_verified`, `status`, `due_date`, `completed_at`, `created_by`) VALUES
(1, 'ORD-3001', 1, 3, 'Wedding Band Pair', 'Matching 22K gold wedding bands with engraved Kente geometric pattern.', '22K Yellow Gold', '916', '22K', 'None', 'GSA Hallmark', 16.000, NULL, 13800.00, NULL, 1, 'In Progress', DATE_ADD(CURDATE(), INTERVAL 10 DAY), NULL, 2),
(2, 'ORD-3002', 2, 3, 'Custom Pendant', 'Adinkra Dwennimmen pendant in 18K gold with sapphire centerpiece.', '18K Yellow Gold + Sapphire', '750', '18K', 'Blue Sapphire', 'IGI Certified', 9.500, 9.650, 8900.00, 9100.00, 1, 'Completed', DATE_SUB(CURDATE(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 4 DAY), 2),
(3, 'ORD-3003', 3, NULL, 'Engagement Ring', 'Oval halo diamond ring in 18K white gold, ring size N.', '18K White Gold + Diamond', '750', '18K', 'Diamond', 'GIA Required', 5.500, NULL, 16500.00, NULL, 0, 'Pending', DATE_ADD(CURDATE(), INTERVAL 21 DAY), NULL, 5);

INSERT INTO `order_materials` (`custom_order_id`, `material_name`, `purity_or_grade`, `quantity_grams`, `unit_cost`, `recorded_by`) VALUES
(1, '22K Refined Ashanti Gold', '916 Fineness', 16.500, 680.00, 3),
(2, '18K Gold Alloy', '750 Fineness', 9.650, 540.00, 3),
(2, 'Natural Blue Sapphire (0.6ct)', 'IGI Grade A', 0.120, 1800.00, 3);

INSERT INTO `sales` (`id`, `receipt_number`, `customer_id`, `attendant_id`, `subtotal`, `discount_amount`, `tax_amount`, `total_amount`, `payment_status`, `sale_date`, `notes`) VALUES
(1, 'RCP-20261201-001', 1, 2, 9800.00, 300.00, 0.00, 9500.00, 'Paid', DATE_SUB(NOW(), INTERVAL 5 DAY), 'Walk-in purchase at Adum showroom'),
(2, 'RCP-20261205-002', 2, 2, 14500.00, 0.00, 0.00, 14500.00, 'Paid', DATE_SUB(NOW(), INTERVAL 2 DAY), 'Paid via Paystack Sandbox'),
(3, 'RCP-20261210-003', 4, 2, 15200.00, 200.00, 0.00, 15000.00, 'Paid', DATE_SUB(NOW(), INTERVAL 1 DAY), 'MTN Mobile Money payment');

INSERT INTO `sale_items` (`sale_id`, `product_id`, `quantity`, `unit_price`, `line_total`) VALUES
(1, 1, 1, 9800.00, 9800.00),
(2, 2, 1, 14500.00, 14500.00),
(3, 3, 1, 15200.00, 15200.00);

INSERT INTO `payments` (`sale_id`, `transaction_ref`, `payment_method`, `provider`, `amount`, `currency`, `status`, `gateway_response`, `paid_at`, `verified_on_server`) VALUES
(1, 'MJS-CASH-20261201001', 'cash', 'Cash Counter', 9500.00, 'GHS', 'success', 'Cash received in full by Kwame Boateng', DATE_SUB(NOW(), INTERVAL 5 DAY), 1),
(2, 'PSK-TEST-20261205002', 'paystack', 'Paystack Sandbox', 14500.00, 'GHS', 'success', 'Verified via Paystack API / Sandbox', DATE_SUB(NOW(), INTERVAL 2 DAY), 1),
(3, 'MOMO-20261210003', 'mobile_money', 'MTN Mobile Money', 15000.00, 'GHS', 'success', 'MTN MoMo Merchant Ref #884120', DATE_SUB(NOW(), INTERVAL 1 DAY), 1);

INSERT INTO `suppliers` (`id`, `supplier_code`, `company_name`, `contact_person`, `phone`, `email`, `address`, `specialty`, `status`) VALUES
(1, 'SUP-01', 'Obuasi Fine Gold Refinery Ltd.', 'Kwadwo Appiah', '+233244901122', 'supply@obuasigold.com.gh', 'Obuasi Industrial Area, Ashanti', '24K & 22K Refined Gold Bullion', 'active'),
(2, 'SUP-02', 'Accra Diamond & Gemstones Co.', 'Maame Efua Dadzie', '+233302551100', 'sales@accragems.com.gh', 'Osu Oxford Street, Accra', 'GIA Certified Diamonds & Emeralds', 'active');

INSERT INTO `purchase_orders` (`id`, `po_number`, `supplier_id`, `ordered_by`, `status`, `total_cost`, `expected_date`, `delivered_at`, `notes`) VALUES
(1, 'PO-2026-001', 1, 4, 'Delivered', 30400.00, DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_SUB(NOW(), INTERVAL 9 DAY), 'Quarterly 22K signet ring restock'),
(2, 'PO-2026-002', 2, 4, 'Ordered', 22400.00, DATE_ADD(CURDATE(), INTERVAL 7 DAY), NULL, 'Urgent restock for solitaire rings and emerald earrings');

INSERT INTO `purchase_order_items` (`purchase_order_id`, `product_id`, `quantity_ordered`, `quantity_received`, `unit_cost`) VALUES
(1, 1, 4, 4, 7600.00),
(2, 2, 2, 0, 11200.00);

INSERT INTO `stock_movements` (`product_id`, `movement_type`, `quantity_change`, `previous_qty`, `new_qty`, `reference_type`, `reference_id`, `reason`, `performed_by`) VALUES
(1, 'IN', 4, 3, 7, 'purchase_order', 1, 'Delivery confirmed for PO-2026-001', 4),
(1, 'OUT', -1, 7, 6, 'sale', 1, 'Sold on receipt RCP-20261201-001', 2),
(2, 'OUT', -1, 3, 2, 'sale', 2, 'Sold on receipt RCP-20261205-002', 2),
(3, 'OUT', -1, 6, 5, 'sale', 3, 'Sold on receipt RCP-20261210-003', 2);

INSERT INTO `insurance_claims` (`id`, `claim_code`, `customer_id`, `product_id`, `insurance_company`, `policy_number`, `jewelry_description`, `incident_type`, `incident_date`, `claim_amount`, `approved_amount`, `settled_amount`, `status`, `decision_notes`, `decision_date`, `external_claim_ref`, `processed_by`) VALUES
(1, 'CLM-5001', 1, 1, 'Enterprise Insurance Ghana', 'ENT-JWL-99210', 'Gye Nyame 22K Gold Signet Ring - clasp & band bent accidentally', 'Damage', DATE_SUB(CURDATE(), INTERVAL 14 DAY), 2500.00, 2200.00, NULL, 'Approved', 'Approved by Enterprise Insurance Sandbox assessor.', DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'ENT-SBX-77120', 1),
(2, 'CLM-5002', 2, 2, 'SIC Insurance Company Ltd.', 'SIC-LUX-44102', 'Kumasi Royal Diamond Solitaire Ring - stone loosened during travel', 'Damage', DATE_SUB(CURDATE(), INTERVAL 4 DAY), 4200.00, NULL, NULL, 'Submitted', 'Submitted to SIC Insurance sandbox for review.', NULL, 'SIC-SBX-33910', 1);

INSERT INTO `notifications` (`user_id`, `customer_id`, `channel`, `recipient`, `subject`, `message`, `status`, `is_read`) VALUES
(4, NULL, 'in_app', 'abena_inventory', 'Low Stock Alert: JWL-2002', 'Kumasi Royal Diamond Solitaire Ring is below minimum stock level (2 remaining).', 'sent', 0),
(4, NULL, 'in_app', 'abena_inventory', 'Low Stock Alert: JWL-2005', 'Emerald & 18K Gold Drop Earrings is below minimum stock level (1 remaining).', 'sent', 0),
(5, 1, 'email', 'yaw.asante@example.com', 'Insurance Claim CLM-5001 Approved', 'Your claim CLM-5001 has been approved for GHS 2,200.00.', 'sent', 0);

INSERT INTO `audit_logs` (`user_id`, `action`, `entity_type`, `entity_id`, `details`, `ip_address`) VALUES
(1, 'SYSTEM_SEED', 'database', NULL, 'Initial database schema and Kumasi sample data loaded.', '127.0.0.1'),
(2, 'SALE_COMPLETED', 'sales', 2, 'Processed sale RCP-20261205-002 for GHS 14,500.00 via Paystack Sandbox.', '127.0.0.1');

CREATE TABLE `system_settings` (
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT DEFAULT NULL,
  `updated_by` INT UNSIGNED DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`),
  CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `system_settings` (`setting_key`, `setting_value`) VALUES
('app_name', 'Mama''s Jewelry Shop MS'),
('shop_name', 'Mama''s Jewelry Shop'),
('sidebar_title', 'Mama''s Jewelry'),
('sidebar_tagline', 'KUMASI • GHANA'),
('shop_location', 'Adum, Kumasi, Ghana'),
('shop_address', 'Prempeh II Street, Adum, Kumasi, Ghana'),
('shop_phone', '+233 24 410 0101'),
('shop_email', 'owner@mamasjewelry.com.gh'),
('currency_symbol', 'GHS'),
('login_subtitle', 'Kumasi, Ghana • Management System'),
('show_demo_accounts', '1'),
('sidebar_badge_text', 'DPA Act 843 Compliant'),
('footer_left_text', 'Mama''s Jewelry Shop Management System — Kumasi, Ghana.'),
('footer_right_text', ''),
('receipt_footer_note', 'Thank you for choosing Mama''s Jewelry Shop, Kumasi. All gold & gemstones are hallmarked and certified.'),
('insurance_banner_text', 'Connected to Simulated Ghanaian Insurer Sandbox (Enterprise / SIC Insurance Integration-Ready Interface).'),
('attendant_max_discount_pct', '5'),
('slow_moving_days', '60');

COMMIT;
