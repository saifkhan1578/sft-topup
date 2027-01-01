<?php
// =====================================================================
//  USDT on EVM chains (default: BNB Smart Chain / BEP20) - auto-verified deposits.
//
//  Flow: user picks USDT in Add Money -> a deposit is created with a UNIQUE exact
//  amount (e.g. 10.037) -> user sends that exact amount to OUR 0x address (Trust Wallet)
//  -> the server reads the token's Transfer events from a public RPC node (eth_getLogs),
//  matches the exact amount, waits for enough confirmations, then credits the wallet
//  through credit_deposit_to_wallet() (same single-use TxID guard as the BDT gateways).
//  Nothing the browser says is trusted: only the blockchain's answer credits money.
//
//  TO ADD / CHANGE A NETWORK: edit usdt_chains() below (chain id, token contract,
//  decimals, confirmations, RPC list). Nothing else in the code is chain specific.
// =====================================================================

const USDT_PAY_WINDOW     = 1800;   // seconds the user has to pay (30 min)
const USDT_GRACE          = 10800;  // still auto-credit a late payment for 3 more hours
const USDT_METHOD         = 'usdt_evm';
const USDT_TRANSFER_TOPIC = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef'; // keccak("Transfer(address,address,uint256)")

// ---------------------------------------------------------------------
//  Network table.  decimals + contract are verified again at runtime by
//  Admin -> USDT -> "Check connection" (it asks the token itself for decimals()).
//  'testnet' => true chains are for the Admin test page ONLY and can never
//  be chosen for real customer payments or credit a wallet.
// ---------------------------------------------------------------------
function usdt_chains(): array {
    return [
        'bsc' => [
            'key' => 'bsc', 'name' => 'BNB Smart Chain', 'std' => 'BEP20', 'label' => 'BNB Smart Chain (BEP20)',
            'chain_id' => 56, 'symbol' => 'USDT',
            'contract' => '0x55d398326f99059fF775485246999027B3197955', 'decimals' => 18,   // BEP20 USDT = 18 decimals
            'confirmations' => 15, 'block_time' => 0.75, 'log_chunk' => 5000, 'testnet' => false,
            'rpcs' => [
                'https://bsc-rpc.publicnode.com',
                'https://bsc.drpc.org',
                'https://1rpc.io/bnb',
                'https://bsc-dataseed.bnbchain.org',
            ],
            'tx_url' => 'https://bscscan.com/tx/', 'addr_url' => 'https://bscscan.com/address/',
        ],
        'polygon' => [
            'key' => 'polygon', 'name' => 'Polygon', 'std' => 'Polygon PoS', 'label' => 'Polygon (PoS)',
            'chain_id' => 137, 'symbol' => 'USDT',
            'contract' => '0xc2132D05D31c914a87C6611C10748AEb04B58e8F', 'decimals' => 6,
            'confirmations' => 64, 'block_time' => 2.0, 'log_chunk' => 3000, 'testnet' => false,
            'rpcs' => [
                'https://polygon-bor-rpc.publicnode.com',
                'https://polygon.drpc.org',
                'https://1rpc.io/matic',
                'https://polygon-rpc.com',
            ],
            'tx_url' => 'https://polygonscan.com/tx/', 'addr_url' => 'https://polygonscan.com/address/',
        ],
        'bsc_test' => [
            'key' => 'bsc_test', 'name' => 'BSC Testnet', 'std' => 'BEP20 (TEST)', 'label' => 'BSC Testnet (TEST ONLY - fake tokens)',
            'chain_id' => 97, 'symbol' => 'USDT',
            'contract' => '0x337610d27c682E347C9cD60BD4b3b107C9d34dDd', 'decimals' => 18,
            'confirmations' => 3, 'block_time' => 3.0, 'log_chunk' => 3000, 'testnet' => true,
            'rpcs' => [
                'https://bsc-testnet-rpc.publicnode.com',
                'https://bnb-testnet.api.onfinality.io/public',
                'https://data-seed-prebsc-1-s1.bnbchain.org:8545',
            ],
            'tx_url' => 'https://testnet.bscscan.com/tx/', 'addr_url' => 'https://testnet.bscscan.com/address/',
        ],
    ];
}
function usdt_chain_cfg(?string $key): array {
    $all = usdt_chains();
    $key = (string)$key;
    return $all[$key] ?? $all['bsc'];
}
// The network real customers pay on (chosen in Admin -> Settings). Never a testnet.
function usdt_active_chain(): string {
    try { $k = trim(get_setting('usdt_chain', 'bsc')); } catch (Throwable $e) { $k = 'bsc'; }
    $all = usdt_chains();
    return (isset($all[$k]) && empty($all[$k]['testnet'])) ? $k : 'bsc';
}

// ---------------------------------------------------------------------
//  Database columns + default settings (runs once, then remembers).
// ---------------------------------------------------------------------
function usdt_schema_ready(): void {
    static $done = false;
    if ($done) return;
    if (is_file(rtrim(sys_get_temp_dir(), '/\\') . '/sft_schema_ready_' . md5(dirname(__DIR__)) . '.flag')) return;
    $done = true;
    try {
        if (get_setting('usdt_schema_v', '') === '40') return;
    } catch (Throwable $e) { return; }
    $pdo = db();
    foreach ([
        "ALTER TABLE deposits ADD COLUMN pay_method VARCHAR(16) NULL",
        "ALTER TABLE deposits ADD COLUMN usdt_exact DECIMAL(18,6) NULL",
        "ALTER TABLE deposits ADD COLUMN usdt_address VARCHAR(64) NULL",
        "ALTER TABLE deposits ADD COLUMN usdt_created_ts INT UNSIGNED NULL",
        "ALTER TABLE deposits ADD COLUMN usdt_expires_ts INT UNSIGNED NULL",
        "ALTER TABLE deposits ADD COLUMN is_test TINYINT NOT NULL DEFAULT 0",
        "ALTER TABLE deposits ADD COLUMN usdt_chain VARCHAR(16) NULL",
    ] as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) { /* already exists */ }
    }
    try {
        $ins = $pdo->prepare("INSERT IGNORE INTO settings (setting_key, value) VALUES (?, ?)");
        $ins->execute(['usdt_enabled', '1']);
        $ins->execute(['usdt_chain', 'bsc']);
        $ins->execute(['usdt_min_crypto', '5']);
        $pdo->prepare("INSERT INTO settings (setting_key, value) VALUES ('usdt_schema_v', '40') ON DUPLICATE KEY UPDATE value='40'")->execute();
    } catch (Throwable $e) {}
}

