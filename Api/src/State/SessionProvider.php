<?php declare(strict_types=1);

namespace Modules\Api\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Modules\Api\Grid;
use Modules\Api\Resource\Session;
use Silent\Core\Command\CDP\CdpCall;
use Silent\Core\Command\W3C\Document\GetTitleCommand;
use Silent\Core\Command\W3C\Navigation\GetCurrentUrlCommand;
use Silent\Core\Command\W3C\Window\GetCurrentWindowCommand;
use Silent\Core\Command\W3C\Window\GetWindowHandlesCommand;
use Silent\Core\WebDriver\Connection\SessionInfo;
use Silent\Core\WebDriver\WebDriver;
use Silent\Core\ModuleAction\ModuleActions;
use Modules\Api\ModuleActionCatalog;

/** @implements ProviderInterface<Session> */
final class SessionProvider implements ProviderInterface
{
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            $own = filter_var($context['filters']['own'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $sessions = [];
            $actions = self::actions();
            foreach (Grid::sessions() as $info) {
                $session = self::describe($info, $actions);
                if (!$own || $session->own) {
                    $sessions[] = $session;
                }
            }

            return $sessions;
        }

        $info = Grid::info((string) $uriVariables['id']);

        return self::page(new WebDriver(Grid::connection()->withSession($info->session)), self::describe($info, self::actions()));
    }

    /** The module actions, to tell what runs in a session; null when they cannot be listed */
    private static function actions(): ?ModuleActions
    {
        try {
            return ModuleActionCatalog::all();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function describe(SessionInfo $info, ?ModuleActions $actions = null): Session
    {
        return new Session(
            id: $info->id(),
            owner: $info->owner,
            own: Grid::mine($info),
            browserName: $info->browserName(),
            browserVersion: $info->browserVersion(),
            start: $info->start?->format(\DateTimeInterface::RFC3339_EXTENDED),
            node: $info->node,
            running: $actions?->running($info->id()) ?? [],
        );
    }

    /** What the page of the session shows now */
    public static function page(WebDriver $webdriver, Session $session): Session
    {
        return Grid::onWindow($webdriver, static fn (WebDriver $wd) => self::read($wd, $session));
    }

    private static function read(WebDriver $webdriver, Session $session): Session
    {
        $session->url = (string) $webdriver->executeW3C(new GetCurrentUrlCommand());
        $session->title = (string) $webdriver->executeW3C(new GetTitleCommand());
        $current = (string) $webdriver->executeW3C(new GetCurrentWindowCommand());
        $handles = (array) $webdriver->executeW3C(new GetWindowHandlesCommand());
        $session->windows = array_values(array_unique([$current, ...$handles]));
        $metrics = $webdriver->executeCDP(new CdpCall('Runtime.evaluate', [
            'expression' => '({width: innerWidth, height: innerHeight, devicePixelRatio, scrollX, scrollY})',
            'returnByValue' => true,
        ]));
        $session->viewport = $metrics['result']['value'] ?? null;

        return $session;
    }
}
