// CookieConsent: answers cookie banners. Injected with Page.addScriptToEvaluateOnNewDocument in an
// isolated world: it shares the DOM with the page, never its JS (the page cannot see these variables).
(() => {
    if (globalThis.__silentCookieConsent) {
        return;
    }
    globalThis.__silentCookieConsent = true;

    const cfg = {{ config|json }};
    const host = location.hostname;
    if (cfg.domains.length > 0 && !cfg.domains.some((d) => host === d || host.endsWith('.' + d))) {
        return;
    }

    const reject = cfg.mode === 'reject';

    // Known consent platforms: [accept, reject] selectors of their buttons
    const PLATFORMS = [
        ['#onetrust-accept-btn-handler', '#onetrust-reject-all-handler, .ot-pc-refuse-all-handler'],                  // OneTrust
        ['#CybotCookiebotDialogBodyLevelButtonLevelOptinAllowAll, #CybotCookiebotDialogBodyButtonAccept',
            '#CybotCookiebotDialogBodyButtonDecline'],                                                               // Cookiebot
        ['#didomi-notice-agree-button', '#didomi-notice-disagree-button, .didomi-continue-without-agreeing'],          // Didomi
        ['[data-testid="uc-accept-all-button"]', '[data-testid="uc-deny-all-button"]'],                              // Usercentrics
        ['.qc-cmp2-summary-buttons button[mode="primary"]', '.qc-cmp2-summary-buttons button[mode="secondary"]'],    // Quantcast
        ['#truste-consent-button', '#truste-consent-required'],                                                      // TrustArc
        ['button#L2AGLb', 'button#W0wltc'],                                                                          // Google
        ['.cky-btn-accept', '.cky-btn-reject'],                                                                      // CookieYes
        ['.cmplz-accept', '.cmplz-deny'],                                                                            // Complianz
        ['.osano-cm-accept-all', '.osano-cm-denyAll'],                                                               // Osano
        ['[data-tid="banner-accept"]', '[data-tid="banner-decline"]'],                                               // Termly
        ['.iubenda-cs-accept-btn', '.iubenda-cs-reject-btn'],                                                        // iubenda
        ['.cm-btn-accept-all, .cm-btn-success', '.cm-btn-decline'],                                                  // Klaro
        ['#axeptio_btn_acceptAll', '#axeptio_btn_dismiss'],                                                          // Axeptio
        ['.cc-allow, .cc-accept-all', '.cc-deny'],                                                                   // Cookie Consent (Osano legacy)
        ['.fc-cta-consent', '.fc-cta-do-not-consent'],                                                               // Google Funding Choices
        ['.sp_choice_type_11', '.sp_choice_type_13'],                                                                // Sourcepoint (in its iframe)
    ];
    const selectors = [...PLATFORMS.map((p) => p[reject ? 1 : 0]), ...cfg.selectors].join(', ');

    const ACCEPT = [
        'accept all', 'accept all cookies', 'allow all', 'allow all cookies', 'accept cookies', 'accept and close',
        'accept & close', 'accept and continue', 'i accept', 'accept', 'agree', 'i agree', 'agree and close',
        'agree & close', 'agree and continue', 'got it', 'ok', 'okay', 'allow', 'allow cookies', 'consent',
        'zaakceptuj wszystko', 'zaakceptuj wszystkie', 'akceptuj wszystkie', 'akceptuj wszystko', 'akceptuję',
        'zaakceptuj', 'akceptuj', 'zgadzam się', 'zgoda', 'przejdź do serwisu', 'zezwól na wszystkie',
        'прийняти все', 'прийняти всі', 'прийняти', 'погоджуюсь', 'погоджуюся', 'дозволити всі', 'зрозуміло',
        'принять все', 'принять', 'согласен', 'согласна', 'разрешить все', 'понятно',
        'alle akzeptieren', 'akzeptieren', 'alle zulassen', 'zustimmen', 'allen zustimmen', 'einverstanden',
        'tout accepter', 'accepter', "j'accepte", 'accepter et fermer', 'accepter tout',
        'aceptar todo', 'aceptar todas', 'aceptar', 'acepto',
        'accetta tutto', 'accetta tutti', 'accetta', 'accetto',
        'alles accepteren', 'accepteren', 'akkoord', 'alle cookies accepteren',
        'aceitar todos', 'aceitar tudo', 'aceitar', 'aceito',
        'přijmout vše', 'přijmout', 'souhlasím', 'prijať všetko', 'súhlasím',
        'acceptă tot', 'accept toate', 'elfogadom', 'összes elfogadása', 'kabul et', 'tümünü kabul et',
    ];
    const REJECT = [
        'reject all', 'reject all cookies', 'decline all', 'deny all', 'refuse all', 'reject', 'decline', 'deny',
        'reject optional cookies', 'only necessary', 'necessary only', 'only essential', 'essential only',
        'use necessary cookies only', 'only necessary cookies', 'continue without accepting', 'do not accept',
        'odrzuć wszystkie', 'odrzuć wszystko', 'odrzuć', 'tylko niezbędne', 'odmawiam',
        'відхилити все', 'відхилити всі', 'відхилити', 'лише необхідні', 'тільки необхідні',
        'отклонить все', 'отклонить', 'только необходимые',
        'alle ablehnen', 'ablehnen', 'nur notwendige', 'nur notwendige cookies',
        'tout refuser', 'refuser', 'continuer sans accepter', 'refuser tout',
        'rechazar todo', 'rechazar todas', 'rechazar',
        'rifiuta tutto', 'rifiuta tutti', 'rifiuta', 'continua senza accettare',
        'alles weigeren', 'weigeren', 'alleen noodzakelijk',
        'rejeitar todos', 'rejeitar tudo', 'rejeitar',
        'odmítnout vše', 'odmítnout', 'odmietnuť všetko',
    ];
    const phrases = new Set([...(reject ? REJECT : ACCEPT), ...cfg.phrases].map((p) => normalize(p)));

    // id/class/aria words of a cookie banner around a button found by its text
    const BANNER = /cookie|consent|gdpr|rodo|privacy|cmp|notice|banner|tracking|zgod|согла|згод/i;
    const MAX_CLICKS = 5;
    const WATCH_MS = 60000;
    // a banner drawn inside a shadow root changes nothing the observer of the document sees
    const POLL_MS = 1000;
    const POLL_FOR_MS = 20000;

    let clicks = 0;
    const clicked = new WeakSet();

    function normalize(text) {
        return String(text).replace(/\s+/g, ' ').trim().toLowerCase().replace(/[.!→›»✓]+$/u, '').trim();
    }

    function visible(el) {
        if (!el.isConnected || el.disabled) {
            return false;
        }
        const rects = el.getClientRects();
        if (rects.length === 0 || rects[0].width < 2 || rects[0].height < 2) {
            return false;
        }
        const style = getComputedStyle(el);

        return style.visibility !== 'hidden' && style.display !== 'none' && Number(style.opacity) > 0.05;
    }

    // up the tree across shadow roots
    function parent(el) {
        return el.parentElement ?? (el.parentNode instanceof ShadowRoot ? el.parentNode.host : null);
    }

    function inBanner(el) {
        for (let node = parent(el), depth = 0; node && node !== document.body && depth < 15; node = parent(node), depth++) {
            const words = [node.id, typeof node.className === 'string' ? node.className : '', node.getAttribute('aria-label') ?? '',
                node.getAttribute('aria-describedby') ?? '', node.tagName].join(' ');
            if (BANNER.test(words)) {
                return true;
            }
            if (node.getAttribute('role') === 'dialog' || node.getAttribute('aria-modal') === 'true' || node.tagName === 'DIALOG') {
                return true;
            }
            const position = getComputedStyle(node).position;
            if (position === 'fixed' || position === 'sticky') {
                return true;
            }
        }
        // a consent platform in a frame of its own (Sourcepoint, Funding Choices, TCF frames)
        return window !== window.top && /consent|cmp|privacy|gdpr|cookie|fundingchoices|sp_message/i.test(location.href);
    }

    // every root to search: the document and the open shadow roots in it
    function roots() {
        const found = [document];
        for (let i = 0; i < found.length; i++) {
            const walker = document.createTreeWalker(found[i], NodeFilter.SHOW_ELEMENT);
            for (let node = walker.currentNode; node; node = walker.nextNode()) {
                if (node.shadowRoot) {
                    found.push(node.shadowRoot);
                }
            }
        }

        return found;
    }

    function byPlatform(root) {
        try {
            return [...root.querySelectorAll(selectors)].find((el) => visible(el) && !clicked.has(el)) ?? null;
        } catch {
            return null; // a bad selector of the params
        }
    }

    function byText(root) {
        const candidates = root.querySelectorAll('button, a, [role="button"], input[type="button"], input[type="submit"]');
        for (const el of candidates) {
            if (clicked.has(el)) {
                continue;
            }
            const text = normalize(el.tagName === 'INPUT' ? el.value : (el.innerText || el.textContent || el.getAttribute('aria-label') || ''));
            if (text.length > 40 || !phrases.has(text) || !visible(el) || !inBanner(el)) {
                continue;
            }
            return el;
        }

        return null;
    }

    function answer() {
        if (clicks >= MAX_CLICKS || !document.documentElement) {
            return;
        }
        const all = roots();
        const target = all.map(byPlatform).find(Boolean) ?? all.map(byText).find(Boolean);
        if (target) {
            clicked.add(target);
            clicks++;
            target.click();
        }
    }

    let timer = null;
    const schedule = () => {
        if (timer === null) {
            timer = setTimeout(() => {
                timer = null;
                answer();
            }, 300);
        }
    };

    const start = () => {
        answer();
        const observer = new MutationObserver(schedule);
        observer.observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'style', 'hidden'] });
        const poll = setInterval(answer, POLL_MS);
        setTimeout(() => clearInterval(poll), POLL_FOR_MS);
        setTimeout(() => observer.disconnect(), WATCH_MS);
    };

    if (document.documentElement) {
        start();
    } else {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    }
})();
