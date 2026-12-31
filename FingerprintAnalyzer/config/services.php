<?php declare(strict_types=1);

use Modules\FingerprintAnalyzer\Command\FingerprintAnalyzeCommand;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/** Loaded by bin/silent (ConsoleKernel): the module is a console command, not a step of the Setup */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->private();

    $services->set(FingerprintAnalyzeCommand::class);
};
