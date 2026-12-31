<?php declare(strict_types=1);

namespace Modules\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Modules\Api\Grid;
use Modules\Api\Resource\Session;
use Modules\Api\Resource\SessionInput;
use Modules\Api\Setups;
use Modules\Api\SpaceLimits;
use Silent\Core\DTO\Capabilities\CapabilitiesPatch;
use Silent\Core\Setup\SetupOptions;
use Silent\Core\WebDriver\WebDriver;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Opens a session the way the Setup does (its capabilities and modules, then the capabilities given), recorded as the Setup's own;
 * the modules and run() of the Setup are not run.
 *
 * @implements ProcessorInterface<SessionInput, Session>
 */
final class SessionCreateProcessor implements ProcessorInterface
{
    private const MODES = [
        'new' => 0,
        'reuse' => SetupOptions::REUSE_OR_CREATE,
        'existing' => SetupOptions::ONLY_REUSE,
        'replace' => SetupOptions::REPLACE,
    ];

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Session
    {
        \assert($data instanceof SessionInput);
        if (!array_key_exists($data->mode, self::MODES)) {
            throw new BadRequestHttpException(sprintf('mode is one of %s', implode(', ', array_keys(self::MODES))));
        }
        try {
            $patch = CapabilitiesPatch::fromArray($data->capabilities);
            SpaceLimits::capabilities($patch);
        } catch (\InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        }
        $class = Setups::classOf(Setups::resolve($data->setup));

        $class::overrideOptions(self::MODES[$data->mode]);
        $class::patchCapabilities($patch->isEmpty() ? null : $patch);
        try {
            $webdriver = $class::boot()->getWebDriver();
        } finally {
            $class::overrideOptions(null);
            $class::patchCapabilities(null);
        }
        \assert($webdriver instanceof WebDriver);

        $session = SessionProvider::describe(Grid::info($webdriver->getSession()->sessionId));

        return SessionProvider::page($webdriver, $session);
    }
}
