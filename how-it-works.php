<?php
require_once __DIR__ . '/includes/db.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>How It Works — Smartb Multi-Vendor E-Commerce</title>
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
                <a href="how-it-works.php" class="smartb-nav-link fw-bold" style="color:var(--smartb-navy);">How It Works</a>
                <a href="features.php" class="smartb-nav-link">Features</a>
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

    <main class="container py-5" style="max-width: 1120px;">
        <!-- Hero Intro -->
        <div class="text-center mb-5">
            <div class="section-eyebrow-light mb-2">HOW SMARTB WORKS</div>
            <h1 class="section-heading mb-3">From Idea to Live Subdomain Store in 4 Steps</h1>
            <p class="text-muted mx-auto mb-4" style="max-width: 640px;">
                Try your store for free before spending a rupee, complete quick seller onboarding, and run your entire online business from one visual Store Studio.
            </p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="demo-builder.php" class="btn btn-smartb-navy px-4 py-2">
                    <i class="bi bi-shop-window me-1"></i>Preview Your Store Free
                </a>
                <a href="login.php?mode=signup" class="btn-hero-secondary">
                    Create Seller Account
                </a>
            </div>
        </div>

        <!-- 4 Detailed Steps -->
        <div class="row g-4 mb-5">
            <div class="col-md-6">
                <div class="step-card h-100">
                    <span class="step-number">01</span>
                    <h2 class="h5 fw-bold mb-2">Preview Your Store for Free (Zero Signup)</h2>
                    <p class="text-muted small mb-3">
                        Open the interactive <strong>Demo Store Builder</strong>, type your business name, upload your logo, and watch SmartB automatically extract your brand's colors to style your entire storefront in real time.
                    </p>
                    <a href="demo-builder.php" class="small fw-bold text-decoration-none" style="color:#003B95;">
                        Try Free Demo Builder <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>

            <div class="col-md-6">
                <div class="step-card h-100">
                    <span class="step-number orange">02</span>
                    <h2 class="h5 fw-bold mb-2">Claim Subdomain, Complete KYC &amp; Activate</h2>
                    <p class="text-muted small mb-3">
                        Pick your store address (like <strong>yourbrand.smartb.in</strong>), add your seller name, phone, registered business address, and optional GST number, then activate your chosen plan through our secure checkout with coupon code support.
                    </p>
                    <a href="pricing.php" class="small fw-bold text-decoration-none" style="color:#FF7A00;">
                        View Starter, Growth &amp; Pro Plans <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>

            <div class="col-md-6">
                <div class="step-card h-100">
                    <span class="step-number">03</span>
                    <h2 class="h5 fw-bold mb-2">Build Your Catalog in Visual Store Studio</h2>
                    <p class="text-muted small mb-3">
                        Click directly on your cover photo or logo to update branding. Add products with <strong>MRP &amp; Offer pricing</strong> (automatic % OFF badges), multi-photo &amp; video galleries, and toggle which products appear in <strong>Featured Items</strong> and <strong>New Arrivals</strong>.
                    </p>
                    <a href="login.php" class="small fw-bold text-decoration-none" style="color:#003B95;">
                        Open Seller Studio <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>

            <div class="col-md-6">
                <div class="step-card h-100">
                    <span class="step-number orange">04</span>
                    <h2 class="h5 fw-bold mb-2">Accept Orders, Ship with Tracking &amp; Grow</h2>
                    <p class="text-muted small mb-3">
                        Every buyer order gets a unique <strong>Order ID</strong> (`SB-YYYY-XXXX`). Update order status (Confirmed → Packed → Shipped → Delivered) with courier tracking numbers so buyers can track deliveries live, unlock <strong>Store Analytics</strong> on Growth/Pro plans, and message SmartB Support directly anytime.
                    </p>
                    <a href="track.php?order=SB-2026-1001" class="small fw-bold text-decoration-none" style="color:#FF7A00;">
                        See Live Demo Order Tracker <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>

        <!-- Live Demo Stores Strip -->
        <div class="bg-white rounded-4 p-4 p-md-5 border shadow-sm">
            <div class="row align-items-center g-4">
                <div class="col-lg-5">
                    <div class="section-eyebrow-light mb-2">LIVE DEMO STORES</div>
                    <h2 class="h4 fw-bold mb-2">See real SmartB storefronts in action</h2>
                    <p class="text-muted small mb-0">
                        Each demo store uses its own logo-matched color palette, dedicated Categories &amp; Products pages, Featured/New Arrivals showcase, and real checkout with Order IDs.
                    </p>
                </div>
                <div class="col-lg-7">
                    <div class="row g-2">
                        <div class="col-sm-4">
                            <a href="index.php?store=nordiccraft" class="d-block p-3 rounded-4 border text-decoration-none h-100" style="background:#F8FAFF;">
                                <div class="fw-bold small text-dark mb-1">Nordic Craft Studio</div>
                                <div class="text-muted" style="font-size:0.74rem;">Design &amp; Workspace · Pro Brand</div>
                            </a>
                        </div>
                        <div class="col-sm-4">
                            <a href="index.php?store=velvetbean" class="d-block p-3 rounded-4 border text-decoration-none h-100" style="background:#F4FBF7;">
                                <div class="fw-bold small text-dark mb-1">Velvet Bean Roasters</div>
                                <div class="text-muted" style="font-size:0.74rem;">Specialty Coffee · Growth</div>
                            </a>
                        </div>
                        <div class="col-sm-4">
                            <a href="index.php?store=crimsonwear" class="d-block p-3 rounded-4 border text-decoration-none h-100" style="background:#FFF5F7;">
                                <div class="fw-bold small text-dark mb-1">Crimson Street Studio</div>
                                <div class="text-muted" style="font-size:0.74rem;">Streetwear &amp; Sneakers · Starter</div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer class="landing-footer py-4 mt-4">
        <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3" style="max-width: 1120px;">
            <div class="d-flex align-items-center gap-2">
                <strong style="color:#003B95;">Smart<span style="color:#FF7A00;">b</span></strong>
                <span class="opacity-50">•</span>
                <span>Multi-Vendor E-Commerce Platform</span>
            </div>
            <div class="d-flex gap-3 flex-wrap">
                <a href="how-it-works.php" class="text-decoration-none text-dark fw-semibold">How It Works</a>
                <a href="features.php" class="text-decoration-none text-muted">Features</a>
                <a href="faq.php" class="text-decoration-none text-muted">FAQ</a>
                <a href="pricing.php" class="text-decoration-none text-muted">Pricing</a>
                <a href="login.php" class="text-decoration-none text-muted">Seller Portal</a>
            </div>
        </div>
    </footer>
</body>
</html>
