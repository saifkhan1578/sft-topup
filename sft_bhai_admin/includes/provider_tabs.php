<?php
// Provider filter tabs shared by Games / Products pages: All | provider | Free Unipin | Manual
// Usage: $pf = admin_provider_filter(); ... admin_provider_tabs($pf, $counts, 'services.php', ['service' => 5]);
function admin_provider_filter(): string {
    $pf = (string)($_GET['provider'] ?? '');
    return in_array($pf, ['bay2game', 'freeunipin', 'zbrlike', 'manual'], true) ? $pf : '';
}
function admin_provider_match(?string $provider_name, string $pf): bool {
    if ($pf === '') return true;
    $v = (string)$provider_name;
    return $pf === 'manual' ? $v === '' : $v === $pf;
}
function admin_provider_tabs(string $pf, array $counts, string $base, array $extra = []): void {
    $labels = ['' => 'All', 'bay2game' => 'Bay2Game', 'freeunipin' => 'Free Unipin', 'zbrlike' => 'ZBR X LIKE', 'manual' => 'Manual'];
    echo '<div class="flex flex-wrap gap-2 mb-4">';
    foreach ($labels as $key => $label) {
        $q = $extra;
        if ($key !== '') $q['provider'] = $key;
        $href = admin_url($base) . ($q ? '?' . http_build_query($q) : '');
        $on = ($key === $pf);
        echo '<a href="' . e($href) . '" class="px-4 py-2 rounded-xl text-sm font-bold border no-underline '
            . ($on ? 'btn-glow text-white border-transparent' : 'bg-white text-slate-600 border-slate-200') . '">'
            . e($label) . ' <span class="opacity-70 text-xs">(' . (int)($counts[$key] ?? 0) . ')</span></a>';
    }
    echo '</div>';
}
