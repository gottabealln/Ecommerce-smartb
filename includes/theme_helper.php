<?php
/**
 * Dynamic Per-Seller Theme Color Engine
 * Derives a complete, accessible storefront CSS variable palette from
 * each seller's logo primary & accent colors.
 */

function sanitizeHexColor(?string $hex, string $fallback): string {
    $hex = trim((string)$hex);
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
        return strtoupper($hex);
    }
    return strtoupper($fallback);
}

function hexToRgbArray(string $hex): array {
    $hex = ltrim($hex, '#');
    return [
        hexdec(substr($hex, 0, 2)),
        hexdec(substr($hex, 2, 2)),
        hexdec(substr($hex, 4, 2)),
    ];
}

function rgbArrayToHex(int $r, int $g, int $b): string {
    return sprintf(
        '#%02X%02X%02X',
        max(0, min(255, $r)),
        max(0, min(255, $g)),
        max(0, min(255, $b))
    );
}

/**
 * Blend a hex color toward white (amount > 0) or black (amount < 0).
 * $amount in [-1.0, 1.0].
 */
function blendHex(string $hex, float $amount): string {
    [$r, $g, $b] = hexToRgbArray($hex);
    if ($amount >= 0) {
        $r = (int)round($r + (255 - $r) * $amount);
        $g = (int)round($g + (255 - $g) * $amount);
        $b = (int)round($b + (255 - $b) * $amount);
    } else {
        $f = 1.0 + $amount;
        $r = (int)round($r * $f);
        $g = (int)round($g * $f);
        $b = (int)round($b * $f);
    }
    return rgbArrayToHex($r, $g, $b);
}

/**
 * Output a <style> tag overriding CSS variables for the active vendor's brand colors.
 */
function renderVendorThemeStyle(array $vendor): string {
    $primary = sanitizeHexColor($vendor['theme_primary'] ?? null, '#003B95');
    $accent  = sanitizeHexColor($vendor['theme_accent'] ?? null, '#FF7A00');

    $primaryDeep = blendHex($primary, -0.24);
    $primaryDark = blendHex($primary, -0.45);
    $primarySoft = blendHex($primary, 0.89);
    $primaryBorder = blendHex($primary, 0.72);
    $canvasBg    = blendHex($primary, 0.95);

    $accentDeep  = blendHex($accent, -0.14);
    $accentText  = blendHex($accent, -0.22);
    $accentSoft  = blendHex($accent, 0.87);
    $accentBorder = blendHex($accent, 0.68);

    [$pr, $pg, $pb] = hexToRgbArray($primary);
    [$ar, $ag, $ab] = hexToRgbArray($accent);

    return <<<HTML
    <style id="vendorDynamicTheme">
        :root {
            --gv-blue: {$primary};
            --gv-blue-deep: {$primaryDeep};
            --gv-indigo: {$primaryDark};
            --gv-accent: {$accent};
            --gv-accent-deep: {$accentDeep};
            --gv-accent-text: {$accentText};
            --gv-bg: {$canvasBg};
            --gv-lavender-soft: {$primarySoft};
            --gv-pink: {$accentSoft};
            --gv-border-primary: {$primaryBorder};
            --gv-border-accent: {$accentBorder};
            --gv-primary-rgb: {$pr}, {$pg}, {$pb};
            --gv-accent-rgb: {$ar}, {$ag}, {$ab};
            --gv-shadow-sm: 0 6px 20px rgba({$pr}, {$pg}, {$pb}, 0.06);
            --gv-shadow-md: 0 14px 36px rgba({$pr}, {$pg}, {$pb}, 0.11);
            --gv-shadow-blue: 0 10px 24px rgba({$ar}, {$ag}, {$ab}, 0.28);
        }
    </style>
HTML;
}
