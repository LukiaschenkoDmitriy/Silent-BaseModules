<?php declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/** Console commands of the module (bin/silent api:*); the API itself has its own kernel (src/Kernel.php) */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->private();

    $services->set(Modules\Api\Command\ApiServeCommand::class)
        ->arg('$projectDir', '%silent.project_dir%');
};
