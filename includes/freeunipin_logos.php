<?php
// Game logo addresses taken from freeunipin.com's own product pages (their images live on admin.freeunipin.com).
// 'codes' = our internal game code -> logo URL.  'names' = Free Unipin product name (lower case) -> logo URL,
// used when you add a new game with "Bulk add". The shop stores the URL and serves it through image-proxy.php
// (cached), and falls back to the bundled assets/fu-logos/<code>.svg badge if the URL ever stops working.
// Games with no entry here (Sri Lanka, Unipin Account) simply keep the bundled badge.
$b = 'https://admin.freeunipin.com/uploads/';
return [
    'codes' => [
        'fu_uid_bd'    => $b . '09082026434168640.webp', // UID TOPUP (BD)
        'fu_unipin_bd' => $b . '09082026434498050.webp', // Unipin Voucher (BD)
        'fu_ff_bd'     => $b . '09082026449591000.webp', // WEEKLY LITE (BD)
        'fu_ff_id'     => $b . '09082026435545530.webp', // UID TOPUP (ID)
        'fu_ff_sg'     => $b . '1209202694688860.webp',  // UID TOPUP (SG)
        'fu_ff_sgmy'   => $b . '120920261715133740.webp',// UID TOPUP (SG/MY)
        'fu_uid_tw'    => $b . '1209202694431260.webp',  // UID TOPUP (TW)
        'fu_imo'       => $b . '05092026147366600.webp', // IMO Diamond Top Up
        'fu_bigo'      => $b . '17092026025346630.webp', // Bigo Live Diamonds
        'fu_roblox_us' => $b . '14092026258272680.webp', // Roblox Gift Card (US)
        'fu_pubg_uc'   => $b . '071120258495375.jpeg',   // PUBG UC Voucher
        'fu_ff_like'   => $b . '1307202623307760.webp',  // FF LIKE (ALL SERVER)
        'fu_shell_id'  => $b . '240720261052538690.webp',// ID SHELL
        'fu_shell_sg'  => $b . '1209202684669690.webp',  // SG SHELL
        'fu_shell_ph'  => $b . '200920262330487740.webp',// GARENA SHELL ALL SERVER (best match for PH shell - check)
    ],
    'names' => [
        'my shell'                => $b . '11092026235774730.webp',
        'smile one (brazil)'      => $b . '14092026114146600.webp',
        'unipin uc kh'            => $b . '0908202645913510.webp',
        'uid topup (my)'          => $b . '12092026109526020.webp',
        'uid topup (sg)'          => $b . '1209202694688860.webp',
        'uid topup (id)'          => $b . '09082026435545530.webp',
        'uid topup (tw)'          => $b . '1209202694431260.webp',
        'uid topup (bd)'          => $b . '09082026434168640.webp',
        'lavel up pass (bd)'      => $b . '09082026435367000.webp',
        'weekly lite (bd)'        => $b . '09082026449591000.webp',
        'garena shell all server' => $b . '200920262330487740.webp',
        'id shell'                => $b . '240720261052538690.webp',
        'sg shell'                => $b . '1209202684669690.webp',
    ],
];
