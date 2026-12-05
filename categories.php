<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/theme_helper.php';

$pdo       = getDB();
$storeSlug = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim($_GET['store'] ?? '')));
if ($storeSlug === '') {
    $storeSlug = detectVendorSubdomain() ?? '';
}

$vendor = null;
if ($storeSlug !== '') {
    $vStmt = $pdo->prepare('SELECT * FROM vendors WHERE subdomain = ? LIMIT 1');
    $vStmt->execute([$storeSlug]);
    $vendor = $vStmt->fetch() ?: null;
}
if (!$vendor) {
    header('Location: login.php');
    exit;
}

$pStmt = $pdo->prepare('SELECT * FROM products WHERE vendor_id = ? AND is_active = 1 ORDER BY id DESC');
$pStmt->execute([(int)$vendor['id']]);
$products = $pStmt->fetchAll();

// Load seller-customized category metadata (custom title, cover photo, description)
$customCats = [];
try {
    $vcStmt = $pdo->prepare('SELECT * FROM vendor_categories WHERE vendor_id = ? ORDER BY sort_order ASC, id ASC');
    $vcStmt->execute([(int)$vendor['id']]);
    foreach ($vcStmt->fetchAll() as $vc) {
        $customCats[strtolower(trim((string)$vc['name']))] = $vc;
    }
} catch (Throwable $e) {
    // Table unavailable fallback
}

// Group products by category with rich summary stats + custom cover photo & description
$categoryMap = [];
foreach ($products as $p) {
    $cat = trim((string)$p['category']) ?: 'General';
    $catKey = strtolower($cat);
    $custom = $customCats[$catKey] ?? null;
    if (!isset($categoryMap[$catKey])) {
        $customImg = ($custom && !empty($custom['image_path'])) ? assetUrl($custom['image_path']) : null;
        $categoryMap[$catKey] = [
            'name'        => ($custom && !empty($custom['name'])) ? $custom['name'] : $cat,
            'count'       => 0,
            'min_price'   => (float)$p['price'],
            'max_disc'    => 0,
            'image'       => $customImg ?: (assetUrl($p['image_path']) ?: 'https://placehold.co/600x450/F5F4FF/5B63FF?text=' . urlencode($cat)),
            'description' => ($custom && !empty($custom['description'])) ? $custom['description'] : '',
            'samples'     => [],
        ];
    }
    $categoryMap[$catKey]['count']++;
    if ((float)$p['price'] < $categoryMap[$catKey]['min_price']) {
        $categoryMap[$catKey]['min_price'] = (float)$p['price'];
    }
    if ($p['original_price'] !== null && (float)$p['original_price'] > (float)$p['price']) {
        $pct = (int)round((((float)$p['original_price'] - (float)$p['price']) / (float)$p['original_price']) * 100);
        if ($pct > $categoryMap[$catKey]['max_disc']) {
            $categoryMap[$catKey]['max_disc'] = $pct;
        }
    }
    if (count($categoryMap[$catKey]['samples']) < 3) {
        $categoryMap[$catKey]['samples'][] = $p['name'];
    }
}

// Also include seller-created categories that don't have products yet
foreach ($customCats as $cKey => $vc) {
    if (!isset($categoryMap[$cKey])) {
        $categoryMap[$cKey] = [
            'name'        => $vc['name'],
            'count'       => 0,
            'min_price'   => 0.0,
            'max_disc'    => 0,
            'image'       => (!empty($vc['image_path']) ? assetUrl($vc['image_path']) : null) ?: 'https://placehold.co/600x450/F5F4FF/5B63FF?text=' . urlencode($vc['name']),
            'description' => $vc['description'] ?? '',
            'samples'     => [],
        ];
    }
}

$logoUrl = assetUrl($vendor['logo_path']);
$storeQ  = urlencode($vendor['subdomain']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Categories — <?= h($vendor['name']) ?></title>
    <link rel="manifest" href="manifest.php?store=<?= $storeQ ?>">
    <meta name="theme-color" content="<?= h($vendor['theme_primary'] ?? '#003B95') ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/storefront.css?v=20261204c" rel="stylesheet">
    <?= renderVendorThemeStyle($vendor) ?>
    <style>
        .cat-detail-card {
            background: #FFFFFF;
            border-radius: 22px;
            overflow: hidden;
            border: 1px solid rgba(var(--gv-primary-rgb), 0.1);
            box-shadow: 0 10px 28px rgba(7, 25, 58, 0.06);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            height: 100%;
            display: flex;
            flex-direction: column;
            text-decoration: none;
            color: inherit;
        }
        .cat-detail-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 18px 40px rgba(var(--gv-primary-rgb), 0.14);
            color: inherit;
        }
        .cat-detail-thumb {
            position: relative;
            aspect-ratio: 16 / 10;
            background: var(--gv-bg);
            overflow: hidden;
        }
        .cat-detail-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.35s ease;
        }
        .cat-detail-card:hover .cat-detail-thumb img {
            transform: scale(1.05);
        }
    </style>
