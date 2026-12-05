<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/order_helper.php';

$pdo       = getDB();
$orderCode = strtoupper(trim($_GET['order'] ?? ''));
$storeSlug = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim($_GET['store'] ?? '')));

$order    = null;
$items    = [];
$timeline = [];
$notFound = false;

if ($orderCode !== '') {
    $stmt = $pdo->prepare('
        SELECT o.*, v.name AS store_name, v.subdomain AS store_slug, v.phone AS store_phone, v.whatsapp AS store_whatsapp
        FROM orders o
        INNER JOIN vendors v ON v.id = o.vendor_id
        WHERE o.order_code = ?
        LIMIT 1
    ');
    $stmt->execute([$orderCode]);
    $order = $stmt->fetch() ?: null;

    if ($order) {
        if ($storeSlug === '') {
            $storeSlug = $order['store_slug'];
        }
        $iStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
        $iStmt->execute([(int)$order['id']]);
        $items = $iStmt->fetchAll();
        $timeline = getDemoTrackingTimeline($order);
    } else {
        $notFound = true;
    }
}

$backUrl   = $storeSlug !== '' ? 'index.php?store=' . urlencode($storeSlug) : 'login.php';
$backLabel = $storeSlug !== '' ? 'Back to Store' : 'Smartb Home';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Your Order — Smartb</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { background: #F4F7FC; color: #07193A; font-family: 'Inter', sans-serif; overflow-x: clip; }
        h1, h2, h3, h4, h5 { font-family: 'Plus Jakarta Sans', sans-serif; }
        .tr-nav { background: rgba(255,255,255,0.92); backdrop-filter: blur(12px); border-bottom: 1px solid #E2E8F0; }
        .tr-card { background: #fff; border: 1px solid #E2E8F0; border-radius: 22px; box-shadow: 0 10px 30px rgba(7,25,58,0.05); }
        .tr-timeline { position: relative; padding-left: 2rem; }
        .tr-timeline::before {
            content: ''; position: absolute; left: 11px; top: 8px; bottom: 8px; width: 2px; background: #E2E8F0;
        }
        .tr-step { position: relative; padding-bottom: 1.4rem; }
        .tr-step:last-child { padding-bottom: 0; }
        .tr-dot {
            position: absolute; left: -2rem; top: 2px; width: 24px; height: 24px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center; font-size: 0.72rem;
            background: #E2E8F0; color: #64748B; border: 3px solid #FFFFFF; box-shadow: 0 0 0 2px #E2E8F0;
        }
        .tr-step.is-done .tr-dot { background: #047857; color: #fff; box-shadow: 0 0 0 2px #A7F3D0; }
        .tr-step.is-current .tr-dot { background: #FF7A00; color: #fff; box-shadow: 0 0 0 4px rgba(255,122,0,0.22); }
    </style>
</head>
<body>

    <nav class="tr-nav sticky-top py-3">
        <div class="container d-flex align-items-center justify-content-between gap-2" style="max-width: 960px;">
            <a href="<?= h($backUrl) ?>" class="text-decoration-none d-inline-flex align-items-center gap-2 fw-bold" style="color:#003B95;">
                <i class="bi bi-arrow-left"></i> <?= h($backLabel) ?>
            </a>
            <a href="buyer-profile.php<?= $storeSlug !== '' ? '?store=' . urlencode($storeSlug) : '' ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">
                <i class="bi bi-person-circle me-1"></i>Buyer Profile
            </a>
        </div>
    </nav>

    <main class="container py-4 py-md-5" style="max-width: 960px;">
        <!-- Search Order ID Box -->
        <div class="tr-card p-4 mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h1 class="h4 fw-bold mb-1"><i class="bi bi-truck text-primary me-2"></i>Track Your Order</h1>
                    <p class="text-muted small mb-0">Enter your Order ID to view live courier shipment updates.</p>
                </div>
                <span class="badge rounded-pill px-3 py-2" style="background:#FFF2E6;color:#C2410C;">
                    <i class="bi bi-broadcast me-1"></i>Demo Courier API Connected
                </span>
            </div>

            <form method="GET" action="track.php" class="d-flex flex-column flex-sm-row gap-2">
                <?php if ($storeSlug !== ''): ?>
                    <input type="hidden" name="store" value="<?= h($storeSlug) ?>">
                <?php endif; ?>
                <input type="text" name="order" class="form-control form-control-lg rounded-pill px-4 font-monospace"
                       required placeholder="Enter Order ID (e.g. SB-2026-1001)" value="<?= h($orderCode) ?>">
                <button type="submit" class="btn rounded-pill px-4 fw-bold text-white flex-shrink-0" style="background:#003B95;">
                    Track Package
                </button>
            </form>

            <div class="d-flex flex-wrap align-items-center gap-2 mt-3 small text-muted">
                <span>Try demo Order IDs:</span>
                <a href="track.php?order=SB-2026-1001" class="badge rounded-pill text-decoration-none bg-light text-primary border">SB-2026-1001 (Shipped)</a>
                <a href="track.php?order=SB-2026-1002" class="badge rounded-pill text-decoration-none bg-light text-primary border">SB-2026-1002 (Out for Delivery)</a>
                <a href="track.php?order=SB-2026-1003" class="badge rounded-pill text-decoration-none bg-light text-primary border">SB-2026-1003 (Order Placed)</a>
            </div>
        </div>

        <?php if ($notFound): ?>
            <div class="alert alert-warning rounded-4 border-0 shadow-sm">
                <i class="bi bi-search me-2"></i>We couldn't find an order with ID <strong><?= h($orderCode) ?></strong>. Please double-check your Order ID.
            </div>
        <?php elseif ($order):
            $stMeta = getOrderStatusMeta($order['status']);
        ?>
            <div class="row g-4">
                <!-- Left: Courier Timeline -->
                <div class="col-12 col-lg-7">
                    <div class="tr-card p-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-4 border-bottom">
                            <div>
                                <div class="small text-muted">Order ID</div>
                                <div class="h5 fw-bold font-monospace mb-0 text-primary"><?= h($order['order_code']) ?></div>
                            </div>
                            <span class="badge rounded-pill px-3 py-2" style="background:<?= $stMeta['bg'] ?>;color:<?= $stMeta['color'] ?>;">
                                <i class="bi <?= $stMeta['icon'] ?> me-1"></i><?= h($stMeta['label']) ?>
                            </span>
                        </div>

                        <?php if (!empty($order['tracking_number']) || !empty($order['courier_name'])): ?>
                            <div class="rounded-4 p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2"
                                 style="background:#F4F7FC;border:1px solid #DCE5F4;">
                                <div>
                                    <div class="small text-muted">Courier Partner</div>
                                    <div class="fw-bold small"><?= h($order['courier_name'] ?: 'SmartB Logistics (Demo API)') ?></div>
                                </div>
                                <div class="text-sm-end">
                                    <div class="small text-muted">Tracking / AWB Number</div>
                                    <div class="fw-bold font-monospace text-primary"><?= h($order['tracking_number'] ?: 'Pending Dispatch') ?></div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($order['status'] === 'cancelled'): ?>
                            <div class="alert alert-danger rounded-4 mb-0">
                                <i class="bi bi-x-circle-fill me-2"></i>This order was cancelled. <?= h($order['tracking_note']) ?>
                            </div>
                        <?php else: ?>
                            <div class="tr-timeline">
                                <?php foreach ($timeline as $ev): ?>
                                    <div class="tr-step <?= $ev['done'] ? 'is-done' : '' ?> <?= $ev['current'] ? 'is-current' : '' ?>">
                                        <span class="tr-dot">
                                            <i class="bi <?= $ev['done'] ? 'bi-check-lg' : 'bi-circle' ?>"></i>
                                        </span>
                                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-1">
                                            <div class="fw-bold small <?= $ev['done'] ? 'text-dark' : 'text-muted' ?>"><?= h($ev['title']) ?></div>
                                            <div class="text-muted" style="font-size:0.74rem;"><?= h($ev['time']) ?></div>
                                        </div>
                                        <div class="small text-muted mt-1"><?= h($ev['desc']) ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Right: Order Summary & Shipping Address -->
                <div class="col-12 col-lg-5">
                    <div class="tr-card p-4 mb-3">
                        <h2 class="h6 fw-bold mb-3">Order Items</h2>
                        <?php foreach ($items as $it): ?>
                            <div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom small">
                                <div>
                                    <div class="fw-semibold"><?= h($it['product_name']) ?></div>
                                    <?php if (!empty($it['selected_options'])): ?>
                                        <div class="text-primary" style="font-size:0.74rem;"><?= h($it['selected_options']) ?></div>
                                    <?php endif; ?>
                                    <div class="text-muted">Qty: <?= (int)$it['quantity'] ?></div>
                                </div>
                                <div class="fw-bold"><?= formatINR((float)$it['unit_price'] * (int)$it['quantity']) ?></div>
                            </div>
                        <?php endforeach; ?>
                        <div class="d-flex justify-content-between align-items-center pt-3">
                            <span class="fw-semibold text-muted small">Total (<?= h(strtoupper($order['payment_method'])) ?>)</span>
                            <span class="h5 fw-bold text-primary mb-0"><?= formatINR((float)$order['total_amount']) ?></span>
                        </div>
                    </div>

                    <div class="tr-card p-4">
                        <h2 class="h6 fw-bold mb-2">Delivery Details</h2>
                        <div class="small fw-bold"><?= h($order['buyer_name']) ?></div>
                        <div class="small text-muted mb-1"><?= h($order['buyer_phone']) ?></div>
                        <div class="small text-muted mb-3">
                            <?= h($order['shipping_address']) ?>
                            <?= $order['city'] ? ', ' . h($order['city']) : '' ?>
                            <?= $order['state'] ? ', ' . h($order['state']) : '' ?>
                            <?= $order['pincode'] ? ' - ' . h($order['pincode']) : '' ?>
                        </div>
                        <div class="small text-muted pt-2 border-top">
                            Sold by: <a href="index.php?store=<?= urlencode($order['store_slug']) ?>" class="fw-bold text-decoration-none"><?= h($order['store_name']) ?></a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
