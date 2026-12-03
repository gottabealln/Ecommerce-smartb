<?php
/**
 * SmartB Database Connection (PDO) & Helpers
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'smartb');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        if (getenv('DB_SSL') === '1' || getenv('DB_SSL') === 'true') {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            $options[PDO::MYSQL_ATTR_SSL_CA] = getenv('DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt';
        }
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    }
    return $pdo;
}

function h(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool {
    return !empty($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Resolve active vendor by ?store=slug, subdomain, or default first vendor.
 */
function resolveVendor(PDO $pdo): ?array {
    $slug = null;

    if (!empty($_GET['store'])) {
        $slug = preg_replace('/[^a-z0-9\-]/i', '', strtolower(trim($_GET['store'])));
    } else {
        $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
        $host = preg_replace('/:\d+$/', '', $host);
        $parts = explode('.', $host);
        // e.g. nordiccraft.smartb.com or nordiccraft.smartb.local
        if (count($parts) >= 3 && $parts[0] !== 'www') {
            $slug = preg_replace('/[^a-z0-9\-]/i', '', $parts[0]);
        }
    }

    if ($slug) {
        $stmt = $pdo->prepare('SELECT * FROM vendors WHERE subdomain = ? LIMIT 1');
        $stmt->execute([$slug]);
        $vendor = $stmt->fetch();
        if ($vendor) {
            return $vendor;
        }
    }

    $stmt = $pdo->query('SELECT * FROM vendors ORDER BY id ASC LIMIT 1');
    return $stmt->fetch() ?: null;
}

/**
 * Build initials from a store name (e.g. "Nordic Craft Studio" -> "NC").
 */
function makeInitials(string $name): string {
    $words = preg_split('/\s+/', trim($name));
    $initials = '';
    foreach ($words as $w) {
        if ($w !== '') {
            $initials .= strtoupper(substr($w, 0, 1));
        }
        if (strlen($initials) >= 2) {
            break;
        }
    }
    return $initials ?: 'SB';
}

/**
 * Resolve an image path for display from root or /admin.
 */
function assetUrl(?string $path, string $prefix = ''): string {
    if (!$path) {
        return '';
    }
    if (preg_match('#^(https?://|data:image/)#i', $path)) {
        return $path;
    }
    return $prefix . ltrim($path, '/');
}

/**
 * Format an amount in Indian Rupees (e.g. ₹1,499 or ₹1,499.50).
 */
function formatINR(float $amount): string {
    $isWhole = abs($amount - round($amount)) < 0.005;
    return '₹' . number_format($amount, $isWhole ? 0 : 2);
}
