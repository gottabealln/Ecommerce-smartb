<?php
require_once dirname(__DIR__) . '/includes/db.php';

header('Content-Type: application/json; charset=utf-8');

$pdo = getDB();

// POST: Subscribe buyer device to a store's notifications
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    $vendorId = (int)($data['vendor_id'] ?? 0);
    $token    = trim((string)($data['subscriber_token'] ?? ''));
    $device   = substr(trim((string)($data['device_label'] ?? 'Web Browser')), 0, 110);

    if ($vendorId <= 0 || $token === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid subscription request.']);
        exit;
    }

    try {
        $chk = $pdo->prepare('SELECT id FROM notification_subscribers WHERE vendor_id = ? AND subscriber_token = ? LIMIT 1');
        $chk->execute([$vendorId, $token]);
        if (!$chk->fetch()) {
            $ins = $pdo->prepare('INSERT INTO notification_subscribers (vendor_id, subscriber_token, device_label) VALUES (?, ?, ?)');
            $ins->execute([$vendorId, $token, $device]);
        }
        $latestId = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM store_notifications WHERE vendor_id = {$vendorId} AND is_active = 1")->fetchColumn();
        echo json_encode(['ok' => true, 'latest_id' => $latestId]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Could not save subscription.']);
    }
    exit;
}

// GET: Fetch active notifications for a vendor (supports since_id polling + recent list)
$vendorId = (int)($_GET['vendor_id'] ?? 0);
$sinceId  = (int)($_GET['since_id'] ?? 0);

if ($vendorId <= 0) {
    echo json_encode(['ok' => true, 'notifications' => [], 'latest_id' => 0]);
    exit;
}

try {
    if ($sinceId > 0) {
        $stmt = $pdo->prepare('
            SELECT id, notif_type, title, body, target_url, created_at
            FROM store_notifications
            WHERE vendor_id = ? AND is_active = 1 AND id > ?
            ORDER BY id ASC
            LIMIT 10
        ');
        $stmt->execute([$vendorId, $sinceId]);
    } else {
        $stmt = $pdo->prepare('
            SELECT id, notif_type, title, body, target_url, created_at
            FROM store_notifications
            WHERE vendor_id = ? AND is_active = 1
            ORDER BY id DESC
            LIMIT 10
        ');
        $stmt->execute([$vendorId]);
    }
    $rows = $stmt->fetchAll();

    $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM store_notifications WHERE vendor_id = ? AND is_active = 1');
    $maxStmt->execute([$vendorId]);
    $latestId = (int)$maxStmt->fetchColumn();

    echo json_encode([
        'ok'            => true,
        'latest_id'     => $latestId,
        'notifications' => $rows,
    ]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'notifications' => [], 'latest_id' => 0]);
}
