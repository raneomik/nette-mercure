<?php

declare(strict_types=1);

namespace Tests\Integration\Raneomik\NetteMercure\Bridge\DI;

require \dirname(__DIR__, 3) . '/bootstrap.php';

use Latte\Engine;
use Latte\Extension;
use Nette\Application\Application;
use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\DI\Compiler;
use Nette\DI\Config\Loader;
use Nette\DI\Container;
use Nette\DI\InvalidConfigurationException;
use Nette\DI\MissingServiceException;
use Raneomik\NetteMercure\Bridge\DI\Config\ConfigurationRegistry;
use Raneomik\NetteMercure\Bridge\DI\MercureExtension;
use Raneomik\NetteMercure\Bridge\Latte\MercureExtension as LatteMercureExtension;
use Raneomik\NetteMercure\Bridge\Tracy\CustomScriptsLoader;
use Raneomik\NetteMercure\Bridge\Tracy\MercurePanel;
use Raneomik\NetteMercure\Broadcaster;
use Raneomik\NetteMercure\Core\Discovery;
use Raneomik\NetteMercure\Core\Publish\Broadcasters;
use Raneomik\NetteMercure\Core\Publish\Latte\TemplatePathResolver;
use Raneomik\NetteMercure\Core\Publish\Latte\TemplatingBroadcaster;
use Raneomik\NetteMercure\Core\Publish\PlainBroadcaster;
use Raneomik\NetteMercure\Core\Publish\Tracy\TraceableBroadcaster;
use Raneomik\NetteMercure\Core\Subscribe\Authorization;
use Raneomik\NetteMercure\Core\Subscribe\CookieAuthorization;
use Raneomik\NetteMercure\Core\Subscribe\HubSubscriber;
use Raneomik\NetteRealtimeContracts\Topic\AllowedTopics;
use Raneomik\NetteRealtimeContracts\Topic\TopicAuthorizer;
use Symfony\Component\Mercure\FrankenPhpHub;
use Symfony\Component\Mercure\Hub;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\HubRegistry;
use Symfony\Component\Mercure\Jwt\TokenFactoryInterface;
use Symfony\Component\Mercure\Jwt\TokenProviderInterface;
use Symfony\Component\WebLink\HttpHeaderSerializer;
use Tester\Assert;
use Tester\FileMock;
use Tests\Fixtures\Dummies\Core\DummyJwtFactory;
use Tracy\Bar;

/**
 * @testCase
 */
