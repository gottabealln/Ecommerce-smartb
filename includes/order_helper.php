<?php
/**
 * SmartB Order, Status & Demo Tracking API Helpers
 */

function getOrderStatuses(): array {
    return [
        'placed'           => ['label' => 'Order Placed',     'bg' => '#EBF2FF', 'color' => '#003B95', 'icon' => 'bi-receipt',           'step' => 1],
        'confirmed'        => ['label' => 'Confirmed',        'bg' => '#E0F2FE', 'color' => '#0369A1', 'icon' => 'bi-check2-circle',     'step' => 2],
        'packed'           => ['label' => 'Packed',           'bg' => '#FEF3C7', 'color' => '#B45309', 'icon' => 'bi-box-seam-fill',     'step' => 3],
        'shipped'          => ['label' => 'Shipped',          'bg' => '#FFF2E6', 'color' => '#D95800', 'icon' => 'bi-truck',             'step' => 4],
        'out_for_delivery' => ['label' => 'Out for Delivery', 'bg' => '#F3E8FF', 'color' => '#7C3AED', 'icon' => 'bi-geo-alt-fill',      'step' => 5],
        'delivered'        => ['label' => 'Delivered',        'bg' => '#ECFDF5', 'color' => '#047857', 'icon' => 'bi-bag-check-fill',    'step' => 6],
        'cancelled'        => ['label' => 'Cancelled',        'bg' => '#FEF2F2', 'color' => '#DC2626', 'icon' => 'bi-x-circle-fill',     'step' => 0],
    ];
}

function getOrderStatusMeta(string $status): array {
    $all = getOrderStatuses();
    return $all[$status] ?? $all['placed'];
}

function generateOrderCode(PDO $pdo): string {
    $year = date('Y');
    for ($i = 0; $i < 8; $i++) {
        $code = 'SB-' . $year . '-' . random_int(1000, 9999);
        $chk  = $pdo->prepare('SELECT id FROM orders WHERE order_code = ? LIMIT 1');
        $chk->execute([$code]);
        if (!$chk->fetch()) {
            return $code;
        }
    }
    return 'SB-' . $year . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
}

function generateDemoTrackingNumber(string $courierName = ''): string {
    $prefix = 'SR';
    $lower  = strtolower($courierName);
    if (str_contains($lower, 'delhivery')) {
        $prefix = 'DLV';
    } elseif (str_contains($lower, 'bluedart')) {
        $prefix = 'BD';
    } elseif (str_contains($lower, 'xpress')) {
        $prefix = 'XB';
    } elseif (str_contains($lower, 'dtdc')) {
        $prefix = 'DT';
    }
    return $prefix . random_int(10000000, 99999999) . 'IN';
}

/**
 * Generates demo courier tracking checkpoints based on current order status.
 * Designed as a clean drop-in adapter for a future Shiprocket / Delhivery / EasyPost API.
 */
function getDemoTrackingTimeline(array $order): array {
    $status    = $order['status'] ?? 'placed';
    $meta      = getOrderStatusMeta($status);
    $step      = $meta['step'];
    $createdTs = !empty($order['created_at']) ? strtotime($order['created_at']) : time();
    $shippedTs = !empty($order['shipped_at']) ? strtotime($order['shipped_at']) : ($createdTs + 43200);
    $city      = trim((string)($order['city'] ?? '')) ?: 'Destination City';
    $courier   = trim((string)($order['courier_name'] ?? '')) ?: 'SmartB Logistics (Demo API)';
    $note      = trim((string)($order['tracking_note'] ?? ''));

    $events = [
        [
            'key'      => 'placed',
            'title'    => 'Order Placed',
            'desc'     => 'Order ' . ($order['order_code'] ?? '') . ' received by seller storefront.',
            'time'     => date('d M Y, h:i A', $createdTs),
            'done'     => $step >= 1,
            'current'  => $step === 1,
        ],
        [
            'key'      => 'confirmed',
            'title'    => 'Order Confirmed',
            'desc'     => 'Seller verified inventory and accepted your order.',
            'time'     => $step >= 2 ? date('d M Y, h:i A', $createdTs + 3600) : 'Pending',
            'done'     => $step >= 2,
            'current'  => $step === 2,
        ],
        [
            'key'      => 'packed',
            'title'    => 'Packed & Ready for Pickup',
            'desc'     => 'Package sealed and shipping label generated via Demo Courier API.',
            'time'     => $step >= 3 ? date('d M Y, h:i A', $createdTs + 14400) : 'Pending',
            'done'     => $step >= 3,
            'current'  => $step === 3,
        ],
        [
            'key'      => 'shipped',
            'title'    => 'Shipped via ' . $courier,
            'desc'     => $note !== '' ? $note : 'Picked up by courier partner and departed origin sorting facility.',
            'time'     => $step >= 4 ? date('d M Y, h:i A', $shippedTs) : 'Awaiting dispatch',
            'done'     => $step >= 4,
            'current'  => $step === 4,
        ],
        [
            'key'      => 'out_for_delivery',
            'title'    => 'Out for Delivery in ' . $city,
            'desc'     => 'Delivery executive is on the way to your address.',
            'time'     => $step >= 5 ? date('d M Y, h:i A', $shippedTs + 36000) : 'Upcoming',
            'done'     => $step >= 5,
            'current'  => $step === 5,
        ],
        [
            'key'      => 'delivered',
            'title'    => 'Delivered',
            'desc'     => 'Package handed over to recipient.',
            'time'     => $step >= 6 ? (!empty($order['delivered_at']) ? date('d M Y, h:i A', strtotime($order['delivered_at'])) : date('d M Y, h:i A', $shippedTs + 50400)) : 'Est. ' . date('d M Y', $createdTs + 3 * 86400),
            'done'     => $step >= 6,
            'current'  => $step === 6,
        ],
    ];

    return $events;
}
