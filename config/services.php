<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->services()->defaults()->autowire()->autoconfigure()
        ->load('Cms89\\Directory\\', '../src/')
        ->exclude(['../src/Cms89DirectoryBundle.php', '../src/Domain/', '../src/UI/*Input.php', '../src/UI/Http/*Query.php', '../src/Application/DirectoryQuery.php']);
};
