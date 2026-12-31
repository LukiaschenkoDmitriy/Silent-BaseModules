<?php declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/** Console commands of the module (bin/silent telegram:*) */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->private();

    $services->set(Modules\Telegram\Command\BotCommand::class);
    $services->set(Modules\Telegram\Command\SendCommand::class);
};
