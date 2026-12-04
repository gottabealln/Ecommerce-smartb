<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/plans.php';

if (empty($_SESSION['pending_seller'])) {
    header('Location: login.php?mode=signup');
    exit;
}

$pdo         = getDB();
$planCatalog = getPlanCatalog($pdo);
$pending     = $_SESSION['pending_seller'];
$error       = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Session expired. Please refresh and try again.';
    } else {
        $sellerName        = trim($_POST['seller_name'] ?? '');
        $phone             = trim($_POST['phone'] ?? '');
        $address           = trim($_POST['address'] ?? '');
        $registeredAddress = trim($_POST['registered_address'] ?? '');
        $location          = trim($_POST['location'] ?? '');
        $gstNumber         = strtoupper(trim($_POST['gst_number'] ?? ''));
        $planTier          = $_POST['plan_tier'] ?? ($pending['plan_tier'] ?? 'starter');
        $billingCycle      = ($_POST['billing_cycle'] ?? ($pending['billing_cycle'] ?? 'monthly')) === 'yearly' ? 'yearly' : 'monthly';

        if (!isset($planCatalog[$planTier])) {
            $planTier = 'starter';
        }

        if ($sellerName === '' || $phone === '' || $address === '' || $registeredAddress === '') {
            $error = 'Please fill Seller Name, Phone Number, Address, and Registered Business Address.';
        } else {
            $_SESSION['pending_seller'] = array_merge($pending, [
                'seller_name'        => $sellerName,
                'phone'              => $phone,
                'address'            => $address,
                'registered_address' => $registeredAddress,
                'location'           => $location,
                'gst_number'         => $gstNumber,
                'plan_tier'          => $planTier,
                'billing_cycle'      => $billingCycle,
            ]);
            header('Location: payment-gateway.php');
            exit;
        }
    }
}

