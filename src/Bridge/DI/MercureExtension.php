<?php

declare(strict_types=1);

namespace Raneomik\NetteMercure\Bridge\DI;

use Nette\DI\CompilerExtension;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\DI\Definitions\Statement;
use Nette\DI\InvalidConfigurationException;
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

    public function beforeCompile(): void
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

        $broadcastersLoader = new BroadcastersDefiner($this);

        $builder = $this->getContainerBuilder();

        /** @var false|ServiceDefinition $latteDefinition */
        $latteDefinition = $builder->hasDefinition('latte.latteFactory')
            ? $builder->getDefinition('latte.latteFactory')
                ->getResultDefinition() // @phpstan-ignore method.notFound
            : false;

        $localeSwitcher = (new LocalizationDefiner($this))->define();
        $topicLocalizer = null === $localeSwitcher ? null : '@' . $this->prefix('topicLocalizer');

        $debug = false;
        $configDefinitions = [];
        $broadcasterDefinitions = [];
        foreach ((array) $this->getConfig() as $hubName => $config) {
            $config->debugger ??= ! empty($builder->parameters['debugMode']);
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

            $broadcasterDefinitions[$hubName] = $broadcastersLoader->broadcasterDefinition($config, $hubName, $latteDefinition, $localeSwitcher);

            $debug = $debug || $config->debugger;
        }

        $builder->addDefinition($this->prefix('hubsConfiguration'))
            ->setType(ConfigurationRegistry::class)
            ->setCreator(ConfigurationRegistry::class, [
                $configDefinitions,
            ])
            ->setAutowired(false)
        ;

        $subscribersDefiner = new SubscribersDefiner($this);
        $subscribersDefiner->defineSubscriptionComponents();

        $broadcastersLoader->postLoad($broadcasterDefinitions);

        if (false !== $latteDefinition) {
            $latteDefinition
                ->addSetup('addExtension', [
                    new Statement(LatteMercureExtension::class, [
                        '@' . $this->prefix('jwtProvider'),
                        $builder::literal('fn() => $this->getService(?)', [
                            $this->prefix('broadcasters'),
                        ]),
                        $topicLocalizer,
                    ]),
                ])
            ;
        }

        if ($debug && $builder->hasDefinition('tracy.bar')) {
            $panelDef = $builder->addDefinition($this->prefix('tracy.panel'))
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

            $builder->getDefinition('tracy.bar')
                // @phpstan-ignore-next-line
                ->addSetup('?->addPanel(?, ?)', [
                    '@self',
                    $panelDef,
                    'mercure',
                ])
            ;
        }
    }

    public function loadConfiguration(): void
    {
        $mercureHubsLoader = new MercureHubsDefiner($this);

        $hubDefinitions = [];
        foreach ((array) $this->getConfig() as $name => $config) {
            $hubDefinitions[$name] = $mercureHubsLoader->hubDefinition($config, $name);
        }

        $mercureHubsLoader->postLoad($hubDefinitions);

        $topics = array_filter(array_column((array) $this->getConfig(), 'topics'), is_array(...));
        if ([] !== $topics) {
            // registered now, before any beforeCompile(): nette-pwa then finds it, whatever the order of the extensions
            $this->getContainerBuilder()->addDefinition($this->prefix('topicAuthorizer'))
                ->setType(TopicAuthorizer::class)
                ->setCreator(AllowedTopics::class, [array_merge(...$topics)]); // a duplicate is a harmless regex alternative
        }
    }
}
