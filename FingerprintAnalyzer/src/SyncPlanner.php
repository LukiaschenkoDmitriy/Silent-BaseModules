<?php declare(strict_types=1);

namespace Modules\FingerprintAnalyzer;

/**
 * Turns the real-vs-WebDriver diff into a sync config for the FingerprintSync module:
 *
 *   capabilities.switches         Chrome switches added before the session starts
 *   capabilities.excludeSwitches  chromedriver default switches to drop
 *   cdp                           CDP calls made right after the session is created
 *   script                        values the injected document script overrides (navigator, screen, WebGL)
 *   manual                        differences that cannot be synced safely, with a hint
 *
 * Native mechanisms (switches, CDP emulation) are preferred over JS overrides, because overridden
 * getters are observable; the script only covers what has no native switch.
 */
final class SyncPlanner
{
    /** chromedriver default switches that change behaviour but are not needed to drive the browser */
    private const EXCLUDABLE_SWITCHES = [
        'enable-automation', 'disable-popup-blocking', 'disable-default-apps', 'disable-client-side-phishing-detection',
        'disable-sync', 'disable-background-networking', 'disable-background-timer-throttling',
        'disable-backgrounding-occluded-windows', 'disable-hang-monitor', 'disable-prompt-on-repost',
        'allow-pre-commit-input', 'no-service-autorun', 'use-mock-keychain', 'disable-features',
    ];

    /** Switches used only by the analysis itself */
    private const ANALYSIS_SWITCHES = ['--unsafely-treat-insecure-origin-as-secure', '--no-default-browser-check', '--no-first-run'];

    private const NAVIGATOR_SCRIPT_PROPS = [
        'deviceMemory', 'maxTouchPoints', 'pdfViewerEnabled', 'doNotTrack', 'vendor', 'vendorSub', 'product', 'productSub',
        'appName', 'appCodeName', 'cookieEnabled', 'globalPrivacyControl',
    ];

    private const SCREEN_SCRIPT_PROPS = ['width', 'height', 'availWidth', 'availHeight', 'availLeft', 'availTop', 'colorDepth', 'pixelDepth'];

    private const EMULATED_MEDIA = ['prefers-color-scheme', 'prefers-reduced-motion', 'prefers-contrast', 'forced-colors', 'prefers-reduced-transparency', 'color-gamut'];

    /** WebGL getParameter() constants */
    private const GL_STRINGS = [
        'vendor' => 7936, 'renderer' => 7937, 'version' => 7938, 'shadingLanguageVersion' => 35724,
        'unmaskedVendor' => 37445, 'unmaskedRenderer' => 37446,
    ];
    private const GL_PARAMS = [
        'MAX_TEXTURE_SIZE' => [3379, null], 'MAX_RENDERBUFFER_SIZE' => [34024, null], 'MAX_VIEWPORT_DIMS' => [3386, 'Int32Array'],
        'MAX_VERTEX_ATTRIBS' => [34921, null], 'MAX_VERTEX_UNIFORM_VECTORS' => [36347, null], 'MAX_FRAGMENT_UNIFORM_VECTORS' => [36349, null],
        'MAX_VARYING_VECTORS' => [36348, null], 'MAX_TEXTURE_IMAGE_UNITS' => [34930, null], 'MAX_VERTEX_TEXTURE_IMAGE_UNITS' => [35660, null],
        'MAX_COMBINED_TEXTURE_IMAGE_UNITS' => [35661, null], 'MAX_CUBE_MAP_TEXTURE_SIZE' => [34076, null],
        'ALIASED_LINE_WIDTH_RANGE' => [33902, 'Float32Array'], 'ALIASED_POINT_SIZE_RANGE' => [33901, 'Float32Array'],
    ];

    /** Differences that depend on how the windows were opened or focused, not on the browser */
    private const IGNORED = ['window.hasFocus', 'window.visibilityState', 'window.innerWidth', 'window.innerHeight'];

    private array $plan;
    /** @var array<string, true> */
    private array $handled;

    /**
     * @param array<string, mixed> $real
     * @param array<string, mixed> $webdriver
     * @param list<array<string, mixed>> $diff
     * @return array<string, mixed>
     */
    public function plan(array $real, array $webdriver, array $diff): array
    {
        $this->plan = [
            'capabilities' => ['switches' => [], 'excludeSwitches' => []],
            'cdp' => [],
            'script' => ['navigator' => [], 'screen' => [], 'webgl' => [], 'webgl2' => []],
            'manual' => [],
        ];
        $this->handled = [];
        $byPath = array_column($diff, null, 'path');

        $this->automation($real, $webdriver, $byPath);
        $this->switches($byPath);
        $this->userAgent($real, $byPath);
        $this->languages($real, $byPath);
        $this->timezone($real, $byPath);
        $this->hardware($real, $byPath);
        $this->navigatorScript($real, $byPath);
        $this->screen($real, $byPath);
        $this->window($real, $byPath);
        $this->media($real, $byPath);
        $this->permissions($real, $byPath);
        $this->webgl($real, $webdriver, $byPath);
        $this->manual($byPath);

        $this->plan['capabilities']['excludeSwitches'] = array_values(array_unique($this->plan['capabilities']['excludeSwitches']));

        return $this->plan;
    }