// ---------------------------------------------------------------------
//  Settings helpers
// ---------------------------------------------------------------------
function usdt_address(): string {
    usdt_schema_ready();
    return trim(get_setting('usdt_evm_address', ''));
}
function usdt_enabled(): bool {
    usdt_schema_ready();
    $chk = evm_address_check(usdt_address());
    return get_setting('usdt_enabled', '1') === '1' && $chk['ok'];
}
// Minimum crypto deposit in USDT (separate from the BDT min_deposit). Default 5.
function usdt_min_crypto(): float {
    $v = (float)get_setting('usdt_min_crypto', '5');
    return $v >= 1 ? round($v, 2) : 5.0;
}
function usdt_rpc_url_ok(string $u): bool {
    return (bool)preg_match('#^https://[A-Za-z0-9._~:/?\#\[\]@!$&\'()*+,;=%-]{6,400}$#', $u);
}
// Optional custom RPC URL (e.g. your own free NodeReal / dRPC / Alchemy URL that contains your key).
// config.secrets.php (EVM_RPC_URL) wins; otherwise the URL saved in the Admin panel.
function usdt_rpc_custom(): string {
    if (defined('EVM_RPC_URL') && trim((string)EVM_RPC_URL) !== '') return trim((string)EVM_RPC_URL);
    try { return trim(get_setting('evm_rpc_url', '')); } catch (Throwable $e) { return ''; }
}
function usdt_rpc_custom_source(): string {
    if (defined('EVM_RPC_URL') && trim((string)EVM_RPC_URL) !== '') return 'config.secrets.php';
    try { if (trim(get_setting('evm_rpc_url', '')) !== '') return 'Admin panel'; } catch (Throwable $e) {}
    return '';
}

// ---------------------------------------------------------------------
//  Pure-PHP Keccak-256 (Ethereum's hash; PHP's sha3 is a different function)
//  Used only for the EIP-55 address checksum. Has a built-in self-test.
// ---------------------------------------------------------------------
function evm_rotl64(int $x, int $n): int {
    if ($n === 0) return $x;
    return ($x << $n) | (($x >> (64 - $n)) & ((1 << $n) - 1));
}
function evm_keccak256(string $data): string {
    static $rc = null, $rot = [0,1,62,28,27, 36,44,6,55,20, 3,10,43,25,39, 41,45,15,21,8, 18,2,61,56,14];
    if ($rc === null) {
        $pairs = [
            [0x00000000,0x00000001],[0x00000000,0x00008082],[0x80000000,0x0000808A],[0x80000000,0x80008000],
            [0x00000000,0x0000808B],[0x00000000,0x80000001],[0x80000000,0x80008081],[0x80000000,0x00008009],
            [0x00000000,0x0000008A],[0x00000000,0x00000088],[0x00000000,0x80008009],[0x00000000,0x8000000A],
            [0x00000000,0x8000808B],[0x80000000,0x0000008B],[0x80000000,0x00008089],[0x80000000,0x00008003],
            [0x80000000,0x00008002],[0x80000000,0x00000080],[0x00000000,0x0000800A],[0x80000000,0x8000000A],
            [0x80000000,0x80008081],[0x80000000,0x00008080],[0x00000000,0x80000001],[0x80000000,0x80008008],
        ];
        $rc = [];
        foreach ($pairs as $p) $rc[] = ($p[0] << 32) | $p[1];
    }
    $q = 136 - (strlen($data) % 136);
    if ($q === 1) $data .= chr(0x81);
    else $data .= chr(0x01) . str_repeat("\0", $q - 2) . chr(0x80);

    $A = array_fill(0, 25, 0);
    $len = strlen($data);
    for ($off = 0; $off < $len; $off += 136) {
        $lanes = unpack('P17', substr($data, $off, 136));
        for ($i = 0; $i < 17; $i++) $A[$i] ^= $lanes[$i + 1];
        for ($r = 0; $r < 24; $r++) {
            $C = [];
            for ($x = 0; $x < 5; $x++) $C[$x] = $A[$x] ^ $A[$x + 5] ^ $A[$x + 10] ^ $A[$x + 15] ^ $A[$x + 20];
            for ($x = 0; $x < 5; $x++) {
                $D = $C[($x + 4) % 5] ^ evm_rotl64($C[($x + 1) % 5], 1);
                for ($y = 0; $y < 25; $y += 5) $A[$y + $x] ^= $D;
            }
            $B = [];
            for ($x = 0; $x < 5; $x++) {
                for ($y = 0; $y < 5; $y++) {
                    $B[$y + 5 * ((2 * $x + 3 * $y) % 5)] = evm_rotl64($A[$x + 5 * $y], $rot[$x + 5 * $y]);
                }
            }
            for ($y = 0; $y < 25; $y += 5) {
                for ($x = 0; $x < 5; $x++) {
                    $A[$x + $y] = $B[$x + $y] ^ ((~$B[($x + 1) % 5 + $y]) & $B[($x + 2) % 5 + $y]);
                }
            }
            $A[0] ^= $rc[$r];
        }
    }
    return bin2hex(pack('P4', $A[0], $A[1], $A[2], $A[3]));
}
// EIP-55 mixed-case checksum form of an address.
function evm_checksum_address(string $addr): string {
    $a = strtolower(substr($addr, 2));
    $h = evm_keccak256($a);
    $o = '0x';
    for ($i = 0; $i < 40; $i++) {
        $o .= ($a[$i] >= 'a' && hexdec($h[$i]) >= 8) ? strtoupper($a[$i]) : $a[$i];
    }
    return $o;
}
// True only if our Keccak gives the official test results on this server.
function evm_keccak_ok(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $ok = evm_keccak256('') === 'c5d2460186f7233c927e7db2dcc703c0e500b653ca82273b7bfad8045d85a470'
            && evm_checksum_address('0x5aaeb6053f3e94c9b9a09f33669435e7ef1beaed') === '0x5aAeb6053F3E94C9b9A09f33669435E7Ef1BeAed';
    } catch (Throwable $e) { $ok = false; }
    return $ok;
}
// Validate an EVM address. Returns ['ok'=>bool, 'addr'=>normalized, 'note'=>text].
//  - 0x + 40 hex characters
//  - mixed-case input must pass the EIP-55 checksum (catches typos)
//  - all-lowercase / all-uppercase input is accepted and converted to the checksum form
function evm_address_check(string $a): array {
    static $memo = [];
    $a = trim($a);
    if (isset($memo[$a])) return $memo[$a];
    return $memo[$a] = evm_address_check_raw($a);
}
function evm_address_check_raw(string $a): array {
    if (!preg_match('/^0x[0-9a-fA-F]{40}$/', $a)) return ['ok' => false, 'addr' => $a, 'note' => 'Must be 0x followed by 40 hex characters (0-9, a-f).'];
    $body = substr($a, 2);
    if (preg_match('/^0{40}$/', $body)) return ['ok' => false, 'addr' => $a, 'note' => 'The zero address cannot be used.'];
    if (!evm_keccak_ok()) return ['ok' => true, 'addr' => '0x' . strtolower($body), 'note' => 'Format OK (checksum check unavailable on this server).'];
    $cs = evm_checksum_address($a);
    $mixed = ($body !== strtolower($body)) && ($body !== strtoupper($body));
    if ($mixed && $cs !== $a) return ['ok' => false, 'addr' => $a, 'note' => 'Checksum mismatch - a character was mistyped. Copy the address again from Trust Wallet (do not type it).'];
    return ['ok' => true, 'addr' => $cs, 'note' => $mixed ? 'Checksum verified (EIP-55).' : 'No checksum in the pasted text - converted to the checksum form.'];
}

