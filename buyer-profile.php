<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/order_helper.php';

$pdo       = getDB();
$storeSlug = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim($_GET['store'] ?? '')));
$backUrl   = $storeSlug !== '' ? 'index.php?store=' . urlencode($storeSlug) : 'login.php';
$backLabel = $storeSlug !== '' ? 'Back to Store' : 'Smartb Home';

// Logout action
if (isset($_GET['logout'])) {
    unset($_SESSION['buyer_id'], $_SESSION['buyer_name']);
    header('Location: buyer-profile.php' . ($storeSlug !== '' ? '?store=' . urlencode($storeSlug) : ''));
    exit;
}

$flash = $_SESSION['buyer_flash'] ?? null;
unset($_SESSION['buyer_flash']);
$error = null;
$mode  = ($_GET['mode'] ?? 'login') === 'signup' ? 'signup' : 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Session expired. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'buyer_login') {
            $mode  = 'login';
            $email = strtolower(trim($_POST['email'] ?? ''));
            $pass  = $_POST['password'] ?? '';
            $stmt  = $pdo->prepare('SELECT * FROM buyers WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $row   = $stmt->fetch();

            if ($row && password_verify($pass, $row['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['buyer_id']   = (int)$row['id'];
                $_SESSION['buyer_name'] = $row['name'];
                $_SESSION['buyer_flash'] = ['type' => 'success', 'msg' => 'Welcome back, ' . $row['name'] . '!'];
                header('Location: buyer-profile.php' . ($storeSlug !== '' ? '?store=' . urlencode($storeSlug) : ''));
                exit;
            } else {
                $error = 'Invalid email or password. Try the demo buyer account below or create a profile.';
            }
        } elseif ($action === 'buyer_signup') {
            $mode        = 'signup';
            $name        = trim($_POST['name'] ?? '');
            $email       = strtolower(trim($_POST['email'] ?? ''));
            $phone       = trim($_POST['phone'] ?? '');
            $pass        = $_POST['password'] ?? '';
            $addressLine = trim($_POST['address_line'] ?? '');
            $city        = trim($_POST['city'] ?? '');
            $state       = trim($_POST['state'] ?? '');
            $pincode     = trim($_POST['pincode'] ?? '');

            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6) {
                $error = 'Please enter your name, a valid email, and a password (min 6 characters).';
            } else {
                $chk = $pdo->prepare('SELECT id FROM buyers WHERE email = ? LIMIT 1');
                $chk->execute([$email]);
                if ($chk->fetch()) {
                    $error = 'An account with this email already exists. Please sign in.';
                } else {
                    $ins = $pdo->prepare('
                        INSERT INTO buyers (name, email, phone, password_hash, address_line, city, state, pincode, landmark)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ');
                    $ins->execute([
                        $name, $email, $phone, password_hash($pass, PASSWORD_DEFAULT),
                        $addressLine, $city, $state, $pincode, trim($_POST['landmark'] ?? '')
                    ]);
                    $newId = (int)$pdo->lastInsertId();
                    session_regenerate_id(true);
                    $_SESSION['buyer_id']   = $newId;
                    $_SESSION['buyer_name'] = $name;
                    $_SESSION['buyer_flash'] = ['type' => 'success', 'msg' => 'Buyer profile created! Your shipping details will auto-fill at checkout.'];
                    header('Location: buyer-profile.php' . ($storeSlug !== '' ? '?store=' . urlencode($storeSlug) : ''));
                    exit;
                }
            }
        } elseif ($action === 'update_profile' && !empty($_SESSION['buyer_id'])) {
            $buyerId = (int)$_SESSION['buyer_id'];
            $name    = trim($_POST['name'] ?? '');
            if ($name === '') {
                $error = 'Full name is required.';
            } else {
                $upd = $pdo->prepare('
                    UPDATE buyers
                    SET name = ?, phone = ?, address_line = ?, city = ?, state = ?, pincode = ?, landmark = ?
                    WHERE id = ?
                ');
                $upd->execute([
                    $name,
                    trim($_POST['phone'] ?? ''),
                    trim($_POST['address_line'] ?? ''),
                    trim($_POST['city'] ?? ''),
                    trim($_POST['state'] ?? ''),
                    trim($_POST['pincode'] ?? ''),
                    trim($_POST['landmark'] ?? ''),
                    $buyerId,
                ]);
                $_SESSION['buyer_name'] = $name;
                $_SESSION['buyer_flash'] = ['type' => 'success', 'msg' => 'Your buyer profile & delivery address have been saved.'];
                header('Location: buyer-profile.php' . ($storeSlug !== '' ? '?store=' . urlencode($storeSlug) : ''));
                exit;
            }
        }
    }
}

$buyer = null;
$buyerOrders = [];
if (!empty($_SESSION['buyer_id'])) {
    $bStmt = $pdo->prepare('SELECT * FROM buyers WHERE id = ? LIMIT 1');
    $bStmt->execute([(int)$_SESSION['buyer_id']]);
    $buyer = $bStmt->fetch() ?: null;

    if ($buyer) {
        $oStmt = $pdo->prepare('
            SELECT o.*, v.name AS store_name, v.subdomain AS store_slug
            FROM orders o
            INNER JOIN vendors v ON v.id = o.vendor_id
            WHERE o.buyer_id = ? OR (o.buyer_email != "" AND o.buyer_email = ?)
            ORDER BY o.id DESC
        ');
        $oStmt->execute([(int)$buyer['id'], $buyer['email']]);
        $buyerOrders = $oStmt->fetchAll();

        // Fetch item counts/names per order
        $oiStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
        foreach ($buyerOrders as &$ord) {
            $oiStmt->execute([(int)$ord['id']]);
            $ord['items'] = $oiStmt->fetchAll();
        }
        unset($ord);
    } else {
        unset($_SESSION['buyer_id']);
    }
}

$token = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buyer Profile &amp; Orders — Smartb</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background: #F4F7FC;
            color: #07193A;
            font-family: 'Inter', sans-serif;
            overflow-x: clip;
        }
        h1, h2, h3, h4, h5 { font-family: 'Plus Jakarta Sans', sans-serif; }
        .bp-nav {
            background: rgba(255,255,255,0.92);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid #E2E8F0;
        }
        .bp-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(7, 25, 58, 0.05);
        }
        .bp-btn-primary {
            background: #003B95;
            color: #fff;
            border: none;
            border-radius: 999px;
            font-weight: 600;
            padding: 0.55rem 1.25rem;
        }
        .bp-btn-primary:hover { background: #002766; color: #fff; }
        .bp-btn-accent {
            background: #FF7A00;
            color: #fff;
            border: none;
            border-radius: 999px;
            font-weight: 600;
            padding: 0.5rem 1.15rem;
            text-decoration: none;
        }
        .bp-btn-accent:hover { background: #E56900; color: #fff; }
    </style>
</head>
<body>

    <nav class="bp-nav sticky-top py-3">
        <div class="container d-flex align-items-center justify-content-between gap-2" style="max-width: 1080px;">
            <a href="<?= h($backUrl) ?>" class="text-decoration-none d-inline-flex align-items-center gap-2 fw-bold" style="color:#003B95;">
                <i class="bi bi-arrow-left"></i> <?= h($backLabel) ?>
            </a>
            <div class="d-flex align-items-center gap-2">
                <a href="track.php<?= $storeSlug !== '' ? '?store=' . urlencode($storeSlug) : '' ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">
                    <i class="bi bi-truck me-1"></i>Track Order
                </a>
                <?php if ($buyer): ?>
                    <a href="buyer-profile.php?logout=1<?= $storeSlug !== '' ? '&store=' . urlencode($storeSlug) : '' ?>" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold">
                        Sign Out
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <main class="container py-4 py-md-5" style="max-width: 1080px;">
        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'danger' ? 'danger' : 'success' ?> alert-dismissible fade show rounded-4 border-0 shadow-sm mb-4">
                <?= h($flash['msg']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger rounded-4 border-0 shadow-sm mb-4">
                <i class="bi bi-exclamation-circle-fill me-2"></i><?= h($error) ?>
            </div>
        <?php endif; ?>

        <?php if (!$buyer): ?>
            <!-- BUYER LOGIN / SIGNUP -->
            <div class="bp-card p-4 p-md-5 mx-auto" style="max-width: 520px;">
                <div class="text-center mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2"
                         style="width:54px;height:54px;background:#EBF2FF;color:#003B95;font-size:1.4rem;">
                        <i class="bi bi-person-badge-fill"></i>
                    </div>
                    <h1 class="h4 fw-bold mb-1">Buyer Profile &amp; Order Tracking</h1>
                    <p class="text-muted small mb-0">Save your delivery address for faster checkout and track all your Smartb orders in one place.</p>
                </div>

                <ul class="nav nav-pills nav-fill bg-light p-1 rounded-pill mb-4" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link rounded-pill fw-semibold <?= $mode === 'login' ? 'active' : '' ?>" id="tabBuyerLogin" type="button">Sign In</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link rounded-pill fw-semibold <?= $mode === 'signup' ? 'active' : '' ?>" id="tabBuyerSignup" type="button">Create Profile</button>
                    </li>
                </ul>

                <!-- Login Form -->
                <form method="POST" id="buyerLoginForm" class="<?= $mode === 'login' ? '' : 'd-none' ?>">
                    <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                    <input type="hidden" name="action" value="buyer_login">

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Email Address</label>
                        <input type="email" name="email" id="blEmail" class="form-control rounded-3" required placeholder="you@example.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Password</label>
                        <input type="password" name="password" id="blPass" class="form-control rounded-3" required placeholder="Enter password">
                    </div>

                    <div class="d-flex align-items-center justify-content-between rounded-3 p-2.5 px-3 mb-4 small"
                         style="background:#FFF7ED;border:1px dashed #FDBA74;color:#9A3412;">
                        <span><strong>Demo Buyer:</strong> buyer@smartb.com / buyer123</span>
                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 py-0 fw-semibold" id="fillDemoBuyer">Fill</button>
                    </div>

                    <button type="submit" class="bp-btn-primary w-100 py-2">Sign In to My Profile</button>
                </form>

                <!-- Signup Form -->
                <form method="POST" id="buyerSignupForm" class="<?= $mode === 'signup' ? '' : 'd-none' ?>">
                    <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                    <input type="hidden" name="action" value="buyer_signup">

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Full Name *</label>
                            <input type="text" name="name" class="form-control rounded-3" required placeholder="Aarav Menon">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Phone *</label>
                            <input type="tel" name="phone" class="form-control rounded-3" required placeholder="+91 98450 22334">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Email *</label>
                            <input type="email" name="email" class="form-control rounded-3" required placeholder="you@example.com">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Password *</label>
                            <input type="password" name="password" class="form-control rounded-3" required minlength="6" placeholder="Min 6 chars">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Street Address</label>
                        <input type="text" name="address_line" class="form-control rounded-3" placeholder="Flat / House No, Street, Area">
                    </div>
                    <div class="row g-2 mb-4">
                        <div class="col-4">
                            <label class="form-label small fw-semibold">City</label>
                            <input type="text" name="city" class="form-control rounded-3" placeholder="Bengaluru">
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">State</label>
                            <input type="text" name="state" class="form-control rounded-3" placeholder="Karnataka">
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Pincode</label>
                            <input type="text" name="pincode" class="form-control rounded-3" placeholder="560038">
                        </div>
                    </div>
                    <button type="submit" class="bp-btn-primary w-100 py-2">Create Buyer Profile</button>
                </form>
            </div>
        <?php else: ?>
            <!-- LOGGED-IN BUYER PROFILE & ORDERS -->
            <div class="row g-4">
                <!-- Left: Buyer Profile & Saved Address -->
                <div class="col-12 col-lg-5">
                    <div class="bp-card p-4">
                        <div class="d-flex align-items-center gap-3 mb-4">
                            <div class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold text-white"
                                 style="width:48px;height:48px;background:#003B95;font-size:1.1rem;">
                                <?= h(makeInitials($buyer['name'])) ?>
                            </div>
                            <div>
                                <h1 class="h5 fw-bold mb-0"><?= h($buyer['name']) ?></h1>
                                <div class="small text-muted"><?= h($buyer['email']) ?></div>
                            </div>
                        </div>

                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                            <input type="hidden" name="action" value="update_profile">

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Full Name *</label>
                                <input type="text" name="name" class="form-control rounded-3" required value="<?= h($buyer['name']) ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Phone Number</label>
                                <input type="tel" name="phone" class="form-control rounded-3" value="<?= h($buyer['phone']) ?>" placeholder="+91 98450 22334">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Delivery Address</label>
                                <textarea name="address_line" rows="2" class="form-control rounded-3" placeholder="Flat / Building / Street"><?= h($buyer['address_line']) ?></textarea>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">City</label>
                                    <input type="text" name="city" class="form-control rounded-3" value="<?= h($buyer['city']) ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-semibold">State</label>
                                    <input type="text" name="state" class="form-control rounded-3" value="<?= h($buyer['state']) ?>">
                                </div>
                            </div>
                            <div class="row g-2 mb-4">
                                <div class="col-5">
                                    <label class="form-label small fw-semibold">Pincode</label>
                                    <input type="text" name="pincode" class="form-control rounded-3" value="<?= h($buyer['pincode']) ?>">
                                </div>
                                <div class="col-7">
                                    <label class="form-label small fw-semibold">Landmark</label>
                                    <input type="text" name="landmark" class="form-control rounded-3" value="<?= h($buyer['landmark']) ?>" placeholder="Near landmark">
                                </div>
                            </div>
                            <button type="submit" class="bp-btn-primary w-100">
                                <i class="bi bi-check2-circle me-1"></i>Save Profile &amp; Address
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Right: Buyer's Orders & Quick Tracking -->
                <div class="col-12 col-lg-7">
                    <div class="bp-card p-4">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <div>
                                <h2 class="h5 fw-bold mb-0">My Orders (<?= count($buyerOrders) ?>)</h2>
                                <div class="small text-muted">Track real-time shipment status for every order.</div>
                            </div>
                        </div>

                        <?php if (empty($buyerOrders)): ?>
                            <div class="text-center text-muted py-5 small">
                                <i class="bi bi-bag-x fs-2 d-block mb-2 opacity-50"></i>
                                You haven't placed any orders yet.
                            </div>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-3">
                                <?php foreach ($buyerOrders as $ord):
                                    $st = getOrderStatusMeta($ord['status']);
                                ?>
                                    <div class="border rounded-4 p-3" style="background:#FAFBFD;">
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                            <div>
                                                <span class="fw-bold font-monospace text-primary"><?= h($ord['order_code']) ?></span>
                                                <span class="text-muted small ms-2">from <strong><?= h($ord['store_name']) ?></strong></span>
                                            </div>
                                            <span class="badge rounded-pill px-3 py-1.5" style="background:<?= $st['bg'] ?>;color:<?= $st['color'] ?>;">
                                                <i class="bi <?= $st['icon'] ?> me-1"></i><?= h($st['label']) ?>
                                            </span>
                                        </div>

                                        <div class="small text-dark mb-2">
                                            <?php foreach ($ord['items'] as $it): ?>
                                                <div><?= (int)$it['quantity'] ?> × <strong><?= h($it['product_name']) ?></strong> (<?= formatINR((float)$it['unit_price']) ?>)</div>
                                            <?php endforeach; ?>
                                        </div>

                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top">
                                            <div class="small text-muted">
                                                Total: <strong class="text-dark"><?= formatINR((float)$ord['total_amount']) ?></strong>
                                                <?php if (!empty($ord['tracking_number'])): ?>
                                                    · AWB: <span class="font-monospace fw-semibold"><?= h($ord['tracking_number']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <a href="track.php?order=<?= urlencode($ord['order_code']) ?>&store=<?= urlencode($ord['store_slug']) ?>"
                                               class="bp-btn-accent btn-sm py-1 px-3 small">
                                                <i class="bi bi-truck me-1"></i>Track Order
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const tL = document.getElementById('tabBuyerLogin');
        const tS = document.getElementById('tabBuyerSignup');
        const fL = document.getElementById('buyerLoginForm');
        const fS = document.getElementById('buyerSignupForm');
        tL?.addEventListener('click', () => { tL.classList.add('active'); tS.classList.remove('active'); fL.classList.remove('d-none'); fS.classList.add('d-none'); });
        tS?.addEventListener('click', () => { tS.classList.add('active'); tL.classList.remove('active'); fS.classList.remove('d-none'); fL.classList.add('d-none'); });
        document.getElementById('fillDemoBuyer')?.addEventListener('click', () => {
            document.getElementById('blEmail').value = 'buyer@smartb.com';
            document.getElementById('blPass').value  = 'buyer123';
        });
    </script>
</body>
</html>
