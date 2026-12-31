<?php declare(strict_types=1);

namespace Modules\ActionReplay;

use Silent\Core\Cdp\CdpClosedException;
use Silent\Core\Cdp\CdpConnection;
use Silent\Core\Cdp\CdpException;
use Silent\Core\Cdp\CdpSession;
use Silent\Core\Command\CDP\Page\PageAddScriptToEvaluateOnNewDocument;
use Silent\Core\Command\CDP\Page\PageEnableCDP;
use Silent\Core\Command\CDP\Page\PageNavigateCDP;
use Silent\Core\Command\CDP\Runtime\RuntimeAddBindingCDP;
use Silent\Core\Command\CDP\Runtime\RuntimeEnableCDP;
use Silent\Core\Command\CDP\Runtime\RuntimeRunIfWaitingForDebuggerCDP;
use Silent\Core\Command\CDP\Target\TargetSetAutoAttachCDP;
use Silent\Core\Command\W3C\Navigation\GetCurrentUrlCommand;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * Records what a person does in the current window of a WebDriver session.
 *
 * On the DevTools session of the tab ($webdriver->devtools()) it
 *   - adds the binding the recorder script reports to (Runtime.addBinding)
 *   - injects resources/recorder.js into every document, before the page scripts
 *   - auto-attaches to out-of-process iframes and injects the script there too
 *   - records top-level navigations (Page.frameNavigated, Page.navigatedWithinDocument)
 * and detaches when done, which removes all of it from the tab. Nothing is sent to the page.
 */
final class Recorder
{
    public const BINDING = '__silentActionReplay_record';

    private CdpSession $tab;
    private string $script;
    /** @var list<array<string, mixed>> */
    private array $events = [];
    /** @var array<string, true> sessions of the tab and of its iframes */
    private array $ours = [];
    private bool $closed = false;

    /**
     * @param \Closure(): bool|null $shouldStop polled a few times a second
     * @param \Closure(Recording): void|null $progress called about twice a second with the events so far
     */
    public function record(
        WebDriverInterface $webdriver,
        string $name,
        ?string $url = null,
        ?\Closure $shouldStop = null,
        ?\Closure $progress = null,
        ?float $maxSeconds = null,
    ): Recording {
        $this->script = str_replace('__BINDING__', self::BINDING, (string) file_get_contents(dirname(__DIR__) . '/resources/recorder.js'));
        $this->events = [];
        $this->closed = false;

        $startUrl = $url ?? (string) $webdriver->executeW3C(new GetCurrentUrlCommand());
        $this->tab = $webdriver->devtools();
        $this->ours = [$this->tab->sessionId => true];
        $connection = $this->tab->connection();
        $listeners = $this->listen($connection);

        try {
            $this->setUp($this->tab, true);

            $start = microtime(true) * 1000;
            if ($url !== null) {
                // through CDP, without waiting: a W3C navigation would block this loop while new
                // frames wait for Runtime.runIfWaitingForDebugger, and the page would never load
                $this->tab->send(new PageNavigateCDP($url));
            }

            $lastProgress = 0.0;
            while (!$this->closed) {
                try {
                    $connection->poll(0.1);
                } catch (CdpClosedException) {
                    $this->closed = true; // the session or the browser went away
                    break;
                }

                $now = microtime(true) * 1000;
                if ($progress !== null && $now - $lastProgress > 500) {
                    $lastProgress = $now;
                    $progress($this->build($name, $start, $startUrl, $webdriver));
                }
                if (($shouldStop !== null && $shouldStop()) || ($maxSeconds !== null && $now - $start >= $maxSeconds * 1000)) {
                    break;
                }
            }

            if (!$this->closed) {
                $connection->listen(0.2); // events still in flight
            }

            return $this->build($name, $start, $startUrl, $webdriver);
        } finally {
            foreach ($listeners as $listener) {
                $connection->off($listener);
            }
            if (!$this->closed) {
                $this->tab->detach();
            }
        }
    }

