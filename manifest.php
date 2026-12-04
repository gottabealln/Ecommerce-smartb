<?php
require_once __DIR__ . '/includes/db.php';

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

$appId       = './?app=smartb-platform';
$name        = 'Smartb — Smart Stores';
$shortName   = 'Smartb';
$description = 'Launch, shop, and manage multi-vendor storefronts seamlessly on Smartb.';
$startUrl    = './login.php';
$themeColor  = '#003B95';
$bgColor     = '#F4F7FC';
$shortcuts   = [];
$icons       = [
    [
        'src'     => './assets/icons/icon-192.png',
        'sizes'   => '192x192',
        'type'    => 'image/png',
        'purpose' => 'any maskable',
    ],
    [
        'src'     => './assets/icons/icon-512.png',
        'sizes'   => '512x512',
        'type'    => 'image/png',
        'purpose' => 'any maskable',
    ],
];

$detectedSub = detectVendorSubdomain();
$slug = !empty($_GET['store'])
    ? preg_replace('/[^a-z0-9\-]/i', '', strtolower(trim($_GET['store'])))
    : ($detectedSub ?: '');

if ($slug !== '') {
    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare('SELECT name, subdomain, tagline, theme_primary, logo_path FROM vendors WHERE subdomain = ? LIMIT 1');
        $stmt->execute([$slug]);
        $v = $stmt->fetch();

        if ($v) {
            $storeQ      = urlencode($v['subdomain']);
            $appId       = './?app=store-' . $v['subdomain'];
            $name        = $v['name'];
            $shortName   = mb_substr($v['name'], 0, 14);
            $description = !empty($v['tagline']) ? $v['tagline'] : ('Shop directly from ' . $v['name'] . '.');
            $startUrl    = $detectedSub ? './' : ('./index.php?store=' . $storeQ);
            $themeColor  = !empty($v['theme_primary']) ? $v['theme_primary'] : '#003B95';

            // Prepend seller's own logo as app icon when available
            if (!empty($v['logo_path'])) {
                $logoSrc = assetUrl($v['logo_path'], './');
                if ($logoSrc) {
                    $ext  = strtolower(pathinfo(parse_url($logoSrc, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
                    $mime = match ($ext) {
                        'svg'  => 'image/svg+xml',
                        'jpg', 'jpeg' => 'image/jpeg',
                        'webp' => 'image/webp',
                        default => 'image/png',
                    };
                    array_unshift($icons, [
                        'src'     => $logoSrc,
                        'sizes'   => $ext === 'svg' ? 'any' : '512x512',
                        'type'    => $mime,
                        'purpose' => 'any',
                    ]);
                }
            }

            $shortcuts = [
                [
                    'name'       => 'All Products',
                    'short_name' => 'Products',
                    'url'        => './products.php?store=' . $storeQ,
                ],
                [
                    'name'       => 'Categories',
                    'short_name' => 'Categories',
                    'url'        => './categories.php?store=' . $storeQ,
                ],
                [
                    'name'       => 'Track Order',
                    'short_name' => 'Track',
                    'url'        => './track.php?store=' . $storeQ,
                ],
            ];
        }
    } catch (Throwable $e) {
        // Fallback to default Smartb manifest
    }
}

$manifest = [
    'id'               => $appId,
    'name'             => $name,
    'short_name'       => $shortName,
    'description'      => $description,
    'start_url'        => $startUrl,
    'scope'            => './',
    'display'          => 'standalone',
    'orientation'      => 'portrait-primary',
    'theme_color'      => $themeColor,
    'background_color' => $bgColor,
    'icons'            => $icons,
];

if (!empty($shortcuts)) {
    $manifest['shortcuts'] = $shortcuts;
}

echo json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
