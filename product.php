<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/theme_helper.php';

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

// Handle Product Review Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_product_review') {
    if (verify_csrf($_POST['csrf_token'] ?? null)) {
        $reviewerName = trim($_POST['reviewer_name'] ?? '');
        $rating       = max(1, min(5, (int)($_POST['rating'] ?? 5)));
        $comment      = trim($_POST['comment'] ?? '');

        if ($reviewerName !== '' && $comment !== '') {
            $ins = $pdo->prepare('INSERT INTO product_reviews (product_id, reviewer_name, rating, comment) VALUES (?, ?, ?, ?)');
            $ins->execute([$productId, $reviewerName, $rating, $comment]);

            // Recalculate product average rating & review count
            $agg = $pdo->prepare('SELECT AVG(rating) AS avg_r, COUNT(*) AS cnt FROM product_reviews WHERE product_id = ?');
            $agg->execute([$productId]);
            $stats = $agg->fetch();
            if ($stats && (int)$stats['cnt'] > 0) {
                $upd = $pdo->prepare('UPDATE products SET rating = ?, reviews = ? WHERE id = ?');
                $upd->execute([round((float)$stats['avg_r'], 1), (int)$stats['cnt'], $productId]);
            }

            $_SESSION['pdp_flash'] = ['type' => 'success', 'msg' => 'Thank you! Your product review has been published.'];
        } else {
            $_SESSION['pdp_flash'] = ['type' => 'danger', 'msg' => 'Please enter your name and review comment.'];
        }
    }
    header('Location: product.php?id=' . $productId . '&store=' . urlencode($vendor['subdomain']) . '#product-reviews');
    exit;
}

// Load product reviews & star breakdown
$revStmt = $pdo->prepare('SELECT * FROM product_reviews WHERE product_id = ? ORDER BY id DESC');
$revStmt->execute([$productId]);
$productReviews = $revStmt->fetchAll();