// ---------------------------------------------------------------------
//  Big-number helpers (18-decimals amounts do not fit in a PHP int)
// ---------------------------------------------------------------------
function evm_hex2int(string $h): int {
    if (strpos($h, '0x') === 0 || strpos($h, '0X') === 0) $h = substr($h, 2);
    return $h === '' ? 0 : (int)hexdec($h);
}
function evm_hex2dec(string $h): string {
    if (strpos($h, '0x') === 0 || strpos($h, '0X') === 0) $h = substr($h, 2);
    $h = ltrim(strtolower($h), '0');
    if ($h === '') return '0';
    $d = [0];
    $n = strlen($h);
    for ($i = 0; $i < $n; $i++) {
        $carry = hexdec($h[$i]);
        $m = count($d);
        for ($j = 0; $j < $m; $j++) {
            $v = $d[$j] * 16 + $carry;
            $d[$j] = $v % 10;
            $carry = intdiv($v, 10);
        }
        while ($carry > 0) { $d[] = $carry % 10; $carry = intdiv($carry, 10); }
    }
    return implode('', array_reverse($d));
}
// Exact deposit amount (3 decimals) -> token base units as a decimal string.
function usdt_units($exact, int $decimals): string {
    $milli = (int)round(((float)$exact) * 1000);
    if ($decimals >= 3) return ltrim($milli . str_repeat('0', $decimals - 3), '0') ?: '0';
    return (string)(int)round(((float)$exact) * pow(10, $decimals));
}
function usdt_units_to_str(string $units, int $decimals, int $places = 6): string {
    $units = ltrim($units, '0');
    if ($units === '') $units = '0';
    if ($decimals <= 0) return $units;
    $units = str_pad($units, $decimals + 1, '0', STR_PAD_LEFT);
    $int = substr($units, 0, -$decimals);
    $frac = substr($units, -$decimals);
    return $int . '.' . substr(str_pad($frac, $places, '0'), 0, $places);
}

// ---------------------------------------------------------------------
//  JSON-RPC client (public nodes). Free-hosting friendly: short timeouts,
//  small file caches in the temp folder, automatic fallback between nodes.
// ---------------------------------------------------------------------
function evm_host(string $u): string {
    $h = parse_url($u, PHP_URL_HOST);
    return $h ? (string)$h : 'rpc';
}
function evm_is_range_error(int $code, string $msg): bool {
    if ($code === -32005 || $code === -32602 || $code === -32614) return true;
    $m = strtolower($msg);
    foreach (['range', 'limit exceeded', 'exceed', 'too many', 'more than', 'too large', 'query returned'] as $w) {
        if (strpos($m, $w) !== false) return true;
    }
    return false;
}
function evm_rpc_post(string $url, string $method, array $params): array {
    $payload = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; SFT-Topup/1.0)',
        CURLOPT_TIMEOUT => 12,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $body = curl_exec($ch);
    $err  = curl_error($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($err) return ['ok' => false, 'error' => 'cURL: ' . $err, 'http' => $http, 'kind' => 'net'];
    if ($http === 401 || $http === 403) return ['ok' => false, 'error' => 'HTTP ' . $http . ' (key rejected or access blocked)', 'http' => $http, 'kind' => 'auth'];
    if ($http === 429) return ['ok' => false, 'error' => 'HTTP 429 (rate limited)', 'http' => $http, 'kind' => 'rate'];
    $j = json_decode((string)$body, true);
    if (!is_array($j)) return ['ok' => false, 'error' => 'Invalid response (HTTP ' . $http . ')', 'http' => $http, 'kind' => 'bad'];
    if (isset($j['error'])) {
        $code = is_array($j['error']) ? (int)($j['error']['code'] ?? 0) : 0;
        $msg  = is_array($j['error']) ? (string)($j['error']['message'] ?? json_encode($j['error'])) : (string)$j['error'];
        return ['ok' => false, 'error' => mb_substr($msg, 0, 160), 'http' => $http, 'kind' => evm_is_range_error($code, $msg) ? 'range' : 'rpc'];
    }
    if (!array_key_exists('result', $j)) return ['ok' => false, 'error' => 'No result in reply (HTTP ' . $http . ')', 'http' => $http, 'kind' => 'bad'];
    return ['ok' => true, 'result' => $j['result'], 'http' => $http];
}
function evm_tmp(string $name): string {
    return rtrim(sys_get_temp_dir(), '/\\') . '/sft_evm_' . $name;
}
function evm_url_bad(string $u): bool {
    $f = evm_tmp('bad_' . md5($u));
    if (!is_file($f)) return false;
    $ttl = (int)@file_get_contents($f);
    return (time() - (int)@filemtime($f)) < max(30, $ttl);
}
function evm_url_mark_bad(string $u, string $kind): void {
    @file_put_contents(evm_tmp('bad_' . md5($u)), $kind === 'auth' ? '600' : '90', LOCK_EX);
}
// Ordered list of endpoints: custom URL first (active chain only), then public nodes (last good first).
function evm_rpc_urls(string $chain_key): array {
    $cfg = usdt_chain_cfg($chain_key);
    $list = [];
    $custom = '';
    if (empty($cfg['testnet']) && $chain_key === usdt_active_chain()) {
        $c = usdt_rpc_custom();
        if ($c !== '' && usdt_rpc_url_ok($c)) { $custom = $c; $list[] = $c; }
    }
    $pub = $cfg['rpcs'];
    $good = trim((string)@file_get_contents(evm_tmp('good_' . $chain_key)));
    if ($good !== '' && in_array($good, $pub, true)) {
        $pub = array_merge([$good], array_values(array_diff($pub, [$good])));
    }
    foreach ($pub as $u) $list[] = $u;
    $list = array_values(array_unique($list));
    $healthy = array_values(array_filter($list, fn($u) => !evm_url_bad($u)));
    return $healthy ?: $list;
}
// Call one method, trying the endpoints in order. A wrong/blocked key (401/403) simply moves on to the next node.
function evm_rpc(string $chain_key, string $method, array $params): array {
    $errs = [];
    $range = false;
    foreach (evm_rpc_urls($chain_key) as $u) {
        $r = evm_rpc_post($u, $method, $params);
        if ($r['ok']) {
            @file_put_contents(evm_tmp('good_' . $chain_key), $u, LOCK_EX);
            $r['url'] = $u;
            return $r;
        }
        $kind = (string)($r['kind'] ?? '');
        if ($kind === 'range') $range = true; else evm_url_mark_bad($u, $kind);
        $errs[] = evm_host($u) . ': ' . $r['error'];
        if (count($errs) >= 4) break;
    }
    return ['ok' => false, 'error' => $errs ? implode(' | ', $errs) : 'No RPC endpoint configured', 'kind' => $range ? 'range' : 'net'];
}

