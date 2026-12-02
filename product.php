<?php
require_once __DIR__ . '/includes/db.php';

$pdo = getDB();
$productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($productId <= 0) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    http_response_code(404);
    echo 'Product not found. <a href="index.php">Back to store</a>';
    exit;
}

$vStmt = $pdo->prepare('SELECT * FROM vendors WHERE id = ? LIMIT 1');
$vStmt->execute([(int)$product['vendor_id']]);
$vendor = $vStmt->fetch();

if (!$vendor) {
    header('Location: index.php');
    exit;
}

// Load gallery media (extra photos + videos)
$mStmt = $pdo->prepare('SELECT * FROM product_media WHERE product_id = ? ORDER BY sort_order ASC, id ASC');
$mStmt->execute([$productId]);
$extraMedia = $mStmt->fetchAll();

// Build unified gallery array starting with primary product photo
$gallery = [];
$primaryImg = assetUrl($product['image_path']) ?: 'https://placehold.co/800x800/F4F7FC/003B95?text=No+Image';
$gallery[] = [
    'type' => 'image',
    'src'  => $primaryImg,
];

foreach ($extraMedia as $m) {
    $src = assetUrl($m['media_path']);
    if ($src) {
        $gallery[] = [
            'type' => $m['media_type'] === 'video' ? 'video' : 'image',
            'src'  => $src,
        ];
    }
}

// Helper to detect YouTube URLs for clean embedding
function youtubeEmbedUrl(string $url): ?string {
    if (preg_match('~(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([A-Za-z0-9_-]{11})~', $url, $matches)) {
        return 'https://www.youtube.com/embed/' . $matches[1];
    }
    return null;
}

