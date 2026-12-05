<?php
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/upload_helper.php';
require_once dirname(__DIR__) . '/includes/theme_helper.php';
require_once dirname(__DIR__) . '/includes/plans.php';
require_once dirname(__DIR__) . '/includes/order_helper.php';
require_once dirname(__DIR__) . '/includes/webpush_helper.php';

$pdo = getDB();

$isAdminDemo = (($_GET['preview'] ?? '') === 'demo');
$activeVendorId = 0;
$vendor = null;

if ($isAdminDemo) {
    $ds = $_SESSION['demo_store'] ?? [];
    $demoName = trim((string)($ds['name'] ?? '')) ?: 'Aura Craft Bakery';
    $demoSlug = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim((string)($ds['subdomain'] ?? '')))) ?: 'auracraftbakery';
    $words = preg_split('/\s+/', $demoName) ?: ['SB'];
    $demoInitials = strtoupper(substr($words[0] ?? 'S', 0, 1) . substr($words[1] ?? ($words[0] ?? 'B'), 0, 1));
    $vendor = [
        'id'             => 0,
        'subdomain'      => $demoSlug,
        'name'           => $demoName,
        'logo_initials'  => $demoInitials,
        'business_type'  => trim((string)($ds['business_type'] ?? '')) ?: 'Artisan Bakery & Cafe',
        'tagline'        => trim((string)($ds['tagline'] ?? '')) ?: 'Freshly baked sourdough, pastries & seasonal gift boxes.',
        'bio'            => trim((string)($ds['bio'] ?? '')) ?: 'Small-batch artisan bakery crafting slow-fermented loaves, flaky croissants, and celebration cakes every morning.',
        'location'       => trim((string)($ds['location'] ?? '')) ?: 'Indiranagar, Bengaluru',
        'address'        => '100 Feet Road, HAL 2nd Stage, Indiranagar, Bengaluru, Karnataka 560038',
        'response_time'  => 'Replies in ~10 mins',
        'business_hours' => 'Daily · 8:00 AM – 9:00 PM',
        'shipping_note'  => 'Same-day local delivery & pan-India express shipping on dry bakes',
        'return_policy'  => '100% freshness guarantee with instant replacement',
        'contact_email'  => 'hello@' . $demoSlug . '.smartb.in',
        'phone'          => '+91 98450 12345',
        'whatsapp'       => '919845012345',
        'instagram'      => '@' . $demoSlug,
        'theme_primary'  => $ds['theme_primary'] ?? '#003B95',
        'theme_accent'   => $ds['theme_accent'] ?? '#FF7A00',
        'logo_path'      => $ds['logo_path'] ?? '',
        'banner_path'    => $ds['banner_path'] ?? 'https://images.unsplash.com/photo-1509440159596-0249088772ff?auto=format&fit=crop&w=1400&q=80',
        'plan_tier'      => 'pro',
        'can_analytics'  => 1,
        'can_video'      => 1,
        'rating'         => 4.9,
        'reviews_count'  => 148,
        'layout_order'   => 'products,offers_banner,highlights,policies,reviews',
    ];
} else {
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
}

$tab = $_GET['tab'] ?? 'store';
if (!in_array($tab, ['store', 'products', 'categories', 'orders', 'payments', 'analytics', 'notifications', 'support'], true)) {
    $tab = 'store';
}

$adminDemoParam   = $isAdminDemo ? '&preview=demo' : '';
$planCatalog      = getPlanCatalog($pdo);
$vendorTier       = isset($planCatalog[$vendor['plan_tier'] ?? 'starter']) ? $vendor['plan_tier'] : 'starter';
$vendorPlan       = $planCatalog[$vendorTier];
$canAnalytics     = !empty($vendor['can_analytics']) || ($vendorTier !== 'starter');
$showAnalyticsTab = ($vendorTier !== 'starter') || !empty($vendor['can_analytics']);

function setFlash(string $type, string $msg): void {
    $_SESSION['admin_flash'] = ['type' => $type, 'msg' => $msg];
}

function redirectAdmin(string $tab, int $vendorId, bool $isDemo = false): void {
    $url = 'index.php?tab=' . urlencode($tab) . '&vendor_id=' . $vendorId . ($isDemo ? '&preview=demo' : '');
    header('Location: ' . $url);
    exit;
}

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $vendor) {
    if ($isAdminDemo) {
        if (($_POST['action'] ?? '') === 'mark_order_opened') {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true, 'demo' => true]);
            exit;
        }
        setFlash('warning', 'Demo Preview Mode — publish your store live to save changes, manage real orders, and upload files.');
        redirectAdmin($tab, 0, true);
    }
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

        $allowedBlocks = ['products', 'offers_banner', 'highlights', 'policies', 'reviews'];
        $rawOrder      = array_filter(array_map('trim', explode(',', (string)($_POST['layout_order'] ?? ''))));
        $cleanOrder    = array_values(array_unique(array_intersect($rawOrder, $allowedBlocks)));
        foreach ($allowedBlocks as $blk) {
            if (!in_array($blk, $cleanOrder, true)) {
                $cleanOrder[] = $blk;
            }
        }
        $layoutOrder = implode(',', $cleanOrder);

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
                    layout_order = :layout_order,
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
                ':layout_order'   => $layoutOrder,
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
            logSellerActivity($pdo, $activeVendorId, 'store_update', 'Updated business profile & branding', 'Store: ' . $name . ' (' . $subdomain . '.smartb.in)');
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

        // Check existing categories & previous stock before saving for automatic alerts
        $catChkStmt = $pdo->prepare('SELECT DISTINCT LOWER(category) FROM products WHERE vendor_id = ?');
        $catChkStmt->execute([$activeVendorId]);
        $existingStoreCats = $catChkStmt->fetchAll(PDO::FETCH_COLUMN);
        $isNewCategory     = !in_array(strtolower($category), $existingStoreCats, true);
        $prevStock         = null;
        if ($productId > 0) {
            $psStmt = $pdo->prepare('SELECT stock FROM products WHERE id = ? AND vendor_id = ? LIMIT 1');
            $psStmt->execute([$productId, $activeVendorId]);
            $psRow = $psStmt->fetch();
            if ($psRow) $prevStock = (int)$psRow['stock'];
        }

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

        // Parse flexible Product Options / Variants (Size, Color, Weight, Material, Storage, etc.)
        $parsedOptions = [];
        $optNames  = $_POST['option_names'] ?? [];
        $optValues = $_POST['option_values'] ?? [];
        if (is_array($optNames) && is_array($optValues)) {
            foreach ($optNames as $idx => $rawOptName) {
                $oName = trim((string)$rawOptName);
                $oValsRaw = trim((string)($optValues[$idx] ?? ''));
                if ($oName === '' || $oValsRaw === '') {
                    continue;
                }
                $vals = array_values(array_filter(array_map('trim', explode(',', $oValsRaw)), fn($v) => $v !== ''));
                if (!empty($vals)) {
                    $parsedOptions[] = ['name' => $oName, 'values' => $vals];
                }
            }
        }
        $optionsJson = !empty($parsedOptions) ? json_encode($parsedOptions, JSON_UNESCAPED_SLASHES) : null;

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
                    description = :description,
                    options_json = :options_json,
                    is_featured = :is_featured,
                    is_new_arrival = :is_new_arrival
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
                ':options_json'   => $optionsJson,
                ':is_featured'    => !empty($_POST['is_featured']) ? 1 : 0,
                ':is_new_arrival' => !empty($_POST['is_new_arrival']) ? 1 : 0,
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
                    badge, badge_type, image_path, description, options_json, is_active, is_featured, is_new_arrival
                ) VALUES (
                    :vendor_id, :name, :category, :price, :original_price, :stock,
                    :badge, :badge_type, :image_path, :description, :options_json, 1, :is_featured, :is_new_arrival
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
                ':options_json'   => $optionsJson,
                ':is_featured'    => !empty($_POST['is_featured']) ? 1 : 0,
                ':is_new_arrival' => !empty($_POST['is_new_arrival']) ? 1 : 0,
            ]);
            $savedProductId = (int)$pdo->lastInsertId();
            setFlash('success', 'Added "' . $name . '" to your live store!');
        }

        // Handle multiple gallery images (files + URLs), multiple videos (files + URLs), & media deletions
        if (!empty($savedProductId)) {
            if (!empty($_POST['delete_media_ids']) && is_array($_POST['delete_media_ids'])) {
                $mSel = $pdo->prepare('SELECT id, media_path FROM product_media WHERE id = ? AND product_id = ? LIMIT 1');
                $mDel = $pdo->prepare('DELETE FROM product_media WHERE id = ? AND product_id = ?');
                foreach ($_POST['delete_media_ids'] as $delMid) {
                    $mid = (int)$delMid;
                    if ($mid <= 0) continue;
                    $mSel->execute([$mid, $savedProductId]);
                    $mRow = $mSel->fetch();
                    if ($mRow) {
                        deleteLocalUpload($mRow['media_path']);
                        $mDel->execute([$mid, $savedProductId]);
                    }
                }
            }

            $mediaIns = $pdo->prepare('INSERT INTO product_media (product_id, media_type, media_path, sort_order) VALUES (?, ?, ?, ?)');

            // Multiple uploaded gallery photos
            if (!empty($_FILES['gallery_files']['name'][0])) {
                $gErrors = [];
                $galleryPaths = handleMultiImageUploads($_FILES['gallery_files'], 'products', $gErrors);
                foreach ($galleryPaths as $idx => $gPath) {
                    $mediaIns->execute([$savedProductId, 'image', $gPath, $idx + 1]);
                }
            }

            // Multiple external gallery photo URLs
            if (!empty($_POST['gallery_urls']) && is_array($_POST['gallery_urls'])) {
                foreach ($_POST['gallery_urls'] as $idx => $gUrl) {
                    $u = trim((string)$gUrl);
                    if ($u !== '') {
                        $mediaIns->execute([$savedProductId, 'image', $u, 20 + $idx]);
                    }
                }
            }

            // Multiple uploaded video files (MP4/WebM/Ogg)
            if (!empty($_FILES['video_files']['name']) && is_array($_FILES['video_files']['name'])) {
                $vCount = count($_FILES['video_files']['name']);
                for ($vi = 0; $vi < $vCount; $vi++) {
                    if (empty($_FILES['video_files']['name'][$vi])) continue;
                    $singleVideo = [
                        'name'     => $_FILES['video_files']['name'][$vi],
                        'type'     => $_FILES['video_files']['type'][$vi] ?? '',
                        'tmp_name' => $_FILES['video_files']['tmp_name'][$vi] ?? '',
                        'error'    => $_FILES['video_files']['error'][$vi] ?? UPLOAD_ERR_NO_FILE,
                        'size'     => $_FILES['video_files']['size'][$vi] ?? 0,
                    ];
                    $vErr  = null;
                    $vPath = handleVideoUpload($singleVideo, 'videos', $vErr);
                    if ($vPath) {
                        $mediaIns->execute([$savedProductId, 'video', $vPath, 80 + $vi]);
                    }
                }
            }

            // Multiple video URLs (YouTube / MP4 links)
            if (!empty($_POST['video_urls']) && is_array($_POST['video_urls'])) {
                foreach ($_POST['video_urls'] as $idx => $vUrl) {
                    $u = trim((string)$vUrl);
                    if ($u !== '') {
                        $mediaIns->execute([$savedProductId, 'video', $u, 95 + $idx]);
                    }
                }
            }
        }

        if ($productId > 0) {
            logSellerActivity($pdo, $activeVendorId, 'product_update', 'Edited product "' . $name . '"', 'Category: ' . $category . ' · Price: ' . formatINR($price) . ' · Stock: ' . $stock);
        } else {
            logSellerActivity($pdo, $activeVendorId, 'product_create', 'Added new product "' . $name . '"', 'Category: ' . $category . ' · Price: ' . formatINR($price) . ' · Stock: ' . $stock);
        }

        // Push Notifications for New Category, New Product, or Stock Update
        try {
            $nIns        = $pdo->prepare('INSERT INTO store_notifications (vendor_id, notif_type, title, body, target_url, is_active) VALUES (?, ?, ?, ?, ?, 1)');
            $storeSlugQ  = urlencode($vendor['subdomain']);
            $prodTarget  = !empty($savedProductId) ? ('product.php?id=' . (int)$savedProductId . '&store=' . $storeSlugQ) : ('products.php?store=' . $storeSlugQ);
            $sendPush    = !empty($_POST['send_push_notif']);
            $customTitle = trim($_POST['notif_title'] ?? '');
            $customBody  = trim($_POST['notif_body'] ?? '');

            $pushedAny = false;
            if ($isNewCategory) {
                $nIns->execute([
                    $activeVendorId,
                    'new_category',
                    'New Category: ' . $category . ' at ' . $vendor['name'],
                    'Explore our brand new ' . $category . ' collection — starting with ' . $name . '!',
                    'products.php?store=' . $storeSlugQ . '&category=' . urlencode($category),
                ]);
                $pushedAny = true;
            }

            if ($productId === 0 && $sendPush) {
                $nTitle = $customTitle !== '' ? $customTitle : ('New Drop: ' . $name);
                $nBody  = $customBody !== '' ? $customBody : ('Just added at ' . $vendor['name'] . ' for ' . formatINR($price) . '. Tap to shop now!');
                $nIns->execute([$activeVendorId, 'new_product', $nTitle, $nBody, $prodTarget]);
                $pushedAny = true;
            } elseif ($productId > 0 && ($sendPush || ($prevStock !== null && $prevStock === 0 && $stock > 0))) {
                $nTitle = $customTitle !== '' ? $customTitle : ('Stock Updated: ' . $name);
                $nBody  = $customBody !== '' ? $customBody : ($stock . ' units now available at ' . $vendor['name'] . ' for ' . formatINR($price) . '!');
                $nIns->execute([$activeVendorId, 'stock_update', $nTitle, $nBody, $prodTarget]);
                $pushedAny = true;
            }

            if ($pushedAny) {
                sendWebPushToVendor($pdo, $activeVendorId);
            }
        } catch (Throwable $e) {
            // Do not block product save if notifications table is unavailable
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
            logSellerActivity($pdo, $activeVendorId, 'product_delete', 'Deleted product "' . $row['name'] . '"');
            setFlash('success', 'Removed "' . $row['name'] . '" from your store.');
        }
        redirectAdmin('products', $activeVendorId);
    }

    // 4. SEND SUPPORT MESSAGE TO SUPER ADMIN
    if ($action === 'send_support_message') {
        $msgText = trim($_POST['message'] ?? '');
        if ($msgText !== '') {
            $ins = $pdo->prepare('INSERT INTO support_messages (vendor_id, sender_role, message, is_read) VALUES (?, "vendor", ?, 0)');
            $ins->execute([$activeVendorId, $msgText]);
            logSellerActivity($pdo, $activeVendorId, 'support_message', 'Sent support message to Super Admin', mb_substr($msgText, 0, 100));
            setFlash('success', 'Message sent to Smartb Support! We will reply right here.');
        }
        redirectAdmin('support', $activeVendorId);
    }

    // 5. UPDATE ORDER STATUS & DEMO TRACKING
    if ($action === 'update_order_status') {
        $orderId        = (int)($_POST['order_id'] ?? 0);
        $newStatus      = $_POST['status'] ?? 'placed';
        $courierName    = trim($_POST['courier_name'] ?? '');
        $trackingNumber = strtoupper(trim($_POST['tracking_number'] ?? ''));
        $trackingNote   = trim($_POST['tracking_note'] ?? '');

        $allStatuses = getOrderStatuses();
        if (!isset($allStatuses[$newStatus])) {
            $newStatus = 'placed';
        }

        $oChk = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND vendor_id = ? LIMIT 1');
        $oChk->execute([$orderId, $activeVendorId]);
        $existingOrder = $oChk->fetch();

        if ($existingOrder) {
            // Auto-generate demo tracking AWB via Demo Courier API when marked shipped/out_for_delivery
            if (in_array($newStatus, ['shipped', 'out_for_delivery', 'delivered'], true)) {
                if ($courierName === '') {
                    $courierName = 'Shiprocket Express (Demo API)';
                }
                if ($trackingNumber === '') {
                    $trackingNumber = generateDemoTrackingNumber($courierName);
                }
            }

            $shippedAt   = $existingOrder['shipped_at'];
            $deliveredAt = $existingOrder['delivered_at'];
            if (in_array($newStatus, ['shipped', 'out_for_delivery', 'delivered'], true) && empty($shippedAt)) {
                $shippedAt = date('Y-m-d H:i:s');
            }
            if ($newStatus === 'delivered' && empty($deliveredAt)) {
                $deliveredAt = date('Y-m-d H:i:s');
            }

            $upd = $pdo->prepare('
                UPDATE orders
                SET status = ?, is_opened = 1, courier_name = ?, tracking_number = ?, tracking_note = ?, shipped_at = ?, delivered_at = ?
                WHERE id = ? AND vendor_id = ?
            ');
            $upd->execute([$newStatus, $courierName, $trackingNumber, $trackingNote, $shippedAt, $deliveredAt, $orderId, $activeVendorId]);

            $stLabel = $allStatuses[$newStatus]['label'];
            logSellerActivity(
                $pdo,
                $activeVendorId,
                'order_update',
                'Updated order ' . $existingOrder['order_code'] . ' to ' . $stLabel,
                ($trackingNumber !== '' ? 'AWB: ' . $trackingNumber . ' (' . $courierName . ')' : 'Buyer: ' . $existingOrder['buyer_name'])
            );
            setFlash('success', 'Order ' . $existingOrder['order_code'] . ' updated to "' . $stLabel . '"' . ($trackingNumber !== '' ? ' · Tracking ID: ' . $trackingNumber : '') . '.');
        }
        redirectAdmin('orders', $activeVendorId);
    }

    // 5b. MARK ORDER AS OPENED (AJAX when seller clicks an order in list view)
    if ($action === 'mark_order_opened') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        if ($orderId > 0) {
            $pdo->prepare('UPDATE orders SET is_opened = 1 WHERE id = ? AND vendor_id = ?')->execute([$orderId, $activeVendorId]);
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true]);
        exit;
    }

    // 6. SEND CUSTOM PUSH NOTIFICATION
    if ($action === 'send_custom_notification') {
        $nType  = $_POST['notif_type'] ?? 'custom';
        $nTitle = trim($_POST['title'] ?? '');
        $nBody  = trim($_POST['body'] ?? '');
        $nUrl   = trim($_POST['target_url'] ?? '') ?: ('index.php?store=' . urlencode($vendor['subdomain']));
        if (!in_array($nType, ['new_product', 'stock_update', 'new_category', 'custom'], true)) {
            $nType = 'custom';
        }
        if ($nTitle !== '' && $nBody !== '') {
            $ins = $pdo->prepare('INSERT INTO store_notifications (vendor_id, notif_type, title, body, target_url, is_active) VALUES (?, ?, ?, ?, ?, 1)');
            $ins->execute([$activeVendorId, $nType, $nTitle, $nBody, $nUrl]);
            $bgSent = sendWebPushToVendor($pdo, $activeVendorId);
            setFlash('success', 'Push notification sent!' . ($bgSent > 0 ? " ({$bgSent} background device push" . ($bgSent === 1 ? '' : 'es') . ' delivered)' : ''));
        } else {
            setFlash('danger', 'Please enter both a notification title and message.');
        }
        redirectAdmin('notifications', $activeVendorId);
    }

    // 7. MODIFY EXISTING NOTIFICATION
    if ($action === 'edit_notification') {
        $nId     = (int)($_POST['notif_id'] ?? 0);
        $nType   = $_POST['notif_type'] ?? 'custom';
        $nTitle  = trim($_POST['title'] ?? '');
        $nBody   = trim($_POST['body'] ?? '');
        $nUrl    = trim($_POST['target_url'] ?? '');
        $nActive = !empty($_POST['is_active']) ? 1 : 0;
        if (!in_array($nType, ['new_product', 'stock_update', 'new_category', 'custom'], true)) {
            $nType = 'custom';
        }
        if ($nId > 0 && $nTitle !== '' && $nBody !== '') {
            $upd = $pdo->prepare('UPDATE store_notifications SET notif_type = ?, title = ?, body = ?, target_url = ?, is_active = ? WHERE id = ? AND vendor_id = ?');
            $upd->execute([$nType, $nTitle, $nBody, $nUrl, $nActive, $nId, $activeVendorId]);
            setFlash('success', 'Notification updated successfully.');
        }
        redirectAdmin('notifications', $activeVendorId);
    }

    // 8. DELETE NOTIFICATION
    if ($action === 'delete_notification') {
        $nId = (int)($_POST['notif_id'] ?? 0);
        if ($nId > 0) {
            $pdo->prepare('DELETE FROM store_notifications WHERE id = ? AND vendor_id = ?')->execute([$nId, $activeVendorId]);
            setFlash('success', 'Notification deleted.');
        }
        redirectAdmin('notifications', $activeVendorId);
    }

    // 9. SAVE CATEGORY (CREATE OR EDIT TITLE, COVER PHOTO & DESCRIPTION)
    if ($action === 'save_category') {
        $catId        = (int)($_POST['category_id'] ?? 0);
        $originalName = trim((string)($_POST['original_name'] ?? ''));
        $catName      = trim((string)($_POST['category_name'] ?? ''));
        $catDesc      = trim((string)($_POST['category_description'] ?? ''));
        $catImgUrl    = trim((string)($_POST['category_image_url'] ?? ''));
        $removeImg    = !empty($_POST['remove_category_image']);

        if ($catName === '') {
            setFlash('danger', 'Category title is required.');
            redirectAdmin('categories', $activeVendorId);
        }

        // Look up existing vendor_categories record (by id or original_name)
        $existingCat = null;
        if ($catId > 0) {
            $ecStmt = $pdo->prepare('SELECT * FROM vendor_categories WHERE id = ? AND vendor_id = ? LIMIT 1');
            $ecStmt->execute([$catId, $activeVendorId]);
            $existingCat = $ecStmt->fetch() ?: null;
        }
        if (!$existingCat && $originalName !== '') {
            $ecStmt = $pdo->prepare('SELECT * FROM vendor_categories WHERE LOWER(name) = LOWER(?) AND vendor_id = ? LIMIT 1');
            $ecStmt->execute([$originalName, $activeVendorId]);
            $existingCat = $ecStmt->fetch() ?: null;
        }

        $imagePath = $existingCat['image_path'] ?? null;
        if ($removeImg) {
            deleteLocalUpload($imagePath);
            $imagePath = null;
        } elseif (!empty($_FILES['category_image_file']['name'])) {
            $uploadErr = null;
            $uploaded  = handleImageUpload($_FILES['category_image_file'], 'store', $uploadErr);
            if ($uploadErr) {
                setFlash('danger', 'Category photo error: ' . $uploadErr);
                redirectAdmin('categories', $activeVendorId);
            }
            if ($uploaded) {
                deleteLocalUpload($imagePath);
                $imagePath = $uploaded;
            }
        } elseif ($catImgUrl !== '') {
            $imagePath = $catImgUrl;
        }

        try {
            $isBrandNew = ($existingCat === null && $originalName === '');
            if ($existingCat) {
                $upd = $pdo->prepare('UPDATE vendor_categories SET name = ?, image_path = ?, description = ? WHERE id = ? AND vendor_id = ?');
                $upd->execute([$catName, $imagePath, $catDesc, (int)$existingCat['id'], $activeVendorId]);
            } else {
                $ins = $pdo->prepare('INSERT INTO vendor_categories (vendor_id, name, image_path, description) VALUES (?, ?, ?, ?)');
                $ins->execute([$activeVendorId, $catName, $imagePath, $catDesc]);
            }

            // Rename matching products when category title changed
            $oldNameForRename = $originalName !== '' ? $originalName : ($existingCat['name'] ?? '');
            if ($oldNameForRename !== '' && $oldNameForRename !== $catName) {
                $pUpd = $pdo->prepare('UPDATE products SET category = ? WHERE vendor_id = ? AND LOWER(category) = LOWER(?)');
                $pUpd->execute([$catName, $activeVendorId, $oldNameForRename]);
            }

            if ($isBrandNew) {
                logSellerActivity($pdo, $activeVendorId, 'store_update', 'Created new category "' . $catName . '"');
                try {
                    $nIns = $pdo->prepare('INSERT INTO store_notifications (vendor_id, notif_type, title, body, target_url, is_active) VALUES (?, "new_category", ?, ?, ?, 1)');
                    $nIns->execute([
                        $activeVendorId,
                        'New Category: ' . $catName . ' at ' . $vendor['name'],
                        $catDesc !== '' ? $catDesc : ('Explore our brand new ' . $catName . ' collection!'),
                        'products.php?store=' . urlencode($vendor['subdomain']) . '&category=' . urlencode($catName),
                    ]);
                    sendWebPushToVendor($pdo, $activeVendorId);
                } catch (Throwable $e) {}
                setFlash('success', 'Category "' . $catName . '" created!');
            } else {
                logSellerActivity($pdo, $activeVendorId, 'store_update', 'Updated category "' . $catName . '"', $oldNameForRename !== $catName ? ('Renamed from ' . $oldNameForRename) : 'Updated cover photo / details');
                setFlash('success', 'Saved changes to category "' . $catName . '"!');
            }
        } catch (Throwable $e) {
            setFlash('danger', 'Could not save category (a category with that name may already exist).');
        }
        redirectAdmin('categories', $activeVendorId);
    }

    // 10. DELETE CATEGORY
    if ($action === 'delete_category') {
        $catId   = (int)($_POST['category_id'] ?? 0);
        $catName = trim((string)($_POST['category_name'] ?? ''));

        if ($catId > 0) {
            $sel = $pdo->prepare('SELECT image_path, name FROM vendor_categories WHERE id = ? AND vendor_id = ? LIMIT 1');
            $sel->execute([$catId, $activeVendorId]);
            $row = $sel->fetch();
            if ($row) {
                deleteLocalUpload($row['image_path']);
                $pdo->prepare('DELETE FROM vendor_categories WHERE id = ? AND vendor_id = ?')->execute([$catId, $activeVendorId]);
                if ($catName === '') $catName = $row['name'];
            }
        }
        if ($catName !== '' && strtolower($catName) !== 'general') {
            $pdo->prepare('UPDATE products SET category = "General" WHERE vendor_id = ? AND LOWER(category) = LOWER(?)')->execute([$activeVendorId, $catName]);
            setFlash('success', 'Removed category "' . $catName . '" (any products in it were moved to General).');
        }
        redirectAdmin('categories', $activeVendorId);
    }

    // 11. ASSIGN / ADD EXISTING PRODUCTS TO A CATEGORY
    if ($action === 'assign_category_products') {
        $catName     = trim((string)($_POST['category_name'] ?? ''));
        $selectedIds = array_map('intval', is_array($_POST['product_ids'] ?? null) ? $_POST['product_ids'] : []);
        $selectedIds = array_values(array_filter($selectedIds, fn($id) => $id > 0));

        if ($catName !== '') {
            // Ensure category exists in vendor_categories so it remains visible even if 0 products are selected
            $chk = $pdo->prepare('SELECT id FROM vendor_categories WHERE vendor_id = ? AND LOWER(name) = LOWER(?) LIMIT 1');
            $chk->execute([$activeVendorId, $catName]);
            if (!$chk->fetch()) {
                $pdo->prepare('INSERT INTO vendor_categories (vendor_id, name, description) VALUES (?, ?, "")')->execute([$activeVendorId, $catName]);
            }

            // Move any unchecked products that were previously in this category to General (if not General itself)
            if (strtolower($catName) !== 'general') {
                if (empty($selectedIds)) {
                    $pdo->prepare('UPDATE products SET category = "General" WHERE vendor_id = ? AND LOWER(category) = LOWER(?)')
                        ->execute([$activeVendorId, $catName]);
                } else {
                    $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
                    $params       = array_merge([$activeVendorId, $catName], $selectedIds);
                    $pdo->prepare("UPDATE products SET category = 'General' WHERE vendor_id = ? AND LOWER(category) = LOWER(?) AND id NOT IN ({$placeholders})")
                        ->execute($params);
                }
            }

            // Assign all checked products to this category
            if (!empty($selectedIds)) {
                $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
                $params       = array_merge([$catName, $activeVendorId], $selectedIds);
                $pdo->prepare("UPDATE products SET category = ? WHERE vendor_id = ? AND id IN ({$placeholders})")
                    ->execute($params);
            }

            logSellerActivity($pdo, $activeVendorId, 'store_update', 'Updated products in category "' . $catName . '"', count($selectedIds) . ' products assigned');
            setFlash('success', 'Updated "' . $catName . '" — ' . count($selectedIds) . ' ' . (count($selectedIds) === 1 ? 'product' : 'products') . ' assigned.');
        }
        redirectAdmin('categories', $activeVendorId);
    }
}