// ---------------------------------------------------------------------
//  Block helpers
// ---------------------------------------------------------------------
// Latest block number + timestamp + measured seconds-per-block (cached; BSC's speed changes over time).
function evm_anchor(string $chain_key): array {
    $cfg = usdt_chain_cfg($chain_key);
    $f = evm_tmp('anchor_' . $chain_key . '.json');
    $c = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
    if (is_array($c) && isset($c['n'], $c['ts'], $c['at']) && (time() - (int)$c['at']) < 3) {
        return ['ok' => true, 'n' => (int)$c['n'], 'ts' => (int)$c['ts'], 'avg' => (float)($c['avg'] ?? $cfg['block_time'])];
    }
    $r = evm_rpc($chain_key, 'eth_getBlockByNumber', ['latest', false]);
    if (!$r['ok'] || !is_array($r['result'])) return ['ok' => false, 'error' => $r['ok'] ? 'Empty block reply' : $r['error']];
    $n  = evm_hex2int((string)($r['result']['number'] ?? '0x0'));
    $ts = evm_hex2int((string)($r['result']['timestamp'] ?? '0x0'));
    if ($n <= 0 || $ts <= 0) return ['ok' => false, 'error' => 'Bad block reply'];
    $avg = is_array($c) && isset($c['avg'], $c['avg_at']) && (time() - (int)$c['avg_at']) < 21600 ? (float)$c['avg'] : 0.0;
    $avg_at = $avg > 0 ? (int)$c['avg_at'] : 0;
    if ($avg <= 0) {
        $avg = (float)$cfg['block_time'];
        $span = 20000;
        if ($n > $span) {
            $o = evm_rpc($chain_key, 'eth_getBlockByNumber', ['0x' . dechex($n - $span), false]);
            if ($o['ok'] && is_array($o['result'])) {
                $ots = evm_hex2int((string)($o['result']['timestamp'] ?? '0x0'));
                if ($ots > 0 && $ts > $ots) $avg = max(0.2, ($ts - $ots) / $span);
            }
        }
        $avg_at = time();
    }
    @file_put_contents($f, json_encode(['n' => $n, 'ts' => $ts, 'at' => time(), 'avg' => $avg, 'avg_at' => $avg_at]), LOCK_EX);
    return ['ok' => true, 'n' => $n, 'ts' => $ts, 'avg' => $avg];
}
// Timestamp of one block (only fetched for transfers whose amount already matched).
function evm_block_ts(string $chain_key, int $bn): ?int {
    static $memo = [];
    $k = $chain_key . ':' . $bn;
    if (isset($memo[$k])) return $memo[$k];
    $r = evm_rpc($chain_key, 'eth_getBlockByNumber', ['0x' . dechex($bn), false]);
    if (!$r['ok'] || !is_array($r['result'])) return null;
    $ts = evm_hex2int((string)($r['result']['timestamp'] ?? '0x0'));
    if ($ts <= 0) return null;
    return $memo[$k] = $ts;
}
// Learned eth_getLogs block-range size (public nodes cap it; we halve until it works and remember).
function evm_chunk_get(string $chain_key): int {
    $cfg = usdt_chain_cfg($chain_key);
    $f = evm_tmp('chunk_' . $chain_key);
    if (is_file($f) && (time() - (int)@filemtime($f)) < 86400) {
        $v = (int)@file_get_contents($f);
        if ($v >= 100 && $v <= (int)$cfg['log_chunk']) return $v;
    }
    return (int)$cfg['log_chunk'];
}
function evm_chunk_set(string $chain_key, int $v): void {
    @file_put_contents(evm_tmp('chunk_' . $chain_key), (string)$v, LOCK_EX);
}

