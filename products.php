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

$pStmt = $pdo->prepare('SELECT * FROM products WHERE vendor_id = ? AND is_active = 1 ORDER BY id DESC');
$pStmt->execute([(int)$vendor['id']]);
$products = $pStmt->fetchAll();

$categories = ['All'];
foreach ($products as $p) {
    $cat = trim((string)$p['category']);
    if ($cat !== '' && !in_array($cat, $categories, true)) {
        $categories[] = $cat;
    }
}

$initialCategory = trim((string)($_GET['category'] ?? 'All'));
if (!in_array($initialCategory, $categories, true)) {
    $initialCategory = 'All';
}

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

$logoUrl = assetUrl($vendor['logo_path']);
$storeQ  = urlencode($vendor['subdomain']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $initialCategory !== 'All' ? h($initialCategory) . ' — ' : 'All Products — ' ?><?= h($vendor['name']) ?></title>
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
                <a href="categories.php?store=<?= $storeQ ?>" class="store-nav-link d-none d-md-inline-flex align-items-center gap-1">
                    <i class="bi bi-grid"></i> Categories
                </a>
                <a href="track.php?store=<?= $storeQ ?>" class="store-nav-link d-inline-flex align-items-center gap-1" title="Track Order">
                    <i class="bi bi-truck"></i><span class="d-none d-md-inline">Track</span>
                </a>
                <button class="store-cart-btn position-relative" data-bs-toggle="offcanvas" data-bs-target="#cartDrawer" aria-label="Open Cart">
                    <i class="bi bi-bag-fill"></i>
                    <span class="d-none d-sm-inline ms-1">Cart</span>
                    <span id="cartBadge" class="store-cart-badge">0</span>
                </button>
            </div>
        </div>
    </nav>

    <main class="container py-4 pb-5">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <div>
                <div class="small fw-bold text-uppercase mb-1" style="color:var(--gv-accent);letter-spacing:0.08em;">Full Store Catalog</div>
                <h1 class="h3 fw-bold mb-0">
                    <?= $initialCategory !== 'All' ? h($initialCategory) : 'All' ?> <span class="text-gv-blue">Products</span>
                </h1>
                <small id="productCount" class="text-gv-muted"><?= count($products) ?> products available</small>
            </div>
            <select id="sortSelect" class="form-select form-select-sm border-0 shadow-sm"
                    style="width: auto; border-radius: 999px; padding: 0.44rem 2.1rem 0.44rem 0.95rem; background-color: #fff; color: var(--gv-indigo); font-weight: 500;">
                <option value="featured">Sort: Featured</option>
                <option value="price-asc">Price: Low to High</option>
                <option value="price-desc">Price: High to Low</option>
                <option value="rating">Top Rated</option>
            </select>
        </div>

        <!-- Search Bar -->
        <div class="store-search-box products-search-box mb-3">
            <i class="bi bi-search search-icon"></i>
            <input type="search" id="storeSearch" class="form-control" placeholder="Search products in <?= h($vendor['name']) ?>...">
        </div>

        <!-- Compact Category Filter Pills -->
        <div class="d-flex gap-2 overflow-auto py-1 mb-4 category-scroll-strip" role="group" aria-label="Filter by category">
            <?php foreach ($categories as $cat): ?>
                <button type="button"
                        class="category-tile <?= $cat === $initialCategory ? 'active' : '' ?>"
                        data-category="<?= h($cat) ?>">
                    <span class="cat-icon"><i class="bi <?= $cat === 'All' ? 'bi-grid-fill' : 'bi-tag' ?>"></i></span>
                    <span><?= h($cat) ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <!-- Full Detailed Product Grid -->
        <div id="productGrid" class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3 g-md-4">
            <?php foreach ($products as $p):
                $imgUrl      = assetUrl($p['image_path']) ?: 'https://placehold.co/600x600/F5F4FF/5B63FF?text=No+Image';
                $productLink = 'product.php?id=' . (int)$p['id'] . '&store=' . $storeQ;
            ?>
                <div class="col product-col"
                     data-id="<?= (int)$p['id'] ?>"
                     data-category="<?= h($p['category']) ?>"
                     data-name="<?= h($p['name']) ?>"
                     data-price="<?= (float)$p['price'] ?>"
                     data-rating="<?= (float)$p['rating'] ?>">
                    <article class="gv-product-card">
                        <div class="gv-product-thumb">
                            <a href="<?= h($productLink) ?>" class="d-block w-100 h-100">
                                <img src="<?= h($imgUrl) ?>" alt="<?= h($p['name']) ?>" loading="lazy">
                            </a>
                            <?php if (!empty($p['badge'])): ?>
                                <span class="gv-badge badge-<?= h($p['badge_type'] ?: 'accent') ?>"><?= h($p['badge']) ?></span>
                            <?php endif; ?>
                            <button type="button" class="gv-quick-view quick-view-btn" data-id="<?= (int)$p['id'] ?>">
                                <i class="bi bi-eye me-1 text-gv-blue"></i>Quick View
                            </button>
                        </div>

                        <div class="d-flex flex-column flex-grow-1 px-1">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-gv-muted" style="font-size: 0.72rem; font-weight: 600;"><?= h($p['category']) ?></span>
                                <span style="font-size: 0.72rem;" class="text-gv-muted">
                                    <i class="bi bi-star-fill text-warning me-1"></i><?= number_format((float)$p['rating'], 1) ?> (<?= (int)$p['reviews'] ?>)
                                </span>
                            </div>

                            <h2 class="gv-product-title">
                                <a href="<?= h($productLink) ?>" class="text-decoration-none" style="color:inherit;"><?= h($p['name']) ?></a>
                            </h2>

                            <?php if (!empty($p['description'])): ?>
                                <p class="text-gv-muted mb-2 d-none d-sm-block" style="font-size:0.75rem;line-height:1.4;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                                    <?= h($p['description']) ?>
                                </p>
                            <?php endif; ?>

                            <div class="mt-auto pt-1">
                                <div class="d-flex flex-wrap align-items-baseline gap-1">
                                    <span class="gv-price"><?= formatINR((float)$p['price']) ?></span>
                                    <?php if ($p['original_price'] !== null && (float)$p['original_price'] > (float)$p['price']):
                                        $savePct = (int)round((((float)$p['original_price'] - (float)$p['price']) / (float)$p['original_price']) * 100);
                                    ?>
                                        <span class="gv-price-old"><?= formatINR((float)$p['original_price']) ?></span>
                                        <span class="save-tag"><?= $savePct ?>% OFF</span>
                                    <?php endif; ?>
                                </div>
                                <div class="small text-success fw-semibold mt-1" style="font-size:0.7rem;">
                                    <i class="bi bi-check-circle-fill me-1"></i><?= (int)$p['stock'] > 0 ? (int)$p['stock'] . ' in stock' : 'Out of stock' ?>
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

        <div id="emptyState" class="text-center py-5 d-none">
            <i class="bi bi-search fs-1 text-gv-blue opacity-50"></i>
            <p class="mt-2 mb-0 fw-semibold">No products match your filter</p>
            <small class="text-gv-muted">Try another category or clear your search term.</small>
        </div>
    </main>

    <!-- Mobile Floating Pill Dock -->
    <div class="gv-mobile-dock d-lg-none">
        <div class="gv-dock-pill">
            <a href="index.php?store=<?= $storeQ ?>" class="gv-dock-link">
                <i class="bi bi-house-door-fill"></i><span>Home</span>
            </a>
            <a href="categories.php?store=<?= $storeQ ?>" class="gv-dock-link">
                <i class="bi bi-grid"></i><span>Categories</span>
            </a>
            <a href="products.php?store=<?= $storeQ ?>" class="gv-dock-link active">
                <i class="bi bi-box-seam-fill"></i><span>Products</span>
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
                        <img id="qvImage" src="" alt="" class="w-100 h-100 object-fit-cover" style="min-height: 280px;">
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

    <!-- Express Buy Now Modal -->
    <div class="modal fade" id="buyNowModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0" style="border-radius: 22px;">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold"><i class="bi bi-lightning-charge-fill me-1" style="color:#FF7A00;"></i>Express Checkout</h5>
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
                                <input type="text" name="buyer_name" class="form-control form-control-sm rounded-3" required value="<?= h($activeBuyer['name'] ?? '') ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">Phone *</label>
                                <input type="tel" name="buyer_phone" class="form-control form-control-sm rounded-3" required value="<?= h($activeBuyer['phone'] ?? '') ?>">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">Email</label>
                            <input type="email" name="buyer_email" class="form-control form-control-sm rounded-3" value="<?= h($activeBuyer['email'] ?? '') ?>">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">Delivery Address *</label>
                            <textarea name="shipping_address" class="form-control form-control-sm rounded-3" rows="2" required><?= h($activeBuyer['address_line'] ?? '') ?></textarea>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">City</label>
                                <input type="text" name="city" class="form-control form-control-sm rounded-3" value="<?= h($activeBuyer['city'] ?? '') ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">Pincode</label>
                                <input type="text" name="pincode" class="form-control form-control-sm rounded-3" value="<?= h($activeBuyer['pincode'] ?? '') ?>">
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
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2" style="width:56px;height:56px;background:#ECFDF5;color:#047857;font-size:1.6rem;">
                            <i class="bi bi-check-lg"></i>
                        </div>
                        <h5 class="fw-bold mb-1">Order Placed!</h5>
                        <div class="fw-bold font-monospace fs-5 text-primary py-2 px-3 rounded-3 d-inline-block mb-3" style="background:#EBF2FF;" id="bnOrderCode"></div>
                        <a href="#" id="bnTrackLink" class="btn btn-gv-primary w-100 py-2">
                            <i class="bi bi-truck me-1"></i>Track My Order Now
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Cart Offcanvas Drawer -->
    <div class="offcanvas offcanvas-end gv-offcanvas" tabindex="-1" id="cartDrawer" aria-labelledby="cartDrawerLabel">
        <div class="offcanvas-header bg-white border-bottom">
            <h5 class="offcanvas-title fw-bold" id="cartDrawerLabel"><i class="bi bi-bag-fill text-gv-blue me-2"></i>Your Cart</h5>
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

    <script>
        window.SMARTB_PRODUCTS   = <?= json_encode($productsJson, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        window.SMARTB_VENDOR_ID  = <?= (int)$vendor['id'] ?>;
        window.SMARTB_STORE_SLUG = <?= json_encode($vendor['subdomain']) ?>;
        window.SMARTB_STORE_NAME = <?= json_encode($vendor['name']) ?>;
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/storefront.js"></script>
    <script src="assets/js/pwa-install.js"></script>
    <script src="assets/js/store-notifications.js?v=1"></script>
    <?php if ($initialCategory !== 'All'): ?>
    <script>
        // Trigger initial category filter when coming from categories.php
        window.addEventListener('DOMContentLoaded', () => {
            document.querySelector(`.category-tile[data-category="<?= h($initialCategory) ?>"]`)?.click();
        });
    </script>
    <?php endif; ?>
</body>
</html>