$currTier  = isset($planCatalog[$pending['plan_tier'] ?? 'starter']) ? $pending['plan_tier'] : 'starter';
$currCycle = ($pending['billing_cycle'] ?? 'monthly') === 'yearly' ? 'yearly' : 'monthly';
$token     = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complete Business Details — Smartb</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background: radial-gradient(circle at 12% 10%, rgba(0,59,149,0.08), transparent 42%),
                        radial-gradient(circle at 88% 85%, rgba(255,122,0,0.09), transparent 45%),
                        #F4F7FC;
            color: #07193A;
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            overflow-x: clip;
        }
        h1, h2, h3, h4, h5 { font-family: 'Plus Jakarta Sans', sans-serif; }
        .ob-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 24px;
            box-shadow: 0 18px 46px rgba(7, 25, 58, 0.07);
        }
        .step-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.35rem 0.85rem;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 700;
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            color: #64748B;
        }
        .step-pill.done { background: #ECFDF5; border-color: #A7F3D0; color: #047857; }
        .step-pill.active { background: #003B95; border-color: #003B95; color: #FFFFFF; }
        .plan-pick-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.6rem; }
        .plan-pick input { position: absolute; opacity: 0; pointer-events: none; }
        .plan-pick label {
            display: flex; flex-direction: column; align-items: center; text-align: center;
            padding: 0.75rem 0.5rem; border: 1.5px solid #E2E8F0; border-radius: 14px;
            background: #FAFBFD; cursor: pointer; transition: all 0.16s ease;
        }
        .plan-pick input:checked + label {
            border-color: #003B95; background: #EBF2FF; box-shadow: 0 0 0 3px rgba(0,59,149,0.1);
        }
        .btn-ob-primary {
            background: linear-gradient(135deg, #FF7A00 0%, #E56900 100%);
            color: #FFFFFF; border: none; border-radius: 999px; font-weight: 700;
            padding: 0.78rem 1.5rem; box-shadow: 0 10px 24px rgba(255, 122, 0, 0.28);
            transition: transform 0.16s ease, filter 0.16s ease;
        }
        .btn-ob-primary:hover { color: #FFFFFF; filter: brightness(1.05); transform: translateY(-1px); }
    </style>
</head>
<body>
    <div class="container py-4 py-md-5" style="max-width: 780px;">
        <!-- Top Brand + Back -->
        <div class="d-flex align-items-center justify-content-between mb-4">
            <a href="login.php?mode=signup" class="text-decoration-none fw-bold fs-4" style="font-family:'Plus Jakarta Sans',sans-serif;color:#003B95;">
                Smart<span style="color:#FF7A00;">b</span>
            </a>
            <a href="login.php?mode=signup" class="btn btn-sm btn-light border rounded-pill px-3 fw-semibold">
                <i class="bi bi-arrow-left me-1"></i>Back
            </a>
        </div>

        <!-- 3-Step Funnel Indicator -->
        <div class="d-flex flex-wrap align-items-center justify-content-center gap-2 mb-4">
            <span class="step-pill done"><i class="bi bi-check-circle-fill"></i> 1. Store Account</span>
            <i class="bi bi-chevron-right text-muted small"></i>
            <span class="step-pill active"><i class="bi bi-building"></i> 2. Business Details</span>
            <i class="bi bi-chevron-right text-muted small"></i>
            <span class="step-pill"><i class="bi bi-credit-card"></i> 3. Payment &amp; Launch</span>
        </div>

        <div class="ob-card p-4 p-md-5">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-4 border-bottom">
                <div>
                    <h1 class="h4 fw-bold mb-1">Complete Your Seller Profile</h1>
                    <p class="text-muted small mb-0">Add your business &amp; KYC details before activating your subdomain.</p>
                </div>
                <div class="rounded-3 px-3 py-2 text-end" style="background:#EBF2FF;">
                    <div class="small fw-bold text-primary"><?= h($pending['business_name']) ?></div>
                    <div class="font-monospace" style="font-size:0.76rem;color:#07193A;"><?= h($pending['subdomain']) ?>.smartb.in</div>
                </div>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger rounded-4 py-2 px-3 small border-0 mb-4">
                    <i class="bi bi-exclamation-circle-fill me-1"></i><?= h($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="seller-onboarding.php">
                <input type="hidden" name="csrf_token" value="<?= h($token) ?>">

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="sellerName">Seller Full Name *</label>
                        <input type="text" class="form-control rounded-3" id="sellerName" name="seller_name" required
                               placeholder="e.g. Rohan Sharma"
                               value="<?= h($_POST['seller_name'] ?? $pending['seller_name'] ?? '') ?>">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="sellerPhone">Phone Number *</label>
                        <input type="tel" class="form-control rounded-3" id="sellerPhone" name="phone" required
                               placeholder="+91 98765 43210"
                               value="<?= h($_POST['phone'] ?? $pending['phone'] ?? '') ?>">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-7">
                        <label class="form-label small fw-semibold" for="sellerAddress">Seller Address *</label>
                        <textarea class="form-control rounded-3" id="sellerAddress" name="address" rows="2" required
                                  placeholder="Flat / House No, Street, Area, Pincode"><?= h($_POST['address'] ?? $pending['address'] ?? '') ?></textarea>
                    </div>
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-semibold" for="sellerLocation">City &amp; State</label>
                        <input type="text" class="form-control rounded-3" id="sellerLocation" name="location"
                               placeholder="e.g. Bengaluru, Karnataka"
                               value="<?= h($_POST['location'] ?? $pending['location'] ?? '') ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold mb-0" for="regBusinessAddress">Registered Business Address *</label>
                        <div class="form-check m-0">
                            <input class="form-check-input" type="checkbox" id="sameAddressCheck">
                            <label class="form-check-label small text-muted" for="sameAddressCheck">Same as seller address</label>
                        </div>
                    </div>
                    <textarea class="form-control rounded-3" id="regBusinessAddress" name="registered_address" rows="2" required
                              placeholder="Official shop, warehouse, or registered office address"><?= h($_POST['registered_address'] ?? $pending['registered_address'] ?? '') ?></textarea>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-semibold" for="gstNumber">
                        GST Number <span class="text-muted fw-normal">(Optional)</span>
                    </label>
                    <input type="text" class="form-control rounded-3 text-uppercase font-monospace" id="gstNumber" name="gst_number"
                           maxlength="15" placeholder="e.g. 29ABCDE1234F1Z5"
                           value="<?= h($_POST['gst_number'] ?? $pending['gst_number'] ?? '') ?>">
                    <div class="form-text">Leave blank if your business is not GST-registered yet.</div>
                </div>

                <!-- Confirm Subscription Plan -->
                <div class="p-3 rounded-4 border mb-4" style="background:#FAFBFD;">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <label class="form-label small fw-bold text-uppercase text-muted mb-0">Selected Plan for Subdomain</label>
                        <select name="billing_cycle" class="form-select form-select-sm rounded-pill" style="width:auto;">
                            <option value="monthly" <?= $currCycle === 'monthly' ? 'selected' : '' ?>>Monthly Billing</option>
                            <option value="yearly" <?= $currCycle === 'yearly' ? 'selected' : '' ?>>Yearly (Save 20%)</option>
                        </select>
                    </div>
                    <div class="plan-pick-grid">
                        <?php foreach ($planCatalog as $tk => $pm): ?>
                            <div class="plan-pick">
                                <input type="radio" name="plan_tier" id="obPlan_<?= h($tk) ?>" value="<?= h($tk) ?>" <?= $currTier === $tk ? 'checked' : '' ?>>
                                <label for="obPlan_<?= h($tk) ?>">
                                    <span class="fw-bold small text-dark"><?= h($pm['label']) ?></span>
                                    <span class="text-primary fw-bold" style="font-size:0.78rem;"><?= formatINR($pm['monthly_price']) ?>/mo</span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="btn-ob-primary w-100 d-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-globe2"></i>
                    <span>Create Subdomain &amp; Proceed to Payment</span>
                    <i class="bi bi-arrow-right"></i>
                </button>
            </form>
        </div>
    </div>

    <script>
        const sameCheck = document.getElementById('sameAddressCheck');
        const sellerAddr = document.getElementById('sellerAddress');
        const regAddr = document.getElementById('regBusinessAddress');
        sameCheck?.addEventListener('change', () => {
            if (sameCheck.checked && sellerAddr && regAddr) {
                regAddr.value = sellerAddr.value;
            }
        });
    </script>
</body>
</html>