    private function automation(array $real, array $webdriver, array $d): void
    {
        if (isset($d['navigator.webdriver'])) {
            $this->plan['capabilities']['switches']['--disable-blink-features'] = ['AutomationControlled'];
            $this->plan['capabilities']['excludeSwitches'][] = 'enable-automation';
            $this->handle('navigator.webdriver');
        }

        $markers = array_merge(
            $d['automation.windowKeys']['extra'] ?? [],
            $d['automation.afterScriptExecution']['extra'] ?? [],
        );
        if ($markers !== []) {
            $this->addManual(
                'automation markers',
                'chromedriver injects cdc_* globals into pages it runs scripts in. They can only be removed with a patched chromedriver ' .
                '(the variable prefix is a constant in its binary); avoid executeScript on pages where it matters.',
                array_values(array_unique($markers)),
                ['automation.', 'globals', 'automation.documentKeys', 'automation.htmlAttributes'],
            );
        }
    }

    private function switches(array $d): void
    {
        if (!isset($d['browser.switches'])) {
            return;
        }
        $this->handle('browser.switches');

        $leftover = [];
        foreach ($d['browser.switches']['extra'] as $switch) {
            $name = ltrim(explode('=', $switch, 2)[0], '-');
            if (in_array('--' . $name, self::ANALYSIS_SWITCHES, true)) {
                continue;
            }
            if (in_array($name, self::EXCLUDABLE_SWITCHES, true)) {
                $this->plan['capabilities']['excludeSwitches'][] = $name;
            } else {
                $leftover[] = $switch;
            }
        }

        if ($leftover !== []) {
            $this->addManual(
                'launch switches',
                'Switches that chromedriver or the Selenium image needs (sandbox, profile, logging, debugging port, --test-type which hides ' .
                'warning infobars). Most are not visible to pages.',
                $leftover,
            );
        }
    }

    private function userAgent(array $real, array $d): void
    {
        $paths = ['navigator.userAgent', 'navigator.appVersion', 'navigator.platform', 'userAgentData.'];
        if (!$this->anyDiff($d, $paths) || empty($real['userAgentData']) || isset($real['userAgentData']['__error'])) {
            return;
        }

        $ua = $real['userAgentData'];
        $this->plan['cdp'][] = [
            'method' => 'Emulation.setUserAgentOverride',
            'params' => [
                'userAgent' => $real['navigator']['userAgent'],
                'acceptLanguage' => $this->acceptLanguage($real['navigator']['languages']),
                'platform' => $real['navigator']['platform'],
                'userAgentMetadata' => [
                    'brands' => $ua['brands'],
                    'fullVersionList' => $ua['fullVersionList'],
                    'fullVersion' => $ua['uaFullVersion'],
                    'platform' => $ua['platform'],
                    'platformVersion' => $ua['platformVersion'],
                    'architecture' => $ua['architecture'],
                    'model' => $ua['model'],
                    'mobile' => $ua['mobile'],
                    'bitness' => $ua['bitness'],
                    'wow64' => $ua['wow64'],
                    'formFactors' => $ua['formFactors'],
                ],
            ],
        ];
        $this->handle(...$paths);

        if (isset($d['browser.product'])) {
            $this->addManual(
                'browser version',
                sprintf(
                    'User agent is spoofed to %s, but the engine is still %s: APIs added in between can reveal it. ' .
                    'Use a selenium/node-chrome image with the same version when one is available.',
                    $d['browser.product']['real'],
                    $d['browser.product']['webdriver'],
                ),
                [$d['browser.product']['real'], $d['browser.product']['webdriver']],
                ['browser.product', 'misc.'],
            );
        }
    }

    private function languages(array $real, array $d): void
    {
        if ($this->anyDiff($d, ['navigator.language', 'navigator.languages'])) {
            $this->plan['capabilities']['switches']['--lang'] = [$real['navigator']['language']];
            $this->plan['capabilities']['switches']['--accept-lang'] = $real['navigator']['languages'];
            $this->handle('navigator.language', 'navigator.languages');
        }

        $intl = ['intl.locale', 'intl.collator', 'intl.listFormat', 'intl.hourCycle', 'intl.numberFormat', 'intl.dateFormat'];
        if ($this->anyDiff($d, $intl)) {
            $this->plan['cdp'][] = ['method' => 'Emulation.setLocaleOverride', 'params' => ['locale' => $real['intl']['locale']]];
            $this->handle(...$intl);
        }
    }

