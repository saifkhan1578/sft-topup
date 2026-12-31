<?php
// Shared remote-image downloader used by image-proxy.php and the admin image check page.
// - follows up to 4 redirects by hand (each hop must be https and must resolve to a public IP)
// - detects the real image type from the bytes when the server sends a wrong Content-Type
// Returns ['ok'=>bool, 'body'=>string, 'mime'=>string, 'http'=>int, 'error'=>string, 'final_url'=>string]


if (!function_exists('sft_host_is_public')) {
    function sft_host_is_public(string $host): bool {
        if ($host === '') return false;
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool)filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }
        $ip = gethostbyname($host);
        if ($ip === $host) return false; // did not resolve
        return (bool)filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }
}

if (!function_exists('sft_fetch_remote_image')) {
    function sft_fetch_remote_image(string $url): array {
        $result = ['ok' => false, 'body' => '', 'mime' => '', 'http' => 0, 'error' => '', 'final_url' => $url];
        $okmimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];


        $current = $url;
        for ($hop = 0; $hop < 5; $hop++) {
            $p = parse_url($current);
            $scheme = strtolower((string)($p['scheme'] ?? ''));
            $host = strtolower((string)($p['host'] ?? ''));
            if ($scheme !== 'https' || $host === '' || isset($p['user']) || isset($p['port'])) {
                $result['error'] = 'Blocked URL (must be plain https): ' . $current;
                return $result;
            }
            if (!sft_host_is_public($host)) {
                $result['error'] = 'Blocked host (not a public address): ' . $host;
                return $result;
            }

            $headers = ['Accept: image/*,*/*;q=0.8'];

            $headers_seen = [];
            $ch = curl_init($current);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_MAXFILESIZE => 5242880,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_ENCODING => '',
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$headers_seen) {
                    if (stripos($line, 'location:') === 0) $headers_seen['location'] = trim(substr($line, 9));
                    return strlen($line);
                },
            ]);
            $body = curl_exec($ch);
            $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $ctype = strtolower(trim(explode(';', (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE))[0]));
            $err = curl_error($ch);
            curl_close($ch);

            $result['http'] = $http;
            $result['final_url'] = $current;

            // Redirect -> follow manually (re-validated at the top of the loop)
            if (in_array($http, [301, 302, 303, 307, 308], true) && !empty($headers_seen['location'])) {
                $loc = $headers_seen['location'];
                if (strpos($loc, '//') === 0) $loc = 'https:' . $loc;
                elseif (!preg_match('#^https?://#i', $loc)) {
                    $loc = 'https://' . $host . '/' . ltrim($loc, '/');
                }
                $current = $loc;
                continue;
            }

            if ($body === false) {
                $result['error'] = 'Download failed: ' . ($err !== '' ? $err : 'unknown cURL error');
                return $result;
            }
            if ($http !== 200) {
                $result['error'] = 'Server answered HTTP ' . $http;
                return $result;
            }
            if (strlen($body) < 50) {
                $result['error'] = 'Reply too small to be an image (' . strlen($body) . ' bytes)';
                return $result;
            }

            $mime = $ctype;
            if (!in_array($mime, $okmimes, true)) {
                // Wrong / missing Content-Type: look at the real bytes
                $sniff = '';
                if (function_exists('finfo_open')) {
                    $f = finfo_open(FILEINFO_MIME_TYPE);
                    if ($f) { $sniff = (string)finfo_buffer($f, $body); finfo_close($f); }
                }
                if (in_array($sniff, $okmimes, true)) $mime = $sniff;
            }
            if (!in_array($mime, $okmimes, true)) {
                $result['error'] = 'Reply is not an image (Content-Type: ' . ($ctype ?: 'none') . ')';
                return $result;
            }

            $result['ok'] = true;
            $result['body'] = $body;
            $result['mime'] = $mime;
            return $result;
        }
        $result['error'] = 'Too many redirects';
        return $result;
    }
}
