<?php
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/order_helper.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw  = file_get_contents('php://input');
$data = json_decode($raw ?: '', true);
if (!is_array($data)) {
    $data = $_POST;
}

$vendorId        = (int)($data['vendor_id'] ?? 0);
$buyerName       = trim((string)($data['buyer_name'] ?? ''));
$buyerEmail      = strtolower(trim((string)($data['buyer_email'] ?? '')));
$buyerPhone      = trim((string)($data['buyer_phone'] ?? ''));
$shippingAddress = trim((string)($data['shipping_address'] ?? ''));
$city            = trim((string)($data['city'] ?? ''));
$state           = trim((string)($data['state'] ?? ''));
$pincode         = trim((string)($data['pincode'] ?? ''));
$paymentMethod   = trim((string)($data['payment_method'] ?? 'cod')) ?: 'cod';
$items           = $data['items'] ?? [];

if ($vendorId <= 0 || $buyerName === '' || $buyerPhone === '' || $shippingAddress === '' || !is_array($items) || count($items) === 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Please fill your name, phone, delivery address, and select at least one item.']);
    exit;
}

$pdo = getDB();

$vStmt = $pdo->prepare('SELECT id, subdomain, name FROM vendors WHERE id = ? LIMIT 1');
$vStmt->execute([$vendorId]);
$vendor = $vStmt->fetch();
if (!$vendor) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Store not found.']);
    exit;
}

$buyerId = !empty($_SESSION['buyer_id']) ? (int)$_SESSION['buyer_id'] : null;
if ($buyerId === null && $buyerEmail !== '') {
    $bStmt = $pdo->prepare('SELECT id FROM buyers WHERE email = ? LIMIT 1');
    $bStmt->execute([$buyerEmail]);
    $bRow = $bStmt->fetch();
    if ($bRow) {
        $buyerId = (int)$bRow['id'];
    }
}

$resolvedItems = [];
$totalAmount   = 0.0;
$pStmt = $pdo->prepare('SELECT id, name, price, image_path FROM products WHERE id = ? AND vendor_id = ? LIMIT 1');

foreach ($items as $item) {
    $pid = (int)($item['id'] ?? 0);
    $qty = max(1, (int)($item['qty'] ?? 1));
    if ($pid <= 0) {
        continue;
    }
    $pStmt->execute([$pid, $vendorId]);
    $prod = $pStmt->fetch();
    if ($prod) {
        $unit = (float)$prod['price'];
        $totalAmount += ($unit * $qty);
        $resolvedItems[] = [
            'product_id'       => (int)$prod['id'],
            'product_name'     => $prod['name'],
            'selected_options' => substr(trim((string)($item['selected_options'] ?? '')), 0, 250),
            'unit_price'       => $unit,
            'quantity'         => $qty,
            'image_path'       => $prod['image_path'] ?? '',
        ];
    }
}

if (count($resolvedItems) === 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Selected products could not be found.']);
    exit;
}

$orderCode = generateOrderCode($pdo);

try {
    $pdo->beginTransaction();

    $oIns = $pdo->prepare('
        INSERT INTO orders (
            order_code, vendor_id, buyer_id, buyer_name, buyer_email, buyer_phone,
            shipping_address, city, state, pincode, payment_method, total_amount,
            status, tracking_note
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "placed", ?)
    ');
    $oIns->execute([
        $orderCode, $vendorId, $buyerId, $buyerName, $buyerEmail, $buyerPhone,
        $shippingAddress, $city, $state, $pincode, $paymentMethod, $totalAmount,
        'Order received — awaiting seller confirmation'
    ]);
    $orderId = (int)$pdo->lastInsertId();

    $oiIns = $pdo->prepare('
        INSERT INTO order_items (order_id, product_id, product_name, selected_options, unit_price, quantity, image_path)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ');
    foreach ($resolvedItems as $ri) {
        $oiIns->execute([$orderId, $ri['product_id'], $ri['product_name'], $ri['selected_options'], $ri['unit_price'], $ri['quantity'], $ri['image_path']]);
    }

    $pdo->commit();

    echo json_encode([
        'ok'           => true,
        'order_code'   => $orderCode,
        'total_amount' => $totalAmount,
        'track_url'    => 'track.php?order=' . urlencode($orderCode) . '&store=' . urlencode($vendor['subdomain']),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not place order. Please try again.']);
}
