<?php
require_once dirname(__DIR__) . '/includes/db.php';
$pdo = getDB();

$stores = [
    [
        'subdomain'        => 'velvetbean',
        'name'             => 'Velvet Bean Roasters',
        'business_type'    => 'Specialty Coffee & Bakery',
        'tagline'          => 'Small-batch single-origin Arabica roasted fresh every Tuesday.',
        'bio'              => 'Estate-grown Chikmagalur & Coorg coffee beans, pour-over brewers, and artisanal coffee gift boxes shipped nationwide from our roastery.',
        'logo_path'        => 'uploads/store/velvetbean_logo.svg',
        'banner_path'      => 'https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?auto=format&fit=crop&w=1600&q=80',
        'logo_initials'    => 'VB',
        'theme_primary'    => '#14532D',
        'theme_accent'     => '#D97706',
        'rating'           => 4.9,
        'reviews_count'    => 128,
        'orders_fulfilled' => '1.8k+',
        'location'         => 'Kochi, Kerala',
        'address'          => '18 Panampilly Nagar, Kochi, Kerala',
        'response_time'    => 'Replies within 1 hr',
        'business_hours'   => 'Daily, 8:00 AM - 9:00 PM',
        'shipping_note'    => 'Free shipping over ₹799',
        'return_policy'    => 'Freshness guarantee',
        'contact_email'    => 'brew@velvetbean.example.com',
        'owner_email'      => 'seller@velvetbean.com',
        'phone'            => '+91 98470 11223',
        'whatsapp'         => '+919847011223',
        'instagram'        => '@velvetbeanroasters',
        'products'         => [
            ['Malabar Gold Single-Origin Beans (500g)', 'Coffee Beans', 649, 799, 32, 'Bestseller', 'dark', 'https://images.unsplash.com/photo-1559056199-641a0ac8b55e?auto=format&fit=crop&w=800&q=80', 'Medium-dark roast with notes of toasted hazelnut, dark chocolate, and jaggery sweetness.'],
            ['Cold Brew Concentrate Bottle (750ml)', 'Cold Brew', 499, 599, 18, 'New', 'accent', 'https://images.unsplash.com/photo-1461023058943-07fcbe16d735?auto=format&fit=crop&w=800&q=80', '18-hour slow-steeped Chikmagalur cold brew concentrate. Makes up to 10 café-style iced coffees.'],
            ['Gooseneck Matte Pour-Over Kettle', 'Brew Gear', 1899, 2499, 11, '-24%', 'sale', 'https://images.unsplash.com/photo-1517668808822-9ebb02f2a0e6?auto=format&fit=crop&w=800&q=80', 'Precision stainless-steel gooseneck kettle with built-in thermometer for controlled blooming.'],
            ['Artisanal Coffee Tasting Gift Box', 'Gift Sets', 1299, 1599, 25, 'Top Rated', 'dark', 'https://images.unsplash.com/photo-1511920170033-f8396924c348?auto=format&fit=crop&w=800&q=80', 'Three 150g single-estate micro-lots packed in a keepsake kraft gift box.'],
        ],
        'reviews'          => [
            ['Nikhil K.', 5, 'The Malabar Gold aroma fills the entire kitchen! Freshly roasted date printed on the bag.'],
            ['Divya S.', 5, 'Ordered the tasting gift box for my brother—super fast delivery and lovely emerald theme!'],
        ],
    ],
    [
        'subdomain'        => 'crimsonwear',
        'name'             => 'Crimson Street Studio',
        'business_type'    => 'Urban Streetwear & Sneakers',
        'tagline'          => 'Heavyweight organic cotton drops & limited-edition essentials.',
        'bio'              => 'Independent Indian streetwear label crafting 280 GSM oversized tees, structured caps, and everyday utility bags in small numbered batches.',
        'logo_path'        => 'uploads/store/crimsonwear_logo.svg',
        'banner_path'      => 'https://images.unsplash.com/photo-1441986300917-64674bd600d8?auto=format&fit=crop&w=1600&q=80',
        'logo_initials'    => 'CW',
        'theme_primary'    => '#881337',
        'theme_accent'     => '#F43F5E',
        'rating'           => 4.8,
        'reviews_count'    => 214,
        'orders_fulfilled' => '3.1k+',
        'location'         => 'Mumbai, Maharashtra',
        'address'          => '14 Bandra West, Linking Road, Mumbai',
        'response_time'    => 'Replies within 30 mins',
        'business_hours'   => 'Mon - Sun, 11:00 AM - 9:30 PM',
        'shipping_note'    => 'Free express shipping over ₹1,499',
        'return_policy'    => '7-day easy size exchange',
        'contact_email'    => 'drops@crimsonwear.example.com',
        'owner_email'      => 'seller@crimsonwear.com',
        'phone'            => '+91 98201 55678',
        'whatsapp'         => '+919820155678',
        'instagram'        => '@crimsonstreetstudio',
        'products'         => [
            ['280 GSM Oversized Graphic Hoodie', 'Hoodies', 2199, 2899, 14, 'Bestseller', 'dark', 'https://images.unsplash.com/photo-1556821840-3a63f95609a7?auto=format&fit=crop&w=800&q=80', 'Boxy drop-shoulder fleece hoodie in brushed French terry cotton with embroidered chest crest.'],
            ['Essential Heavyweight Oversized Tee', 'Tees', 999, 1299, 40, '-23%', 'sale', 'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=800&q=80', 'Pre-shrunk 100% combed cotton tee with thick ribbed collar that holds its shape wash after wash.'],
            ['Structured Corduroy Dad Cap', 'Caps', 699, null, 28, 'New', 'accent', 'https://images.unsplash.com/photo-1588850561407-ed78c282e89b?auto=format&fit=crop&w=800&q=80', 'Soft 8-wale corduroy cap with tonal stitching and antique brass buckle strap.'],
            ['Ripstop Utility Crossbody Sling', 'Bags', 1499, 1899, 9, 'Sale', 'sale', 'https://images.unsplash.com/photo-1548036328-c9fa89d128fa?auto=format&fit=crop&w=800&q=80', 'Water-resistant ripstop nylon sling with quick-release magnetic buckle and 3 zippered pockets.'],
        ],
        'reviews'          => [
            ['Arjun M.', 5, 'The 280 GSM hoodie fabric is crazy thick and comfortable. Best drop I bought this year!'],
            ['Tara D.', 5, 'Size exchange was super smooth and the Crimson branding looks fire.'],
        ],
    ],
];

