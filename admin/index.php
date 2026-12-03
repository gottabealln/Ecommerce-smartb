<?php
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/upload_helper.php';
require_once dirname(__DIR__) . '/includes/theme_helper.php';

$pdo = getDB();

// Require Seller Login
if (empty($_SESSION['vendor_id'])) {
    header('Location: ../login.php');
    exit;
}

$activeVendorId = (int)$_SESSION['vendor_id'];
$stmt = $pdo->prepare('SELECT * FROM vendors WHERE id = ? LIMIT 1');
$stmt->execute([$activeVendorId]);
$vendor = $stmt->fetch();

if (!$vendor) {
    unset($_SESSION['vendor_id']);
    header('Location: ../login.php');
    exit;
}

$tab = $_GET['tab'] ?? 'store';
if (!in_array($tab, ['store', 'products'], true)) {
    $tab = 'store';
}

function setFlash(string $type, string $msg): void {
    $_SESSION['admin_flash'] = ['type' => $type, 'msg' => $msg];
}

function redirectAdmin(string $tab, int $vendorId): void {
    header('Location: index.php?tab=' . urlencode($tab) . '&vendor_id=' . $vendorId);
    exit;
}

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $vendor) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        setFlash('danger', 'Session expired. Please try again.');
        redirectAdmin($tab, $activeVendorId);
    }

    $action = $_POST['action'] ?? '';

    // 1. UPDATE BUSINESS PROFILE & PHOTOS
    if ($action === 'update_store') {
        $name          = trim($_POST['name'] ?? '');
        $businessType  = trim($_POST['business_type'] ?? 'Online Store') ?: 'Online Store';
        $subdomain     = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim($_POST['subdomain'] ?? '')));
        $tagline       = trim($_POST['tagline'] ?? '');
        $bio           = trim($_POST['bio'] ?? '');
        $location      = trim($_POST['location'] ?? '');
        $address       = trim($_POST['address'] ?? '');
        $responseTime  = trim($_POST['response_time'] ?? '');
        $businessHours = trim($_POST['business_hours'] ?? '');
        $shippingNote  = trim($_POST['shipping_note'] ?? '');
        $returnPolicy  = trim($_POST['return_policy'] ?? '');
        $contactEmail  = trim($_POST['contact_email'] ?? '');
        $phone         = trim($_POST['phone'] ?? '');
        $whatsapp      = trim($_POST['whatsapp'] ?? '');
        $instagram     = trim($_POST['instagram'] ?? '');
        $themePrimary  = sanitizeHexColor($_POST['theme_primary'] ?? $vendor['theme_primary'] ?? '#003B95', '#003B95');
        $themeAccent   = sanitizeHexColor($_POST['theme_accent'] ?? $vendor['theme_accent'] ?? '#FF7A00', '#FF7A00');

        if ($name === '' || $subdomain === '') {
            setFlash('danger', 'Business name and subdomain are required.');
            redirectAdmin('store', $activeVendorId);
        }

        $logoPath   = $vendor['logo_path'];
        $bannerPath = $vendor['banner_path'];
        $uploadErr  = null;

        if (!empty($_POST['remove_logo'])) {
            deleteLocalUpload($logoPath);
            $logoPath = null;
        } elseif (!empty($_FILES['logo_file']['name'])) {
            $newLogo = handleImageUpload($_FILES['logo_file'], 'store', $uploadErr);
            if ($uploadErr) {
                setFlash('danger', 'Business logo error: ' . $uploadErr);
                redirectAdmin('store', $activeVendorId);
            }
            if ($newLogo) {
                deleteLocalUpload($logoPath);
                $logoPath = $newLogo;
            }
        }

        if (!empty($_POST['remove_banner'])) {
            deleteLocalUpload($bannerPath);
            $bannerPath = null;
        } elseif (!empty($_FILES['banner_file']['name'])) {
            $newBanner = handleImageUpload($_FILES['banner_file'], 'store', $uploadErr);
            if ($uploadErr) {
                setFlash('danger', 'Cover photo error: ' . $uploadErr);
                redirectAdmin('store', $activeVendorId);
            }
            if ($newBanner) {
                deleteLocalUpload($bannerPath);
                $bannerPath = $newBanner;
            }
        }

        try {
            $stmt = $pdo->prepare('
                UPDATE vendors SET
                    subdomain = :subdomain,
                    name = :name,
                    business_type = :business_type,
                    tagline = :tagline,
                    bio = :bio,
                    logo_path = :logo_path,
                    banner_path = :banner_path,
                    logo_initials = :logo_initials,
                    theme_primary = :theme_primary,
                    theme_accent = :theme_accent,
                    location = :location,
                    address = :address,
                    response_time = :response_time,
                    business_hours = :business_hours,
                    shipping_note = :shipping_note,
                    return_policy = :return_policy,
                    contact_email = :contact_email,
                    phone = :phone,
                    whatsapp = :whatsapp,
                    instagram = :instagram
                WHERE id = :id
            ');
            $stmt->execute([
                ':subdomain'      => $subdomain,
                ':name'           => $name,
                ':business_type'  => $businessType,
                ':tagline'        => $tagline,
                ':bio'            => $bio,
                ':logo_path'      => $logoPath,
                ':banner_path'    => $bannerPath,
                ':logo_initials'  => makeInitials($name),
                ':theme_primary'  => $themePrimary,
                ':theme_accent'   => $themeAccent,
                ':location'       => $location,
                ':address'        => $address,
                ':response_time'  => $responseTime,
                ':business_hours' => $businessHours,
                ':shipping_note'  => $shippingNote,
                ':return_policy'  => $returnPolicy,
                ':contact_email'  => $contactEmail,
                ':phone'          => $phone,
                ':whatsapp'       => $whatsapp,
                ':instagram'      => $instagram,
                ':id'             => $activeVendorId,
            ]);
            setFlash('success', 'Saved! Your storefront now shows your updated business details & photos.');
        } catch (PDOException $e) {
            setFlash('danger', 'Could not save changes (that subdomain might already be taken).');
        }
        redirectAdmin('store', $activeVendorId);
    }

    // 2. SAVE PRODUCT (CREATE OR UPDATE)
    if ($action === 'save_product') {
        $productId     = (int)($_POST['product_id'] ?? 0);
        $name          = trim($_POST['name'] ?? '');
        $category      = trim($_POST['category'] ?? 'General') ?: 'General';
        $realPrice     = (float)($_POST['real_price'] ?? 0);
        $offerInput    = trim($_POST['offer_price'] ?? '');
        $offerPrice    = $offerInput !== '' ? (float)$offerInput : null;

        // Dynamic Real Price (MRP) vs Offer Price mapping
        if ($offerPrice !== null && $offerPrice > 0 && $offerPrice < $realPrice) {
            $price         = $offerPrice;
            $originalPrice = $realPrice;
        } else {
            $price         = $realPrice;
            $originalPrice = null;
        }

        $stock         = max(0, (int)($_POST['stock'] ?? 10));
        $badge         = trim($_POST['badge'] ?? '') ?: null;
        $badgeType     = $badge ? ($_POST['badge_type'] ?? 'accent') : null;
        $description   = trim($_POST['description'] ?? '');
        $imageUrlInput = trim($_POST['image_url'] ?? '');

        if (!in_array($badgeType, ['dark', 'accent', 'sale', null], true)) {
            $badgeType = 'accent';
        }

        if ($name === '' || $price < 0) {
            setFlash('danger', 'Please enter a product name and valid price.');
            redirectAdmin('products', $activeVendorId);
        }

        if ($productId > 0) {
            // Update existing
            $existingStmt = $pdo->prepare('SELECT * FROM products WHERE id = ? AND vendor_id = ? LIMIT 1');
            $existingStmt->execute([$productId, $activeVendorId]);
            $existing = $existingStmt->fetch();
            if (!$existing) {
                setFlash('danger', 'Product not found.');
                redirectAdmin('products', $activeVendorId);
            }

            $imagePath = $existing['image_path'];
            if ($imageUrlInput !== '' && $imageUrlInput !== $existing['image_path']) {
                deleteLocalUpload($existing['image_path']);
                $imagePath = $imageUrlInput;
            }

            $uploadErr = null;
            if (!empty($_FILES['image_file']['name'])) {
                $uploaded = handleImageUpload($_FILES['image_file'], 'products', $uploadErr);
                if ($uploadErr) {
                    setFlash('danger', 'Photo upload error: ' . $uploadErr);
                    redirectAdmin('products', $activeVendorId);
                }
                if ($uploaded) {
                    deleteLocalUpload($existing['image_path']);
                    $imagePath = $uploaded;
                }
            }

            $stmt = $pdo->prepare('
                UPDATE products SET
                    name = :name,
                    category = :category,
                    price = :price,
                    original_price = :original_price,
                    stock = :stock,
                    badge = :badge,
                    badge_type = :badge_type,
                    image_path = :image_path,
                    description = :description
                WHERE id = :id AND vendor_id = :vendor_id
            ');
            $stmt->execute([
                ':name'           => $name,
                ':category'       => $category,
                ':price'          => $price,
                ':original_price' => $originalPrice,
                ':stock'          => $stock,
                ':badge'          => $badge,
                ':badge_type'     => $badgeType,
                ':image_path'     => $imagePath,
                ':description'    => $description,
                ':id'             => $productId,
                ':vendor_id'      => $activeVendorId,
            ]);
            $savedProductId = $productId;
            setFlash('success', 'Updated "' . $name . '"!');
        } else {
            // Insert new
            $imagePath = $imageUrlInput;
            $uploadErr = null;
            if (!empty($_FILES['image_file']['name'])) {
                $uploaded = handleImageUpload($_FILES['image_file'], 'products', $uploadErr);
                if ($uploadErr) {
                    setFlash('danger', 'Photo upload error: ' . $uploadErr);
                    redirectAdmin('products', $activeVendorId);
                }
                if ($uploaded) {
                    $imagePath = $uploaded;
                }
            }

            $stmt = $pdo->prepare('
                INSERT INTO products (
                    vendor_id, name, category, price, original_price, stock,
                    badge, badge_type, image_path, description, is_active
                ) VALUES (
                    :vendor_id, :name, :category, :price, :original_price, :stock,
                    :badge, :badge_type, :image_path, :description, 1
                )
            ');
            $stmt->execute([
                ':vendor_id'      => $activeVendorId,
                ':name'           => $name,
                ':category'       => $category,
                ':price'          => $price,
                ':original_price' => $originalPrice,
                ':stock'          => $stock,
                ':badge'          => $badge,
                ':badge_type'     => $badgeType,
                ':image_path'     => $imagePath,
                ':description'    => $description,
            ]);
            $savedProductId = (int)$pdo->lastInsertId();
            setFlash('success', 'Added "' . $name . '" to your live store!');
        }

        // Handle extra gallery images (multiple) & optional product video
        if (!empty($savedProductId)) {
            $mediaIns = $pdo->prepare('INSERT INTO product_media (product_id, media_type, media_path, sort_order) VALUES (?, ?, ?, ?)');

            if (!empty($_FILES['gallery_files']['name'][0])) {
                $gErrors = [];
                $galleryPaths = handleMultiImageUploads($_FILES['gallery_files'], 'products', $gErrors);
                foreach ($galleryPaths as $idx => $gPath) {
                    $mediaIns->execute([$savedProductId, 'image', $gPath, $idx + 1]);
                }
            }

            $videoUrlInput = trim($_POST['video_url'] ?? '');
            if (!empty($_FILES['video_file']['name'])) {
                $vErr = null;
                $vPath = handleVideoUpload($_FILES['video_file'], 'videos', $vErr);
                if ($vPath) {
                    $mediaIns->execute([$savedProductId, 'video', $vPath, 99]);
                }
            } elseif ($videoUrlInput !== '') {
                $mediaIns->execute([$savedProductId, 'video', $videoUrlInput, 99]);
            }
        }

        redirectAdmin('products', $activeVendorId);
    }

    // 3. DELETE PRODUCT
    if ($action === 'delete_product') {
        $productId = (int)($_POST['product_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT image_path, name FROM products WHERE id = ? AND vendor_id = ? LIMIT 1');
        $stmt->execute([$productId, $activeVendorId]);
        $row = $stmt->fetch();

        if ($row) {
            deleteLocalUpload($row['image_path']);
            $del = $pdo->prepare('DELETE FROM products WHERE id = ? AND vendor_id = ?');
            $del->execute([$productId, $activeVendorId]);
            setFlash('success', 'Removed "' . $row['name'] . '" from your store.');
        }
        redirectAdmin('products', $activeVendorId);
    }
}

// Fetch products & categories
$products = [];
$existingCategories = ['Workspace', 'Audio', 'Lighting', 'Accessories', 'Apparel', 'Home', 'Tech'];
$productCategories = ['All'];

if ($vendor) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE vendor_id = ? ORDER BY id DESC');
    $stmt->execute([$activeVendorId]);
    $products = $stmt->fetchAll();

    foreach ($products as $p) {
        if (!in_array($p['category'], $existingCategories, true)) {
            $existingCategories[] = $p['category'];
        }
        if (!in_array($p['category'], $productCategories, true)) {
            $productCategories[] = $p['category'];
        }
    }
}

$flash     = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);
$token     = csrf_token();
$currLogo  = assetUrl($vendor['logo_path'] ?? null, '../');
$currCover = assetUrl($vendor['banner_path'] ?? null, '../');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Store Studio — <?= h($vendor['name'] ?? 'SmartB') ?></title>
    <link rel="manifest" href="../manifest.php">
    <meta name="theme-color" content="#003B95">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="apple-touch-icon" href="../assets/icons/icon-192.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/admin.css" rel="stylesheet">
