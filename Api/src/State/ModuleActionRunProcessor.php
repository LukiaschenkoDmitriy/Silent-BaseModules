<?php declare(strict_types=1);

namespace Modules\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Modules\Api\ModuleActionCatalog;
use Modules\Api\Grid;
use Modules\Api\ModuleParams;
use Modules\Api\Resource\ModuleActionRun;
use Modules\Api\Resource\ModuleActionRunResult;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionFailedException;
use Silent\Core\ModuleAction\ModuleActions;
use Silent\Core\Command\W3C\Navigation\GetCurrentUrlCommand;
use Silent\Core\Command\W3C\Document\GetTitleCommand;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\WebDriver\WebDriver;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** @implements ProcessorInterface<ModuleActionRun|null, ModuleActionRunResult> */
final class ModuleActionRunProcessor implements ProcessorInterface
{
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ModuleActionRunResult
    {
        $definition = ModuleActionCatalog::get((string) $uriVariables['name']);
        $params = $data instanceof ModuleActionRun ? $data->params : null;
        $wait = !$data instanceof ModuleActionRun || $data->wait;
        $sessionId = (string) $uriVariables['sessionId'];
        $session = Grid::info($sessionId);
        ModuleActionCatalog::assertRunsOn($definition, $session);
        $webdriver = Grid::session($sessionId);

        // on a window that is still there (a closed tab: the last one left), not run twice when it
        // closes a window itself
        Grid::onWindow($webdriver, static fn (WebDriver $wd) => $wd->executeW3C(new GetCurrentUrlCommand()));
        try {
            $result = ModuleActions::execute($definition, $webdriver, $params, new ActionContext($sessionId));
        } catch (InvalidParamsException $e) {
            throw ModuleParams::invalid($e, $params);
        } catch (ActionFailedException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        if ($definition->awaitable && $wait) {
            // it goes on in the background: its end is the answer
            $status = ModuleActionCatalog::all()->await($definition, $sessionId);
            if ($status?->state === \Silent\Core\ModuleAction\ActionStatus::FAILED) {
                throw new UnprocessableEntityHttpException("$definition->name failed: $status->error");
            }
            $result = new \Silent\Core\ModuleAction\ActionResult($definition->name, \Silent\Core\ModuleAction\ActionResult::export($status?->result), $result->logs, (int) ((($status?->endedAt ?? time()) - ($status?->since ?? time())) * 1000));
        }

        try {
            $url = (string) $webdriver->executeW3C(new GetCurrentUrlCommand());
            $title = (string) $webdriver->executeW3C(new GetTitleCommand());
        } catch (\Throwable) {
            $url = $title = null; // no window left, a dialog open
        }

        return new ModuleActionRunResult($definition->name, $result->result, $result->logs, $url, $title, $result->durationMs);
    }
}
