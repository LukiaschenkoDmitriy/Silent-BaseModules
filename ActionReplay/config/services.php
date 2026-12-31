<?php declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/** Console commands of the module (bin/silent action-replay:*) */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->private();

    $services->set(Modules\ActionReplay\Command\RecordCommand::class);
    $services->set(Modules\ActionReplay\Command\RunCommand::class);
    $services->set(Modules\ActionReplay\Command\ListCommand::class);
};
