<?php
declare(strict_types=1);

/**
 * Login + Register: "RGB" gaming look.
 * A compact glass auth card sits on a softly animated RGB light stage;
 * focused inputs and controls glow in RGB. All classes are prefixed rg-.
 */

function rg_styles(): void { ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Unbounded:wght@600;700&display=swap" rel="stylesheet">
<style>
    .rg {
        --bg:#07070F; --ink:#EEF0FF; --mut:#9A9EC8; --line:#2A2C4D; --field:#0E0F1F;
        --c1:#FF5C8A; --c2:#FFD84A; --c3:#4EE08A; --c4:#4CD4FF; --c5:#A78BFA;
        --rgb:linear-gradient(90deg,var(--c1),var(--c2),var(--c3),var(--c4),var(--c5),var(--c1));
        position:relative; min-height:72vh; padding:30px 18px 46px; color:var(--ink); background:var(--bg);
        box-shadow:0 0 0 100vmax var(--bg); clip-path:inset(0 -100vmax);
    }
    .rg .bot-shield { display:none !important; }
    .rg-inner { max-width:440px; margin:0 auto; }

    /* one animated gradient drives every glow on the page */
    .rg-strip, .rg h1, .rg-tabs a[aria-current="page"]::after, .rg-input::before, .rg-input::after, .rg-btn {
        background-image:var(--rgb); background-size:200% 100%; animation:rgShift 6s linear infinite;
    }
    @keyframes rgShift { to { background-position:200% 0; } }

    .rg-strip { position:absolute; left:-100vmax; right:-100vmax; top:0; height:3px; box-shadow:0 0 18px 2px rgba(76,212,255,.45); }

    .rg-brand { display:inline-flex; align-items:center; gap:9px; font-size:13px; font-weight:800; color:var(--mut); }
    .rg-brand i { width:28px; height:28px; border-radius:9px; display:inline-flex; align-items:center; justify-content:center; font-size:13px; color:#0A0A14; background:var(--c2); }

    .rg h1 { margin:20px 0 10px; font-family:'Unbounded','Sora',sans-serif; font-weight:700; font-size:clamp(26px,8vw,34px); line-height:1.12; letter-spacing:-.01em;
        color:var(--c4); -webkit-background-clip:text; background-clip:text; -webkit-text-fill-color:transparent; }
    .rg-sub { margin:0; font-size:14.5px; line-height:1.55; color:var(--mut); max-width:32ch; }

    /* login | register as two plain tabs with a glowing underline */
    .rg-tabs { display:flex; gap:26px; margin:28px 0 24px; border-bottom:1px solid var(--line); }
    .rg-tabs a { position:relative; padding:12px 0; font-size:15px; font-weight:700; color:var(--mut); text-decoration:none; }
    .rg-tabs a[aria-current="page"] { color:var(--ink); }
    .rg-tabs a[aria-current="page"]::after { content:""; position:absolute; left:0; right:0; bottom:-1px; height:3px; border-radius:3px; box-shadow:0 0 12px rgba(76,212,255,.6); }

    .rg-google { width:100%; min-height:50px; display:flex; align-items:center; justify-content:center; gap:10px; border-radius:14px; border:1.5px solid var(--line); background:var(--field); color:var(--ink); font-size:14.5px; font-weight:700; cursor:pointer; transition:border-color .15s, box-shadow .15s; }
    .rg-google:hover:not(:disabled) { border-color:var(--c4); box-shadow:0 0 18px -4px rgba(76,212,255,.5); }
    .rg-google:disabled { opacity:.7; cursor:wait; }
    .rg-note { margin:10px 2px 0; font-size:12px; line-height:1.5; color:var(--mut); }
    .rg a.rg-link, .rg-note a, .rg-check a { color:var(--c4); font-weight:700; text-decoration:underline; text-underline-offset:2px; }

    .rg-or { display:flex; align-items:center; gap:12px; margin:22px 0; font-size:12.5px; font-weight:600; color:var(--mut); }
    .rg-or::before, .rg-or::after { content:""; flex:1; height:1px; background:var(--line); }

    /* fields: grey ring when idle, RGB ring + glow when focused */
    .rg-field { margin-bottom:16px; min-width:0; }
    .rg-field > label { display:block; margin-bottom:7px; font-size:13px; font-weight:700; color:var(--ink); }
    .rg-input { position:relative; isolation:isolate; padding:1.5px; border-radius:15px; background:var(--line); }
    .rg-input::before, .rg-input::after { content:""; position:absolute; inset:0; border-radius:inherit; opacity:0; transition:opacity .2s; }
    .rg-input::before { z-index:-1; }
    .rg-input::after { z-index:-2; filter:blur(14px); }
    .rg-input:focus-within::before { opacity:1; }
    .rg-input:focus-within::after { opacity:.38; }
    .rg-input input[type="text"], .rg-input input[type="email"], .rg-input input[type="tel"], .rg-input input[type="password"] {
        display:block; width:100%; min-height:52px; padding:0 14px; border:0; border-radius:13.5px; outline:none; background:var(--field); color:var(--ink); font-size:15px;
    }
    .rg-input input::placeholder { color:var(--mut); opacity:.6; }
    .rg-input.has-toggle input { padding-right:70px; }
    .rg-toggle { position:absolute; right:6px; top:6px; bottom:6px; min-width:58px; z-index:2; border:0; border-radius:9px; background:transparent; color:var(--c4); font-size:13px; font-weight:800; cursor:pointer; }
    .rg-toggle:hover { background:rgba(76,212,255,.1); }
    .rg-row { display:grid; grid-template-columns:1fr; gap:0 12px; }
    @media (min-width:380px) { .rg-row { grid-template-columns:1fr 1fr; } }
    .rg-hint { margin:7px 0 0; font-size:12px; color:var(--mut); }
    .rg-forgot { display:flex; justify-content:flex-end; margin-top:9px; }
    .rg-forgot a { padding:4px 2px; font-size:13px; font-weight:700; color:var(--c4); text-decoration:none; }
    .rg-forgot a:hover { text-decoration:underline; }

    .rg-meter { display:grid; grid-template-columns:repeat(4,1fr); gap:5px; margin-top:10px; }
    .rg-meter i { height:4px; border-radius:4px; background:var(--line); transition:background .2s, box-shadow .2s; }
    .rg-meter[data-s="1"] i:nth-child(-n+1) { background:var(--c1); box-shadow:0 0 8px var(--c1); }
    .rg-meter[data-s="2"] i:nth-child(-n+2) { background:var(--c2); box-shadow:0 0 8px var(--c2); }
    .rg-meter[data-s="3"] i:nth-child(-n+3) { background:var(--c4); box-shadow:0 0 8px var(--c4); }
    .rg-meter[data-s="4"] i { background:var(--c3); box-shadow:0 0 8px var(--c3); }

    .rg-check { display:flex; gap:10px; align-items:flex-start; margin:6px 0 18px; font-size:13px; line-height:1.5; color:var(--mut); cursor:pointer; }
    .rg-check input { width:20px; height:20px; margin-top:1px; flex-shrink:0; accent-color:var(--c4); }

    .rg-btn { width:100%; min-height:56px; margin-top:6px; border:0; border-radius:15px; cursor:pointer; color:#0A0A14; font-size:15.5px; font-weight:800; letter-spacing:.01em;
        box-shadow:0 12px 30px -12px rgba(76,212,255,.65); transition:transform .1s, box-shadow .2s, opacity .2s; }
    .rg-btn:hover:not(:disabled) { box-shadow:0 14px 38px -10px rgba(167,139,250,.8); }
    .rg-btn:active:not(:disabled) { transform:scale(.985); }
    .rg-btn:disabled { opacity:.55; cursor:not-allowed; animation-play-state:paused; }

    .rg-foot { margin:22px 0 0; text-align:center; font-size:14px; color:var(--mut); }
    .rg-foot a { color:var(--c4); font-weight:800; text-decoration:none; }
    .rg-foot a:hover { text-decoration:underline; }

    .rg a:focus-visible, .rg button:focus-visible { outline:3px solid var(--c4); outline-offset:3px; }
    @media (prefers-reduced-motion:reduce) {
        .rg-strip, .rg h1, .rg-tabs a[aria-current="page"]::after, .rg-input::before, .rg-input::after, .rg-btn { animation:none; }
    }
</style>
<style>
    /* Aurora orbit refresh: a light glass portal with a live RGB ring. */
    .rg {
        --rg-ink:#163640; --rg-muted:#6c8187; --rg-line:#dce9e5; --rg-field:#fbfdfc;
        --rg-red:#ff426d; --rg-green:#1bd596; --rg-blue:#348fff; --rg-brand:#078663;
        isolation:isolate; position:relative; overflow:hidden; min-height:max(76vh,680px);
        padding:clamp(24px,5vw,48px) 16px 52px !important; color:var(--rg-ink) !important;
        background:radial-gradient(580px 390px at 50% 6%,rgba(93,231,184,.23),transparent 73%),
            radial-gradient(440px 520px at -7% 52%,rgba(52,143,255,.12),transparent 74%),
            radial-gradient(460px 500px at 108% 72%,rgba(255,66,109,.11),transparent 74%),
            linear-gradient(148deg,#f7fffb 0%,#eff8ff 54%,#fff5f8 100%) !important;
        box-shadow:0 0 0 100vmax #f5fbf8 !important; clip-path:inset(0 -100vmax);
        font-family:'Plus Jakarta Sans','Hind Siliguri',sans-serif;
    }
    .rg *, .rg *::before, .rg *::after { box-sizing:border-box; }
    .rg-strip { z-index:3; left:0 !important; right:0 !important; height:2px !important; opacity:.8;
        background:linear-gradient(90deg,transparent,var(--rg-red) 20%,var(--rg-green) 51%,var(--rg-blue) 82%,transparent) !important;
        box-shadow:0 0 13px rgba(52,143,255,.22) !important; animation:none !important; }
    .rg-orbit { position:absolute; z-index:0; top:50%; left:50%; width:min(660px,138vw); aspect-ratio:1;
        transform:translate(-50%,-50%); border:1px solid rgba(10,139,101,.14); border-radius:50%;
        pointer-events:none; animation:rgOrbitSpin 18s linear infinite;
        filter:drop-shadow(0 0 12px rgba(19,175,126,.14)); }
    .rg-orbit::before { content:""; position:absolute; inset:-2px; padding:2px; border-radius:inherit;
        background:conic-gradient(from 0deg,transparent 0 18deg,var(--rg-red) 34deg 58deg,transparent 76deg 122deg,
            var(--rg-green) 142deg 168deg,transparent 188deg 238deg,var(--rg-blue) 258deg 286deg,transparent 306deg 342deg,var(--rg-red) 356deg 360deg);
        -webkit-mask:linear-gradient(#fff 0 0) content-box,linear-gradient(#fff 0 0); -webkit-mask-composite:xor;
        mask:linear-gradient(#fff 0 0) content-box,linear-gradient(#fff 0 0); mask-composite:exclude; }
    .rg-orbit i { position:absolute; display:block; width:11px; height:11px; border:2px solid #fff; border-radius:50%; }
    .rg-orbit .rg-dot-red { top:3%; left:27%; background:var(--rg-red); box-shadow:0 0 16px 5px rgba(255,66,109,.32); }
    .rg-orbit .rg-dot-green { top:62%; right:1%; background:var(--rg-green); box-shadow:0 0 16px 5px rgba(27,213,150,.34); }
    .rg-orbit .rg-dot-blue { bottom:5%; left:19%; background:var(--rg-blue); box-shadow:0 0 16px 5px rgba(52,143,255,.32); }
    @keyframes rgOrbitSpin { from{transform:translate(-50%,-50%) rotate(0deg)} to{transform:translate(-50%,-50%) rotate(360deg)} }

    .rg-inner { position:relative; z-index:1; isolation:isolate; width:min(100%,486px); margin:0 auto !important;
        padding:clamp(23px,6vw,36px) !important; border:1px solid rgba(255,255,255,.94) !important;
        border-radius:30px !important; color:#163640 !important; background:rgba(255,255,255,.82) !important;
        box-shadow:0 28px 80px -45px rgba(19,73,66,.4),0 8px 26px -18px rgba(23,91,76,.22),inset 0 1px 0 rgba(255,255,255,.9) !important;
        -webkit-backdrop-filter:blur(24px) saturate(145%); backdrop-filter:blur(24px) saturate(145%); }
    .rg-inner::before { content:""; position:absolute; z-index:-1; inset:-2px; padding:1.5px; border-radius:inherit;
        background:conic-gradient(from 0deg,var(--rg-red),transparent 19%,var(--rg-green) 40%,transparent 62%,var(--rg-blue) 80%,transparent 94%,var(--rg-red));
        -webkit-mask:linear-gradient(#fff 0 0) content-box,linear-gradient(#fff 0 0); -webkit-mask-composite:xor;
        mask:linear-gradient(#fff 0 0) content-box,linear-gradient(#fff 0 0); mask-composite:exclude;
        opacity:.58; animation:rgBorderSpin 9s linear infinite; pointer-events:none; }
    .rg-inner::after { content:""; position:absolute; z-index:-2; inset:-12px; border-radius:inherit;
        background:conic-gradient(from 0deg,rgba(255,66,109,.23),transparent 25%,rgba(27,213,150,.22),transparent 60%,rgba(52,143,255,.22),transparent 88%);
        filter:blur(22px); opacity:.52; animation:rgBorderSpin 14s linear infinite reverse; pointer-events:none; }
    @keyframes rgBorderSpin { to{transform:rotate(360deg)} }

    .rg-brand { display:inline-flex; align-items:center; gap:10px; padding:7px 12px 7px 7px;
        border:1px solid #d9eae3; border-radius:999px; color:#31545a !important;
        background:rgba(255,255,255,.84); font-size:12px; font-weight:800; letter-spacing:.045em; }
    .rg-brand i { display:grid; place-items:center; width:29px; height:29px; border-radius:50%; color:#fff !important;
        background:linear-gradient(140deg,#20c995,#067457) !important; box-shadow:0 5px 13px -8px rgba(5,116,87,.8); }
    .rg h1 { margin:23px 0 7px !important; color:#163640 !important; background:none !important;
        -webkit-text-fill-color:#163640 !important; font-family:'Sora','Plus Jakarta Sans',sans-serif !important;
        font-size:clamp(27px,7vw,34px) !important; font-weight:800 !important; letter-spacing:-.045em !important; line-height:1.12 !important; animation:none !important; }
    .rg-sub { max-width:35ch; margin:0; color:var(--rg-muted) !important; font-size:14px; line-height:1.58; }
    .rg-tabs { display:grid !important; grid-template-columns:1fr 1fr; gap:4px !important; margin:22px 0 18px !important;
        padding:4px; border:1px solid #e4efea !important; border-radius:15px !important; background:rgba(236,246,241,.82) !important; }
    .rg-tabs a { display:flex; justify-content:center; align-items:center; min-height:42px; padding:8px 10px !important;
        border-radius:11px; color:#75888d !important; font-size:13px !important; font-weight:700 !important; text-decoration:none !important; transition:all .2s; }
    .rg-tabs a[aria-current="page"] { color:#fff !important; background:linear-gradient(120deg,#13b984,#087458) !important;
        box-shadow:0 8px 18px -12px rgba(5,112,83,.8),inset 0 1px 0 rgba(255,255,255,.23) !important; }
    .rg-tabs a[aria-current="page"]::after { display:none !important; animation:none !important; }
    .rg-tabs a:hover:not([aria-current="page"]) { color:#1b6655 !important; background:rgba(255,255,255,.74); }
    .rg-google { width:100%; min-height:50px; display:flex; align-items:center; justify-content:center; gap:11px;
        border:1px solid #dce9e5 !important; border-radius:14px !important; color:#28444d !important;
        background:rgba(255,255,255,.92) !important; font-family:inherit; font-size:14px !important; font-weight:750 !important;
        box-shadow:0 8px 22px -18px rgba(29,75,67,.48),inset 0 1px 0 #fff; transition:all .2s; }
    .rg-google svg { flex:0 0 19px; width:19px; height:19px; }
    .rg-google:hover:not(:disabled) { border-color:#81ccb0 !important; background:#fff !important; box-shadow:0 9px 23px -15px rgba(18,142,102,.36) !important; transform:translateY(-1px); }
    .rg-google:active:not(:disabled) { transform:scale(.99); }
    .rg-google:disabled { opacity:.65; cursor:wait; }
    .rg-note { margin:9px 2px 0 !important; color:#819096 !important; font-size:11.5px !important; line-height:1.5; text-align:center; }
    .rg a.rg-link,.rg-note a,.rg-check a { color:#087d5d !important; font-weight:750; text-underline-offset:3px; }
    .rg-or { display:flex; align-items:center; gap:12px; margin:19px 0 17px !important; color:#88989b !important;
        font-size:11px !important; font-weight:700; letter-spacing:.12em; text-transform:uppercase; }
    .rg-or::before,.rg-or::after { content:""; flex:1; height:1px; background:linear-gradient(90deg,transparent,#dbe8e3,transparent) !important; }

    .rg-field { min-width:0; margin-bottom:14px !important; }
    .rg-field>label { display:block; margin-bottom:6px !important; color:#37545b !important; font-size:12.5px !important; font-weight:750 !important; }
    .rg-input { position:relative; isolation:isolate; padding:1px !important; border:1px solid #dbe8e4 !important;
        border-radius:14px !important; background:#fff !important; transition:box-shadow .18s,border-color .18s; }
    .rg-input::before { content:""; position:absolute; z-index:-1; inset:-1px; padding:1.5px; border-radius:inherit;
        background:conic-gradient(from 0deg,var(--rg-red),var(--rg-green),var(--rg-blue),var(--rg-red));
        -webkit-mask:linear-gradient(#fff 0 0) content-box,linear-gradient(#fff 0 0); -webkit-mask-composite:xor;
        mask:linear-gradient(#fff 0 0) content-box,linear-gradient(#fff 0 0); mask-composite:exclude;
        opacity:0; animation:rgBorderSpin 5s linear infinite; transition:opacity .18s; }
    .rg-input::after { content:""; position:absolute; z-index:-2; inset:-3px; border-radius:inherit;
        background:conic-gradient(var(--rg-red),var(--rg-green),var(--rg-blue),var(--rg-red)); filter:blur(11px); opacity:0; transition:opacity .18s; }
    .rg-input:focus-within { border-color:transparent !important; box-shadow:0 0 0 3px rgba(18,168,119,.1) !important; }
    .rg-input:focus-within::before { opacity:1; } .rg-input:focus-within::after { opacity:.28; }
    .rg-input input[type="text"],.rg-input input[type="email"],.rg-input input[type="tel"],.rg-input input[type="password"] {
        display:block; width:100%; min-height:49px; padding:0 14px; border:0 !important; border-radius:12px !important;
        outline:0; color:#1b3942 !important; background:#fbfdfc !important; font-family:inherit; font-size:14px; }
    .rg-input input::placeholder { color:#97a6a7 !important; opacity:1; }
    .rg-input.has-toggle input { padding-right:70px; }
    .rg-toggle { position:absolute; z-index:2; top:5px; right:5px; bottom:5px; min-width:56px; border:0;
        border-radius:9px; color:#087d5d !important; background:transparent; font-size:12px; font-weight:750; cursor:pointer; }
    .rg-toggle:hover { background:#edf8f2 !important; }
    .rg-row { display:grid; grid-template-columns:1fr; gap:0 12px; }
    @media(min-width:520px) { .rg-row { grid-template-columns:1fr 1fr; } }
    .rg-hint { margin:6px 0 0 !important; color:#829196 !important; font-size:11px !important; line-height:1.45; }
    .rg-forgot { display:flex; justify-content:flex-end; margin-top:7px !important; }
    .rg-forgot a { padding:3px 0; color:#078360 !important; font-size:12px; font-weight:750; text-decoration:none; }
    .rg-forgot a:hover,.rg-foot a:hover { text-decoration:underline; text-underline-offset:3px; }
    .rg-meter { display:grid; grid-template-columns:repeat(4,1fr); gap:5px; margin-top:9px !important; }
    .rg-meter i { height:4px; border-radius:6px; background:#e5eeea !important; transition:background .2s,box-shadow .2s; }
    .rg-meter[data-s="1"] i:nth-child(-n+1) { background:var(--rg-red) !important; box-shadow:0 0 8px rgba(255,66,109,.35); }
    .rg-meter[data-s="2"] i:nth-child(-n+2) { background:#ffae46 !important; box-shadow:0 0 8px rgba(255,174,70,.35); }
    .rg-meter[data-s="3"] i:nth-child(-n+3) { background:var(--rg-blue) !important; box-shadow:0 0 8px rgba(52,143,255,.34); }
    .rg-meter[data-s="4"] i { background:var(--rg-green) !important; box-shadow:0 0 8px rgba(27,213,150,.35); }
    .rg-check { display:flex; align-items:flex-start; gap:9px; margin:5px 0 15px !important; color:#61777d !important; font-size:12px !important; line-height:1.5; }
    .rg-check input { width:17px; height:17px; flex:0 0 17px; margin:1px 0 0; accent-color:#078663; }
    .rg-btn { position:relative; isolation:isolate; overflow:hidden; width:100%; min-height:51px; margin-top:3px !important;
        border:0 !important; border-radius:14px !important; color:#fff !important; background:linear-gradient(112deg,#098261,#14ae7d 56%,#08775e) !important;
        background-size:100% 100% !important; animation:none !important;
        box-shadow:0 13px 25px -16px rgba(5,114,83,.72),inset 0 1px 0 rgba(255,255,255,.25) !important;
        font:800 14px 'Plus Jakarta Sans',sans-serif; cursor:pointer; transition:transform .18s,box-shadow .2s,opacity .2s; }
    .rg-btn::before { content:""; position:absolute; z-index:-1; top:-120%; left:-34%; width:27%; height:340%; transform:rotate(28deg);
        background:rgba(255,255,255,.2); filter:blur(3px); transition:left .6s; }
    .rg-btn:hover:not(:disabled) { transform:translateY(-1px); box-shadow:0 16px 30px -15px rgba(5,114,83,.78),0 0 18px rgba(32,216,149,.18) !important; }
    .rg-btn:hover:not(:disabled)::before { left:118%; }
    .rg-btn:active:not(:disabled) { transform:scale(.99); }
    .rg-btn:disabled { opacity:.58; cursor:not-allowed; }
    .rg-foot { margin:18px 0 0 !important; color:#71858a !important; font-size:12.5px !important; text-align:center; }
    .rg-foot a { color:#087d5d !important; font-weight:800; text-decoration:none; }
    #google-auth-msg { border-radius:12px !important; font-family:'Plus Jakarta Sans',sans-serif !important; font-size:12px !important; }
    #google-auth-msg[role="alert"] { color:#8a263c !important; background:#fff1f3 !important; border:1px solid #ffd2da !important; }
    .rg a:focus-visible,.rg button:focus-visible,.rg input:focus-visible { outline:3px solid rgba(25,132,239,.72); outline-offset:3px; }
    .rg a:focus:not(:focus-visible),.rg button:focus:not(:focus-visible),.rg input:focus:not(:focus-visible) { outline:none; }

    html[data-theme="dark"] .rg { --rg-ink:#eaf5f1; --rg-muted:#a4b7b5; --rg-line:#2d4743; --rg-field:#10221f;
        background:radial-gradient(580px 440px at 50% 8%,rgba(20,165,119,.18),transparent 75%),
            radial-gradient(440px 520px at 0 52%,rgba(50,125,235,.11),transparent 73%),radial-gradient(440px 470px at 100% 73%,rgba(220,52,104,.09),transparent 75%),
            linear-gradient(145deg,#0d1d1d,#101a27 55%,#211722) !important; box-shadow:0 0 0 100vmax #0d1d1d !important; color:#eaf5f1 !important; }
    html[data-theme="dark"] .rg-inner { border-color:rgba(121,165,151,.24) !important; color:#eaf5f1 !important; background:rgba(15,30,31,.88) !important;
        box-shadow:0 28px 78px -42px rgba(0,0,0,.72),inset 0 1px 0 rgba(255,255,255,.06) !important; }
    html[data-theme="dark"] .rg-brand,html[data-theme="dark"] .rg-tabs { border-color:#2c4540 !important; background:rgba(17,39,36,.88) !important; }
    html[data-theme="dark"] .rg-brand,html[data-theme="dark"] .rg h1 { color:#eaf5f1 !important; -webkit-text-fill-color:#eaf5f1 !important; }
    html[data-theme="dark"] .rg-tabs a { color:#a9bdb7 !important; }
    html[data-theme="dark"] .rg-tabs a[aria-current="page"] { color:#fff !important; background:linear-gradient(120deg,#13a979,#08614c) !important; }
    html[data-theme="dark"] .rg-google { color:#eef5f2 !important; border-color:#39534e !important; background:rgba(17,34,34,.92) !important; }
    html[data-theme="dark"] .rg-field>label,html[data-theme="dark"] .rg-foot,html[data-theme="dark"] .rg-check,html[data-theme="dark"] .rg-note { color:#c1d2cc !important; }
    html[data-theme="dark"] .rg-input { border-color:#334d47 !important; background:#132725 !important; }
    html[data-theme="dark"] .rg-input input[type="text"],html[data-theme="dark"] .rg-input input[type="email"],html[data-theme="dark"] .rg-input input[type="tel"],html[data-theme="dark"] .rg-input input[type="password"] { color:#edf6f2 !important; background:#10211f !important; }
    html[data-theme="dark"] .rg-input input::placeholder { color:#829b95 !important; }
    html[data-theme="dark"] .rg-toggle { color:#81e0bb !important; }
    html[data-theme="dark"] .rg-forgot a,html[data-theme="dark"] .rg-foot a,html[data-theme="dark"] .rg-check a { color:#81e0bb !important; }
    html[data-theme="dark"] .rg-or { color:#9db2ac !important; }
    html[data-theme="dark"] .rg-or::before,html[data-theme="dark"] .rg-or::after { background:linear-gradient(90deg,transparent,#38504b,transparent) !important; }
    html[data-theme="dark"] #google-auth-msg[role="alert"] { color:#ffd9df !important; background:rgba(129,34,58,.38) !important; border-color:rgba(255,111,139,.45) !important; }

    @media(max-width:380px) { .rg { padding:18px 11px 38px !important; min-height:70vh; }
        .rg-inner { padding:21px 17px !important; border-radius:25px !important; } .rg h1 { margin-top:19px !important; }
        .rg-tabs { margin-top:19px !important; } .rg-orbit { width:150vw; } }
    @media(prefers-reduced-motion:reduce) { .rg-orbit,.rg-inner::before,.rg-inner::after,.rg-input::before { animation:none !important; }
        .rg *,.rg *::before,.rg *::after { scroll-behavior:auto !important; transition-duration:.01ms !important; } }
</style>
<style>
    /* Slow, layered RGB aurora behind the authentication portal. */
    .rg { background-size:100% 100%; }
    .rg::before,.rg::after { content:""; position:absolute; z-index:0; width:min(78vw,460px); aspect-ratio:1;
        border-radius:50%; pointer-events:none; filter:blur(30px); mix-blend-mode:screen; opacity:.56; }
    .rg::before { top:-18%; left:-24%; background:radial-gradient(circle at 35% 35%,rgba(255,66,109,.58),transparent 45%),radial-gradient(circle at 70% 65%,rgba(52,143,255,.32),transparent 56%); animation:rgAuraDrift 19s ease-in-out infinite alternate; }
    .rg::after { right:-22%; bottom:-15%; background:radial-gradient(circle at 32% 32%,rgba(27,213,150,.45),transparent 47%),radial-gradient(circle at 70% 68%,rgba(255,66,109,.28),transparent 58%); animation:rgAuraDrift 23s ease-in-out infinite alternate-reverse; }
    @keyframes rgAuraDrift { 0%{transform:translate3d(0,0,0) scale(.92)} 50%{transform:translate3d(28px,20px,0) scale(1.06)} 100%{transform:translate3d(-12px,34px,0) scale(.98)} }
    .rg-orbit { z-index:1; }
    .rg-inner { z-index:2; }

    /* The existing proof-of-work slider is now visible on login and registration. */
    .rg .vs-card { position:relative; overflow:hidden; margin:10px 0 13px; padding:12px 13px 13px;
        border:1px solid rgba(11,137,99,.16); border-radius:18px; text-align:center;
        background:linear-gradient(135deg,rgba(255,255,255,.91),rgba(238,250,245,.93));
        box-shadow:0 10px 25px -20px rgba(13,94,70,.42); }
    .rg .vs-glow { position:absolute; inset:-55%; pointer-events:none; opacity:.28; filter:blur(24px);
        background:conic-gradient(from 10deg,rgba(255,66,109,.4),transparent 29%,rgba(27,213,150,.36),transparent 63%,rgba(52,143,255,.38),transparent 91%);
        animation:rgBorderSpin 18s linear infinite; }
    .rg .vs-shield { position:relative; z-index:1; display:grid; place-items:center; width:32px; height:32px; margin:0 auto 6px;
        border:1px solid rgba(14,154,110,.18); border-radius:11px; color:#087d5d; background:linear-gradient(145deg,#e8fff5,#fff); }
    .rg .vs-title { position:relative; z-index:1; margin:0 0 10px; color:#31545a; font-size:12px; font-weight:750; }
    .rg .vs-track { position:relative; z-index:1; display:flex; align-items:center; height:46px; margin:0 1px; overflow:hidden;
        border:1px solid #d6e7e0; border-radius:999px; background:rgba(235,245,241,.92); cursor:pointer; outline:none; }
    .rg .vs-fill { position:absolute; top:0; bottom:0; left:0; width:0; border-radius:999px;
        background:linear-gradient(90deg,rgba(255,66,109,.28),rgba(27,213,150,.4),rgba(52,143,255,.32)); }
    .rg .vs-track-label { position:relative; z-index:1; width:100%; padding-left:34px; color:#638077; font-size:11.5px; font-weight:750; text-align:center; pointer-events:none; }
    .rg .vs-knob { position:absolute; z-index:2; top:3px; left:3px; display:flex; align-items:center; justify-content:center; width:38px; height:38px;
        border:1px solid rgba(255,255,255,.95); border-radius:50%; color:#fff; background:linear-gradient(145deg,#20c995,#087458);
        box-shadow:0 6px 14px -7px rgba(5,116,87,.8); cursor:grab; touch-action:none; }
    .rg .vs-card.vs-dragging .vs-knob { cursor:grabbing; }
    .rg .vs-card.vs-done .vs-track { border-color:rgba(14,154,110,.38); }
    .rg .vs-card.vs-done .vs-fill { background:linear-gradient(90deg,rgba(27,213,150,.35),rgba(52,143,255,.24)); }
    .rg .vs-card.vs-done .vs-knob { background:linear-gradient(145deg,#22ce94,#07815e); }
    .rg .vs-card.vs-done .vs-track-label { color:#087d5d; }
    .rg .vs-card.vs-done .vs-shield { color:#078663; background:#e9fff5; }
    /* Brighter RGB aurora: the existing compact card stays untouched above it. */
    .rg { background:
        radial-gradient(ellipse at 50% 4%,rgba(44,232,176,.27),transparent 42%),
        radial-gradient(ellipse at 8% 38%,rgba(50,129,255,.2),transparent 38%),
        radial-gradient(ellipse at 93% 58%,rgba(255,61,135,.19),transparent 37%),
        radial-gradient(ellipse at 56% 100%,rgba(145,71,255,.16),transparent 42%),
        linear-gradient(148deg,#f7fffb 0%,#f0f7ff 52%,#fff4f9 100%) !important; }
    .rg::before,.rg::after { width:min(88vw,620px); filter:blur(42px); mix-blend-mode:screen; }
    .rg::before { top:-20%; left:-23%; opacity:.7;
        background:radial-gradient(circle at 34% 36%,rgba(255,46,125,.72),transparent 42%),
            radial-gradient(circle at 67% 62%,rgba(53,119,255,.55),transparent 53%),
            radial-gradient(circle at 62% 27%,rgba(140,70,255,.28),transparent 58%);
        animation:rgAuraSurge 17s ease-in-out infinite alternate; }
    .rg::after { right:-23%; bottom:-19%; opacity:.66;
        background:radial-gradient(circle at 35% 38%,rgba(14,226,157,.58),transparent 45%),
            radial-gradient(circle at 68% 65%,rgba(255,65,164,.52),transparent 56%),
            radial-gradient(circle at 30% 72%,rgba(46,139,255,.34),transparent 58%);
        animation:rgAuraSurge 21s ease-in-out infinite alternate-reverse; }
    @keyframes rgAuraSurge { 0%{transform:translate3d(-8px,4px,0) scale(.92) rotate(0deg)} 50%{transform:translate3d(31px,22px,0) scale(1.08) rotate(14deg)} 100%{transform:translate3d(-16px,38px,0) scale(.98) rotate(-9deg)} }
    .rg-orbit { width:min(760px,146vw); filter:drop-shadow(0 0 17px rgba(52,143,255,.2)); animation-duration:24s; }
    .rg-orbit::before { background:conic-gradient(from 0deg,transparent 0 12deg,#ff426d 25deg 55deg,transparent 72deg 112deg,
        #1bd596 132deg 166deg,transparent 184deg 226deg,#348fff 244deg 275deg,transparent 291deg 322deg,#a44dff 338deg 351deg,#ff426d 360deg); }
    .rg-orbit .rg-dot-red { box-shadow:0 0 20px 7px rgba(255,66,109,.43); }
    .rg-orbit .rg-dot-green { box-shadow:0 0 20px 7px rgba(27,213,150,.42); }
    .rg-orbit .rg-dot-blue { box-shadow:0 0 20px 7px rgba(52,143,255,.44); }
    .rg-inner::before { opacity:.78; animation-duration:7s; }
    .rg-inner::after { opacity:.67; filter:blur(27px); animation-duration:12s; }
    html[data-theme="dark"] .rg::before,html[data-theme="dark"] .rg::after { opacity:.35; mix-blend-mode:screen; }
    html[data-theme="dark"] .rg { background:
        radial-gradient(ellipse at 48% 7%,rgba(24,169,134,.2),transparent 43%),
        radial-gradient(ellipse at 5% 44%,rgba(50,125,235,.18),transparent 40%),
        radial-gradient(ellipse at 95% 65%,rgba(220,52,128,.17),transparent 39%),
        linear-gradient(145deg,#0d1d1d,#101a27 55%,#211722) !important; }
    html[data-theme="dark"] .rg::before,html[data-theme="dark"] .rg::after { opacity:.48; }
    html[data-theme="dark"] .rg-inner::before { opacity:.82; }
    html[data-theme="dark"] .rg .vs-card { border-color:rgba(65,178,139,.27); background:linear-gradient(135deg,rgba(18,42,39,.96),rgba(14,30,37,.96)); }
    html[data-theme="dark"] .rg .vs-title { color:#d0e4dc; }
    html[data-theme="dark"] .rg .vs-track { border-color:#35504a; background:#18302c; }
    html[data-theme="dark"] .rg .vs-track-label { color:#a7beb5; }
    html[data-theme="dark"] .rg .vs-shield { border-color:#315a4d; color:#91e3bf; background:#17372e; }
    @media(prefers-reduced-motion:reduce) { .rg::before,.rg::after,.rg-orbit,.rg-inner::before,.rg-inner::after,.rg .vs-glow { animation:none !important; } }
</style>
<?php }

function rg_tabs(string $active, string $redirect_qs): void { ?>
    <nav class="rg-tabs" aria-label="Login or register">
        <a href="login.php<?= e($redirect_qs) ?>"<?= $active === 'login' ? ' aria-current="page"' : '' ?>>Log in</a>
        <a href="register.php<?= e($redirect_qs) ?>"<?= $active === 'register' ? ' aria-current="page"' : '' ?>>Create account</a>
    </nav>
<?php }

function rg_google_icon(): void { ?>
    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
        <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
        <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
        <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
        <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
    </svg>
<?php }

/** Show / Hide button handler. */
function rg_toggle_script(): void { ?>
<script>
function rgTogglePass(btn) {
    const input = document.getElementById(btn.dataset.target);
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.textContent = show ? 'Hide' : 'Show';
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
}
</script>
<?php }