</head>
<body>

    <!-- Compact Store Navigation Bar -->
    <nav class="sticky-top py-2 py-md-3" style="background:rgba(255,255,255,0.92);backdrop-filter:blur(14px);border-bottom:1px solid var(--gv-border);">
        <div class="container d-flex align-items-center justify-content-between gap-2">
            <a href="index.php?store=<?= $storeQ ?>" class="d-inline-flex align-items-center gap-2 text-decoration-none min-w-0">
                <span class="store-brand-mark">
                    <?php if ($logoUrl): ?>
                        <img src="<?= h($logoUrl) ?>" alt="<?= h($vendor['name']) ?>">
                    <?php else: ?>
                        <?= h($vendor['logo_initials']) ?>
                    <?php endif; ?>
                </span>
                <div class="lh-sm min-w-0">
                    <div class="fw-bold small text-truncate" style="color:var(--gv-indigo);"><?= h($vendor['name']) ?></div>
                    <div class="text-muted" style="font-size:0.72rem;"><i class="bi bi-arrow-left me-1"></i>Back to Home</div>
                </div>
            </a>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <a href="products.php?store=<?= $storeQ ?>" class="btn btn-gv-primary btn-sm px-3">
                    All Products (<?= count($products) ?>)
                </a>
            </div>
        </div>
    </nav>

    <main class="container py-4 pb-5">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
            <div>
                <div class="small fw-bold text-uppercase mb-1" style="color:var(--gv-accent);letter-spacing:0.08em;">Shop by Collection</div>
                <h1 class="h3 fw-bold mb-1">All <span class="text-gv-blue">Categories</span></h1>
                <p class="text-gv-muted small mb-0">
                    Explore <?= count($categoryMap) ?> curated collections and <?= count($products) ?> products from <?= h($vendor['name']) ?>.
                </p>
            </div>
        </div>

        <?php if (empty($categoryMap)): ?>
            <div class="text-center py-5 bg-white rounded-4 shadow-sm">
                <i class="bi bi-grid fs-1 text-gv-blue opacity-50"></i>
                <h5 class="mt-3 fw-bold">No categories yet</h5>
                <p class="text-gv-muted small mb-0">Products added by the seller will automatically appear here by category.</p>
            </div>
        <?php else: ?>
            <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3 g-md-4">
                <?php foreach ($categoryMap as $cat): ?>
                    <div class="col">
                        <a href="products.php?store=<?= $storeQ ?>&category=<?= urlencode($cat['name']) ?>" class="cat-detail-card">
                            <div class="cat-detail-thumb">
                                <img src="<?= h($cat['image']) ?>" alt="<?= h($cat['name']) ?>" loading="lazy">
                                <span class="badge rounded-pill position-absolute top-0 start-0 m-3 px-3 py-1.5"
                                      style="background:rgba(7,25,58,0.78);color:#fff;backdrop-filter:blur(8px);">
                                    <?= $cat['count'] ?> <?= $cat['count'] === 1 ? 'item' : 'items' ?>
                                </span>
                                <?php if ($cat['max_disc'] > 0): ?>
                                    <span class="badge rounded-pill position-absolute top-0 end-0 m-3 px-2.5 py-1.5"
                                          style="background:var(--gv-accent);color:#fff;">
                                        Up to <?= $cat['max_disc'] ?>% OFF
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="p-3 p-md-4 d-flex flex-column flex-grow-1">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h2 class="h5 fw-bold mb-0"><?= h($cat['name']) ?></h2>
                                    <?php if ($cat['min_price'] > 0): ?>
                                        <span class="small fw-bold text-gv-blue">From <?= formatINR($cat['min_price']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <p class="small text-gv-muted mb-3">
                                    <?php if (!empty($cat['description'])): ?>
                                        <?= h($cat['description']) ?>
                                    <?php elseif (!empty($cat['samples'])): ?>
                                        Includes <?= h(implode(', ', $cat['samples'])) ?>
                                    <?php else: ?>
                                        New collection — products coming soon.
                                    <?php endif; ?>
                                </p>
                                <div class="mt-auto d-flex align-items-center justify-content-between pt-2 border-top small fw-bold text-gv-blue">
                                    <span>Browse <?= h($cat['name']) ?></span>
                                    <i class="bi bi-arrow-right"></i>
                                </div>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <!-- Mobile Floating Pill Dock -->
    <div class="gv-mobile-dock d-lg-none">
        <div class="gv-dock-pill">
            <a href="index.php?store=<?= $storeQ ?>" class="gv-dock-link">
                <i class="bi bi-house-door-fill"></i><span>Home</span>
            </a>
            <a href="categories.php?store=<?= $storeQ ?>" class="gv-dock-link active">
                <i class="bi bi-grid-fill"></i><span>Categories</span>
            </a>
            <a href="products.php?store=<?= $storeQ ?>" class="gv-dock-link">
                <i class="bi bi-box-seam"></i><span>Products</span>
            </a>
        </div>
        <a href="products.php?store=<?= $storeQ ?>" class="gv-dock-fab text-decoration-none" aria-label="Shop Products">
            <i class="bi bi-bag-fill"></i>
        </a>
    </div>
</body>
</html>