$starCounts = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
foreach ($productReviews as $rev) {
    $rVal = max(1, min(5, (int)$rev['rating']));
    $starCounts[$rVal]++;
}
$totalProdReviews = count($productReviews);
$pdpFlash = $_SESSION['pdp_flash'] ?? null;
unset($_SESSION['pdp_flash']);
$token = csrf_token();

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
    <link rel="manifest" href="manifest.php?store=<?= urlencode($vendor['subdomain']) ?>">
    <meta name="theme-color" content="<?= h($vendor['theme_primary'] ?? '#003B95') ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/storefront.css" rel="stylesheet">
    <?= renderVendorThemeStyle($vendor) ?>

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
        .pdp-opt-btn {
            border: 1.5px solid var(--gv-border);
            background: #FFFFFF;
            color: var(--gv-indigo);
            border-radius: 999px;
            padding: 0.34rem 0.85rem;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .pdp-opt-btn:hover {
            border-color: var(--gv-blue);
            color: var(--gv-blue);
        }
        .pdp-opt-btn.active {
            background: var(--gv-blue);
            border-color: var(--gv-blue);
            color: #FFFFFF;
            box-shadow: 0 4px 12px rgba(var(--gv-primary-rgb), 0.25);
        }
        .pdp-swatch-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            border: 1px solid rgba(0, 0, 0, 0.18);
            display: inline-block;
            flex-shrink: 0;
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
                <a href="<?= h($storeUrl) ?>" class="store-nav-link px-2 px-sm-3" aria-label="Back to all products" title="All Products">
                    <i class="bi bi-arrow-left"></i><span class="d-none d-sm-inline ms-1">All Products</span>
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
                    <div class="small fw-semibold mb-3 <?= (int)$product['stock'] > 0 ? 'text-success' : 'text-danger' ?>">
                        <i class="bi <?= (int)$product['stock'] > 0 ? 'bi-check-circle-fill' : 'bi-x-circle-fill' ?> me-1"></i>
                        <?= (int)$product['stock'] > 0 ? (int)$product['stock'] . ' in stock — ready to ship' : 'Currently out of stock' ?>
                    </div>

                    <?php
                    $productOptions = !empty($product['options_json']) ? (json_decode($product['options_json'], true) ?: []) : [];
                    $colorHexMap = [
                        'black' => '#111827', 'jet black' => '#111827', 'matte black' => '#1F2937', 'obsidian black' => '#0F172A', 'triple black' => '#111827', 'classic black' => '#111827',
                        'white' => '#F8FAFC', 'off-white' => '#F5F5F0', 'chalk white' => '#F8FAFC', 'warm cream' => '#FEF3C7',
                        'crimson' => '#9F1239', 'crimson suede' => '#9F1239', 'burgundy' => '#881337', 'red' => '#DC2626',
                        'blue' => '#003B95', 'royal blue' => '#003B95', 'midnight blue' => '#1E3A8A',
                        'grey' => '#6B7280', 'washed charcoal' => '#374151', 'silver' => '#CBD5E1', 'nordic silver' => '#CBD5E1', 'brushed steel' => '#94A3B8',
                        'green' => '#15803D', 'olive green' => '#4D7C0F', 'olive drab' => '#4D7C0F',
                        'sand' => '#D6C7B2', 'warm sand' => '#D6C7B2', 'tan leather' => '#B45309', 'natural oak' => '#C89F72', 'american walnut' => '#5C4033',
                    ];
                    if (!empty($productOptions)):
                    ?>
                        <!-- Interactive Product Options / Variants -->
                        <div class="mb-4 pt-2 border-top" id="pdpOptionsContainer">
                            <?php foreach ($productOptions as $gIdx => $grp):
                                $gName = trim((string)($grp['name'] ?? ''));
                                $gVals = is_array($grp['values'] ?? null) ? $grp['values'] : [];
                                if ($gName === '' || empty($gVals)) continue;
                                $isColorGroup = str_contains(strtolower($gName), 'color') || str_contains(strtolower($gName), 'finish');
                            ?>
                                <div class="mb-3 pdp-option-group" data-group-name="<?= h($gName) ?>">
                                    <div class="small fw-bold mb-2">
                                        <?= h($gName) ?>:
                                        <span class="text-gv-blue pdp-group-selected"><?= h($gVals[0]) ?></span>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php foreach ($gVals as $vIdx => $val):
                                            $hex = $isColorGroup ? ($colorHexMap[strtolower(trim((string)$val))] ?? null) : null;
                                        ?>
                                            <button type="button"
                                                    class="pdp-opt-btn <?= $vIdx === 0 ? 'active' : '' ?>"
                                                    data-value="<?= h($val) ?>">
                                                <?php if ($hex): ?>
                                                    <span class="pdp-swatch-dot" style="background:<?= h($hex) ?>;"></span>
                                                <?php endif; ?>
                                                <span><?= h($val) ?></span>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Quantity + Add to Cart & Buy Now -->
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
                        <div class="pdp-qty-box">
                            <button type="button" id="qtyMinus">−</button>
                            <span id="qtyValue" class="px-2 fw-bold">1</span>
                            <button type="button" id="qtyPlus">+</button>
                        </div>

                        <button type="button" id="pdpAddBtn" class="btn btn-gv-soft flex-grow-1 py-2" style="border-color:#003B95;color:#003B95;" <?= (int)$product['stock'] <= 0 ? 'disabled' : '' ?>>
                            <i class="bi bi-bag-plus-fill me-1"></i>Add to Cart
                        </button>

                        <button type="button" id="pdpBuyNowBtn" class="btn btn-gv-primary flex-grow-1 py-2" <?= (int)$product['stock'] <= 0 ? 'disabled' : '' ?>>
                            <i class="bi bi-lightning-charge-fill me-1"></i>Buy Now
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

        <!-- PRODUCT REVIEWS SECTION -->
        <section id="product-reviews" class="mt-5 pt-2">
            <?php if ($pdpFlash): ?>
                <div class="alert alert-<?= h($pdpFlash['type']) ?> alert-dismissible fade show rounded-4 border-0 shadow-sm mb-4" role="alert">
                    <i class="bi <?= $pdpFlash['type'] === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>
                    <?= h($pdpFlash['msg']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="row g-4">
                <!-- Left: Rating Breakdown & Write a Review Form -->
                <div class="col-lg-5">
                    <div class="review-panel h-100">
                        <h2 class="h5 fw-bold mb-3">Customer <span class="text-gv-blue">Reviews</span></h2>

                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="text-center px-3 py-2 rounded-4" style="background:#F4F7FC;border:1px solid var(--gv-border);">
                                <div class="h2 fw-bold mb-0" style="color:#003B95;"><?= number_format((float)$product['rating'], 1) ?></div>
                                <div class="small text-warning">
                                    <?php for ($s = 1; $s <= 5; $s++): ?>
                                        <i class="bi <?= $s <= round((float)$product['rating']) ? 'bi-star-fill' : 'bi-star' ?>"></i>
                                    <?php endfor; ?>
                                </div>
                                <div class="text-gv-muted" style="font-size:0.72rem;"><?= $totalProdReviews ?> <?= $totalProdReviews === 1 ? 'review' : 'reviews' ?></div>
                            </div>

                            <div class="flex-grow-1 d-flex flex-column gap-1">
                                <?php for ($star = 5; $star >= 1; $star--): ?>
                                    <?php $pct = $totalProdReviews > 0 ? round(($starCounts[$star] / $totalProdReviews) * 100) : 0; ?>
                                    <div class="d-flex align-items-center gap-2 small">
                                        <span class="text-gv-muted" style="width:26px;"><?= $star ?>★</span>
                                        <div class="rating-bar-track">
                                            <div class="rating-bar-fill" style="width:<?= $pct ?>%;"></div>
                                        </div>
                                        <span class="text-gv-muted" style="width:22px;text-align:right;"><?= $starCounts[$star] ?></span>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        </div>

                        <hr class="my-3">

                        <h3 class="h6 fw-bold mb-2">Write a Review</h3>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                            <input type="hidden" name="action" value="add_product_review">

                            <div class="mb-2">
                                <label class="form-label small fw-semibold mb-1 d-block">Your Rating</label>
                                <div class="star-picker">
                                    <?php for ($i = 5; $i >= 1; $i--): ?>
                                        <input type="radio" name="rating" id="pStar<?= $i ?>" value="<?= $i ?>" <?= $i === 5 ? 'checked' : '' ?>>
                                        <label for="pStar<?= $i ?>" title="<?= $i ?> stars"><i class="bi bi-star-fill"></i></label>
                                    <?php endfor; ?>
                                </div>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold mb-1">Your Name</label>
                                <input type="text" name="reviewer_name" class="form-control form-control-sm rounded-3" required placeholder="e.g. Aarav Patel">
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold mb-1">Your Review</label>
                                <textarea name="comment" rows="3" class="form-control form-control-sm rounded-3" required placeholder="Share your experience with this product..."></textarea>
                            </div>

                            <button type="submit" class="btn btn-gv-primary w-100 btn-sm py-2">
                                <i class="bi bi-send me-1"></i>Submit Product Review
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Right: Review List -->
                <div class="col-lg-7">
                    <div class="review-panel h-100">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h3 class="h6 fw-bold mb-0">Verified Buyer Feedback (<?= $totalProdReviews ?>)</h3>
                        </div>

                        <?php if (empty($productReviews)): ?>
                            <div class="text-center py-5 text-gv-muted">
                                <i class="bi bi-chat-square-heart fs-1 opacity-50 d-block mb-2"></i>
                                <p class="fw-semibold mb-1">No reviews yet for this product</p>
                                <small>Be the first to share your thoughts using the form on the left!</small>
                            </div>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-3">
                                <?php foreach ($productReviews as $rev): ?>
                                    <div class="review-card">
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="review-avatar"><?= h(makeInitials($rev['reviewer_name'])) ?></span>
                                                <div>
                                                    <div class="fw-bold small"><?= h($rev['reviewer_name']) ?></div>
                                                    <div class="text-gv-muted" style="font-size:0.72rem;">
                                                        <?= date('M j, Y', strtotime($rev['created_at'])) ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <span class="small" style="color:#FF7A00;">
                                                <?php for ($s = 1; $s <= 5; $s++): ?>
                                                    <i class="bi <?= $s <= (int)$rev['rating'] ? 'bi-star-fill' : 'bi-star' ?>"></i>
                                                <?php endfor; ?>
                                            </span>
                                        </div>
                                        <p class="small text-gv-muted mb-0" style="line-height:1.55;">
                                            <?= nl2br(h($rev['comment'])) ?>
                                        </p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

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
                <button id="pdpCheckoutBtn" class="btn btn-gv-primary w-100 py-2" disabled>
                    Proceed to Checkout <i class="bi bi-arrow-right ms-1"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Express Buy Now Modal (Real Order Placement with Selected Options) -->
    <?php
    $pdpBuyer = null;
    if (!empty($_SESSION['buyer_id'])) {
        try {
            $bSt = $pdo->prepare('SELECT name, email, phone, address_line, city, pincode FROM buyers WHERE id = ? LIMIT 1');
            $bSt->execute([(int)$_SESSION['buyer_id']]);
            $pdpBuyer = $bSt->fetch() ?: null;
        } catch (Throwable $e) {}
    }
    ?>
    <div class="modal fade" id="pdpBuyNowModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0" style="border-radius: 22px;">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold"><i class="bi bi-lightning-charge-fill me-1" style="color:#FF7A00;"></i>Express Checkout</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex align-items-center gap-3 p-2 rounded-3 mb-3" style="background:#F4F7FC;border:1px solid var(--gv-border);">
                        <img src="<?= h($primaryImg) ?>" alt="" class="rounded-3 object-fit-cover" style="width:62px;height:62px;">
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-bold small text-truncate"><?= h($product['name']) ?></div>
                            <div id="pdpModalOpts" class="text-primary" style="font-size:0.74rem;"></div>
                            <div id="pdpModalPrice" class="fw-bold text-gv-blue small"></div>
                        </div>
                    </div>
                    <form id="pdpCheckoutForm">
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">Full Name *</label>
                                <input type="text" name="buyer_name" class="form-control form-control-sm rounded-3" required value="<?= h($pdpBuyer['name'] ?? '') ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">Phone *</label>
                                <input type="tel" name="buyer_phone" class="form-control form-control-sm rounded-3" required value="<?= h($pdpBuyer['phone'] ?? '') ?>">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">Email</label>
                            <input type="email" name="buyer_email" class="form-control form-control-sm rounded-3" value="<?= h($pdpBuyer['email'] ?? '') ?>">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">Delivery Address *</label>
                            <textarea name="shipping_address" class="form-control form-control-sm rounded-3" rows="2" required><?= h($pdpBuyer['address_line'] ?? '') ?></textarea>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">City</label>
                                <input type="text" name="city" class="form-control form-control-sm rounded-3" value="<?= h($pdpBuyer['city'] ?? '') ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">Pincode</label>
                                <input type="text" name="pincode" class="form-control form-control-sm rounded-3" value="<?= h($pdpBuyer['pincode'] ?? '') ?>">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Payment Method</label>
                            <select name="payment_method" class="form-select form-select-sm rounded-3">
                                <option value="cod">Cash on Delivery (COD)</option>
                                <option value="upi">UPI / GPay / PhonePe</option>
                            </select>
                        </div>
                        <div id="pdpErrBox" class="alert alert-danger py-2 px-3 small rounded-3 d-none mb-2"></div>
                        <button type="submit" id="pdpSubmitBtn" class="btn btn-gv-primary w-100 py-2">
                            Confirm Order <i class="bi bi-check2-circle ms-1"></i>
                        </button>
                    </form>
                    <div id="pdpSuccessBox" class="text-center py-3 d-none">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2" style="width:56px;height:56px;background:#ECFDF5;color:#047857;font-size:1.6rem;">
                            <i class="bi bi-check-lg"></i>
                        </div>
                        <h5 class="fw-bold mb-1">Order Placed!</h5>
                        <div class="fw-bold font-monospace fs-5 text-primary py-2 px-3 rounded-3 d-inline-block mb-3" style="background:#EBF2FF;" id="pdpOrderCode"></div>
                        <a href="#" id="pdpTrackLink" class="btn btn-gv-primary w-100 py-2">
                            <i class="bi bi-truck me-1"></i>Track My Order Now
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/pwa-install.js"></script>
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

        // Interactive Variant / Option Selectors
        function getSelectedOptionsString() {
            const parts = [];
            document.querySelectorAll('.pdp-option-group').forEach((grp) => {
                const name = grp.dataset.groupName;
                const activeBtn = grp.querySelector('.pdp-opt-btn.active');
                if (name && activeBtn) {
                    parts.push(`${name}: ${activeBtn.dataset.value}`);
                }
            });
            return parts.join(' · ');
        }

        document.querySelectorAll('.pdp-option-group').forEach((grp) => {
            const labelEl = grp.querySelector('.pdp-group-selected');
            grp.querySelectorAll('.pdp-opt-btn').forEach((btn) => {
                btn.addEventListener('click', () => {
                    grp.querySelectorAll('.pdp-opt-btn').forEach((b) => b.classList.remove('active'));
                    btn.classList.add('active');
                    if (labelEl) labelEl.textContent = btn.dataset.value;
                });
            });
        });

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
            const optsText = getSelectedOptionsString();
            subEl.textContent = formatINRJS(sub);
            chkBtn.disabled = false;
            itemsEl.innerHTML = `
                <div class="gv-cart-item d-flex gap-3 align-items-center">
                    <img src="${productData.image}" class="rounded-3 object-fit-cover" style="width:62px;height:62px;">
                    <div class="flex-grow-1 min-w-0">
                        <div class="fw-semibold text-truncate small">${productData.name}</div>
                        ${optsText ? `<div class="text-primary" style="font-size:0.72rem;">${optsText}</div>` : ''}
                        <div class="text-gv-blue fw-bold small">${formatINRJS(productData.price)} &times; ${cartQty}</div>
                    </div>
                </div>`;
        }

        const pdpBuyModal = new bootstrap.Modal(document.getElementById('pdpBuyNowModal'));
        let activeOrderQty = 1;

        function openPdpCheckout(orderQty) {
            activeOrderQty = orderQty;
            const optsText = getSelectedOptionsString();
            document.getElementById('pdpModalOpts').textContent = optsText;
            document.getElementById('pdpModalPrice').textContent = `${formatINRJS(productData.price * orderQty)} (Qty: ${orderQty})`;
            document.getElementById('pdpCheckoutForm').classList.remove('d-none');
            document.getElementById('pdpSuccessBox').classList.add('d-none');
            document.getElementById('pdpErrBox').classList.add('d-none');
            pdpBuyModal.show();
        }

        document.getElementById('pdpAddBtn')?.addEventListener('click', () => {
            cartQty += qty;
            renderPdpCart();
            bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('cartDrawer')).show();
        });

        document.getElementById('pdpBuyNowBtn')?.addEventListener('click', () => openPdpCheckout(qty));
        document.getElementById('pdpCheckoutBtn')?.addEventListener('click', () => {
            bootstrap.Offcanvas.getInstance(document.getElementById('cartDrawer'))?.hide();
            openPdpCheckout(Math.max(1, cartQty));
        });

        document.getElementById('pdpCheckoutForm')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            const btn = document.getElementById('pdpSubmitBtn');
            const errBox = document.getElementById('pdpErrBox');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Placing Order...';
            errBox.classList.add('d-none');

            try {
                const resp = await fetch('api/place_order.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        vendor_id: <?= (int)$vendor['id'] ?>,
                        buyer_name: fd.get('buyer_name') || '',
                        buyer_email: fd.get('buyer_email') || '',
                        buyer_phone: fd.get('buyer_phone') || '',
                        shipping_address: fd.get('shipping_address') || '',
                        city: fd.get('city') || '',
                        pincode: fd.get('pincode') || '',
                        payment_method: fd.get('payment_method') || 'cod',
                        items: [{ id: productData.id, qty: activeOrderQty, selected_options: getSelectedOptionsString() }]
                    })
                });
                const data = await resp.json();
                if (!resp.ok || !data.ok) throw new Error(data.error || 'Could not place order.');
                document.getElementById('pdpOrderCode').textContent = data.order_code;
                document.getElementById('pdpTrackLink').href = data.track_url;
                e.target.classList.add('d-none');
                document.getElementById('pdpSuccessBox').classList.remove('d-none');
            } catch (err) {
                errBox.textContent = err.message || 'Order failed.';
                errBox.classList.remove('d-none');
            } finally {
                btn.disabled = false;
                btn.innerHTML = 'Confirm Order <i class="bi bi-check2-circle ms-1"></i>';
            }
        });

        renderPdpCart();
    </script>
</body>
</html>
