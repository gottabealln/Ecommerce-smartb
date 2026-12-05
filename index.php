<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/theme_helper.php';

// If accessed on root (e.g. localhost/smartb/ or ecommerce-smartb.onrender.com) with no ?store= and no custom vendor subdomain, go to Login / Landing page
if (empty($_GET['store']) && detectVendorSubdomain() === null) {
    header('Location: login.php');
    exit;
}

$pdo = getDB();
$isDemoPreview = (($_GET['preview'] ?? '') === 'demo' && !empty($_SESSION['demo_store']));

if ($isDemoPreview) {
    $ds = $_SESSION['demo_store'];
    $vendor = [
        'id'               => 0,
        'subdomain'        => $ds['subdomain'],
        'name'             => $ds['name'],
        'business_type'    => $ds['business_type'],
        'tagline'          => $ds['tagline'],
        'bio'              => $ds['bio'],
        'logo_path'        => $ds['logo_path'],
        'banner_path'      => $ds['banner_path'],
        'logo_initials'    => makeInitials($ds['name']),
        'theme_primary'    => $ds['theme_primary'],
        'theme_accent'     => $ds['theme_accent'],
        'verified'         => 1,
        'rating'           => 5.0,
        'reviews_count'    => 18,
        'orders_fulfilled' => 'New',
        'location'         => $ds['location'],
        'response_time'    => 'Replies within 1 hr',
        'shipping_note'    => 'Free shipping over ₹999',
        'return_policy'    => '7-day easy returns',
        'contact_email'    => 'hello@' . $ds['subdomain'] . '.smartb.com',
        'created_at'       => date('Y-m-d H:i:s'),
    ];

    $products = [];
    foreach ($ds['products'] as $i => $dp) {
        $real  = (float)($dp['real'] ?? 499);
        $offer = !empty($dp['offer']) && (float)$dp['offer'] < $real ? (float)$dp['offer'] : null;
        $products[] = [
            'id'             => 9000 + $i,
            'vendor_id'      => 0,
            'name'           => (string)($dp['name'] ?? 'Sample Product'),
            'category'       => 'Featured',
            'price'          => $offer ?? $real,
            'original_price' => $offer ? $real : null,
            'stock'          => 15,
            'rating'         => 5.0,
            'reviews'        => 12,
            'badge'          => $offer ? '-' . round((($real - $offer) / $real) * 100) . '%' : 'New',
            'badge_type'     => $offer ? 'sale' : 'accent',
            'image_path'     => (string)($dp['img'] ?? ''),
            'description'    => 'Preview product from ' . $ds['name'] . '.',
            'is_active'      => 1,
        ];
    }

    $vendorReviews = [];
    $storeFlash = null;
    $token = csrf_token();
} else {
    $vendor = resolveVendor($pdo);

    if (!$vendor) {
        http_response_code(404);
        echo 'No vendor store configured yet. Please open <a href="admin/">Admin Panel</a>.';
        exit;
    }

    // Handle Seller / Store Review Submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_vendor_review') {
        if (verify_csrf($_POST['csrf_token'] ?? null)) {
            $reviewerName = trim($_POST['reviewer_name'] ?? '');
            $rating       = max(1, min(5, (int)($_POST['rating'] ?? 5)));
            $comment      = trim($_POST['comment'] ?? '');

            if ($reviewerName !== '' && $comment !== '') {
                $ins = $pdo->prepare('INSERT INTO vendor_reviews (vendor_id, reviewer_name, rating, comment) VALUES (?, ?, ?, ?)');
                $ins->execute([(int)$vendor['id'], $reviewerName, $rating, $comment]);

                $agg = $pdo->prepare('SELECT AVG(rating) AS avg_r, COUNT(*) AS cnt FROM vendor_reviews WHERE vendor_id = ?');
                $agg->execute([(int)$vendor['id']]);
                $stats = $agg->fetch();
                if ($stats && (int)$stats['cnt'] > 0) {
                    $upd = $pdo->prepare('UPDATE vendors SET rating = ?, reviews_count = ? WHERE id = ?');
                    $upd->execute([round((float)$stats['avg_r'], 1), (int)$stats['cnt'], (int)$vendor['id']]);
                }

                $_SESSION['store_flash'] = ['type' => 'success', 'msg' => 'Thank you for reviewing ' . $vendor['name'] . '!'];
            } else {
                $_SESSION['store_flash'] = ['type' => 'danger', 'msg' => 'Please enter your name and review comment.'];
            }
        }
        header('Location: index.php?store=' . urlencode($vendor['subdomain']) . '#seller-reviews');
        exit;
    }

    $vRevStmt = $pdo->prepare('SELECT * FROM vendor_reviews WHERE vendor_id = ? ORDER BY id DESC');
    $vRevStmt->execute([(int)$vendor['id']]);
    $vendorReviews = $vRevStmt->fetchAll();

    $storeFlash = $_SESSION['store_flash'] ?? null;
    unset($_SESSION['store_flash']);
    $token = csrf_token();

    $prodStmt = $pdo->prepare('
        SELECT * FROM products
        WHERE vendor_id = ? AND is_active = 1
        ORDER BY id DESC
    ');
    $prodStmt->execute([(int)$vendor['id']]);
    $products = $prodStmt->fetchAll();
}

// Build dynamic categories list from active products
$categories = ['All'];
foreach ($products as $p) {
    $cat = trim((string)$p['category']);
    if ($cat !== '' && !in_array($cat, $categories, true)) {
        $categories[] = $cat;
    }
}

$categoryIcons = [
    'All'         => 'bi-grid-fill',
    'Workspace'   => 'bi-laptop',
    'Audio'       => 'bi-headphones',
    'Lighting'    => 'bi-lamp',
    'Accessories' => 'bi-gift',
    'Apparel'     => 'bi-bag-heart',
    'Home'        => 'bi-house-heart',
    'Tech'        => 'bi-cpu',
];

$subdomainDisplay = $vendor['subdomain'] . '.smartb.com';
$logoUrl          = assetUrl($vendor['logo_path']);
$bannerUrl        = assetUrl($vendor['banner_path']);
$joinedYear       = !empty($vendor['created_at']) ? date('Y', strtotime($vendor['created_at'])) : date('Y');

