<?php
/**
 * SmartB Database Connection (PDO) & Helpers
 * - Uses MySQL when DB_HOST is configured or on local XAMPP (127.0.0.1).
 * - Automatically falls back to an auto-seeded SQLite database on cloud hosts
 *   (like Render) when no external MySQL DB_HOST is configured yet!
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'smartb');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $isCloudWithoutMySQL = (getenv('RENDER') || getenv('RAILWAY_ENVIRONMENT')) && !getenv('DB_HOST');

    if (!$isCloudWithoutMySQL) {
        try {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            if (getenv('DB_SSL') === '1' || getenv('DB_SSL') === 'true') {
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
                $options[PDO::MYSQL_ATTR_SSL_CA] = getenv('DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt';
            }
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            return $pdo;
        } catch (PDOException $e) {
            // If MySQL is explicitly configured via DB_HOST, surface the error clearly;
            // otherwise fall back to embedded SQLite so cloud previews work out of the box.
            if (getenv('DB_HOST')) {
                throw $e;
            }
        }
    }

    // Embedded SQLite fallback (works out-of-the-box on Render with zero external DB setup)
    $sqlitePath = getenv('SQLITE_PATH') ?: (sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'smartb_live.sqlite');
    $pdo = new PDO('sqlite:' . $sqlitePath, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON;');
    initSQLiteIfNeeded($pdo);

    return $pdo;
}

function initSQLiteIfNeeded(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS vendors (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            subdomain TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            business_type TEXT NOT NULL DEFAULT 'Online Store',
            tagline TEXT NOT NULL DEFAULT '',
            bio TEXT,
            logo_path TEXT,
            banner_path TEXT,
            logo_initials TEXT NOT NULL DEFAULT 'SB',
            theme_primary TEXT NOT NULL DEFAULT '#003B95',
            theme_accent TEXT NOT NULL DEFAULT '#FF7A00',
            layout_order TEXT NOT NULL DEFAULT 'products,offers_banner,highlights,policies,reviews',
            verified INTEGER NOT NULL DEFAULT 1,
            plan_tier TEXT NOT NULL DEFAULT 'starter',
            billing_cycle TEXT NOT NULL DEFAULT 'monthly',
            plan_price REAL NOT NULL DEFAULT 499.00,
            status TEXT NOT NULL DEFAULT 'active',
            can_analytics INTEGER NOT NULL DEFAULT 0,
            can_video INTEGER NOT NULL DEFAULT 0,
            can_custom_domain INTEGER NOT NULL DEFAULT 0,
            can_unlimited_products INTEGER NOT NULL DEFAULT 0,
            can_multi_staff INTEGER NOT NULL DEFAULT 0,
            can_zero_fees INTEGER NOT NULL DEFAULT 0,
            rating REAL NOT NULL DEFAULT 4.9,
            reviews_count INTEGER NOT NULL DEFAULT 0,
            orders_fulfilled TEXT NOT NULL DEFAULT '0',
            location TEXT NOT NULL DEFAULT '',
            address TEXT NOT NULL DEFAULT '',
            registered_address TEXT,
            gst_number TEXT NOT NULL DEFAULT '',
            response_time TEXT NOT NULL DEFAULT 'Replies within 2 hrs',
            business_hours TEXT NOT NULL DEFAULT 'Mon - Sat, 9:00 AM - 8:00 PM',
            shipping_note TEXT NOT NULL DEFAULT 'Free shipping over ₹999',
            return_policy TEXT NOT NULL DEFAULT '14-day hassle-free returns',
            contact_email TEXT NOT NULL DEFAULT '',
            owner_email TEXT UNIQUE,
            owner_name TEXT NOT NULL DEFAULT '',
            password_hash TEXT,
            phone TEXT NOT NULL DEFAULT '',
            whatsapp TEXT NOT NULL DEFAULT '',
            instagram TEXT NOT NULL DEFAULT '',
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            vendor_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            category TEXT NOT NULL DEFAULT 'General',
            price REAL NOT NULL DEFAULT 0,
            original_price REAL,
            stock INTEGER NOT NULL DEFAULT 10,
            rating REAL NOT NULL DEFAULT 4.9,
            reviews INTEGER NOT NULL DEFAULT 0,
            badge TEXT,
            badge_type TEXT,
            image_path TEXT NOT NULL DEFAULT '',
            description TEXT,
            options_json TEXT,
            is_active INTEGER NOT NULL DEFAULT 1,
            is_featured INTEGER NOT NULL DEFAULT 0,
            is_new_arrival INTEGER NOT NULL DEFAULT 0,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS product_media (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NOT NULL,
            media_type TEXT NOT NULL DEFAULT 'image',
            media_path TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS product_reviews (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NOT NULL,
            reviewer_name TEXT NOT NULL,
            rating INTEGER NOT NULL,
            comment TEXT NOT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS vendor_reviews (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            vendor_id INTEGER NOT NULL,
            reviewer_name TEXT NOT NULL,
            rating INTEGER NOT NULL,
            comment TEXT NOT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS platform_plans (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tier_key TEXT NOT NULL UNIQUE,
            label TEXT NOT NULL,
            subtitle TEXT NOT NULL DEFAULT '',
            monthly_price REAL NOT NULL DEFAULT 499.00,
            yearly_price REAL NOT NULL DEFAULT 399.00,
            is_popular INTEGER NOT NULL DEFAULT 0,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS platform_offers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            discount_type TEXT NOT NULL DEFAULT 'percent',
            discount_value REAL NOT NULL DEFAULT 10.00,
            applicable_tier TEXT NOT NULL DEFAULT 'all',
            expires_at TEXT,
            is_active INTEGER NOT NULL DEFAULT 1,
            show_banner INTEGER NOT NULL DEFAULT 0,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS support_messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            vendor_id INTEGER NOT NULL,
            sender_role TEXT NOT NULL,
            message TEXT NOT NULL,
            is_read INTEGER NOT NULL DEFAULT 0,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS seller_activity_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            vendor_id INTEGER NOT NULL,
            action_type TEXT NOT NULL,
            summary TEXT NOT NULL,
            details TEXT,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS buyers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            phone TEXT NOT NULL DEFAULT '',
            password_hash TEXT NOT NULL,
            address_line TEXT NOT NULL DEFAULT '',
            city TEXT NOT NULL DEFAULT '',
            state TEXT NOT NULL DEFAULT '',
            pincode TEXT NOT NULL DEFAULT '',
            landmark TEXT NOT NULL DEFAULT '',
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_code TEXT NOT NULL UNIQUE,
            vendor_id INTEGER NOT NULL,
            buyer_id INTEGER,
            buyer_name TEXT NOT NULL,
            buyer_email TEXT NOT NULL DEFAULT '',
            buyer_phone TEXT NOT NULL DEFAULT '',
            shipping_address TEXT NOT NULL,
            city TEXT NOT NULL DEFAULT '',
            state TEXT NOT NULL DEFAULT '',
            pincode TEXT NOT NULL DEFAULT '',
            payment_method TEXT NOT NULL DEFAULT 'cod',
            total_amount REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'placed',
            is_opened INTEGER NOT NULL DEFAULT 0,
            courier_name TEXT NOT NULL DEFAULT '',
            tracking_number TEXT NOT NULL DEFAULT '',
            tracking_note TEXT NOT NULL DEFAULT '',
            shipped_at TEXT,
            delivered_at TEXT,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE,
            FOREIGN KEY (buyer_id) REFERENCES buyers(id) ON DELETE SET NULL
        );

        CREATE TABLE IF NOT EXISTS order_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            product_id INTEGER,
            product_name TEXT NOT NULL,
            selected_options TEXT NOT NULL DEFAULT '',
            unit_price REAL NOT NULL DEFAULT 0,
            quantity INTEGER NOT NULL DEFAULT 1,
            image_path TEXT NOT NULL DEFAULT '',
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS store_notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            vendor_id INTEGER NOT NULL,
            notif_type TEXT NOT NULL DEFAULT 'new_product',
            title TEXT NOT NULL,
            body TEXT NOT NULL,
            target_url TEXT NOT NULL DEFAULT '',
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS notification_subscribers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            vendor_id INTEGER NOT NULL,
            subscriber_token TEXT NOT NULL,
            device_label TEXT NOT NULL DEFAULT 'Web Browser',
            push_endpoint TEXT,
            push_p256dh TEXT NOT NULL DEFAULT '',
            push_auth TEXT NOT NULL DEFAULT '',
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (vendor_id, subscriber_token),
            FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS vendor_categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            vendor_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            image_path TEXT,
            description TEXT NOT NULL DEFAULT '',
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (vendor_id, name),
            FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
        );
    ");

    if ((int)$pdo->query('SELECT COUNT(*) FROM buyers')->fetchColumn() === 0) {
        $bIns = $pdo->prepare('INSERT INTO buyers (name, email, phone, password_hash, address_line, city, state, pincode, landmark) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $bIns->execute(['Aarav Menon', 'buyer@smartb.com', '+91 98450 22334', password_hash('buyer123', PASSWORD_DEFAULT), 'Flat 402, Palm Grove Residency, Indiranagar 12th Main', 'Bengaluru', 'Karnataka', '560038', 'Near Metro Station']);
    }

    if ((int)$pdo->query('SELECT COUNT(*) FROM platform_plans')->fetchColumn() === 0) {
        $plIns = $pdo->prepare('INSERT INTO platform_plans (tier_key, label, subtitle, monthly_price, yearly_price, is_popular) VALUES (?, ?, ?, ?, ?, ?)');
        $plIns->execute(['starter', 'Starter', 'Everything you need to launch your first online storefront.', 499.00, 399.00, 0]);
        $plIns->execute(['growth', 'Growth', 'For growing brands scaling catalogs, offers & analytics.', 1299.00, 999.00, 1]);
        $plIns->execute(['pro', 'Pro Brand', 'Full white-label power with multi-staff & zero fees.', 2999.00, 2399.00, 0]);
    }

    if ((int)$pdo->query('SELECT COUNT(*) FROM platform_offers')->fetchColumn() === 0) {
        $ofIns = $pdo->prepare('INSERT INTO platform_offers (code, title, discount_type, discount_value, applicable_tier, expires_at, is_active, show_banner) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $ofIns->execute(['LAUNCH20', 'Festive Launch Offer — 20% Off All Plans', 'percent', 20.00, 'all', date('Y-m-d', strtotime('+30 days')), 1, 1]);
        $ofIns->execute(['GROW500', 'Flat ₹500 Off on Growth Annual', 'flat', 500.00, 'growth', date('Y-m-d', strtotime('+45 days')), 1, 0]);
    }

    if ((int)$pdo->query('SELECT COUNT(*) FROM vendors')->fetchColumn() > 0) {
        return;
    }

    // Seed initial starter stores so Render deployment is immediately alive
    $hash = password_hash('password123', PASSWORD_DEFAULT);
    $vIns = $pdo->prepare('
        INSERT INTO vendors (
            subdomain, name, business_type, tagline, bio, logo_path, banner_path,
            logo_initials, theme_primary, theme_accent, verified,
            plan_tier, billing_cycle, plan_price, status,
            can_analytics, can_video, can_custom_domain, can_unlimited_products, can_multi_staff, can_zero_fees,
            rating, reviews_count, orders_fulfilled, location, address, response_time,
            business_hours, shipping_note, return_policy, contact_email,
            owner_email, password_hash, phone, whatsapp, instagram
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');

    $pIns = $pdo->prepare('
        INSERT INTO products (vendor_id, name, category, price, original_price, stock, rating, reviews, badge, badge_type, image_path, description, is_active, is_featured, is_new_arrival)
        VALUES (?, ?, ?, ?, ?, ?, 4.9, 32, ?, ?, ?, ?, 1, 1, 1)
    ');

    $vrIns = $pdo->prepare('INSERT INTO vendor_reviews (vendor_id, reviewer_name, rating, comment) VALUES (?, ?, ?, ?)');

    // 1. Nordic Craft Studio (Pro Brand Yearly)
    $vIns->execute([
        'nordiccraft', 'Nordic Craft Studio', 'Design & Lifestyle Store',
        'Minimalist everyday carry, desk essentials & modern home objects.',
        'We design and curate tactile, long-lasting workspace and lifestyle pieces crafted in small batches with sustainable materials.',
        null, 'https://images.unsplash.com/photo-1618221195710-dd6b41faaea6?auto=format&fit=crop&w=1600&q=80',
        'NC', '#003B95', '#FF7A00',
        'pro', 'yearly', 2399.00, 'active', 1, 1, 1, 1, 1, 1,
        4.9, 342, '2.4k+', 'Bengaluru, India',
        '42 Indiranagar 100ft Road, Bengaluru', 'Replies within 2 hrs', 'Mon - Sat, 10:00 AM - 8:00 PM',
        'Free shipping over ₹999', '14-day hassle-free returns', 'hello@nordiccraft.example.com',
        'seller@nordiccraft.com', $hash, '+91 98765 43210', '+919876543210', '@nordiccraftstudio'
    ]);
    $v1 = (int)$pdo->lastInsertId();
    $pIns->execute([$v1, 'Oak & Aluminum Desk Shelf', 'Workspace', 2499, 3299, 14, 'Bestseller', 'dark', 'https://images.unsplash.com/photo-1593642632559-0c6d3fc62b89?auto=format&fit=crop&w=800&q=80', 'Hand-finished solid white oak monitor riser with anodized matte aluminum legs.']);
    $pIns->execute([$v1, 'Studio Matte Wireless Headphones', 'Audio', 3999, 4999, 9, 'New', 'accent', 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=800&q=80', 'Active noise-cancelling over-ear headphones with 40-hour battery life.']);
    $pIns->execute([$v1, 'Halo Warm Ambient Desk Lamp', 'Lighting', 1499, 1999, 22, '-25%', 'sale', 'https://images.unsplash.com/photo-1507473885765-e6ed057f782c?auto=format&fit=crop&w=800&q=80', 'Stepless touch-dimmable architectural lamp with warm LED diffusion.']);
    $pIns->execute([$v1, 'Full-Grain Leather Tech Pouch', 'Accessories', 1399, null, 18, 'New', 'accent', 'https://images.unsplash.com/photo-1553062407-98eeb64c6a62?auto=format&fit=crop&w=800&q=80', 'Structured vegetable-tanned leather cable & tech organizer.']);
    $vrIns->execute([$v1, 'Ananya Sharma', 5, 'Super fast delivery and gorgeous packaging! Everything arrived in mint condition.']);

    // 2. Velvet Bean Roasters (Growth Monthly)
    $vIns->execute([
        'velvetbean', 'Velvet Bean Roasters', 'Specialty Coffee & Bakery',
        'Small-batch single-origin Arabica roasted fresh every Tuesday.',
        'Estate-grown Chikmagalur & Coorg coffee beans, pour-over brewers, and artisanal coffee gift boxes.',
        'uploads/store/velvetbean_logo.svg', 'https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?auto=format&fit=crop&w=1600&q=80',
        'VB', '#14532D', '#D97706',
        'growth', 'monthly', 1299.00, 'active', 1, 1, 1, 1, 0, 0,
        4.9, 128, '1.8k+', 'Kochi, Kerala',
        '18 Panampilly Nagar, Kochi, Kerala', 'Replies within 1 hr', 'Daily, 8:00 AM - 9:00 PM',
        'Free shipping over ₹799', 'Freshness guarantee', 'brew@velvetbean.example.com',
        'seller@velvetbean.com', $hash, '+91 98470 11223', '+919847011223', '@velvetbeanroasters'
    ]);
    $v2 = (int)$pdo->lastInsertId();
    $pIns->execute([$v2, 'Malabar Gold Single-Origin Beans (500g)', 'Coffee Beans', 649, 799, 32, 'Bestseller', 'dark', 'https://images.unsplash.com/photo-1559056199-641a0ac8b55e?auto=format&fit=crop&w=800&q=80', 'Medium-dark roast with notes of toasted hazelnut and dark chocolate.']);
    $pIns->execute([$v2, 'Gooseneck Matte Pour-Over Kettle', 'Brew Gear', 1899, 2499, 11, '-24%', 'sale', 'https://images.unsplash.com/photo-1517668808822-9ebb02f2a0e6?auto=format&fit=crop&w=800&q=80', 'Precision stainless-steel gooseneck kettle with built-in thermometer.']);
    $vrIns->execute([$v2, 'Nikhil K.', 5, 'The Malabar Gold aroma fills the entire kitchen! Freshly roasted date printed on the bag.']);

    // 3. Crimson Street Studio (Starter Monthly)
    $vIns->execute([
        'crimsonwear', 'Crimson Street Studio', 'Urban Streetwear & Sneakers',
        'Heavyweight organic cotton drops & limited-edition essentials.',
        'Independent Indian streetwear label crafting 280 GSM oversized tees, structured caps, and utility bags.',
        'uploads/store/crimsonwear_logo.svg', 'https://images.unsplash.com/photo-1441986300917-64674bd600d8?auto=format&fit=crop&w=1600&q=80',
        'CW', '#881337', '#F43F5E',
        'starter', 'monthly', 499.00, 'active', 0, 0, 0, 0, 0, 0,
        4.8, 214, '3.1k+', 'Mumbai, Maharashtra',
        '14 Bandra West, Linking Road, Mumbai', 'Replies within 30 mins', 'Mon - Sun, 11:00 AM - 9:30 PM',
        'Free express shipping over ₹1,499', '7-day easy size exchange', 'drops@crimsonwear.example.com',
        'seller@crimsonwear.com', $hash, '+91 98201 55678', '+919820155678', '@crimsonstreetstudio'
    ]);
    $v3 = (int)$pdo->lastInsertId();
    $pIns->execute([$v3, '280 GSM Oversized Graphic Hoodie', 'Hoodies', 2199, 2899, 14, 'Bestseller', 'dark', 'https://images.unsplash.com/photo-1556821840-3a63f95609a7?auto=format&fit=crop&w=800&q=80', 'Boxy drop-shoulder fleece hoodie in brushed French terry cotton.']);
    $pIns->execute([$v3, 'Essential Heavyweight Oversized Tee', 'Tees', 999, 1299, 40, '-23%', 'sale', 'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=800&q=80', 'Pre-shrunk 100% combed cotton tee with thick ribbed collar.']);
    $vrIns->execute([$v3, 'Arjun M.', 5, 'The 280 GSM hoodie fabric is crazy thick and comfortable!']);
}

function h(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool {
    return !empty($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Determine whether the current HTTP_HOST is a vendor subdomain (ignoring *.onrender.com / localhost).
 */