// ---------------------------------------------------------------------
//  Incoming USDT transfers to an address since $since_ts (unix seconds).
//  Each transfer: txid, units (decimal string), bn (block), conf (confirmations), from, idx.
//  Result is cached for 5 seconds so many users polling at once do not hammer the node.
// ---------------------------------------------------------------------
function usdt_incoming(string $chain_key, int $since_ts, bool $fresh = false, ?string $addr = null, ?string $contract = null): array {
    $cfg = usdt_chain_cfg($chain_key);
    $addr = strtolower($addr !== null && $addr !== '' ? $addr : usdt_address());
    $contract = strtolower($contract !== null && $contract !== '' ? $contract : $cfg['contract']);
    if (!preg_match('/^0x[0-9a-f]{40}$/', $addr) || !preg_match('/^0x[0-9a-f]{40}$/', $contract)) {
        return ['ok' => false, 'error' => 'Receiving address or token contract is not valid', 'transfers' => []];
    }
    $cache = evm_tmp('in_' . md5($chain_key . $addr . $contract) . '.json');
    if (!$fresh && is_file($cache) && (time() - (int)@filemtime($cache)) < 5) {
        $c = json_decode((string)@file_get_contents($cache), true);
        if (is_array($c) && ($c['since'] ?? PHP_INT_MAX) <= $since_ts && isset($c['result']['transfers'])) return $c['result'];
    }
    $a = evm_anchor($chain_key);
    if (!$a['ok']) return ['ok' => false, 'error' => $a['error'], 'transfers' => []];

    $secs   = max(0, (int)$a['ts'] - $since_ts);
    $blocks = (int)ceil($secs / max(0.2, (float)$a['avg']) * 1.3) + 300;   // 30% safety margin
    $cur    = max(0, (int)$a['n'] - $blocks);
    $chunk  = evm_chunk_get($chain_key);
    $topic_to = '0x' . str_repeat('0', 24) . substr($addr, 2);
    $out = [];
    $t0 = microtime(true);
    $guard = 0;
    while ($cur <= (int)$a['n']) {
        if (++$guard > 120 || (microtime(true) - $t0) > 18) {
            return ['ok' => false, 'error' => 'Blockchain scan is taking too long - will retry', 'transfers' => []];
        }
        $to = min((int)$a['n'], $cur + $chunk - 1);
        $r = evm_rpc($chain_key, 'eth_getLogs', [[
            'fromBlock' => '0x' . dechex($cur),
            'toBlock'   => '0x' . dechex($to),
            'address'   => $contract,
            'topics'    => [USDT_TRANSFER_TOPIC, null, $topic_to],
        ]]);
        if (!$r['ok']) {
            if (($r['kind'] ?? '') === 'range' && $chunk > 250) { $chunk = intdiv($chunk, 2); evm_chunk_set($chain_key, $chunk); continue; }
            return ['ok' => false, 'error' => $r['error'], 'transfers' => []];
        }
        foreach ((is_array($r['result']) ? $r['result'] : []) as $lg) {
            $topics = $lg['topics'] ?? [];
            if (!is_array($topics) || count($topics) < 3 || !empty($lg['removed'])) continue;
            if (strtolower((string)$topics[0]) !== USDT_TRANSFER_TOPIC) continue;
            if (substr(strtolower((string)$topics[2]), -40) !== substr($addr, 2)) continue;
            if (strtolower((string)($lg['address'] ?? $contract)) !== $contract) continue;
            $bn = evm_hex2int((string)($lg['blockNumber'] ?? '0x0'));
            $out[] = [
                'txid'  => strtolower((string)($lg['transactionHash'] ?? '')),
                'units' => evm_hex2dec((string)($lg['data'] ?? '0x0')),
                'bn'    => $bn,
                'conf'  => (int)$a['n'] - $bn + 1,
                'from'  => '0x' . substr(strtolower((string)$topics[1]), -40),
                'idx'   => evm_hex2int((string)($lg['logIndex'] ?? '0x0')),
            ];
        }
        $cur = $to + 1;
    }
    $result = ['ok' => true, 'error' => '', 'transfers' => $out, 'latest' => (int)$a['n']];
    @file_put_contents($cache, json_encode(['since' => $since_ts, 'result' => $result]), LOCK_EX);
    return $result;
}

// ---------------------------------------------------------------------
//  Deposits
// ---------------------------------------------------------------------
// base + 0.001..0.099 so two pending deposits never share the same exact amount.
function usdt_unique_amount(float $base, string $chain_key, string $addr): float {
    $ks = range(1, 99);
    shuffle($ks);
    $stmt = db()->prepare("SELECT 1 FROM deposits WHERE pay_method=? AND status='awaiting_payment' AND usdt_chain=? AND usdt_address=? AND usdt_exact=? LIMIT 1");
    foreach ($ks as $k) {
        $exact = round($base + $k / 1000, 3);
        $stmt->execute([USDT_METHOD, $chain_key, $addr, number_format($exact, 6, '.', '')]);
        if (!$stmt->fetchColumn()) return $exact;
    }
    return round($base + random_int(100, 999) / 1000, 3);
}
// Turn a freshly inserted deposit into a USDT deposit. Returns the exact amount.
// Real customers always get the ACTIVE mainnet chain (never a testnet).
function usdt_attach(int $deposit_id, float $base_amount, bool $is_test = false, ?string $chain_key = null): float {
    usdt_schema_ready();
    $chain_key = $chain_key ?: usdt_active_chain();
    $cfg = usdt_chain_cfg($chain_key);
    if (!$is_test && !empty($cfg['testnet'])) { $chain_key = usdt_active_chain(); }
    $addr = usdt_address();
    $exact = usdt_unique_amount($base_amount, $chain_key, $addr);
    $now = time();
    db()->prepare("UPDATE deposits SET pay_method=?, usdt_exact=?, usdt_address=?, usdt_chain=?, usdt_created_ts=?, usdt_expires_ts=?, is_test=? WHERE id=?")
        ->execute([USDT_METHOD, number_format($exact, 6, '.', ''), $addr, $chain_key, $now, $now + USDT_PAY_WINDOW, $is_test ? 1 : 0, $deposit_id]);
    return $exact;
}

// Try to match one awaiting USDT deposit against a list of transfers; credits on match.
// $info is filled when the right amount was seen but is still waiting for confirmations.
function usdt_match_deposit(array $dep, array $transfers, ?array &$info = null): ?array {
    $info = null;
    if (($dep['status'] ?? '') !== 'awaiting_payment' || ($dep['pay_method'] ?? '') !== USDT_METHOD) return null;
    $chain_key = (string)($dep['usdt_chain'] ?? '') ?: 'bsc';
    $cfg = usdt_chain_cfg($chain_key);
    if (!empty($cfg['testnet'])) return null;                 // testnet tokens can NEVER credit a wallet
    $want  = usdt_units($dep['usdt_exact'], (int)$cfg['decimals']);
    $from  = (int)$dep['usdt_created_ts'] - 120;
    $until = (int)$dep['usdt_expires_ts'] + USDT_GRACE;
    $need  = (int)$cfg['confirmations'];
    $own   = strtolower((string)$dep['usdt_address']);
    foreach ($transfers as $t) {
        if ((string)$t['units'] !== $want) continue;
        if ($t['txid'] === '' || strtolower((string)$t['from']) === $own) continue;
        if ((int)$t['conf'] < $need) { $info = ['txid' => $t['txid'], 'conf' => (int)$t['conf'], 'need' => $need]; continue; }
        $ts = isset($t['ts']) ? (int)$t['ts'] : evm_block_ts($chain_key, (int)$t['bn']);
        if ($ts === null || $ts <= 0) continue;               // could not read the block time now - retry next check
        if ($ts < $from || $ts > $until) continue;
        $res = credit_deposit_to_wallet((int)$dep['id'], (string)$t['txid']);
        if (!empty($res['success'])) { $res['txid'] = $t['txid']; $info = null; return $res; }
    }
    return null;
}

