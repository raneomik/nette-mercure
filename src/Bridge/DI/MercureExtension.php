<?php

declare(strict_types=1);

namespace Raneomik\NetteMercure\Bridge\DI;

use Nette;
use Nette\DI\Attributes\Hook;
use Nette\DI\CompilerExtension;
use Nette\DI\ContainerBuilder;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\DI\Definitions\Statement;
use Nette\DI\InvalidConfigurationException;
use Nette\DI\Phase;
use Nette\Schema\Expect;
use Nette\Schema\Schema;
use Raneomik\NetteMercure\Bridge\DI\Config\Configuration;
use Raneomik\NetteMercure\Bridge\DI\Config\ConfigurationRegistry;
use Raneomik\NetteMercure\Bridge\DI\Dependency\BroadcastersDefiner;
use Raneomik\NetteMercure\Bridge\DI\Dependency\LocalizationDefiner;
use Raneomik\NetteMercure\Bridge\DI\Dependency\MercureHubsDefiner;
use Raneomik\NetteMercure\Bridge\DI\Dependency\SubscribersDefiner;
use Raneomik\NetteMercure\Bridge\Latte\MercureExtension as LatteMercureExtension;
use Raneomik\NetteMercure\Bridge\Tracy\CustomScriptsLoader;
use Raneomik\NetteMercure\Bridge\Tracy\MercurePanel;
use Raneomik\NetteRealtimeContracts\Topic\AllowedTopics;
use Raneomik\NetteRealtimeContracts\Topic\TopicAuthorizer;
use Symfony\Component\Mercure\ProtocolVersion;

final class MercureExtension extends CompilerExtension
{
    private const array HUB_OPTIONS = ['url', 'publicUrl', 'protocolVersion', 'jwt', 'autoDiscovery', 'debugger', 'localized', 'topics'];

    #[\Override]
    public function getConfigSchema(): Schema
    {
        return Expect::arrayOf(
            Expect::structure([
                'url' => Expect::string()->default('%baseUrl%/.well-known/mercure')->dynamic(),
                'publicUrl' => Expect::string()->nullable()->dynamic(),
                'protocolVersion' => Expect::enum(ProtocolVersion::class)->default(ProtocolVersion::V1),
                'jwt' => Expect::structure([
                    // "key: <secret>" is a shorthand for "key: {secret: <secret>}"
                    'key' => Expect::structure([
                        'secret' => Expect::string()->required()->dynamic(),
                        'passphrase' => Expect::string()->nullable()->dynamic(),
                        'algorithm' => Expect::string()->nullable(),
                    ])->required()
                        ->before(static fn (mixed $key): mixed => \is_array($key) ? $key : [
                            'secret' => $key,
                        ]),
                    'publish' => Expect::arrayOf('string|string[]')->default(['*'])->mergeDefaults(false),
                    'subscribe' => Expect::arrayOf('string|string[]')->default(['*'])->mergeDefaults(false),
                    'factory' => Expect::string()->nullable(),
                    'lifetime' => Expect::int(0)->nullable()->dynamic(),
                    'claims' => Expect::structure([
                        'iss' => Expect::string()->nullable()->dynamic(),
                        'aud' => Expect::string()->nullable()->dynamic(),
                        'sub' => Expect::string()->nullable()->dynamic(),
                        'clientId' => Expect::string()->nullable()->dynamic(),
                        'additional' => Expect::arrayOf('mixed', 'string')->default([]),
                    ]),
                ])->required(),
                'autoDiscovery' => Expect::bool(false),
                'debugger' => Expect::bool()->nullable(), // Tracy panel; null = %debugMode%
                // only with a translator (contributte/translation or a LocaleSwitcher service): false opts the hub out
                'localized' => Expect::bool(true),
                // topics a visitor may subscribe to ("room/*"): a TopicAuthorizer service, one list for every hub
                'topics' => Expect::listOf('string')->nullable()->default(null),
            ]),
        )->before(static fn (mixed $val): mixed => \is_array($val) && [] !== array_intersect_key($val, array_flip(self::HUB_OPTIONS))
            // a single hub configuration, rather than a list of named hubs
            ? [
                'default' => $val,
            ]
            : $val);
    }

