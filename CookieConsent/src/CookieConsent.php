<?php declare(strict_types=1);

namespace Modules\CookieConsent;

use Silent\Core\Builder\JsFileBuilder;
use Silent\Core\Cdp\CdpSession;
use Silent\Core\Command\CDP\CdpCall;
use Silent\Core\Module\Module;
use Silent\Core\WebDriver\Events\AfterCreateSessionEvent;
use Silent\Core\WebDriver\WebDriverInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Answers cookie banners by itself: clicks "accept all" (or "reject all") as they appear, in every
 * document of the tab. Known consent platforms by their buttons (OneTrust, Cookiebot, Didomi,
 * Usercentrics, Quantcast, TrustArc, Google, CookieYes, ...), other banners by the text of the button
 * in many languages, only inside something that looks like a banner (fixed, a dialog, cookie/consent).
 *
 *   Setup::modules(): CookieConsent::class
 *                     or CookieConsent::class => ['mode' => 'reject', 'domains' => ['example.com']]
 *
 * Params: CookieConsentParams (bin/silent module:params CookieConsent): mode (accept, reject), selectors,
 * phrases, domains
 *
 * The script runs in an isolated world: it shares the DOM with the page, not its JS, so the page cannot
 * see it. It is registered on the DevTools client of chromedriver, so it lasts for the whole session,
 * also when a later run reuses the session.
 *
 * It covers the tab of the session and its same-site frames. For a tab opened later call apply() after
 * switching to it; for a banner in a cross-site iframe (some TCF platforms) call answerFrames().
 */
class CookieConsent extends Module
{
    private const WORLD = 'silent-consent';

    public static function getDescription(): string
    {
        return 'Clicks "accept all" (or "reject all") on cookie banners as they appear';
    }

    public function listeners(EventDispatcherInterface $dispatcher): void
    {
        $dispatcher->addListener(AfterCreateSessionEvent::class, function (AfterCreateSessionEvent $event): void {
            $this->apply($event->webdriver);
            static::log(sprintf('Answers cookie banners (%s)', $this->config()['mode']));
        });
    }

    /** Registers the script in the current tab: every document it loads from now on, and the current one */
    public function apply(WebDriverInterface $webdriver): void
    {
        $webdriver->executeCDP(new CdpCall('Page.addScriptToEvaluateOnNewDocument', [
            'source' => $this->script(),
            'worldName' => self::WORLD,
            'runImmediately' => true,
        ]));
    }

    /**
     * Answers the banners of the cross-site iframes open now (they run in a process of their own, out
     * of reach of apply()). Returns how many frames it went through. Needs the se:cdp WebSocket.
     */
    public function answerFrames(WebDriverInterface $webdriver): int
    {
        $connection = $webdriver->devtools()->connection();
        $frames = 0;
        foreach ($connection->call('Target.getTargets')['targetInfos'] ?? [] as $target) {
            if (($target['type'] ?? null) !== 'iframe') {
                continue;
            }
            $session = $connection->attach($target['targetId']);
            try {
                $this->evaluate($session);
                $frames++;
            } catch (\Throwable $e) {
                static::log(sprintf('Frame %s: %s', $target['url'] ?? $target['targetId'], $e->getMessage()));
            } finally {
                $session->detach();
            }
        }

        return $frames;
    }

    /** The script with the params of the module */
    public function script(): string
    {
        return JsFileBuilder::build(dirname(__DIR__) . '/resources/consent.js', ['config' => $this->config()]);
    }

    /** @return array{mode: string, selectors: list<string>, phrases: list<string>, domains: list<string>} */
    public function config(): array
    {
        $params = $this->params();
        $list = static fn (array $values): array => array_values(array_filter(array_map('trim', $values), static fn (string $v): bool => $v !== ''));

        return [
            'mode' => $params->mode->value,
            'selectors' => $list($params->selectors),
            'phrases' => $list($params->phrases),
            'domains' => array_map(static fn (string $d): string => strtolower(ltrim($d, '.')), $list($params->domains)),
        ];
    }

    public static function paramsClass(): ?string
    {
        return CookieConsentParams::class;
    }

    public function params(): CookieConsentParams
    {
        $params = parent::params();
        \assert($params instanceof CookieConsentParams);

        return $params;
    }

    /** Runs the script once in the main frame of a target, in an isolated world of its own */
    private function evaluate(CdpSession $session): void
    {
        $frameId = $session->call('Page.getFrameTree')['frameTree']['frame']['id'];
        $context = $session->call('Page.createIsolatedWorld', ['frameId' => $frameId, 'worldName' => self::WORLD]);
        $session->call('Runtime.evaluate', ['expression' => $this->script(), 'contextId' => $context['executionContextId']]);
    }
}