// Mark long-expired unpaid USDT deposits as rejected.
function usdt_expire_old(): void {
    try {
        db()->prepare("UPDATE deposits SET status='rejected' WHERE pay_method=? AND status='awaiting_payment' AND usdt_expires_ts < ?")
            ->execute([USDT_METHOD, time() - USDT_GRACE]);
    } catch (Throwable $e) {}
}

// Scan ALL awaiting USDT deposits (cron / admin button). Returns summary.
function usdt_scan_pending(bool $fresh = true): array {
    usdt_schema_ready();
    usdt_expire_old();
    $st = db()->prepare("SELECT * FROM deposits WHERE pay_method=? AND status='awaiting_payment' ORDER BY id ASC LIMIT 200");
    $st->execute([USDT_METHOD]);
    $rows = $st->fetchAll();
    if (!$rows) return ['ok' => true, 'pending' => 0, 'credited' => 0, 'confirming' => 0, 'error' => ''];
    $groups = [];
    foreach ($rows as $r) {
        $ck = ((string)($r['usdt_chain'] ?? '') ?: 'bsc') . '|' . strtolower((string)$r['usdt_address']);
        $groups[$ck][] = $r;
    }
    $credited = 0; $confirming = 0; $errors = [];
    foreach ($groups as $ck => $list) {
        [$chain_key, $addr] = explode('|', $ck, 2);
        $since = min(array_map(fn($r) => (int)$r['usdt_created_ts'], $list)) - 120;
        $inc = usdt_incoming($chain_key, $since, $fresh, $addr);
        if (!$inc['ok']) { $errors[] = $inc['error']; continue; }
        foreach ($list as $r) {
            $info = null;
            if (usdt_match_deposit($r, $inc['transfers'], $info)) $credited++;
            elseif ($info) $confirming++;
        }
    }
    return ['ok' => !$errors, 'pending' => count($rows), 'credited' => $credited, 'confirming' => $confirming, 'error' => implode(' | ', array_unique($errors))];
}

// Check a single deposit (user polling). Returns ['state'=>paid|waiting|confirming|expired|error, ...]
function usdt_check_one(array $dep): array {
    if (($dep['status'] ?? '') === 'paid') return ['state' => 'paid'];
    if (($dep['status'] ?? '') !== 'awaiting_payment') return ['state' => 'expired'];
    $chain_key = (string)($dep['usdt_chain'] ?? '') ?: 'bsc';
    $inc = usdt_incoming($chain_key, (int)$dep['usdt_created_ts'] - 120, false, (string)$dep['usdt_address']);
    if (!$inc['ok']) return ['state' => 'error', 'message' => 'Could not reach the blockchain right now. Retrying...'];
    $info = null;
    $res = usdt_match_deposit($dep, $inc['transfers'], $info);
    if ($res) return ['state' => 'paid', 'txid' => $res['txid']];
    if ($info) return ['state' => 'confirming', 'txid' => $info['txid'], 'conf' => $info['conf'], 'need' => $info['need']];
    if (time() > (int)$dep['usdt_expires_ts'] + USDT_GRACE) return ['state' => 'expired'];
    return ['state' => 'waiting', 'expired_window' => time() > (int)$dep['usdt_expires_ts']];
}

// ---------------------------------------------------------------------
//  Admin: probe every RPC endpoint of a chain (status, chain id, token decimals, eth_getLogs allowed?)
// ---------------------------------------------------------------------
function usdt_probe_endpoint(string $chain_key, string $url, string $addr, ?string $contract = null): array {
    $cfg = usdt_chain_cfg($chain_key);
    $contract = $contract ?: $cfg['contract'];
    $steps = [];
    $ok = true;
    $c = evm_rpc_post($url, 'eth_chainId', []);
    if (!$c['ok']) return ['url' => $url, 'host' => evm_host($url), 'ok' => false, 'steps' => [[false, 'Cannot connect: ' . $c['error']]]];
    $cid = evm_hex2int((string)$c['result']);
    $good = ($cid === (int)$cfg['chain_id']);
    $steps[] = [$good, 'Chain ID ' . $cid . ($good ? ' (correct)' : ' - WRONG, expected ' . $cfg['chain_id'])];
    $ok = $ok && $good;
    $b = evm_rpc_post($url, 'eth_blockNumber', []);
    $latest = $b['ok'] ? evm_hex2int((string)$b['result']) : 0;
    $steps[] = [$b['ok'] && $latest > 0, $b['ok'] ? 'Latest block #' . number_format($latest) : 'Block number failed: ' . $b['error']];
    $ok = $ok && $b['ok'] && $latest > 0;
    $d = evm_rpc_post($url, 'eth_call', [['to' => $contract, 'data' => '0x313ce567'], 'latest']);   // decimals()
    if ($d['ok'] && is_string($d['result']) && strlen($d['result']) > 2) {
        $dec = evm_hex2int($d['result']);
        $dgood = ($dec === (int)$cfg['decimals']);
        $steps[] = [$dgood, 'Token decimals on-chain = ' . $dec . ($dgood ? ' (matches our config)' : ' - MISMATCH, config says ' . $cfg['decimals'] . '. Do not go live!')];
        $ok = $ok && $dgood;
    } else {
        $steps[] = [false, 'Token decimals() call failed' . ($d['ok'] ? ' (no token at that address on this chain?)' : ': ' . $d['error'])];
        $ok = false;
    }
    if ($latest > 0 && preg_match('/^0x[0-9a-fA-F]{40}$/', $addr)) {
        $span = min(1000, $latest);
        $l = evm_rpc_post($url, 'eth_getLogs', [[
            'fromBlock' => '0x' . dechex($latest - $span), 'toBlock' => '0x' . dechex($latest),
            'address' => $contract,
            'topics' => [USDT_TRANSFER_TOPIC, null, '0x' . str_repeat('0', 24) . substr(strtolower($addr), 2)],
        ]]);
        $steps[] = [$l['ok'], $l['ok'] ? 'eth_getLogs works (the call our auto-verify needs)' : 'eth_getLogs BLOCKED/failed: ' . $l['error']];
        $ok = $ok && $l['ok'];
    } else {
        $steps[] = [false, 'eth_getLogs not tested (set a valid receiving address first)'];
        $ok = false;
    }
    return ['url' => $url, 'host' => evm_host($url), 'ok' => $ok, 'steps' => $steps];
}