function detectVendorSubdomain(): ?string {
    $host = preg_replace('/:\d+$/', '', strtolower($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)) {
        return null;
    }
    // Ignore default PaaS preview domains like ecommerce-smartb.onrender.com
    if (preg_match('/\.(onrender\.com|up\.railway\.app|herokuapp\.com|vercel\.app)$/', $host)) {
        return null;
    }
    $parts = explode('.', $host);
    if (count($parts) >= 3 && $parts[0] !== 'www') {
        return preg_replace('/[^a-z0-9\-]/i', '', $parts[0]);
    }
    return null;
}

/**
 * Resolve active vendor by ?store=slug, custom subdomain, or default first vendor.
 */
function resolveVendor(PDO $pdo): ?array {
    $slug = null;

    if (!empty($_GET['store'])) {
        $slug = preg_replace('/[^a-z0-9\-]/i', '', strtolower(trim($_GET['store'])));
    } else {
        $slug = detectVendorSubdomain();
    }

    if ($slug) {
        $stmt = $pdo->prepare('SELECT * FROM vendors WHERE subdomain = ? LIMIT 1');
        $stmt->execute([$slug]);
        $vendor = $stmt->fetch();
        if ($vendor) {
            return $vendor;
        }
    }

    $stmt = $pdo->query('SELECT * FROM vendors ORDER BY id ASC LIMIT 1');
    return $stmt->fetch() ?: null;
}

/**
 * Build initials from a store name (e.g. "Nordic Craft Studio" -> "NC").
 */
function makeInitials(string $name): string {
    $words = preg_split('/\s+/', trim($name));
    $initials = '';
    foreach ($words as $w) {
        if ($w !== '') {
            $initials .= strtoupper(substr($w, 0, 1));
        }
        if (strlen($initials) >= 2) {
            break;
        }
    }
    return $initials ?: 'SB';
}

/**
 * Resolve an image path for display from root or /admin.
 */
function assetUrl(?string $path, string $prefix = ''): string {
    if (!$path) {
        return '';
    }
    if (preg_match('#^(https?://|data:image/)#i', $path)) {
        return $path;
    }
    return $prefix . ltrim($path, '/');
}

/**
 * Format an amount in Indian Rupees (e.g. ₹1,499 or ₹1,499.50).
 */
function formatINR(float $amount): string {
    $isWhole = abs($amount - round($amount)) < 0.005;
    return '₹' . number_format($amount, $isWhole ? 0 : 2);
}