// Fetch logged-in buyer profile (if any) to prefill checkout
$activeBuyer = null;
if (!empty($_SESSION['buyer_id'])) {
    try {
        $bStmt = $pdo->prepare('SELECT id, name, email, phone, address_line, city, state, pincode FROM buyers WHERE id = ? LIMIT 1');
        $bStmt->execute([(int)$_SESSION['buyer_id']]);
        $activeBuyer = $bStmt->fetch() ?: null;
    } catch (Throwable $e) {
        $activeBuyer = null;
    }
}

// Compute live store sale highlights
$saleCount = 0;
$maxDiscountPct = 0;
foreach ($products as $p) {
    if ($p['original_price'] !== null && (float)$p['original_price'] > (float)$p['price']) {
        $saleCount++;
        $pct = (int)round((((float)$p['original_price'] - (float)$p['price']) / (float)$p['original_price']) * 100);
        if ($pct > $maxDiscountPct) {
            $maxDiscountPct = $pct;
        }
    }
}

// Prepare JSON payload for storefront.js
$productsJson = array_map(static function (array $p): array {
    return [
        'id'             => (int)$p['id'],
        'name'           => $p['name'],
        'category'       => $p['category'],
        'price'          => (float)$p['price'],
        'original_price' => $p['original_price'] !== null ? (float)$p['original_price'] : null,
        'stock'          => (int)$p['stock'],
        'rating'         => (float)$p['rating'],
        'reviews'        => (int)$p['reviews'],
        'badge'          => $p['badge'],
        'badge_type'     => $p['badge_type'],
        'image'          => assetUrl($p['image_path']) ?: 'https://placehold.co/600x600/F5F4FF/5B63FF?text=No+Image',
        'description'    => $p['description'] ?? '',
    ];
}, $products);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($vendor['name']) ?> — SmartB Storefront</title>
    <link rel="manifest" href="manifest.php?store=<?= urlencode($vendor['subdomain']) ?>">
    <meta name="theme-color" content="<?= h($vendor['theme_primary'] ?? '#003B95') ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">

    <!-- Plus Jakarta Sans + Inter Fonts (Matching Login Page) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap 5.3 CSS & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Storefront Theme -->
    <link href="assets/css/storefront.css?v=20261204d" rel="stylesheet">
    <?= renderVendorThemeStyle($vendor) ?>