    private function timezone(array $real, array $d): void
    {
        if (isset($d['intl.timeZone'])) {
            $this->plan['cdp'][] = ['method' => 'Emulation.setTimezoneOverride', 'params' => ['timezoneId' => $real['intl']['timeZone']]];
            $this->handle('intl.timeZone', 'intl.offsetWinter', 'intl.offsetSummer', 'intl.dateString', 'intl.dateFormat');
        }
    }

    private function hardware(array $real, array $d): void
    {
        if (isset($d['navigator.hardwareConcurrency'])) {
            $this->plan['cdp'][] = [
                'method' => 'Emulation.setHardwareConcurrencyOverride',
                'params' => ['hardwareConcurrency' => $real['navigator']['hardwareConcurrency']],
            ];
            $this->handle('navigator.hardwareConcurrency');
        }
    }

    private function navigatorScript(array $real, array $d): void
    {
        foreach (self::NAVIGATOR_SCRIPT_PROPS as $prop) {
            if (isset($d['navigator.' . $prop])) {
                $this->plan['script']['navigator'][$prop] = $real['navigator'][$prop];
                $this->handle('navigator.' . $prop);
            }
        }
    }

    private function screen(array $real, array $d): void
    {
        foreach (self::SCREEN_SCRIPT_PROPS as $prop) {
            if (isset($d['screen.' . $prop])) {
                $this->plan['script']['screen'][$prop] = $real['screen'][$prop];
                $this->handle('screen.' . $prop);
            }
        }
    }

    private function window(array $real, array $d): void
    {
        if ($this->anyDiff($d, ['window.outerWidth', 'window.outerHeight'])) {
            $this->plan['capabilities']['switches']['--window-size'] = [$real['window']['outerWidth'], $real['window']['outerHeight']];
            $this->handle('window.outerWidth', 'window.outerHeight');
        }

        if (isset($d['window.devicePixelRatio'])) {
            $this->plan['capabilities']['switches']['--force-device-scale-factor'] = [$real['window']['devicePixelRatio']];
            $this->handle('window.devicePixelRatio');
        }

        $this->handle(...self::IGNORED);

        if (isset($d['window.historyLength'])) {
            $this->addManual(
                'history length',
                'Selenium starts on data:, so the first navigation leaves history.length at 2. Open pages in a new window ' .
                '(window/new + switch) to start from 1.',
                [$d['window.historyLength']['real'], $d['window.historyLength']['webdriver']],
                ['window.historyLength'],
            );
        }
    }

    private function media(array $real, array $d): void
    {
        $features = [];
        foreach (self::EMULATED_MEDIA as $feature) {
            if (isset($d['css.' . $feature]) && ($real['css'][$feature] ?? []) !== []) {
                $features[] = ['name' => $feature, 'value' => $real['css'][$feature][0]];
                $this->handle('css.' . $feature);
            }
        }

        if ($features !== []) {
            $this->plan['cdp'][] = ['method' => 'Emulation.setEmulatedMedia', 'params' => ['features' => $features]];
        }
    }

    private function permissions(array $real, array $d): void
    {
        foreach ($real['permissions'] ?? [] as $name => $state) {
            if ($name === 'notificationPermission' || !isset($d['permissions.' . $name])) {
                continue;
            }
            if (!in_array($state, ['granted', 'denied', 'prompt'], true)) {
                continue;
            }

            $this->plan['cdp'][] = [
                'method' => 'Browser.setPermission',
                'params' => ['permission' => ['name' => $name], 'setting' => $state],
            ];
            $this->handle('permissions.' . $name);
        }
        $this->handle('permissions.notificationPermission');
    }