    /** @return list<int> listener ids */
    private function listen(CdpConnection $connection): array
    {
        return [
            $this->tab->on('Runtime.bindingCalled', function (array $params): void {
                if (($params['name'] ?? '') !== self::BINDING) {
                    return;
                }
                foreach ((array) json_decode((string) $params['payload'], true) as $event) {
                    if (is_array($event) && isset($event['t'], $event['type'])) {
                        $this->events[] = $event;
                    }
                }
            }),

            // from the tab and from its iframes (nested out-of-process frames)
            $connection->on('Target.attachedToTarget', function (array $params, ?string $parent) use ($connection): void {
                if ($parent === null || !isset($this->ours[$parent])) {
                    return;
                }
                $child = $connection->session((string) $params['sessionId'], $params['targetInfo']['targetId'] ?? null);
                if (($params['targetInfo']['type'] ?? '') === 'iframe') {
                    $this->ours[$child->sessionId] = true;
                    try {
                        $this->setUp($child, false);
                    } catch (CdpException) {
                        // the frame went away meanwhile
                    }
                }
                // frames and workers wait for the debugger (waitForDebuggerOnStart): let them go
                $child->send(new RuntimeRunIfWaitingForDebuggerCDP());
            }),

            $this->tab->on('Page.frameNavigated', function (array $params): void {
                if (!isset($params['frame']['parentId'])) {
                    $this->events[] = ['t' => microtime(true) * 1000, 'type' => 'navigate', 'url' => $params['frame']['url'] . ($params['frame']['urlFragment'] ?? ''), 'sameDocument' => false];
                }
            }),

            $this->tab->on('Page.navigatedWithinDocument', function (array $params): void {
                if (($params['frameId'] ?? null) === $this->tab->targetId) {
                    $this->events[] = ['t' => microtime(true) * 1000, 'type' => 'navigate', 'url' => $params['url'], 'sameDocument' => true];
                }
            }),

            $connection->on('Target.detachedFromTarget', function (array $params): void {
                if (($params['sessionId'] ?? null) === $this->tab->sessionId) {
                    $this->closed = true; // the tab was closed
                }
            }),
        ];
    }

    private function setUp(CdpSession $target, bool $top): void
    {
        if ($top) {
            // without Runtime.enable the binding is missing from the documents loaded later
            // (anti-bot scripts can notice an enabled Runtime domain: record on pages that tolerate it)
            $target->call(new RuntimeEnableCDP());
            $target->call(new RuntimeAddBindingCDP(self::BINDING));
        }
        // scripts for new documents need the Page domain, in iframe targets too
        $target->call(new PageEnableCDP());
        $target->call(new PageAddScriptToEvaluateOnNewDocument($this->script, runImmediately: true));
        // out-of-process iframes are targets of their own: attach to them as they appear
        $target->call(new TargetSetAutoAttachCDP(autoAttach: true, waitForDebuggerOnStart: true));
    }

    private function build(string $name, float $start, string $startUrl, WebDriverInterface $webdriver): Recording
    {
        $events = $this->events;
        usort($events, static fn (array $a, array $b): int => $a['t'] <=> $b['t']);

        $viewport = null;
        $out = [];
        $input = false;
        foreach ($events as $event) {
            $event['t'] = round(max(0.0, $event['t'] - $start), 2);
            if ($event['type'] === 'viewport' && ($event['outerWidth'] ?? 0) > 0) {
                $viewport ??= array_diff_key($event, ['t' => 1, 'type' => 1]);
            }
            // opening the start URL is not a step of the recording
            if ($event['type'] === 'navigate' && !$input && $event['url'] === $startUrl) {
                continue;
            }
            $input = $input || in_array($event['type'], ['move', 'down', 'up', 'wheel', 'keydown', 'keyup', 'text'], true);
            $out[] = $event;
        }

        return new Recording($name, $out, [
            'url' => $startUrl,
            'recordedAt' => date(DATE_ATOM, (int) ($start / 1000)),
            'browser' => $webdriver->getSession()->capabilities->browserVersion,
            'viewport' => $viewport,
        ]);
    }
}