</head>
<body>

    <?php if ($isDemoPreview): ?>
        <!-- Free Demo Preview Action Bar -> Redirects to Pricing to Publish -->
        <div class="py-2 px-3" style="background:var(--gv-indigo);color:#fff;">
            <div class="container d-flex flex-wrap align-items-center justify-content-between gap-2 small">
                <div>
                    <span class="badge rounded-pill me-2" style="background:var(--gv-accent);color:#fff;">Demo Preview</span>
                    <span>Viewing <strong><?= h($subdomainDisplay) ?></strong></span>
                </div>
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <a href="admin/index.php?preview=demo" class="btn btn-sm btn-light rounded-pill px-3 fw-semibold" style="color:#003B95;">
                        <i class="bi bi-speedometer2 me-1"></i>Admin Dashboard
                    </a>
                    <a href="demo-builder.php" class="btn btn-sm btn-outline-light rounded-pill px-3">
                        <i class="bi bi-pencil me-1"></i>Edit Demo
                    </a>
                    <a href="pricing.php?store=<?= urlencode($vendor['name']) ?>&slug=<?= urlencode($vendor['subdomain']) ?>" class="btn btn-sm btn-gv-primary px-3">
                        Publish Store Live <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- HERO SECTION: Unified Business Card Shifted Upwards (No Duplicate Header) -->
    <header class="pt-2 pt-md-3 pb-3 pb-md-4">
        <div class="container">
            <div class="business-hero-card">
                <!-- Tucked-In Business Cover Photo -->
                <div class="business-cover-banner">
                    <?php if ($bannerUrl): ?>
                        <img src="<?= h($bannerUrl) ?>" alt="<?= h($vendor['name']) ?> business photo">
                    <?php endif; ?>
                    <div class="position-absolute top-0 start-0 end-0 p-2 p-md-3 d-flex justify-content-between align-items-center gap-2">
                        <span class="cover-glass-pill text-truncate" style="max-width: 52%;">
                            <i class="bi bi-shop-window me-1 text-warning"></i><?= h($vendor['business_type'] ?: 'Online Store') ?>
                        </span>
                        <div class="d-flex align-items-center gap-1 gap-sm-2 flex-shrink-0">
                            <button type="button" class="cover-glass-pill border-0 d-inline-flex align-items-center" data-store-notify-btn title="Enable Store Notifications" aria-label="Store Notifications">
                                <i class="bi bi-bell"></i>
                            </button>
                            <a href="track.php?store=<?= urlencode($vendor['subdomain']) ?>" class="cover-glass-pill text-decoration-none" title="Track Order">
                                <i class="bi bi-truck"></i><span class="d-none d-md-inline ms-1">Track</span>
                            </a>
                            <a href="buyer-profile.php?store=<?= urlencode($vendor['subdomain']) ?>" class="cover-glass-pill text-decoration-none" title="Buyer Profile & Orders">
                                <i class="bi bi-person-circle"></i><span class="d-none d-md-inline ms-1"><?= $activeBuyer ? h(explode(' ', $activeBuyer['name'])[0]) : 'Profile' ?></span>
                            </a>
                            <button type="button" class="cover-glass-pill border-0 d-none d-lg-inline-flex align-items-center" data-pwa-install title="Install Store App" aria-label="Install Store App">
                                <i class="bi bi-download"></i><span class="ms-1">Install</span>
                            </button>
                            <button type="button" class="cover-glass-pill border-0 position-relative d-inline-flex align-items-center" data-bs-toggle="offcanvas" data-bs-target="#cartDrawer" aria-label="Open Cart" style="background: rgba(255, 122, 0, 0.92);">
                                <i class="bi bi-bag-fill"></i>
                                <span class="d-none d-sm-inline ms-1">Cart</span>
                                <span id="cartBadge" class="badge rounded-pill bg-white text-dark ms-1" style="font-size:0.7rem;">0</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Seamless Lower White Body with Overlapping Logo -->
                <?php
                    $storeEmail   = trim((string)(($vendor['contact_email'] ?? '') ?: ($vendor['owner_email'] ?? '')));
                    $storeWaRaw   = trim((string)(($vendor['whatsapp'] ?? '') ?: ($vendor['phone'] ?? '')));
                    $storeWaClean = preg_replace('/[^0-9]/', '', $storeWaRaw);
                    $storeAddr    = trim((string)(($vendor['address'] ?? '') ?: ($vendor['location'] ?? '')));
                ?>
                <div class="business-profile-body">
                    <div class="d-flex flex-column flex-sm-row align-items-start gap-3 gap-md-4">
                        <div class="hero-avatar-row d-flex align-items-end justify-content-between d-sm-block">
                            <div class="seller-hero-avatar">
                                <?php if ($logoUrl): ?>
                                    <img src="<?= h($logoUrl) ?>" alt="<?= h($vendor['name']) ?> logo">
                                <?php else: ?>
                                    <?= h($vendor['logo_initials']) ?>
                                <?php endif; ?>
                            </div>
                            <!-- Mobile: Small Contact Buttons right beside Logo / above Heading -->
                            <div class="d-flex d-sm-none align-items-center gap-1 pb-1">
                                <?php if ($storeAddr !== ''): ?>
                                    <button type="button" class="hero-quick-btn" data-bs-toggle="modal" data-bs-target="#addressModal" title="View Business Address">
                                        <i class="bi bi-geo-alt-fill"></i><span>Address</span>
                                    </button>
                                <?php endif; ?>
                                <?php if ($storeEmail !== ''): ?>
                                    <a href="mailto:<?= h($storeEmail) ?>" class="hero-quick-btn" title="Email <?= h($vendor['name']) ?>">
                                        <i class="bi bi-envelope-fill"></i><span>Email</span>
                                    </a>
                                <?php endif; ?>
                                <?php if ($storeWaClean !== ''): ?>
                                    <a href="https://wa.me/<?= h($storeWaClean) ?>?text=<?= urlencode('Hi ' . $vendor['name'] . ', I have a question about your store.') ?>"
                                       target="_blank" rel="noopener" class="hero-quick-btn is-wa" title="Chat on WhatsApp">
                                        <i class="bi bi-whatsapp"></i><span>WhatsApp</span>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="flex-grow-1">
                            <!-- Desktop: Small Contact Buttons directly above Store Heading -->
                            <div class="d-none d-sm-flex flex-wrap align-items-center gap-2 mb-2">
                                <?php if ($storeAddr !== ''): ?>
                                    <button type="button" class="hero-quick-btn" data-bs-toggle="modal" data-bs-target="#addressModal" title="View Business Address">
                                        <i class="bi bi-geo-alt-fill"></i><span>Address</span>
                                    </button>
                                <?php endif; ?>
                                <?php if ($storeEmail !== ''): ?>
                                    <a href="mailto:<?= h($storeEmail) ?>" class="hero-quick-btn" title="Email <?= h($vendor['name']) ?>">
                                        <i class="bi bi-envelope-fill"></i><span>Email</span>
                                    </a>
                                <?php endif; ?>
                                <?php if ($storeWaClean !== ''): ?>
                                    <a href="https://wa.me/<?= h($storeWaClean) ?>?text=<?= urlencode('Hi ' . $vendor['name'] . ', I have a question about your store.') ?>"
                                       target="_blank" rel="noopener" class="hero-quick-btn is-wa" title="Chat on WhatsApp">
                                        <i class="bi bi-whatsapp"></i><span>WhatsApp</span>
                                    </a>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <h1 class="fw-bold mb-0" style="font-size: clamp(1.5rem, 2.5vw, 2.2rem);">
                                    <?= h($vendor['name']) ?>
                                </h1>
                                <?php if (!empty($vendor['verified'])): ?>
                                    <span class="seller-verified-pill">
                                        <i class="bi bi-patch-check-fill"></i>Verified Business
                                    </span>
                                <?php endif; ?>
                            </div>

                            <?php if (!empty($vendor['tagline'])): ?>
                                <p class="fw-semibold text-gv-blue mb-1" style="font-size: 0.96rem;">
                                    <?= h($vendor['tagline']) ?>
                                </p>
                            <?php endif; ?>

                            <?php if (!empty($vendor['bio'])): ?>
                                <p class="text-gv-muted mb-0" style="font-size: 0.9rem; max-width: 760px;">
                                    <?= nl2br(h($vendor['bio'])) ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- PRODUCT SEARCH BAR (Above Categories, Full-Width on Mobile) -->
    <section class="pb-2">
        <div class="container">
            <div class="store-search-box products-search-box">
                <i class="bi bi-search search-icon"></i>
                <input type="search" id="storeSearch" class="form-control" placeholder="Search products in <?= h($vendor['name']) ?>...">
            </div>
        </div>
    </section>

    <!-- COMPACT CATEGORY PILLS STRIP (Directly Below Search) -->
    <?php if (count($categories) > 1): ?>
    <section class="pb-2" id="categories">
        <div class="container">
            <div class="d-flex gap-2 overflow-auto py-1 category-scroll-strip" role="group" aria-label="Product categories">
                <?php foreach ($categories as $idx => $cat): ?>
                    <?php $icon = $categoryIcons[$cat] ?? 'bi-tag'; ?>
                    <button type="button"
                            class="category-tile <?= $idx === 0 ? 'active' : '' ?>"
                            data-category="<?= h($cat) ?>">
                        <span class="cat-icon"><i class="bi <?= h($icon) ?>"></i></span>
                        <span><?= h($cat) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- PRODUCTS & DYNAMIC DRAG-ORDERED SECTIONS -->
    <?php
    $allowedSections = ['products', 'offers_banner', 'highlights', 'policies', 'reviews'];
    $rawLayout = array_filter(array_map('trim', explode(',', (string)($vendor['layout_order'] ?? 'products,offers_banner,highlights,policies,reviews'))));
    $renderOrder = array_values(array_unique(array_intersect($rawLayout, $allowedSections)));
    foreach ($allowedSections as $secKey) {
        if (!in_array($secKey, $renderOrder, true)) $renderOrder[] = $secKey;
    }
    $orderMap = array_flip($renderOrder);
    ?>
    <main id="products" class="py-3 py-md-4">
        <div class="container d-flex flex-column gap-4">
            <section id="products-section" style="order: <?= (int)$orderMap['products'] ?>;">
            <!-- Section Header -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 mb-md-4">
                <div>
                    <h2 class="h4 fw-bold mb-0">
                        Best Selling <span class="text-gv-blue">Products</span>
                    </h2>
                    <small id="productCount" class="text-gv-muted"><?= count($products) ?> <?= count($products) === 1 ? 'product' : 'products' ?> available</small>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <select id="sortSelect" class="form-select form-select-sm border-0 shadow-sm"
                            style="width: auto; border-radius: 999px; padding: 0.44rem 2.1rem 0.44rem 0.95rem; background-color: #fff; color: var(--gv-indigo); font-weight: 500;">
                        <option value="featured">Sort: Featured</option>
                        <option value="price-asc">Price: Low to High</option>
                        <option value="price-desc">Price: High to Low</option>
                        <option value="rating">Top Rated</option>
                    </select>
                </div>
            </div>

            <?php if (empty($products)): ?>
                <div class="text-center py-5 bg-white rounded-4 shadow-sm">
                    <i class="bi bi-box-seam fs-1 text-gv-blue opacity-50"></i>
                    <h5 class="mt-3 fw-bold">No products listed yet</h5>
                    <p class="text-gv-muted small mb-3">Add your first product from the Admin Panel to display it here.</p>
                    <a href="admin/index.php?tab=products" class="btn btn-gv-primary">
                        <i class="bi bi-plus-lg me-1"></i>Add Product in Admin
                    </a>
                </div>
            <?php else: ?>
                <!-- Responsive Product Grid -->
                <div id="productGrid" class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3 g-md-4">
                    <?php foreach ($products as $p): ?>
                        <?php $imgUrl = assetUrl($p['image_path']) ?: 'https://placehold.co/600x600/F5F4FF/5B63FF?text=No+Image'; ?>
                        <div class="col product-col"
                             data-id="<?= (int)$p['id'] ?>"
                             data-category="<?= h($p['category']) ?>"
                             data-name="<?= h($p['name']) ?>"
                             data-price="<?= (float)$p['price'] ?>"
                             data-rating="<?= (float)$p['rating'] ?>">
                            <article class="gv-product-card">
                                <?php $productLink = 'product.php?id=' . (int)$p['id'] . '&store=' . urlencode($vendor['subdomain']); ?>
                                <div class="gv-product-thumb">
                                    <a href="<?= h($productLink) ?>" class="d-block w-100 h-100">
                                        <img src="<?= h($imgUrl) ?>" alt="<?= h($p['name']) ?>" loading="lazy">
                                    </a>
                                    <?php if (!empty($p['badge'])): ?>
                                        <span class="gv-badge badge-<?= h($p['badge_type'] ?: 'accent') ?>">
                                            <?= h($p['badge']) ?>
                                        </span>
                                    <?php endif; ?>
                                    <button type="button" class="gv-quick-view quick-view-btn" data-id="<?= (int)$p['id'] ?>">
                                        <i class="bi bi-eye me-1 text-gv-blue"></i>Quick View
                                    </button>
                                </div>

                                <div class="d-flex flex-column flex-grow-1 px-1">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="text-gv-muted" style="font-size: 0.74rem; font-weight: 500;">
                                            <?= h($p['category']) ?>
                                        </span>
                                        <span style="font-size: 0.74rem;" class="text-gv-muted">
                                            <i class="bi bi-star-fill text-warning me-1"></i><?= number_format((float)$p['rating'], 1) ?>
                                        </span>
                                    </div>

                                    <h3 class="gv-product-title">
                                        <a href="<?= h($productLink) ?>" class="text-decoration-none" style="color:inherit;">
                                            <?= h($p['name']) ?>
                                        </a>
                                    </h3>

                                    <div class="mt-auto pt-2">
                                        <div class="d-flex flex-wrap align-items-baseline gap-1">
                                            <span class="gv-price"><?= formatINR((float)$p['price']) ?></span>
                                            <?php if ($p['original_price'] !== null && (float)$p['original_price'] > (float)$p['price']): ?>
                                                <?php
                                                $saveAmt = (float)$p['original_price'] - (float)$p['price'];
                                                $savePct = (int)round(($saveAmt / (float)$p['original_price']) * 100);
                                                ?>
                                                <span class="gv-price-old"><?= formatINR((float)$p['original_price']) ?></span>
                                                <span class="save-tag"><?= $savePct ?>% OFF</span>
                                            <?php endif; ?>
                                        </div>

                                        <div class="card-actions-row">
                                            <button type="button"
                                                    class="btn-card-cart add-to-cart-btn"
                                                    data-id="<?= (int)$p['id'] ?>"
                                                    aria-label="Add <?= h($p['name']) ?> to cart">
                                                <i class="bi bi-bag-plus"></i><span>Add to Cart</span>
                                            </button>
                                            <button type="button"
                                                    class="btn-card-buy buy-now-btn"
                                                    data-id="<?= (int)$p['id'] ?>"
                                                    aria-label="Buy <?= h($p['name']) ?> now">
                                                <i class="bi bi-lightning-charge-fill"></i><span>Buy Now</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Empty Filter State -->
            <div id="emptyState" class="text-center py-5 d-none">
                <i class="bi bi-search fs-1 text-gv-blue opacity-50"></i>
                <p class="mt-2 mb-0 fw-semibold">No products match your search</p>
                <small class="text-gv-muted">Try another category or clear your search term.</small>
            </div>
            </section>

            <!-- DRAGGABLE SALES & OFFERS PROMO BANNER -->
            <section id="offers-banner-section" style="order: <?= (int)$orderMap['offers_banner'] ?>;">
                <div class="sales-spotlight-box p-4 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <span class="badge rounded-pill px-3 py-1 fw-bold" style="background:var(--gv-accent);color:#fff;font-size:0.74rem;">
                                <i class="bi bi-fire me-1"></i><?= $saleCount > 0 ? $saleCount . ' Deals Live' : 'Storefront Open' ?>
                            </span>
                            <span class="small fw-semibold" style="color:var(--gv-blue);">
                                <i class="bi bi-truck me-1"></i><?= h($vendor['shipping_note']) ?>
                            </span>
                        </div>
                        <h3 class="h4 fw-bold mb-1" style="color: var(--gv-indigo);">
                            <?php if ($maxDiscountPct > 0): ?>
                                Save up to <span style="color:var(--gv-accent);"><?= $maxDiscountPct ?>% OFF</span> on featured items
                            <?php else: ?>
                                Shop New <span style="color:var(--gv-accent);">Arrivals</span> from <?= h($vendor['name']) ?>
                            <?php endif; ?>
                        </h3>
                        <p class="small text-gv-muted mb-0">
                            Direct pricing from <?= h($vendor['name']) ?>. Fast checkout &amp; verified stock.
                        </p>
                    </div>
                    <div class="flex-shrink-0">
                        <a href="products.php?store=<?= urlencode($vendor['subdomain']) ?>" class="btn btn-gv-primary px-4">
                            <i class="bi bi-bag-check-fill me-1"></i>Shop Best Sellers <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
            </section>

            <?php
            $featuredProducts   = array_values(array_filter($products, fn($p) => !empty($p['is_featured'])));
            $newArrivalProducts = array_values(array_filter($products, fn($p) => !empty($p['is_new_arrival'])));
            if (!empty($featuredProducts) || !empty($newArrivalProducts)):
                $defaultTab = !empty($featuredProducts) ? 'featured' : 'new';
            ?>
            <!-- FEATURED ITEMS & NEW ARRIVALS TABBED SHOWCASE -->
            <section id="showcase" style="order: <?= (int)$orderMap['highlights'] ?>;">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h2 class="h4 fw-bold mb-0">
                            Store <span class="text-gv-blue">Highlights</span>
                        </h2>
                        <small class="text-gv-muted">Curated picks &amp; latest drops from <?= h($vendor['name']) ?></small>
                    </div>
                    <ul class="nav showcase-tabs-pill" id="showcaseTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link <?= $defaultTab === 'featured' ? 'active' : '' ?>"
                                    id="tab-featured-btn" data-bs-toggle="pill" data-bs-target="#pane-featured" type="button" role="tab">
                                <i class="bi bi-star-fill"></i>
                                <span>Featured</span>
                                <span class="showcase-count"><?= count($featuredProducts) ?></span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link <?= $defaultTab === 'new' ? 'active' : '' ?>"
                                    id="tab-new-btn" data-bs-toggle="pill" data-bs-target="#pane-new" type="button" role="tab">
                                <i class="bi bi-lightning-fill"></i>
                                <span>New Arrivals</span>
                                <span class="showcase-count"><?= count($newArrivalProducts) ?></span>
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="tab-content">
                    <!-- Featured Items Pane -->
                    <div class="tab-pane fade <?= $defaultTab === 'featured' ? 'show active' : '' ?>" id="pane-featured" role="tabpanel">
                        <?php if (empty($featuredProducts)): ?>
                            <div class="text-center py-4 bg-white rounded-4 shadow-sm small text-gv-muted">
                                No featured items selected yet.
                            </div>
                        <?php else: ?>
                            <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3 g-md-4">
                                <?php foreach ($featuredProducts as $p):
                                    $imgUrl      = assetUrl($p['image_path']) ?: 'https://placehold.co/600x600/F5F4FF/5B63FF?text=No+Image';
                                    $productLink = 'product.php?id=' . (int)$p['id'] . '&store=' . urlencode($vendor['subdomain']);
                                ?>
                                    <div class="col">
                                        <article class="gv-product-card">
                                            <div class="gv-product-thumb">
                                                <a href="<?= h($productLink) ?>" class="d-block w-100 h-100">
                                                    <img src="<?= h($imgUrl) ?>" alt="<?= h($p['name']) ?>" loading="lazy">
                                                </a>
                                                <span class="gv-badge badge-accent">Featured</span>
                                            </div>
                                            <div class="d-flex flex-column flex-grow-1 px-1">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <span class="text-gv-muted" style="font-size: 0.74rem; font-weight: 500;"><?= h($p['category']) ?></span>
                                                    <span style="font-size: 0.74rem;" class="text-gv-muted"><i class="bi bi-star-fill text-warning me-1"></i><?= number_format((float)$p['rating'], 1) ?></span>
                                                </div>
                                                <h3 class="gv-product-title">
                                                    <a href="<?= h($productLink) ?>" class="text-decoration-none" style="color:inherit;"><?= h($p['name']) ?></a>
                                                </h3>
                                                <div class="mt-auto pt-2">
                                                    <div class="d-flex flex-wrap align-items-baseline gap-1">
                                                        <span class="gv-price"><?= formatINR((float)$p['price']) ?></span>
                                                        <?php if ($p['original_price'] !== null && (float)$p['original_price'] > (float)$p['price']):
                                                            $savePct = (int)round((((float)$p['original_price'] - (float)$p['price']) / (float)$p['original_price']) * 100);
                                                        ?>
                                                            <span class="gv-price-old"><?= formatINR((float)$p['original_price']) ?></span>
                                                            <span class="save-tag"><?= $savePct ?>% OFF</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="card-actions-row">
                                                        <button type="button" class="btn-card-cart add-to-cart-btn" data-id="<?= (int)$p['id'] ?>">
                                                            <i class="bi bi-bag-plus"></i><span>Add to Cart</span>
                                                        </button>
                                                        <button type="button" class="btn-card-buy buy-now-btn" data-id="<?= (int)$p['id'] ?>">
                                                            <i class="bi bi-lightning-charge-fill"></i><span>Buy Now</span>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </article>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- New Arrivals Pane -->
                    <div class="tab-pane fade <?= $defaultTab === 'new' ? 'show active' : '' ?>" id="pane-new" role="tabpanel">
                        <?php if (empty($newArrivalProducts)): ?>
                            <div class="text-center py-4 bg-white rounded-4 shadow-sm small text-gv-muted">
                                No new arrivals added yet.
                            </div>
                        <?php else: ?>
                            <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3 g-md-4">
                                <?php foreach ($newArrivalProducts as $p):
                                    $imgUrl      = assetUrl($p['image_path']) ?: 'https://placehold.co/600x600/F5F4FF/5B63FF?text=No+Image';
                                    $productLink = 'product.php?id=' . (int)$p['id'] . '&store=' . urlencode($vendor['subdomain']);
                                ?>
                                    <div class="col">
                                        <article class="gv-product-card">
                                            <div class="gv-product-thumb">
                                                <a href="<?= h($productLink) ?>" class="d-block w-100 h-100">
                                                    <img src="<?= h($imgUrl) ?>" alt="<?= h($p['name']) ?>" loading="lazy">
                                                </a>
                                                <span class="gv-badge badge-dark">New</span>
                                            </div>
                                            <div class="d-flex flex-column flex-grow-1 px-1">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <span class="text-gv-muted" style="font-size: 0.74rem; font-weight: 500;"><?= h($p['category']) ?></span>
                                                    <span style="font-size: 0.74rem;" class="text-gv-muted"><i class="bi bi-star-fill text-warning me-1"></i><?= number_format((float)$p['rating'], 1) ?></span>
                                                </div>
                                                <h3 class="gv-product-title">
                                                    <a href="<?= h($productLink) ?>" class="text-decoration-none" style="color:inherit;"><?= h($p['name']) ?></a>
                                                </h3>
                                                <div class="mt-auto pt-2">
                                                    <div class="d-flex flex-wrap align-items-baseline gap-1">
                                                        <span class="gv-price"><?= formatINR((float)$p['price']) ?></span>
                                                        <?php if ($p['original_price'] !== null && (float)$p['original_price'] > (float)$p['price']):
                                                            $savePct = (int)round((((float)$p['original_price'] - (float)$p['price']) / (float)$p['original_price']) * 100);
                                                        ?>
                                                            <span class="gv-price-old"><?= formatINR((float)$p['original_price']) ?></span>
                                                            <span class="save-tag"><?= $savePct ?>% OFF</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="card-actions-row">
                                                        <button type="button" class="btn-card-cart add-to-cart-btn" data-id="<?= (int)$p['id'] ?>">
                                                            <i class="bi bi-bag-plus"></i><span>Add to Cart</span>
                                                        </button>
                                                        <button type="button" class="btn-card-buy buy-now-btn" data-id="<?= (int)$p['id'] ?>">
                                                            <i class="bi bi-lightning-charge-fill"></i><span>Buy Now</span>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </article>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
            <?php endif; ?>

            <!-- Store Trust & Policies -->
            <section id="policies" style="order: <?= (int)$orderMap['policies'] ?>;">
                <div class="row g-4 align-items-stretch">
                    <div class="col-lg-5">
                        <div class="seller-highlight-panel h-100 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <div>
                                        <div class="small opacity-75">Store Rating</div>
                                        <div class="fw-bold fs-5">Trusted Seller</div>
                                    </div>
                                    <span class="badge rounded-pill bg-white text-gv-blue px-3 py-2 fw-semibold">
                                        <i class="bi bi-star-fill text-warning me-1"></i><?= number_format((float)$vendor['rating'], 1) ?> / 5.0
                                    </span>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-4">
                                        <div class="seller-metric-box text-center">
                                            <div class="metric-val"><?= (int)$vendor['reviews_count'] ?></div>
                                            <div class="metric-lbl">Reviews</div>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="seller-metric-box text-center">
                                            <div class="metric-val"><?= h($vendor['orders_fulfilled']) ?></div>
                                            <div class="metric-lbl">Orders</div>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="seller-metric-box text-center">
                                            <div class="metric-val"><?= count($products) ?></div>
                                            <div class="metric-lbl">Products</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-3 small opacity-90">
                                <?php if (!empty($vendor['response_time'])): ?>
                                    <span><i class="bi bi-lightning-charge-fill me-1 text-warning"></i><?= h($vendor['response_time']) ?></span>
                                <?php endif; ?>
                                <span><i class="bi bi-calendar-check me-1"></i>Member since <?= h($joinedYear) ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-7">
                        <div class="row g-3 h-100">
                            <div class="col-md-4">
                                <div class="gv-policy-card">
                                    <i class="bi bi-truck fs-4 text-gv-blue mb-2 d-inline-block"></i>
                                    <h5 class="h6 fw-bold mb-1">Fast Dispatch</h5>
                                    <p class="small text-gv-muted mb-0"><?= h($vendor['shipping_note']) ?><?= !empty($vendor['location']) ? ' from ' . h($vendor['location']) : '' ?>.</p>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="gv-policy-card">
                                    <i class="bi bi-arrow-repeat fs-4 text-gv-blue mb-2 d-inline-block"></i>
                                    <h5 class="h6 fw-bold mb-1">Easy Returns</h5>
                                    <p class="small text-gv-muted mb-0"><?= h($vendor['return_policy']) ?> with buyer protection.</p>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="gv-policy-card">
                                    <i class="bi bi-chat-heart fs-4 text-gv-blue mb-2 d-inline-block"></i>
                                    <h5 class="h6 fw-bold mb-1">Direct Support</h5>
                                    <p class="small text-gv-muted mb-0"><?= h($vendor['response_time']) ?> — reach out anytime.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <!-- SELLER / STORE REVIEWS SECTION -->
            <section id="seller-reviews" style="order: <?= (int)$orderMap['reviews'] ?>;">
                <?php if ($storeFlash): ?>
                    <div class="alert alert-<?= h($storeFlash['type']) ?> alert-dismissible fade show rounded-4 border-0 shadow-sm mb-4" role="alert">
                        <i class="bi <?= $storeFlash['type'] === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>
                        <?= h($storeFlash['msg']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="row g-4">
                    <!-- Left: Review This Seller Form -->
                    <div class="col-lg-5">
                        <div class="review-panel h-100">
                            <h3 class="h5 fw-bold mb-1">Review <span class="text-gv-blue"><?= h($vendor['name']) ?></span></h3>
                            <p class="small text-gv-muted mb-3">Share your overall shopping &amp; delivery experience with this seller.</p>

                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                                <input type="hidden" name="action" value="add_vendor_review">

                                <div class="mb-2">
                                    <label class="form-label small fw-semibold mb-1 d-block">Rate Seller</label>
                                    <div class="star-picker">
                                        <?php for ($i = 5; $i >= 1; $i--): ?>
                                            <input type="radio" name="rating" id="vStar<?= $i ?>" value="<?= $i ?>" <?= $i === 5 ? 'checked' : '' ?>>
                                            <label for="vStar<?= $i ?>" title="<?= $i ?> stars"><i class="bi bi-star-fill"></i></label>
                                        <?php endfor; ?>
                                    </div>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label small fw-semibold mb-1">Your Name</label>
                                    <input type="text" name="reviewer_name" class="form-control form-control-sm rounded-3" required placeholder="e.g. Sneha Verma">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold mb-1">Your Feedback</label>
                                    <textarea name="comment" rows="3" class="form-control form-control-sm rounded-3" required placeholder="How was the service, packaging, and delivery?"></textarea>
                                </div>

                                <button type="submit" class="btn btn-gv-primary w-100 btn-sm py-2">
                                    <i class="bi bi-star-fill me-1"></i>Post Seller Review
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Right: Customer Reviews for Seller -->
                    <div class="col-lg-7">
                        <div class="review-panel h-100">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h3 class="h6 fw-bold mb-0">What Buyers Say About This Store (<?= count($vendorReviews) ?>)</h3>
                                <span class="badge rounded-pill" style="background:#FFF0E0;color:#D95800;">
                                    <i class="bi bi-star-fill me-1"></i><?= number_format((float)$vendor['rating'], 1) ?> / 5.0
                                </span>
                            </div>

                            <?php if (empty($vendorReviews)): ?>
                                <div class="text-center py-5 text-gv-muted">
                                    <i class="bi bi-chat-heart fs-1 opacity-50 d-block mb-2"></i>
                                    <p class="fw-semibold mb-1">No seller reviews yet</p>
                                    <small>Be the first to review <?= h($vendor['name']) ?>!</small>
                                </div>
                            <?php else: ?>
                                <div class="d-flex flex-column gap-3">
                                    <?php foreach ($vendorReviews as $vr): ?>
                                        <div class="review-card">
                                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="review-avatar"><?= h(makeInitials($vr['reviewer_name'])) ?></span>
                                                    <div>
                                                        <div class="fw-bold small"><?= h($vr['reviewer_name']) ?></div>
                                                        <div class="text-gv-muted" style="font-size:0.72rem;">
                                                            <?= date('M j, Y', strtotime($vr['created_at'])) ?>
                                                        </div>
                                                    </div>
                                                </div>
                                                <span class="small" style="color:#FF7A00;">
                                                    <?php for ($s = 1; $s <= 5; $s++): ?>
                                                        <i class="bi <?= $s <= (int)$vr['rating'] ? 'bi-star-fill' : 'bi-star' ?>"></i>
                                                    <?php endfor; ?>
                                                </span>
                                            </div>
                                            <p class="small text-gv-muted mb-0" style="line-height:1.55;">
                                                <?= nl2br(h($vr['comment'])) ?>
                                            </p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <!-- Footer -->
    <footer class="gv-footer py-4 mt-4">
        <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <strong class="text-dark"><?= h($vendor['name']) ?></strong>
                <span class="mx-2 opacity-50">•</span>
                <span><?= h($subdomainDisplay) ?></span>
            </div>
            <div>
                Hosted on <strong style="color:#003B95;">Smart<span style="color:#FF7A00;">b</span></strong> Multi-Vendor Platform &copy; <?= date('Y') ?>
            </div>
        </div>
    </footer>

    <!-- Mobile Floating Pill Dock -->
    <div class="gv-mobile-dock d-lg-none">
        <div class="gv-dock-pill">
            <a href="index.php?store=<?= urlencode($vendor['subdomain']) ?>" class="gv-dock-link active">
                <i class="bi bi-house-door-fill"></i><span>Home</span>
            </a>
            <a href="categories.php?store=<?= urlencode($vendor['subdomain']) ?>" class="gv-dock-link">
                <i class="bi bi-grid"></i><span>Categories</span>
            </a>
            <a href="products.php?store=<?= urlencode($vendor['subdomain']) ?>" class="gv-dock-link">
                <i class="bi bi-box-seam"></i><span>Products</span>
            </a>
        </div>
        <button type="button" class="gv-dock-fab position-relative" data-bs-toggle="offcanvas" data-bs-target="#cartDrawer" aria-label="Cart">
            <i class="bi bi-bag-fill"></i>
        </button>
    </div>

    <!-- Quick View Modal -->
    <div class="modal fade" id="quickViewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 overflow-hidden" style="border-radius: 24px;">
                <div class="row g-0">
                    <div class="col-md-6" style="background: var(--gv-bg);">
                        <img id="qvImage" src="" alt="" class="w-100 h-100 object-fit-cover" style="min-height: 300px;">
                    </div>
                    <div class="col-md-6 p-4 d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span id="qvCategory" class="gv-eyebrow"></span>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <h4 id="qvTitle" class="fw-bold mb-2"></h4>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <span id="qvPrice" class="h4 fw-bold text-gv-blue mb-0"></span>
                            <span id="qvOriginalPrice" class="text-muted text-decoration-line-through small d-none"></span>
                            <span id="qvDiscountBadge" class="save-tag d-none"></span>
                            <span class="small text-gv-muted ms-auto"><i class="bi bi-star-fill text-warning me-1"></i><span id="qvRating"></span></span>
                        </div>
                        <p id="qvDesc" class="text-gv-muted small mb-3"></p>
                        <div class="small text-success fw-semibold mb-4">
                            <i class="bi bi-check-circle-fill me-1"></i><span id="qvStock"></span>
                        </div>
                        <button id="qvAddBtn" type="button" class="btn btn-gv-primary mt-auto w-100 py-2">
                            <i class="bi bi-bag-plus me-1"></i>Add to Cart
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Contact Seller Modal -->
    <div class="modal fade" id="contactModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0" style="border-radius: 24px;">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold">Contact <span class="text-gv-blue"><?= h($vendor['name']) ?></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-gv-muted small mb-3"><?= h($vendor['response_time']) ?>. Send a direct inquiry to this vendor.</p>
                    <form onsubmit="event.preventDefault(); alert('Message sent to seller!'); bootstrap.Modal.getInstance(document.getElementById('contactModal')).hide();">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Your Name</label>
                            <input type="text" class="form-control rounded-3" required placeholder="Alex Rivera">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Email</label>
                            <input type="email" class="form-control rounded-3" required placeholder="alex@example.com">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Message</label>
                            <textarea class="form-control rounded-3" rows="3" required placeholder="Ask about delivery, bundles, or custom orders..."></textarea>
                        </div>
                        <button type="submit" class="btn btn-gv-primary w-100">Send Message</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Business Address Popup Modal -->
    <div class="modal fade" id="addressModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 22px;">
                <div class="modal-header border-0 pb-1">
                    <h5 class="modal-title fw-bold fs-6 d-flex align-items-center gap-2">
                        <i class="bi bi-geo-alt-fill text-gv-blue"></i> Store Address
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-2">
                    <div class="fw-bold small mb-1"><?= h($vendor['name']) ?></div>
                    <?php if (!empty($vendor['address'])): ?>
                        <p class="small text-gv-muted mb-2"><?= h($vendor['address']) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($vendor['location'])): ?>
                        <div class="small text-gv-muted mb-2">
                            <i class="bi bi-pin-map me-1 text-gv-blue"></i><?= h($vendor['location']) ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($vendor['business_hours'])): ?>
                        <div class="small text-gv-muted mb-2">
                            <i class="bi bi-clock me-1 text-gv-blue"></i><?= h($vendor['business_hours']) ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($vendor['phone'])): ?>
                        <div class="small text-gv-muted mb-3">
                            <i class="bi bi-telephone me-1 text-gv-blue"></i>
                            <a href="tel:<?= h($vendor['phone']) ?>" class="text-decoration-none text-dark fw-semibold"><?= h($vendor['phone']) ?></a>
                        </div>
                    <?php endif; ?>
                    <?php $mapsQuery = trim(($vendor['address'] ?? '') . ' ' . ($vendor['location'] ?? '')); ?>
                    <?php if ($mapsQuery !== ''): ?>
                        <a href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($mapsQuery) ?>"
                           target="_blank" rel="noopener" class="btn btn-gv-primary btn-sm w-100">
                            <i class="bi bi-map me-1"></i>Open in Google Maps
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Express Buy Now Modal -->
    <div class="modal fade" id="buyNowModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0" style="border-radius: 22px;">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-lightning-charge-fill me-1" style="color:#FF7A00;"></i>Express Checkout
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex align-items-center gap-3 p-2 rounded-3 mb-3" style="background:#F4F7FC;border:1px solid var(--gv-border);">
                        <img id="bnImage" src="" alt="" class="rounded-3 object-fit-cover" style="width:62px;height:62px;">
                        <div class="flex-grow-1 min-w-0">
                            <div id="bnTitle" class="fw-bold small text-truncate"></div>
                            <div id="bnPrice" class="fw-bold text-gv-blue"></div>
                        </div>
                    </div>
                    <form id="buyNowForm">
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">Full Name *</label>
                                <input type="text" name="buyer_name" class="form-control form-control-sm rounded-3" required
                                       placeholder="Your name" value="<?= h($activeBuyer['name'] ?? '') ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">Phone Number *</label>
                                <input type="tel" name="buyer_phone" class="form-control form-control-sm rounded-3" required
                                       placeholder="+91 98765 43210" value="<?= h($activeBuyer['phone'] ?? '') ?>">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">Email (for order history &amp; tracking)</label>
                            <input type="email" name="buyer_email" class="form-control form-control-sm rounded-3"
                                   placeholder="you@example.com" value="<?= h($activeBuyer['email'] ?? '') ?>">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">Delivery Address *</label>
                            <textarea name="shipping_address" class="form-control form-control-sm rounded-3" rows="2" required
                                      placeholder="House/Flat, Street, Area"><?= h($activeBuyer['address_line'] ?? '') ?></textarea>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">City</label>
                                <input type="text" name="city" class="form-control form-control-sm rounded-3"
                                       placeholder="Bengaluru" value="<?= h($activeBuyer['city'] ?? '') ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">Pincode</label>
                                <input type="text" name="pincode" class="form-control form-control-sm rounded-3"
                                       placeholder="560038" value="<?= h($activeBuyer['pincode'] ?? '') ?>">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Payment Method</label>
                            <select name="payment_method" class="form-select form-select-sm rounded-3">
                                <option value="cod">Cash on Delivery (COD)</option>
                                <option value="upi">UPI / GPay / PhonePe</option>
                            </select>
                        </div>
                        <div id="bnErrorBox" class="alert alert-danger py-2 px-3 small rounded-3 d-none mb-2"></div>
                        <button type="submit" id="bnSubmitBtn" class="btn btn-gv-primary w-100 py-2">
                            Confirm Order <i class="bi bi-check2-circle ms-1"></i>
                        </button>
                    </form>
                    <div id="bnSuccessBox" class="text-center py-3 d-none">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2"
                             style="width:56px;height:56px;background:#ECFDF5;color:#047857;font-size:1.6rem;">
                            <i class="bi bi-check-lg"></i>
                        </div>
                        <h5 class="fw-bold mb-1">Order Placed Successfully!</h5>
                        <p class="small text-muted mb-2">Save your Order ID to track delivery status anytime:</p>
                        <div class="fw-bold font-monospace fs-5 text-primary py-2 px-3 rounded-3 d-inline-block mb-3"
                             style="background:#EBF2FF;" id="bnOrderCode">SB-2026-0000</div>
                        <div class="d-flex flex-column gap-2">
                            <a href="#" id="bnTrackLink" class="btn btn-gv-primary w-100 py-2">
                                <i class="bi bi-truck me-1"></i>Track My Order Now
                            </a>
                            <button type="button" class="btn btn-light border rounded-pill btn-sm" data-bs-dismiss="modal">Continue Shopping</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Cart Offcanvas Drawer -->
    <div class="offcanvas offcanvas-end gv-offcanvas" tabindex="-1" id="cartDrawer" aria-labelledby="cartDrawerLabel">
        <div class="offcanvas-header bg-white border-bottom">
            <h5 class="offcanvas-title fw-bold" id="cartDrawerLabel">
                <i class="bi bi-bag-fill text-gv-blue me-2"></i>Your Cart
            </h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column">
            <div id="cartItems" class="flex-grow-1 overflow-auto"></div>
            <div class="bg-white rounded-4 p-3 mt-3 shadow-sm border">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="text-gv-muted fw-medium">Subtotal</span>
                    <span id="cartSubtotal" class="h5 fw-bold text-gv-blue mb-0">₹0</span>
                </div>
                <button id="checkoutBtn" class="btn btn-gv-primary w-100 py-2" disabled>
                    Proceed to Checkout <i class="bi bi-arrow-right ms-1"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS & Storefront Script -->
    <script>
        window.SMARTB_PRODUCTS   = <?= json_encode($productsJson, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        window.SMARTB_VENDOR_ID  = <?= (int)($vendor['id'] ?? 0) ?>;
        window.SMARTB_STORE_SLUG = <?= json_encode($vendor['subdomain'] ?? '') ?>;
        window.SMARTB_STORE_NAME = <?= json_encode($vendor['name'] ?? '') ?>;
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/storefront.js"></script>
    <script src="assets/js/pwa-install.js"></script>
    <script src="assets/js/store-notifications.js?v=3"></script>
</body>
</html>
