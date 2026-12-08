<?php
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
?>
(() => {
    const body = document.body;
    if (!body) return;
    const urls = [body.dataset.sessionHeartbeatAdmin, body.dataset.sessionHeartbeatPublic].filter(Boolean);
    if (!urls.length) return;
    const ping = () => urls.forEach(url => fetch(url, {
        method: 'GET', credentials: 'same-origin', cache: 'no-store', keepalive: true,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).catch(() => {}));
    ping();
    const timer = window.setInterval(ping, 5 * 60 * 1000);
    window.addEventListener('pagehide', () => window.clearInterval(timer), { once: true });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) ping(); });
})();