    /**
     * Unconditional services: one Symfony hub per configuration, and their configurations.
     */
    #[Hook(Phase::Register)]
    public function registerHubs(ContainerBuilder $builder): void
    {
        // here, once every extension and the services section are loaded: a TopicAuthorizer declared twice is never ignored
        if ($this->getContainerBuilder()->hasDefinition($this->prefix('topicAuthorizer'))
            && 1 < \count($this->getContainerBuilder()->findByType(TopicAuthorizer::class))
        ) {
            throw new InvalidConfigurationException(\sprintf(
                "'%s: topics' declares a %s, but there is another one (yours, or 'pwa: push: topics'): keep one.",
                $this->name,
                TopicAuthorizer::class,
            ));
        }

        $mercureHubsLoader = new MercureHubsDefiner($this);

        $hubDefinitions = [];
        $configDefinitions = [];
        foreach ((array) $this->getConfig() as $hubName => $config) {
            $hubDefinitions[$hubName] = $mercureHubsLoader->hubDefinition($config, $hubName);
            $configDefinitions[$hubName] = new Statement(
                Configuration::class,
                [
                    $hubName,
                    $config->url,
                    $config->publicUrl ?? $config->url,
                    $config->jwt->subscribe,
                    $config->jwt->publish,
                    $config->protocolVersion,
                    MercureHubsDefiner::claimsStatement($config),
                    $config->autoDiscovery,
                    $config->jwt->lifetime,
                    $config->localized,
                ]
            );
        }

        $mercureHubsLoader->define($hubDefinitions);

        $builder->addDefinition($this->prefix('hubsConfiguration'))
            ->setType(ConfigurationRegistry::class)
            ->setCreator(ConfigurationRegistry::class, [
                $configDefinitions,
            ])
            ->setAutowired(false)
        ;

        $topics = array_filter(array_column((array) $this->getConfig(), 'topics'), is_array(...));
        if ([] !== $topics) {
            // registered unconditionally: nette-pwa then finds it, whatever the order of the extensions
            $builder->addDefinition($this->prefix('topicAuthorizer'))
                ->setType(TopicAuthorizer::class)
                ->setCreator(AllowedTopics::class, [array_merge(...$topics)]); // a duplicate is a harmless regex alternative
        }
    }

    /**
     * Services depending on what the application provides: translator, Latte, nette/application, Tracy.
     */
    #[Hook(Phase::Discover)]
    public function discoverIntegrations(ContainerBuilder $builder): void
    {
        $broadcastersLoader = new BroadcastersDefiner($this);
        $latteDefinition = $this->latteDefinition($builder);
        $localeSwitcher = (new LocalizationDefiner($this))->define();

        $debug = false;
        $broadcasterDefinitions = [];
        foreach ((array) $this->getConfig() as $hubName => $config) {
            $config->debugger ??= ! empty($builder->parameters['debugMode']);
            $broadcasterDefinitions[$hubName] = $broadcastersLoader->broadcasterDefinition($config, $hubName, $latteDefinition, $localeSwitcher);
            $debug = $debug || $config->debugger;
        }

        $broadcastersLoader->postDefineLoad($broadcasterDefinitions);

        (new SubscribersDefiner($this))->defineSubscriptionComponents();

        if ($debug && $builder->hasDefinition('tracy.bar')) {
            $builder->addDefinition($this->prefix('tracy.panel'))
                ->setCreator(MercurePanel::class, [
                    $builder::literal('fn() => $this->getService(?)', [
                        $this->prefix('broadcasters'),
                    ]),
                    '@' . $this->prefix('hubsConfiguration'),
                    new Statement(CustomScriptsLoader::class, [
                        $builder::literal('$_SERVER[\'FRANKENPHP_HOT_RELOAD\'] ?? null'),
                    ]),
                ])
                ->setAutowired(false)
            ;
        }
    }

    /**
     * Hooks into the application's own services.
     */
    #[Hook(Phase::Modify)]
    public function modifyIntegrations(ContainerBuilder $builder): void
    {
        // here, once every extension and the services section are registered: a TopicAuthorizer declared twice is never ignored
        if ($builder->hasDefinition($this->prefix('topicAuthorizer'))
            && 1 < \count($builder->findByType(TopicAuthorizer::class))
        ) {
            throw new Nette\DI\InvalidConfigurationException(\sprintf(
                "'%s: topics' declares a %s, but there is another one (yours, or 'pwa: push: topics'): keep one.",
                $this->name,
                TopicAuthorizer::class,
            ));
        }

        $latteDefinition = $this->latteDefinition($builder);
        if (false !== $latteDefinition) {
            $latteDefinition
                ->addSetup('addExtension', [
                    new Statement(LatteMercureExtension::class, [
                        '@' . $this->prefix('jwtProvider'),
                        $builder::literal('fn() => $this->getService(?)', [
                            $this->prefix('broadcasters'),
                        ]),
                        $builder->hasDefinition($topicLocalizer = $this->prefix('topicLocalizer')) ? '@' . $topicLocalizer : null,
                    ]),
                ])
            ;
        }

        if ($builder->hasDefinition($discovery = $this->prefix('discovery'))) {
            $builder->getDefinition('application.application')
                // @phpstan-ignore-next-line
                ->addSetup('?->onRequest[] = fn() => ?->addLinkFromCurrentRequest()', [
                    '@self',
                    '@' . $discovery,
                ])
            ;
        }

        if ($builder->hasDefinition($panel = $this->prefix('tracy.panel'))) {
            $builder->getDefinition('tracy.bar')
                // @phpstan-ignore-next-line
                ->addSetup('?->addPanel(?, ?)', [
                    '@self',
                    '@' . $panel,
                    'mercure',
                ])
            ;
        }
    }

    private function latteDefinition(ContainerBuilder $builder): false|ServiceDefinition
    {
        return $builder->hasDefinition('latte.latteFactory')
            ? $builder->getDefinition('latte.latteFactory')
                ->getResultDefinition() // @phpstan-ignore method.notFound
            : false;
    }
}