    private function webgl(array $real, array $webdriver, array $d): void
    {
        foreach (['webgl', 'webgl2'] as $type) {
            $r = $real[$type] ?? null;
            if (!is_array($r) || isset($r['__error'])) {
                continue;
            }

            $w = $webdriver[$type] ?? null;
            if ($w === null) {
                // Chrome refuses software WebGL (SwiftShader) unless allowed; without it there is no WebGL at all
                $this->plan['capabilities']['switches']['--enable-unsafe-swiftshader'] = [];
            }

            $differs = $w === null || $this->anyDiff($d, ["$type.vendor", "$type.renderer", "$type.unmasked", "$type.version", "$type.shadingLanguageVersion", "$type.params."]);
            if (!$differs) {
                continue;
            }

            $values = [];
            foreach (self::GL_STRINGS as $key => $constant) {
                if (isset($r[$key])) {
                    $values[(string) $constant] = $r[$key];
                }
            }
            foreach (self::GL_PARAMS as $key => [$constant, $arrayType]) {
                if (!array_key_exists($key, $r['params'] ?? [])) {
                    continue;
                }
                $value = $r['params'][$key];
                $values[(string) $constant] = $arrayType === null ? $value : ['type' => $arrayType, 'value' => $value];
            }

            $this->plan['script'][$type] = $values;
            $this->handle($type, "$type.vendor", "$type.renderer", "$type.unmaskedVendor", "$type.unmaskedRenderer", "$type.version", "$type.shadingLanguageVersion", "$type.params.");
        }

        $extensions = array_filter(['webgl.extensions', 'webgl2.extensions', 'webgpu'], static fn (string $p): bool => self::hasPrefix($d, $p));
        if ($extensions !== []) {
            $this->addManual(
                'GPU features',
                'Strings and limits of WebGL are overridden, but the set of extensions and WebGPU support come from the real GPU driver. ' .
                'The container renders in software (SwiftShader); full parity needs GPU passthrough to the Selenium node.',
                array_values($extensions),
                ['webgl.extensions', 'webgl2.extensions', 'webgpu'],
            );
        }
    }

    private function manual(array $d): void
    {
        $groups = [
            'fonts' => ['Fonts', 'Install the missing fonts into the Selenium node image (e.g. fonts-freefont-ttf, ttf-mscorefonts-installer).'],
            'canvas.' => ['Canvas rendering', 'The canvas hash depends on GPU, driver and fonts; it is not overridden, faking it is easier to detect than the difference.'],
            'audio.' => ['Audio stack', 'Sample rate and latency come from the audio server in the container (PulseAudio/PipeWire configuration).'],
            'media.devices' => ['Media devices', 'The container has no camera or microphone; the real browser lists your hardware.'],
            'media.voices' => ['Speech voices', 'Google network voices are only shipped with branded Chrome on desktop; the node has none.'],
            'media.' => ['Media codecs', 'Codec support depends on the Chrome build in the image.'],
            'chrome.' => ['window.chrome', 'The chrome object differs between builds; it is not patched.'],
            'storage.' => ['Storage', 'Storage persistence depends on the profile and site engagement.'],
            'misc.' => ['Engine details', 'JS engine output differs between Chrome versions.'],
        ];

        foreach ($groups as $prefix => [$area, $hint]) {
            $paths = array_values(array_filter(array_keys($d), fn (string $p): bool => str_starts_with($p, rtrim($prefix, '.')) && !isset($this->handled[$p])));
            if ($paths === []) {
                continue;
            }
            $details = count($paths) === 1 && isset($d[$paths[0]]['missing'])
                ? ['missing' => $d[$paths[0]]['missing'], 'extra' => $d[$paths[0]]['extra']]
                : $paths;
            $this->addManual($area, $hint, $details, $paths);
        }

        $other = array_values(array_filter(array_keys($d), fn (string $p): bool => !$this->isHandled($p)));
        if ($other !== []) {
            $this->addManual('other', 'Not covered by the sync rules.', $other, $other);
        }
    }

    private function addManual(string $area, string $hint, array $details, array $paths = []): void
    {
        $this->plan['manual'][] = ['area' => $area, 'hint' => $hint, 'details' => $details];
        $this->handle(...$paths);
    }

    private function handle(string ...$paths): void
    {
        foreach ($paths as $path) {
            $this->handled[$path] = true;
        }
    }

    private function isHandled(string $path): bool
    {
        foreach (array_keys($this->handled) as $handled) {
            if ($path === $handled || (str_ends_with($handled, '.') && str_starts_with($path, $handled)) || str_starts_with($path, $handled . '.')) {
                return true;
            }
        }

        return false;
    }

    /** @param string[] $paths exact paths, or prefixes ending with "." */
    private function anyDiff(array $d, array $paths): bool
    {
        foreach ($paths as $path) {
            if (self::hasPrefix($d, $path)) {
                return true;
            }
        }

        return false;
    }

    private static function hasPrefix(array $d, string $path): bool
    {
        foreach (array_keys($d) as $p) {
            if ($p === $path || str_starts_with($p, $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * CDP copies acceptLanguage into navigator.languages as is, so it takes the plain list:
     * Chrome adds the q-values to the Accept-Language header itself.
     *
     * @param string[] $languages
     */
    private function acceptLanguage(array $languages): string
    {
        return implode(',', $languages);
    }
}
