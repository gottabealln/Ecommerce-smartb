CREATE DATABASE IF NOT EXISTS `smartb`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `smartb`;

CREATE TABLE IF NOT EXISTS `vendors` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `subdomain` VARCHAR(100) NOT NULL UNIQUE,
    `name` VARCHAR(150) NOT NULL,
    `business_type` VARCHAR(100) NOT NULL DEFAULT 'Online Store',
    `tagline` VARCHAR(255) NOT NULL DEFAULT '',
    `bio` TEXT NULL,
    `logo_path` VARCHAR(255) NULL,
    `banner_path` VARCHAR(255) NULL,
    `logo_initials` VARCHAR(4) NOT NULL DEFAULT 'SB',
    `theme_primary` VARCHAR(7) NOT NULL DEFAULT '#003B95',
    `theme_accent` VARCHAR(7) NOT NULL DEFAULT '#FF7A00',
    `layout_order` VARCHAR(255) NOT NULL DEFAULT 'products,offers_banner,highlights,policies,reviews',
    `verified` TINYINT(1) NOT NULL DEFAULT 1,
    `plan_tier` ENUM('starter','growth','pro') NOT NULL DEFAULT 'starter',
    `billing_cycle` ENUM('monthly','yearly') NOT NULL DEFAULT 'monthly',
    `plan_price` DECIMAL(10,2) NOT NULL DEFAULT 499.00,
    `status` ENUM('active','trial','suspended') NOT NULL DEFAULT 'active',
    `can_analytics` TINYINT(1) NOT NULL DEFAULT 0,
    `can_video` TINYINT(1) NOT NULL DEFAULT 0,
    `can_custom_domain` TINYINT(1) NOT NULL DEFAULT 0,
    `can_unlimited_products` TINYINT(1) NOT NULL DEFAULT 0,
    `can_multi_staff` TINYINT(1) NOT NULL DEFAULT 0,
    `can_zero_fees` TINYINT(1) NOT NULL DEFAULT 0,
    `rating` DECIMAL(2,1) NOT NULL DEFAULT 4.9,
    `reviews_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `orders_fulfilled` VARCHAR(30) NOT NULL DEFAULT '0',
    `location` VARCHAR(150) NOT NULL DEFAULT '',
    `address` VARCHAR(255) NOT NULL DEFAULT '',
    `registered_address` TEXT NULL,
    `gst_number` VARCHAR(40) NOT NULL DEFAULT '',
    `response_time` VARCHAR(100) NOT NULL DEFAULT 'Replies within 2 hrs',
    `business_hours` VARCHAR(120) NOT NULL DEFAULT 'Mon - Sat, 9:00 AM - 8:00 PM',
    `shipping_note` VARCHAR(150) NOT NULL DEFAULT 'Fast nationwide shipping',
    `return_policy` VARCHAR(150) NOT NULL DEFAULT '14-day hassle-free returns',
    `contact_email` VARCHAR(150) NOT NULL DEFAULT '',
    `owner_email` VARCHAR(150) NULL UNIQUE,
    `owner_name` VARCHAR(120) NOT NULL DEFAULT '',
    `password_hash` VARCHAR(255) NULL,
    `phone` VARCHAR(50) NOT NULL DEFAULT '',
    `whatsapp` VARCHAR(50) NOT NULL DEFAULT '',
    `instagram` VARCHAR(150) NOT NULL DEFAULT '',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `products` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `vendor_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(180) NOT NULL,
    `category` VARCHAR(80) NOT NULL DEFAULT 'General',
    `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `original_price` DECIMAL(10,2) NULL,
    `stock` INT UNSIGNED NOT NULL DEFAULT 10,
    `rating` DECIMAL(2,1) NOT NULL DEFAULT 4.9,
    `reviews` INT UNSIGNED NOT NULL DEFAULT 0,
    `badge` VARCHAR(40) NULL,
    `badge_type` ENUM('dark','accent','sale') NULL,
    `image_path` VARCHAR(255) NOT NULL DEFAULT '',
    `description` TEXT NULL,
    `options_json` TEXT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
    `is_new_arrival` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_products_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_media` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT UNSIGNED NOT NULL,
    `media_type` ENUM('image','video') NOT NULL DEFAULT 'image',
    `media_path` VARCHAR(255) NOT NULL,
    `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_media_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_reviews` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT UNSIGNED NOT NULL,
    `reviewer_name` VARCHAR(120) NOT NULL,
    `rating` TINYINT UNSIGNED NOT NULL,
    `comment` TEXT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_review_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `vendor_reviews` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `vendor_id` INT UNSIGNED NOT NULL,
    `reviewer_name` VARCHAR(120) NOT NULL,
    `rating` TINYINT UNSIGNED NOT NULL,
    `comment` TEXT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_review_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `platform_plans` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `tier_key` VARCHAR(32) NOT NULL UNIQUE,
    `label` VARCHAR(80) NOT NULL,
    `subtitle` VARCHAR(255) NOT NULL DEFAULT '',
    `monthly_price` DECIMAL(10,2) NOT NULL DEFAULT 499.00,
    `yearly_price` DECIMAL(10,2) NOT NULL DEFAULT 399.00,
    `is_popular` TINYINT(1) NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `platform_offers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(40) NOT NULL UNIQUE,
    `title` VARCHAR(140) NOT NULL,
    `discount_type` ENUM('percent','flat') NOT NULL DEFAULT 'percent',
    `discount_value` DECIMAL(10,2) NOT NULL DEFAULT 10.00,
    `applicable_tier` VARCHAR(32) NOT NULL DEFAULT 'all',
    `expires_at` DATE NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `show_banner` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `support_messages` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `vendor_id` INT UNSIGNED NOT NULL,
    `sender_role` ENUM('vendor','superadmin') NOT NULL,
    `message` TEXT NOT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sm_vendor` (`vendor_id`, `created_at`),
    CONSTRAINT `fk_sm_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `seller_activity_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `vendor_id` INT UNSIGNED NOT NULL,
    `action_type` VARCHAR(50) NOT NULL,
    `summary` VARCHAR(255) NOT NULL,
    `details` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sal_vendor` (`vendor_id`, `created_at`),
    CONSTRAINT `fk_sal_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `buyers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(160) NOT NULL UNIQUE,
    `phone` VARCHAR(40) NOT NULL DEFAULT '',
    `password_hash` VARCHAR(255) NOT NULL,
    `address_line` VARCHAR(255) NOT NULL DEFAULT '',
    `city` VARCHAR(100) NOT NULL DEFAULT '',
    `state` VARCHAR(100) NOT NULL DEFAULT '',
    `pincode` VARCHAR(20) NOT NULL DEFAULT '',
    `landmark` VARCHAR(160) NOT NULL DEFAULT '',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `order_code` VARCHAR(32) NOT NULL UNIQUE,
    `vendor_id` INT UNSIGNED NOT NULL,
    `buyer_id` INT UNSIGNED NULL,
    `buyer_name` VARCHAR(120) NOT NULL,
    `buyer_email` VARCHAR(160) NOT NULL DEFAULT '',
    `buyer_phone` VARCHAR(40) NOT NULL DEFAULT '',
    `shipping_address` TEXT NOT NULL,
    `city` VARCHAR(100) NOT NULL DEFAULT '',
    `state` VARCHAR(100) NOT NULL DEFAULT '',
    `pincode` VARCHAR(20) NOT NULL DEFAULT '',
    `payment_method` VARCHAR(32) NOT NULL DEFAULT 'cod',
    `total_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('placed','confirmed','packed','shipped','out_for_delivery','delivered','cancelled') NOT NULL DEFAULT 'placed',
    `is_opened` TINYINT(1) NOT NULL DEFAULT 0,
    `courier_name` VARCHAR(80) NOT NULL DEFAULT '',
    `tracking_number` VARCHAR(80) NOT NULL DEFAULT '',
    `tracking_note` VARCHAR(255) NOT NULL DEFAULT '',
    `shipped_at` TIMESTAMP NULL,
    `delivered_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_orders_vendor` (`vendor_id`, `created_at`),
    INDEX `idx_orders_buyer` (`buyer_id`, `created_at`),
    CONSTRAINT `fk_orders_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_orders_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `buyers`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT UNSIGNED NOT NULL,
    `product_id` INT UNSIGNED NULL,
    `product_name` VARCHAR(180) NOT NULL,
    `selected_options` VARCHAR(255) NOT NULL DEFAULT '',
    `unit_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
    `image_path` VARCHAR(255) NOT NULL DEFAULT '',
    INDEX `idx_oi_order` (`order_id`),
    CONSTRAINT `fk_oi_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `store_notifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `vendor_id` INT UNSIGNED NOT NULL,
    `notif_type` ENUM('new_product','stock_update','new_category','custom') NOT NULL DEFAULT 'new_product',
    `title` VARCHAR(180) NOT NULL,
    `body` TEXT NOT NULL,
    `target_url` VARCHAR(255) NOT NULL DEFAULT '',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_sn_vendor` (`vendor_id`, `id`),
    CONSTRAINT `fk_sn_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notification_subscribers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `vendor_id` INT UNSIGNED NOT NULL,
    `subscriber_token` VARCHAR(120) NOT NULL,
    `device_label` VARCHAR(120) NOT NULL DEFAULT 'Web Browser',
    `push_endpoint` TEXT NULL,
    `push_p256dh` VARCHAR(255) NOT NULL DEFAULT '',
    `push_auth` VARCHAR(120) NOT NULL DEFAULT '',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_ns_vendor_token` (`vendor_id`, `subscriber_token`),
    CONSTRAINT `fk_ns_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `vendor_categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `vendor_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `image_path` VARCHAR(255) NULL,
    `description` VARCHAR(255) NOT NULL DEFAULT '',
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_vc_vendor_name` (`vendor_id`, `name`),
    CONSTRAINT `fk_vc_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
