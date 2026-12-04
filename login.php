<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/plans.php';

$pdo = getDB();
$planCatalog = getPlanCatalog();
$selectedPlan = strtolower(trim($_POST['plan'] ?? $_GET['plan'] ?? 'starter'));
if (!isset($planCatalog[$selectedPlan])) {
    $selectedPlan = 'starter';
}
$selectedCycle = strtolower(trim($_POST['cycle'] ?? $_GET['cycle'] ?? 'monthly')) === 'yearly' ? 'yearly' : 'monthly';

$loggedInVendorName = !empty($_SESSION['vendor_id']) ? ($_SESSION['vendor_name'] ?? 'My Store') : null;

$mode = ($_GET['mode'] ?? 'login') === 'signup' ? 'signup' : 'login';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Session expired. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? 'login';

        if ($action === 'login') {
            $mode     = 'login';
            $email    = strtolower(trim($_POST['email'] ?? ''));
            $password = $_POST['password'] ?? '';

            if ($email === '' || $password === '') {
                $error = 'Please enter both your email and password.';
            } else {
                $stmt = $pdo->prepare('SELECT * FROM vendors WHERE owner_email = ? LIMIT 1');
                $stmt->execute([$email]);
                $vendor = $stmt->fetch();

                if ($vendor && !empty($vendor['password_hash']) && password_verify($password, $vendor['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['vendor_id']   = (int)$vendor['id'];
                    $_SESSION['vendor_name'] = $vendor['name'];
                    logSellerActivity($pdo, (int)$vendor['id'], 'login', 'Signed in to Store Studio', 'IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
                    header('Location: admin/index.php');
                    exit;
                } else {
                    $error = 'Invalid email or password. Try the demo account below or create a new store.';
                }
            }
        } elseif ($action === 'signup') {
            $mode         = 'signup';
            $businessName = trim($_POST['business_name'] ?? '');
            $subdomain    = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim($_POST['subdomain'] ?? '')));
            $email        = strtolower(trim($_POST['email'] ?? ''));
            $password     = $_POST['password'] ?? '';

            if ($businessName === '' || $subdomain === '' || $email === '' || strlen($password) < 6) {
                $error = 'Please fill all fields (password must be at least 6 characters).';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter a valid email address.';
            } else {
                $dup = $pdo->prepare('SELECT id FROM vendors WHERE subdomain = ? OR owner_email = ? LIMIT 1');
                $dup->execute([$subdomain, $email]);
                if ($dup->fetch()) {
                    $error = 'That subdomain or email is already registered. Try another one or log in.';
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $planDefaults = $planCatalog[$selectedPlan]['defaults'];
                    $planPrice    = getPlanPrice($selectedPlan, $selectedCycle);
                    $stmt = $pdo->prepare('
                        INSERT INTO vendors (
                            subdomain, name, business_type, tagline, bio,
                            logo_initials, verified, plan_tier, billing_cycle, plan_price, status,
                            can_analytics, can_video, can_custom_domain, can_unlimited_products, can_multi_staff, can_zero_fees,
                            rating, reviews_count, orders_fulfilled,
                            location, contact_email, owner_email, password_hash
                        ) VALUES (
                            :subdomain, :name, :business_type, :tagline, :bio,
                            :logo_initials, 1, :plan_tier, :billing_cycle, :plan_price, "active",
                            :can_analytics, :can_video, :can_custom_domain, :can_unlimited_products, :can_multi_staff, :can_zero_fees,
                            5.0, 0, "0",
                            "", :contact_email, :owner_email, :password_hash
                        )
                    ');
                    $stmt->execute([
                        ':subdomain'              => $subdomain,
                        ':name'                   => $businessName,
                        ':business_type'          => 'Online Store',
                        ':tagline'                => 'Welcome to ' . $businessName,
                        ':bio'                    => 'Discover curated products directly from ' . $businessName . '.',
                        ':logo_initials'          => makeInitials($businessName),
                        ':plan_tier'              => $selectedPlan,
                        ':billing_cycle'          => $selectedCycle,
                        ':plan_price'             => $planPrice,
                        ':can_analytics'          => $planDefaults['can_analytics'],
                        ':can_video'              => $planDefaults['can_video'],
                        ':can_custom_domain'      => $planDefaults['can_custom_domain'],
                        ':can_unlimited_products' => $planDefaults['can_unlimited_products'],
                        ':can_multi_staff'        => $planDefaults['can_multi_staff'],
                        ':can_zero_fees'          => $planDefaults['can_zero_fees'],
                        ':contact_email'          => $email,
                        ':owner_email'            => $email,
                        ':password_hash'          => $hash,
                    ]);

                    $newVendorId = (int)$pdo->lastInsertId();
                    logSellerActivity($pdo, $newVendorId, 'signup', 'Created new store "' . $businessName . '" (' . $subdomain . '.smartb.in)', 'Plan: ' . $planCatalog[$selectedPlan]['label'] . ' · ' . formatINR($planPrice) . '/mo');
                    session_regenerate_id(true);
                    $_SESSION['vendor_id']   = $newVendorId;
                    $_SESSION['vendor_name'] = $businessName;
                    $_SESSION['admin_flash'] = [
                        'type' => 'success',
                        'msg'  => 'Welcome to Smartb! Customize your business profile, upload photos, and add your first product.',
                    ];
                    header('Location: admin/index.php?tab=store');
                    exit;
                }
            }
        }
    }
}

