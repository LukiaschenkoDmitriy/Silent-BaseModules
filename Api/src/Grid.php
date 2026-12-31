<?php declare(strict_types=1);

namespace Modules\Api;

use Silent\Core\Command\W3C\Window\GetWindowHandlesCommand;
use Silent\Core\Command\W3C\Window\SwitchToWindowCommand;
use Silent\Core\Env\Env;
use Silent\Core\HttpExecutor\HttpExecutorException;
use Silent\Core\Project;
use Silent\Core\WebDriver\Connection\SessionInfo;
use Silent\Core\WebDriver\WebDriver;
use Silent\Core\WebDriver\WebDriverConnectionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The sessions of the hub of the project (SILENT_HUB), through its connection: the sessions table when
 * the project has a database (kept in step with the grid), else the grid and var/sessions.json.
 */
final class Grid
{
    public static function hub(): string
    {
        return rtrim(Env::get(Env::HUB, 'http://localhost:4444'), '/');
    }

    public static function connection(): WebDriverConnectionInterface
    {
        return WebDriver::connect(self::hub());
    }

    /** @return list<SessionInfo> every open session of the hub, with its owner */
    public static function sessions(): array
    {
        return self::connection()->sessions();
    }

    /** The open session with exactly this id */
    public static function info(string $id): SessionInfo
    {
        foreach (self::sessions() as $info) {
            if ($info->id() === $id) {
                return $info;
            }
        }

        throw new NotFoundHttpException("No open session $id on " . self::hub());
    }

    /** The open session with exactly this id, to send commands to */
    public static function session(string $id): WebDriver
    {
        return new WebDriver(self::connection()->withSession(self::info($id)->session));
    }

    /** Whether a Setup of this project created the session */
    public static function mine(SessionInfo $info): bool
    {
        return $info->owner !== null && $info->project === Project::key();
    }

    /** @return array<string, string> Setup class => id of its open session, in this project */
    public static function owned(): array
    {
        $owned = [];
        foreach (self::sessions() as $info) {
            if (self::mine($info)) {
                $owned[(string) $info->owner] = $info->id();
            }
        }

        return $owned;
    }

    /**
     * Runs $call on the session; when its current window was closed (a tab closed in the browser, by
     * hand or by the site), switches to the last window left and runs it again.
     *
     * @template T
     * @param callable(WebDriver): T $call
     * @return T
     */
    public static function onWindow(WebDriver $webdriver, callable $call): mixed
    {
        try {
            return $call($webdriver);
        } catch (HttpExecutorException $e) {
            if (!str_starts_with($e->getMessage(), 'no such window')) {
                throw $e;
            }
            $handles = array_values((array) $webdriver->executeW3C(new GetWindowHandlesCommand()));
            if ($handles === []) {
                throw new NotFoundHttpException('The session has no window left', $e);
            }
            $webdriver->executeW3C(new SwitchToWindowCommand((string) end($handles)));

            return $call($webdriver);
        }
    }
}