// ---------------------------------------------------------------------
//  FREE full-pipeline simulation (no real money, no blockchain): creates a real test deposit,
//  feeds FAKE incoming transfers into the real matching + wallet-credit code, checks every
//  protection, then reverses the wallet credit so the user's balance ends unchanged.
// ---------------------------------------------------------------------
function usdt_simulate(array $user, float $base): array {
    $steps = [];
    $uid = (int)$user['id'];
    $pdo = db();
    $chain_key = usdt_active_chain();
    $cfg = usdt_chain_cfg($chain_key);
    $dec = (int)$cfg['decimals'];
    $rate = currency_rate('USDT');
    $bdt = to_bdt($base, 'USDT', $rate);
    $mkref = function () { return 'DEP' . date('ymd') . strtoupper(bin2hex(random_bytes(6))); };
    $reference = $mkref();
    $bal = function () use ($pdo, $uid) { $q = $pdo->prepare('SELECT balance FROM users WHERE id=?'); $q->execute([$uid]); return round((float)$q->fetchColumn(), 2); };
    $ins = "INSERT INTO deposits (user_id, amount, currency, amount_bdt, exchange_rate, reference, status, coupon_bonus, ip_address, fraud_score, fraud_reasons, created_at) VALUES (?, ?, 'USDT', ?, ?, ?, 'awaiting_payment', 0, ?, 0, 'SIMULATION', NOW())";
    $ip = function_exists('fraud_client_ip') ? fraud_client_ip() : '';
    try {
        $before = $bal();
        $pdo->prepare($ins)->execute([$uid, $base, $bdt, $rate, $reference, $ip]);
        $dep_id = (int)$pdo->lastInsertId();
        $exact = usdt_attach($dep_id, $base, true, $chain_key);
        $steps[] = [true, 'Deposit created on ' . $cfg['label'] . ' with unique exact amount ' . number_format($exact, 3) . ' USDT (token decimals ' . $dec . ')'];

        $q = $pdo->prepare('SELECT * FROM deposits WHERE id=?'); $q->execute([$dep_id]); $dep = $q->fetch();
        $sender = '0x' . str_repeat('ab', 20);
        $mk = function (string $units, int $conf, ?string $tx = null) use ($sender) {
            return ['txid' => $tx ?: '0x' . bin2hex(random_bytes(32)), 'units' => $units, 'bn' => 1, 'conf' => $conf, 'ts' => time(), 'from' => $sender, 'idx' => 0];
        };
        $exact_units = usdt_units($exact, $dec);
        $info = null;

        $wrong = [$mk(bcadd_str($exact_units, '1000000000000'), 999)];
        $steps[] = [usdt_match_deposit($dep, $wrong, $info) === null, 'A transfer with a WRONG amount is ignored'];

        $early = [$mk($exact_units, 1)];
        $r_early = usdt_match_deposit($dep, $early, $info);
        $steps[] = [$r_early === null && is_array($info), 'The RIGHT amount with too few confirmations is NOT credited yet (waits for ' . $cfg['confirmations'] . ')'];

        $fake_tx = '0x' . bin2hex(random_bytes(32));
        $res = usdt_match_deposit($dep, [$mk($exact_units, 999, $fake_tx)], $info);
        $ok = $res && !empty($res['success']);
        $steps[] = [$ok, 'Fake transfer with the exact amount + enough confirmations is matched and the deposit is marked paid'];
        if (!$ok) return ['ok' => false, 'steps' => $steps, 'error' => 'Matching/credit failed: ' . json_encode($res)];
        $after = $bal();
        $steps[] = [abs(($after - $before) - $bdt) < 0.02, 'Wallet credited: ৳' . number_format($before, 2) . ' → ৳' . number_format($after, 2) . ' (+৳' . number_format($bdt, 2) . ')'];

        credit_deposit_to_wallet($dep_id, $fake_tx); // replay of the same payment
        $steps[] = [abs($bal() - $after) < 0.01, 'Replaying the same payment does NOT credit twice'];

        // The same TxID must also be refused for a DIFFERENT deposit.
        $ref2 = $mkref();
        $pdo->prepare($ins)->execute([$uid, $base, $bdt, $rate, $ref2, $ip]);
        $dep2 = (int)$pdo->lastInsertId();
        $r2 = credit_deposit_to_wallet($dep2, $fake_tx);
        $steps[] = [empty($r2['success']) && abs($bal() - $after) < 0.01, 'The same TxID is refused for a second deposit (single-use TxID guard)'];
        $pdo->prepare("UPDATE deposits SET status='rejected' WHERE id=? AND status='awaiting_payment'")->execute([$dep2]);

        $pdo->beginTransaction();
        try {
            wallet_ledger($pdo, $uid, null, -$bdt, 'test_reversal', 'USDT simulation reversal', $reference, 'sim:' . $dep_id . ':reverse');
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        $final = $bal();
        $steps[] = [abs($final - $before) < 0.02, 'Test credit reversed — balance back to ৳' . number_format($final, 2)];
        return ['ok' => true, 'steps' => $steps, 'error' => ''];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'steps' => $steps, 'error' => $e->getMessage()];
    }
}
// Add two non-negative decimal strings (used only by the simulation; no bcmath needed).
function bcadd_str(string $a, string $b): string {
    $a = strrev($a); $b = strrev($b);
    $n = max(strlen($a), strlen($b));
    $carry = 0; $out = '';
    for ($i = 0; $i < $n; $i++) {
        $s = (int)($a[$i] ?? 0) + (int)($b[$i] ?? 0) + $carry;
        $out .= (string)($s % 10);
        $carry = intdiv($s, 10);
    }
    if ($carry) $out .= (string)$carry;
    return ltrim(strrev($out), '0') ?: '0';
}


// ---------------------------------------------------------------------
//  "Pay for a friend" with USDT
//  A friend opens /pay/CODE (no login), picks USDT and pays the exact amount on-chain.
//  The USDT deposit row is tied to the requester's order (deposits.target_order_id);
//  when the transfer is confirmed, credit_deposit_to_wallet() marks that ORDER paid
//  instead of adding money to the wallet.
// ---------------------------------------------------------------------
function usdt_payreq_schema_ready(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    usdt_schema_ready();
    try { if (get_setting('usdt_payreq_schema_v', '') === '1') return; } catch (Throwable $e) { return; }
    $pdo = db();
    foreach ([
        "ALTER TABLE deposits ADD COLUMN target_order_id INT UNSIGNED NULL",
        "ALTER TABLE deposits ADD COLUMN pay_request_code VARCHAR(20) NULL",
        "ALTER TABLE deposits ADD INDEX idx_deposits_target_order (target_order_id)",
    ] as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) { /* already exists */ }
    }
    try {
        $pdo->prepare("INSERT INTO settings (setting_key, value) VALUES ('usdt_payreq_schema_v', '1') ON DUPLICATE KEY UPDATE value='1'")->execute();
    } catch (Throwable $e) {}
}