$token = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seller Portal — Smartb</title>
    <link rel="manifest" href="manifest.php">
    <meta name="theme-color" content="#003B95">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/auth.css" rel="stylesheet">
</head>
<body>

    <!-- FULL-HERO INTERACTIVE FRACTAL GLASS SECTION (MINIMISES ON SCROLL) -->
    <div class="hero-scroll-stage">
    <section class="fractal-hero-page" id="heroSection">
        <canvas id="fractalGlassCanvas" class="fractal-hero-canvas" aria-hidden="true"></canvas>

        <!-- Floating White Pill Navbar -->
        <div class="container pt-3 pt-md-4 fractal-hero-layer">
            <nav class="smartb-pill-nav mx-auto d-flex justify-content-between align-items-center gap-2">
                <a href="index.php?store=nordiccraft" class="smartb-logo flex-shrink-0">
                    Smart<span class="b-accent">b</span>
                    <i class="bi bi-wifi ms-1" style="font-size:0.8rem;color:var(--smartb-orange);transform:rotate(45deg);"></i>
                </a>

                <div class="d-none d-lg-flex align-items-center gap-2">
                    <a href="#how-it-works" class="smartb-nav-link text-nowrap">How It Works</a>
                    <a href="#features" class="smartb-nav-link text-nowrap">Features</a>
                    <a href="#faq" class="smartb-nav-link text-nowrap">FAQ</a>
                    <a href="index.php?store=nordiccraft" class="smartb-nav-link text-nowrap">Demo Store</a>
                </div>

                <div class="d-flex align-items-center gap-1 gap-sm-2 flex-shrink-0">
                    <button type="button" class="smartb-nav-link border-0 bg-transparent fw-semibold d-inline-flex align-items-center gap-1 text-nowrap" data-pwa-install title="Install Smartb App" aria-label="Install Smartb App">
                        <i class="bi bi-download"></i><span class="d-none d-md-inline">Install App</span>
                    </button>
                    <button type="button" class="smartb-nav-link border-0 bg-transparent fw-semibold text-nowrap" id="navLoginBtn">Log In</button>
                    <button type="button" class="btn btn-smartb-navy btn-sm px-3 px-sm-4 py-2 text-nowrap" id="navSignupBtn">Sign Up</button>
                </div>
            </nav>
        </div>

        <!-- Centered Full-Hero Split Content -->
        <main class="container my-auto py-4 py-lg-5 fractal-hero-layer" style="max-width: 1140px;">
            <div class="row g-4 g-lg-5 align-items-center">
                <!-- Left Column: Headline, Live Subdomain Preview & Stats -->
                <div class="col-lg-6">
                    <div class="smartb-eyebrow mb-3">
                        <i class="bi bi-shop" style="color:var(--smartb-orange);font-size:0.85rem;"></i>
                        <span>A SMART WAY TO SELL</span>
                    </div>
                    <h1 class="hero-display-title mb-3">
                        Smart Stores<br>Designed to<br>Sell.
                    </h1>
                    <p class="hero-subtitle mb-4">
                        Get your own branded subdomain storefront, showcase your business photos &amp; products, and manage everything from one effortless Seller Studio.
                    </p>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <a href="demo-builder.php" class="btn btn-smartb-navy px-4 py-2">
                            <i class="bi bi-shop-window me-1"></i>Preview Your Store for Free
                        </a>
                        <a href="pricing.php" class="btn btn-outline-primary rounded-pill px-4 py-2 fw-semibold" style="background:rgba(255,255,255,0.84);border-color:#003B95;color:#003B95;">
                            View Pricing
                        </a>
                    </div>
                </div>

                <!-- Right Column: Elevated White Seller Login / Sign Up Card -->
                <div class="col-lg-6">
                    <div class="auth-card">
                        <div class="auth-mode-tabs">
                            <button type="button" class="auth-mode-btn <?= $mode === 'login' ? 'active' : '' ?>" id="tabLogin">
                                Seller Log In
                            </button>
                            <button type="button" class="auth-mode-btn <?= $mode === 'signup' ? 'active' : '' ?>" id="tabSignup">
                                Create Seller Store
                            </button>
                        </div>

                        <?php if ($error): ?>
                            <div class="alert alert-danger rounded-4 py-2 px-3 small border-0 mb-3">
                                <i class="bi bi-exclamation-circle-fill me-1"></i><?= h($error) ?>
                            </div>
                        <?php endif; ?>

                        <!-- LOG IN FORM -->
                        <form method="POST" id="loginForm" class="<?= $mode === 'login' ? '' : 'd-none' ?>">
                            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                            <input type="hidden" name="action" value="login">

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Seller Email</label>
                                <input type="email" name="email" id="loginEmail" class="form-control" required
                                       placeholder="seller@yourstore.com"
                                       value="<?= h($_POST['email'] ?? '') ?>">
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Password</label>
                                <div class="position-relative">
                                    <input type="password" name="password" id="loginPassword" class="form-control pe-5" required placeholder="Enter your password">
                                    <button type="button" class="btn btn-link position-absolute top-50 end-0 translate-middle-y text-muted text-decoration-none toggle-pass" data-target="loginPassword" tabindex="-1">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="demo-chip mb-3 d-flex justify-content-between align-items-center" id="fillDemoBtn" title="Click to autofill demo seller credentials">
                                <span><i class="bi bi-person-check-fill me-1" style="color:var(--smartb-orange);"></i><strong>Demo:</strong> seller@nordiccraft.com / password123</span>
                                <span class="badge rounded-pill bg-white text-dark border">Fill</span>
                            </div>

                            <button type="submit" class="btn btn-smartb-navy w-100 py-2">
                                Sign In to Store Studio <i class="bi bi-arrow-right ms-1"></i>
                            </button>
                        </form>

                        <!-- SIGN UP FORM -->
                        <form method="POST" id="signupForm" class="<?= $mode === 'signup' ? '' : 'd-none' ?>">
                            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                            <input type="hidden" name="action" value="signup">
                            <input type="hidden" name="plan" value="<?= h($selectedPlan) ?>">
                            <input type="hidden" name="cycle" value="<?= h($selectedCycle) ?>">

                            <?php if (!empty($_GET['plan']) && isset($planCatalog[$selectedPlan])): ?>
                                <div class="d-flex align-items-center justify-content-between rounded-3 px-3 py-2 mb-3 small"
                                     style="background:<?= h($planCatalog[$selectedPlan]['badge_bg']) ?>;color:<?= h($planCatalog[$selectedPlan]['badge_color']) ?>;">
                                    <span><strong><?= h($planCatalog[$selectedPlan]['label']) ?> Plan</strong> selected (<?= formatINR(getPlanPrice($selectedPlan, $selectedCycle)) ?>/mo)</span>
                                    <a href="pricing.php" class="fw-semibold text-decoration-none" style="color:inherit;">Change</a>
                                </div>
                            <?php endif; ?>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Business Name</label>
                                <input type="text" name="business_name" id="signupBusiness" class="form-control" required
                                       placeholder="e.g. Velvet Bean Roasters"
                                       value="<?= h($_POST['business_name'] ?? $_GET['business'] ?? '') ?>">
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Your Store Subdomain</label>
                                <div class="input-group">
                                    <input type="text" name="subdomain" id="signupSubdomain" class="form-control" required
                                           placeholder="velvetbean"
                                           value="<?= h($_POST['subdomain'] ?? $_GET['slug'] ?? '') ?>">
                                    <span class="input-group-text bg-light text-muted small" style="border-radius:0 14px 14px 0;">.smartb.com</span>
                                </div>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Email</label>
                                    <input type="email" name="email" class="form-control" required placeholder="you@business.com">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Password</label>
                                    <input type="password" name="password" class="form-control" required minlength="6" placeholder="Min 6 characters">
                                </div>
                            </div>

                            <button type="submit" class="btn btn-smartb-navy w-100 py-2">
                                Create My Smart Store <i class="bi bi-rocket-takeoff ms-1"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Scroll Down Cue -->
            <div class="text-center mt-4 pt-2">
                <a href="#how-it-works" class="scroll-cue">
                    <span>Explore how the platform works</span>
                    <i class="bi bi-arrow-down"></i>
                </a>
            </div>
        </main>
    </section>
    </div>

    <!-- BELOW-THE-FOLD SHEET (GLIDES UP OVER MINIMISING HERO) -->
    <div class="below-fold-sheet">
    <!-- SECTION 1: HOW IT WORKS (3 STEPS) -->
    <section id="how-it-works" class="landing-light-section py-5">
        <div class="container py-4" style="max-width: 1140px;">
            <div class="text-center mb-5">
                <div class="section-eyebrow-light mb-2">HOW IT WORKS</div>
                <h2 class="section-heading mb-2">Launch your online store in 3 simple steps</h2>
                <p class="text-muted mx-auto" style="max-width: 600px;">
                    No web developers, no hosting setup, and no complicated plugins. Everything you need to sell online is ready the moment you sign up.
                </p>
            </div>

            <div class="row g-4">
                <div class="col-md-4">
                    <div class="step-card">
                        <span class="step-number">01</span>
                        <h3 class="h5 fw-bold mb-2">Claim Your Subdomain</h3>
                        <p class="text-muted small mb-0">
                            Create your seller account and pick your custom store address like <strong>yourbrand.smartb.com</strong>. Your dedicated storefront is provisioned immediately.
                        </p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="step-card">
                        <span class="step-number orange">02</span>
                        <h3 class="h5 fw-bold mb-2">Add Photos &amp; Products</h3>
                        <p class="text-muted small mb-0">
                            Use the visual Store Studio to upload your business cover photo, logo, address, hours, and product catalog with drag-and-drop image previews.
                        </p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="step-card">
                        <span class="step-number">03</span>
                        <h3 class="h5 fw-bold mb-2">Share &amp; Start Selling</h3>
                        <p class="text-muted small mb-0">
                            Share your store link on Instagram, WhatsApp, or business cards. Customers browse your catalog, message you directly, and shop from any device.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- SECTION 2: PLATFORM FEATURES FOR SELLERS -->
    <section id="features" class="landing-white-section py-5">
        <div class="container py-4" style="max-width: 1140px;">
            <div class="row align-items-end mb-5 g-3">
                <div class="col-lg-7">
                    <div class="section-eyebrow-light mb-2">BUILT FOR SELLERS</div>
                    <h2 class="section-heading mb-0">Everything you need to run your digital storefront</h2>
                </div>
                <div class="col-lg-5 text-lg-end">
                    <a href="index.php?store=nordiccraft" class="btn btn-outline-primary rounded-pill px-4 fw-semibold" style="border-color:#003B95;color:#003B95;">
                        View Live Sample Store <i class="bi bi-box-arrow-up-right ms-1"></i>
                    </a>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <span class="feature-icon"><i class="bi bi-globe2"></i></span>
                        <h4 class="h6 fw-bold mb-2">Your Own Branded Subdomain</h4>
                        <p class="text-muted small mb-0">
                            Stand out with a clean, memorable storefront URL dedicated strictly to your business—no competing sellers distracting your customers.
                        </p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <span class="feature-icon orange"><i class="bi bi-magic"></i></span>
                        <h4 class="h6 fw-bold mb-2">Visual Store Studio</h4>
                        <p class="text-muted small mb-0">
                            Skip confusing spreadsheets. Click directly on your cover photo, logo, or product cards to update prices, stock, and descriptions in seconds.
                        </p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <span class="feature-icon"><i class="bi bi-phone"></i></span>
                        <h4 class="h6 fw-bold mb-2">Mobile-First Storefront</h4>
                        <p class="text-muted small mb-0">
                            Designed for shoppers on phones and desktops alike with instant search, category filters, quick-view modals, and a smooth slide-out cart.
                        </p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <span class="feature-icon orange"><i class="bi bi-whatsapp"></i></span>
                        <h4 class="h6 fw-bold mb-2">Direct Buyer Connections</h4>
                        <p class="text-muted small mb-0">
                            Display your business address, opening hours, phone, email, Instagram, and one-tap WhatsApp chat right in your storefront hero.
                        </p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <span class="feature-icon"><i class="bi bi-tags"></i></span>
                        <h4 class="h6 fw-bold mb-2">Smart Merchandising</h4>
                        <p class="text-muted small mb-0">
                            Highlight bestsellers, new arrivals, and compare-at sale prices with eye-catching badges and automatic stock indicators.
                        </p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feature-card">
                        <span class="feature-icon orange"><i class="bi bi-shield-check"></i></span>
                        <h4 class="h6 fw-bold mb-2">Managed Platform Reliability</h4>
                        <p class="text-muted small mb-0">
                            We handle hosting, database security, and platform upgrades behind the scenes so you can stay focused on growing your sales.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- SECTION 3: SELLER CTA SHOWCASE BANNER -->
    <section class="landing-white-section pb-5">
        <div class="container" style="max-width: 1140px;">
            <div class="seller-cta-banner">
                <div class="row g-4 align-items-center">
                    <div class="col-lg-7">
                        <span class="badge rounded-pill px-3 py-2 mb-3 fw-semibold" style="background:#FFF0E0;color:#C85A00;border:1px solid rgba(255,122,0,0.35);">
                            <i class="bi bi-lightning-charge-fill me-1"></i>Ready in Under 2 Minutes
                        </span>
                        <h2 class="fw-bold mb-3" style="font-size: clamp(1.6rem, 2.8vw, 2.35rem); color: var(--smartb-ink);">
                            Turn your business into a sleek online store today.
                        </h2>
                        <p class="text-muted mb-4" style="max-width: 520px;">
                            Whether you run a local boutique, a handmade studio, or a growing retail brand, our multi-vendor platform gives you a storefront customers love to browse.
                        </p>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-smartb-navy px-4" id="ctaStartSelling">
                                Create Your Free Store <i class="bi bi-arrow-up-right ms-1"></i>
                            </button>
                            <a href="index.php?store=nordiccraft" class="btn btn-outline-primary rounded-pill px-4 fw-semibold" style="border-color:#003B95;color:#003B95;">
                                Explore Demo Storefront
                            </a>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="row g-3">
                            <div class="col-6">
                                <div class="cta-metric-tile">
                                    <div class="h3 fw-bold mb-1" style="color:#FF7A00;">&lt; 2 min</div>
                                    <div class="small text-muted">Average store launch time</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="cta-metric-tile">
                                    <div class="h3 fw-bold mb-1" style="color:#003B95;">0 Code</div>
                                    <div class="small text-muted">Visual click-to-edit studio</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="cta-metric-tile">
                                    <div class="h3 fw-bold mb-1" style="color:#003B95;">100%</div>
                                    <div class="small text-muted">Mobile &amp; desktop responsive</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="cta-metric-tile">
                                    <div class="h3 fw-bold mb-1" style="color:#FF7A00;">24/7</div>
                                    <div class="small text-muted">Always-on storefront URL</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- SECTION 4: SELLER FAQ -->
    <section id="faq" class="landing-light-section py-5">
        <div class="container py-3" style="max-width: 860px;">
            <div class="text-center mb-4">
                <div class="section-eyebrow-light mb-2">COMMON QUESTIONS</div>
                <h2 class="section-heading">Frequently asked by sellers</h2>
            </div>

            <div class="accordion seller-faq" id="sellerFaqAccordion">
                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">
                            How do I get my own store subdomain?
                        </button>
                    </h3>
                    <div id="faq1" class="accordion-collapse collapse show" data-bs-parent="#sellerFaqAccordion">
                        <div class="accordion-body text-muted small">
                            Simply switch to the <strong>Create Seller Store</strong> tab at the top of this page, enter your business name and desired subdomain (for example, <code>yourbrand.smartb.com</code>), and your store is created immediately.
                        </div>
                    </div>
                </div>

                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">
                            Can I update my business photos, logo, and products anytime?
                        </button>
                    </h3>
                    <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#sellerFaqAccordion">
                        <div class="accordion-body text-muted small">
                            Yes! Inside your visual <strong>Store Studio</strong>, you can click your cover photo or logo to upload new images, edit your business description, hours, and contact info, and add, edit, or delete products anytime with instant live updates.
                        </div>
                    </div>
                </div>

                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">
                            Do I need coding or hosting experience to use this platform?
                        </button>
                    </h3>
                    <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#sellerFaqAccordion">
                        <div class="accordion-body text-muted small">
                            Not at all. Everything is managed for you—from your storefront design and product grid to image uploads and mobile responsiveness.
                        </div>
                    </div>
                </div>

                <div class="accordion-item">
                    <h3 class="accordion-header">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq4">
                            How can customers contact my business?
                        </button>
                    </h3>
                    <div id="faq4" class="accordion-collapse collapse" data-bs-parent="#sellerFaqAccordion">
                        <div class="accordion-body text-muted small">
                            Your storefront hero prominently displays your business address, opening hours, phone number, email, Instagram handle, a direct WhatsApp chat button, and an integrated Contact Business form.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- FOOTER -->
    <footer class="landing-footer py-4">
        <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3" style="max-width: 1140px;">
            <div class="d-flex align-items-center gap-2">
                <strong style="color:#003B95;">Smart<span style="color:#FF7A00;">b</span></strong>
                <span class="opacity-50">•</span>
                <span>Multi-Vendor E-Commerce Platform</span>
            </div>
            <div class="d-flex gap-3 flex-wrap">
                <a href="#how-it-works" class="text-decoration-none text-muted">How It Works</a>
                <a href="#features" class="text-decoration-none text-muted">Features</a>
                <a href="index.php?store=nordiccraft" class="text-decoration-none text-muted">Demo Store</a>
                <a href="superadmin/login.php" class="text-decoration-none text-muted"><i class="bi bi-shield-lock me-1"></i>Super Admin</a>
            </div>
        </div>
    </footer>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/fractal-glass.js"></script>
    <script src="assets/js/pwa-install.js"></script>
    <script>
        const tabLogin   = document.getElementById('tabLogin');
        const tabSignup  = document.getElementById('tabSignup');
        const loginForm  = document.getElementById('loginForm');
        const signupForm = document.getElementById('signupForm');

        function switchMode(mode) {
            const isSignup = mode === 'signup';
            tabLogin.classList.toggle('active', !isSignup);
            tabSignup.classList.toggle('active', isSignup);
            loginForm.classList.toggle('d-none', isSignup);
            signupForm.classList.toggle('d-none', !isSignup);
        }

        tabLogin?.addEventListener('click', () => switchMode('login'));
        tabSignup?.addEventListener('click', () => switchMode('signup'));
        document.getElementById('navLoginBtn')?.addEventListener('click', () => {
            switchMode('login');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
        document.getElementById('navSignupBtn')?.addEventListener('click', () => {
            switchMode('signup');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
        document.getElementById('ctaStartSelling')?.addEventListener('click', () => {
            switchMode('signup');
            window.scrollTo({ top: 0, behavior: 'smooth' });
            setTimeout(() => document.getElementById('signupBusiness')?.focus(), 450);
        });

        document.getElementById('fillDemoBtn')?.addEventListener('click', () => {
            document.getElementById('loginEmail').value = 'seller@nordiccraft.com';
            document.getElementById('loginPassword').value = 'password123';
        });

        document.querySelectorAll('.toggle-pass').forEach((btn) => {
            btn.addEventListener('click', () => {
                const input = document.getElementById(btn.dataset.target);
                if (!input) return;
                const isPwd = input.type === 'password';
                input.type = isPwd ? 'text' : 'password';
                btn.innerHTML = isPwd ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
            });
        });

        const bizInput = document.getElementById('signupBusiness');
        const subInput = document.getElementById('signupSubdomain');

        bizInput?.addEventListener('input', () => {
            if (!subInput.dataset.touched) {
                subInput.value = bizInput.value.trim().toLowerCase().replace(/[^a-z0-9]+/g, '').slice(0, 24);
            }
        });

        subInput?.addEventListener('input', () => {
            subInput.dataset.touched = '1';
        });
    </script>
</body>
</html>
