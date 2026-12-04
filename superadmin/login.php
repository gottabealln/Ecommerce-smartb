<?php
require_once dirname(__DIR__) . '/includes/db.php';

if (!empty($_SESSION['superadmin_auth'])) {
    header('Location: index.php');
    exit;
}

$expectedEmail = strtolower(trim(getenv('SUPERADMIN_EMAIL') ?: 'admin@smartb.com'));
$expectedPass  = getenv('SUPERADMIN_PASS') ?: 'superadmin123';

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Session expired. Please refresh and try again.';
    } else {
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if ($email === $expectedEmail && hash_equals($expectedPass, $password)) {
            session_regenerate_id(true);
            $_SESSION['superadmin_auth']  = true;
            $_SESSION['superadmin_email'] = $expectedEmail;
            header('Location: index.php');
            exit;
        } else {
            $error = 'Invalid Super Admin credentials. Use the platform owner login below.';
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
    <title>Super Admin Login — Smartb Platform</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/superadmin.css" rel="stylesheet">
</head>
<body>
    <main class="sa-login-shell">
        <div class="sa-login-card">
            <div class="d-flex align-items-center justify-content-between mb-4">
                <a href="../login.php" class="sa-brand">
                    <span class="sa-brand-wordmark">Smart<span>b</span></span>
                    <span class="sa-role-badge"><i class="bi bi-shield-lock-fill"></i> Super Admin</span>
                </a>
                <a href="../login.php" class="text-decoration-none small fw-semibold text-muted">
                    <i class="bi bi-arrow-left"></i> Seller Portal
                </a>
            </div>

            <h1 class="h4 fw-bold mb-1">Platform Owner Sign In</h1>
            <p class="text-muted small mb-4">Manage all subscribed sellers, subdomains, pricing tiers, and feature access.</p>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2 px-3 small rounded-3 d-flex align-items-center gap-2 mb-3">
                    <i class="bi bi-exclamation-circle-fill"></i>
                    <span><?= h($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?= h($token) ?>">

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-dark" for="saEmail">Owner Email</label>
                    <input type="email" class="form-control rounded-3 py-2" id="saEmail" name="email" required
                           placeholder="admin@smartb.com" value="<?= h($_POST['email'] ?? '') ?>">
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-dark" for="saPassword">Password</label>
                    <input type="password" class="form-control rounded-3 py-2" id="saPassword" name="password" required
                           placeholder="Enter Super Admin password">
                </div>

                <div class="sa-demo-chip mb-4">
                    <div>
                        <i class="bi bi-key-fill me-1"></i>
                        <strong>Owner:</strong> admin@smartb.com / superadmin123
                    </div>
                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-2 py-0 fw-semibold" id="fillOwnerBtn">
                        Fill
                    </button>
                </div>

                <button type="submit" class="sa-btn-cobalt w-100 justify-content-center py-2.5">
                    <i class="bi bi-shield-check"></i> Open Super Admin Console
                </button>
            </form>
        </div>
    </main>

    <script>
        document.getElementById('fillOwnerBtn')?.addEventListener('click', function () {
            document.getElementById('saEmail').value = 'admin@smartb.com';
            document.getElementById('saPassword').value = 'superadmin123';
        });
    </script>
</body>
</html>
