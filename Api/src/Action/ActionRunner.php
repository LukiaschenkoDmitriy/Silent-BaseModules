<?php declare(strict_types=1);

namespace Modules\Api\Action;

use Modules\Api\Grid;
use Modules\Api\Resource\StepResult;
use Silent\Core\Command\W3C\Document\GetTitleCommand;
use Silent\Core\Command\W3C\Navigation\GetCurrentUrlCommand;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Runs an action in a session and answers with its result and the page it left */
final class ActionRunner
{
    public function __construct(private readonly Actions $actions) {}

    public function run(string $sessionId, string $action, Params $params): StepResult
    {
        if (!Actions::exists($action)) {
            throw Actions::unknown($action);
        }
        $webdriver = Grid::session($sessionId);

        $started = hrtime(true);
        try {
            $result = Grid::onWindow($webdriver, fn ($wd) => $this->actions->run($wd, $action, $params));
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new UnprocessableEntityHttpException(sprintf('%s failed: %s', $action, $e->getMessage()), $e);
        }
        $duration = intdiv(hrtime(true) - $started, 1_000_000);

        try {
            $url = (string) $webdriver->executeW3C(new GetCurrentUrlCommand());
            $title = (string) $webdriver->executeW3C(new GetTitleCommand());
        } catch (\Throwable) {
            $url = $title = null; // no window left, a dialog open
        }

        return new StepResult($action, $result, $url, $title, $duration);
    }
}
