<?php
// ============================================================================
// Payment logos that can never show up broken.
// ----------------------------------------------------------------------------
// Every logo is drawn as inline SVG, so it needs no download, no proxy and no
// cache. If you want the OFFICIAL artwork, drop a file called
//   assets/pay-logos/<key>.svg   (or .png / .webp)
// next to the others (keys: bkash, nagad, rocket, visa, mastercard, usdt, bnb).
// It is laid on top automatically; if the file is missing or fails to load the
// built-in drawing underneath stays visible.
// ============================================================================

function sft_pay_logo_svg(string $key): string {
    switch ($key) {
        case 'bkash':
            return '<svg viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="12" fill="#E2136E"/><path d="M13 31.5 24 12l11 19.5-11 4.5z" fill="#fff" opacity=".96"/><path d="M24 12v24l-11-4.500z" fill="#fff" opacity=".7"/><path d="M24 20.500 30 31l-6 2.200z" fill="#E2136E"/></svg>';
        case 'nagad':
            return '<svg viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="12" fill="#F26A21"/><path d="M12 36V13h5.200l13.600 14.800V13H36v23h-5L17.200 21.200V36z" fill="#fff"/><rect x="12" y="38" width="24" height="2.600" rx="1.300" fill="#FFD3B8"/></svg>';
        case 'rocket':
            return '<svg viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="12" fill="#8C3494"/><path d="M24 8c6 4.500 8.500 11.500 7 20l-3.500 4.500h-7L17 28c-1.500-8.500 1-15.500 7-20z" fill="#fff"/><circle cx="24" cy="20" r="3.400" fill="#8C3494"/><path d="M17 27.500 11.500 33l1 4.500 5.500-3zm14 0 5.500 5.500-1 4.500-5.500-3z" fill="#E7C6EA"/><path d="M21.500 34.500h5L24 41z" fill="#FFB547"/></svg>';
        case 'visa':
            return '<svg viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="12" fill="#fff"/><rect x=".75" y=".75" width="46.500" height="46.500" rx="11.250" fill="none" stroke="#D9DEEA" stroke-width="1.500"/><text x="24" y="29" text-anchor="middle" font-family="Arial,Helvetica,sans-serif" font-weight="900" font-style="italic" font-size="15" fill="#1A1F71" letter-spacing="-.5">VISA</text></svg>';
        case 'mastercard':
            return '<svg viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="12" fill="#fff"/><rect x=".75" y=".75" width="46.500" height="46.500" rx="11.250" fill="none" stroke="#E3E6EE" stroke-width="1.500"/><circle cx="19" cy="24" r="9" fill="#EB001B"/><circle cx="29" cy="24" r="9" fill="#F79E1B"/><path d="M24 16.200a9 9 0 0 1 0 15.600 9 9 0 0 1 0-15.600z" fill="#FF5F00"/></svg>';
        case 'usdt':
            return '<svg viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="24" fill="#26A17B"/><path d="M13.500 13.500h21v5H27v3.300c4.800.3 8.300 1.300 8.300 2.600s-3.500 2.300-8.300 2.600V36h-6V27c-4.800-.3-8.300-1.300-8.300-2.600s3.500-2.300 8.300-2.600v-3.300h-7.500z" fill="#fff"/><ellipse cx="24" cy="24.400" rx="6.200" ry="1.300" fill="#26A17B"/></svg>';
        case 'bnb':
            return '<svg viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="24" fill="#F3BA2F"/><g fill="#1E2026"><path d="M24 10.500l3.600 3.600-3.600 3.600-3.600-3.600z"/><path d="M13.400 21l3.600 3.600-3.600 3.600-3.600-3.600zM34.600 21l3.600 3.600-3.600 3.600-3.600-3.600z"/><path d="M24 31.300l3.600 3.600-3.600 3.600-3.600-3.600z"/><path d="M24 20.500l3.500 3.500-3.500 3.500-3.500-3.500z"/></g></svg>';
    }
    return '<svg viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="12" fill="#64748B"/><path d="M14 18h20v14H14z" fill="none" stroke="#fff" stroke-width="2.500"/><path d="M14 23h20" stroke="#fff" stroke-width="2.500"/></svg>';
}

function sft_pay_logo(string $key, int $size = 36, string $label = ''): string {
    $key = preg_replace('/[^a-z0-9_-]/', '', strtolower($key));
    $img = '';
    foreach (['svg', 'png', 'webp'] as $ext) {
        if (is_file(__DIR__ . '/../assets/pay-logos/' . $key . '.' . $ext)) {
            $img = '<img src="assets/pay-logos/' . e($key) . '.' . $ext . '" alt="" loading="lazy" decoding="async" onerror="this.remove()">';
            break;
        }
    }
    $title = $label !== '' ? $label : ucfirst($key);
    return '<span class="sft-pl" style="--pl:' . (int)$size . 'px" role="img" aria-label="' . e($title) . '" title="' . e($title) . '">' . sft_pay_logo_svg($key) . $img . '</span>';
}

function sft_pay_logo_css(): string {
    return '.sft-pl{position:relative;display:inline-block;width:var(--pl,36px);height:var(--pl,36px);flex:none;vertical-align:middle;border-radius:28%}'
        . '.sft-pl>svg,.sft-pl>img{position:absolute;inset:0;width:100%;height:100%;display:block;border-radius:inherit;object-fit:contain}'
        . '.sft-pl>img{background:#fff}';
}
