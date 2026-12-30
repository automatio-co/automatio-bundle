<?php

namespace Automatio\Bundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class AutomatioBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('key')->defaultValue('%env(default::AUTOMATIO_API_KEY)%')->info('An API key of your Automatio account, with agent runs switched on')->end()
                ->integerNode('poll')->defaultValue(15)->min(3)->info('Seconds between two looks at a running task')->end()
                ->integerNode('give_up_after')->defaultValue(120)->min(1)->info('Minutes after which your app stops looking at a task')->end()
            ->end();
    }

    /** @param array{key: ?string, poll: int, give_up_after: int} $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('automatio.key', $config['key'])
            ->set('automatio.poll', $config['poll'])
            ->set('automatio.give_up_after', $config['give_up_after']);
        $container->import('../config/services.php');
    }
}
