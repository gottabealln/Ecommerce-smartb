<?php
require_once __DIR__ . '/includes/db.php';

header('Content-Type: application/manifest+json; charset=utf-8');

$name       = 'Smartb — Smart Stores';
$shortName  = 'Smartb';
$startUrl   = './login.php';
$themeColor = '#003B95';
$bgColor    = '#F4F7FC';

if (!empty($_GET['store'])) {
    try {
        $pdo = getDB();
        $slug = preg_replace('/[^a-z0-9\-]/i', '', strtolower(trim($_GET['store'])));
        $stmt = $pdo->prepare('SELECT name, subdomain, theme_primary FROM vendors WHERE subdomain = ? LIMIT 1');
        $stmt->execute([$slug]);
        $v = $stmt->fetch();
        if ($v) {
            $name       = $v['name'];
            $shortName  = mb_substr($v['name'], 0, 14);
            $startUrl   = './index.php?store=' . urlencode($v['subdomain']);
            $themeColor = !empty($v['theme_primary']) ? $v['theme_primary'] : '#003B95';
        }
    } catch (Throwable $e) {
        // Fallback to default Smartb manifest
    }
}

$manifest = [
    'name'             => $name,
    'short_name'       => $shortName,
    'description'      => 'Shop and manage storefronts seamlessly on Smartb.',
    'start_url'        => $startUrl,
    'scope'            => './',
    'display'          => 'standalone',
    'orientation'      => 'portrait-primary',
    'theme_color'      => $themeColor,
    'background_color' => $bgColor,
    'icons'            => [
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
    ],
];

echo json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
