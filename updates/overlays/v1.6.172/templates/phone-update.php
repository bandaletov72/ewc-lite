<?php
header('Content-Type: application/javascript; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache');
?>
(() => {
    const root = document.documentElement;
    const url = document.currentScript?.dataset.ewcPhoneStatusUrl;
    if (!url) return;

    const selectors = [
        '[data-city-phones], [data-city-contact="contacts"]',
        '[data-city-token="tel"], [data-city-token="tel2"], [data-city-token="tel3"], [data-city-token="tel4"], [data-city-token="tel5"]',
        '[data-ewc-phone-fragment]'
    ];
    let checking = false;

    async function updatePhones() {
        if (document.hidden || checking) return;
        if (!selectors.some(selector => document.querySelector(selector))) return;
        checking = true;
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 9000);
        const request = { cache: 'no-store', credentials: 'same-origin', redirect: 'error', signal: controller.signal };
        try {
            const result = await fetch(url, request);
            if (!result.ok) return;
            const { version } = await result.json();
            if (!/^[a-f0-9]{64}$/.test(version) || version === root.dataset.ewcPhoneVersion) return;

            const response = await fetch(location.pathname + location.search, request);
            if (!response.ok || !response.headers.get('Content-Type')?.includes('text/html')) return;
            const nextPage = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextVersion = nextPage.documentElement.dataset.ewcPhoneVersion;
            if (!/^[a-f0-9]{64}$/.test(nextVersion) || nextVersion === root.dataset.ewcPhoneVersion) return;

            for (const selector of selectors) {
                const current = document.querySelectorAll(selector);
                const next = nextPage.querySelectorAll(selector);
                if (current.length !== next.length) continue;
                current.forEach((fragment, index) => {
                    if (fragment.innerHTML !== next[index].innerHTML) {
                        fragment.replaceChildren(...next[index].childNodes);
                    }
                });
            }
            root.dataset.ewcPhoneVersion = nextVersion;
        } catch {
            // A temporary connection failure leaves the current phone links visible.
        } finally {
            window.clearTimeout(timeout);
            checking = false;
        }
    }

    window.setInterval(updatePhones, 10000);
    document.addEventListener('visibilitychange', updatePhones);
    window.addEventListener('pageshow', updatePhones);
})();
