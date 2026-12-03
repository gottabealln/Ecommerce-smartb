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
    `verified` TINYINT(1) NOT NULL DEFAULT 1,
    `rating` DECIMAL(2,1) NOT NULL DEFAULT 4.9,
    `reviews_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `orders_fulfilled` VARCHAR(30) NOT NULL DEFAULT '0',
    `location` VARCHAR(150) NOT NULL DEFAULT '',
    `address` VARCHAR(255) NOT NULL DEFAULT '',
    `response_time` VARCHAR(100) NOT NULL DEFAULT 'Replies within 2 hrs',
    `business_hours` VARCHAR(120) NOT NULL DEFAULT 'Mon - Sat, 9:00 AM - 8:00 PM',
    `shipping_note` VARCHAR(150) NOT NULL DEFAULT 'Fast nationwide shipping',
    `return_policy` VARCHAR(150) NOT NULL DEFAULT '14-day hassle-free returns',
    `contact_email` VARCHAR(150) NOT NULL DEFAULT '',
    `owner_email` VARCHAR(150) NULL UNIQUE,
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
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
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
