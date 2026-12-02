<?php
require_once __DIR__ . '/includes/db.php';

$pdo = getDB();
$vendor = resolveVendor($pdo);

if (!$vendor) {
    http_response_code(404);
    echo 'No vendor store configured yet. Please open <a href="admin/">Admin Panel</a>.';
    exit;
}

$prodStmt = $pdo->prepare('
    SELECT * FROM products
    WHERE vendor_id = ? AND is_active = 1
    ORDER BY id DESC
');
$prodStmt->execute([(int)$vendor['id']]);
$products = $prodStmt->fetchAll();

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

    <!-- Plus Jakarta Sans + Inter Fonts (Matching Login Page) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap 5.3 CSS & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Storefront Theme -->
    <link href="assets/css/storefront.css" rel="stylesheet">
</head>
<body>

    <!-- Clean Edge-to-Edge Sticky Store Header -->
    <nav class="store-top-header sticky-top">
        <div class="container py-2 py-md-3">
            <div class="d-flex align-items-center justify-content-between gap-3">
                <!-- Left: Seller Logo + Business Name -->
                <a href="index.php?store=<?= urlencode($vendor['subdomain']) ?>" class="d-flex align-items-center gap-2 text-decoration-none min-w-0">
                    <span class="store-brand-mark">
                        <?php if ($logoUrl): ?>
                            <img src="<?= h($logoUrl) ?>" alt="<?= h($vendor['name']) ?>">
                        <?php else: ?>
                            <?= h($vendor['logo_initials']) ?>
                        <?php endif; ?>
                    </span>
                    <span class="store-brand-name text-truncate"><?= h($vendor['name']) ?></span>
                </a>

                <!-- Center: Clean Squared Search Bar (Desktop) -->
                <div class="store-search-box mx-auto d-none d-md-block">
                    <i class="bi bi-search search-icon"></i>
                    <input type="search" id="storeSearch" class="form-control" placeholder="Search products in <?= h($vendor['name']) ?>...">
                </div>

                <!-- Right: Nav Link + Crisp Cart Button -->
                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <a href="#products" class="store-nav-link d-none d-lg-inline-flex align-items-center gap-1">
                        Products
                    </a>
                    <button class="store-cart-btn position-relative" data-bs-toggle="offcanvas" data-bs-target="#cartDrawer" aria-label="Open Cart">
                        <i class="bi bi-bag-fill"></i>
                        <span class="d-none d-sm-inline ms-1">Cart</span>
                        <span id="cartBadge" class="store-cart-badge">0</span>
                    </button>
                </div>
            </div>

            <!-- Integrated Mobile Search Bar -->
            <div class="d-md-none mt-2 pt-1">
                <div class="store-search-box w-100" style="max-width: 100%;">
                    <i class="bi bi-search search-icon"></i>
                    <input type="search" id="storeSearchMobile" class="form-control" placeholder="Search products...">
                </div>
            </div>
        </div>
    </nav>

    <!-- HERO SECTION: Unified Business Card with Tucked-In Cover Photo -->
    <header class="py-3 py-md-4">
        <div class="container">
            <div class="business-hero-card">
                <!-- Tucked-In Business Cover Photo -->
                <div class="business-cover-banner">
                    <?php if ($bannerUrl): ?>
                        <img src="<?= h($bannerUrl) ?>" alt="<?= h($vendor['name']) ?> business photo">
                    <?php endif; ?>
                    <div class="position-absolute top-0 start-0 end-0 p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span class="cover-glass-pill">
                            <i class="bi bi-shop-window me-1 text-warning"></i><?= h($vendor['business_type'] ?: 'Online Store') ?>
                        </span>
                        <span class="cover-glass-pill">
                            <i class="bi bi-globe2 me-1"></i><?= h($subdomainDisplay) ?>
                        </span>
                    </div>
                </div>

                <!-- Seamless Lower White Body with Overlapping Logo -->
                <div class="business-profile-body">
                    <div class="d-flex flex-column flex-sm-row align-items-start gap-3 gap-md-4">
                        <div class="seller-hero-avatar">
                            <?php if ($logoUrl): ?>
                                <img src="<?= h($logoUrl) ?>" alt="<?= h($vendor['name']) ?> logo">
                            <?php else: ?>
                                <?= h($vendor['logo_initials']) ?>
                            <?php endif; ?>
                        </div>
                        <div class="flex-grow-1">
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

    <!-- CATEGORY TILES STRIP (Directly Under Hero) -->
    <?php if (count($categories) > 1): ?>
    <section class="pb-3" id="categories">
        <div class="container">
            <div class="d-flex gap-2 overflow-auto pb-2" role="group" aria-label="Product categories">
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

    <!-- PRODUCTS SECTION -->
    <main id="products" class="py-4">
        <div class="container">
            <!-- Section Header -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h2 class="h4 fw-bold mb-0">
                        Best Selling <span class="text-gv-blue">Products</span>
                    </h2>
                    <small id="productCount" class="text-gv-muted"><?= count($products) ?> <?= count($products) === 1 ? 'product' : 'products' ?> available</small>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <select id="sortSelect" class="form-select form-select-sm border-0 shadow-sm"
                            style="border-radius: 999px; padding: 0.48rem 2.2rem 0.48rem 1rem; background-color: #fff; color: var(--gv-indigo); font-weight: 500;">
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

                                    <div class="mt-auto pt-2 d-flex justify-content-between align-items-center gap-2">
                                        <div>
                                            <div class="gv-price"><?= formatINR((float)$p['price']) ?></div>
                                            <?php if ($p['original_price'] !== null && (float)$p['original_price'] > (float)$p['price']): ?>
                                                <?php
                                                $saveAmt = (float)$p['original_price'] - (float)$p['price'];
                                                $savePct = (int)round(($saveAmt / (float)$p['original_price']) * 100);
                                                ?>
                                                <div class="d-flex flex-wrap align-items-center gap-1">
                                                    <span class="gv-price-old"><?= formatINR((float)$p['original_price']) ?></span>
                                                    <span class="save-tag"><?= $savePct ?>% OFF</span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <button type="button"
                                                class="btn-add-pill add-to-cart-btn"
                                                data-id="<?= (int)$p['id'] ?>"
                                                aria-label="Add <?= h($p['name']) ?> to cart">
                                            <i class="bi bi-bag-plus-fill me-1"></i>Add
                                        </button>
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

            <!-- Relocated Sales & Deals Promo Banner (Below Products Grid) -->
            <section class="mt-5">
                <div class="sales-spotlight-box p-4 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <span class="badge rounded-pill px-3 py-1 fw-bold" style="background:#FF7A00;color:#fff;font-size:0.74rem;">
                                <i class="bi bi-fire me-1"></i><?= $saleCount > 0 ? $saleCount . ' Deals Live' : 'Storefront Open' ?>
                            </span>
                            <span class="small fw-semibold" style="color:var(--gv-blue);">
                                <i class="bi bi-truck me-1"></i><?= h($vendor['shipping_note']) ?>
                            </span>
                        </div>
                        <h3 class="h4 fw-bold mb-1" style="color: var(--gv-indigo);">
                            <?php if ($maxDiscountPct > 0): ?>
                                Save up to <span style="color:#FF7A00;"><?= $maxDiscountPct ?>% OFF</span> on featured items
                            <?php else: ?>
                                Shop New <span style="color:#FF7A00;">Arrivals</span> from <?= h($vendor['name']) ?>
                            <?php endif; ?>
                        </h3>
                        <p class="small text-gv-muted mb-0">
                            Direct pricing from <?= h($vendor['name']) ?>. Fast checkout &amp; verified stock.
                        </p>
                    </div>
                    <div class="flex-shrink-0">
                        <a href="#products" class="btn btn-gv-primary px-4">
                            <i class="bi bi-bag-check-fill me-1"></i>Shop Best Sellers <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
            </section>

            <!-- Store Trust & Policies (Moved Down Below Products) -->
            <section id="policies" class="mt-5 pt-3">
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
            <a href="#" class="gv-dock-link active">
                <i class="bi bi-house-door-fill"></i><span>Home</span>
            </a>
            <a href="#categories" class="gv-dock-link">
                <i class="bi bi-grid"></i><span>Categories</span>
            </a>
            <a href="#products" class="gv-dock-link">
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
                <button id="checkoutBtn" class="btn btn-gv-primary w-100 py-2" disabled
                        onclick="alert('Checkout flow will be built in the next phase!');">
                    Proceed to Checkout <i class="bi bi-arrow-right ms-1"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS & Storefront Script -->
    <script>
        window.SMARTB_PRODUCTS = <?= json_encode($productsJson, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/storefront.js"></script>
</body>
</html>
