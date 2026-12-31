<style id="sft-theme-css">
/* =====================================================================
   1) PWA (installed app) size fix
   In Chrome the site looks right, but once installed the same layout looks
   oversized on many phones. In standalone mode we scale the whole app shell
   down a little. Change --pwa-scale (1 = original size, .88 = smaller).
   ===================================================================== */
:root { --pwa-scale: .9; }
@media (display-mode: standalone), (display-mode: fullscreen), (display-mode: minimal-ui) {
    .app-shell { zoom: var(--pwa-scale); min-height: calc(100dvh / var(--pwa-scale)); }
    body { min-height: 100dvh; }
    .music-player { zoom: var(--pwa-scale); }
}
html.is-standalone .app-shell { zoom: var(--pwa-scale); min-height: calc(100dvh / var(--pwa-scale)); }

/* =====================================================================
   2) DARK MODE  (toggle button in the header, saved in localStorage)
   ===================================================================== */
html[data-theme="dark"] { color-scheme: dark; background: #0b1210; }
html[data-theme="dark"] body {
    color: #e5eeea;
    background:
        radial-gradient(58% 42% at 8% -8%, rgba(16,185,129,0.16), transparent 64%),
        radial-gradient(52% 38% at 104% 4%, rgba(245,158,11,0.08), transparent 62%),
        #0b1210;
}
html[data-theme="dark"] body::before { opacity: .12; }

/* ---- surfaces ---- */
html[data-theme="dark"] .glass,
html[data-theme="dark"] .glass-strong,
html[data-theme="dark"] .product-card,
html[data-theme="dark"] .pay-option-card,
html[data-theme="dark"] .am-card,
html[data-theme="dark"] .auth-hero,
html[data-theme="dark"] .hold-captcha,
html[data-theme="dark"] .notif-page-row,
html[data-theme="dark"] .review-card,
html[data-theme="dark"] .support-faq,
html[data-theme="dark"] .quick-tile,
html[data-theme="dark"] .global-currency-wrap,
html[data-theme="dark"] .music-player {
    background: rgba(18,27,24,.94) !important;
    border-color: rgba(255,255,255,.08) !important;
    box-shadow: 0 14px 30px -20px rgba(0,0,0,.7) !important;
}
html[data-theme="dark"] .product-card.selected {
    background: linear-gradient(135deg, rgba(16,185,129,.22), rgba(245,158,11,.06)), #121b18 !important;
    border-color: #10b981 !important;
}
html[data-theme="dark"] .pay-option-card.selected { border-color: #f59e0b !important; }
html[data-theme="dark"] .bottom-nav { background: rgba(14,22,19,.96) !important; box-shadow: 0 18px 36px -16px rgba(0,0,0,.8) !important; }
html[data-theme="dark"] .nav-item { color: #7f918a; }
html[data-theme="dark"] .nav-item.active { color: #ecf5f1; }
html[data-theme="dark"] .site-header { background: rgba(14,22,19,.94) !important; }

/* ---- text ---- */
html[data-theme="dark"] .text-slate-900, html[data-theme="dark"] .text-slate-800 { color: #f1f7f4 !important; }
html[data-theme="dark"] .text-slate-700 { color: #dbe7e2 !important; }
html[data-theme="dark"] .text-slate-600 { color: #b7c7c0 !important; }
html[data-theme="dark"] .text-slate-500 { color: #93a59e !important; }
html[data-theme="dark"] .text-slate-400 { color: #7a8c85 !important; }
html[data-theme="dark"] .text-slate-300 { color: #5d6f68 !important; }
html[data-theme="dark"] .text-emerald-700, html[data-theme="dark"] .text-emerald-800, html[data-theme="dark"] .text-brand { color: #34d399 !important; }
html[data-theme="dark"] .text-emerald-600 { color: #4ade80 !important; }
html[data-theme="dark"] .text-amber-700, html[data-theme="dark"] .text-amber-800 { color: #fcd34d !important; }
html[data-theme="dark"] .text-amber-600 { color: #fbbf24 !important; }
html[data-theme="dark"] .text-violet-700, html[data-theme="dark"] .text-violet-800, html[data-theme="dark"] .text-violet-600 { color: #c4b5fd !important; }
html[data-theme="dark"] .text-rose-600, html[data-theme="dark"] .text-rose-500 { color: #fb7185 !important; }
html[data-theme="dark"] .action-row strong, html[data-theme="dark"] .support-channel strong,
html[data-theme="dark"] .support-label span, html[data-theme="dark"] .section-heading h3,
html[data-theme="dark"] .leader-name, html[data-theme="dark"] .leader-row strong,
html[data-theme="dark"] .support-check strong, html[data-theme="dark"] .support-faq summary,
html[data-theme="dark"] .music-player-title, html[data-theme="dark"] .hold-captcha-title,
html[data-theme="dark"] .notif-page-row .n-title { color: #eaf3ef !important; }
html[data-theme="dark"] .action-row small, html[data-theme="dark"] .support-channel small,
html[data-theme="dark"] .support-check small, html[data-theme="dark"] .support-faq p,
html[data-theme="dark"] .eyebrow, html[data-theme="dark"] .product-card-pack,
html[data-theme="dark"] .music-player-status, html[data-theme="dark"] .hold-captcha-sub,
html[data-theme="dark"] .notif-page-row .n-msg { color: #8fa199 !important; }
html[data-theme="dark"] .product-card-name { color: #eef6f2 !important; }
html[data-theme="dark"] .product-card-price { color: #34d399 !important; }
html[data-theme="dark"] .global-currency-wrap select { color: #a7f3d0; }
html[data-theme="dark"] .global-currency-wrap select option { background: #121b18; color: #e5eeea; }

/* ---- Tailwind background utilities ---- */
html[data-theme="dark"] .bg-white { background-color: #121b18 !important; }
html[data-theme="dark"] .bg-slate-50, html[data-theme="dark"] .bg-slate-100 { background-color: #17231f !important; }
html[data-theme="dark"] .bg-emerald-50 { background-color: rgba(16,185,129,.14) !important; }
html[data-theme="dark"] .bg-amber-50 { background-color: rgba(245,158,11,.13) !important; }
html[data-theme="dark"] .bg-rose-50 { background-color: rgba(244,63,94,.13) !important; }
html[data-theme="dark"] .bg-violet-50, html[data-theme="dark"] .bg-violet-100 { background-color: rgba(139,92,246,.16) !important; }
html[data-theme="dark"] .bg-slate-800 { background-color: #10b981 !important; color: #04130d !important; }
html[data-theme="dark"] .bg-slate-800:hover, html[data-theme="dark"] .hover\:bg-slate-700:hover { background-color: #34d399 !important; }

/* ---- borders / dividers ---- */
html[data-theme="dark"] .border-slate-100, html[data-theme="dark"] .border-slate-200, html[data-theme="dark"] .border-slate-300,
html[data-theme="dark"] .border-b, html[data-theme="dark"] .border-t { border-color: rgba(255,255,255,.09) !important; }
html[data-theme="dark"] .border-emerald-100 { border-color: rgba(16,185,129,.28) !important; }
html[data-theme="dark"] .border-amber-100, html[data-theme="dark"] .border-amber-200 { border-color: rgba(245,158,11,.3) !important; }
html[data-theme="dark"] .border-rose-100 { border-color: rgba(244,63,94,.3) !important; }
html[data-theme="dark"] .border-violet-100, html[data-theme="dark"] .border-purple-200 { border-color: rgba(139,92,246,.3) !important; }
html[data-theme="dark"] .divide-slate-100 > * + * { border-color: rgba(255,255,255,.08) !important; }

/* ---- inputs ---- */
html[data-theme="dark"] input, html[data-theme="dark"] select, html[data-theme="dark"] textarea {
    background: #0f1815 !important; border-color: rgba(255,255,255,.14) !important; color: #eef6f2 !important;
}
html[data-theme="dark"] input::placeholder, html[data-theme="dark"] textarea::placeholder { color: #667972 !important; }
html[data-theme="dark"] input:focus, html[data-theme="dark"] select:focus, html[data-theme="dark"] textarea:focus {
    border-color: #10b981 !important; box-shadow: 0 0 0 3px rgba(16,185,129,.22) !important;
}
html[data-theme="dark"] .input-icon-wrap i.field-ic, html[data-theme="dark"] .input-icon-wrap .toggle-pass { color: #6f8279; }

/* ---- inline-style white backgrounds (sheets, popups) ---- */
html[data-theme="dark"] [style*="background:#ffffff"], html[data-theme="dark"] [style*="background: #ffffff"],
html[data-theme="dark"] [style*="background:#fff;"], html[data-theme="dark"] [style*="background:#fff\""] { background: #121b18 !important; }
html[data-theme="dark"] [style*="background:#f8fafc"], html[data-theme="dark"] [style*="background:#f1f5f9"] { background: #17231f !important; }
html[data-theme="dark"] [style*="background:#ecfdf5"] { background: rgba(16,185,129,.16) !important; }
html[data-theme="dark"] [style*="background:#e2e8f0"] { background: #2a3a35 !important; }

/* ---- page-specific pieces ---- */
html[data-theme="dark"] .cat-chip { background: #121b18; border-color: rgba(255,255,255,.1); color: #b7c7c0; }
html[data-theme="dark"] .cat-chip.active { background: linear-gradient(135deg,#10b981,#047857); color: #fff; border-color: transparent; }
html[data-theme="dark"] .auth-tabs { background: rgba(255,255,255,.05); border-color: rgba(255,255,255,.08); }
html[data-theme="dark"] .auth-tab { color: #93a59e; } html[data-theme="dark"] .auth-tab.active { color: #fff; }
html[data-theme="dark"] .hold-btn { background: linear-gradient(135deg,#123328,#0f2a21); }
html[data-theme="dark"] .account-row, html[data-theme="dark"] .account-section-title, html[data-theme="dark"] .leader-row,
html[data-theme="dark"] .support-check + .support-check { border-color: rgba(255,255,255,.08) !important; }
html[data-theme="dark"] .section-mark, html[data-theme="dark"] .heading-icon, html[data-theme="dark"] .rank-pill { background: rgba(16,185,129,.16); color: #34d399; }
html[data-theme="dark"] .stat-blue, html[data-theme="dark"] .action-blue, html[data-theme="dark"] .stat-sky, html[data-theme="dark"] .action-sky,
html[data-theme="dark"] .action-amber { background: rgba(245,158,11,.15); }
html[data-theme="dark"] .stat-violet, html[data-theme="dark"] .action-violet, html[data-theme="dark"] .action-emerald { background: rgba(16,185,129,.16); }
html[data-theme="dark"] .action-rose { background: rgba(244,63,94,.15); }
html[data-theme="dark"] .action-fuchsia { background: rgba(217,70,239,.15); }
html[data-theme="dark"] .tone-violet { background: rgba(139,92,246,.18); color: #c4b5fd; }
html[data-theme="dark"] .tone-green { background: rgba(16,185,129,.16); color: #34d399; }
html[data-theme="dark"] .tone-amber { background: rgba(245,158,11,.16); color: #fbbf24; }
html[data-theme="dark"] .tone-cyan { background: rgba(6,182,212,.16); color: #67e8f9; }
html[data-theme="dark"] .quick-tile > span:last-child { color: #c6d6cf; }
html[data-theme="dark"] .copy-pin-btn { background: rgba(255,255,255,.05); color: #34d399; border-color: rgba(16,185,129,.3); }
html[data-theme="dark"] .support-pin-icon { background: rgba(16,185,129,.16); color: #34d399; }
html[data-theme="dark"] .support-check > span { background: rgba(16,185,129,.16); color: #34d399; }
/* Add Money */
html[data-theme="dark"] .curr-pillbar { background: #0f1815; border-color: rgba(255,255,255,.1); }
html[data-theme="dark"] .curr-pill { color: #93a59e; } html[data-theme="dark"] .curr-pill.active { color: #fff; }
html[data-theme="dark"] .qa-chip { background: #0f1815; border-color: rgba(255,255,255,.12); color: #c6d6cf; }
html[data-theme="dark"] .qa-chip.picked { background: rgba(16,185,129,.2); border-color: #10b981; color: #6ee7b7; }
html[data-theme="dark"] .am-summary { background: rgba(16,185,129,.09); border-color: rgba(16,185,129,.35); }
html[data-theme="dark"] .am-summary .row { color: #a9bbb4; } html[data-theme="dark"] .am-summary .row b { color: #f1f7f4; }
html[data-theme="dark"] .am-summary .total b { color: #34d399; }
html[data-theme="dark"] .am-coupon { background: rgba(139,92,246,.1); border-color: rgba(139,92,246,.3); }
html[data-theme="dark"] .am-trust div { background: #17231f; border-color: rgba(255,255,255,.08); color: #a9bbb4; }
html[data-theme="dark"] .am-step .n { background: #24332e; color: #8fa199; } html[data-theme="dark"] .am-step.done .n { background: #10b981; color: #fff; }
html[data-theme="dark"] .am-line { background: #24332e; }
html[data-theme="dark"] .dep-amount-wrap input { background: #0f1815 !important; border-color: rgba(255,255,255,.14) !important; }
html[data-theme="dark"] .dep-hist-row { border-color: rgba(255,255,255,.08); }
/* Alerts / SweetAlert */
html[data-theme="dark"] .swal2-popup { background: #121b18 !important; color: #e5eeea !important; }
html[data-theme="dark"] .swal2-title, html[data-theme="dark"] .swal2-html-container { color: #eef6f2 !important; }
html[data-theme="dark"] ::-webkit-scrollbar-thumb { background: rgba(255,255,255,.18); }
html[data-theme="dark"] .site-credit, html[data-theme="dark"] footer { color: #6f8279 !important; }

/* Notification toast (new admin notice / coupon while the site is open) */
#sft-toast { position: fixed; left: 50%; top: max(12px, env(safe-area-inset-top)); transform: translate(-50%,-140%); z-index: 90;
    width: calc(100% - 24px); max-width: 420px; padding: 11px 13px; border-radius: 16px; background: #ffffff; color: #1b1d27;
    border: 1px solid rgba(16,185,129,.35); box-shadow: 0 18px 40px -14px rgba(0,0,0,.35); display: flex; gap: 10px; align-items: flex-start;
    transition: transform .4s cubic-bezier(.2,1.2,.4,1); cursor: pointer; }
#sft-toast.show { transform: translate(-50%,0); }
#sft-toast .t-x { flex-shrink: 0; width: 28px; height: 28px; margin: -3px -4px 0 0; border: 0; border-radius: 50%; background: rgba(100,116,139,.14); color: #64748b; font-size: 13px; display: flex; align-items: center; justify-content: center; cursor: pointer; }
#sft-toast .t-x:active { background: rgba(100,116,139,.3); }
#sft-toast .t-ic { width: 32px; height: 32px; border-radius: 11px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; color: #fff; background: linear-gradient(135deg,#6ee7b7,#10b981 55%,#047857); }
#sft-toast .t-title { font-size: 12.5px; font-weight: 800; }
#sft-toast .t-msg { font-size: 11.5px; color: #64748b; margin-top: 2px; line-height: 1.4; }
html[data-theme="dark"] #sft-toast { background: #16221e !important; color: #f1f7f4; border-color: rgba(16,185,129,.45); }
html[data-theme="dark"] #sft-toast .t-msg { color: #9fb1a9; }
</style>
<script>
// iOS Safari "Add to Home Screen" reports standalone through navigator.standalone
if (window.navigator.standalone === true) document.documentElement.classList.add('is-standalone');
</script>
