// Injected with Page.addScriptToEvaluateOnNewDocument: runs in every document before page scripts.
// Only values with no native switch / CDP emulation are overridden here.
(() => {
    const cfg = {{ config|json }};

    // Overridden functions must still print as native code
    const nativeToString = Function.prototype.toString;
    const masks = new WeakMap();
    const toString = {
        toString() {
            return masks.has(this) ? masks.get(this) : nativeToString.call(this);
        },
    }.toString;
    masks.set(toString, nativeToString.call(nativeToString));
    Object.defineProperty(Function.prototype, 'toString', { value: toString, writable: true, configurable: true, enumerable: false });
    const mask = (fn, name) => {
        masks.set(fn, `function ${name}() { [native code] }`);
        return fn;
    };

    const overrideGetter = (proto, prop, value) => {
        const desc = Object.getOwnPropertyDescriptor(proto, prop);
        if (!desc || !desc.get) return;
        const get = Object.getOwnPropertyDescriptor({ get [prop]() { return value; } }, prop).get;
        Object.defineProperty(proto, prop, { ...desc, get: mask(get, `get ${prop}`) });
    };

    for (const [prop, value] of Object.entries(cfg.navigator || {})) {
        overrideGetter(Navigator.prototype, prop, value);
    }
    for (const [prop, value] of Object.entries(cfg.screen || {})) {
        overrideGetter(Screen.prototype, prop, value);
    }

    const decode = (v) => (v && typeof v === 'object' && v.type ? new globalThis[v.type](v.value) : v);
    const patchWebGL = (ctor, values) => {
        if (!ctor || !values || !Object.keys(values).length) return;
        const original = ctor.prototype.getParameter;
        const getParameter = {
            getParameter(pname) {
                if (Object.prototype.hasOwnProperty.call(values, pname)) {
                    return decode(values[pname]);
                }
                return original.apply(this, arguments);
            },
        }.getParameter;
        Object.defineProperty(ctor.prototype, 'getParameter', {
            ...Object.getOwnPropertyDescriptor(ctor.prototype, 'getParameter'),
            value: mask(getParameter, 'getParameter'),
        });
    };
    patchWebGL(globalThis.WebGLRenderingContext, cfg.webgl);
    patchWebGL(globalThis.WebGL2RenderingContext, cfg.webgl2);
})();
