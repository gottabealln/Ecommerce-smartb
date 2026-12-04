<?php
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/upload_helper.php';
require_once dirname(__DIR__) . '/includes/theme_helper.php';
require_once dirname(__DIR__) . '/includes/plans.php';
require_once dirname(__DIR__) . '/includes/order_helper.php';
require_once dirname(__DIR__) . '/includes/webpush_helper.php';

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
if (!in_array($tab, ['store', 'products', 'orders', 'analytics', 'notifications', 'support'], true)) {
    $tab = 'store';
}

$planCatalog   = getPlanCatalog($pdo);
$vendorTier    = isset($planCatalog[$vendor['plan_tier'] ?? 'starter']) ? $vendor['plan_tier'] : 'starter';
$vendorPlan    = $planCatalog[$vendorTier];
$canAnalytics  = !empty($vendor['can_analytics']) || ($vendorTier !== 'starter');
$showAnalyticsTab = ($vendorTier !== 'starter') || !empty($vendor['can_analytics']);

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
                    badge, badge_type, image_path, description, is_active, is_featured, is_new_arrival
                ) VALUES (
                    :vendor_id, :name, :category, :price, :original_price, :stock,
                    :badge, :badge_type, :image_path, :description, 1, :is_featured, :is_new_arrival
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
                ':is_featured'    => !empty($_POST['is_featured']) ? 1 : 0,
                ':is_new_arrival' => !empty($_POST['is_new_arrival']) ? 1 : 0,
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
                SET status = ?, courier_name = ?, tracking_number = ?, tracking_note = ?, shipped_at = ?, delivered_at = ?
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
}

