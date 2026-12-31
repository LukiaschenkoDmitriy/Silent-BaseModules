// ActionReplay recorder. Injected into every frame with Page.addScriptToEvaluateOnNewDocument,
// before the scripts of the page. It records trusted input only and never changes the page.
//
//   top frame     sends batches of events to the CDP binding __BINDING__ (Runtime.bindingCalled)
//   child frames  post them to the parent, which shifts the coordinates by the iframe position;
//                 this also works for cross-origin (out-of-process) frames
//
// Times are performance.timeOrigin + event.timeStamp: epoch milliseconds with sub-millisecond
// precision, the same clock in every frame and every page of the recording.
(() => {
    const BINDING = '__BINDING__';
    const MARK = '__silentActionReplay';
    if (window[MARK]) return;
    Object.defineProperty(window, MARK, { value: true });

    const isTop = window === window.top;
    const now = (timeStamp) => performance.timeOrigin + timeStamp;
    const round = (v) => Math.round(v * 100) / 100;
    const options = { capture: true, passive: true };

    function send(events) {
        if (events.length === 0) return;
        if (isTop) {
            try { window[BINDING](JSON.stringify(events)); } catch (e) { /* recorder detached */ }
        } else {
            try { window.parent.postMessage({ [MARK]: events }, '*'); } catch (e) { /* detached frame */ }
        }
    }

    // Events of child frames: add the position of the iframe content box and pass them up
    window.addEventListener('message', (event) => {
        const data = event.data;
        if (!data || typeof data !== 'object' || !Array.isArray(data[MARK])) return;
        event.stopImmediatePropagation();

        let dx = 0, dy = 0;
        for (const frame of document.querySelectorAll('iframe, frame')) {
            if (frame.contentWindow !== event.source) continue;
            const rect = frame.getBoundingClientRect();
            const style = getComputedStyle(frame);
            dx = rect.left + frame.clientLeft + parseFloat(style.paddingLeft || '0');
            dy = rect.top + frame.clientTop + parseFloat(style.paddingTop || '0');
            break;
        }
        send(data[MARK].map((e) => ('x' in e
            ? { ...e, x: round(e.x + dx), y: round(e.y + dy), frame: (e.frame || 0) + 1 }
            : { ...e, frame: (e.frame || 0) + 1 })));
    }, true);

    // Buttons: compare the "buttons" bit mask of every pointer event, so chorded buttons
    // (pressed while another one is held) are recorded too
    const BUTTON_BITS = [[1, 0], [4, 1], [2, 2], [8, 3], [16, 4]];
    let buttons = 0;

    function pointer(e, list) {
        if (e.pointerType !== 'mouse') return;
        const out = [];
        for (const p of list) {
            const t = now(p.timeStamp), x = round(p.clientX), y = round(p.clientY);
            for (const [bit, button] of BUTTON_BITS) {
                if ((p.buttons & bit) && !(buttons & bit)) out.push({ t, type: 'down', x, y, button });
                if (!(p.buttons & bit) && (buttons & bit)) out.push({ t, type: 'up', x, y, button });
            }
            buttons = p.buttons;
            if (out.length === 0 || out[out.length - 1].x !== x || out[out.length - 1].y !== y || out[out.length - 1].t !== t) {
                out.push({ t, type: 'move', x, y });
            }
        }
        send(out);
    }

    // getCoalescedEvents: every sample of the mouse, not one per frame
    addEventListener('pointermove', (e) => pointer(e, e.getCoalescedEvents ? (e.getCoalescedEvents().length ? e.getCoalescedEvents() : [e]) : [e]), options);
    addEventListener('pointerdown', (e) => pointer(e, [e]), options);
    addEventListener('pointerup', (e) => pointer(e, [e]), options);

    addEventListener('wheel', (e) => {
        const scale = e.deltaMode === 1 ? 40 : e.deltaMode === 2 ? innerHeight : 1;
        send([{
            t: now(e.timeStamp), type: 'wheel', x: round(e.clientX), y: round(e.clientY),
            dx: round(e.deltaX * scale), dy: round(e.deltaY * scale),
        }]);
    }, options);

    function key(type, e) {
        const event = { t: now(e.timeStamp), type, key: e.key, code: e.code };
        if (e.repeat) event.repeat = true;
        // composing text (IME): the result is recorded as one text event
        if (e.isComposing || e.keyCode === 229 || e.key === 'Process') event.ime = true;
        // Ctrl/Cmd+V: the pasted text is recorded by the paste event, the keys would paste
        // whatever the clipboard of the replaying machine holds
        if ((e.ctrlKey || e.metaKey) && !e.altKey && (e.code === 'KeyV' || e.key === 'v' || e.key === 'V')) event.paste = true;
        send([event]);
    }
    addEventListener('keydown', (e) => key('keydown', e), options);
    addEventListener('keyup', (e) => key('keyup', e), options);

    addEventListener('compositionend', (e) => {
        if (e.data) send([{ t: now(e.timeStamp), type: 'text', text: e.data, source: 'ime' }]);
    }, options);
    addEventListener('paste', (e) => {
        const text = e.clipboardData ? e.clipboardData.getData('text/plain') : '';
        if (text) send([{ t: now(e.timeStamp), type: 'text', text, source: 'paste' }]);
    }, options);

    if (!isTop) return;

    // Top frame only: scroll position (for reference) and the viewport size
    let scrollQueued = false;
    addEventListener('scroll', (e) => {
        if (e.target !== document || scrollQueued) return;
        scrollQueued = true;
        requestAnimationFrame(() => {
            scrollQueued = false;
            send([{ t: now(performance.now()), type: 'scroll', x: round(scrollX), y: round(scrollY) }]);
        });
    }, options);

    const viewport = () => send([{
        t: now(performance.now()), type: 'viewport', width: innerWidth, height: innerHeight,
        outerWidth, outerHeight, dpr: devicePixelRatio,
    }]);
    addEventListener('resize', viewport, options);
    // at document start the outer size is not known yet
    if (document.readyState === 'complete') viewport(); else addEventListener('load', viewport, { once: true });
})();
