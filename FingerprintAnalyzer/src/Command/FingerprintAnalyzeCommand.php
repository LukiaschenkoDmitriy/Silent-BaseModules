<?php declare(strict_types=1);

namespace Modules\FingerprintAnalyzer\Command;

use Modules\FingerprintAnalyzer\Collector;
use Modules\FingerprintAnalyzer\CollectorServer;
use Modules\FingerprintAnalyzer\Differ;
use Modules\FingerprintAnalyzer\RealBrowser;
use Modules\FingerprintAnalyzer\SyncPlanner;
use Silent\Console\Session\GridSessions;
use Silent\Core\DTO\Capabilities\Chrome\ChromeSwitches;
use Silent\Core\Project;
use Silent\Core\Session\SessionFactory;
use Silent\Core\WebDriver\WebDriver;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Compares a WebDriver Chrome with the locally installed one and writes the config FingerprintSync applies.
 *
 * It runs in a session of its own, created for the analysis and closed after it, so the session of the
 * Setup is never touched and FingerprintSync gets its capabilities when that session is created.
 *
 *   analyze (default)  a plain session, no sync: the differences become sync.json
 *   --verify           a session with sync.json applied: reports what is still different, writes nothing
 */
#[AsCommand(name: 'fingerprint:analyze', description: 'Compare WebDriver Chrome with the real Chrome and write sync.json for FingerprintSync')]
final class FingerprintAnalyzeCommand extends Command
{
    private const SYNC_MODULE = 'Modules\FingerprintSync\FingerprintSync';
    private const SAVE = ['real', 'webdriver', 'diff'];