// USDT price of a BDT amount (rounded UP to 2 decimals so we never under-charge).
function usdt_amount_for_bdt(float $amount_bdt): float {
    return ceil(($amount_bdt / usdt_rate()) * 100 - 1e-9) / 100;
}

// Can this friend-pay order be paid in USDT? Returns [ok(bool), usdt_amount(float), reason(string)]
function pay_request_usdt_quote(array $pr): array {
    if (!usdt_enabled()) return [false, 0.0, 'USDT পেমেন্ট এখন চালু নেই।'];
    $usdt = usdt_amount_for_bdt((float)$pr['amount_bdt']);
    $min = usdt_min_crypto();
    if ($usdt < $min) return [false, $usdt, 'USDT-এ সর্বনিম্ন ' . rtrim(rtrim(number_format($min, 2), '0'), '.') . ' USDT পেমেন্ট করা যায়। এই অর্ডারের জন্য BDT ব্যবহার করুন।'];
    return [true, $usdt, ''];
}

// Friend picked USDT. Same slot-locking as the BDT flow, then creates (or re-opens) the USDT deposit.
// Returns ['success'=>true,'url'=>absolute usdt-pay URL] or ['success'=>false,'message'=>...]
function pay_request_start_usdt(string $code, string $payer_name, string $token): array {
    usdt_payreq_schema_ready();
    $pr = pay_request_get_by_code($code);
    if (!$pr) return ['success' => false, 'message' => 'লিংকটি পাওয়া যায়নি।'];
    if ($pr['status'] === 'paid' || $pr['order_payment_status'] === 'paid') return ['success' => false, 'message' => 'এই অর্ডারের পেমেন্ট আগেই হয়ে গেছে।'];
    if (!in_array($pr['status'], ['open', 'paying'], true)) return ['success' => false, 'message' => 'এই লিংকটি আর চালু নেই।'];
    if (strtotime((string)$pr['expires_at']) < time()) return ['success' => false, 'message' => 'এই লিংকের মেয়াদ শেষ হয়ে গেছে।'];
    if ((int)$pr['product_active'] !== 1) return ['success' => false, 'message' => 'এই প্যাকেজটি এখন আর পাওয়া যাচ্ছে না।'];
    if ($pr['order_payment_status'] !== 'unpaid') return ['success' => false, 'message' => 'এই অর্ডারটি আর পেমেন্টযোগ্য নয়।'];

    [$ok, $usdt_amount, $why] = pay_request_usdt_quote($pr);
    if (!$ok) return ['success' => false, 'message' => $why];

    $payer_name = social_clean_text($payer_name, 80);
    $claim = db()->prepare("UPDATE pay_requests SET status='paying', paying_token=?, paying_started_at=NOW(), payer_name=?, attempts=attempts+1
        WHERE id=? AND expires_at > NOW()
          AND (status='open' OR (status='paying' AND (paying_token=? OR paying_started_at < DATE_SUB(NOW(), INTERVAL " . (int)PAYREQ_LOCK_MINUTES . " MINUTE))))");
    $claim->execute([$token, $payer_name !== '' ? $payer_name : null, $pr['id'], $token]);
    if ($claim->rowCount() !== 1) {
        return ['success' => false, 'message' => 'অন্য একজন এই মুহূর্তে পেমেন্ট করছেন। ' . PAYREQ_LOCK_MINUTES . ' মিনিট পর আবার চেষ্টা করুন।'];
    }

    $base = rtrim(SITE_URL, '/') . '/usdt-pay.php?c=' . urlencode((string)$pr['code']) . '&ref=';

    // Re-open the still-valid USDT page for this order instead of creating another one.
    $ex = db()->prepare("SELECT reference FROM deposits WHERE target_order_id=? AND pay_method=? AND status='awaiting_payment' AND usdt_expires_ts >= ? ORDER BY id DESC LIMIT 1");
    $ex->execute([(int)$pr['order_id'], USDT_METHOD, time() - USDT_GRACE]);
    $ref0 = (string)$ex->fetchColumn();
    if ($ref0 !== '') return ['success' => true, 'url' => $base . urlencode($ref0)];

    if (!throttle_allowed('payreq_usdt_new', 6, 3600)) {
        db()->prepare("UPDATE pay_requests SET status='open', paying_token=NULL, paying_started_at=NULL WHERE id=? AND status='paying'")->execute([$pr['id']]);
        return ['success' => false, 'message' => 'অনেকবার চেষ্টা করা হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।'];
    }
    throttle_hit('payreq_usdt_new', 3600);

    $reference = 'DEP' . date('ymd') . strtoupper(bin2hex(random_bytes(6)));
    try {
        db()->prepare("INSERT INTO deposits (user_id, amount, currency, amount_bdt, exchange_rate, reference, status, ip_address, target_order_id, pay_request_code, created_at) VALUES (?, ?, 'USDT', ?, ?, ?, 'awaiting_payment', ?, ?, ?, NOW())")
            ->execute([(int)$pr['user_id'], number_format($usdt_amount, 2, '.', ''), number_format((float)$pr['amount_bdt'], 2, '.', ''), number_format(usdt_rate(), 4, '.', ''), $reference, function_exists('fraud_client_ip') ? fraud_client_ip() : null, (int)$pr['order_id'], (string)$pr['code']]);
        $dep_id = (int)db()->lastInsertId();
        usdt_attach($dep_id, $usdt_amount, false);
    } catch (Throwable $e) {
        error_log('pay_request_start_usdt failed: ' . $e->getMessage());
        db()->prepare("UPDATE pay_requests SET status='open', paying_token=NULL, paying_started_at=NULL WHERE id=? AND status='paying'")->execute([$pr['id']]);
        return ['success' => false, 'message' => 'USDT পেমেন্ট শুরু করা যায়নি। আবার চেষ্টা করুন।'];
    }
    return ['success' => true, 'url' => $base . urlencode($reference)];
}
