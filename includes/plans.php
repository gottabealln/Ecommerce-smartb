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
