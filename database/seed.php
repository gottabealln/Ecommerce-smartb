<?php
/**
 * Seeds the smartb database with the initial sample vendor & products if empty.
 */
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/sample_data.php';

$pdo = getDB();

$count = (int)$pdo->query('SELECT COUNT(*) FROM vendors')->fetchColumn();
if ($count > 0) {
    echo "Database already seeded ({$count} vendor(s) found).\n";
    exit(0);
}

$slug = explode('.', $vendor['subdomain'])[0] ?? 'nordiccraft';

$stmt = $pdo->prepare('
    INSERT INTO vendors (
        subdomain, name, tagline, bio, logo_path, banner_path, logo_initials,
        verified, rating, reviews_count, orders_fulfilled, location,
        response_time, shipping_note, return_policy, contact_email, phone
    ) VALUES (
        :subdomain, :name, :tagline, :bio, :logo_path, :banner_path, :logo_initials,
        :verified, :rating, :reviews_count, :orders_fulfilled, :location,
        :response_time, :shipping_note, :return_policy, :contact_email, :phone
    )
');

$stmt->execute([
    ':subdomain'        => $slug,
    ':name'             => $vendor['name'],
    ':tagline'          => $vendor['tagline'],
    ':bio'              => $vendor['bio'],
    ':logo_path'        => null,
    ':banner_path'      => $vendor['banner_image'],
    ':logo_initials'    => $vendor['logo_initials'],
    ':verified'         => $vendor['verified'] ? 1 : 0,
    ':rating'           => $vendor['rating'],
    ':reviews_count'    => $vendor['reviews_count'],
    ':orders_fulfilled' => $vendor['orders_fulfilled'],
    ':location'         => $vendor['location'],
    ':response_time'    => $vendor['response_time'],
    ':shipping_note'    => $vendor['shipping_note'],
    ':return_policy'    => $vendor['return_policy'],
    ':contact_email'    => $vendor['contact_email'],
    ':phone'            => $vendor['phone'],
]);

$vendorId = (int)$pdo->lastInsertId();

$prodStmt = $pdo->prepare('
    INSERT INTO products (
        vendor_id, name, category, price, original_price, stock,
        rating, reviews, badge, badge_type, image_path, description, is_active
    ) VALUES (
        :vendor_id, :name, :category, :price, :original_price, :stock,
        :rating, :reviews, :badge, :badge_type, :image_path, :description, 1
    )
');

foreach ($products as $p) {
    $prodStmt->execute([
        ':vendor_id'      => $vendorId,
        ':name'           => $p['name'],
        ':category'       => $p['category'],
        ':price'          => $p['price'],
        ':original_price' => $p['original_price'],
        ':stock'          => $p['stock'],
        ':rating'         => $p['rating'],
        ':reviews'        => $p['reviews'],
        ':badge'          => $p['badge'],
        ':badge_type'     => $p['badge_type'],
        ':image_path'     => $p['image'],
        ':description'    => $p['description'],
    ]);
}

echo "Seeded vendor #{$vendorId} ({$vendor['name']}) with " . count($products) . " products.\n";