$hash = password_hash('password123', PASSWORD_DEFAULT);

foreach ($stores as $s) {
    $chk = $pdo->prepare('SELECT id FROM vendors WHERE subdomain = ? LIMIT 1');
    $chk->execute([$s['subdomain']]);
    if ($chk->fetch()) {
        echo "Store {$s['subdomain']} already exists.\n";
        continue;
    }

    $ins = $pdo->prepare('
        INSERT INTO vendors (
            subdomain, name, business_type, tagline, bio, logo_path, banner_path,
            logo_initials, theme_primary, theme_accent, verified, rating,
            reviews_count, orders_fulfilled, location, address, response_time,
            business_hours, shipping_note, return_policy, contact_email,
            owner_email, password_hash, phone, whatsapp, instagram
        ) VALUES (
            :subdomain, :name, :business_type, :tagline, :bio, :logo_path, :banner_path,
            :logo_initials, :theme_primary, :theme_accent, 1, :rating,
            :reviews_count, :orders_fulfilled, :location, :address, :response_time,
            :business_hours, :shipping_note, :return_policy, :contact_email,
            :owner_email, :password_hash, :phone, :whatsapp, :instagram
        )
    ');
    $ins->execute([
        ':subdomain'        => $s['subdomain'],
        ':name'             => $s['name'],
        ':business_type'    => $s['business_type'],
        ':tagline'          => $s['tagline'],
        ':bio'              => $s['bio'],
        ':logo_path'        => $s['logo_path'],
        ':banner_path'      => $s['banner_path'],
        ':logo_initials'    => $s['logo_initials'],
        ':theme_primary'    => $s['theme_primary'],
        ':theme_accent'     => $s['theme_accent'],
        ':rating'           => $s['rating'],
        ':reviews_count'    => $s['reviews_count'],
        ':orders_fulfilled' => $s['orders_fulfilled'],
        ':location'         => $s['location'],
        ':address'          => $s['address'],
        ':response_time'    => $s['response_time'],
        ':business_hours'   => $s['business_hours'],
        ':shipping_note'    => $s['shipping_note'],
        ':return_policy'    => $s['return_policy'],
        ':contact_email'    => $s['contact_email'],
        ':owner_email'      => $s['owner_email'],
        ':password_hash'    => $hash,
        ':phone'            => $s['phone'],
        ':whatsapp'         => $s['whatsapp'],
        ':instagram'        => $s['instagram'],
    ]);
    $vid = (int)$pdo->lastInsertId();

    $pIns = $pdo->prepare('
        INSERT INTO products (vendor_id, name, category, price, original_price, stock, rating, reviews, badge, badge_type, image_path, description, is_active)
        VALUES (?, ?, ?, ?, ?, ?, 4.9, 24, ?, ?, ?, ?, 1)
    ');
    foreach ($s['products'] as $p) {
        $pIns->execute([$vid, $p[0], $p[1], $p[2], $p[3], $p[4], $p[5], $p[6], $p[7], $p[8]]);
    }

    $rIns = $pdo->prepare('INSERT INTO vendor_reviews (vendor_id, reviewer_name, rating, comment) VALUES (?, ?, ?, ?)');
    foreach ($s['reviews'] as $r) {
        $rIns->execute([$vid, $r[0], $r[1], $r[2]]);
    }

    echo "Created store #{$vid}: {$s['name']} (?store={$s['subdomain']}) [{$s['theme_primary']} / {$s['theme_accent']}]\n";
}
