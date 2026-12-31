// Fingerprint collector: an async function expression, evaluated the same way in the real browser
// (CDP Runtime.evaluate) and in the WebDriver browser (W3C execute/async). It must return plain JSON.
// Keep values deterministic: anything that changes between two runs of the same browser creates noise.
async () => {
    const safe = async (fn) => {
        try {
            return await fn();
        } catch (e) {
            return { __error: String((e && e.message) || e) };
        }
    };
    const withTimeout = (promise, ms, fallback) =>
        Promise.race([promise, new Promise((resolve) => setTimeout(() => resolve(fallback), ms))]);

    // FNV-1a, works without a secure context (crypto.subtle needs one)
    const hash = (str) => {
        let h = 0x811c9dc5;
        for (let i = 0; i < str.length; i++) {
            h ^= str.charCodeAt(i);
            h = Math.imul(h, 0x01000193);
        }
        return (h >>> 0).toString(16).padStart(8, '0');
    };

    const isNative = (fn) => typeof fn === 'function' && /\{\s*\[native code\]\s*\}\s*$/.test(Function.prototype.toString.call(fn));
    const getter = (proto, prop) => {
        const d = proto && Object.getOwnPropertyDescriptor(proto, prop);
        return d && (d.get || d.value);
    };

    const n = navigator;
    const r = {};

    r.navigator = await safe(() => ({
        userAgent: n.userAgent,
        appVersion: n.appVersion,
        appName: n.appName,
        appCodeName: n.appCodeName,
        platform: n.platform,
        vendor: n.vendor,
        vendorSub: n.vendorSub,
        product: n.product,
        productSub: n.productSub,
        language: n.language,
        languages: [...n.languages],
        hardwareConcurrency: n.hardwareConcurrency,
        deviceMemory: n.deviceMemory ?? null,
        maxTouchPoints: n.maxTouchPoints,
        webdriver: n.webdriver,
        pdfViewerEnabled: n.pdfViewerEnabled,
        cookieEnabled: n.cookieEnabled,
        doNotTrack: n.doNotTrack,
        globalPrivacyControl: n.globalPrivacyControl ?? null,
        onLine: n.onLine,
        plugins: [...n.plugins].map((p) => `${p.name}|${p.filename}|${p.description}|${[...p].map((m) => m.type).join(',')}`),
        mimeTypes: [...n.mimeTypes].map((m) => m.type),
        connection: n.connection
            ? { effectiveType: n.connection.effectiveType, saveData: n.connection.saveData, type: n.connection.type ?? null }
            : null,
        prototypeKeys: Object.getOwnPropertyNames(Navigator.prototype).sort(),
        ownKeys: Object.getOwnPropertyNames(n).sort(),
    }));

    r.userAgentData = await safe(async () => {
        if (!n.userAgentData) return null;
        const he = await n.userAgentData.getHighEntropyValues([
            'architecture', 'bitness', 'formFactors', 'fullVersionList', 'model', 'platformVersion', 'uaFullVersion', 'wow64',
        ]);
        return {
            brands: n.userAgentData.brands.map((b) => ({ brand: b.brand, version: b.version })),
            mobile: n.userAgentData.mobile,
            platform: n.userAgentData.platform,
            architecture: he.architecture,
            bitness: he.bitness,
            formFactors: he.formFactors ?? [],
            fullVersionList: (he.fullVersionList || []).map((b) => ({ brand: b.brand, version: b.version })),
            model: he.model,
            platformVersion: he.platformVersion,
            uaFullVersion: he.uaFullVersion,
            wow64: he.wow64,
        };
    });

    r.screen = await safe(() => ({
        width: screen.width,
        height: screen.height,
        availWidth: screen.availWidth,
        availHeight: screen.availHeight,
        availLeft: screen.availLeft,
        availTop: screen.availTop,
        colorDepth: screen.colorDepth,
        pixelDepth: screen.pixelDepth,
        orientation: screen.orientation ? screen.orientation.type : null,
        isExtended: screen.isExtended ?? null,
    }));

    r.window = await safe(() => ({
        outerWidth: window.outerWidth,
        outerHeight: window.outerHeight,
        innerWidth: window.innerWidth,
        innerHeight: window.innerHeight,
        devicePixelRatio: window.devicePixelRatio,
        isSecureContext: window.isSecureContext,
        crossOriginIsolated: window.crossOriginIsolated,
        toolbarVisible: window.toolbar.visible,
        menubarVisible: window.menubar.visible,
        locationbarVisible: window.locationbar.visible,
        personalbarVisible: window.personalbar.visible,
        statusbarVisible: window.statusbar.visible,
        scrollbarsVisible: window.scrollbars.visible,
        hasFocus: document.hasFocus(),
        visibilityState: document.visibilityState,
        historyLength: history.length,
    }));

    r.intl = await safe(() => {
        const ro = Intl.DateTimeFormat().resolvedOptions();
        return {
            timeZone: ro.timeZone,
            locale: ro.locale,
            calendar: ro.calendar,
            numberingSystem: ro.numberingSystem,
            hourCycle: new Intl.DateTimeFormat(undefined, { hour: 'numeric' }).resolvedOptions().hourCycle ?? null,
            offsetWinter: new Date(2026, 0, 15).getTimezoneOffset(),
            offsetSummer: new Date(2026, 6, 15).getTimezoneOffset(),
            dateString: new Date(Date.UTC(2026, 0, 15, 12)).toString(),
            numberFormat: (1234567.891).toLocaleString(),
            dateFormat: new Date(Date.UTC(2026, 0, 15, 12)).toLocaleString(),
            collator: new Intl.Collator().resolvedOptions().locale,
            listFormat: new Intl.ListFormat().format(['a', 'b', 'c']),
        };
    });

    const webgl = (type) => {
        const canvas = document.createElement('canvas');
        const gl = canvas.getContext(type);
        if (!gl) return null;
        const dbg = gl.getExtension('WEBGL_debug_renderer_info');
        const p = (name) => {
            const v = gl.getParameter(gl[name]);
            return v && typeof v === 'object' && 'length' in v ? [...v] : v;
        };
        return {
            vendor: gl.getParameter(gl.VENDOR),
            renderer: gl.getParameter(gl.RENDERER),
            unmaskedVendor: dbg ? gl.getParameter(dbg.UNMASKED_VENDOR_WEBGL) : null,
            unmaskedRenderer: dbg ? gl.getParameter(dbg.UNMASKED_RENDERER_WEBGL) : null,
            version: gl.getParameter(gl.VERSION),
            shadingLanguageVersion: gl.getParameter(gl.SHADING_LANGUAGE_VERSION),
            params: {
                MAX_TEXTURE_SIZE: p('MAX_TEXTURE_SIZE'),
                MAX_RENDERBUFFER_SIZE: p('MAX_RENDERBUFFER_SIZE'),
                MAX_VIEWPORT_DIMS: p('MAX_VIEWPORT_DIMS'),
                MAX_VERTEX_ATTRIBS: p('MAX_VERTEX_ATTRIBS'),
                MAX_VERTEX_UNIFORM_VECTORS: p('MAX_VERTEX_UNIFORM_VECTORS'),
                MAX_FRAGMENT_UNIFORM_VECTORS: p('MAX_FRAGMENT_UNIFORM_VECTORS'),
                MAX_VARYING_VECTORS: p('MAX_VARYING_VECTORS'),
                MAX_TEXTURE_IMAGE_UNITS: p('MAX_TEXTURE_IMAGE_UNITS'),
                MAX_VERTEX_TEXTURE_IMAGE_UNITS: p('MAX_VERTEX_TEXTURE_IMAGE_UNITS'),
                MAX_COMBINED_TEXTURE_IMAGE_UNITS: p('MAX_COMBINED_TEXTURE_IMAGE_UNITS'),
                MAX_CUBE_MAP_TEXTURE_SIZE: p('MAX_CUBE_MAP_TEXTURE_SIZE'),
                ALIASED_LINE_WIDTH_RANGE: p('ALIASED_LINE_WIDTH_RANGE'),
                ALIASED_POINT_SIZE_RANGE: p('ALIASED_POINT_SIZE_RANGE'),
            },
            extensions: (gl.getSupportedExtensions() || []).slice().sort(),
        };
    };
    r.webgl = await safe(() => webgl('webgl'));
    r.webgl2 = await safe(() => webgl('webgl2'));

    r.webgpu = await safe(async () => {
        if (!n.gpu) return null;
        const adapter = await withTimeout(n.gpu.requestAdapter(), 2000, null);
        if (!adapter) return { adapter: null };
        const info = adapter.info || {};
        return { vendor: info.vendor ?? null, architecture: info.architecture ?? null, features: [...adapter.features].sort() };
    });

    r.canvas = await safe(() => {
        const c = document.createElement('canvas');
        c.width = 280;
        c.height = 60;
        const ctx = c.getContext('2d');
        ctx.textBaseline = 'top';
        ctx.font = "16px 'Arial'";
        ctx.fillStyle = '#f60';
        ctx.fillRect(100, 1, 62, 20);
        ctx.fillStyle = '#069';
        ctx.fillText('Silent fingerprint, 😃 ∑ ж', 2, 15);
        ctx.fillStyle = 'rgba(102, 204, 0, 0.7)';
        ctx.arc(200, 30, 20, 0, Math.PI * 2);
        ctx.fill();
        return { hash: hash(c.toDataURL()) };
    });

    r.audio = await safe(async () => {
        const ctx = new OfflineAudioContext(1, 5000, 44100);
        const osc = ctx.createOscillator();
        osc.type = 'triangle';
        osc.frequency.value = 10000;
        const comp = ctx.createDynamicsCompressor();
        osc.connect(comp);
        comp.connect(ctx.destination);
        osc.start(0);
        const buffer = await ctx.startRendering();
        const data = buffer.getChannelData(0);
        let sum = 0;
        for (let i = 4500; i < 5000; i++) sum += Math.abs(data[i]);
        const live = new AudioContext();
        const result = {
            hash: sum.toFixed(10),
            sampleRate: live.sampleRate,
            maxChannelCount: live.destination.maxChannelCount,
            baseLatency: live.baseLatency,
        };
        await live.close();
        return result;
    });

    r.fonts = await safe(() => {
        const candidates = [
            'Arial', 'Arial Black', 'Arial Narrow', 'Bitstream Vera Sans', 'Bookman Old Style', 'Calibri', 'Cambria', 'Cantarell',
            'Comic Sans MS', 'Consolas', 'Courier', 'Courier New', 'DejaVu Sans', 'DejaVu Sans Mono', 'DejaVu Serif', 'Droid Sans',
            'FreeMono', 'FreeSans', 'FreeSerif', 'Garamond', 'Georgia', 'Helvetica', 'Impact', 'Liberation Mono', 'Liberation Sans',
            'Liberation Serif', 'Lucida Console', 'Lucida Grande', 'Microsoft Sans Serif', 'Monaco', 'Noto Color Emoji', 'Noto Mono',
            'Noto Sans', 'Noto Serif', 'Open Sans', 'Palatino', 'Roboto', 'Segoe UI', 'Tahoma', 'Times', 'Times New Roman',
            'Trebuchet MS', 'Ubuntu', 'Ubuntu Mono', 'Verdana', 'Wingdings', 'Noto Sans CJK JP', 'Source Code Pro', 'Fira Sans', 'Inter',
        ];
        const ctx = document.createElement('canvas').getContext('2d');
        const text = 'mmmmmmmmmmlli1WWWwwQq@#';
        const width = (font) => {
            ctx.font = `72px ${font}`;
            return ctx.measureText(text).width;
        };
        const bases = ['monospace', 'serif', 'sans-serif'];
        const baseWidths = bases.map(width);
        return candidates.filter((f) => bases.some((b, i) => width(`'${f}', ${b}`) !== baseWidths[i]));
    });

    r.media = await safe(async () => {
        const v = document.createElement('video');
        const a = document.createElement('audio');
        const videoTypes = [
            'video/mp4; codecs="avc1.42E01E"', 'video/mp4; codecs="hev1.1.6.L93.B0"', 'video/webm; codecs="vp8"',
            'video/webm; codecs="vp9"', 'video/webm; codecs="av01.0.05M.08"', 'video/ogg; codecs="theora"',
        ];
        const audioTypes = ['audio/mpeg', 'audio/mp4; codecs="mp4a.40.2"', 'audio/ogg; codecs="vorbis"', 'audio/ogg; codecs="opus"', 'audio/wav', 'audio/flac'];
        const devices = n.mediaDevices ? await n.mediaDevices.enumerateDevices() : [];
        const voices = await withTimeout(
            new Promise((resolve) => {
                const list = speechSynthesis.getVoices();
                if (list.length) return resolve(list);
                speechSynthesis.onvoiceschanged = () => resolve(speechSynthesis.getVoices());
            }),
            1500,
            [],
        );
        return {
            video: Object.fromEntries(videoTypes.map((t) => [t, v.canPlayType(t)])),
            audio: Object.fromEntries(audioTypes.map((t) => [t, a.canPlayType(t)])),
            mediaSource: window.MediaSource ? Object.fromEntries(videoTypes.map((t) => [t, MediaSource.isTypeSupported(t)])) : null,
            devices: devices.map((d) => d.kind).sort(),
            voices: voices.map((x) => `${x.name}|${x.lang}|${x.localService}`).sort(),
        };
    });

    r.permissions = await safe(async () => {
        const names = [
            'geolocation', 'notifications', 'camera', 'microphone', 'clipboard-read', 'clipboard-write', 'persistent-storage',
            'midi', 'background-sync', 'accelerometer', 'gyroscope', 'magnetometer', 'screen-wake-lock', 'idle-detection',
        ];
        const out = { notificationPermission: window.Notification ? Notification.permission : null };
        for (const name of names) {
            out[name] = await n.permissions.query({ name }).then((s) => s.state, (e) => `error:${e.name}`);
        }
        return out;
    });

    r.css = await safe(() => {
        const queries = {
            'prefers-color-scheme': ['light', 'dark'],
            'prefers-reduced-motion': ['no-preference', 'reduce'],
            'prefers-contrast': ['no-preference', 'more', 'less', 'custom'],
            'prefers-reduced-transparency': ['no-preference', 'reduce'],
            'forced-colors': ['none', 'active'],
            'inverted-colors': ['none', 'inverted'],
            pointer: ['none', 'coarse', 'fine'],
            'any-pointer': ['none', 'coarse', 'fine'],
            hover: ['none', 'hover'],
            'any-hover': ['none', 'hover'],
            'color-gamut': ['srgb', 'p3', 'rec2020'],
            'dynamic-range': ['standard', 'high'],
            'display-mode': ['browser', 'fullscreen', 'standalone', 'minimal-ui'],
        };
        const out = {};
        for (const [feature, values] of Object.entries(queries)) {
            out[feature] = values.filter((v) => matchMedia(`(${feature}: ${v})`).matches);
        }
        return out;
    });

    r.chrome = await safe(() => ({
        type: typeof window.chrome,
        keys: window.chrome ? Object.keys(window.chrome).sort() : [],
        app: window.chrome && window.chrome.app ? Object.keys(window.chrome.app).sort() : null,
        runtime: window.chrome ? typeof window.chrome.runtime : null,
        csi: window.chrome ? typeof window.chrome.csi : null,
        loadTimes: window.chrome ? typeof window.chrome.loadTimes : null,
    }));

    r.automation = await safe(() => {
        const marker = /cdc_|\$cdc|webdriver|selenium|driver-evaluate|domAutomation|__driver|__fxdriver|callPhantom|_phantom|__nightmare|puppeteer|playwright/i;
        return {
            windowKeys: Object.getOwnPropertyNames(window).filter((k) => marker.test(k)).sort(),
            documentKeys: Object.getOwnPropertyNames(document).filter((k) => marker.test(k)).sort(),
            htmlAttributes: [...document.documentElement.attributes].map((a) => a.name).filter((k) => marker.test(k)).sort(),
        };
    });

    r.globals = await safe(() => Object.getOwnPropertyNames(window).filter((k) => !/^\d+$/.test(k)).sort());

    r.storage = await safe(async () => ({
        localStorage: (() => {
            try {
                return !!window.localStorage;
            } catch (e) {
                return false;
            }
        })(),
        indexedDB: !!window.indexedDB,
        persisted: n.storage && n.storage.persisted ? await n.storage.persisted() : null,
    }));

    // Overridden getters/functions stop being native code; this shows how detectable a sync is
    r.native = await safe(() => ({
        'navigator.webdriver': isNative(getter(Navigator.prototype, 'webdriver')),
        'navigator.userAgent': isNative(getter(Navigator.prototype, 'userAgent')),
        'navigator.platform': isNative(getter(Navigator.prototype, 'platform')),
        'navigator.languages': isNative(getter(Navigator.prototype, 'languages')),
        'navigator.hardwareConcurrency': isNative(getter(Navigator.prototype, 'hardwareConcurrency')),
        'navigator.deviceMemory': isNative(getter(Navigator.prototype, 'deviceMemory')),
        'navigator.plugins': isNative(getter(Navigator.prototype, 'plugins')),
        'screen.width': isNative(getter(Screen.prototype, 'width')),
        'screen.availHeight': isNative(getter(Screen.prototype, 'availHeight')),
        'WebGLRenderingContext.getParameter': isNative(WebGLRenderingContext.prototype.getParameter),
        'WebGL2RenderingContext.getParameter': window.WebGL2RenderingContext ? isNative(WebGL2RenderingContext.prototype.getParameter) : null,
        'Function.prototype.toString': isNative(Function.prototype.toString),
    }));

    r.misc = await safe(() => ({
        errorStackLine: (new Error('x').stack || '').split('\n')[0],
        evalLength: eval.toString().length,
        mathTan: Math.tan(-1e300),
        mathSinh: Math.sinh(1),
    }));

    return r;
}
