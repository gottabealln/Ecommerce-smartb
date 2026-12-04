<?php
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/webpush_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$pdo = getDB();

// GET ?action=vapid_public_key
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'vapid_public_key') {
    $keys = getVapidKeys();
    echo json_encode([
        'ok'         => $keys !== null,
        'public_key' => $keys['public_key'] ?? '',
    ]);
    exit;
}

// POST: Subscribe buyer device (with real Web Push endpoint + keys)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    $vendorId = (int)($data['vendor_id'] ?? 0);
    $token    = trim((string)($data['subscriber_token'] ?? ''));
    $device   = substr(trim((string)($data['device_label'] ?? 'Web Browser')), 0, 110);
    $endpoint = trim((string)($data['push_endpoint'] ?? ''));
    $p256dh   = trim((string)($data['push_p256dh'] ?? ''));
    $auth     = trim((string)($data['push_auth'] ?? ''));

    if ($vendorId <= 0 || $token === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid subscription request.']);
        exit;
    }

    try {
        $chk = $pdo->prepare('SELECT id FROM notification_subscribers WHERE vendor_id = ? AND subscriber_token = ? LIMIT 1');
        $chk->execute([$vendorId, $token]);
        $existing = $chk->fetch();
        if ($existing) {
            $upd = $pdo->prepare('
                UPDATE notification_subscribers
                SET device_label = ?, push_endpoint = ?, push_p256dh = ?, push_auth = ?
                WHERE id = ?
            ');
            $upd->execute([$device, $endpoint, $p256dh, $auth, (int)$existing['id']]);
        } else {
            $ins = $pdo->prepare('
                INSERT INTO notification_subscribers (vendor_id, subscriber_token, device_label, push_endpoint, push_p256dh, push_auth)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            $ins->execute([$vendorId, $token, $device, $endpoint, $p256dh, $auth]);
        }

        $latestId = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM store_notifications WHERE vendor_id = {$vendorId} AND is_active = 1")->fetchColumn();
        echo json_encode([
            'ok'              => true,
            'latest_id'       => $latestId,
            'background_push' => $endpoint !== '',
        ]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Could not save subscription.']);
    }
    exit;
}

// GET ?endpoint=... (Called by Service Worker in the background when woken up by a Web Push!)
if (!empty($_GET['endpoint'])) {
    $ep = trim((string)$_GET['endpoint']);
    try {
        $sStmt = $pdo->prepare('
            SELECT n.id, n.notif_type, n.title, n.body, n.target_url, v.name AS store_name
            FROM notification_subscribers s
            INNER JOIN store_notifications n ON n.vendor_id = s.vendor_id AND n.is_active = 1
            INNER JOIN vendors v ON v.id = s.vendor_id
            WHERE s.push_endpoint = ?
            ORDER BY n.id DESC
            LIMIT 1
        ');
        $sStmt->execute([$ep]);
        $row = $sStmt->fetch();
        echo json_encode(['ok' => true, 'notification' => $row ?: null]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'notification' => null]);
    }
    exit;
}

// GET ?vendor_id=...&since_id=... (Foreground polling + bell history)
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