// Fetch notifications & subscriber count
$storeNotifications = [];
$subscriberCount    = 0;
$vendorOrders       = [];
$pendingOrdersCount = 0;
$totalOrderRevenue  = 0.0;
$unreadSupportCount = 0;
$supportMessages    = [];
$products           = [];
$mediaByProduct     = [];
$existingCategories = ['Workspace', 'Audio', 'Lighting', 'Accessories', 'Apparel', 'Home', 'Tech'];
$productCategories  = ['All'];
$managedCategories  = [];

if ($isAdminDemo) {
    $subscriberCount = 48;
    $storeNotifications = [
        [
            'id' => 901,
            'title' => 'Weekend Offer: Flat 20% Off Bestsellers',
            'body' => 'Fresh seasonal drop is now live on ' . $vendor['name'] . '. Order before Sunday midnight!',
            'notif_type' => 'offer',
            'target_url' => '',
            'created_at' => date('Y-m-d H:i:s', strtotime('-2 hours')),
        ],
        [
            'id' => 902,
            'title' => 'New Arrivals Added to Storefront',
            'body' => 'Explore our latest curated items with same-day dispatch.',
            'notif_type' => 'new_product',
            'target_url' => '',
            'created_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
        ],
    ];

    $dsProducts = $_SESSION['demo_store']['products'] ?? [];
    if (!empty($dsProducts) && is_array($dsProducts)) {
        $idx = 1;
        foreach ($dsProducts as $dp) {
            $realP  = (float)($dp['real'] ?? $dp['price'] ?? 499);
            $offerP = isset($dp['offer']) && (float)$dp['offer'] > 0 && (float)$dp['offer'] < $realP ? (float)$dp['offer'] : null;
            $products[] = [
                'id'             => 1000 + $idx,
                'vendor_id'      => 0,
                'name'           => (string)($dp['name'] ?? ('Sample Product ' . $idx)),
                'category'       => (string)($dp['category'] ?? 'Featured'),
                'price'          => $offerP !== null ? $offerP : $realP,
                'original_price' => $offerP !== null ? $realP : null,
                'stock'          => 18 - ($idx * 2),
                'rating'         => 4.8,
                'reviews'        => 24 + ($idx * 7),
                'badge'          => $offerP !== null ? ('-' . round((($realP - $offerP) / $realP) * 100) . '%') : ($idx === 1 ? 'Bestseller' : 'New'),
                'badge_type'     => $offerP !== null ? 'sale' : 'accent',
                'image_path'     => (string)($dp['img'] ?? 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=600&q=80'),
                'description'    => 'Curated demo product from ' . $vendor['name'] . '. Try clicking Edit and using Auto-Generate Description!',
                'options_json'   => json_encode([['name' => 'Size', 'values' => ['Regular', 'Large']], ['name' => 'Pack', 'values' => ['Single', 'Gift Box']]]),
                'is_featured'    => $idx <= 2 ? 1 : 0,
                'is_new_arrival' => $idx === 1 ? 1 : 0,
            ];
            $idx++;
        }
    } else {
        $products = [
            [
                'id' => 1001, 'vendor_id' => 0, 'name' => 'Country Sourdough Boule', 'category' => 'Artisan Breads',
                'price' => 320.00, 'original_price' => 380.00, 'stock' => 14, 'rating' => 4.9, 'reviews' => 62,
                'badge' => '-16%', 'badge_type' => 'sale',
                'image_path' => 'https://images.unsplash.com/photo-1585478259715-876acc5be8eb?auto=format&fit=crop&w=600&q=80',
                'description' => '36-hour naturally leavened sourdough loaf with a crackling crust and soft airy crumb.',
                'options_json' => json_encode([['name' => 'Weight', 'values' => ['500g', '900g']], ['name' => 'Slice', 'values' => ['Whole Loaf', 'Pre-Sliced']]]),
                'is_featured' => 1, 'is_new_arrival' => 1,
            ],
            [
                'id' => 1002, 'vendor_id' => 0, 'name' => 'French Butter Croissant Box', 'category' => 'Pastries',
                'price' => 540.00, 'original_price' => 650.00, 'stock' => 9, 'rating' => 4.8, 'reviews' => 41,
                'badge' => 'Bestseller', 'badge_type' => 'accent',
                'image_path' => 'https://images.unsplash.com/photo-1555507036-ab1f4038808a?auto=format&fit=crop&w=600&q=80',
                'description' => 'Hand-laminated golden croissants baked fresh every morning with cultured Normandy butter.',
                'options_json' => json_encode([['name' => 'Pack Size', 'values' => ['Box of 4', 'Box of 8']]]),
                'is_featured' => 1, 'is_new_arrival' => 0,
            ],
            [
                'id' => 1003, 'vendor_id' => 0, 'name' => 'Belgian Dark Chocolate Babka', 'category' => 'Pastries',
                'price' => 490.00, 'original_price' => null, 'stock' => 11, 'rating' => 4.9, 'reviews' => 29,
                'badge' => 'New', 'badge_type' => 'dark',
                'image_path' => 'https://images.unsplash.com/photo-1606313564200-e75d5e30476c?auto=format&fit=crop&w=600&q=80',
                'description' => 'Swirled brioche loaf layered with 70% dark chocolate ganache and toasted hazelnuts.',
                'options_json' => json_encode([['name' => 'Weight', 'values' => ['450g', '750g']]]),
                'is_featured' => 0, 'is_new_arrival' => 1,
            ],
            [
                'id' => 1004, 'vendor_id' => 0, 'name' => 'Festive Artisan Hamper', 'category' => 'Gift Boxes',
                'price' => 1499.00, 'original_price' => 1850.00, 'stock' => 6, 'rating' => 5.0, 'reviews' => 18,
                'badge' => '-19%', 'badge_type' => 'sale',
                'image_path' => 'https://images.unsplash.com/photo-1549931319-a545dcf3bc73?auto=format&fit=crop&w=600&q=80',
                'description' => 'Curated celebration box featuring freshly baked cookies, granola jar, and sourdough crackers.',
                'options_json' => json_encode([['name' => 'Box Style', 'values' => ['Classic Ribbon', 'Kraft Gift Box']]]),
                'is_featured' => 1, 'is_new_arrival' => 1,
            ],
        ];
    }

    foreach ($products as $p) {
        if (!in_array($p['category'], $existingCategories, true)) {
            $existingCategories[] = $p['category'];
        }
        if (!in_array($p['category'], $productCategories, true)) {
            $productCategories[] = $p['category'];
        }
        $cName = trim((string)$p['category']) ?: 'General';
        $key   = strtolower($cName);
        if (!isset($managedCategories[$key])) {
            $managedCategories[$key] = [
                'id'            => 0,
                'name'          => $cName,
                'image_path'    => '',
                'preview_url'   => '',
                'description'   => 'Handpicked ' . strtolower($cName) . ' collection.',
                'product_count' => 0,
                'fallback_img'  => assetUrl($p['image_path'], '../'),
            ];
        }
        $managedCategories[$key]['product_count']++;
    }

    $p0 = $products[0];
    $p1 = $products[1] ?? $products[0];
    $p2 = $products[2] ?? $products[0];
    $vendorOrders = [
        [
            'id' => 5004, 'order_code' => 'SB-2026-2041', 'status' => 'placed', 'is_opened' => 0,
            'buyer_name' => 'Aarav Sharma', 'buyer_phone' => '+91 98765 43210', 'buyer_email' => 'aarav.sharma@example.com',
            'shipping_address' => '42 Residency Road, Ashok Nagar', 'city' => 'Bengaluru', 'state' => 'Karnataka', 'pincode' => '560025',
            'payment_method' => 'UPI', 'total_amount' => (float)$p0['price'] * 2,
            'courier_name' => '', 'tracking_number' => '', 'tracking_note' => 'Awaiting seller confirmation',
            'created_at' => date('Y-m-d H:i:s', strtotime('-18 minutes')),
            'items' => [['product_name' => $p0['name'], 'quantity' => 2, 'unit_price' => (float)$p0['price'], 'line_total' => (float)$p0['price'] * 2, 'selected_options' => 'Regular · Single']],
        ],
        [
            'id' => 5003, 'order_code' => 'SB-2026-2038', 'status' => 'packed', 'is_opened' => 1,
            'buyer_name' => 'Meera Nair', 'buyer_phone' => '+91 98201 44556', 'buyer_email' => 'meera.nair@example.com',
            'shipping_address' => '19 Sea View Apartments, Bandra West', 'city' => 'Mumbai', 'state' => 'Maharashtra', 'pincode' => '400050',
            'payment_method' => 'Card', 'total_amount' => (float)$p1['price'],
            'courier_name' => 'Delhivery Express (Demo API)', 'tracking_number' => 'DLV8841209IN', 'tracking_note' => 'Packed and ready for courier pickup',
            'created_at' => date('Y-m-d H:i:s', strtotime('-3 hours')),
            'items' => [['product_name' => $p1['name'], 'quantity' => 1, 'unit_price' => (float)$p1['price'], 'line_total' => (float)$p1['price'], 'selected_options' => '']],
        ],
        [
            'id' => 5002, 'order_code' => 'SB-2026-2029', 'status' => 'shipped', 'is_opened' => 1,
            'buyer_name' => 'Rohan Kulkarni', 'buyer_phone' => '+91 97654 22110', 'buyer_email' => 'rohan.k@example.com',
            'shipping_address' => '804 Koregaon Park Lane 6', 'city' => 'Pune', 'state' => 'Maharashtra', 'pincode' => '411001',
            'payment_method' => 'UPI', 'total_amount' => (float)$p2['price'] + (float)$p0['price'],
            'courier_name' => 'Shiprocket Surface (Demo API)', 'tracking_number' => 'SR99120455IN', 'tracking_note' => 'In transit — arriving tomorrow',
            'created_at' => date('Y-m-d H:i:s', strtotime('-1 day')),
            'items' => [
                ['product_name' => $p2['name'], 'quantity' => 1, 'unit_price' => (float)$p2['price'], 'line_total' => (float)$p2['price'], 'selected_options' => ''],
                ['product_name' => $p0['name'], 'quantity' => 1, 'unit_price' => (float)$p0['price'], 'line_total' => (float)$p0['price'], 'selected_options' => ''],
            ],
        ],
        [
            'id' => 5001, 'order_code' => 'SB-2026-2015', 'status' => 'delivered', 'is_opened' => 1,
            'buyer_name' => 'Priya Menon', 'buyer_phone' => '+91 98451 88776', 'buyer_email' => 'priya.menon@example.com',
            'shipping_address' => '14 Jubilee Hills Road 36', 'city' => 'Hyderabad', 'state' => 'Telangana', 'pincode' => '500033',
            'payment_method' => 'COD', 'total_amount' => (float)$p1['price'] * 2,
            'courier_name' => 'BlueDart Priority (Demo API)', 'tracking_number' => 'BD77201944IN', 'tracking_note' => 'Delivered and signed by buyer',
            'created_at' => date('Y-m-d H:i:s', strtotime('-4 days')),
            'items' => [['product_name' => $p1['name'], 'quantity' => 2, 'unit_price' => (float)$p1['price'], 'line_total' => (float)$p1['price'] * 2, 'selected_options' => '']],
        ],
    ];
    foreach ($vendorOrders as $vo) {
        if (in_array($vo['status'], ['placed', 'confirmed', 'packed'], true)) {
            $pendingOrdersCount++;
        }
        if ($vo['status'] !== 'cancelled') {
            $totalOrderRevenue += (float)$vo['total_amount'];
        }
    }

    $supportMessages = [
        [
            'id' => 1,
            'sender_role' => 'superadmin',
            'message' => 'Welcome to SmartB Store Studio! Once you publish your store, our Super Admin team is right here to help with custom domains, shipping setup, or payouts.',
            'created_at' => date('Y-m-d H:i:s', strtotime('-1 hour')),
        ],
    ];
} else {
try {
    $scStmt = $pdo->prepare('SELECT COUNT(*) FROM notification_subscribers WHERE vendor_id = ?');
    $scStmt->execute([$activeVendorId]);
    $subscriberCount = (int)$scStmt->fetchColumn();

    $snStmt = $pdo->prepare('SELECT * FROM store_notifications WHERE vendor_id = ? ORDER BY id DESC LIMIT 40');
    $snStmt->execute([$activeVendorId]);
    $storeNotifications = $snStmt->fetchAll();
} catch (Throwable $e) {
    // Notifications tables unavailable
}

// Fetch vendor orders for Orders tab, badges & Analytics
try {
    $oStmt = $pdo->prepare("
        SELECT * FROM orders
        WHERE vendor_id = ?
        ORDER BY (CASE WHEN is_opened = 0 AND status != 'cancelled' THEN 0 ELSE 1 END) ASC, id DESC
    ");
    $oStmt->execute([$activeVendorId]);
    $vendorOrders = $oStmt->fetchAll();

    $oiStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
    foreach ($vendorOrders as &$vo) {
        $oiStmt->execute([(int)$vo['id']]);
        $vo['items'] = $oiStmt->fetchAll();
        if (in_array($vo['status'], ['placed', 'confirmed', 'packed'], true)) {
            $pendingOrdersCount++;
        }
        if ($vo['status'] !== 'cancelled') {
            $totalOrderRevenue += (float)$vo['total_amount'];
        }
    }
    unset($vo);
} catch (Throwable $e) {
    // Orders table unavailable
}

// Fetch support messages & unread count
try {
    $uStmt = $pdo->prepare('SELECT COUNT(*) FROM support_messages WHERE vendor_id = ? AND sender_role = "superadmin" AND is_read = 0');
    $uStmt->execute([$activeVendorId]);
    $unreadSupportCount = (int)$uStmt->fetchColumn();

    if ($tab === 'support') {
        $pdo->prepare('UPDATE support_messages SET is_read = 1 WHERE vendor_id = ? AND sender_role = "superadmin" AND is_read = 0')
            ->execute([$activeVendorId]);
        $unreadSupportCount = 0;
        $mStmt = $pdo->prepare('SELECT * FROM support_messages WHERE vendor_id = ? ORDER BY id ASC');
        $mStmt->execute([$activeVendorId]);
        $supportMessages = $mStmt->fetchAll();
    }
} catch (Throwable $e) {
    // Support table unavailable
}

// Fetch products & categories
if ($vendor) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE vendor_id = ? ORDER BY id DESC');
    $stmt->execute([$activeVendorId]);
    $products = $stmt->fetchAll();

    if (!empty($products)) {
        $pmStmt = $pdo->prepare('
            SELECT pm.* FROM product_media pm
            INNER JOIN products p ON p.id = pm.product_id
            WHERE p.vendor_id = ?
            ORDER BY pm.sort_order ASC, pm.id ASC
        ');
        $pmStmt->execute([$activeVendorId]);
        foreach ($pmStmt->fetchAll() as $pm) {
            $pid = (int)$pm['product_id'];
            $mediaByProduct[$pid][] = [
                'id'          => (int)$pm['id'],
                'media_type'  => $pm['media_type'],
                'media_path'  => $pm['media_path'],
                'preview_url' => assetUrl($pm['media_path'], '../'),
            ];
        }
    }

    foreach ($products as $p) {
        if (!in_array($p['category'], $existingCategories, true)) {
            $existingCategories[] = $p['category'];
        }
        if (!in_array($p['category'], $productCategories, true)) {
            $productCategories[] = $p['category'];
        }
    }
}

// Build unified Managed Categories list (merging vendor_categories + products.category)
if ($vendor) {
    $vcRows = [];
    try {
        $vcStmt = $pdo->prepare('SELECT * FROM vendor_categories WHERE vendor_id = ? ORDER BY sort_order ASC, id ASC');
        $vcStmt->execute([$activeVendorId]);
        $vcRows = $vcStmt->fetchAll();
    } catch (Throwable $e) {}

    foreach ($vcRows as $vc) {
        $key = strtolower(trim((string)$vc['name']));
        $managedCategories[$key] = [
            'id'           => (int)$vc['id'],
            'name'         => $vc['name'],
            'image_path'   => $vc['image_path'] ?? '',
            'preview_url'  => !empty($vc['image_path']) ? assetUrl($vc['image_path'], '../') : '',
            'description'  => $vc['description'] ?? '',
            'product_count'=> 0,
            'fallback_img' => '',
        ];
        if (!in_array($vc['name'], $existingCategories, true)) {
            $existingCategories[] = $vc['name'];
        }
    }

    foreach ($products as $p) {
        $cName = trim((string)$p['category']) ?: 'General';
        $key   = strtolower($cName);
        if (!isset($managedCategories[$key])) {
            $managedCategories[$key] = [
                'id'           => 0,
                'name'         => $cName,
                'image_path'   => '',
                'preview_url'  => '',
                'description'  => '',
                'product_count'=> 0,
                'fallback_img' => '',
            ];
        }
        $managedCategories[$key]['product_count']++;
        if ($managedCategories[$key]['fallback_img'] === '' && !empty($p['image_path'])) {
            $managedCategories[$key]['fallback_img'] = assetUrl($p['image_path'], '../');
        }
    }
}
}

$flash     = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);
$token     = csrf_token();
$currLogo  = assetUrl($vendor['logo_path'] ?? null, '../');
$currCover = assetUrl($vendor['banner_path'] ?? null, '../');

// Build exact public shareable storefront URL for this seller's unique QR code
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseDir = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/smartb/admin/index.php')), '/\\');
$shareStoreUrl = $scheme . '://' . $host . ($baseDir ? $baseDir : '') . '/index.php?store=' . urlencode($vendor['subdomain'] ?? '') . ($isAdminDemo ? '&preview=demo' : '');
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
    <link href="assets/admin.css?v=20261204c" rel="stylesheet">
</head>
<body>

    <?php if ($isAdminDemo): ?>
        <!-- Free Admin Dashboard Demo Preview Action Bar -->
        <div class="py-2 px-3" style="background: linear-gradient(90deg, #07193A 0%, #003B95 100%); color: #fff;">
            <div class="container d-flex flex-wrap align-items-center justify-content-between gap-2 small">
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <span class="badge rounded-pill" style="background:#FF7A00;color:#fff;">Admin Demo Preview</span>
                    <span>Exploring Store Studio for <strong><?= h($vendor['name']) ?></strong> — all tabs unlocked</span>
                </div>
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <a href="../index.php?store=<?= urlencode($vendor['subdomain']) ?>&preview=demo" class="btn btn-sm btn-outline-light rounded-pill px-3">
                        <i class="bi bi-shop-window me-1"></i>Store Preview
                    </a>
                    <a href="../demo-builder.php" class="btn btn-sm btn-outline-light rounded-pill px-3">
                        <i class="bi bi-pencil me-1"></i>Edit Demo
                    </a>
                    <a href="../pricing.php?store=<?= urlencode($vendor['name']) ?>&slug=<?= urlencode($vendor['subdomain']) ?>" class="btn btn-sm rounded-pill px-3 fw-bold" style="background:#FF7A00;color:#fff;">
                        Publish Store Live <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    <?php elseif (!empty($_SESSION['superadmin_auth']) && !empty($_SESSION['superadmin_impersonating'])): ?>
        <div class="py-2 px-3" style="background: linear-gradient(90deg, #003B95 0%, #07193A 100%); color: #fff;">
            <div class="container d-flex flex-wrap align-items-center justify-content-between gap-2 small">
                <div>
                    <span class="badge rounded-pill me-2" style="background:#FF7A00;color:#fff;">Super Admin Mode</span>
                    <span>Editing seller store: <strong><?= h($vendor['name']) ?></strong> (<?= h($vendor['subdomain']) ?>.smartb.in)</span>
                </div>
                <a href="../superadmin/index.php?exit_impersonate=1" class="btn btn-sm btn-light rounded-pill px-3 fw-semibold">
                    <i class="bi bi-arrow-left me-1"></i>Back to Super Admin
                </a>
            </div>
        </div>
    <?php endif; ?>

    <!-- Modern Top Studio Bar (Replaces Traditional Sidebar) -->
    <header class="studio-topbar py-3">
        <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3">
            <!-- Brand & Store Pill -->
            <div class="d-flex align-items-center gap-2 studio-brand-block">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle text-white flex-shrink-0"
                      style="width:38px;height:38px;background:linear-gradient(135deg,#003B95,#FF7A00);box-shadow:0 6px 16px rgba(0,59,149,0.22);">
                    <i class="bi bi-shop"></i>
                </span>
                <div class="min-w-0 flex-grow-1">
                    <div class="d-flex flex-wrap align-items-center gap-1 gap-sm-2 lh-sm">
                        <span class="fw-bold">Store Studio</span>
                        <span class="badge rounded-pill" style="background:<?= h($vendorPlan['badge_bg']) ?>;color:<?= h($vendorPlan['badge_color']) ?>;font-size:0.68rem;">
                            <?= h($vendorPlan['label']) ?>
                        </span>
                    </div>
                    <div class="small text-muted studio-subdomain-text"><?= h($vendor['subdomain'] ?? '') ?>.smartb.com</div>
                </div>
            </div>

            <!-- Center Pill Switcher -->
            <div class="studio-switcher">
                <a href="index.php?tab=store&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>"
                   class="studio-tab-btn <?= $tab === 'store' ? 'active' : '' ?>">
                    <i class="bi bi-shop-window"></i>Business Profile
                </a>
                <a href="index.php?tab=products&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>"
                   class="studio-tab-btn <?= $tab === 'products' ? 'active' : '' ?>">
                    <i class="bi bi-grid-fill"></i>Products
                    <span class="badge rounded-pill <?= $tab === 'products' ? 'bg-white text-dark' : 'bg-light text-dark' ?>"><?= count($products) ?></span>
                </a>
                <a href="index.php?tab=categories&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>"
                   class="studio-tab-btn <?= $tab === 'categories' ? 'active' : '' ?>">
                    <i class="bi bi-folder-fill"></i>Categories
                    <span class="badge rounded-pill <?= $tab === 'categories' ? 'bg-white text-dark' : 'bg-light text-dark' ?>"><?= count($managedCategories) ?></span>
                </a>
                <a href="index.php?tab=orders&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>"
                   class="studio-tab-btn <?= $tab === 'orders' ? 'active' : '' ?>">
                    <i class="bi bi-bag-check-fill"></i>Orders
                    <?php if ($pendingOrdersCount > 0): ?>
                        <span class="badge rounded-pill" style="background:#FF7A00;color:#fff;"><?= $pendingOrdersCount ?></span>
                    <?php else: ?>
                        <span class="badge rounded-pill <?= $tab === 'orders' ? 'bg-white text-dark' : 'bg-light text-dark' ?>"><?= count($vendorOrders) ?></span>
                    <?php endif; ?>
                </a>
                <a href="index.php?tab=payments&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>"
                   class="studio-tab-btn <?= $tab === 'payments' ? 'active' : '' ?>">
                    <i class="bi bi-wallet2"></i>Payments
                </a>
                <?php if ($showAnalyticsTab): ?>
                    <a href="index.php?tab=analytics&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>"
                       class="studio-tab-btn <?= $tab === 'analytics' ? 'active' : '' ?>">
                        <i class="bi bi-graph-up-arrow"></i>Analytics
                    </a>
                <?php endif; ?>
                <a href="index.php?tab=notifications&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>"
                   class="studio-tab-btn <?= $tab === 'notifications' ? 'active' : '' ?>">
                    <i class="bi bi-bell-fill"></i>Alerts
                    <span class="badge rounded-pill <?= $tab === 'notifications' ? 'bg-white text-dark' : 'bg-light text-dark' ?>"><?= count($storeNotifications) ?></span>
                </a>
                <a href="index.php?tab=support&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>"
                   class="studio-tab-btn <?= $tab === 'support' ? 'active' : '' ?>">
                    <i class="bi bi-chat-dots-fill"></i>Support
                    <?php if ($unreadSupportCount > 0): ?>
                        <span class="badge rounded-pill" style="background:#FF7A00;color:#fff;"><?= $unreadSupportCount ?></span>
                    <?php endif; ?>
                </a>
            </div>

            <!-- Right Quick Actions (icon-only on mobile) -->
            <div class="studio-actions">
                <button type="button" class="studio-action-btn is-primary" id="openAddProductBtn" title="Add Product">
                    <i class="bi bi-plus-lg"></i><span>Add Product</span>
                </button>
                <button type="button" class="studio-action-btn" data-bs-toggle="modal" data-bs-target="#storeQrModal" title="Share Store QR Code">
                    <i class="bi bi-qr-code"></i><span>Store QR</span>
                </button>
                <a href="../index.php?store=<?= urlencode($vendor['subdomain'] ?? '') ?><?= $isAdminDemo ? '&preview=demo' : '' ?>"
                   target="_blank" class="studio-action-btn" title="<?= $isAdminDemo ? 'Store Preview' : 'Live Store' ?>">
                    <i class="bi bi-box-arrow-up-right"></i><span><?= $isAdminDemo ? 'Store Preview' : 'Live Store' ?></span>
                </a>
                <button type="button" class="studio-action-btn d-none d-md-inline-flex" data-pwa-install title="Install Seller App">
                    <i class="bi bi-download"></i><span>Install App</span>
                </button>
                <?php if ($isAdminDemo): ?>
                    <a href="../login.php" class="studio-action-btn is-danger" title="Exit Preview">
                        <i class="bi bi-x-lg"></i><span class="d-none d-lg-inline">Exit</span>
                    </a>
                <?php else: ?>
                    <a href="../logout.php" class="studio-action-btn is-danger" title="Log out">
                        <i class="bi bi-box-arrow-right"></i><span class="d-none d-lg-inline">Log out</span>
                    </a>
                <?php endif; ?>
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
                             src="<?= h($currCover ?: '') ?>"
                             class="<?= $currCover ? '' : 'd-none' ?>"
                             alt="Business cover photo">
                        <div id="bannerEmptyPrompt" class="cover-empty-prompt <?= $currCover ? 'd-none' : '' ?>">
                            <i class="bi bi-image fs-2 mb-1 opacity-75"></i>
                            <div class="fw-semibold">Click to Upload Business Cover Photo</div>
                            <div class="small opacity-75">Recommended 1200 × 400px (JPG, PNG, WebP)</div>
                        </div>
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

                        <!-- Drag & Drop Storefront Page Layout Builder (Place Offers Banner Anywhere) -->
                        <?php
                        $layoutCatalog = [
                            'offers_banner' => ['label' => 'Sales & Offers Promo Banner',        'desc' => 'Deals Live badge, max % OFF & Shop Best Sellers CTA', 'icon' => 'bi-fire',             'highlight' => true],
                            'products'      => ['label' => 'Best Selling Products Grid',         'desc' => 'Main filterable product catalog & sort bar',          'icon' => 'bi-grid-fill',        'highlight' => false],
                            'highlights'    => ['label' => 'Store Highlights (Featured & New)',  'desc' => 'Tabbed Featured Items & New Arrivals showcase',       'icon' => 'bi-star-fill',        'highlight' => false],
                            'policies'      => ['label' => 'Store Trust & Policies Panel',       'desc' => 'Rating card, fast dispatch, returns & support info',  'icon' => 'bi-shield-check',     'highlight' => false],
                            'reviews'       => ['label' => 'Customer Store Reviews',             'desc' => 'Buyer reviews list & review submission form',         'icon' => 'bi-chat-quote-fill',  'highlight' => false],
                        ];
                        $savedOrder = array_filter(array_map('trim', explode(',', (string)($vendor['layout_order'] ?? 'products,offers_banner,highlights,policies,reviews'))));
                        $orderedKeys = array_values(array_unique(array_intersect($savedOrder, array_keys($layoutCatalog))));
                        foreach (array_keys($layoutCatalog) as $k) {
                            if (!in_array($k, $orderedKeys, true)) $orderedKeys[] = $k;
                        }
                        ?>
                        <div class="mt-4 p-3 p-md-4 rounded-4 border" style="background:#FAFBFD;">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <div>
                                    <div class="fw-bold small d-flex align-items-center gap-2">
                                        <i class="bi bi-arrows-move text-primary"></i>
                                        Storefront Page Layout — Drag to Place Offers Banner
                                    </div>
                                    <div class="text-muted" style="font-size:0.75rem;">Drag and drop sections (or use ↑ / ↓ on mobile) to choose exactly where your Offers Banner appears on your live page.</div>
                                </div>
                                <span class="badge rounded-pill" style="background:#FFF2E6;color:#C2410C;">Live Layout</span>
                            </div>

                            <input type="hidden" name="layout_order" id="layoutOrderInput" value="<?= h(implode(',', $orderedKeys)) ?>">

                            <div id="layoutSortableList" class="d-flex flex-column gap-2">
                                <?php foreach ($orderedKeys as $bKey):
                                    $bMeta = $layoutCatalog[$bKey];
                                ?>
                                    <div class="layout-drag-item d-flex align-items-center justify-content-between gap-2 p-2.5 px-3 rounded-3 border bg-white"
                                         draggable="true"
                                         data-block="<?= h($bKey) ?>"
                                         style="cursor:grab;<?= $bMeta['highlight'] ? 'border-color:#FDBA74 !important;background:linear-gradient(90deg,#FFF7ED 0%,#FFFFFF 65%);' : '' ?>">
                                        <div class="d-flex align-items-center gap-2 min-w-0">
                                            <i class="bi bi-grip-vertical text-muted fs-5 flex-shrink-0"></i>
                                            <span class="d-inline-flex align-items-center justify-content-center rounded-3 flex-shrink-0"
                                                  style="width:34px;height:34px;<?= $bMeta['highlight'] ? 'background:#FF7A00;color:#fff;' : 'background:#EBF2FF;color:#003B95;' ?>">
                                                <i class="bi <?= h($bMeta['icon']) ?>"></i>
                                            </span>
                                            <div class="min-w-0">
                                                <div class="fw-bold small text-dark text-truncate">
                                                    <?= h($bMeta['label']) ?>
                                                    <?php if ($bMeta['highlight']): ?>
                                                        <span class="badge rounded-pill ms-1" style="background:#FF7A00;color:#fff;font-size:0.64rem;">Draggable Offer</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-muted text-truncate" style="font-size:0.73rem;"><?= h($bMeta['desc']) ?></div>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                            <button type="button" class="btn btn-sm btn-light border rounded-circle move-block-up" style="width:28px;height:28px;padding:0;" title="Move Up"><i class="bi bi-arrow-up"></i></button>
                                            <button type="button" class="btn btn-sm btn-light border rounded-circle move-block-down" style="width:28px;height:28px;padding:0;" title="Move Down"><i class="bi bi-arrow-down"></i></button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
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

        <?php elseif ($tab === 'products'): ?>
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
                        'options'        => !empty($p['options_json']) ? (json_decode($p['options_json'], true) ?: []) : [],
                        'media'          => $mediaByProduct[(int)$p['id']] ?? [],
                        'is_featured'    => !empty($p['is_featured']) ? 1 : 0,
                        'is_new_arrival' => !empty($p['is_new_arrival']) ? 1 : 0,
                    ];
                    ?>
                    <div class="col admin-prod-col"
                         data-cat="<?= h($p['category']) ?>"
                         data-name="<?= h(strtolower($p['name'])) ?>">
                        <article class="studio-product-card">
                            <div class="studio-product-img">
                                <img src="<?= h($thumb) ?>" alt="<?= h($p['name']) ?>" loading="lazy">
                                <div class="position-absolute top-0 start-0 m-2 d-flex flex-wrap gap-1">
                                    <?php if (!empty($p['badge'])): ?>
                                        <span class="badge rounded-pill" style="background:var(--gv-indigo);"><?= h($p['badge']) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($p['is_featured'])): ?>
                                        <span class="badge rounded-pill" style="background:#FF7A00;color:#fff;">Featured</span>
                                    <?php endif; ?>
                                    <?php if (!empty($p['is_new_arrival'])): ?>
                                        <span class="badge rounded-pill" style="background:#047857;color:#fff;">New Arrival</span>
                                    <?php endif; ?>
                                </div>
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
        <?php elseif ($tab === 'categories'): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <div>
                    <h1 class="h4 fw-bold mb-1">Store <span style="color:var(--gv-blue);">Categories</span></h1>
                    <p class="text-muted small mb-0">Edit category titles, upload custom category cover photos, and add short descriptions shown on your storefront.</p>
                </div>
                <button type="button" class="btn btn-gv-primary btn-sm px-3" id="openAddCategoryBtn">
                    <i class="bi bi-plus-lg me-1"></i>New Category
                </button>
            </div>

            <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-4">
                <?php foreach ($managedCategories as $mc):
                    $catThumb = $mc['preview_url'] ?: ($mc['fallback_img'] ?: 'https://placehold.co/600x380/EBF2FF/003B95?text=' . urlencode($mc['name']));
                    $mcPayload = [
                        'id'          => $mc['id'],
                        'name'        => $mc['name'],
                        'image_path'  => $mc['image_path'],
                        'preview_url' => $catThumb,
                        'has_custom'  => $mc['preview_url'] !== '',
                        'description' => $mc['description'],
                    ];
                ?>
                    <div class="col">
                        <div class="studio-product-card h-100">
                            <div class="studio-product-img" style="aspect-ratio: 16/10;">
                                <img src="<?= h($catThumb) ?>" alt="<?= h($mc['name']) ?>" loading="lazy">
                                <span class="badge rounded-pill position-absolute top-0 start-0 m-2" style="background:rgba(7,25,58,0.78);color:#fff;">
                                    <?= (int)$mc['product_count'] ?> <?= (int)$mc['product_count'] === 1 ? 'product' : 'products' ?>
                                </span>
                                <?php if ($mc['preview_url'] !== ''): ?>
                                    <span class="badge rounded-pill position-absolute top-0 end-0 m-2" style="background:#047857;color:#fff;">Custom Photo</span>
                                <?php endif; ?>
                            </div>
                            <div class="p-3 d-flex flex-column flex-grow-1">
                                <h2 class="h6 fw-bold mb-1"><?= h($mc['name']) ?></h2>
                                <p class="small text-muted mb-3">
                                    <?= $mc['description'] !== '' ? h($mc['description']) : 'No custom description yet — click Edit to add a title photo or description.' ?>
                                </p>
                                <div class="mt-auto d-flex flex-wrap gap-2">
                                    <button type="button"
                                            class="btn btn-gv-primary btn-sm flex-grow-1 assign-cat-products-btn"
                                            data-cat-name="<?= h($mc['name']) ?>">
                                        <i class="bi bi-plus-circle me-1"></i>Add Products
                                    </button>
                                    <button type="button"
                                            class="btn btn-gv-soft btn-sm edit-category-btn"
                                            data-cat='<?= h(json_encode($mcPayload, JSON_UNESCAPED_SLASHES)) ?>'
                                            title="Edit Title & Photo">
                                        <i class="bi bi-pencil-square text-primary"></i> Edit
                                    </button>
                                    <?php if (strtolower($mc['name']) !== 'general'): ?>
                                        <form method="POST" action="index.php?tab=categories&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>" onsubmit="return confirm('Delete this category? Products in it will move to General.');">
                                            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                                            <input type="hidden" name="action" value="delete_category">
                                            <input type="hidden" name="category_id" value="<?= (int)$mc['id'] ?>">
                                            <input type="hidden" name="category_name" value="<?= h($mc['name']) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-circle" style="width:34px;height:34px;" title="Delete Category">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Modal: Add / Edit Category Title, Photo & Description -->
            <div class="modal fade" id="categoryModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg" style="border-radius: 22px;">
                        <div class="modal-header border-0 pb-0">
                            <h5 class="modal-title fw-bold" id="catModalTitle">Edit Category</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <form method="POST" action="index.php?tab=categories&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>" enctype="multipart/form-data" id="categoryModalForm">
                                <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                                <input type="hidden" name="action" value="save_category">
                                <input type="hidden" name="category_id" id="catModalId" value="0">
                                <input type="hidden" name="original_name" id="catModalOrigName" value="">

                                <div class="mb-3 text-center">
                                    <img id="catModalPreview" src="" alt="Category Preview" class="rounded-4 border w-100 object-fit-cover mb-2 d-none" style="max-height: 170px;">
                                    <label class="studio-label text-start"><i class="bi bi-image-fill"></i>Category Cover Photo</label>
                                    <input type="file" name="category_image_file" id="catModalFile" class="form-control form-control-sm mb-2" accept="image/*">
                                    <input type="url" name="category_image_url" id="catModalImgUrl" class="form-control form-control-sm" placeholder="Or paste a cover photo URL">
                                    <div class="form-check text-start mt-2 d-none" id="catRemoveImgWrap">
                                        <input class="form-check-input" type="checkbox" name="remove_category_image" id="catRemoveImgCheck" value="1">
                                        <label class="form-check-label small text-danger" for="catRemoveImgCheck">Remove custom cover photo</label>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="studio-label"><i class="bi bi-tag-fill"></i>Category Title *</label>
                                    <input type="text" name="category_name" id="catModalName" class="form-control rounded-3" required placeholder="e.g. Oversized Hoodies">
                                    <div class="form-text" style="font-size:0.72rem;">Renaming updates all products in this category automatically.</div>
                                </div>

                                <div class="mb-4">
                                    <label class="studio-label"><i class="bi bi-card-text"></i>Short Description (Optional)</label>
                                    <textarea name="category_description" id="catModalDesc" rows="2" class="form-control rounded-3" placeholder="Shown on your store's Categories page..."></textarea>
                                </div>

                                <button type="submit" class="btn btn-gv-primary w-100 py-2">
                                    <i class="bi bi-check2-circle me-1"></i>Save Category
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal: Add / Assign Products to Category -->
            <div class="modal fade" id="assignCategoryProductsModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content border-0 shadow-lg" style="border-radius: 22px;">
                        <div class="modal-header border-0 pb-0">
                            <div>
                                <h5 class="modal-title fw-bold mb-0" id="assignCatModalTitle">Add Products to Category</h5>
                                <div class="small text-muted">Select existing products or create a new one in this category</div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="d-flex gap-2 mb-3">
                                <input type="search" id="assignProdSearch" class="form-control form-control-sm rounded-pill px-3" placeholder="Filter products...">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 text-nowrap fw-semibold" id="createNewProdInCatBtn">
                                    <i class="bi bi-plus-lg me-1"></i>New Product
                                </button>
                            </div>

                            <form method="POST" action="index.php?tab=categories&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>" id="assignCatProductsForm">
                                <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                                <input type="hidden" name="action" value="assign_category_products">
                                <input type="hidden" name="category_name" id="assignCatNameInput" value="">

                                <?php if (empty($products)): ?>
                                    <div class="text-center py-4 small text-muted">
                                        No products in your store yet. Click <strong>+ New Product</strong> above to create your first product in this category!
                                    </div>
                                <?php else: ?>
                                    <div class="d-flex flex-column gap-2 mb-3" id="assignProdList" style="max-height: 330px; overflow-y: auto;">
                                        <?php foreach ($products as $ap):
                                            $apThumb = assetUrl($ap['image_path'], '../') ?: 'https://placehold.co/100x100/EBF2FF/003B95?text=IMG';
                                        ?>
                                            <label class="assign-prod-row d-flex align-items-center gap-2 p-2 rounded-3 border bg-white"
                                                   data-name="<?= h(strtolower($ap['name'])) ?>"
                                                   data-current-cat="<?= h(strtolower(trim((string)$ap['category']))) ?>"
                                                   style="cursor:pointer;">
                                                <input class="form-check-input m-0 flex-shrink-0 assign-prod-cb" type="checkbox"
                                                       name="product_ids[]" value="<?= (int)$ap['id'] ?>">
                                                <img src="<?= h($apThumb) ?>" alt="" class="rounded-2 object-fit-cover flex-shrink-0" style="width:40px;height:40px;">
                                                <div class="min-w-0 flex-grow-1">
                                                    <div class="fw-semibold small text-truncate"><?= h($ap['name']) ?></div>
                                                    <div class="text-muted" style="font-size:0.72rem;">
                                                        <?= formatINR((float)$ap['price']) ?> · Currently: <strong><?= h($ap['category']) ?></strong>
                                                    </div>
                                                </div>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <button type="submit" class="btn btn-gv-primary w-100 py-2">
                                    <i class="bi bi-check2-circle me-1"></i>Save Products to Category
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <script>
                window.addEventListener('DOMContentLoaded', function () {
                    const modalEl = document.getElementById('categoryModal');
                    const catModal = modalEl ? new bootstrap.Modal(modalEl) : null;
                    const assignEl = document.getElementById('assignCategoryProductsModal');
                    const assignModal = assignEl ? new bootstrap.Modal(assignEl) : null;
                    const preview  = document.getElementById('catModalPreview');
                    const fileIn   = document.getElementById('catModalFile');
                    const rmWrap   = document.getElementById('catRemoveImgWrap');
                    const rmCheck  = document.getElementById('catRemoveImgCheck');
                    let currentAssignCat = '';

                    document.querySelectorAll('.assign-cat-products-btn').forEach((btn) => {
                        btn.addEventListener('click', () => {
                            currentAssignCat = btn.dataset.catName || '';
                            document.getElementById('assignCatModalTitle').textContent = 'Products in "' + currentAssignCat + '"';
                            document.getElementById('assignCatNameInput').value = currentAssignCat;
                            const targetLower = currentAssignCat.toLowerCase();
                            document.querySelectorAll('.assign-prod-row').forEach((row) => {
                                row.classList.remove('d-none');
                                const cb = row.querySelector('.assign-prod-cb');
                                if (cb) cb.checked = (row.dataset.currentCat === targetLower);
                            });
                            const sIn = document.getElementById('assignProdSearch');
                            if (sIn) sIn.value = '';
                            assignModal?.show();
                        });
                    });

                    document.getElementById('assignProdSearch')?.addEventListener('input', (e) => {
                        const q = e.target.value.trim().toLowerCase();
                        document.querySelectorAll('.assign-prod-row').forEach((row) => {
                            row.classList.toggle('d-none', q !== '' && !row.dataset.name.includes(q));
                        });
                    });

                    document.getElementById('createNewProdInCatBtn')?.addEventListener('click', () => {
                        assignModal?.hide();
                        document.getElementById('openAddProductBtn')?.click();
                        const catInput = document.getElementById('drawerCategory');
                        if (catInput && currentAssignCat) catInput.value = currentAssignCat;
                    });

                    document.getElementById('openAddCategoryBtn')?.addEventListener('click', () => {
                        document.getElementById('catModalTitle').textContent = 'Add New Category';
                        document.getElementById('categoryModalForm').reset();
                        document.getElementById('catModalId').value = '0';
                        document.getElementById('catModalOrigName').value = '';
                        preview.src = '';
                        preview.classList.add('d-none');
                        rmWrap.classList.add('d-none');
                        catModal?.show();
                    });

                    document.querySelectorAll('.edit-category-btn').forEach((btn) => {
                        btn.addEventListener('click', () => {
                            const c = JSON.parse(btn.dataset.cat);
                            document.getElementById('catModalTitle').textContent = 'Edit Category';
                            document.getElementById('categoryModalForm').reset();
                            document.getElementById('catModalId').value = c.id;
                            document.getElementById('catModalOrigName').value = c.name;
                            document.getElementById('catModalName').value = c.name;
                            document.getElementById('catModalDesc').value = c.description || '';
                            document.getElementById('catModalImgUrl').value = /^https?:\/\//i.test(c.image_path || '') ? c.image_path : '';
                            if (c.preview_url) {
                                preview.src = c.preview_url;
                                preview.classList.remove('d-none');
                            } else {
                                preview.classList.add('d-none');
                            }
                            rmWrap.classList.toggle('d-none', !c.has_custom);
                            if (rmCheck) rmCheck.checked = false;
                            catModal?.show();
                        });
                    });

                    fileIn?.addEventListener('change', () => {
                        const f = fileIn.files[0];
                        if (!f) return;
                        const reader = new FileReader();
                        reader.onload = (ev) => {
                            preview.src = ev.target.result;
                            preview.classList.remove('d-none');
                        };
                        reader.readAsDataURL(f);
                    });
                });
            </script>
        <?php elseif ($tab === 'orders'):
            $orderStatuses  = getOrderStatuses();
            $unopenedCount  = 0;
            $unshippedCount = 0;
            $shippedCount   = 0;
            $deliveredCount = 0;
            foreach ($vendorOrders as $vo) {
                if (empty($vo['is_opened']) && $vo['status'] !== 'cancelled') $unopenedCount++;
                if (in_array($vo['status'], ['placed', 'confirmed', 'packed'], true)) $unshippedCount++;
                if (in_array($vo['status'], ['shipped', 'out_for_delivery'], true)) $shippedCount++;
                if ($vo['status'] === 'delivered') $deliveredCount++;
            }
        ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <div>
                    <h1 class="h4 fw-bold mb-1">Buyer Orders &amp; Fulfillment</h1>
                    <p class="text-muted small mb-0">Click any order row to inspect full details, mark as opened, and update shipping or tracking.</p>
                </div>
                <span class="badge rounded-pill px-3 py-2" style="background:#FFF2E6;color:#C2410C;">
                    <i class="bi bi-broadcast me-1"></i>Courier Tracking API (Demo Mode)
                </span>
            </div>

            <!-- Orders KPI Strip -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="studio-card p-3 h-100">
                        <div class="small text-muted fw-semibold mb-1">New / Unopened</div>
                        <div class="h4 fw-bold mb-0" style="color:#DC2626;" id="kpiUnopenedCount"><?= $unopenedCount ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="studio-card p-3 h-100">
                        <div class="small text-muted fw-semibold mb-1">Unshipped (To Ship)</div>
                        <div class="h4 fw-bold mb-0" style="color:#FF7A00;"><?= $unshippedCount ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="studio-card p-3 h-100">
                        <div class="small text-muted fw-semibold mb-1">Shipped / In Transit</div>
                        <div class="h4 fw-bold mb-0" style="color:#003B95;"><?= $shippedCount ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="studio-card p-3 h-100">
                        <div class="small text-muted fw-semibold mb-1">Order Revenue</div>
                        <div class="h4 fw-bold mb-0 text-success"><?= formatINR($totalOrderRevenue) ?></div>
                    </div>
                </div>
            </div>

            <?php if (empty($vendorOrders)): ?>
                <div class="studio-card p-5 text-center">
                    <i class="bi bi-bag-check fs-1 text-muted opacity-50 d-block mb-2"></i>
                    <h2 class="h5 fw-bold mb-1">No Orders Yet</h2>
                    <p class="text-muted small mb-0">When buyers place orders on your storefront, they will appear here as Unopened orders ready for fulfillment.</p>
                </div>
            <?php else: ?>
                <div class="studio-card overflow-hidden">
                    <!-- Filter Chips + Search Bar -->
                    <div class="p-3 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2" style="background:#FAFBFD;">
                        <div class="d-flex flex-wrap gap-1" id="orderFilterChips">
                            <button type="button" class="filter-chip active" data-ofilter="all">All (<?= count($vendorOrders) ?>)</button>
                            <button type="button" class="filter-chip" data-ofilter="unopened">
                                <span class="d-inline-block rounded-circle me-1" style="width:7px;height:7px;background:#FF7A00;"></span>Unopened (<span id="chipUnopenedCount"><?= $unopenedCount ?></span>)
                            </button>
                            <button type="button" class="filter-chip" data-ofilter="unshipped">Unshipped (<?= $unshippedCount ?>)</button>
                            <button type="button" class="filter-chip" data-ofilter="shipped">Shipped (<?= $shippedCount ?>)</button>
                            <button type="button" class="filter-chip" data-ofilter="delivered">Delivered (<?= $deliveredCount ?>)</button>
                        </div>
                        <div class="position-relative" style="min-width: 220px; flex: 1 1 220px; max-width: 300px;">
                            <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted small"></i>
                            <input type="search" id="orderListSearch" class="form-control form-control-sm rounded-pill ps-5 bg-white" placeholder="Search Order ID, buyer, item...">
                        </div>
                    </div>

                    <!-- Compact Scalable List View -->
                    <div class="list-group list-group-flush" id="ordersListContainer">
                        <?php foreach ($vendorOrders as $ord):
                            $stMeta      = getOrderStatusMeta($ord['status']);
                            $isUnopened  = empty($ord['is_opened']) && $ord['status'] !== 'cancelled';
                            $isUnshipped = in_array($ord['status'], ['placed', 'confirmed', 'packed'], true);
                            $isShipped   = in_array($ord['status'], ['shipped', 'out_for_delivery'], true);
                            $itemNames   = array_map(fn($it) => (int)$it['quantity'] . '× ' . $it['product_name'], $ord['items']);
                            $itemSummary = implode(', ', $itemNames);
                            $ordPayload  = [
                                'id'               => (int)$ord['id'],
                                'order_code'       => $ord['order_code'],
                                'status'           => $ord['status'],
                                'status_label'     => $stMeta['label'],
                                'status_bg'        => $stMeta['bg'],
                                'status_color'     => $stMeta['color'],
                                'is_opened'        => !empty($ord['is_opened']) ? 1 : 0,
                                'buyer_name'       => $ord['buyer_name'],
                                'buyer_phone'      => $ord['buyer_phone'],
                                'buyer_email'      => $ord['buyer_email'] ?? '',
                                'full_address'     => trim($ord['shipping_address'] . (!empty($ord['city']) ? ', ' . $ord['city'] : '') . (!empty($ord['state']) ? ', ' . $ord['state'] : '') . (!empty($ord['pincode']) ? ' - ' . $ord['pincode'] : '')),
                                'payment_method'   => strtoupper($ord['payment_method'] ?: 'COD'),
                                'total_formatted'  => formatINR((float)$ord['total_amount']),
                                'courier_name'     => $ord['courier_name'] ?? '',
                                'tracking_number'  => $ord['tracking_number'] ?? '',
                                'tracking_note'    => $ord['tracking_note'] ?? '',
                                'created_at'       => !empty($ord['created_at']) ? date('d M Y, h:i A', strtotime($ord['created_at'])) : '',
                                'track_url'        => '../track.php?order=' . urlencode($ord['order_code']) . '&store=' . urlencode($vendor['subdomain']),
                                'items'            => array_map(fn($it) => [
                                    'name'    => $it['product_name'],
                                    'qty'     => (int)$it['quantity'],
                                    'options' => $it['selected_options'] ?? '',
                                    'total'   => formatINR((float)$it['unit_price'] * (int)$it['quantity']),
                                ], $ord['items']),
                            ];
                        ?>
                            <div class="list-group-item list-group-item-action px-3 py-3 order-list-row"
                                 style="cursor:pointer;<?= $isUnopened ? 'background:#FFFBF5;border-left:4px solid #FF7A00;' : '' ?>"
                                 data-order-id="<?= (int)$ord['id'] ?>"
                                 data-unopened="<?= $isUnopened ? '1' : '0' ?>"
                                 data-unshipped="<?= $isUnshipped ? '1' : '0' ?>"
                                 data-shipped="<?= $isShipped ? '1' : '0' ?>"
                                 data-delivered="<?= $ord['status'] === 'delivered' ? '1' : '0' ?>"
                                 data-search="<?= h(strtolower($ord['order_code'] . ' ' . $ord['buyer_name'] . ' ' . $ord['buyer_phone'] . ' ' . $itemSummary)) ?>"
                                 data-order='<?= h(json_encode($ordPayload, JSON_UNESCAPED_SLASHES)) ?>'>
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
                                        <div class="min-w-0">
                                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                <span class="fw-bold font-monospace small text-primary"><?= h($ord['order_code']) ?></span>
                                                <?php if ($isUnopened): ?>
                                                    <span class="badge rounded-pill unopened-pill" style="background:#FF7A00;color:#fff;font-size:0.65rem;">UNOPENED</span>
                                                <?php endif; ?>
                                                <span class="badge rounded-pill" style="background:<?= $stMeta['bg'] ?>;color:<?= $stMeta['color'] ?>;font-size:0.7rem;">
                                                    <i class="bi <?= $stMeta['icon'] ?> me-1"></i><?= h($stMeta['label']) ?>
                                                </span>
                                                <span class="text-muted" style="font-size:0.72rem;"><?= !empty($ord['created_at']) ? date('d M, h:i A', strtotime($ord['created_at'])) : '' ?></span>
                                            </div>
                                            <div class="small text-dark fw-semibold text-truncate">
                                                <?= h($ord['buyer_name']) ?>
                                                <?php if (!empty($ord['city'])): ?>
                                                    <span class="text-muted fw-normal">· <?= h($ord['city']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-muted text-truncate" style="font-size:0.76rem;max-width:520px;">
                                                <?= h($itemSummary) ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="d-flex align-items-center gap-3 flex-shrink-0 ms-auto">
                                        <div class="text-end">
                                            <div class="fw-bold small text-dark"><?= formatINR((float)$ord['total_amount']) ?></div>
                                            <div class="text-muted text-uppercase" style="font-size:0.68rem;"><?= h($ord['payment_method']) ?></div>
                                        </div>
                                        <button type="button" class="btn btn-gv-soft btn-sm px-3 open-order-btn">
                                            Manage <i class="bi bi-chevron-right ms-1"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div id="ordersEmptyFilter" class="text-center py-5 small text-muted d-none">
                        No orders match this filter.
                    </div>
                </div>

                <!-- Slide-Over Order Details & Shipping Drawer -->
                <div class="offcanvas offcanvas-end studio-drawer" tabindex="-1" id="orderDetailDrawer" aria-labelledby="orderDrawerCode">
                    <div class="offcanvas-header border-bottom" style="background:#FAFBFD;">
                        <div>
                            <h5 class="offcanvas-title fw-bold font-monospace text-primary mb-0" id="orderDrawerCode">SB-2026-0000</h5>
                            <div class="small text-muted" id="orderDrawerDate"></div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
                    </div>
                    <div class="offcanvas-body">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <span id="orderDrawerStatusBadge" class="badge rounded-pill px-3 py-2"></span>
                            <a href="#" target="_blank" id="orderDrawerTrackLink" class="btn btn-gv-soft btn-sm">
                                <i class="bi bi-truck me-1"></i>Buyer Track View
                            </a>
                        </div>

                        <div class="p-3 rounded-4 border mb-3" style="background:#FAFBFD;">
                            <div class="small fw-bold text-uppercase text-muted mb-1">Buyer &amp; Shipping Address</div>
                            <div class="fw-bold small" id="orderDrawerBuyer"></div>
                            <div class="small text-muted" id="orderDrawerContact"></div>
                            <div class="small text-muted mt-1" id="orderDrawerAddr"></div>
                        </div>

                        <div class="mb-3">
                            <div class="small fw-bold text-uppercase text-muted mb-2">Ordered Items</div>
                            <div id="orderDrawerItems" class="d-flex flex-column gap-2 mb-2"></div>
                            <div class="d-flex justify-content-between align-items-center pt-2 border-top small">
                                <span class="text-muted">Total (<span id="orderDrawerPay"></span>)</span>
                                <span class="fw-bold fs-6 text-primary" id="orderDrawerTotal"></span>
                            </div>
                        </div>

                        <form method="POST" action="index.php?tab=orders&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>" class="p-3 rounded-4 border" style="background:#F8FAFF;">
                            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                            <input type="hidden" name="action" value="update_order_status">
                            <input type="hidden" name="order_id" id="odOrderId" value="">

                            <div class="fw-bold small mb-2"><i class="bi bi-truck text-primary me-1"></i>Update Order &amp; Tracking</div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold mb-1">Order Status</label>
                                <select name="status" id="odStatus" class="form-select form-select-sm rounded-3">
                                    <?php foreach ($orderStatuses as $sk => $sm): ?>
                                        <option value="<?= h($sk) ?>"><?= h($sm['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold mb-1">Courier Partner (Demo API)</label>
                                <select name="courier_name" id="odCourier" class="form-select form-select-sm rounded-3">
                                    <option value="">-- Select Courier --</option>
                                    <option value="Delhivery Express (Demo API)">Delhivery Express (Demo API)</option>
                                    <option value="BlueDart Air (Demo API)">BlueDart Air (Demo API)</option>
                                    <option value="Shiprocket Surface (Demo API)">Shiprocket Surface (Demo API)</option>
                                    <option value="Xpressbees Priority (Demo API)">Xpressbees Priority (Demo API)</option>
                                    <option value="DTDC Standard (Demo API)">DTDC Standard (Demo API)</option>
                                </select>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small fw-semibold mb-1">Tracking / AWB Number</label>
                                <input type="text" name="tracking_number" id="odTracking" class="form-control form-control-sm rounded-3 font-monospace" placeholder="Auto-generated when Shipped">
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold mb-1">Shipment Note for Buyer</label>
                                <input type="text" name="tracking_note" id="odNote" class="form-control form-control-sm rounded-3" placeholder="e.g. Dispatched from warehouse">
                            </div>

                            <button type="submit" class="btn btn-gv-primary w-100 py-2">
                                <i class="bi bi-check2-circle me-1"></i>Save Order &amp; Tracking
                            </button>
                        </form>
                    </div>
                </div>

                <script>
                    window.addEventListener('DOMContentLoaded', function () {
                        const drawerEl = document.getElementById('orderDetailDrawer');
                        const odDrawer = drawerEl ? new bootstrap.Offcanvas(drawerEl) : null;
                        const csrfTok  = <?= json_encode($token) ?>;
                        const rows     = document.querySelectorAll('.order-list-row');
                        const emptyEl  = document.getElementById('ordersEmptyFilter');
                        let activeOrderFilter = 'all';

                        function applyOrderFilters() {
                            const q = (document.getElementById('orderListSearch')?.value || '').trim().toLowerCase();
                            let shown = 0;
                            rows.forEach((row) => {
                                const matchText = !q || row.dataset.search.includes(q);
                                let matchChip = true;
                                if (activeOrderFilter === 'unopened')  matchChip = row.dataset.unopened === '1';
                                if (activeOrderFilter === 'unshipped') matchChip = row.dataset.unshipped === '1';
                                if (activeOrderFilter === 'shipped')   matchChip = row.dataset.shipped === '1';
                                if (activeOrderFilter === 'delivered') matchChip = row.dataset.delivered === '1';
                                const vis = matchText && matchChip;
                                row.classList.toggle('d-none', !vis);
                                if (vis) shown++;
                            });
                            emptyEl?.classList.toggle('d-none', shown > 0);
                        }

                        document.querySelectorAll('#orderFilterChips .filter-chip').forEach((chip) => {
                            chip.addEventListener('click', () => {
                                document.querySelectorAll('#orderFilterChips .filter-chip').forEach((c) => c.classList.remove('active'));
                                chip.classList.add('active');
                                activeOrderFilter = chip.dataset.ofilter;
                                applyOrderFilters();
                            });
                        });
                        document.getElementById('orderListSearch')?.addEventListener('input', applyOrderFilters);

                        rows.forEach((row) => {
                            row.addEventListener('click', () => {
                                const ord = JSON.parse(row.dataset.order);
                                document.getElementById('orderDrawerCode').textContent = ord.order_code;
                                document.getElementById('orderDrawerDate').textContent = ord.created_at;
                                const stEl = document.getElementById('orderDrawerStatusBadge');
                                stEl.textContent = ord.status_label;
                                stEl.style.background = ord.status_bg;
                                stEl.style.color = ord.status_color;
                                document.getElementById('orderDrawerTrackLink').href = ord.track_url;
                                document.getElementById('orderDrawerBuyer').textContent = ord.buyer_name;
                                document.getElementById('orderDrawerContact').textContent = ord.buyer_phone + (ord.buyer_email ? ' · ' + ord.buyer_email : '');
                                document.getElementById('orderDrawerAddr').textContent = ord.full_address;
                                document.getElementById('orderDrawerPay').textContent = ord.payment_method;
                                document.getElementById('orderDrawerTotal').textContent = ord.total_formatted;

                                const itemsEl = document.getElementById('orderDrawerItems');
                                itemsEl.innerHTML = '';
                                (ord.items || []).forEach((it) => {
                                    const d = document.createElement('div');
                                    d.className = 'small d-flex justify-content-between bg-light rounded-3 px-2.5 py-2';
                                    d.innerHTML = `<div><strong>${it.qty}&times;</strong> ${it.name}${it.options ? `<div class="text-primary" style="font-size:0.72rem;">${it.options}</div>` : ''}</div><span class="fw-semibold">${it.total}</span>`;
                                    itemsEl.appendChild(d);
                                });

                                document.getElementById('odOrderId').value  = ord.id;
                                document.getElementById('odStatus').value   = ord.status;
                                document.getElementById('odCourier').value  = ord.courier_name || '';
                                document.getElementById('odTracking').value = ord.tracking_number || '';
                                document.getElementById('odNote').value     = ord.tracking_note || '';
                                odDrawer?.show();

                                // Automatically mark unopened order as opened in DB + UI
                                if (row.dataset.unopened === '1') {
                                    row.dataset.unopened = '0';
                                    row.style.background = '';
                                    row.style.borderLeft = '';
                                    row.querySelector('.unopened-pill')?.remove();

                                    ['kpiUnopenedCount', 'chipUnopenedCount'].forEach((elId) => {
                                        const el = document.getElementById(elId);
                                        if (el) el.textContent = String(Math.max(0, Number(el.textContent || 0) - 1));
                                    });

                                    const fd = new FormData();
                                    fd.append('csrf_token', csrfTok);
                                    fd.append('action', 'mark_order_opened');
                                    fd.append('order_id', String(ord.id));
                                    fetch('index.php?tab=orders&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>', { method: 'POST', body: fd }).catch(() => {});
                                }
                            });
                        });
                    });
                </script>
            <?php endif; ?>
        <?php elseif ($tab === 'payments'):
            $payCollectedTotal  = 0.0;
            $payCollectedCount  = 0;
            $payOnlineTotal     = 0.0;
            $payOnlineCount     = 0;
            $payPendingCodTotal = 0.0;
            $payPendingCodCount = 0;
            $payRefundedTotal   = 0.0;
            $payRefundedCount   = 0;
            $paymentRows        = [];

            foreach ($vendorOrders as $ord) {
                $amt         = (float)$ord['total_amount'];
                $rawMethod   = strtolower(trim((string)($ord['payment_method'] ?: 'cod')));
                $isCod       = ($rawMethod === 'cod' || str_contains($rawMethod, 'cash'));
                $isCancelled = ($ord['status'] === 'cancelled');
                $isDelivered = ($ord['status'] === 'delivered');

                if ($isCancelled) {
                    $payState = 'refunded';
                    $payLabel = 'Refunded / Cancelled';
                    $payBg    = '#FEF2F2';
                    $payColor = '#DC2626';
                    $payIcon  = 'bi-arrow-counterclockwise';
                    $payRefundedTotal += $amt;
                    $payRefundedCount++;
                } elseif ($isCod && !$isDelivered) {
                    $payState = 'pending_cod';
                    $payLabel = 'Pending COD';
                    $payBg    = '#FFF2E6';
                    $payColor = '#D95800';
                    $payIcon  = 'bi-hourglass-split';
                    $payPendingCodTotal += $amt;
                    $payPendingCodCount++;
                } else {
                    $payState = 'paid';
                    $payLabel = $isCod ? 'Paid (COD)' : 'Paid';
                    $payBg    = '#ECFDF5';
                    $payColor = '#047857';
                    $payIcon  = 'bi-check-circle-fill';
                    $payCollectedTotal += $amt;
                    $payCollectedCount++;
                    if (!$isCod) {
                        $payOnlineTotal += $amt;
                        $payOnlineCount++;
                    }
                }

                $methodLabel = strtoupper($rawMethod ?: 'COD');
                $methodIcon  = 'bi-cash-coin';
                if (str_contains($rawMethod, 'upi')) {
                    $methodLabel = 'UPI';
                    $methodIcon  = 'bi-phone-fill';
                } elseif (str_contains($rawMethod, 'card')) {
                    $methodLabel = 'Card';
                    $methodIcon  = 'bi-credit-card-2-front-fill';
                } elseif (str_contains($rawMethod, 'net')) {
                    $methodLabel = 'NetBanking';
                    $methodIcon  = 'bi-bank2';
                } elseif ($isCod) {
                    $methodLabel = 'COD';
                    $methodIcon  = 'bi-cash-stack';
                }

                $payRef = 'PAY-' . preg_replace('/^SB-/i', '', (string)$ord['order_code']);
                $stMeta = getOrderStatusMeta($ord['status']);

                $paymentRows[] = [
                    'id'              => (int)$ord['id'],
                    'pay_ref'         => $payRef,
                    'order_code'      => $ord['order_code'],
                    'buyer_name'      => $ord['buyer_name'],
                    'buyer_phone'     => $ord['buyer_phone'],
                    'buyer_email'     => $ord['buyer_email'] ?? '',
                    'method_label'    => $methodLabel,
                    'method_icon'     => $methodIcon,
                    'is_cod'          => $isCod,
                    'pay_state'       => $payState,
                    'pay_label'       => $payLabel,
                    'pay_bg'          => $payBg,
                    'pay_color'       => $payColor,
                    'pay_icon'        => $payIcon,
                    'order_status'    => $stMeta['label'],
                    'order_bg'        => $stMeta['bg'],
                    'order_color'     => $stMeta['color'],
                    'amount'          => $amt,
                    'amount_fmt'      => formatINR($amt),
                    'created_at_fmt'  => !empty($ord['created_at']) ? date('d M Y, h:i A', strtotime($ord['created_at'])) : '',
                    'items'           => array_map(fn($it) => [
                        'name'    => $it['product_name'],
                        'qty'     => (int)$it['quantity'],
                        'options' => $it['selected_options'] ?? '',
                        'total'   => formatINR((float)$it['unit_price'] * (int)$it['quantity']),
                    ], $ord['items']),
                ];
            }
        ?>
            <!-- CUSTOMER PAYMENTS & TRANSACTIONS SECTION -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h1 class="h4 fw-bold mb-1">Customer Payments</h1>
                    <p class="text-muted small mb-0">Track all completed user payments, prepaid UPI/Card transactions, pending COD collections, and receipts.</p>
                </div>
                <?php if (!empty($paymentRows)): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold" id="exportPaymentsCsvBtn">
                        <i class="bi bi-download me-1"></i>Export CSV
                    </button>
                <?php endif; ?>
            </div>

            <!-- Payment KPI Summary Cards -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="studio-card p-3 h-100">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small text-muted fw-semibold">Total Collected</span>
                            <span class="badge rounded-pill" style="background:#ECFDF5;color:#047857;"><i class="bi bi-check-circle-fill"></i></span>
                        </div>
                        <div class="h4 fw-bold mb-0" style="color:#047857;"><?= formatINR($payCollectedTotal) ?></div>
                        <div class="text-muted" style="font-size:0.74rem;"><?= $payCollectedCount ?> paid transaction<?= $payCollectedCount === 1 ? '' : 's' ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="studio-card p-3 h-100">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small text-muted fw-semibold">Online (UPI / Card)</span>
                            <span class="badge rounded-pill" style="background:#EBF2FF;color:#003B95;"><i class="bi bi-credit-card-2-front-fill"></i></span>
                        </div>
                        <div class="h4 fw-bold mb-0" style="color:#003B95;"><?= formatINR($payOnlineTotal) ?></div>
                        <div class="text-muted" style="font-size:0.74rem;"><?= $payOnlineCount ?> prepaid order<?= $payOnlineCount === 1 ? '' : 's' ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="studio-card p-3 h-100">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small text-muted fw-semibold">Pending COD</span>
                            <span class="badge rounded-pill" style="background:#FFF2E6;color:#D95800;"><i class="bi bi-cash-stack"></i></span>
                        </div>
                        <div class="h4 fw-bold mb-0" style="color:#D95800;"><?= formatINR($payPendingCodTotal) ?></div>
                        <div class="text-muted" style="font-size:0.74rem;"><?= $payPendingCodCount ?> awaiting delivery</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="studio-card p-3 h-100">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small text-muted fw-semibold">Cancelled / Refunded</span>
                            <span class="badge rounded-pill" style="background:#FEF2F2;color:#DC2626;"><i class="bi bi-arrow-counterclockwise"></i></span>
                        </div>
                        <div class="h4 fw-bold mb-0 text-danger"><?= formatINR($payRefundedTotal) ?></div>
                        <div class="text-muted" style="font-size:0.74rem;"><?= $payRefundedCount ?> cancelled order<?= $payRefundedCount === 1 ? '' : 's' ?></div>
                    </div>
                </div>
            </div>

            <?php if (empty($paymentRows)): ?>
                <div class="studio-card p-5 text-center">
                    <i class="bi bi-wallet2 display-4 text-muted"></i>
                    <h2 class="h5 fw-bold mt-3">No customer payments recorded yet</h2>
                    <p class="text-muted small mb-3">Once buyers place orders via UPI, Card, or Cash on Delivery on your storefront, every transaction and receipt will appear here.</p>
                    <a href="../index.php?store=<?= urlencode($vendor['subdomain'] ?? '') ?><?= $isAdminDemo ? '&preview=demo' : '' ?>" target="_blank" class="btn btn-gv-primary rounded-pill px-4">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Open Storefront
                    </a>
                </div>
            <?php else: ?>
                <!-- Filter Chips & Search Bar -->
                <div class="studio-card p-3 mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="d-flex flex-wrap gap-2" id="paymentFilterBar">
                            <button type="button" class="btn btn-sm rounded-pill fw-semibold px-3 pay-filter-btn active" data-filter="all" style="background:#003B95;color:#fff;">
                                All (<?= count($paymentRows) ?>)
                            </button>
                            <button type="button" class="btn btn-sm rounded-pill fw-semibold px-3 pay-filter-btn" data-filter="paid" style="background:#ECFDF5;color:#047857;border:1px solid #A7F3D0;">
                                Paid (<?= $payCollectedCount ?>)
                            </button>
                            <button type="button" class="btn btn-sm rounded-pill fw-semibold px-3 pay-filter-btn" data-filter="online" style="background:#EBF2FF;color:#003B95;border:1px solid #BFD4FF;">
                                Online (<?= $payOnlineCount ?>)
                            </button>
                            <button type="button" class="btn btn-sm rounded-pill fw-semibold px-3 pay-filter-btn" data-filter="pending_cod" style="background:#FFF2E6;color:#D95800;border:1px solid #FDBA74;">
                                Pending COD (<?= $payPendingCodCount ?>)
                            </button>
                            <button type="button" class="btn btn-sm rounded-pill fw-semibold px-3 pay-filter-btn" data-filter="refunded" style="background:#FEF2F2;color:#DC2626;border:1px solid #FECACA;">
                                Refunded / Cancelled (<?= $payRefundedCount ?>)
                            </button>
                        </div>
                        <div style="min-width: 220px; flex: 1; max-width: 300px;">
                            <input type="search" id="paymentSearchInput" class="form-control form-control-sm rounded-pill px-3" placeholder="Search PAY ref, order, buyer, UPI...">
                        </div>
                    </div>
                </div>

                <!-- Payments Table -->
                <div class="studio-card overflow-hidden">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="paymentsTable">
                            <thead style="background:#F8FAFC;font-size:0.74rem;text-transform:uppercase;letter-spacing:0.04em;color:#64748B;">
                                <tr>
                                    <th class="ps-3 py-3">Payment Ref / Order</th>
                                    <th class="py-3">Customer</th>
                                    <th class="py-3">Method</th>
                                    <th class="py-3">Payment Status</th>
                                    <th class="py-3">Order Status</th>
                                    <th class="py-3 text-end">Amount</th>
                                    <th class="pe-3 py-3 text-end">Receipt</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($paymentRows as $pr): ?>
                                    <tr class="payment-row"
                                        data-state="<?= h($pr['pay_state']) ?>"
                                        data-online="<?= !$pr['is_cod'] && $pr['pay_state'] === 'paid' ? '1' : '0' ?>"
                                        data-search="<?= h(strtolower($pr['pay_ref'] . ' ' . $pr['order_code'] . ' ' . $pr['buyer_name'] . ' ' . $pr['buyer_phone'] . ' ' . $pr['method_label'])) ?>"
                                        data-payment='<?= h(json_encode($pr, JSON_UNESCAPED_SLASHES)) ?>'>
                                        <td class="ps-3 py-3">
                                            <div class="fw-bold font-monospace small" style="color:#003B95;"><?= h($pr['pay_ref']) ?></div>
                                            <div class="text-muted" style="font-size:0.74rem;">
                                                Order <span class="font-monospace fw-semibold"><?= h($pr['order_code']) ?></span> · <?= h($pr['created_at_fmt']) ?>
                                            </div>
                                        </td>
                                        <td class="py-3">
                                            <div class="fw-semibold small text-dark"><?= h($pr['buyer_name']) ?></div>
                                            <div class="text-muted" style="font-size:0.74rem;"><?= h($pr['buyer_phone']) ?></div>
                                        </td>
                                        <td class="py-3">
                                            <span class="badge rounded-pill bg-light text-dark border px-2 py-1" style="font-size:0.74rem;">
                                                <i class="bi <?= h($pr['method_icon']) ?> me-1 text-primary"></i><?= h($pr['method_label']) ?>
                                            </span>
                                        </td>
                                        <td class="py-3">
                                            <span class="badge rounded-pill px-2 py-1" style="background:<?= h($pr['pay_bg']) ?>;color:<?= h($pr['pay_color']) ?>;font-size:0.74rem;">
                                                <i class="bi <?= h($pr['pay_icon']) ?> me-1"></i><?= h($pr['pay_label']) ?>
                                            </span>
                                        </td>
                                        <td class="py-3">
                                            <span class="badge rounded-pill px-2 py-1" style="background:<?= h($pr['order_bg']) ?>;color:<?= h($pr['order_color']) ?>;font-size:0.72rem;">
                                                <?= h($pr['order_status']) ?>
                                            </span>
                                        </td>
                                        <td class="py-3 text-end fw-bold" style="color:#07193A;">
                                            <?= h($pr['amount_fmt']) ?>
                                        </td>
                                        <td class="pe-3 py-3 text-end">
                                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 view-receipt-btn" style="font-size:0.74rem;">
                                                <i class="bi bi-receipt me-1"></i>View
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div id="paymentsEmptyFilter" class="p-4 text-center text-muted small d-none">
                        No payment transactions match the current filter or search query.
                    </div>
                </div>

                <!-- Payment Receipt Modal -->
                <div class="modal fade" id="paymentReceiptModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content rounded-4 border-0 shadow-lg">
                            <div class="modal-header border-bottom">
                                <div>
                                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-receipt-cutoff me-2 text-primary"></i>Payment Receipt</h5>
                                    <div class="small text-muted font-monospace" id="rcptRefLine"></div>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body" id="rcptPrintableArea">
                                <div class="d-flex justify-content-between align-items-center p-3 rounded-3 mb-3" style="background:#F8FAFC;border:1px solid #E2E8F0;">
                                    <div>
                                        <div class="text-muted" style="font-size:0.72rem;">AMOUNT</div>
                                        <div class="h4 fw-bold mb-0" id="rcptAmount" style="color:#07193A;"></div>
                                    </div>
                                    <span id="rcptStatusBadge" class="badge rounded-pill px-3 py-2"></span>
                                </div>

                                <div class="row g-2 small mb-3">
                                    <div class="col-6">
                                        <div class="text-muted" style="font-size:0.72rem;">CUSTOMER</div>
                                        <div class="fw-semibold" id="rcptBuyer"></div>
                                        <div class="text-muted" id="rcptContact" style="font-size:0.76rem;"></div>
                                    </div>
                                    <div class="col-6">
                                        <div class="text-muted" style="font-size:0.72rem;">PAYMENT METHOD</div>
                                        <div class="fw-semibold" id="rcptMethod"></div>
                                        <div class="text-muted" id="rcptDate" style="font-size:0.76rem;"></div>
                                    </div>
                                </div>

                                <div class="border-top pt-3">
                                    <div class="text-muted fw-bold mb-2" style="font-size:0.72rem;letter-spacing:0.04em;">ITEMS PAID FOR</div>
                                    <div id="rcptItemsList" class="d-flex flex-column gap-2"></div>
                                </div>
                            </div>
                            <div class="modal-footer border-top">
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">Close</button>
                                <button type="button" class="btn btn-sm btn-gv-primary rounded-pill px-3" id="printReceiptBtn">
                                    <i class="bi bi-printer me-1"></i>Print Receipt
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <script>
                    document.addEventListener('DOMContentLoaded', () => {
                        const rows = Array.from(document.querySelectorAll('.payment-row'));
                        const filterBtns = document.querySelectorAll('.pay-filter-btn');
                        const searchInput = document.getElementById('paymentSearchInput');
                        const emptyEl = document.getElementById('paymentsEmptyFilter');
                        let activeFilter = 'all';
                        let searchQ = '';

                        function applyPaymentFilters() {
                            let visible = 0;
                            rows.forEach((tr) => {
                                const st = tr.dataset.state || '';
                                const isOnline = tr.dataset.online === '1';
                                const matchFilter = activeFilter === 'all'
                                    || (activeFilter === 'online' ? isOnline : st === activeFilter);
                                const matchSearch = !searchQ || (tr.dataset.search || '').includes(searchQ);
                                const show = matchFilter && matchSearch;
                                tr.classList.toggle('d-none', !show);
                                if (show) visible++;
                            });
                            emptyEl?.classList.toggle('d-none', visible > 0);
                        }

                        filterBtns.forEach((btn) => {
                            btn.addEventListener('click', () => {
                                filterBtns.forEach((b) => {
                                    b.classList.remove('active');
                                    b.style.boxShadow = '';
                                });
                                btn.classList.add('active');
                                btn.style.boxShadow = '0 0 0 2px #003B95';
                                activeFilter = btn.dataset.filter || 'all';
                                applyPaymentFilters();
                            });
                        });

                        searchInput?.addEventListener('input', (e) => {
                            searchQ = e.target.value.trim().toLowerCase();
                            applyPaymentFilters();
                        });

                        // Receipt Modal
                        const rcptModalEl = document.getElementById('paymentReceiptModal');
                        const rcptModal = rcptModalEl ? new bootstrap.Modal(rcptModalEl) : null;
                        document.querySelectorAll('.view-receipt-btn').forEach((btn) => {
                            btn.addEventListener('click', () => {
                                const tr = btn.closest('.payment-row');
                                if (!tr) return;
                                const p = JSON.parse(tr.dataset.payment || '{}');
                                document.getElementById('rcptRefLine').textContent = `${p.pay_ref} · Order ${p.order_code}`;
                                document.getElementById('rcptAmount').textContent = p.amount_fmt || '';
                                const stBadge = document.getElementById('rcptStatusBadge');
                                stBadge.textContent = p.pay_label || '';
                                stBadge.style.background = p.pay_bg || '#EEF4FF';
                                stBadge.style.color = p.pay_color || '#003B95';
                                document.getElementById('rcptBuyer').textContent = p.buyer_name || '';
                                document.getElementById('rcptContact').textContent = [p.buyer_phone, p.buyer_email].filter(Boolean).join(' · ');
                                document.getElementById('rcptMethod').textContent = p.method_label || '';
                                document.getElementById('rcptDate').textContent = p.created_at_fmt || '';
                                const itemsEl = document.getElementById('rcptItemsList');
                                itemsEl.innerHTML = '';
                                (p.items || []).forEach((it) => {
                                    const line = document.createElement('div');
                                    line.className = 'd-flex justify-content-between align-items-center small py-1 border-bottom';
                                    line.innerHTML = `<span><strong>${it.qty}×</strong> ${String(it.name).replace(/</g, '&lt;')}${it.options ? ` <span class="text-muted">(${String(it.options).replace(/</g, '&lt;')})</span>` : ''}</span><span class="fw-semibold">${it.total}</span>`;
                                    itemsEl.appendChild(line);
                                });
                                rcptModal?.show();
                            });
                        });

                        document.getElementById('printReceiptBtn')?.addEventListener('click', () => window.print());

                        // CSV Export
                        document.getElementById('exportPaymentsCsvBtn')?.addEventListener('click', () => {
                            const header = ['Payment Ref', 'Order Code', 'Date', 'Customer', 'Phone', 'Method', 'Payment Status', 'Order Status', 'Amount (INR)'];
                            const csvLines = [header.join(',')];
                            rows.forEach((tr) => {
                                if (tr.classList.contains('d-none')) return;
                                const p = JSON.parse(tr.dataset.payment || '{}');
                                const cols = [p.pay_ref, p.order_code, p.created_at_fmt, p.buyer_name, p.buyer_phone, p.method_label, p.pay_label, p.order_status, p.amount]
                                    .map((v) => '"' + String(v ?? '').replace(/"/g, '""') + '"');
                                csvLines.push(cols.join(','));
                            });
                            const blob = new Blob([csvLines.join('\n')], { type: 'text/csv;charset=utf-8;' });
                            const a = document.createElement('a');
                            a.href = URL.createObjectURL(blob);
                            a.download = 'payments-<?= h($vendor['subdomain'] ?? 'store') ?>.csv';
                            a.click();
                            URL.revokeObjectURL(a.href);
                        });
                    });
                </script>
            <?php endif; ?>
        <?php elseif ($tab === 'analytics'): ?>
            <?php if (!$canAnalytics): ?>
                <div class="studio-card p-5 text-center mx-auto" style="max-width: 620px;">
                    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3"
                         style="width:64px;height:64px;background:#FFF0E0;color:#FF7A00;font-size:1.6rem;">
                        <i class="bi bi-lock-fill"></i>
                    </div>
                    <h2 class="h4 fw-bold mb-2">Store Analytics is Locked on <?= h($vendorPlan['label']) ?></h2>
                    <p class="text-muted mb-4">
                        Unlock real-time catalog valuation, discount performance, category breakdowns, and low-stock alerts by upgrading to <strong>Growth</strong> or <strong>Pro Brand</strong> — or ask the Smartb platform team to enable Analytics for your store.
                    </p>
                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                        <a href="../pricing.php" target="_blank" class="btn btn-gv-primary px-4">
                            <i class="bi bi-arrow-up-right-circle me-1"></i>View Upgrade Plans
                        </a>
                        <a href="index.php?tab=products&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>" class="btn btn-gv-soft px-4">
                            Back to Products
                        </a>
                    </div>
                </div>
            <?php else:
                $totalInvValue  = 0.0;
                $totalStockQty  = 0;
                $activeDeals    = 0;
                $discountSum    = 0.0;
                $catBreakdown   = [];
                $lowStockItems  = [];

                foreach ($products as $p) {
                    $qty   = max(0, (int)$p['stock']);
                    $price = (float)$p['price'];
                    $orig  = $p['original_price'] !== null ? (float)$p['original_price'] : 0.0;
                    $totalInvValue += ($price * $qty);
                    $totalStockQty += $qty;
                    if ($orig > $price && $orig > 0) {
                        $activeDeals++;
                        $discountSum += (($orig - $price) / $orig) * 100;
                    }
                    $cat = $p['category'] ?: 'General';
                    $catBreakdown[$cat] = ($catBreakdown[$cat] ?? 0) + 1;
                    if ($qty <= 10) {
                        $lowStockItems[] = $p;
                    }
                }
                arsort($catBreakdown);
                $avgDiscount = $activeDeals > 0 ? round($discountSum / $activeDeals) : 0;
                $prodCount   = count($products);
            ?>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                    <div>
                        <h1 class="h4 fw-bold mb-1">Store Analytics</h1>
                        <p class="text-muted small mb-0">Live catalog &amp; performance metrics unlocked on your <strong><?= h($vendorPlan['label']) ?></strong> plan.</p>
                    </div>
                    <span class="badge rounded-pill px-3 py-2" style="background:#ECFDF5;color:#047857;">
                        <i class="bi bi-check-circle-fill me-1"></i>Analytics Active
                    </span>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-6 col-lg-3">
                        <div class="studio-card p-3 h-100">
                            <div class="small text-muted fw-semibold mb-1">Catalog Value</div>
                            <div class="h4 fw-bold mb-1" style="color:#003B95;"><?= formatINR($totalInvValue) ?></div>
                            <div class="small text-muted"><?= number_format($totalStockQty) ?> units in stock</div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="studio-card p-3 h-100">
                            <div class="small text-muted fw-semibold mb-1">Listed Products</div>
                            <div class="h4 fw-bold mb-1"><?= $prodCount ?></div>
                            <div class="small text-muted">Across <?= count($catBreakdown) ?> categories</div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="studio-card p-3 h-100">
                            <div class="small text-muted fw-semibold mb-1">Active Deals</div>
                            <div class="h4 fw-bold mb-1" style="color:#FF7A00;"><?= $activeDeals ?></div>
                            <div class="small text-muted"><?= $avgDiscount ?>% avg discount</div>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="studio-card p-3 h-100">
                            <div class="small text-muted fw-semibold mb-1">Store Rating</div>
                            <div class="h4 fw-bold mb-1">
                                <i class="bi bi-star-fill text-warning me-1"></i><?= number_format((float)$vendor['rating'], 1) ?>
                            </div>
                            <div class="small text-muted"><?= (int)$vendor['reviews_count'] ?> customer reviews</div>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-12 col-lg-6">
                        <div class="studio-card p-4 h-100">
                            <h2 class="h6 fw-bold mb-3"><i class="bi bi-bar-chart-fill text-primary me-2"></i>Category Distribution</h2>
                            <?php if (empty($catBreakdown)): ?>
                                <p class="text-muted small mb-0">Add products to see category analytics.</p>
                            <?php else: ?>
                                <?php foreach ($catBreakdown as $catName => $catCount):
                                    $pct = $prodCount > 0 ? round(($catCount / $prodCount) * 100) : 0;
                                ?>
                                    <div class="mb-3">
                                        <div class="d-flex justify-content-between small fw-semibold mb-1">
                                            <span><?= h($catName) ?></span>
                                            <span class="text-muted"><?= $catCount ?> (<?= $pct ?>%)</span>
                                        </div>
                                        <div class="progress" style="height: 8px; border-radius: 999px; background: #EEF2F8;">
                                            <div class="progress-bar" style="width: <?= $pct ?>%; background: #003B95; border-radius: 999px;"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="studio-card p-4 h-100">
                            <h2 class="h6 fw-bold mb-3"><i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>Low Stock Alerts (≤ 10 units)</h2>
                            <?php if (empty($lowStockItems)): ?>
                                <p class="text-muted small mb-0">All products are well-stocked!</p>
                            <?php else: ?>
                                <div class="d-flex flex-column gap-2">
                                    <?php foreach ($lowStockItems as $ls): ?>
                                        <div class="d-flex align-items-center justify-content-between p-2 rounded-3 border">
                                            <div>
                                                <div class="fw-semibold small"><?= h($ls['name']) ?></div>
                                                <div class="text-muted" style="font-size:0.75rem;"><?= h($ls['category']) ?> · <?= formatINR((float)$ls['price']) ?></div>
                                            </div>
                                            <span class="badge rounded-pill <?= (int)$ls['stock'] <= 5 ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning-emphasis' ?>">
                                                <?= (int)$ls['stock'] ?> left
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php elseif ($tab === 'notifications'):
            $nTypeBadges = [
                'new_product'  => ['label' => 'New Product',  'bg' => '#EBF2FF', 'color' => '#003B95'],
                'stock_update' => ['label' => 'Stock Update', 'bg' => '#ECFDF5', 'color' => '#047857'],
                'new_category' => ['label' => 'New Category', 'bg' => '#FFF2E6', 'color' => '#C2410C'],
                'custom'       => ['label' => 'Broadcast',    'bg' => '#F3E8FF', 'color' => '#7C3AED'],
            ];
        ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <div>
                    <h1 class="h4 fw-bold mb-1">Buyer Push Notifications</h1>
                    <p class="text-muted small mb-0">Send instant device alerts for new products, stock restocks, and new categories — or modify any existing notification.</p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge rounded-pill px-3 py-2" style="background:#ECFDF5;color:#047857;">
                        <i class="bi bi-phone-vibrate-fill me-1"></i><?= $subscriberCount ?> Subscribed <?= $subscriberCount === 1 ? 'Device' : 'Devices' ?>
                    </span>
                </div>
            </div>

            <div class="row g-4">
                <!-- Left: Send New Push Notification -->
                <div class="col-12 col-lg-5">
                    <div class="studio-card p-4">
                        <h2 class="h6 fw-bold mb-3"><i class="bi bi-send-fill text-primary me-2"></i>Send Push Notification</h2>
                        <form method="POST" action="index.php?tab=notifications&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>">
                            <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                            <input type="hidden" name="action" value="send_custom_notification">

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Alert Type</label>
                                <select name="notif_type" class="form-select rounded-3">
                                    <option value="new_product">New Product Drop</option>
                                    <option value="stock_update">Stock Restock Update</option>
                                    <option value="new_category">New Category Added</option>
                                    <option value="custom">Custom Offer / Announcement</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Notification Title *</label>
                                <input type="text" name="title" class="form-control rounded-3" required placeholder="e.g. Back in Stock: Oversized Hoodie!">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Message Body *</label>
                                <textarea name="body" rows="3" class="form-control rounded-3" required placeholder="Tell buyers what just arrived or was restocked..."></textarea>
                            </div>
                            <div class="mb-4">
                                <label class="form-label small fw-semibold">Link URL (Optional)</label>
                                <input type="text" name="target_url" class="form-control rounded-3" placeholder="products.php?store=<?= h($vendor['subdomain']) ?>">
                            </div>
                            <button type="submit" class="btn btn-gv-primary w-100 py-2">
                                <i class="bi bi-bell-fill me-1"></i>Send to Subscribed Devices
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Right: Modify / Manage Sent Notifications -->
                <div class="col-12 col-lg-7">
                    <div class="studio-card p-4">
                        <h2 class="h6 fw-bold mb-3"><i class="bi bi-clock-history text-primary me-2"></i>Sent &amp; Active Notifications (<?= count($storeNotifications) ?>)</h2>
                        <?php if (empty($storeNotifications)): ?>
                            <p class="text-muted small mb-0">No notifications sent yet. Add a product or send a custom alert on the left.</p>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-3">
                                <?php foreach ($storeNotifications as $sn):
                                    $tb = $nTypeBadges[$sn['notif_type']] ?? $nTypeBadges['custom'];
                                    $nPayload = [
                                        'id'         => (int)$sn['id'],
                                        'notif_type' => $sn['notif_type'],
                                        'title'      => $sn['title'],
                                        'body'       => $sn['body'],
                                        'target_url' => $sn['target_url'],
                                        'is_active'  => !empty($sn['is_active']) ? 1 : 0,
                                    ];
                                ?>
                                    <div class="p-3 rounded-4 border" style="background:#FAFBFD;">
                                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
                                            <div class="d-flex flex-wrap align-items-center gap-2">
                                                <span class="badge rounded-pill" style="background:<?= $tb['bg'] ?>;color:<?= $tb['color'] ?>;"><?= h($tb['label']) ?></span>
                                                <?php if (empty($sn['is_active'])): ?>
                                                    <span class="badge rounded-pill bg-secondary-subtle text-secondary">Paused</span>
                                                <?php endif; ?>
                                            </div>
                                            <span class="text-muted" style="font-size:0.72rem;"><?= !empty($sn['created_at']) ? date('d M Y, h:i A', strtotime($sn['created_at'])) : '' ?></span>
                                        </div>
                                        <div class="fw-bold small text-dark mb-1"><?= h($sn['title']) ?></div>
                                        <div class="small text-muted mb-2"><?= h($sn['body']) ?></div>
                                        <div class="d-flex justify-content-end gap-2">
                                            <button type="button"
                                                    class="btn btn-gv-soft btn-sm py-1 px-3 edit-notif-btn"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editNotifModal"
                                                    data-notif='<?= h(json_encode($nPayload, JSON_UNESCAPED_SLASHES)) ?>'>
                                                <i class="bi bi-pencil-square me-1"></i>Modify
                                            </button>
                                            <form method="POST" action="index.php?tab=notifications&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>" onsubmit="return confirm('Delete this notification?');">
                                                <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                                                <input type="hidden" name="action" value="delete_notification">
                                                <input type="hidden" name="notif_id" value="<?= (int)$sn['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2.5">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Modal: Modify Notification -->
            <div class="modal fade" id="editNotifModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
                        <div class="modal-header border-0 pb-0">
                            <h5 class="modal-title fw-bold">Modify Notification</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <form method="POST" action="index.php?tab=notifications&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>">
                                <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                                <input type="hidden" name="action" value="edit_notification">
                                <input type="hidden" name="notif_id" id="editNotifId" value="">

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Alert Type</label>
                                    <select name="notif_type" id="editNotifType" class="form-select rounded-3">
                                        <option value="new_product">New Product Drop</option>
                                        <option value="stock_update">Stock Restock Update</option>
                                        <option value="new_category">New Category Added</option>
                                        <option value="custom">Custom Offer / Announcement</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Title *</label>
                                    <input type="text" name="title" id="editNotifTitle" class="form-control rounded-3" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Message *</label>
                                    <textarea name="body" id="editNotifBody" rows="3" class="form-control rounded-3" required></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Target URL</label>
                                    <input type="text" name="target_url" id="editNotifUrl" class="form-control rounded-3">
                                </div>
                                <div class="form-check form-switch mb-4">
                                    <input class="form-check-input" type="checkbox" role="switch" name="is_active" id="editNotifActive" value="1">
                                    <label class="form-check-label small fw-semibold" for="editNotifActive">Active (Deliver to buyers)</label>
                                </div>
                                <button type="submit" class="btn btn-gv-primary w-100 py-2">Save Notification Changes</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <script>
                document.querySelectorAll('.edit-notif-btn').forEach(btn => {
                    btn.addEventListener('click', () => {
                        const n = JSON.parse(btn.dataset.notif);
                        document.getElementById('editNotifId').value       = n.id;
                        document.getElementById('editNotifType').value     = n.notif_type;
                        document.getElementById('editNotifTitle').value    = n.title;
                        document.getElementById('editNotifBody').value     = n.body;
                        document.getElementById('editNotifUrl').value      = n.target_url || '';
                        document.getElementById('editNotifActive').checked = Boolean(n.is_active);
                    });
                });
            </script>
        <?php elseif ($tab === 'support'): ?>
            <div class="studio-card overflow-hidden mx-auto" style="max-width: 820px;">
                <div class="p-3 p-md-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2" style="background:#FAFBFD;">
                    <div>
                        <h1 class="h5 fw-bold mb-1"><i class="bi bi-headset text-primary me-2"></i>Direct Super Admin Support</h1>
                        <p class="text-muted small mb-0">Have an issue with your domain, plan upgrade, or products? Message the Smartb platform team directly.</p>
                    </div>
                    <span class="badge rounded-pill px-3 py-2" style="background:#EBF2FF;color:#003B95;">
                        <?= h($vendorPlan['label']) ?> Support
                    </span>
                </div>

                <div class="p-3 p-md-4 d-flex flex-column gap-3" id="sellerSupportScroll" style="min-height: 360px; max-height: 55vh; overflow-y: auto; background: #F8FAFC;">
                    <?php if (empty($supportMessages)): ?>
                        <div class="text-center text-muted small my-auto py-5">
                            <i class="bi bi-chat-square-heart fs-2 d-block mb-2 opacity-50"></i>
                            Need help with anything on Smartb? Send us a message below and a Super Admin will reply right here.
                        </div>
                    <?php else: ?>
                        <?php foreach ($supportMessages as $sm):
                            $isMine = ($sm['sender_role'] === 'vendor');
                        ?>
                            <div class="p-3 rounded-4 shadow-sm"
                                 style="max-width: 78%; <?= $isMine ? 'align-self:flex-end;background:#003B95;color:#fff;border-bottom-right-radius:4px;' : 'align-self:flex-start;background:#fff;border:1px solid #E2E8F0;color:#07193A;border-bottom-left-radius:4px;' ?>">
                                <div class="small" style="line-height:1.5;"><?= nl2br(h($sm['message'])) ?></div>
                                <div class="mt-1" style="font-size:0.7rem;opacity:0.75;">
                                    <?= $isMine ? 'You' : 'Smartb Super Admin' ?> ·
                                    <?= !empty($sm['created_at']) ? date('d M, h:i A', strtotime($sm['created_at'])) : '' ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <form method="POST" action="index.php?tab=support&vendor_id=<?= $activeVendorId ?><?= $adminDemoParam ?>" class="p-3 border-top bg-white d-flex gap-2 align-items-center">
                    <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                    <input type="hidden" name="action" value="send_support_message">
                    <input type="text" name="message" class="form-control rounded-pill px-3" required
                           placeholder="Describe your question or issue for the Super Admin team...">
                    <button type="submit" class="btn btn-gv-primary rounded-pill px-4 flex-shrink-0">
                        <i class="bi bi-send-fill me-1"></i>Send
                    </button>
                </form>
            </div>
            <script>
                const ss = document.getElementById('sellerSupportScroll');
                if (ss) ss.scrollTop = ss.scrollHeight;
            </script>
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

                <!-- Existing Gallery Photos & Videos (when editing) -->
                <div class="mb-3 d-none" id="drawerExistingMediaWrap">
                    <label class="studio-label"><i class="bi bi-collection-play-fill"></i>Current Gallery Photos &amp; Videos</label>
                    <div id="drawerExistingMediaList" class="d-flex flex-wrap gap-2"></div>
                    <div id="drawerDeleteMediaInputs"></div>
                </div>

                <!-- Add Multiple Gallery Photos (Files + Multiple URLs) -->
                <div class="mb-3 p-3 rounded-3 border" style="background:#FAFBFD;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="studio-label mb-0"><i class="bi bi-images"></i>Add Multiple Photos</label>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" id="addGalleryUrlBtn">+ Photo URL</button>
                    </div>
                    <input type="file" name="gallery_files[]" id="drawerGalleryFiles" class="form-control form-control-sm mb-2" accept="image/*" multiple>
                    <div id="drawerGalleryPreview" class="d-flex flex-wrap gap-2 mb-2"></div>
                    <div id="drawerGalleryUrlsList" class="d-flex flex-column gap-1"></div>
                    <div class="form-text" style="font-size:0.72rem;">Hold Ctrl/Cmd or tap multiple photos to upload a full product gallery.</div>
                </div>

                <!-- Add Multiple Product Videos (Files + Multiple YouTube/MP4 URLs) -->
                <div class="mb-3 p-3 rounded-3 border" style="background:#FAFBFD;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="studio-label mb-0"><i class="bi bi-camera-video-fill"></i>Add Multiple Videos</label>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" id="addVideoUrlBtn">+ Video URL</button>
                    </div>
                    <input type="file" name="video_files[]" class="form-control form-control-sm mb-2" accept="video/mp4,video/webm,video/ogg" multiple>
                    <div id="drawerVideoUrlsList" class="d-flex flex-column gap-1">
                        <input type="url" name="video_urls[]" class="form-control form-control-sm rounded-3" placeholder="Paste YouTube or MP4 video URL (optional)">
                    </div>
                    <div class="form-text" style="font-size:0.72rem;">Upload multiple MP4/WebM clips or add multiple YouTube/video links.</div>
                </div>

                <div class="mb-3 p-3 rounded-3 border" style="background:#F8FAFF;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="studio-label mb-0"><i class="bi bi-sliders"></i>Product Options &amp; Variants</label>
                    </div>
                    <div class="d-flex flex-wrap gap-1 mb-2" id="optionPresetBar">
                        <button type="button" class="btn btn-xs btn-light border rounded-pill px-2 py-0 small opt-preset-btn" data-name="Size" data-vals="S, M, L, XL">+ Size</button>
                        <button type="button" class="btn btn-xs btn-light border rounded-pill px-2 py-0 small opt-preset-btn" data-name="Color" data-vals="Black, White, Blue">+ Color</button>
                        <button type="button" class="btn btn-xs btn-light border rounded-pill px-2 py-0 small opt-preset-btn" data-name="Weight" data-vals="250g, 500g, 1kg">+ Weight</button>
                        <button type="button" class="btn btn-xs btn-light border rounded-pill px-2 py-0 small opt-preset-btn" data-name="Material" data-vals="Cotton, Linen, Leather">+ Material</button>
                        <button type="button" class="btn btn-xs btn-light border rounded-pill px-2 py-0 small opt-preset-btn" data-name="Storage" data-vals="64GB, 128GB, 256GB">+ Storage</button>
                        <button type="button" class="btn btn-xs btn-light border rounded-pill px-2 py-0 small opt-preset-btn" data-name="Pack Size" data-vals="Single, Pack of 2, Pack of 4">+ Pack</button>
                        <button type="button" class="btn btn-xs btn-light border rounded-pill px-2 py-0 small opt-preset-btn" data-name="Finish" data-vals="Matte, Glossy, Wood">+ Finish</button>
                        <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2 py-0 small opt-preset-btn" data-name="" data-vals="">+ Custom</button>
                    </div>
                    <div id="drawerOptionsList" class="d-flex flex-column gap-2"></div>
                    <div class="form-text" style="font-size:0.71rem;">Separate choices with commas (e.g. <code>S, M, L, XL</code>). Works for any product type.</div>
                </div>

                <div class="mb-3 p-3 rounded-3 border" style="background:#FAFBFD;">
                    <label class="studio-label mb-2"><i class="bi bi-layout-wtf"></i>Storefront Showcase Placement</label>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" name="is_featured" id="drawerIsFeatured" value="1">
                        <label class="form-check-label small fw-semibold" for="drawerIsFeatured">Add to Featured Items section</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" name="is_new_arrival" id="drawerIsNewArrival" value="1">
                        <label class="form-check-label small fw-semibold" for="drawerIsNewArrival">Add to New Arrivals tab</label>
                    </div>
                </div>

                <div class="mb-3 p-3 rounded-3 border" style="background:#FFF9F2;border-color:#FED7AA !important;">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" name="send_push_notif" id="drawerSendPush" value="1" checked>
                        <label class="form-check-label small fw-bold" for="drawerSendPush">
                            <i class="bi bi-bell-fill me-1" style="color:#FF7A00;"></i>Push Notification to Subscribed Buyers
                        </label>
                    </div>
                    <input type="text" name="notif_title" id="drawerNotifTitle" class="form-control form-control-sm rounded-3 mb-2"
                           placeholder="Custom alert title (leave blank for auto title)">
                    <input type="text" name="notif_body" id="drawerNotifBody" class="form-control form-control-sm rounded-3"
                           placeholder="Custom alert message (leave blank for auto message)">
                    <div class="form-text" style="font-size:0.71rem;">New categories &amp; back-in-stock updates also trigger automatic buyer alerts.</div>
                </div>

                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <label class="studio-label mb-0"><i class="bi bi-card-text"></i>Description</label>
                        <div class="d-flex align-items-center gap-1">
                            <select id="descToneSelect" class="form-select form-select-sm rounded-pill" style="width:auto;font-size:0.75rem;padding-top:3px;padding-bottom:3px;" aria-label="Description style">
                                <option value="balanced">Balanced</option>
                                <option value="short">Short &amp; Crisp</option>
                                <option value="bullets">Key Highlights</option>
                                <option value="friendly">Warm &amp; Friendly</option>
                            </select>
                            <button type="button" id="autoGenDescBtn" class="btn btn-sm rounded-pill fw-semibold d-inline-flex align-items-center gap-1" style="background:#EEF4FF;color:#003B95;border:1px solid #BFD4FF;font-size:0.75rem;">
                                <i class="bi bi-pencil-square"></i><span>Auto-Generate</span>
                            </button>
                        </div>
                    </div>
                    <textarea name="description" id="drawerDescription" rows="5" class="form-control" placeholder="Tell buyers about materials, size, or what's included — or click Auto-Generate above!"></textarea>
                    <div id="descGenFeedback" class="form-text mt-1" style="font-size:0.73rem;">Tip: Enter a Product Name &amp; Category first, then click Auto-Generate. Click again for another variation.</div>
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

        const bannerEmptyPrompt = document.getElementById('bannerEmptyPrompt');
        document.getElementById('removeBannerBtn')?.addEventListener('click', (e) => {
            e.stopPropagation();
            document.getElementById('removeBannerFlag').value = '1';
            bannerPreview.src = '';
            bannerPreview.classList.add('d-none');
            bannerEmptyPrompt?.classList.remove('d-none');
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
            bannerPreview.classList.remove('d-none');
            bannerEmptyPrompt?.classList.add('d-none');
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

        const drawerOptionsList = document.getElementById('drawerOptionsList');
        function addOptionRow(name = '', values = '') {
            if (!drawerOptionsList) return;
            const row = document.createElement('div');
            row.className = 'd-flex gap-1 align-items-center option-row';
            row.innerHTML = `
                <input type="text" name="option_names[]" class="form-control form-control-sm rounded-3" style="max-width: 112px;" placeholder="e.g. Size" value="${String(name).replace(/"/g, '&quot;')}">
                <input type="text" name="option_values[]" class="form-control form-control-sm rounded-3 flex-grow-1" placeholder="S, M, L, XL" value="${String(values).replace(/"/g, '&quot;')}">
                <button type="button" class="btn btn-sm btn-outline-danger rounded-circle flex-shrink-0" style="width:28px;height:28px;padding:0;" title="Remove">&times;</button>
            `;
            row.querySelector('button').addEventListener('click', () => row.remove());
            drawerOptionsList.appendChild(row);
        }
        document.querySelectorAll('.opt-preset-btn').forEach((btn) => {
            btn.addEventListener('click', () => addOptionRow(btn.dataset.name || '', btn.dataset.vals || ''));
        });

        function openAddDrawer() {
            document.getElementById('productDrawerTitle').textContent = 'Add New Product';
            document.getElementById('drawerSubmitBtn').innerHTML = '<i class="bi bi-plus-lg me-1"></i>Publish Product';
            document.getElementById('productDrawerForm').reset();
            document.getElementById('drawerProductId').value = '0';
            document.getElementById('drawerIsFeatured').checked = false;
            document.getElementById('drawerIsNewArrival').checked = true;
            if (drawerOptionsList) drawerOptionsList.innerHTML = '';
            resetDrawerMediaUI([]);
            setDrawerPhoto('');
            updatePricePreview();
            resetDescGenUI();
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
                document.getElementById('drawerIsFeatured').checked = Boolean(p.is_featured);
                document.getElementById('drawerIsNewArrival').checked = Boolean(p.is_new_arrival);
                if (drawerOptionsList) {
                    drawerOptionsList.innerHTML = '';
                    if (Array.isArray(p.options)) {
                        p.options.forEach((o) => {
                            if (o && o.name && Array.isArray(o.values)) {
                                addOptionRow(o.name, o.values.join(', '));
                            }
                        });
                    }
                }
                document.getElementById('drawerBadge').value = p.badge ?? '';
                document.getElementById('drawerBadgeType').value = p.badge_type || 'accent';
                document.getElementById('drawerImageUrl').value = /^https?:\/\//i.test(p.image_path) ? p.image_path : '';
                document.getElementById('drawerDescription').value = p.description ?? '';
                drawerImgInput.value = '';
                resetDrawerMediaUI(Array.isArray(p.media) ? p.media : []);
                setDrawerPhoto(p.preview_url);
                updatePricePreview();
                resetDescGenUI();
                drawer?.show();
            });
        });

        // Multi-Photo & Multi-Video Drawer Controls
        const existingMediaWrap   = document.getElementById('drawerExistingMediaWrap');
        const existingMediaList   = document.getElementById('drawerExistingMediaList');
        const deleteMediaInputs   = document.getElementById('drawerDeleteMediaInputs');
        const galleryFilesInput   = document.getElementById('drawerGalleryFiles');
        const galleryPreviewEl    = document.getElementById('drawerGalleryPreview');
        const galleryUrlsList     = document.getElementById('drawerGalleryUrlsList');
        const videoUrlsList       = document.getElementById('drawerVideoUrlsList');

        function resetDrawerMediaUI(mediaArr) {
            if (galleryPreviewEl) galleryPreviewEl.innerHTML = '';
            if (galleryUrlsList) galleryUrlsList.innerHTML = '';
            if (deleteMediaInputs) deleteMediaInputs.innerHTML = '';
            if (videoUrlsList) {
                videoUrlsList.innerHTML = '<input type="url" name="video_urls[]" class="form-control form-control-sm rounded-3" placeholder="Paste YouTube or MP4 video URL (optional)">';
            }
            if (!existingMediaWrap || !existingMediaList) return;
            existingMediaList.innerHTML = '';
            if (!mediaArr || mediaArr.length === 0) {
                existingMediaWrap.classList.add('d-none');
                return;
            }
            existingMediaWrap.classList.remove('d-none');
            mediaArr.forEach((m) => {
                const tile = document.createElement('div');
                tile.className = 'position-relative rounded-3 overflow-hidden border';
                tile.style.cssText = 'width:66px;height:66px;background:#0F172A;';
                if (m.media_type === 'video') {
                    tile.innerHTML = '<div class="w-100 h-100 d-flex flex-column align-items-center justify-content-center text-white" style="font-size:0.62rem;"><i class="bi bi-play-circle-fill fs-5 text-warning"></i><span>VIDEO</span></div>';
                } else {
                    tile.innerHTML = `<img src="${m.preview_url}" alt="" style="width:100%;height:100%;object-fit:cover;">`;
                }
                const rmBtn = document.createElement('button');
                rmBtn.type = 'button';
                rmBtn.className = 'btn btn-danger position-absolute top-0 end-0 p-0 d-flex align-items-center justify-content-center';
                rmBtn.style.cssText = 'width:20px;height:20px;font-size:0.7rem;border-radius:0 0 0 8px;';
                rmBtn.innerHTML = '&times;';
                rmBtn.title = 'Remove media';
                rmBtn.addEventListener('click', () => {
                    const hid = document.createElement('input');
                    hid.type = 'hidden';
                    hid.name = 'delete_media_ids[]';
                    hid.value = m.id;
                    deleteMediaInputs.appendChild(hid);
                    tile.remove();
                    if (!existingMediaList.children.length) existingMediaWrap.classList.add('d-none');
                });
                tile.appendChild(rmBtn);
                existingMediaList.appendChild(tile);
            });
        }

        galleryFilesInput?.addEventListener('change', () => {
            if (!galleryPreviewEl) return;
            galleryPreviewEl.innerHTML = '';
            Array.from(galleryFilesInput.files || []).forEach((file) => {
                const reader = new FileReader();
                reader.onload = (ev) => {
                    const img = document.createElement('img');
                    img.src = ev.target.result;
                    img.className = 'rounded-3 border object-fit-cover';
                    img.style.cssText = 'width:56px;height:56px;';
                    galleryPreviewEl.appendChild(img);
                };
                reader.readAsDataURL(file);
            });
        });

        document.getElementById('addGalleryUrlBtn')?.addEventListener('click', () => {
            if (!galleryUrlsList) return;
            const wrap = document.createElement('div');
            wrap.className = 'd-flex gap-1 align-items-center';
            wrap.innerHTML = '<input type="url" name="gallery_urls[]" class="form-control form-control-sm rounded-3" placeholder="https://... extra photo URL"><button type="button" class="btn btn-sm btn-outline-danger rounded-circle" style="width:26px;height:26px;padding:0;">&times;</button>';
            wrap.querySelector('button').addEventListener('click', () => wrap.remove());
            galleryUrlsList.appendChild(wrap);
        });

        document.getElementById('addVideoUrlBtn')?.addEventListener('click', () => {
            if (!videoUrlsList) return;
            const wrap = document.createElement('div');
            wrap.className = 'd-flex gap-1 align-items-center';
            wrap.innerHTML = '<input type="url" name="video_urls[]" class="form-control form-control-sm rounded-3" placeholder="Paste another YouTube or MP4 URL"><button type="button" class="btn btn-sm btn-outline-danger rounded-circle" style="width:26px;height:26px;padding:0;">&times;</button>';
            wrap.querySelector('button').addEventListener('click', () => wrap.remove());
            videoUrlsList.appendChild(wrap);
        });

        // 2b. Smart Category-Aware Auto-Generate Product Description
        const STORE_DESC_CTX = {
            name: <?= json_encode($vendor['name'] ?? 'our store') ?>,
            shipping: <?= json_encode(trim((string)($vendor['shipping_note'] ?? ''))) ?>,
            returns: <?= json_encode(trim((string)($vendor['return_policy'] ?? ''))) ?>
        };
        const autoGenDescBtn   = document.getElementById('autoGenDescBtn');
        const descToneSelect   = document.getElementById('descToneSelect');
        const drawerDescEl     = document.getElementById('drawerDescription');
        const descGenFeedback  = document.getElementById('descGenFeedback');
        const DEFAULT_DESC_TIP = 'Tip: Enter a Product Name & Category first, then click Auto-Generate. Click again for another variation.';
        let descGenVariantIdx  = 0;

        function resetDescGenUI() {
            descGenVariantIdx = 0;
            if (autoGenDescBtn) {
                autoGenDescBtn.innerHTML = '<i class="bi bi-pencil-square"></i><span>Auto-Generate</span>';
            }
            if (descGenFeedback) {
                descGenFeedback.textContent = DEFAULT_DESC_TIP;
                descGenFeedback.style.color = '';
            }
        }

        function detectProductFamily(name, category) {
            const hay = `${name} ${category}`.toLowerCase();
            if (/\b(hoodie|tee|t-shirt|shirt|jacket|dress|kurta|saree|jeans|pant|trouser|denim|sweater|wear|clothing|apparel|fashion|fleece|sweatshirt|cap|beanie)\b/.test(hay)) return 'apparel';
            if (/\b(shoe|sneaker|boot|sandal|loafer|slipper|heel|footwear|runner|slide)\b/.test(hay)) return 'footwear';
            if (/\b(coffee|tea|roast|bean|spice|honey|snack|cake|bakery|chocolate|cookie|jam|pickle|food|drink|beverage|organic|matcha|brew)\b/.test(hay)) return 'food';
            if (/\b(headphone|earbud|speaker|charger|cable|watch|laptop|phone|gadget|tech|lamp|mouse|keyboard|camera|audio|powerbank|electronic)\b/.test(hay)) return 'electronics';
            if (/\b(desk|chair|table|mug|cup|ceramic|vase|cushion|pillow|bedsheet|towel|decor|kitchen|home|workspace|candle|organizer|planter|rug)\b/.test(hay)) return 'home';
            if (/\b(serum|cream|oil|soap|perfume|fragrance|lipstick|skincare|hair|beauty|wellness|lotion|balm|cleanser)\b/.test(hay)) return 'beauty';
            if (/\b(bag|backpack|tote|wallet|purse|pouch|belt|jewelry|ring|necklace|bracelet|sunglasses|accessor)\b/.test(hay)) return 'bags';
            return 'general';
        }

        function collectDrawerOptions() {
            if (!drawerOptionsList) return [];
            const opts = [];
            drawerOptionsList.querySelectorAll('.option-row').forEach((row) => {
                const n = row.querySelector('input[name="option_names[]"]')?.value.trim() || '';
                const v = row.querySelector('input[name="option_values[]"]')?.value.trim() || '';
                if (n && v) {
                    const cleanVals = v.split(',').map((s) => s.trim()).filter(Boolean);
                    if (cleanVals.length) opts.push({ name: n, values: cleanVals });
                }
            });
            return opts;
        }

        function formatOptionPhrase(opts) {
            if (!opts.length) return '';
            const parts = opts.map((o) => `${o.name} (${o.values.join(', ')})`);
            if (parts.length === 1) return parts[0];
            return `${parts.slice(0, -1).join(', ')} and ${parts[parts.length - 1]}`;
        }

        function buildProductDescription(variantIdx) {
            const nameEl = document.getElementById('drawerName');
            const name = (nameEl?.value || '').trim();
            const category = (document.getElementById('drawerCategory')?.value || '').trim();
            const badge = (document.getElementById('drawerBadge')?.value || '').trim();
            const stockRaw = document.getElementById('drawerStock')?.value || '';
            const stock = parseInt(stockRaw, 10);
            const realPrice = parseFloat(realPriceInput?.value || '');
            const offerPrice = parseFloat(offerPriceInput?.value || '');
            const tone = descToneSelect?.value || 'balanced';
            const opts = collectDrawerOptions();
            const optPhrase = formatOptionPhrase(opts);
            const storeName = STORE_DESC_CTX.name || 'our store';
            const family = detectProductFamily(name, category);

            const hasOffer = !isNaN(realPrice) && realPrice > 0 && !isNaN(offerPrice) && offerPrice > 0 && offerPrice < realPrice;
            const saveAmt = hasOffer ? Math.round(realPrice - offerPrice) : 0;
            const savePct = hasOffer ? Math.round(((realPrice - offerPrice) / realPrice) * 100) : 0;
            const cleanBadge = badge && !/^-\d+%$/i.test(badge) ? badge : '';

            const familyCopy = {
                apparel: {
                    hooks: [
                        `Designed for all-day comfort and effortless layering, ${name} brings together breathable feel and clean everyday styling.`,
                        `Upgrade your rotation with ${name} — crafted for a relaxed, flattering drape that transitions smoothly from casual days to evenings out.`,
                        `Thoughtfully tailored for daily wear, ${name} pairs soft-touch fabric with durable stitching that holds its shape wash after wash.`
                    ],
                    details: [
                        `Finished with neat seams and a comfortable fit that pairs effortlessly with your wardrobe staples.`,
                        `Lightweight yet structured enough for year-round wear without sacrificing comfort.`,
                        `Made to stay soft, colorfast, and easy to care for in your everyday routine.`
                    ],
                    bulletPerks: [
                        `Soft, breathable fabric engineered for comfortable all-day wear`,
                        `Reinforced stitching and neat finishing built to last`
                    ]
                },
                footwear: {
                    hooks: [
                        `Step into reliable cushioning and versatile style with ${name}, built to keep your feet comfortable from morning to night.`,
                        `Made for movement and clean everyday outfits, ${name} balances supportive soles with a sleek, modern silhouette.`,
                        `${name} combines steady traction, cushioned support, and lightweight construction for effortless daily miles.`
                    ],
                    details: [
                        `Features a supportive footbed and grippy outsole designed for confident indoor and outdoor traction.`,
                        `Breathable upper lining helps reduce fatigue during long commutes or weekend outings.`,
                        `Easy to pair with casual wear, denim, or travel outfits.`
                    ],
                    bulletPerks: [
                        `Cushioned insole and supportive arch for all-day comfort`,
                        `Durable, high-traction outsole suited for everyday surfaces`
                    ]
                },
                food: {
                    hooks: [
                        `Freshly packed for rich aroma and authentic flavor, ${name} brings small-batch quality straight to your kitchen.`,
                        `Sourced with care and sealed for freshness, ${name} delivers balanced taste in every serving.`,
                        `Treat your pantry to ${name} — crafted in clean batches to preserve natural flavor, aroma, and texture.`
                    ],
                    details: [
                        `Hygienically packed to lock in freshness from our kitchen to yours, with no unnecessary fillers.`,
                        `Ideal for daily enjoyment, sharing with family, or gifting to fellow flavor lovers.`,
                        `Easy to prepare and store in a cool, dry place for lasting freshness.`
                    ],
                    bulletPerks: [
                        `Carefully sourced ingredients packed fresh for rich aroma and taste`,
                        `Sealed, food-safe packaging to preserve freshness until the last serving`
                    ]
                },
                electronics: {
                    hooks: [
                        `Built for dependable everyday performance, ${name} combines practical features with a clean, compact form factor.`,
                        `Simplify your daily setup with ${name} — engineered for smooth operation, sturdy build quality, and clutter-free convenience.`,
                        `${name} delivers reliable performance right out of the box, making it a smart pick for work, home, or travel.`
                    ],
                    details: [
                        `Tested for consistent performance and designed with user-friendly controls that anyone can set up in minutes.`,
                        `Durable outer casing protects internal components during daily commutes and desk use.`,
                        `A practical upgrade backed by attentive support from ${storeName}.`
                    ],
                    bulletPerks: [
                        `Plug-and-play simplicity paired with dependable everyday performance`,
                        `Sturdy, compact build made for home desks and travel kits alike`
                    ]
                },
                home: {
                    hooks: [
                        `Bring warmth and everyday function into your space with ${name}, crafted to blend seamlessly into modern interiors.`,
                        `Designed to make your daily space feel more organized and inviting, ${name} pairs clean aesthetics with durable utility.`,
                        `${name} adds a refined, practical touch to any room or desk while standing up to regular everyday use.`
                    ],
                    details: [
                        `Crafted with attention to finish and proportion so it looks great on display and works hard every day.`,
                        `Easy to wipe clean and maintain, making it suitable for busy homes and workspaces.`,
                        `A thoughtful choice for refreshing your own space or gifting for housewarmings.`
                    ],
                    bulletPerks: [
                        `Clean, versatile aesthetic that complements modern home and desk setups`,
                        `Durable materials designed for long-lasting daily utility`
                    ]
                },
                beauty: {
                    hooks: [
                        `Crafted for gentle, effective daily care, ${name} helps keep your routine simple, refreshing, and dependable.`,
                        `Elevate your self-care ritual with ${name}, formulated for a smooth application and pleasant everyday finish.`,
                        `Made with mindful care, ${name} offers a lightweight, non-fussy addition to your daily grooming or skincare lineup.`
                    ],
                    details: [
                        `Designed for comfortable everyday application without feeling heavy or sticky.`,
                        `Packed in travel-friendly packaging that fits neatly on your vanity or in your daily carry bag.`,
                        `Suitable for gifting or upgrading your personal care essentials.`
                    ],
                    bulletPerks: [
                        `Gentle, easy-to-apply formula suited for regular daily routines`,
                        `Leak-resistant, travel-ready packaging for home or on-the-go use`
                    ]
                },
                bags: {
                    hooks: [
                        `Built to carry your daily essentials with ease, ${name} blends organized storage with a clean, timeless look.`,
                        `Whether heading to work, campus, or a weekend trip, ${name} keeps everything neatly within reach without bulk.`,
                        `${name} pairs sturdy hardware and thoughtful finishing with everyday versatility you can count on.`
                    ],
                    details: [
                        `Crafted with durable stitching and smooth closures for reliable day-in, day-out carry.`,
                        `Lightweight profile makes it comfortable to carry while still holding your everyday must-haves.`,
                        `Pairs effortlessly with both casual and smart outfits.`
                    ],
                    bulletPerks: [
                        `Smart, everyday organization with sturdy stitching and smooth hardware`,
                        `Lightweight yet durable construction for daily commutes or weekend carry`
                    ]
                },
                general: {
                    hooks: [
                        `Meet ${name} — thoughtfully put together by ${storeName} for reliable everyday quality and great value.`,
                        `Designed for practical daily use, ${name} delivers clean finishing, dependable durability, and a fuss-free experience.`,
                        `${name}${category ? ` from our ${category} collection` : ''} brings dependable craftsmanship and everyday convenience together in one essential pick.`
                    ],
                    details: [
                        `Carefully inspected before dispatch so it arrives ready to use or gift right out of the box.`,
                        `Made with quality materials chosen to hold up well under regular use.`,
                        `A versatile, reliable choice backed by responsive customer support from ${storeName}.`
                    ],
                    bulletPerks: [
                        `Reliable build and clean finishing checked prior to dispatch`,
                        `Practical everyday design suited for personal use or gifting`
                    ]
                }
            };

            const bank = familyCopy[family] || familyCopy.general;
            const hook = bank.hooks[variantIdx % bank.hooks.length];
            const detail = bank.details[(variantIdx + 1) % bank.details.length];
            const badgeLine = cleanBadge ? `Highlighted as a ${cleanBadge} pick at ${storeName}. ` : '';
            const optSentence = optPhrase ? `Available options: ${optPhrase}. ` : '';
            const offerSentence = hasOffer
                ? `Special offer: get it now for ₹${offerPrice.toLocaleString('en-IN')} instead of ₹${realPrice.toLocaleString('en-IN')} (${savePct}% off — save ₹${saveAmt.toLocaleString('en-IN')}). `
                : '';
            const stockSentence = !isNaN(stock) && stock > 0 && stock <= 8
                ? `Limited stock available (${stock} left). `
                : '';
            const assuranceParts = [STORE_DESC_CTX.shipping, STORE_DESC_CTX.returns].filter(Boolean);
            const assuranceLine = assuranceParts.length
                ? assuranceParts.join(' · ') + '.'
                : `Dispatched with care by ${storeName}.`;

            if (tone === 'short') {
                const shortCore = [hook, optSentence.trim(), offerSentence.trim() || detail].filter(Boolean).join(' ');
                return shortCore.trim();
            }

            if (tone === 'bullets') {
                const bullets = [
                    `• ${bank.bulletPerks[0]}`,
                    `• ${bank.bulletPerks[1]}`
                ];
                if (category) bullets.push(`• Category: ${category}${cleanBadge ? ` (${cleanBadge})` : ''}`);
                if (optPhrase) bullets.push(`• Available choices: ${optPhrase}`);
                if (hasOffer) {
                    bullets.push(`• Offer price: ₹${offerPrice.toLocaleString('en-IN')} (MRP ₹${realPrice.toLocaleString('en-IN')} — Save ${savePct}%)`);
                }
                bullets.push(`• ${assuranceLine}`);
                return `${hook}\n\n${bullets.join('\n')}`;
            }

            if (tone === 'friendly') {
                const opener = [
                    `Looking for a dependable ${category ? category.toLowerCase() + ' find' : 'everyday essential'}? You'll love ${name} from ${storeName}!`,
                    `Say hello to ${name} — one of our favorite${category ? ' ' + category.toLowerCase() : ''} picks designed to make your day easier.`,
                    `We picked ${name} for shoppers who appreciate quality that feels great from day one.`
                ][variantIdx % 3];
                const body = `${detail} ${optSentence}${stockSentence}`.trim();
                const closer = `${offerSentence}${assuranceLine}`.trim();
                return [opener, body, closer].filter(Boolean).join('\n\n');
            }

            // Default: 'balanced'
            const para1 = `${badgeLine}${hook}`.trim();
            const para2 = [detail, optSentence.trim(), offerSentence.trim(), stockSentence.trim(), assuranceLine].filter(Boolean).join(' ');
            return `${para1}\n\n${para2}`.trim();
        }

        autoGenDescBtn?.addEventListener('click', () => {
            const nameEl = document.getElementById('drawerName');
            const name = (nameEl?.value || '').trim();
            if (!name) {
                nameEl?.focus();
                if (descGenFeedback) {
                    descGenFeedback.textContent = 'Please enter a Product Name first so we can write a matching description.';
                    descGenFeedback.style.color = '#D97706';
                }
                return;
            }
            const generated = buildProductDescription(descGenVariantIdx);
            if (drawerDescEl) {
                drawerDescEl.value = generated;
                drawerDescEl.focus();
            }
            descGenVariantIdx += 1;
            autoGenDescBtn.innerHTML = '<i class="bi bi-arrow-repeat"></i><span>Try Another</span>';
            if (descGenFeedback) {
                descGenFeedback.textContent = 'Description generated — feel free to tweak any details before saving.';
                descGenFeedback.style.color = '#0F766E';
            }
        });

        descToneSelect?.addEventListener('change', () => {
            const name = (document.getElementById('drawerName')?.value || '').trim();
            if (name && descGenVariantIdx > 0 && drawerDescEl) {
                drawerDescEl.value = buildProductDescription(descGenVariantIdx - 1);
            }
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

        // 4. Drag & Drop Storefront Layout Builder (Offers Banner Placement)
        const sortableList = document.getElementById('layoutSortableList');
        const layoutOrderInput = document.getElementById('layoutOrderInput');
        let draggedBlock = null;

        function syncLayoutOrderInput() {
            if (!sortableList || !layoutOrderInput) return;
            const keys = Array.from(sortableList.querySelectorAll('.layout-drag-item')).map((el) => el.dataset.block);
            layoutOrderInput.value = keys.join(',');
            showSaveDock();
        }

        if (sortableList) {
            sortableList.querySelectorAll('.layout-drag-item').forEach((item) => {
                item.addEventListener('dragstart', () => {
                    draggedBlock = item;
                    item.style.opacity = '0.5';
                });
                item.addEventListener('dragend', () => {
                    item.style.opacity = '1';
                    draggedBlock = null;
                    syncLayoutOrderInput();
                });
                item.addEventListener('dragover', (e) => {
                    e.preventDefault();
                    if (!draggedBlock || draggedBlock === item) return;
                    const rect = item.getBoundingClientRect();
                    const after = (e.clientY - rect.top) > (rect.height / 2);
                    if (after) {
                        item.parentNode.insertBefore(draggedBlock, item.nextSibling);
                    } else {
                        item.parentNode.insertBefore(draggedBlock, item);
                    }
                });
                item.querySelector('.move-block-up')?.addEventListener('click', () => {
                    if (item.previousElementSibling) {
                        sortableList.insertBefore(item, item.previousElementSibling);
                        syncLayoutOrderInput();
                    }
                });
                item.querySelector('.move-block-down')?.addEventListener('click', () => {
                    if (item.nextElementSibling) {
                        sortableList.insertBefore(item.nextElementSibling, item);
                        syncLayoutOrderInput();
                    }
                });
            });
        }
    </script>

    <!-- SHAREABLE MARKETING QR CODE MODAL (Unique Per Seller) -->
    <div class="modal fade" id="storeQrModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 24px;">
                <div class="modal-header border-0 pb-0">
                    <div>
                        <h5 class="modal-title fw-bold mb-0"><i class="bi bi-qr-code-scan text-primary me-2"></i>Your Store Marketing QR</h5>
                        <div class="small text-muted">Scan to open <?= h($vendor['name']) ?> directly</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center pt-3">
                    <div class="p-4 rounded-4 border d-inline-block mb-3 bg-white shadow-sm">
                        <div id="sellerQrCodeBox" class="d-flex justify-content-center"></div>
                        <div class="fw-bold small mt-3 text-dark"><?= h($vendor['name']) ?></div>
                        <div class="font-monospace text-primary" style="font-size:0.75rem;"><?= h($vendor['subdomain']) ?>.smartb.in</div>
                    </div>

                    <div class="input-group input-group-sm mb-3">
                        <input type="text" id="shareStoreUrlInput" class="form-control rounded-start-pill px-3 bg-light font-monospace" readonly value="<?= h($shareStoreUrl) ?>">
                        <button type="button" id="copyStoreUrlBtn" class="btn btn-outline-primary rounded-end-pill px-3 fw-semibold">
                            <i class="bi bi-clipboard me-1"></i>Copy
                        </button>
                    </div>

                    <div class="d-flex flex-wrap gap-2 justify-content-center">
                        <button type="button" id="downloadQrPosterBtn" class="btn btn-gv-primary px-4">
                            <i class="bi bi-download me-1"></i>Download Printable QR Poster (PNG)
                        </button>
                        <a href="https://wa.me/?text=<?= urlencode('Shop online at ' . $vendor['name'] . ': ' . $shareStoreUrl) ?>"
                           target="_blank" rel="noopener" class="btn btn-success rounded-pill px-3 fw-semibold">
                            <i class="bi bi-whatsapp me-1"></i>Share on WhatsApp
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
    <script>
        (function () {
            const storeUrl   = <?= json_encode($shareStoreUrl, JSON_UNESCAPED_SLASHES) ?>;
            const storeName  = <?= json_encode($vendor['name'] ?? 'My Store') ?>;
            const storeSub   = <?= json_encode(($vendor['subdomain'] ?? 'store') . '.smartb.in') ?>;
            const brandColor = <?= json_encode($vendor['theme_primary'] ?: '#003B95') ?>;
            const qrBox      = document.getElementById('sellerQrCodeBox');
            let qrGenerated  = false;

            document.getElementById('storeQrModal')?.addEventListener('shown.bs.modal', () => {
                if (qrGenerated || !qrBox || typeof QRCode === 'undefined') return;
                qrBox.innerHTML = '';
                new QRCode(qrBox, {
                    text: storeUrl,
                    width: 210,
                    height: 210,
                    colorDark: '#07193A',
                    colorLight: '#FFFFFF',
                    correctLevel: QRCode.CorrectLevel.H,
                });
                qrGenerated = true;
            });

            document.getElementById('copyStoreUrlBtn')?.addEventListener('click', async function () {
                try {
                    await navigator.clipboard.writeText(storeUrl);
                    this.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied!';
                    setTimeout(() => { this.innerHTML = '<i class="bi bi-clipboard me-1"></i>Copy'; }, 1600);
                } catch {
                    document.getElementById('shareStoreUrlInput')?.select();
                    document.execCommand('copy');
                }
            });

            document.getElementById('downloadQrPosterBtn')?.addEventListener('click', () => {
                const qrCanvas = qrBox?.querySelector('canvas');
                const qrImg    = qrBox?.querySelector('img');
                const srcEl    = qrCanvas || qrImg;
                if (!srcEl) return;

                const poster = document.createElement('canvas');
                poster.width = 760;
                poster.height = 960;
                const ctx = poster.getContext('2d');

                // Crisp printable marketing poster background
                ctx.fillStyle = '#F4F7FC';
                ctx.fillRect(0, 0, poster.width, poster.height);

                // Top brand header band
                ctx.fillStyle = brandColor;
                ctx.fillRect(0, 0, poster.width, 190);

                ctx.fillStyle = '#FFFFFF';
                ctx.font = 'bold 42px "Plus Jakarta Sans", Arial, sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(storeName, poster.width / 2, 100);

                ctx.font = '600 22px Inter, Arial, sans-serif';
                ctx.fillStyle = 'rgba(255,255,255,0.88)';
                ctx.fillText('SCAN TO SHOP OUR ONLINE STORE', poster.width / 2, 148);

                // White QR frame card
                ctx.fillStyle = '#FFFFFF';
                ctx.beginPath();
                ctx.roundRect(130, 235, 500, 500, 32);
                ctx.fill();
                ctx.strokeStyle = '#DCE5F4';
                ctx.lineWidth = 4;
                ctx.stroke();

                ctx.drawImage(srcEl, 180, 285, 400, 400);

                // Footer store link & SmartB badge
                ctx.fillStyle = '#07193A';
                ctx.font = 'bold 28px monospace';
                ctx.fillText(storeSub, poster.width / 2, 815);

                ctx.fillStyle = '#64748B';
                ctx.font = '500 20px Inter, Arial, sans-serif';
                ctx.fillText('Powered by SmartB Multi-Vendor Platform', poster.width / 2, 875);

                const link = document.createElement('a');
                link.download = (<?= json_encode($vendor['subdomain'] ?? 'store') ?>) + '-qr-poster.png';
                link.href = poster.toDataURL('image/png');
                link.click();
            });
        })();
    </script>
</body>
</html>
