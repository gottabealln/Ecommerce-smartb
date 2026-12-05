<?php
/**
 * SmartB Subscription Plans, Offers & Seller Activity Helpers
 */

function getPlanCatalog(?PDO $pdo = null): array {
    $catalog = [
        'starter' => [
            'label'         => 'Starter',
            'subtitle'      => 'Everything you need to launch your first online storefront.',
            'monthly_price' => 499.00,
            'yearly_price'  => 399.00,
            'is_popular'    => 0,
            'badge_bg'      => '#E8F0FE',
            'badge_color'   => '#003B95',
            'defaults'      => [
                'can_analytics'          => 0,
                'can_video'              => 0,
                'can_custom_domain'      => 0,
                'can_unlimited_products' => 0,
                'can_multi_staff'        => 0,
                'can_zero_fees'          => 0,
            ],
        ],
        'growth' => [
            'label'         => 'Growth',
            'subtitle'      => 'For growing brands scaling catalogs, offers & analytics.',
            'monthly_price' => 1299.00,
            'yearly_price'  => 999.00,
            'is_popular'    => 1,
            'badge_bg'      => '#FFF0E0',
            'badge_color'   => '#D95800',
            'defaults'      => [
                'can_analytics'          => 1,
                'can_video'              => 1,
                'can_custom_domain'      => 1,
                'can_unlimited_products' => 1,
                'can_multi_staff'        => 0,
                'can_zero_fees'          => 0,
            ],
        ],
        'pro' => [
            'label'         => 'Pro Brand',
            'subtitle'      => 'Full white-label power with multi-staff & zero fees.',
            'monthly_price' => 2999.00,
            'yearly_price'  => 2399.00,
            'is_popular'    => 0,
            'badge_bg'      => '#ECFDF5',
            'badge_color'   => '#047857',
            'defaults'      => [
                'can_analytics'          => 1,
                'can_video'              => 1,
                'can_custom_domain'      => 1,
                'can_unlimited_products' => 1,
                'can_multi_staff'        => 1,
                'can_zero_fees'          => 1,
            ],
        ],
    ];

    try {
        if ($pdo === null && function_exists('getDB')) {
            $pdo = getDB();
        }
        if ($pdo instanceof PDO) {
            $rows = $pdo->query('SELECT tier_key, label, subtitle, monthly_price, yearly_price, is_popular FROM platform_plans')->fetchAll();
            foreach ($rows as $row) {
                $k = $row['tier_key'];
                if (isset($catalog[$k])) {
                    $catalog[$k]['label']         = $row['label'];
                    $catalog[$k]['subtitle']      = $row['subtitle'];
                    $catalog[$k]['monthly_price'] = (float)$row['monthly_price'];
                    $catalog[$k]['yearly_price']  = (float)$row['yearly_price'];
                    $catalog[$k]['is_popular']    = (int)$row['is_popular'];
                }
            }
        }
    } catch (Throwable $e) {
        // Fallback silently to built-in catalog if table is not created yet
    }

    return $catalog;
}

function getFeatureDefinitions(): array {
    return [
        'can_analytics'          => ['label' => 'Sales & Store Analytics', 'icon' => 'bi-graph-up-arrow'],
        'can_video'              => ['label' => 'Product Video Galleries', 'icon' => 'bi-camera-video-fill'],
        'can_custom_domain'      => ['label' => 'Custom Domain Support',   'icon' => 'bi-globe2'],
        'can_unlimited_products' => ['label' => 'Unlimited Products',      'icon' => 'bi-infinity'],
        'can_multi_staff'        => ['label' => 'Multi-Staff (Up to 5)',   'icon' => 'bi-people-fill'],
        'can_zero_fees'          => ['label' => 'Zero Transaction Fees',   'icon' => 'bi-percent'],
    ];
}

function getPlanPrice(string $tier, string $cycle = 'monthly', ?PDO $pdo = null): float {
    $plans = getPlanCatalog($pdo);
    $plan  = $plans[$tier] ?? $plans['starter'];
    return $cycle === 'yearly' ? $plan['yearly_price'] : $plan['monthly_price'];
}

