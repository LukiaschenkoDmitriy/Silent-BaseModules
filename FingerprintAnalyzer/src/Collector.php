<?php declare(strict_types=1);

namespace Modules\FingerprintAnalyzer;

use Silent\Core\Command\CDP\Browser\BrowserGetBrowserCommandLineCDP;
use Silent\Core\Command\CDP\Browser\BrowserGetVersionCDP;
use Silent\Core\DTO\CDP\Browser\BrowserVersion;
use Silent\Core\Command\W3C\Document\ExecuteScriptCommand;
use Silent\Core\Command\W3C\Navigation\NavigateToCommand;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * Both browsers open the same collector page, which gathers the fingerprint itself and posts it
 * to the CollectorServer, so neither side is measured through an automation channel.
 */
final class Collector
{
    /** Switches whose values change every run (ports, temp dirs): compared by name only */
    private const VOLATILE_SWITCHES = ['--user-data-dir', '--remote-debugging-port', '--log-file', '--crashpad-handler-pid'];

    public function __construct(private readonly CollectorServer $server) {}

    /** @return array<string, mixed> */
    public function fromWebDriver(WebDriverInterface $webdriver, int $timeoutSec = 60): array
    {
        $webdriver->executeW3C(new NavigateToCommand($this->server->pageUrl('webdriver')));
        $fingerprint = $this->server->waitForResult('webdriver', $timeoutSec);

        // chromedriver injects its cdc_* helpers into a page once a script is executed through it
        $fingerprint['automation']['afterScriptExecution'] = $webdriver->executeW3C(new ExecuteScriptCommand(
            'return Object.getOwnPropertyNames(window).filter((k) => /cdc_|\$cdc/.test(k)).sort();',
        ));

        /** @var BrowserVersion $version */
        $version = $webdriver->executeCDP(new BrowserGetVersionCDP());

        try {
            $commandLine = $webdriver->executeCDP(new BrowserGetBrowserCommandLineCDP());
        } catch (\Throwable) {
            // CDP only returns it with --enable-automation, which a synced session excludes
            $webdriver->executeW3C(new NavigateToCommand('chrome://version'));
            $text = (string) $webdriver->executeW3C(new ExecuteScriptCommand(
                "const el = document.getElementById('command_line'); return el ? el.innerText : '';",
            ));
            $commandLine = preg_split('/\s+(?=--)|\s+(?=\S+$)/', trim($text)) ?: [];
        }

        $fingerprint['browser'] = [
            'product' => $version->product,
            'switches' => $this->switches(array_slice($commandLine, 1)),
        ];

        return $fingerprint;
    }

    /** @return array<string, mixed> */
    public function fromRealBrowser(RealBrowser $browser, int $timeoutSec = 60): array
    {
        $browser->open($this->server->pageUrl('real'), [
            '--unsafely-treat-insecure-origin-as-secure=' . CollectorServer::origin(),
        ]);

        try {
            $fingerprint = $this->server->waitForResult('real', $timeoutSec);
        } finally {
            $browser->close();
        }

        $fingerprint['automation']['afterScriptExecution'] = [];
        $fingerprint['browser'] = [
            'product' => $browser->version(),
            'switches' => $this->switches($browser->arguments()),
        ];

        return $fingerprint;
    }

    /**
     * @param string[] $arguments
     * @return string[]
     */
    private function switches(array $arguments): array
    {
        $switches = [];
        foreach ($arguments as $argument) {
            if (!str_starts_with($argument, '-')) {
                continue; // start URL
            }
            $name = explode('=', $argument, 2)[0];
            $switches[] = in_array($name, self::VOLATILE_SWITCHES, true) ? $name : $argument;
        }
        sort($switches);

        return array_values(array_unique($switches));
    }
}