</head>
<body>

    <!-- Modern Top Studio Bar (Replaces Traditional Sidebar) -->
    <header class="studio-topbar py-3">
        <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3">
            <!-- Brand & Store Pill -->
            <div class="d-flex align-items-center gap-2">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle text-white"
                      style="width:38px;height:38px;background:linear-gradient(135deg,#7A5CFF,#5B63FF);box-shadow:0 6px 16px rgba(91,99,255,0.28);">
                    <i class="bi bi-magic"></i>
                </span>
                <div class="lh-sm">
                    <div class="fw-bold">Store Studio</div>
                    <div class="small text-muted" style="font-size:0.75rem;"><?= h($vendor['subdomain'] ?? '') ?>.smartb.com</div>
                </div>
            </div>

            <!-- Center Pill Switcher -->
            <div class="studio-switcher">
                <a href="index.php?tab=store&vendor_id=<?= $activeVendorId ?>"
                   class="studio-tab-btn <?= $tab === 'store' ? 'active' : '' ?>">
                    <i class="bi bi-shop-window"></i>Business Profile
                </a>
                <a href="index.php?tab=products&vendor_id=<?= $activeVendorId ?>"
                   class="studio-tab-btn <?= $tab === 'products' ? 'active' : '' ?>">
                    <i class="bi bi-grid-fill"></i>Products
                    <span class="badge rounded-pill <?= $tab === 'products' ? 'bg-white text-dark' : 'bg-light text-dark' ?>"><?= count($products) ?></span>
                </a>
            </div>

            <!-- Right Quick Actions -->
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-gv-primary btn-sm" id="openAddProductBtn">
                    <i class="bi bi-plus-lg me-1"></i>Add Product
                </button>
                <a href="../index.php?store=<?= urlencode($vendor['subdomain'] ?? '') ?>"
                   target="_blank"
                   class="btn btn-gv-soft btn-sm">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Live Store
                </a>
                <button type="button" class="btn btn-gv-soft btn-sm d-none d-sm-inline-flex align-items-center gap-1" data-pwa-install title="Install Seller App">
                    <i class="bi bi-download"></i>Install App
                </button>
                <a href="../logout.php"
                   class="btn btn-gv-soft btn-sm text-danger"
                   title="Log out">
                    <i class="bi bi-box-arrow-right"></i>
                </a>
            </div>
        </div>
    </header>

    <main class="container py-4" style="max-width: 1120px;">
        <!-- Friendly Flash Toast/Banner -->
        <?php if ($flash): ?>
            <div class="alert alert-<?= h($flash['type']) ?> alert-dismissible fade show rounded-4 border-0 shadow-sm mb-4 d-flex align-items-center" role="alert">
                <i class="bi <?= $flash['type'] === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> fs-5 me-2"></i>
                <div><?= h($flash['msg']) ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if ($tab === 'store'): ?>
            <!-- VISUAL BUSINESS PROFILE EDITOR -->
            <form method="POST" enctype="multipart/form-data" id="storeEditorForm">
                <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                <input type="hidden" name="action" value="update_store">
                <input type="hidden" name="vendor_id" value="<?= $activeVendorId ?>">
                <input type="hidden" name="remove_logo" id="removeLogoFlag" value="">
                <input type="hidden" name="remove_banner" id="removeBannerFlag" value="">

                <!-- Hidden real file inputs triggered by clicking visual photos -->
                <input type="file" name="banner_file" id="bannerFileInput" class="d-none" accept="image/*">
                <input type="file" name="logo_file" id="logoFileInput" class="d-none" accept="image/*">

                <div class="studio-card overflow-hidden mb-4">
                    <!-- Clickable Cover Photo Banner -->
                    <div class="visual-cover-editor" id="coverDropzone" title="Click to change business cover photo">
                        <img id="bannerPreview"
                             src="<?= h($currCover ?: 'https://placehold.co/1200x400/5B63FF/FFFFFF?text=Click+to+Upload+Business+Cover+Photo') ?>"
                             alt="Business cover photo">
                        <div class="cover-edit-overlay">
                            <button type="button" class="btn btn-light btn-sm rounded-pill fw-semibold shadow-sm" id="changeBannerBtn">
                                <i class="bi bi-camera-fill me-1 text-primary"></i>Change Cover Photo
                            </button>
                            <?php if ($currCover): ?>
                                <button type="button" class="btn btn-dark btn-sm rounded-pill opacity-75" id="removeBannerBtn" title="Remove cover photo">
                                    <i class="bi bi-trash"></i>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Overlapping Visual Header -->
                    <div class="p-4 pt-3">
                        <div class="d-flex flex-column flex-md-row align-items-start gap-3 gap-md-4 mb-4">
                            <!-- Clickable Business Logo -->
                            <div class="visual-logo-editor" id="logoDropzone" title="Click to change business logo">
                                <img id="logoPreview"
                                     src="<?= h($currLogo ?: 'https://placehold.co/200x200/5B63FF/FFFFFF?text=' . urlencode($vendor['logo_initials'])) ?>"
                                     alt="Business logo">
                                <div class="logo-camera-badge">
                                    <i class="bi bi-camera-fill fs-5 mb-1"></i>
                                    <span>Change Logo</span>
                                </div>
                            </div>

                            <div class="flex-grow-1 w-100">
                                <div class="small text-muted mb-1">
                                    <i class="bi bi-pencil-fill me-1" style="color:var(--gv-blue);"></i>Click your name or photos above to edit directly
                                </div>
                                <input type="text" name="name" class="form-control inline-title-input mb-2" required
                                       value="<?= h($vendor['name']) ?>" placeholder="Your Business Name">
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <input type="text" name="tagline" class="form-control form-control-sm"
                                               value="<?= h($vendor['tagline']) ?>" placeholder="Short tagline (e.g. Handmade home decor & gifts)">
                                    </div>
                                    <div class="col-md-6">
                                        <input type="text" name="business_type" class="form-control form-control-sm"
                                               value="<?= h($vendor['business_type'] ?? '') ?>" placeholder="Business category (e.g. Lifestyle Store)">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Clean 2-Column Grouped Sections -->
                        <div class="row g-4">
                            <!-- About & Address -->
                            <div class="col-lg-7">
                                <div class="mb-3">
                                    <label class="studio-label"><i class="bi bi-card-text"></i>About Your Business</label>
                                    <textarea name="bio" rows="4" class="form-control" placeholder="Tell shoppers what makes your business special..."><?= h($vendor['bio']) ?></textarea>
                                </div>

                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="studio-label"><i class="bi bi-geo-alt-fill"></i>Full Business Address</label>
                                        <input type="text" name="address" class="form-control" value="<?= h($vendor['address'] ?? '') ?>" placeholder="Shop no., street, area, city">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="studio-label"><i class="bi bi-pin-map-fill"></i>City / Short Location</label>
                                        <input type="text" name="location" class="form-control" value="<?= h($vendor['location']) ?>" placeholder="e.g. Bengaluru, India">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="studio-label"><i class="bi bi-clock-fill"></i>Business Hours</label>
                                        <input type="text" name="business_hours" class="form-control" value="<?= h($vendor['business_hours'] ?? '') ?>" placeholder="Mon - Sat, 10 AM - 8 PM">
                                    </div>
                                </div>
                            </div>

                            <!-- Contact, Subdomain & Policies -->
                            <div class="col-lg-5">
                                <div class="p-3 rounded-4" style="background:var(--gv-bg);border:1px solid var(--gv-border);">
                                    <div class="fw-bold small mb-3">Contact, Subdomain &amp; Policies</div>

                                    <div class="mb-3">
                                        <label class="studio-label"><i class="bi bi-palette-fill"></i>Store Theme Colors (Auto-Matched to Logo)</label>
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <label class="d-flex align-items-center gap-2 bg-white border rounded-3 px-2 py-1 small fw-semibold mb-0" style="cursor:pointer;">
                                                <input type="color" name="theme_primary" id="themePrimaryInput" value="<?= h($vendor['theme_primary'] ?? '#003B95') ?>" class="border-0 p-0 bg-transparent" style="width:26px;height:26px;cursor:pointer;">
                                                <span>Primary</span>
                                            </label>
                                            <label class="d-flex align-items-center gap-2 bg-white border rounded-3 px-2 py-1 small fw-semibold mb-0" style="cursor:pointer;">
                                                <input type="color" name="theme_accent" id="themeAccentInput" value="<?= h($vendor['theme_accent'] ?? '#FF7A00') ?>" class="border-0 p-0 bg-transparent" style="width:26px;height:26px;cursor:pointer;">
                                                <span>Accent</span>
                                            </label>
                                            <button type="button" id="extractLogoColorsBtn" class="btn btn-sm btn-outline-primary rounded-pill px-3" title="Detect colors from your logo">
                                                <i class="bi bi-eyedropper me-1"></i>Match Logo
                                            </button>
                                        </div>
                                        <div id="themeExtractHint" class="text-muted mt-1" style="font-size:0.72rem;">Uploading a logo automatically updates your storefront colors!</div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="studio-label"><i class="bi bi-globe2"></i>Store Subdomain</label>
                                        <div class="input-group input-group-sm">
                                            <input type="text" name="subdomain" class="form-control" required value="<?= h($vendor['subdomain']) ?>">
                                            <span class="input-group-text bg-white text-muted">.smartb.com</span>
                                        </div>
                                    </div>

                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="studio-label"><i class="bi bi-telephone-fill"></i>Phone</label>
                                            <input type="text" name="phone" class="form-control form-control-sm" value="<?= h($vendor['phone']) ?>">
                                        </div>
                                        <div class="col-6">
                                            <label class="studio-label"><i class="bi bi-whatsapp"></i>WhatsApp</label>
                                            <input type="text" name="whatsapp" class="form-control form-control-sm" value="<?= h($vendor['whatsapp'] ?? '') ?>">
                                        </div>
                                        <div class="col-6">
                                            <label class="studio-label"><i class="bi bi-envelope-fill"></i>Email</label>
                                            <input type="email" name="contact_email" class="form-control form-control-sm" value="<?= h($vendor['contact_email']) ?>">
                                        </div>
                                        <div class="col-6">
                                            <label class="studio-label"><i class="bi bi-instagram"></i>Instagram</label>
                                            <input type="text" name="instagram" class="form-control form-control-sm" value="<?= h($vendor['instagram'] ?? '') ?>" placeholder="@yourhandle">
                                        </div>
                                    </div>

                                    <div class="mb-2">
                                        <label class="studio-label"><i class="bi bi-truck"></i>Shipping Note</label>
                                        <input type="text" name="shipping_note" class="form-control form-control-sm" value="<?= h($vendor['shipping_note']) ?>">
                                    </div>
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <label class="studio-label"><i class="bi bi-arrow-repeat"></i>Returns</label>
                                            <input type="text" name="return_policy" class="form-control form-control-sm" value="<?= h($vendor['return_policy']) ?>">
                                        </div>
                                        <div class="col-6">
                                            <label class="studio-label"><i class="bi bi-lightning-charge-fill"></i>Response</label>
                                            <input type="text" name="response_time" class="form-control form-control-sm" value="<?= h($vendor['response_time']) ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 pt-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span class="small text-muted">Tip: Every edit updates your live storefront instantly after saving.</span>
                            <button type="submit" class="btn btn-gv-primary px-4">
                                <i class="bi bi-check2-circle me-1"></i>Save Business Profile
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Floating Save Pill Dock (appears automatically when anything is modified) -->
                <div class="save-dock" id="saveDock">
                    <span class="small fw-medium"><i class="bi bi-dot text-warning fs-4 align-middle"></i>You have unsaved changes</span>
                    <button type="submit" class="btn btn-gv-primary btn-sm px-3">Save Now</button>
                </div>
            </form>

        <?php else: ?>
            <!-- VISUAL PRODUCTS STUDIO -->
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
                <div>
                    <h2 class="h4 fw-bold mb-1">Your <span style="color:var(--gv-blue);">Products</span></h2>
                    <p class="text-muted small mb-0">Click any product card to edit its photo, price, or description in a slide-over drawer.</p>
                </div>

                <!-- Search Products -->
                <div class="position-relative" style="min-width: 260px;">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input type="search" id="adminProductSearch" class="form-control rounded-pill ps-5 bg-white" placeholder="Find a product...">
                </div>
            </div>

            <!-- Category Filter Chips -->
            <?php if (count($productCategories) > 1): ?>
                <div class="d-flex flex-wrap gap-2 mb-4">
                    <?php foreach ($productCategories as $idx => $cat): ?>
                        <button type="button" class="filter-chip <?= $idx === 0 ? 'active' : '' ?>" data-cat="<?= h($cat) ?>">
                            <?= h($cat) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Visual Product Cards Grid -->
            <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 g-4" id="studioProductGrid">
                <!-- Big Friendly "+ Add New Product" Card -->
                <div class="col">
                    <div class="add-product-tile" id="addProductTile">
                        <span class="plus-circle"><i class="bi bi-plus-lg"></i></span>
                        <div class="fw-bold mb-1">Add New Product</div>
                        <div class="small text-muted">Upload a photo, set a price &amp; publish instantly</div>
                    </div>
                </div>

                <?php foreach ($products as $p): ?>
                    <?php
                    $thumb = assetUrl($p['image_path'], '../') ?: 'https://placehold.co/600x450/F5F4FF/5B63FF?text=No+Photo';
                    $payload = [
                        'id'             => (int)$p['id'],
                        'name'           => $p['name'],
                        'category'       => $p['category'],
                        'price'          => $p['price'],
                        'original_price' => $p['original_price'],
                        'stock'          => (int)$p['stock'],
                        'badge'          => $p['badge'] ?? '',
                        'badge_type'     => $p['badge_type'] ?? 'accent',
                        'image_path'     => $p['image_path'] ?? '',
                        'preview_url'    => $thumb,
                        'description'    => $p['description'] ?? '',
                    ];
                    ?>
                    <div class="col admin-prod-col"
                         data-cat="<?= h($p['category']) ?>"
                         data-name="<?= h(strtolower($p['name'])) ?>">
                        <article class="studio-product-card">
                            <div class="studio-product-img">
                                <img src="<?= h($thumb) ?>" alt="<?= h($p['name']) ?>" loading="lazy">
                                <?php if (!empty($p['badge'])): ?>
                                    <span class="badge rounded-pill position-absolute top-0 start-0 m-2"
                                          style="background:var(--gv-indigo);"><?= h($p['badge']) ?></span>
                                <?php endif; ?>
                                <span class="badge rounded-pill position-absolute bottom-0 end-0 m-2 <?= (int)$p['stock'] <= 5 ? 'text-bg-warning' : 'bg-white text-dark shadow-sm' ?>">
                                    <?= (int)$p['stock'] ?> in stock
                                </span>
                            </div>

                            <div class="px-1 d-flex flex-column flex-grow-1">
                                <div class="small text-muted mb-1"><?= h($p['category']) ?></div>
                                <div class="fw-semibold mb-1"><?= h($p['name']) ?></div>
                                <div class="d-flex flex-wrap align-items-baseline gap-2 mb-3">
                                    <span class="studio-price"><?= formatINR((float)$p['price']) ?></span>
                                    <?php if ($p['original_price'] !== null && (float)$p['original_price'] > (float)$p['price']): ?>
                                        <?php $discPct = (int)round((((float)$p['original_price'] - (float)$p['price']) / (float)$p['original_price']) * 100); ?>
                                        <small class="text-muted text-decoration-line-through"><?= formatINR((float)$p['original_price']) ?></small>
                                        <span class="badge rounded-pill" style="background:#FFF0E0;color:#D95800;font-size:0.68rem;"><?= $discPct ?>% OFF</span>
                                    <?php endif; ?>
                                </div>

                                <div class="mt-auto d-flex gap-2">
                                    <button type="button"
                                            class="btn btn-gv-soft btn-sm flex-grow-1 edit-product-trigger"
                                            data-product='<?= h(json_encode($payload)) ?>'>
                                        <i class="bi bi-pencil-square me-1 text-primary"></i>Edit
                                    </button>
                                    <form method="POST" onsubmit="return confirm('Remove this product from your store?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                                        <input type="hidden" name="action" value="delete_product">
                                        <input type="hidden" name="vendor_id" value="<?= $activeVendorId ?>">
                                        <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-circle" style="width:34px;height:34px;" title="Delete">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <!-- Category Suggestions -->
    <datalist id="categoryList">
        <?php foreach ($existingCategories as $cat): ?>
            <option value="<?= h($cat) ?>">
        <?php endforeach; ?>
    </datalist>

    <!-- SLIDE-OVER PRODUCT EDITOR DRAWER (Add & Edit in One Smooth Place) -->
    <div class="offcanvas offcanvas-end studio-drawer" tabindex="-1" id="productDrawer" aria-labelledby="productDrawerTitle">
        <div class="offcanvas-header border-bottom">
            <h5 class="offcanvas-title fw-bold" id="productDrawerTitle">Add New Product</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body">
            <form method="POST" enctype="multipart/form-data" id="productDrawerForm">
                <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                <input type="hidden" name="action" value="save_product">
                <input type="hidden" name="vendor_id" value="<?= $activeVendorId ?>">
                <input type="hidden" name="product_id" id="drawerProductId" value="0">

                <!-- Drag & Drop Photo Picker -->
                <div class="mb-3">
                    <label class="studio-label"><i class="bi bi-image-fill"></i>Product Photo</label>
                    <div class="photo-dropzone" id="productDropzone">
                        <img id="drawerImgPreview" src="" alt="Preview" class="d-none mb-2">
                        <div id="drawerImgPlaceholder">
                            <i class="bi bi-cloud-arrow-up fs-2" style="color:var(--gv-blue);"></i>
                            <div class="fw-semibold small mt-1">Click or drop a photo here</div>
                            <div class="text-muted" style="font-size:0.74rem;">JPG, PNG, WebP up to 5 MB</div>
                        </div>
                        <input type="file" name="image_file" id="drawerImgInput" class="d-none" accept="image/*">
                    </div>
                    <input type="url" name="image_url" id="drawerImageUrl" class="form-control form-control-sm mt-2" placeholder="Or paste an image link (https://...)">
                </div>

                <div class="mb-3">
                    <label class="studio-label"><i class="bi bi-tag-fill"></i>Product Name *</label>
                    <input type="text" name="name" id="drawerName" class="form-control" required placeholder="e.g. Minimalist Desk Lamp">
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="studio-label"><i class="bi bi-folder-fill"></i>Category *</label>
                        <input type="text" name="category" id="drawerCategory" list="categoryList" class="form-control" required placeholder="Accessories">
                    </div>
                    <div class="col-6">
                        <label class="studio-label"><i class="bi bi-box-seam-fill"></i>Stock Qty</label>
                        <input type="number" min="0" name="stock" id="drawerStock" class="form-control" value="15">
                    </div>
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="studio-label"><i class="bi bi-currency-rupee"></i>Real Price / MRP (₹) *</label>
                        <input type="number" step="0.01" min="0" name="real_price" id="drawerRealPrice" class="form-control" required placeholder="1999">
                    </div>
                    <div class="col-6">
                        <label class="studio-label"><i class="bi bi-tag-fill"></i>Offer Price (₹)</label>
                        <input type="number" step="0.01" min="0" name="offer_price" id="drawerOfferPrice" class="form-control" placeholder="1499 (Optional)">
                    </div>
                </div>
                <div id="priceOfferPreview" class="small rounded-3 px-3 py-2 mb-3 d-none" style="background:#FFF6EC;border:1px dashed #FF7A00;color:#07193A;"></div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="studio-label"><i class="bi bi-stars"></i>Badge Label</label>
                        <input type="text" name="badge" id="drawerBadge" class="form-control" placeholder="New, Bestseller, -20%">
                    </div>
                    <div class="col-6">
                        <label class="studio-label"><i class="bi bi-palette-fill"></i>Badge Style</label>
                        <select name="badge_type" id="drawerBadgeType" class="form-select">
                            <option value="accent">Blue</option>
                            <option value="dark">Deep Indigo</option>
                            <option value="sale">Soft Pink</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="studio-label"><i class="bi bi-images"></i>Extra Gallery Photos (Multiple)</label>
                    <input type="file" name="gallery_files[]" class="form-control form-control-sm" accept="image/*" multiple>
                    <div class="form-text" style="font-size:0.74rem;">Select multiple photos to show in the product gallery.</div>
                </div>

                <div class="mb-3">
                    <label class="studio-label"><i class="bi bi-camera-video-fill"></i>Product Video (MP4/WebM or YouTube Link)</label>
                    <input type="file" name="video_file" class="form-control form-control-sm mb-2" accept="video/mp4,video/webm,video/ogg">
                    <input type="url" name="video_url" class="form-control form-control-sm" placeholder="Or paste a YouTube / MP4 video URL">
                </div>

                <div class="mb-4">
                    <label class="studio-label"><i class="bi bi-card-text"></i>Description</label>
                    <textarea name="description" id="drawerDescription" rows="3" class="form-control" placeholder="Tell buyers about materials, size, or what's included..."></textarea>
                </div>

                <button type="submit" class="btn btn-gv-primary w-100 py-2" id="drawerSubmitBtn">
                    <i class="bi bi-check2-circle me-1"></i>Publish Product
                </button>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/pwa-install.js" data-sw="../sw.js"></script>
    <script>
        // 1. Visual Business Profile Photo Pickers + Unsaved Changes Dock
        const storeForm = document.getElementById('storeEditorForm');
        const saveDock = document.getElementById('saveDock');
        const showSaveDock = () => saveDock && saveDock.classList.add('visible');

        if (storeForm) {
            storeForm.addEventListener('input', showSaveDock);
            storeForm.addEventListener('change', showSaveDock);
        }

        const bannerInput = document.getElementById('bannerFileInput');
        const bannerPreview = document.getElementById('bannerPreview');
        const logoInput = document.getElementById('logoFileInput');
        const logoPreview = document.getElementById('logoPreview');

        document.getElementById('changeBannerBtn')?.addEventListener('click', (e) => {
            e.stopPropagation();
            bannerInput?.click();
        });
        document.getElementById('coverDropzone')?.addEventListener('click', () => bannerInput?.click());
        document.getElementById('logoDropzone')?.addEventListener('click', () => logoInput?.click());

        document.getElementById('removeBannerBtn')?.addEventListener('click', (e) => {
            e.stopPropagation();
            document.getElementById('removeBannerFlag').value = '1';
            bannerPreview.src = 'https://placehold.co/1200x400/5B63FF/FFFFFF?text=Cover+Photo+Will+Be+Removed';
            showSaveDock();
        });

        function previewFile(input, imgEl, onDone) {
            input?.addEventListener('change', (e) => {
                const file = e.target.files[0];
                if (!file) return;
                const reader = new FileReader();
                reader.onload = (ev) => {
                    imgEl.src = ev.target.result;
                    if (onDone) onDone();
                };
                reader.readAsDataURL(file);
            });
        }

        // Automatic Dominant + Accent Color Extractor from Seller's Logo (HTML5 Canvas)
        function rgbToHex(r, g, b) {
            return '#' + [r, g, b].map((v) => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, '0')).join('').toUpperCase();
        }

        function rgbToHsl(r, g, b) {
            r /= 255; g /= 255; b /= 255;
            const max = Math.max(r, g, b), min = Math.min(r, g, b);
            let h = 0, s = 0, l = (max + min) / 2;
            if (max !== min) {
                const d = max - min;
                s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
                if (max === r) h = ((g - b) / d + (g < b ? 6 : 0)) / 6;
                else if (max === g) h = ((b - r) / d + 2) / 6;
                else h = ((r - g) / d + 4) / 6;
            }
            return [h * 360, s, l];
        }

        function extractColorsFromImage(imgEl) {
            const pInput = document.getElementById('themePrimaryInput');
            const aInput = document.getElementById('themeAccentInput');
            const hint   = document.getElementById('themeExtractHint');
            if (!imgEl || !pInput || !aInput) return;

            try {
                const canvas = document.createElement('canvas');
                const size = 64;
                canvas.width = size;
                canvas.height = size;
                const ctx = canvas.getContext('2d', { willReadFrequently: true });
                ctx.drawImage(imgEl, 0, 0, size, size);
                const data = ctx.getImageData(0, 0, size, size).data;

                // Bucket vibrant pixels (skip transparent, near-white, near-black)
                const buckets = new Map();
                for (let i = 0; i < data.length; i += 4) {
                    const r = data[i], g = data[i + 1], b = data[i + 2], a = data[i + 3];
                    if (a < 140) continue;
                    const [h, s, l] = rgbToHsl(r, g, b);
                    if (l > 0.90 || l < 0.08 || s < 0.16) continue;

                    const key = `${Math.round(r / 24) * 24},${Math.round(g / 24) * 24},${Math.round(b / 24) * 24}`;
                    const entry = buckets.get(key) || { r: 0, g: 0, b: 0, w: 0, h, s, l };
                    const weight = 1 + s * 2.2;
                    entry.r += r * weight;
                    entry.g += g * weight;
                    entry.b += b * weight;
                    entry.w += weight;
                    buckets.set(key, entry);
                }

                const sorted = Array.from(buckets.values())
                    .map((e) => {
                        const r = e.r / e.w, g = e.g / e.w, b = e.b / e.w;
                        const [h, s, l] = rgbToHsl(r, g, b);
                        return { r, g, b, h, s, l, w: e.w, hex: rgbToHex(r, g, b) };
                    })
                    .sort((a, b) => b.w - a.w);

                if (sorted.length === 0) return;

                const primary = sorted[0];
                // Pick the highest-weight color with a distinct hue (>= 35 deg apart) as Accent
                let accent = sorted.find((c) => {
                    const diff = Math.abs(c.h - primary.h);
                    return Math.min(diff, 360 - diff) >= 35;
                });

                if (!accent) {
                    // Derive a complementary vibrant accent if the logo is monochrome
                    accent = sorted[1] || {
                        hex: rgbToHex(
                            Math.min(255, primary.r * 0.7 + 75),
                            Math.min(255, primary.g * 0.7 + 45),
                            Math.min(255, primary.b * 0.7 + 20)
                        )
                    };
                }

                pInput.value = primary.hex;
                aInput.value = accent.hex;
                if (hint) {
                    hint.innerHTML = `<i class="bi bi-check-circle-fill text-success me-1"></i>Auto-matched from logo: <strong>${primary.hex}</strong> &amp; <strong>${accent.hex}</strong> — click Save to apply!`;
                }
                showSaveDock();
            } catch (err) {
                console.warn('Logo color extraction skipped:', err);
            }
        }

        previewFile(bannerInput, bannerPreview, () => {
            document.getElementById('removeBannerFlag').value = '';
            showSaveDock();
        });
        previewFile(logoInput, logoPreview, () => {
            document.getElementById('removeLogoFlag').value = '';
            const runExtract = () => extractColorsFromImage(logoPreview);
            if (logoPreview.complete && logoPreview.naturalWidth > 0) runExtract();
            else logoPreview.addEventListener('load', runExtract, { once: true });
            showSaveDock();
        });

        document.getElementById('extractLogoColorsBtn')?.addEventListener('click', () => {
            if (logoPreview && logoPreview.naturalWidth > 0) {
                extractColorsFromImage(logoPreview);
            }
        });

        // 2. Slide-Over Product Drawer (Add & Edit)
        const drawerEl = document.getElementById('productDrawer');
        const drawer = drawerEl ? new bootstrap.Offcanvas(drawerEl) : null;
        const drawerImgInput = document.getElementById('drawerImgInput');
        const drawerImgPreview = document.getElementById('drawerImgPreview');
        const drawerImgPlaceholder = document.getElementById('drawerImgPlaceholder');
        const dropzone = document.getElementById('productDropzone');

        function setDrawerPhoto(src) {
            if (src) {
                drawerImgPreview.src = src;
                drawerImgPreview.classList.remove('d-none');
                drawerImgPlaceholder.classList.add('d-none');
            } else {
                drawerImgPreview.src = '';
                drawerImgPreview.classList.add('d-none');
                drawerImgPlaceholder.classList.remove('d-none');
            }
        }

        dropzone?.addEventListener('click', () => drawerImgInput?.click());
        dropzone?.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropzone.classList.add('dragover');
        });
        dropzone?.addEventListener('dragleave', () => dropzone.classList.remove('dragover'));
        dropzone?.addEventListener('drop', (e) => {
            e.preventDefault();
            dropzone.classList.remove('dragover');
            if (e.dataTransfer.files.length) {
                drawerImgInput.files = e.dataTransfer.files;
                drawerImgInput.dispatchEvent(new Event('change'));
            }
        });

        previewFile(drawerImgInput, drawerImgPreview, () => {
            drawerImgPreview.classList.remove('d-none');
            drawerImgPlaceholder.classList.add('d-none');
        });

        const realPriceInput  = document.getElementById('drawerRealPrice');
        const offerPriceInput = document.getElementById('drawerOfferPrice');
        const pricePreviewEl  = document.getElementById('priceOfferPreview');

        function updatePricePreview() {
            const real = parseFloat(realPriceInput?.value || '');
            const offer = parseFloat(offerPriceInput?.value || '');
            if (!pricePreviewEl) return;
            if (!isNaN(real) && real > 0 && !isNaN(offer) && offer > 0 && offer < real) {
                const save = real - offer;
                const pct = Math.round((save / real) * 100);
                pricePreviewEl.innerHTML = `<strong>Storefront Preview:</strong> <span style="color:#003B95;font-weight:700;">₹${offer.toLocaleString('en-IN')}</span> <span class="text-muted text-decoration-line-through ms-1">₹${real.toLocaleString('en-IN')}</span> <span class="badge rounded-pill ms-1" style="background:#FF7A00;color:#fff;">${pct}% OFF · Save ₹${save.toLocaleString('en-IN')}</span>`;
                pricePreviewEl.classList.remove('d-none');
            } else {
                pricePreviewEl.classList.add('d-none');
            }
        }
        realPriceInput?.addEventListener('input', updatePricePreview);
        offerPriceInput?.addEventListener('input', updatePricePreview);

        function openAddDrawer() {
            document.getElementById('productDrawerTitle').textContent = 'Add New Product';
            document.getElementById('drawerSubmitBtn').innerHTML = '<i class="bi bi-plus-lg me-1"></i>Publish Product';
            document.getElementById('productDrawerForm').reset();
            document.getElementById('drawerProductId').value = '0';
            setDrawerPhoto('');
            updatePricePreview();
            drawer?.show();
        }

        document.getElementById('openAddProductBtn')?.addEventListener('click', openAddDrawer);
        document.getElementById('addProductTile')?.addEventListener('click', openAddDrawer);

        document.querySelectorAll('.edit-product-trigger').forEach((btn) => {
            btn.addEventListener('click', () => {
                const p = JSON.parse(btn.dataset.product);
                document.getElementById('productDrawerTitle').textContent = 'Edit Product';
                document.getElementById('drawerSubmitBtn').innerHTML = '<i class="bi bi-check2-circle me-1"></i>Save Product Changes';
                document.getElementById('drawerProductId').value = p.id;
                document.getElementById('drawerName').value = p.name;
                document.getElementById('drawerCategory').value = p.category;
                const hasOffer = p.original_price !== null && Number(p.original_price) > Number(p.price);
                realPriceInput.value = hasOffer ? p.original_price : p.price;
                offerPriceInput.value = hasOffer ? p.price : '';
                document.getElementById('drawerStock').value = p.stock;
                document.getElementById('drawerBadge').value = p.badge ?? '';
                document.getElementById('drawerBadgeType').value = p.badge_type || 'accent';
                document.getElementById('drawerImageUrl').value = /^https?:\/\//i.test(p.image_path) ? p.image_path : '';
                document.getElementById('drawerDescription').value = p.description ?? '';
                drawerImgInput.value = '';
                setDrawerPhoto(p.preview_url);
                updatePricePreview();
                drawer?.show();
            });
        });

        // 3. Products Grid Search & Category Filter
        let activeCat = 'All';
        let query = '';
        function filterAdminProducts() {
            document.querySelectorAll('.admin-prod-col').forEach((col) => {
                const matchCat = activeCat === 'All' || col.dataset.cat === activeCat;
                const matchQ = !query || col.dataset.name.includes(query);
                col.classList.toggle('d-none', !(matchCat && matchQ));
            });
        }
        document.querySelectorAll('.filter-chip').forEach((chip) => {
            chip.addEventListener('click', () => {
                document.querySelectorAll('.filter-chip').forEach((c) => c.classList.remove('active'));
                chip.classList.add('active');
                activeCat = chip.dataset.cat;
                filterAdminProducts();
            });
        });
        document.getElementById('adminProductSearch')?.addEventListener('input', (e) => {
            query = e.target.value.trim().toLowerCase();
            filterAdminProducts();
        });
    </script>
</body>
</html>