final class MercureExtensionTest extends ContainerTestCase
{
    public function testPlainSimpleCompilation(): void
    {
        $config = (new Loader())->load(FileMock::create('
        mercure:
            url: /.well-known/mercure
            jwt:
                key: jwt-secret
        ', 'neon'));

        $compiler = new Compiler();
        $compiler->addExtension('mercure', new MercureExtension());
        eval($compiler->addConfig($config)->setClassName($containerName = 'Container1')->compile());

        /**
         * @var Container
         *
         * @phpstan-ignore-next-line
         */
        $container = new $containerName();
        $container->initialize();

        $toTest = [
            'mercure.sf.hub.default' => HubInterface::class,
            'mercure.broadcaster.default.plain' => PlainBroadcaster::class,
            'mercure.broadcasters' => Broadcasters::class,
        ];

        foreach ($toTest as $serviceAlias => $expectedType) {
            $service = $container->getService($serviceAlias);
            Assert::type($expectedType, $service);
        }

        self::assertTypeNotFound($container, [LatteFactory::class, TemplatingBroadcaster::class]);

        Assert::exception(
            static fn () => $container->getService('mercure.broadcaster.default.latte'),
            MissingServiceException::class,
            "Service 'mercure.broadcaster.default.latte' not found.",
        );
    }

    public function testBasicCompilation(): void
    {
        $container = $this->createContainer('
        mercure:
            url: /.well-known/mercure
            jwt:
                key: jwt-secret
        ');

        $service = $container->getService('mercure.subscriber');
        Assert::type(HubSubscriber::class, $service);
        $service = $container->getService('mercure.discovery');
        Assert::type(Discovery::class, $service);
        $service = $container->getByType(Discovery::class);
        Assert::type(Discovery::class, $service);

        $service = $container->getService('mercure.broadcasters');
        Assert::type(Broadcasters::class, $service);

        $service = $container->getByType(Broadcaster::class);
        Assert::type(Broadcasters::class, $service);

        $toTest = [
            'mercure.sf.hub.default' => HubInterface::class,
            'mercure.token.factory.default' => TokenFactoryInterface::class,
            'mercure.token.provider.default' => TokenProviderInterface::class,
            'mercure.symfony.links.headerSerializer' => HttpHeaderSerializer::class,
            'mercure.symfony.hub.registry' => HubRegistry::class,
            'mercure.broadcaster.default.plain' => PlainBroadcaster::class,
            'mercure.broadcaster.default.latte' => TemplatingBroadcaster::class,
        ];

        foreach ($toTest as $serviceAlias => $expectedType) {
            $service = $container->getService($serviceAlias);
            Assert::type($expectedType, $service);
        }

        /** @var Engine $engine */
        $engine = $container->getService('latte.latteFactory')
            ->create()
        ;
        Assert::contains(
            LatteMercureExtension::class,
            array_map(static fn (Extension $ext): string => $ext::class, $engine->getExtensions()),
        );

        Assert::exception(
            static fn (): object => $container->getService('mercure.broadcaster.default.traceable'),
            MissingServiceException::class,
            "Service 'mercure.broadcaster.default.traceable' not found.",
        );

        self::assertTypeNotFound($container, [FrankenPhpHub::class]);
        self::assertNotAutowired($container, array_values($toTest));
    }

    public function testDefaultConfiguration(): void
    {
        $container = $this->createContainer('
        mercure:
            url: https://hub.example.com/.well-known/mercure
            jwt:
                key: jwt-secret
        ');

        /** @var ConfigurationRegistry $registry */
        $registry = $container->getService('mercure.hubsConfiguration');
        $config = $registry->getConfiguration();

        Assert::false($config->autoDiscovery);
        Assert::same(['*'], $config->publish);
        Assert::same(['*'], $config->subscribe);
        Assert::same(0, $config->lifetime);
    }

    public function testSubscriptionServicesAreWired(): void
    {
        $container = $this->createContainer('
        mercure:
            url: https://hub.example.com/.well-known/mercure
            jwt:
                key: jwt-secret
        ');

        Assert::type(CookieAuthorization::class, $container->getByType(Authorization::class));

        /** @var Application $application */
        $application = $container->getByType(Application::class);
        Assert::count(1, $application->onRequest, 'discovery listens to every request');
    }

    public function testMultiCompilationWithDebug(): void
    {
        $container = $this->createContainer('
        mercure:
            hub1:
                url: /.well-known/mercure/hub1
                jwt:
                    key: jwt-secret
            hub2:
                url: /.well-known/mercure/hub2
                jwt:
                    key: jwt-secret
        ', debug: true);

        /** @var Bar $tracyBar */
        $tracyBar = $container->getService('tracy.bar');
        Assert::type(MercurePanel::class, $tracyBar->getPanel('mercure'));

        $toTest = [
            'mercure.sf.hub.hub1' => HubInterface::class,
            'mercure.sf.hub.hub2' => Hub::class,
            'mercure.broadcaster.hub1.plain' => PlainBroadcaster::class,
            'mercure.broadcaster.hub2.plain' => PlainBroadcaster::class,
            'mercure.broadcaster.hub1.latte' => TemplatingBroadcaster::class,
            'mercure.broadcaster.hub2.latte' => TemplatingBroadcaster::class,
            'mercure.broadcaster.hub1.traceable' => TraceableBroadcaster::class,
            'mercure.broadcaster.hub2.traceable' => TraceableBroadcaster::class,
            'mercure.tracy.panel' => MercurePanel::class,
            'latte.templatePathResolver' => TemplatePathResolver::class,
            'mercure.hubsConfiguration' => ConfigurationRegistry::class,
        ];

        foreach ($toTest as $serviceAlias => $expectedType) {
            $service = $container->getService($serviceAlias);
            Assert::type($expectedType, $service);
        }

        // the concrete hub class is only known at runtime, the declared type is HubInterface
        self::assertTypeNotFound($container, [Hub::class]);
        self::assertNotAutowired($container, array_values(array_diff(array_unique(array_values($toTest)), [Hub::class])));
    }

    public function testDebuggerFollowsTheDebugModeUnlessSet(): void
    {
        $neon = '
        mercure:
            url: /.well-known/mercure
            jwt:
                key: jwt-secret
        ';

        Assert::true($this->createContainer($neon, debug: true)->hasService('mercure.tracy.panel'));
        Assert::false($this->createContainer($neon . "\n            debugger: false", debug: true)->hasService('mercure.tracy.panel'));
        Assert::true($this->createContainer($neon)->hasService('mercure.broadcaster.default.plain'));
        Assert::false($this->createContainer($neon)->hasService('mercure.broadcaster.default.traceable'));
    }

    public function testTopicsDeclareTheTopicAuthorizer(): void
    {
        $single = $this->createContainer('
        mercure:
            url: /.well-known/mercure
            jwt:
                key: jwt-secret
            topics: [news, "room/*"]
        ')->getByType(TopicAuthorizer::class);
        Assert::type(AllowedTopics::class, $single);
        Assert::true($single->isAllowed('room/42'));
        Assert::false($single->isAllowed('user/1'));

        // one service for every hub: their lists add up
        $several = $this->createContainer('
        mercure:
            one:
                url: /hub1
                jwt: {key: jwt-secret}
                topics: [news]
            two:
                url: /hub2
                jwt: {key: jwt-secret}
                topics: ["room/*", news]
        ')->getByType(TopicAuthorizer::class);
        Assert::true($several->isAllowed('news'));
        Assert::true($several->isAllowed('room/42'));

        Assert::null($this->createContainer('
        mercure:
            url: /.well-known/mercure
            jwt:
                key: jwt-secret
        ')->getByType(TopicAuthorizer::class, false), 'no topics, no service');
    }

    public function testTopicsAndAnotherTopicAuthorizerAreRefused(): void
    {
        Assert::exception(
            fn (): Container => $this->createContainer('
            services:
                - Raneomik\NetteRealtimeContracts\Topic\AllowedTopics([mine])

            mercure:
                url: /.well-known/mercure
                jwt:
                    key: jwt-secret
                topics: [news]
            '),
            InvalidConfigurationException::class,
            "~'mercure: topics' declares a .+TopicAuthorizer, but there is another one~",
        );
    }

    public function testHotReloadUrlReachesThePanel(): void
    {
        $neon = '
        mercure:
            jwt:
                key: jwt-secret
        ';
        $scripts = static function (Container $container): array {
            $panel = $container->getService('mercure.tracy.panel');
            $loader = (new \ReflectionProperty($panel, 'customScriptsLoader'))->getValue($panel);
            \assert($loader instanceof CustomScriptsLoader);

            return $loader->scripts([], 'icon');
        };

        unset($_SERVER['FRANKENPHP_HOT_RELOAD']);
        Assert::same([], $scripts($this->createContainer($neon, debug: true)));

        // read at runtime: a container compiled without it follows the environment
        $_SERVER['FRANKENPHP_HOT_RELOAD'] = 'https://from-env.example.com';
        Assert::contains('https://from-env.example.com', $scripts($this->createContainer($neon, debug: true))[0] ?? '');
        unset($_SERVER['FRANKENPHP_HOT_RELOAD']);
    }

    public function testCompilationWithCustomJwtImplementation(): void
    {
        $dummyClass = DummyJwtFactory::class;

        $container = $this->createContainer("
        mercure:
            url: /.well-known/mercure
            jwt:
                key: jwt-secret
                factory: {$dummyClass}
        ");

        $toTest = [
            'mercure.sf.hub.default' => HubInterface::class,
            'mercure.broadcaster.default.plain' => PlainBroadcaster::class,
            'mercure.broadcasters' => Broadcasters::class,
        ];

        foreach ($toTest as $serviceAlias => $expectedType) {
            $service = $container->getService($serviceAlias);
            Assert::type($expectedType, $service);
        }

        /** @var Bar $tracyBar */
        $tracyBar = $container->getService('tracy.bar');
        Assert::falsey($tracyBar->getPanel('mercure'));
    }
}

(new MercureExtensionTest())->run();
