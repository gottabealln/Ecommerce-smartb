<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/plans.php';

$pdo         = getDB();
$plans       = getPlanCatalog($pdo);
$bannerOffer = getActiveBannerOffer($pdo);

$demoStore = trim($_GET['store'] ?? '');
$demoSlug  = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim($_GET['slug'] ?? '')));
$signupBase = 'login.php?mode=signup'
    . ($demoStore !== '' ? '&business=' . urlencode($demoStore) : '')
    . ($demoSlug !== '' ? '&slug=' . urlencode($demoSlug) : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pricing Plans — Smartb</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/auth.css" rel="stylesheet">

    <style>
        .pricing-card {
            background: #fff;
            border: 1.5px solid #DCE5F4;
            border-radius: 26px;
            padding: 2rem 1.75rem;
            height: 100%;
            display: flex;
            flex-direction: column;
            box-shadow: 0 10px 28px rgba(0, 59, 149, 0.06);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .pricing-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 44px rgba(0, 59, 149, 0.12);
        }
        .pricing-card.featured {
            border: 2px solid #FF7A00;
            background:
                radial-gradient(circle at 90% 8%, rgba(255, 122, 0, 0.10) 0%, transparent 45%),
                #FFFFFF;
            box-shadow: 0 22px 50px rgba(255, 122, 0, 0.14);
        }
        .plan-price {
            font-size: 2.4rem;
            font-weight: 800;
            letter-spacing: -0.03em;
            color: #003B95;
            line-height: 1;
        }
        .billing-toggle {
            background: #fff;
            border: 1px solid #DCE5F4;
            border-radius: 999px;
            padding: 0.28rem;
            display: inline-flex;
            gap: 0.25rem;
            box-shadow: 0 6px 18px rgba(0, 59, 149, 0.06);
        }
        .billing-btn {
            border: none;
            background: transparent;
            color: #51617E;
            font-weight: 700;
            font-size: 0.85rem;
            padding: 0.45rem 1.15rem;
            border-radius: 999px;
        }
        .billing-btn.active {
            background: #003B95;
            color: #fff;
        }
    </style>
</head>
<body style="background: radial-gradient(circle at 18% 0%, rgba(0,59,149,0.09) 0%, transparent 42%), radial-gradient(circle at 86% 6%, rgba(255,122,0,0.11) 0%, transparent 40%), #F4F7FC;">

    <!-- Floating Pill Navbar -->
    <div class="container pt-3 pt-md-4">
        <nav class="smartb-pill-nav mx-auto d-flex justify-content-between align-items-center gap-2">
            <a href="login.php" class="smartb-logo">
                Smart<span class="b-accent">b</span>
                <i class="bi bi-wifi ms-1" style="font-size:0.8rem;color:var(--smartb-orange);transform:rotate(45deg);"></i>
            </a>
            <div class="d-flex align-items-center gap-2">
                <a href="demo-builder.php" class="smartb-nav-link">Free Preview</a>
                <a href="login.php" class="btn btn-smartb-navy btn-sm px-4 py-2">Seller Login</a>
            </div>
        </nav>
    </div>

    <main class="container py-5" style="max-width: 1120px;">
        <?php if ($bannerOffer): ?>
            <div class="rounded-4 px-4 py-3 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-2 shadow-sm"
                 style="background: linear-gradient(90deg, #003B95 0%, #0A53BE 60%, #FF7A00 100%); color: #FFFFFF;">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-gift-fill fs-5"></i>
                    <span class="fw-bold"><?= h($bannerOffer['title']) ?></span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="small opacity-75">Use code:</span>
                    <span class="badge rounded-pill bg-white text-dark fw-bold px-3 py-1" style="letter-spacing:0.05em;">
                        <?= h($bannerOffer['code']) ?>
                    </span>
                </div>
            </div>
        <?php endif; ?>

        <div class="text-center mb-5">
            <div class="section-eyebrow-light mb-2">TRANSPARENT PRICING</div>
            <h1 class="section-heading mb-2">
                <?php if ($demoStore !== ''): ?>
                    Publish <span style="color:#003B95;"><?= h($demoStore) ?></span> &amp; start selling today
                <?php else: ?>
                    Simple plans to launch your smart store
                <?php endif; ?>
            </h1>
            <p class="text-muted mx-auto mb-4" style="max-width: 560px;">
                Every plan includes your own branded subdomain, logo-matched storefront design, and instant Store Studio access.
            </p>

            <!-- Monthly / Yearly Switch -->
            <div class="billing-toggle">
                <button type="button" class="billing-btn active" data-billing="monthly">Monthly</button>
                <button type="button" class="billing-btn" data-billing="yearly">
                    Yearly <span class="badge rounded-pill ms-1" style="background:#FF7A00;color:#fff;font-size:0.68rem;">Save 20%</span>
                </button>
            </div>
        </div>

        <div class="row g-4 align-items-stretch">
            <!-- Starter Plan -->
            <?php $st = $plans['starter']; $gr = $plans['growth']; $pr = $plans['pro']; ?>
            <div class="col-lg-4">
                <div class="pricing-card <?= !empty($st['is_popular']) ? 'featured' : '' ?>">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-bold text-uppercase small text-muted"><?= h($st['label']) ?></span>
                        <?php if (!empty($st['is_popular'])): ?>
                            <span class="badge rounded-pill px-3 py-1 fw-bold" style="background:#FF7A00;color:#fff;">Most Popular</span>
                        <?php endif; ?>
                    </div>
                    <h2 class="h5 fw-bold mb-3">For Local Shops &amp; Creators</h2>
                    <div class="d-flex align-items-baseline gap-1 mb-1">
                        <span class="plan-price" data-monthly="<?= h(formatINR($st['monthly_price'])) ?>" data-yearly="<?= h(formatINR($st['yearly_price'])) ?>"><?= h(formatINR($st['monthly_price'])) ?></span>
                        <span class="text-muted small">/ month</span>
                    </div>
                    <p class="small text-muted mb-4"><?= h($st['subtitle']) ?></p>

                    <ul class="list-unstyled d-flex flex-column gap-2 small mb-4">
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Dedicated <strong>.smartb.com</strong> subdomain</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Up to <strong>25 products</strong> with offer pricing</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Auto logo-matched store theme</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Customer &amp; product review system</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>WhatsApp &amp; express COD checkout</li>
                    </ul>

                    <a href="<?= h($signupBase . '&plan=starter') ?>" class="btn btn-outline-primary rounded-pill fw-bold mt-auto py-2" style="border-color:#003B95;color:#003B95;">
                        Choose <?= h($st['label']) ?>
                    </a>
                </div>
            </div>

            <!-- Growth Plan -->
            <div class="col-lg-4">
                <div class="pricing-card <?= !empty($gr['is_popular']) ? 'featured' : '' ?>">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-bold text-uppercase small" style="color:#FF7A00;"><?= h($gr['label']) ?></span>
                        <?php if (!empty($gr['is_popular'])): ?>
                            <span class="badge rounded-pill px-3 py-1 fw-bold" style="background:#FF7A00;color:#fff;">Most Popular</span>
                        <?php endif; ?>
                    </div>
                    <h2 class="h5 fw-bold mb-3">For Growing Brands</h2>
                    <div class="d-flex align-items-baseline gap-1 mb-1">
                        <span class="plan-price" style="color:#FF7A00;" data-monthly="<?= h(formatINR($gr['monthly_price'])) ?>" data-yearly="<?= h(formatINR($gr['yearly_price'])) ?>"><?= h(formatINR($gr['monthly_price'])) ?></span>
                        <span class="text-muted small">/ month</span>
                    </div>
                    <p class="small text-muted mb-4"><?= h($gr['subtitle']) ?></p>

                    <ul class="list-unstyled d-flex flex-column gap-2 small mb-4">
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Unlimited products</strong> &amp; categories</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Multi-photo &amp; <strong>product video</strong> galleries</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Custom domain support (yourbrand.in)</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Flash deals &amp; automatic discount badges</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Priority WhatsApp seller support</li>
                    </ul>

                    <a href="<?= h($signupBase . '&plan=growth') ?>" class="btn btn-smartb-navy mt-auto py-2">
                        Publish with <?= h($gr['label']) ?> <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>

            <!-- Pro Brand Plan -->
            <div class="col-lg-4">
                <div class="pricing-card <?= !empty($pr['is_popular']) ? 'featured' : '' ?>">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-bold text-uppercase small text-muted"><?= h($pr['label']) ?></span>
                        <?php if (!empty($pr['is_popular'])): ?>
                            <span class="badge rounded-pill px-3 py-1 fw-bold" style="background:#FF7A00;color:#fff;">Most Popular</span>
                        <?php endif; ?>
                    </div>
                    <h2 class="h5 fw-bold mb-3">For High-Volume Sellers</h2>
                    <div class="d-flex align-items-baseline gap-1 mb-1">
                        <span class="plan-price" data-monthly="<?= h(formatINR($pr['monthly_price'])) ?>" data-yearly="<?= h(formatINR($pr['yearly_price'])) ?>"><?= h(formatINR($pr['monthly_price'])) ?></span>
                        <span class="text-muted small">/ month</span>
                    </div>
                    <p class="small text-muted mb-4"><?= h($pr['subtitle']) ?></p>

                    <ul class="list-unstyled d-flex flex-column gap-2 small mb-4">
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Everything in <strong>Growth</strong></li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Up to 5 team member accounts</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Zero platform transaction fees</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Sales &amp; conversion analytics dashboard</li>
                        <li><i class="bi bi-check-circle-fill text-success me-2"></i>Dedicated onboarding specialist</li>
                    </ul>

                    <a href="<?= h($signupBase . '&plan=pro') ?>" class="btn btn-outline-primary rounded-pill fw-bold mt-auto py-2" style="border-color:#003B95;color:#003B95;">
                        Choose <?= h($pr['label']) ?>
                    </a>
                </div>
            </div>
        </div>
    </main>

    <script>
        document.querySelectorAll('.billing-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.billing-btn').forEach((b) => b.classList.remove('active'));
                btn.classList.add('active');
                const mode = btn.dataset.billing;
                document.querySelectorAll('.plan-price').forEach((el) => {
                    el.textContent = el.dataset[mode];
                });
            });
        });
    </script>
</body>
</html>
