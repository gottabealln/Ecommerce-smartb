<?php
require_once __DIR__ . '/includes/db.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Platform Features — Smartb</title>
    <link rel="manifest" href="manifest.php">
    <meta name="theme-color" content="#003B95">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/auth.css?v=20261204g" rel="stylesheet">
</head>
<body style="background: radial-gradient(circle at 14% 0%, rgba(0,59,149,0.08) 0%, transparent 40%), radial-gradient(circle at 86% 6%, rgba(255,122,0,0.09) 0%, transparent 38%), #F4F7FC;">

    <!-- Floating White Pill Navbar -->
    <div class="container pt-3 pt-md-4">
        <nav class="smartb-pill-nav mx-auto d-flex justify-content-between align-items-center gap-2">
            <a href="login.php" class="smartb-logo flex-shrink-0">
                Smart<span class="b-accent">b</span>
                <i class="bi bi-wifi ms-1" style="font-size:0.8rem;color:var(--smartb-orange);transform:rotate(45deg);"></i>
            </a>
            <div class="d-none d-lg-flex align-items-center gap-2">
                <a href="how-it-works.php" class="smartb-nav-link">How It Works</a>
                <a href="features.php" class="smartb-nav-link fw-bold" style="color:var(--smartb-navy);">Features</a>
                <a href="faq.php" class="smartb-nav-link">FAQ</a>
                <a href="pricing.php" class="smartb-nav-link">Pricing</a>
                <a href="index.php?store=crimsonwear" class="smartb-nav-link">Demo Store</a>
            </div>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <a href="login.php" class="smartb-nav-link fw-semibold">Log In</a>
                <a href="login.php?mode=signup" class="btn btn-smartb-navy btn-sm px-3 px-sm-4 py-2">Sign Up</a>
            </div>
        </nav>
    </div>

    <main class="container py-5" style="max-width: 1140px;">
        <div class="text-center mb-5">
            <div class="section-eyebrow-light mb-2">EVERYTHING BUILT IN</div>
            <h1 class="section-heading mb-3">Powerful Features for Sellers &amp; Buyers</h1>
            <p class="text-muted mx-auto" style="max-width: 640px;">
                SmartB combines a logo-adaptive storefront, visual Seller Studio, real order tracking, analytics, and installable PWA app experience in one unified platform.
            </p>
        </div>

        <div class="row g-4 mb-5">
            <?php
            $featureList = [
                ['bi-palette-fill', '#003B95', '#EBF2FF', 'Auto Logo-Matched Branding', 'Upload your logo and SmartB automatically extracts your brand’s primary & accent colors to theme your buttons, badges, and storefront canvas.'],
                ['bi-globe2', '#FF7A00', '#FFF2E6', 'Dedicated Store Subdomains', 'Every business gets its own branded storefront address (yourbrand.smartb.in) with optional custom domain support on Growth & Pro plans.'],
                ['bi-bag-check-fill', '#047857', '#ECFDF5', 'Orders & Unique Order IDs', 'Included on every plan — even Starter. Receive buyer orders with unique Order IDs (SB-YYYY-XXXX) and update status from Placed to Delivered.'],
                ['bi-truck', '#003B95', '#EBF2FF', 'Live Order Tracking & Courier API', 'Share courier partner & AWB tracking numbers with buyers. Built-in 6-step shipment tracker ready for Shiprocket, Delhivery, or BlueDart APIs.'],
                ['bi-person-badge-fill', '#7C3AED', '#F3E8FF', 'Buyer Profiles & Saved Addresses', 'Shoppers can save their name, phone, and delivery address once for 1-click prefilled checkout and track all past orders from their Buyer Profile.'],
                ['bi-graph-up-arrow', '#FF7A00', '#FFF2E6', 'Store Analytics Dashboard', 'Available on Growth & Pro Brand plans: monitor catalog valuation in ₹, active discount rates, category breakdown, store ratings, and low-stock alerts.'],
                ['bi-star-fill', '#B45309', '#FEF3C7', 'Featured Items & New Arrivals', 'Highlight bestsellers and fresh drops directly on your storefront with dedicated Featured Items and New Arrivals tabs toggled from Store Studio.'],
                ['bi-camera-video-fill', '#003B95', '#EBF2FF', 'Multi-Photo & Video Galleries', 'Showcase products with multiple gallery images, MP4/YouTube product videos, MRP vs Offer Price savings badges, and verified customer reviews.'],
                ['bi-phone-fill', '#047857', '#ECFDF5', 'Installable Web App (PWA)', 'Both your storefront and Seller Studio can be installed directly onto Android, iOS, and Desktop home screens like a native app.'],
                ['bi-grid-fill', '#FF7A00', '#FFF2E6', 'Dedicated Categories & Catalog Pages', 'Shoppers can browse rich collection cards on Categories or filter, search, and sort your full catalog on a dedicated Products page.'],
                ['bi-whatsapp', '#059669', '#ECFDF5', '1-Tap Address, Email & WhatsApp', 'Quick contact pills right above your store name open your address + Google Maps popup, launch email, or start a prefilled WhatsApp chat.'],
                ['bi-headset', '#003B95', '#EBF2FF', 'Direct SmartB Support Chat', 'Built-in messaging inside Store Studio connects sellers directly with the SmartB platform team to resolve domain, billing, or catalog questions fast.'],
            ];
            foreach ($featureList as $feat):
            ?>
                <div class="col-md-6 col-lg-4">
                    <div class="bg-white rounded-4 p-4 h-100 border shadow-sm">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-3 mb-3"
                             style="width:46px;height:46px;background:<?= $feat[2] ?>;color:<?= $feat[1] ?>;font-size:1.25rem;">
                            <i class="bi <?= $feat[0] ?>"></i>
                        </div>
                        <h2 class="h6 fw-bold mb-2"><?= h($feat[3]) ?></h2>
                        <p class="small text-muted mb-0" style="line-height:1.55;"><?= h($feat[4]) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Bottom CTA -->
        <div class="rounded-4 p-4 p-md-5 text-center text-white shadow-sm" style="background: linear-gradient(135deg, #003B95 0%, #07193A 70%, #FF7A00 100%);">
            <h2 class="h3 fw-bold mb-2 text-white">Ready to see your own brand on SmartB?</h2>
            <p class="opacity-90 small mx-auto mb-4" style="max-width: 520px;">
                Build a live preview with your logo and products in under 60 seconds — no credit card required.
            </p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="demo-builder.php" class="btn btn-light rounded-pill px-4 py-2 fw-bold" style="color:#003B95;">
                    <i class="bi bi-shop-window me-1"></i>Launch Free Preview
                </a>
                <a href="pricing.php" class="btn btn-outline-light rounded-pill px-4 py-2 fw-semibold">
                    Compare Plans
                </a>
            </div>
        </div>
    </main>

    <footer class="landing-footer py-4 mt-4">
        <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3" style="max-width: 1140px;">
            <div class="d-flex align-items-center gap-2">
                <strong style="color:#003B95;">Smart<span style="color:#FF7A00;">b</span></strong>
                <span class="opacity-50">•</span>
                <span>Multi-Vendor E-Commerce Platform</span>
            </div>
            <div class="d-flex gap-3 flex-wrap">
                <a href="how-it-works.php" class="text-decoration-none text-muted">How It Works</a>
                <a href="features.php" class="text-decoration-none text-dark fw-semibold">Features</a>
                <a href="faq.php" class="text-decoration-none text-muted">FAQ</a>
                <a href="pricing.php" class="text-decoration-none text-muted">Pricing</a>
                <a href="login.php" class="text-decoration-none text-muted">Seller Portal</a>
            </div>
        </div>
    </footer>
</body>
</html>
