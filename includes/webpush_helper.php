<?php
/**
 * SmartB Pure-PHP Web Push (RFC 8292 VAPID ES256) Helper
 * Delivers real background push notifications to devices even when the app/browser is closed.
 */

function b64urlEncode(string $bin): string {
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

/**
 * Convert OpenSSL ASN.1 DER ECDSA signature to raw 64-byte (r || s) format for ES256 JWT.
 */
function derToRawEcdsaSig(string $der): ?string {
    $pos = 0;
    $len = strlen($der);
    if ($len < 8 || ord($der[$pos++]) !== 0x30) {
        return null;
    }
    $seqLen = ord($der[$pos++]);
    if ($seqLen & 0x80) {
        $pos += ($seqLen & 0x7f);
    }
    if ($pos >= $len || ord($der[$pos++]) !== 0x02) {
        return null;
    }
    $rLen = ord($der[$pos++]);
    $r    = substr($der, $pos, $rLen);
    $pos += $rLen;
    if ($pos >= $len || ord($der[$pos++]) !== 0x02) {
        return null;
    }
    $sLen = ord($der[$pos++]);
    $s    = substr($der, $pos, $sLen);

    $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
    $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);
    return substr($r, -32) . substr($s, -32);
}

/**
 * Load or auto-generate persistent P-256 VAPID keypair.
 */
function getVapidKeys(): ?array {
    $envPub  = trim((string)(getenv('VAPID_PUBLIC_KEY') ?: ''));
    $envPriv = trim((string)(getenv('VAPID_PRIVATE_PEM') ?: ''));
    if ($envPub !== '' && $envPriv !== '') {
        return [
            'public_key'  => $envPub,
            'private_pem' => str_replace('\n', "\n", $envPriv),
        ];
    }

    $localKeyFile = __DIR__ . '/vapid_keys.json';
    $tmpKeyFile   = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'smartb_vapid_keys.json';

    foreach ([$localKeyFile, $tmpKeyFile] as $candidate) {
        if (file_exists($candidate)) {
            $json = json_decode((string)@file_get_contents($candidate), true);
            if (is_array($json) && !empty($json['public_key']) && !empty($json['private_pem'])) {
                return $json;
            }
        }
    }

    $opts = [
        'curve_name'       => 'prime256v1',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
    ];
    if (file_exists('c:/xampp/apache/conf/openssl.cnf')) {
        $opts['config'] = 'c:/xampp/apache/conf/openssl.cnf';
    }

    $res = @openssl_pkey_new($opts);
    if (!$res) {
        return null;
    }
    $details = openssl_pkey_get_details($res);
    if (empty($details['ec']['x']) || empty($details['ec']['y'])) {
        return null;
    }

    $x = str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT);
    $y = str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
    $uncompressedPub = "\x04" . $x . $y;

    $privPem = '';
    if (!@openssl_pkey_export($res, $privPem, null, $opts)) {
        return null;
    }

    $keys = [
        'public_key'  => b64urlEncode($uncompressedPub),
        'private_pem' => $privPem,
    ];

    $encoded = json_encode($keys, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (@is_writable(__DIR__)) {
        @file_put_contents($localKeyFile, $encoded);
    } else {
        @file_put_contents($tmpKeyFile, $encoded);
    }
    return $keys;
}

/**
 * Create a signed RFC 8292 VAPID JWT for a given push endpoint origin.
 */
function buildVapidJwt(string $endpoint, array $keys, string $subject = 'mailto:admin@smartb.com'): ?string {
    $parts = parse_url($endpoint);
    if (empty($parts['scheme']) || empty($parts['host'])) {
        return null;
    }
    $aud = $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');

    $header  = b64urlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $payload = b64urlEncode(json_encode([
        'aud' => $aud,
        'exp' => time() + 43200,
        'sub' => $subject,
    ]));

    $signingInput = $header . '.' . $payload;
    $derSig       = '';
    $privKey      = @openssl_pkey_get_private($keys['private_pem']);
    if (!$privKey || !@openssl_sign($signingInput, $derSig, $privKey, OPENSSL_ALGO_SHA256)) {
        return null;
    }

    $rawSig = derToRawEcdsaSig($derSig);
    if (!$rawSig) {
        return null;
    }

    return $signingInput . '.' . b64urlEncode($rawSig);
}

/**
 * Send background Web Push wake-up (RFC 8292 tickle) to all subscribed buyer devices for a vendor.
 * The Service Worker wakes up in the background, fetches the latest alert, and displays an OS notification.
 */
function sendWebPushToVendor(PDO $pdo, int $vendorId): int {
    if (!function_exists('curl_init')) {
        return 0;
    }
    $keys = getVapidKeys();
    if (!$keys) {
        return 0;
    }

    try {
        $stmt = $pdo->prepare('
            SELECT id, push_endpoint
            FROM notification_subscribers
            WHERE vendor_id = ? AND push_endpoint IS NOT NULL AND push_endpoint != ""
        ');
        $stmt->execute([$vendorId]);
        $subs = $stmt->fetchAll();
    } catch (Throwable $e) {
        return 0;
    }

    $sentCount = 0;
    foreach ($subs as $sub) {
        $endpoint = trim((string)$sub['push_endpoint']);
        $jwt      = buildVapidJwt($endpoint, $keys);
        if (!$jwt) {
            continue;
        }

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => '',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_HTTPHEADER     => [
                'Authorization: vapid t=' . $jwt . ', k=' . $keys['public_key'],
                'TTL: 86400',
                'Urgency: high',
                'Content-Length: 0',
            ],
        ]);
        curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode >= 200 && $httpCode < 300) {
            $sentCount++;
        } elseif ($httpCode === 404 || $httpCode === 410) {
            // Clean up expired push subscription
            $pdo->prepare('DELETE FROM notification_subscribers WHERE id = ?')->execute([(int)$sub['id']]);
        }
    }

    return $sentCount;
}
