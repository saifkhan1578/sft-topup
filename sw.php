<?php
// Serves the service worker through PHP (same code as sw.js).
// Some free hosts put a browser-check in front of static .js files. The browser
// then receives an HTML page instead of JavaScript when it fetches the service
// worker, registration fails, and Chrome never treats the site as installable
// (no install prompt, no "Install app" in the menu). A PHP response is not
// affected, so the service worker is registered from here.
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache, max-age=0');
header('Service-Worker-Allowed: ./');
header('X-Content-Type-Options: nosniff');
readfile(__DIR__ . '/sw.js');