// Related / more products from this seller
$relStmt = $pdo->prepare('
    SELECT * FROM products
    WHERE vendor_id = ? AND id != ? AND is_active = 1
    ORDER BY (category = ?) DESC, id DESC
    LIMIT 4
');
$relStmt->execute([(int)$vendor['id'], $productId, $product['category']]);
$relatedProducts = $relStmt->fetchAll();

$logoUrl = assetUrl($vendor['logo_path']);
$storeUrl = 'index.php?store=' . urlencode($vendor['subdomain']);

$hasDiscount = $product['original_price'] !== null && (float)$product['original_price'] > (float)$product['price'];
$saveAmt = $hasDiscount ? ((float)$product['original_price'] - (float)$product['price']) : 0;
$savePct = $hasDiscount ? (int)round(($saveAmt / (float)$product['original_price']) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($product['name']) ?> — <?= h($vendor['name']) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/storefront.css" rel="stylesheet">

    <style>
        .pdp-media-stage {
            position: relative;
            aspect-ratio: 4 / 3;
            background: #EEF3FA;
            border-radius: 22px;
            overflow: hidden;
            border: 1px solid var(--gv-border);
            box-shadow: var(--gv-shadow-sm);
        }
        .pdp-media-stage img,
        .pdp-media-stage video,
        .pdp-media-stage iframe {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border: 0;
            display: block;
        }
        .pdp-nav-arrow {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.92);
            border: 1px solid var(--gv-border);
            color: var(--gv-indigo);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 6px 16px rgba(0, 59, 149, 0.12);
            z-index: 3;
        }
        .pdp-nav-arrow:hover {
            background: #fff;
            color: #FF7A00;
        }
        .pdp-thumb {
            position: relative;
            width: 78px;
            height: 78px;
            border-radius: 14px;
            overflow: hidden;
            border: 2px solid transparent;
            background: #EEF3FA;
            cursor: pointer;
            flex-shrink: 0;
            padding: 0;
            transition: border-color 0.16s ease, transform 0.16s ease;
        }
        .pdp-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .pdp-thumb.active {
            border-color: #FF7A00;
            transform: translateY(-2px);
        }
        .pdp-thumb-video {
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, #003B95, #07193A);
            color: #fff;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            font-size: 0.65rem;
            font-weight: 700;
        }
        .pdp-info-card {
            background: #fff;
            border: 1px solid var(--gv-border);
            border-radius: 24px;
            padding: 1.75rem;
            box-shadow: var(--gv-shadow-sm);
        }
        .pdp-qty-box {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: var(--gv-bg);
            border: 1px solid var(--gv-border);
            border-radius: 999px;
            padding: 0.3rem 0.5rem;
        }
        .pdp-qty-box button {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            border: none;
            background: #fff;
            color: var(--gv-indigo);
            font-weight: 700;
            box-shadow: 0 2px 6px rgba(0, 59, 149, 0.08);
        }
    </style>
</head>
<body>

    <!-- Clean Edge-to-Edge Sticky Store Header -->
    <nav class="store-top-header sticky-top">
        <div class="container py-2 py-md-3 d-flex align-items-center justify-content-between gap-2">
            <a href="<?= h($storeUrl) ?>" class="d-flex align-items-center gap-2 text-decoration-none min-w-0">
                <span class="store-brand-mark">
                    <?php if ($logoUrl): ?>
                        <img src="<?= h($logoUrl) ?>" alt="<?= h($vendor['name']) ?>">
                    <?php else: ?>
                        <?= h($vendor['logo_initials']) ?>
                    <?php endif; ?>
                </span>
                <span class="store-brand-name text-truncate"><?= h($vendor['name']) ?></span>
            </a>

            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <a href="<?= h($storeUrl) ?>" class="store-nav-link">
                    <i class="bi bi-arrow-left me-1"></i>All Products
                </a>
                <button class="store-cart-btn position-relative" data-bs-toggle="offcanvas" data-bs-target="#cartDrawer" aria-label="Open Cart">
                    <i class="bi bi-bag-fill"></i>
                    <span class="d-none d-sm-inline ms-1">Cart</span>
                    <span id="pdpCartBadge" class="store-cart-badge">0</span>
                </button>
            </div>
        </div>
    </nav>

    <!-- Product Detail Main Content -->
    <main class="container py-4">
        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= h($storeUrl) ?>" class="text-decoration-none text-gv-blue"><?= h($vendor['name']) ?></a></li>
                <li class="breadcrumb-item text-gv-muted"><?= h($product['category']) ?></li>
                <li class="breadcrumb-item active text-truncate" aria-current="page" style="max-width:240px;"><?= h($product['name']) ?></li>
            </ol>
        </nav>

        <div class="row g-4 align-items-start">
            <!-- Left: Multi-Image & Video Gallery -->
            <div class="col-lg-6">
                <div class="pdp-media-stage" id="mediaStage">
                    <?php if (!empty($product['badge'])): ?>
                        <span class="gv-badge badge-<?= h($product['badge_type'] ?: 'accent') ?>" style="z-index: 4;">
                            <?= h($product['badge']) ?>
                        </span>
                    <?php endif; ?>

                    <div id="mediaViewport" class="w-100 h-100">
                        <img src="<?= h($gallery[0]['src']) ?>" alt="<?= h($product['name']) ?>">
                    </div>

                    <?php if (count($gallery) > 1): ?>
                        <button type="button" class="pdp-nav-arrow start-0 ms-2" id="prevMediaBtn" aria-label="Previous media">
                            <i class="bi bi-chevron-left"></i>
                        </button>
                        <button type="button" class="pdp-nav-arrow end-0 me-2" id="nextMediaBtn" aria-label="Next media">
                            <i class="bi bi-chevron-right"></i>
                        </button>
                    <?php endif; ?>
                </div>

                <!-- Thumbnail Strip (Photos + Video) -->
                <?php if (count($gallery) > 1): ?>
                    <div class="d-flex gap-2 overflow-auto pt-3 pb-1" id="thumbStrip">
                        <?php foreach ($gallery as $idx => $item): ?>
                            <button type="button"
                                    class="pdp-thumb <?= $idx === 0 ? 'active' : '' ?>"
                                    data-index="<?= $idx ?>"
                                    aria-label="View item <?= $idx + 1 ?>">
                                <?php if ($item['type'] === 'video'): ?>
                                    <div class="pdp-thumb-video">
                                        <i class="bi bi-play-circle-fill fs-4 mb-1" style="color:#FF7A00;"></i>
                                        <span>VIDEO</span>
                                    </div>
                                <?php else: ?>
                                    <img src="<?= h($item['src']) ?>" alt="Thumbnail <?= $idx + 1 ?>">
                                <?php endif; ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Right: Product Details, Description & Purchase Controls -->
            <div class="col-lg-6">
                <div class="pdp-info-card">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <span class="badge rounded-pill px-3 py-1" style="background:#E8F0FE;color:#003B95;font-weight:600;">
                            <?= h($product['category']) ?>
                        </span>
                        <span class="small fw-semibold text-gv-muted">
                            <i class="bi bi-star-fill text-warning me-1"></i><?= number_format((float)$product['rating'], 1) ?>
                            (<?= (int)$product['reviews'] ?> reviews)
                        </span>
                    </div>

                    <h1 class="h2 fw-bold mb-3"><?= h($product['name']) ?></h1>

                    <!-- Price & Savings -->
                    <div class="d-flex flex-wrap align-items-baseline gap-2 mb-3">
                        <span class="h2 fw-bold mb-0" style="color:#003B95;"><?= formatINR((float)$product['price']) ?></span>
                        <?php if ($hasDiscount): ?>
                            <span class="fs-5 text-muted text-decoration-line-through"><?= formatINR((float)$product['original_price']) ?></span>
                            <span class="badge rounded-pill px-3 py-1 fw-bold" style="background:#FFF0E0;color:#D95800;">
                                Save <?= formatINR($saveAmt) ?> (<?= $savePct ?>% OFF)
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Stock Indicator -->
                    <div class="small fw-semibold mb-4 <?= (int)$product['stock'] > 0 ? 'text-success' : 'text-danger' ?>">
                        <i class="bi <?= (int)$product['stock'] > 0 ? 'bi-check-circle-fill' : 'bi-x-circle-fill' ?> me-1"></i>
                        <?= (int)$product['stock'] > 0 ? (int)$product['stock'] . ' in stock — ready to ship' : 'Currently out of stock' ?>
                    </div>

                    <!-- Quantity + Add to Cart -->
                    <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
                        <div class="pdp-qty-box">
                            <button type="button" id="qtyMinus">−</button>
                            <span id="qtyValue" class="px-2 fw-bold">1</span>
                            <button type="button" id="qtyPlus">+</button>
                        </div>

                        <button type="button" id="pdpAddBtn" class="btn btn-gv-primary flex-grow-1 py-2" <?= (int)$product['stock'] <= 0 ? 'disabled' : '' ?>>
                            <i class="bi bi-bag-plus-fill me-1"></i>Add to Cart
                        </button>
                    </div>

                    <!-- Item Description -->
                    <div class="border-top pt-3 mb-3">
                        <h2 class="h6 fw-bold mb-2">Product Description</h2>
                        <p class="text-gv-muted mb-0" style="line-height: 1.65; font-size: 0.94rem;">
                            <?= nl2br(h($product['description'] ?: 'No detailed description provided yet.')) ?>
                        </p>
                    </div>

                    <!-- Seller Guarantees -->
                    <div class="border-top pt-3 d-flex flex-column gap-2 small text-gv-muted">
                        <?php if (!empty($vendor['shipping_note'])): ?>
                            <div><i class="bi bi-truck text-gv-blue me-2"></i><?= h($vendor['shipping_note']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($vendor['return_policy'])): ?>
                            <div><i class="bi bi-arrow-repeat text-gv-blue me-2"></i><?= h($vendor['return_policy']) ?></div>
                        <?php endif; ?>
                        <div><i class="bi bi-shield-check text-gv-blue me-2"></i>Sold directly by <strong><?= h($vendor['name']) ?></strong></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- More Products from This Seller -->
        <?php if (!empty($relatedProducts)): ?>
            <section class="mt-5 pt-3">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2 class="h4 fw-bold mb-0">
                        More from <span class="text-gv-blue"><?= h($vendor['name']) ?></span>
                    </h2>
                    <a href="<?= h($storeUrl) ?>" class="small fw-semibold text-decoration-none text-gv-blue">
                        View All <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>

                <div class="row row-cols-2 row-cols-md-4 g-3 g-md-4">
                    <?php foreach ($relatedProducts as $rp): ?>
                        <?php $rImg = assetUrl($rp['image_path']) ?: 'https://placehold.co/600x600/F4F7FC/003B95?text=No+Image'; ?>
                        <div class="col">
                            <a href="product.php?id=<?= (int)$rp['id'] ?>&store=<?= urlencode($vendor['subdomain']) ?>" class="text-decoration-none">
                                <article class="gv-product-card">
                                    <div class="gv-product-thumb">
                                        <img src="<?= h($rImg) ?>" alt="<?= h($rp['name']) ?>" loading="lazy">
                                        <?php if (!empty($rp['badge'])): ?>
                                            <span class="gv-badge badge-<?= h($rp['badge_type'] ?: 'accent') ?>"><?= h($rp['badge']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="px-1 d-flex flex-column flex-grow-1">
                                        <span class="text-gv-muted" style="font-size:0.74rem;"><?= h($rp['category']) ?></span>
                                        <h3 class="gv-product-title"><?= h($rp['name']) ?></h3>
                                        <div class="mt-auto pt-1">
                                            <span class="gv-price"><?= formatINR((float)$rp['price']) ?></span>
                                            <?php if ($rp['original_price'] !== null && (float)$rp['original_price'] > (float)$rp['price']): ?>
                                                <span class="gv-price-old ms-1"><?= formatINR((float)$rp['original_price']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </article>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <!-- Cart Offcanvas Drawer -->
    <div class="offcanvas offcanvas-end gv-offcanvas" tabindex="-1" id="cartDrawer">
        <div class="offcanvas-header bg-white border-bottom">
            <h5 class="offcanvas-title fw-bold">
                <i class="bi bi-bag-fill text-gv-blue me-2"></i>Your Cart
            </h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column">
            <div id="pdpCartItems" class="flex-grow-1 overflow-auto"></div>
            <div class="bg-white rounded-4 p-3 mt-3 shadow-sm border">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="text-gv-muted fw-medium">Subtotal</span>
                    <span id="pdpCartSubtotal" class="h5 fw-bold text-gv-blue mb-0">₹0</span>
                </div>
                <button id="pdpCheckoutBtn" class="btn btn-gv-primary w-100 py-2" disabled onclick="alert('Checkout flow coming next!');">
                    Proceed to Checkout <i class="bi bi-arrow-right ms-1"></i>
                </button>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const gallery = <?= json_encode(array_map(static function ($item) {
            $yt = $item['type'] === 'video' ? youtubeEmbedUrl($item['src']) : null;
            return [
                'type'    => $item['type'],
                'src'     => $item['src'],
                'youtube' => $yt,
            ];
        }, $gallery), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        const productData = <?= json_encode([
            'id'    => (int)$product['id'],
            'name'  => $product['name'],
            'price' => (float)$product['price'],
            'stock' => (int)$product['stock'],
            'image' => $primaryImg,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        let activeIdx = 0;
        const viewport = document.getElementById('mediaViewport');
        const thumbs = document.querySelectorAll('.pdp-thumb');

        function renderMedia(idx) {
            activeIdx = (idx + gallery.length) % gallery.length;
            const item = gallery[activeIdx];
            if (item.type === 'video') {
                if (item.youtube) {
                    viewport.innerHTML = `<iframe src="${item.youtube}?autoplay=1" allow="autoplay; encrypted-media" allowfullscreen></iframe>`;
                } else {
                    viewport.innerHTML = `<video src="${item.src}" controls autoplay muted playsinline style="background:#000;"></video>`;
                }
            } else {
                viewport.innerHTML = `<img src="${item.src}" alt="${productData.name}">`;
            }
            thumbs.forEach((t, i) => t.classList.toggle('active', i === activeIdx));
        }

        thumbs.forEach((btn) => {
            btn.addEventListener('click', () => renderMedia(Number(btn.dataset.index)));
        });
        document.getElementById('prevMediaBtn')?.addEventListener('click', () => renderMedia(activeIdx - 1));
        document.getElementById('nextMediaBtn')?.addEventListener('click', () => renderMedia(activeIdx + 1));

        // Quantity & Simple Cart Preview
        let qty = 1;
        let cartQty = 0;
        const qtyValue = document.getElementById('qtyValue');
        document.getElementById('qtyMinus')?.addEventListener('click', () => {
            qty = Math.max(1, qty - 1);
            qtyValue.textContent = String(qty);
        });
        document.getElementById('qtyPlus')?.addEventListener('click', () => {
            qty = Math.min(Math.max(1, productData.stock), qty + 1);
            qtyValue.textContent = String(qty);
        });

        function formatINRJS(val) {
            const num = Number(val);
            const isWhole = Math.abs(num - Math.round(num)) < 0.005;
            return '₹' + num.toLocaleString('en-IN', {
                minimumFractionDigits: isWhole ? 0 : 2,
                maximumFractionDigits: 2,
            });
        }

        function renderPdpCart() {
            const badge = document.getElementById('pdpCartBadge');
            const itemsEl = document.getElementById('pdpCartItems');
            const subEl = document.getElementById('pdpCartSubtotal');
            const chkBtn = document.getElementById('pdpCheckoutBtn');

            badge.textContent = String(cartQty);
            if (cartQty <= 0) {
                itemsEl.innerHTML = '<div class="text-center py-5 text-gv-muted"><i class="bi bi-bag fs-1 opacity-50 d-block mb-2"></i>Your cart is empty</div>';
                subEl.textContent = '₹0';
                chkBtn.disabled = true;
                return;
            }
            const sub = productData.price * cartQty;
            subEl.textContent = formatINRJS(sub);
            chkBtn.disabled = false;
            itemsEl.innerHTML = `
                <div class="gv-cart-item d-flex gap-3 align-items-center">
                    <img src="${productData.image}" class="rounded-3 object-fit-cover" style="width:62px;height:62px;">
                    <div class="flex-grow-1 min-w-0">
                        <div class="fw-semibold text-truncate small">${productData.name}</div>
                        <div class="text-gv-blue fw-bold small">${formatINRJS(productData.price)} &times; ${cartQty}</div>
                    </div>
                </div>`;
        }

        document.getElementById('pdpAddBtn')?.addEventListener('click', () => {
            cartQty += qty;
            renderPdpCart();
            bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('cartDrawer')).show();
        });

        renderPdpCart();
    </script>
</body>
</html>
