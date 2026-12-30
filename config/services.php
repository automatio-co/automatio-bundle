<?php

use Automatio\Bundle\ClientFactory;
use Automatio\Bundle\Command\AskCommand;
use Automatio\Bundle\MessageHandler\RunTaskHandler;
use Automatio\Client;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $container->services()
        ->set('automatio.client_factory', ClientFactory::class)
            ->args([service('http_client')])

        ->set('automatio.client', Client::class)
            ->factory([service('automatio.client_factory'), 'create'])
            ->args([param('automatio.key')])
        ->alias(Client::class, 'automatio.client')

        ->set('automatio.run_task_handler', RunTaskHandler::class)
            ->args([
                service('automatio.client'),
                service('messenger.default_bus'),
                service('event_dispatcher'),
                param('automatio.poll'),
                param('automatio.give_up_after'),
            ])
            ->tag('messenger.message_handler')

        ->set('automatio.command.ask', AskCommand::class)
            ->args([service('automatio.client')])
            ->tag('console.command')
    ;
};