    protected function configure(): void
    {
        $this
            ->addOption('verify', null, InputOption::VALUE_NONE, 'Apply sync.json to the session and report what is still different')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite an existing sync.json')
            ->addOption('chrome', null, InputOption::VALUE_REQUIRED, 'Real Chrome binary', '/usr/bin/google-chrome')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Output directory (default: the directory of the FingerprintSync config)')
            ->addOption('save', 's', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Also save raw data: ' . implode(', ', self::SAVE))
            ->addOption('timeout', 't', InputOption::VALUE_REQUIRED, 'Seconds to wait for each fingerprint', '60')
            ->addOption('hub', null, InputOption::VALUE_REQUIRED, 'Hub URL (default: SILENT_HUB, else http://localhost:4444)')
            ->addOption('browser-version', 'b', InputOption::VALUE_REQUIRED, 'browserVersion of the session (default: SILENT_BROWSER_VERSION)')
            ->setHelp(<<<'HELP'
                Run it once per Chrome version (again after node:update), then keep only FingerprintSync in Setup::modules():

                  <info>bin/silent fingerprint:analyze</info>             writes var/fingerprint/sync.json
                  <info>bin/silent fingerprint:analyze --verify</info>    what is still different with the sync applied
                  <info>bin/silent fingerprint:analyze -f -s diff</info>  regenerate, and keep diff.json

                A real Chrome window opens for a few seconds. The collector page is served on the docker0
                address (SILENT_FP_HOST / SILENT_FP_PORT to change it).
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $verify = (bool) $input->getOption('verify');
        $hasSync = class_exists(self::SYNC_MODULE);
        $dir = rtrim((string) ($input->getOption('output') ?? $this->defaultOutputDir()), '/');
        $syncFile = "$dir/sync.json";
        $timeout = max(1, (int) $input->getOption('timeout'));

        $save = array_values(array_unique(array_merge(...array_map(
            static fn (string $v): array => array_map('trim', explode(',', $v)),
            (array) $input->getOption('save'),
        ))));
        if (($unknown = array_diff($save, self::SAVE)) !== []) {
            $io->error(sprintf('Unknown --save value %s, use %s', implode(', ', $unknown), implode(', ', self::SAVE)));
            return Command::FAILURE;
        }

        if ($verify) {
            if (!$hasSync) {
                $io->error('--verify applies sync.json with the FingerprintSync module, which is not installed.');
                return Command::FAILURE;
            }
            if (!is_file((self::SYNC_MODULE)::configPath())) {
                $io->error(sprintf('Nothing to verify: no %s (run fingerprint:analyze first).', (self::SYNC_MODULE)::configPath()));
                return Command::FAILURE;
            }
        } elseif (is_file($syncFile) && !$input->getOption('force')
            && !($input->isInteractive() && $io->confirm("$syncFile exists. Overwrite it?", false))) {
            $io->text('Kept the existing sync.json (--force to overwrite, --verify to check it).');
            return Command::SUCCESS;
        }

        $hub = GridSessions::hubUrl($input->getOption('hub'));
        WebDriver::setHub($hub);

        $capabilities = SessionFactory::chromeCapabilities($input->getOption('browser-version'));
        // the real browser gets the same switch: both see the collector page as a secure context
        $capabilities->chromeOptions()->arg(ChromeSwitches::UnsafelyTreatInsecureOriginAsSecure, CollectorServer::origin());

        $io->text(sprintf('%s session on %s, browserVersion %s', $verify ? 'Verify:' : 'Analyze:', $hub, $capabilities->get('browserVersion') ?? 'any'));

        $server = new CollectorServer(CollectorServer::detectHost(), CollectorServer::detectPort(), dirname(__DIR__, 2) . '/resources');
        $webdriver = null;

        try {
            // verify: FingerprintSync adds its switches and applies its CDP calls, as in a Setup
            $webdriver = (new SessionFactory())->create($capabilities, $verify ? [self::SYNC_MODULE] : []);
            $version = $webdriver->getSession()->capabilities->browserVersion;
            $io->text(sprintf('Session %s, Chrome %s. A real Chrome window opens for a few seconds...', $webdriver->getSession()->sessionId, $version ?? '?'));

            $server->start();
            $collector = new Collector($server);
            $webdriverFp = $collector->fromWebDriver($webdriver, $timeout);
            $realFp = $collector->fromRealBrowser(new RealBrowser((string) $input->getOption('chrome')), $timeout);
        } catch (\Throwable $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        } finally {
            $server->stop();
            try {
                $webdriver?->closeSession();
            } catch (\Throwable $e) {
                $io->warning('Cannot close the analysis session: ' . $e->getMessage());
            }
        }

        $diff = (new Differ())->diff($realFp, $webdriverFp);
        $this->mkdir($dir);

        $raw = ['real' => $realFp, 'webdriver' => $webdriverFp, 'diff' => $diff];
        foreach ($save as $name) {
            $this->writeJson("$dir/$name.json", $raw[$name]);
        }

        if ($verify) {
            return $this->reportVerify($io, $diff);
        }

        $plan = (new SyncPlanner())->plan($realFp, $webdriverFp, $diff);
        $this->writeJson($syncFile, [
            'generatedAt' => date(DATE_ATOM),
            // FingerprintSync warns when the session runs another Chrome milestone
            'browser' => ['webdriver' => $version, 'real' => $realFp['browser']['product'] ?? null],
        ] + $plan);

        $io->definitionList(
            ['Differences' => count($diff)],
            ['Chrome switches' => count($plan['capabilities']['switches']) + count($plan['capabilities']['excludeSwitches'])],
            ['CDP calls' => count($plan['cdp'])],
            ['Script overrides' => count(array_filter($plan['script'], static fn (array $v): bool => $v !== []))],
            ['Manual' => count($plan['manual'])],
        );
        foreach ($plan['manual'] as $item) {
            $io->text(sprintf(' <comment>!</comment> %s: %s', $item['area'], $item['hint']));
        }

        $io->success("Written $syncFile");
        $io->text($hasSync
            ? 'FingerprintSync applies it to new sessions. Check it with <info>fingerprint:analyze --verify</info>.'
            : 'Add FingerprintSync to Setup::modules() to apply it.');

        return Command::SUCCESS;
    }

    /** @param list<array<string, mixed>> $diff */
    private function reportVerify(SymfonyStyle $io, array $diff): int
    {
        if ($diff === []) {
            $io->success('No differences left: the synced session matches the real Chrome.');
            return Command::SUCCESS;
        }

        $rows = array_map(fn (array $d): array => [$d['path'], $this->short($d['real'] ?? null), $this->short($d['webdriver'] ?? null)], $diff);
        $io->table(['Path', 'Real', 'WebDriver'], $rows);
        $io->warning(sprintf('%d difference(s) left with the sync applied (-s diff saves them all).', count($diff)));

        return Command::SUCCESS;
    }

    private function defaultOutputDir(): string
    {
        return class_exists(self::SYNC_MODULE)
            ? dirname((self::SYNC_MODULE)::configPath())
            : Project::sharedDir('fingerprint');
    }

    private function short(mixed $value): string
    {
        $text = is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return mb_strlen($text) > 50 ? mb_substr($text, 0, 47) . '...' : $text;
    }

    private function mkdir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Unable to create $dir");
        }
    }

    /** @param array<mixed> $data */
    private function writeJson(string $file, array $data): void
    {
        file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
    }
}