// Fetch notifications & subscriber count
$storeNotifications = [];
$subscriberCount    = 0;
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
$vendorOrders       = [];
$pendingOrdersCount = 0;
$totalOrderRevenue  = 0.0;
try {
    $oStmt = $pdo->prepare('SELECT * FROM orders WHERE vendor_id = ? ORDER BY id DESC');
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
$unreadSupportCount = 0;
$supportMessages    = [];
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
    <link href="assets/admin.css?v=20261204c" rel="stylesheet">
</head>
<body>

    <?php if (!empty($_SESSION['superadmin_auth']) && !empty($_SESSION['superadmin_impersonating'])): ?>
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
                <a href="index.php?tab=store&vendor_id=<?= $activeVendorId ?>"
                   class="studio-tab-btn <?= $tab === 'store' ? 'active' : '' ?>">
                    <i class="bi bi-shop-window"></i>Business Profile
                </a>
                <a href="index.php?tab=products&vendor_id=<?= $activeVendorId ?>"
                   class="studio-tab-btn <?= $tab === 'products' ? 'active' : '' ?>">
                    <i class="bi bi-grid-fill"></i>Products
                    <span class="badge rounded-pill <?= $tab === 'products' ? 'bg-white text-dark' : 'bg-light text-dark' ?>"><?= count($products) ?></span>
                </a>
                <a href="index.php?tab=orders&vendor_id=<?= $activeVendorId ?>"
                   class="studio-tab-btn <?= $tab === 'orders' ? 'active' : '' ?>">
                    <i class="bi bi-bag-check-fill"></i>Orders
                    <?php if ($pendingOrdersCount > 0): ?>
                        <span class="badge rounded-pill" style="background:#FF7A00;color:#fff;"><?= $pendingOrdersCount ?></span>
                    <?php else: ?>
                        <span class="badge rounded-pill <?= $tab === 'orders' ? 'bg-white text-dark' : 'bg-light text-dark' ?>"><?= count($vendorOrders) ?></span>
                    <?php endif; ?>
                </a>
                <?php if ($showAnalyticsTab): ?>
                    <a href="index.php?tab=analytics&vendor_id=<?= $activeVendorId ?>"
                       class="studio-tab-btn <?= $tab === 'analytics' ? 'active' : '' ?>">
                        <i class="bi bi-graph-up-arrow"></i>Analytics
                    </a>
                <?php endif; ?>
                <a href="index.php?tab=notifications&vendor_id=<?= $activeVendorId ?>"
                   class="studio-tab-btn <?= $tab === 'notifications' ? 'active' : '' ?>">
                    <i class="bi bi-bell-fill"></i>Alerts
                    <span class="badge rounded-pill <?= $tab === 'notifications' ? 'bg-white text-dark' : 'bg-light text-dark' ?>"><?= count($storeNotifications) ?></span>
                </a>
                <a href="index.php?tab=support&vendor_id=<?= $activeVendorId ?>"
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
                <a href="../index.php?store=<?= urlencode($vendor['subdomain'] ?? '') ?>"
                   target="_blank" class="studio-action-btn" title="Live Store">
                    <i class="bi bi-box-arrow-up-right"></i><span>Live Store</span>
                </a>
                <button type="button" class="studio-action-btn d-none d-md-inline-flex" data-pwa-install title="Install Seller App">
                    <i class="bi bi-download"></i><span>Install App</span>
                </button>
                <a href="../logout.php" class="studio-action-btn is-danger" title="Log out">
                    <i class="bi bi-box-arrow-right"></i><span class="d-none d-lg-inline">Log out</span>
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
        <?php elseif ($tab === 'orders'):
            $orderStatuses = getOrderStatuses();
            $shippedCount  = 0;
            $deliveredCount = 0;
            foreach ($vendorOrders as $vo) {
                if (in_array($vo['status'], ['shipped', 'out_for_delivery'], true)) $shippedCount++;
                if ($vo['status'] === 'delivered') $deliveredCount++;
            }
        ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <div>
                    <h1 class="h4 fw-bold mb-1">Buyer Orders &amp; Shipment Tracking</h1>
                    <p class="text-muted small mb-0">View customer orders, update shipping status, and share demo courier tracking IDs with buyers.</p>
                </div>
                <span class="badge rounded-pill px-3 py-2" style="background:#FFF2E6;color:#C2410C;">
                    <i class="bi bi-broadcast me-1"></i>Courier Tracking API (Demo Mode)
                </span>
            </div>

            <!-- Orders KPI Strip -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="studio-card p-3 h-100">
                        <div class="small text-muted fw-semibold mb-1">Total Orders</div>
                        <div class="h4 fw-bold mb-0"><?= count($vendorOrders) ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="studio-card p-3 h-100">
                        <div class="small text-muted fw-semibold mb-1">Pending / To Ship</div>
                        <div class="h4 fw-bold mb-0" style="color:#FF7A00;"><?= $pendingOrdersCount ?></div>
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
                    <p class="text-muted small mb-0">When buyers place orders on your storefront, they will appear here with Order IDs and shipping controls.</p>
                </div>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($vendorOrders as $ord):
                        $stMeta = getOrderStatusMeta($ord['status']);
                    ?>
                        <div class="studio-card p-3 p-md-4">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="fw-bold font-monospace fs-6 text-primary"><?= h($ord['order_code']) ?></span>
                                    <span class="badge rounded-pill px-3 py-1.5" style="background:<?= $stMeta['bg'] ?>;color:<?= $stMeta['color'] ?>;">
                                        <i class="bi <?= $stMeta['icon'] ?> me-1"></i><?= h($stMeta['label']) ?>
                                    </span>
                                    <span class="text-muted small">· <?= !empty($ord['created_at']) ? date('d M Y, h:i A', strtotime($ord['created_at'])) : '' ?></span>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="fw-bold fs-6"><?= formatINR((float)$ord['total_amount']) ?></span>
                                    <span class="badge rounded-pill bg-light text-dark border text-uppercase"><?= h($ord['payment_method']) ?></span>
                                    <a href="../track.php?order=<?= urlencode($ord['order_code']) ?>&store=<?= urlencode($vendor['subdomain']) ?>"
                                       target="_blank" class="btn btn-gv-soft btn-sm">
                                        <i class="bi bi-truck me-1"></i>Track View
                                    </a>
                                </div>
                            </div>

                            <div class="row g-3 align-items-start">
                                <!-- Buyer & Items -->
                                <div class="col-12 col-lg-5">
                                    <div class="small fw-bold text-uppercase text-muted mb-1">Buyer &amp; Delivery Address</div>
                                    <div class="fw-bold small"><?= h($ord['buyer_name']) ?></div>
                                    <div class="small text-muted"><?= h($ord['buyer_phone']) ?><?= !empty($ord['buyer_email']) ? ' · ' . h($ord['buyer_email']) : '' ?></div>
                                    <div class="small text-muted mb-3">
                                        <?= h($ord['shipping_address']) ?>
                                        <?= !empty($ord['city']) ? ', ' . h($ord['city']) : '' ?>
                                        <?= !empty($ord['state']) ? ', ' . h($ord['state']) : '' ?>
                                        <?= !empty($ord['pincode']) ? ' - ' . h($ord['pincode']) : '' ?>
                                    </div>

                                    <div class="small fw-bold text-uppercase text-muted mb-1">Items Ordered</div>
                                    <div class="d-flex flex-column gap-1">
                                        <?php foreach ($ord['items'] as $it): ?>
                                            <div class="small d-flex justify-content-between bg-light rounded-3 px-2.5 py-1.5">
                                                <span><strong><?= (int)$it['quantity'] ?>×</strong> <?= h($it['product_name']) ?></span>
                                                <span class="fw-semibold"><?= formatINR((float)$it['unit_price'] * (int)$it['quantity']) ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <!-- Seller Fulfillment & Shipping Controls -->
                                <div class="col-12 col-lg-7">
                                    <form method="POST" action="index.php?tab=orders&vendor_id=<?= $activeVendorId ?>" class="p-3 rounded-4 border" style="background:#FAFBFD;">
                                        <input type="hidden" name="csrf_token" value="<?= h($token) ?>">
                                        <input type="hidden" name="action" value="update_order_status">
                                        <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>">

                                        <div class="row g-2 mb-2">
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label small fw-semibold mb-1">Order Status</label>
                                                <select name="status" class="form-select form-select-sm rounded-3">
                                                    <?php foreach ($orderStatuses as $sk => $sm): ?>
                                                        <option value="<?= h($sk) ?>" <?= $ord['status'] === $sk ? 'selected' : '' ?>><?= h($sm['label']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label small fw-semibold mb-1">Courier Partner (Demo API)</label>
                                                <select name="courier_name" class="form-select form-select-sm rounded-3">
                                                    <option value="">-- Select Courier --</option>
                                                    <?php
                                                    $couriers = [
                                                        'Delhivery Express (Demo API)',
                                                        'BlueDart Air (Demo API)',
                                                        'Shiprocket Surface (Demo API)',
                                                        'Xpressbees Priority (Demo API)',
                                                        'DTDC Standard (Demo API)',
                                                    ];
                                                    foreach ($couriers as $cName):
                                                    ?>
                                                        <option value="<?= h($cName) ?>" <?= $ord['courier_name'] === $cName ? 'selected' : '' ?>><?= h($cName) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>

                                        <div class="row g-2 mb-2">
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label small fw-semibold mb-1">Tracking / AWB Number</label>
                                                <input type="text" name="tracking_number" class="form-control form-control-sm rounded-3 font-monospace"
                                                       value="<?= h($ord['tracking_number']) ?>" placeholder="Auto-generated when Shipped">
                                            </div>
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label small fw-semibold mb-1">Shipment Note for Buyer</label>
                                                <input type="text" name="tracking_note" class="form-control form-control-sm rounded-3"
                                                       value="<?= h($ord['tracking_note']) ?>" placeholder="e.g. Dispatched from warehouse">
                                            </div>
                                        </div>

                                        <div class="d-flex justify-content-end">
                                            <button type="submit" class="btn btn-gv-primary btn-sm px-3">
                                                <i class="bi bi-check2-circle me-1"></i>Update Order &amp; Tracking
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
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
                        <a href="index.php?tab=products&vendor_id=<?= $activeVendorId ?>" class="btn btn-gv-soft px-4">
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
                        <form method="POST" action="index.php?tab=notifications&vendor_id=<?= $activeVendorId ?>">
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
                                            <form method="POST" action="index.php?tab=notifications&vendor_id=<?= $activeVendorId ?>" onsubmit="return confirm('Delete this notification?');">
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
                            <form method="POST" action="index.php?tab=notifications&vendor_id=<?= $activeVendorId ?>">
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

                <form method="POST" action="index.php?tab=support&vendor_id=<?= $activeVendorId ?>" class="p-3 border-top bg-white d-flex gap-2 align-items-center">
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

        function openAddDrawer() {
            document.getElementById('productDrawerTitle').textContent = 'Add New Product';
            document.getElementById('drawerSubmitBtn').innerHTML = '<i class="bi bi-plus-lg me-1"></i>Publish Product';
            document.getElementById('productDrawerForm').reset();
            document.getElementById('drawerProductId').value = '0';
            document.getElementById('drawerIsFeatured').checked = false;
            document.getElementById('drawerIsNewArrival').checked = true;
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
                document.getElementById('drawerIsFeatured').checked = Boolean(p.is_featured);
                document.getElementById('drawerIsNewArrival').checked = Boolean(p.is_new_arrival);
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