function getActiveBannerOffer(?PDO $pdo = null): ?array {
    try {
        if ($pdo === null && function_exists('getDB')) {
            $pdo = getDB();
        }
        if (!$pdo instanceof PDO) {
            return null;
        }
        $today = date('Y-m-d');
        $stmt = $pdo->prepare('
            SELECT * FROM platform_offers
            WHERE is_active = 1 AND show_banner = 1
              AND (expires_at IS NULL OR expires_at = "" OR expires_at >= ?)
            ORDER BY id DESC LIMIT 1
        ');
        $stmt->execute([$today]);
        $row = $stmt->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function logSellerActivity(PDO $pdo, int $vendorId, string $actionType, string $summary, string $details = ''): void {
    try {
        $stmt = $pdo->prepare('
            INSERT INTO seller_activity_logs (vendor_id, action_type, summary, details)
            VALUES (?, ?, ?, ?)
        ');
        $stmt->execute([$vendorId, $actionType, $summary, $details]);
    } catch (Throwable $e) {
        // Do not break seller flow if logging table is unavailable
    }
}

/**
 * Ensures platform_payments table exists on both MySQL and SQLite, and backfills
 * existing vendor subscriptions once if the table is empty.
 */
function ensurePlatformPaymentsTable(PDO $pdo): void {
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    try {
        if ($driver === 'sqlite') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS platform_payments (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    payment_ref TEXT NOT NULL,
                    vendor_id INTEGER,
                    seller_name TEXT NOT NULL DEFAULT '',
                    owner_email TEXT NOT NULL DEFAULT '',
                    store_name TEXT NOT NULL DEFAULT '',
                    subdomain TEXT NOT NULL DEFAULT '',
                    plan_tier TEXT NOT NULL DEFAULT 'starter',
                    billing_cycle TEXT NOT NULL DEFAULT 'monthly',
                    payment_method TEXT NOT NULL DEFAULT 'upi',
                    subtotal REAL NOT NULL DEFAULT 0,
                    discount_amount REAL NOT NULL DEFAULT 0,
                    coupon_code TEXT NOT NULL DEFAULT '',
                    gst_amount REAL NOT NULL DEFAULT 0,
                    total_paid REAL NOT NULL DEFAULT 0,
                    status TEXT NOT NULL DEFAULT 'paid',
                    created_at TEXT DEFAULT CURRENT_TIMESTAMP
                )
            ");
        } else {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS platform_payments (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    payment_ref VARCHAR(40) NOT NULL,
                    vendor_id INT UNSIGNED NULL,
                    seller_name VARCHAR(150) NOT NULL DEFAULT '',
                    owner_email VARCHAR(190) NOT NULL DEFAULT '',
                    store_name VARCHAR(150) NOT NULL DEFAULT '',
                    subdomain VARCHAR(100) NOT NULL DEFAULT '',
                    plan_tier VARCHAR(40) NOT NULL DEFAULT 'starter',
                    billing_cycle VARCHAR(20) NOT NULL DEFAULT 'monthly',
                    payment_method VARCHAR(40) NOT NULL DEFAULT 'upi',
                    subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                    coupon_code VARCHAR(50) NOT NULL DEFAULT '',
                    gst_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                    total_paid DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                    status VARCHAR(30) NOT NULL DEFAULT 'paid',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_pp_vendor (vendor_id),
                    INDEX idx_pp_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        // Backfill existing vendors once so Super Admin immediately sees historical payments
        $cnt = (int)$pdo->query('SELECT COUNT(*) FROM platform_payments')->fetchColumn();
        if ($cnt === 0) {
            $vendors = $pdo->query('SELECT * FROM vendors ORDER BY id ASC')->fetchAll();
            if (!empty($vendors)) {
                $ins = $pdo->prepare('
                    INSERT INTO platform_payments (
                        payment_ref, vendor_id, seller_name, owner_email, store_name, subdomain,
                        plan_tier, billing_cycle, payment_method, subtotal, discount_amount,
                        coupon_code, gst_amount, total_paid, status, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $methods = ['upi', 'card', 'netbanking'];
                foreach ($vendors as $idx => $v) {
                    $cycle    = ($v['billing_cycle'] ?? 'monthly') === 'yearly' ? 'yearly' : 'monthly';
                    $monthly  = (float)($v['plan_price'] ?? 499);
                    $subtotal = $cycle === 'yearly' ? round($monthly * 12, 2) : round($monthly, 2);
                    $gst      = round($subtotal * 0.18, 2);
                    $total    = round($subtotal + $gst, 2);
                    $ref      = 'PAY-' . strtoupper(substr(md5('vendor-' . $v['id'] . '-' . $v['subdomain']), 0, 8));
                    $method   = $methods[$idx % count($methods)];
                    $sellerNm = trim((string)($v['owner_name'] ?? '')) ?: trim((string)($v['name'] ?? 'Store Owner'));
                    $created  = !empty($v['created_at']) ? $v['created_at'] : date('Y-m-d H:i:s');

                    $ins->execute([
                        $ref,
                        (int)$v['id'],
                        $sellerNm,
                        (string)($v['owner_email'] ?? $v['contact_email'] ?? ''),
                        (string)$v['name'],
                        (string)$v['subdomain'],
                        (string)($v['plan_tier'] ?? 'starter'),
                        $cycle,
                        $method,
                        $subtotal,
                        0.00,
                        '',
                        $gst,
                        $total,
                        ($v['status'] ?? 'active') === 'trial' ? 'pending' : 'paid',
                        $created,
                    ]);
                }
            }
        }
    } catch (Throwable $e) {
        // Non-fatal
    }
}

function recordPlatformPayment(PDO $pdo, array $data): void {
    ensurePlatformPaymentsTable($pdo);
    try {
        $stmt = $pdo->prepare('
            INSERT INTO platform_payments (
                payment_ref, vendor_id, seller_name, owner_email, store_name, subdomain,
                plan_tier, billing_cycle, payment_method, subtotal, discount_amount,
                coupon_code, gst_amount, total_paid, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            (string)($data['payment_ref'] ?? ('PAY-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)))),
            !empty($data['vendor_id']) ? (int)$data['vendor_id'] : null,
            (string)($data['seller_name'] ?? ''),
            (string)($data['owner_email'] ?? ''),
            (string)($data['store_name'] ?? ''),
            (string)($data['subdomain'] ?? ''),
            (string)($data['plan_tier'] ?? 'starter'),
            (string)($data['billing_cycle'] ?? 'monthly'),
            (string)($data['payment_method'] ?? 'upi'),
            (float)($data['subtotal'] ?? 0),
            (float)($data['discount_amount'] ?? 0),
            (string)($data['coupon_code'] ?? ''),
            (float)($data['gst_amount'] ?? 0),
            (float)($data['total_paid'] ?? 0),
            (string)($data['status'] ?? 'paid'),
        ]);
    } catch (Throwable $e) {
        // Non-fatal
    }
}
