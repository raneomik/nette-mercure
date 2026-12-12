<?php

declare(strict_types=1);

namespace Raneomik\NetteMercure\Bridge\DI\Dependency;

use Nette\DI\ContainerBuilder;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\Http\Request;
use Nette\Http\Response;
use Raneomik\NetteMercure\Bridge\DI\MercureExtension;
use Raneomik\NetteMercure\Core\Discovery;
use Raneomik\NetteMercure\Core\Subscribe\Authorization;
use Raneomik\NetteMercure\Core\Subscribe\CookieAuthorization;
use Raneomik\NetteMercure\Core\Subscribe\HubJWTProvider;
use Raneomik\NetteMercure\Core\Subscribe\HubSubscriber;
use Raneomik\NetteMercure\Core\Subscribe\JWTProvider;
use Raneomik\NetteMercure\Subscriber;

final readonly class SubscribersDefiner
{
    private ContainerBuilder $builder;

    public function __construct(
        private MercureExtension $extension,
    ) {
        $this->builder = $extension->getContainerBuilder();
    }

    public function defineSubscriptionComponents(): void
    {
        /** @var false|ServiceDefinition $appDef */
        $appDef = $this->builder->hasDefinition('application.application')
            ? $this->builder->getDefinition('application.application')
            : false;

        if (false === $appDef) {
            return;
        }

        $jwtProviderDef = $this->builder->addDefinition($this->extension->prefix('jwtProvider'))
            ->setType(JWTProvider::class)
            ->setCreator(HubJWTProvider::class)
            ->setArguments([
                $this->builder->getDefinition($this->extension->prefix('symfony.hub.registry')),
                '@' . $this->extension->prefix('hubsConfiguration'),
            ])
            ->setAutowired()
        ;

        $requestDef = $this->builder->getDefinitionByType(Request::class);
        $responseDef = $this->builder->getDefinitionByType(Response::class);

        $topicLocalizer = $this->builder->hasDefinition($name = $this->extension->prefix('topicLocalizer'))
            ? '@' . $name
            : null;

        $this->builder->addDefinition($this->extension->prefix('authorization'))
            ->setType(Authorization::class)
            ->setCreator(CookieAuthorization::class)
            ->setArguments([
                $jwtProviderDef,
                $requestDef,
                $responseDef,
                '@' . $this->extension->prefix('hubsConfiguration'),
                'topicLocalizer' => $topicLocalizer,
            ])
            ->setAutowired()
        ;

        $discoveryDef = $this->builder->addDefinition($this->extension->prefix('discovery'))
            ->setType(Discovery::class)
            ->setCreator(Discovery::class)
            ->setArguments([
                $this->builder->getDefinition($this->extension->prefix('symfony.links.headerSerializer')),
                $requestDef,
                $responseDef,
                '@' . $this->extension->prefix('hubsConfiguration'),
            ])
            ->setAutowired()
        ;

        $this->builder->addDefinition($this->extension->prefix('subscriber'))
            ->setType(Subscriber::class)
            ->setCreator(HubSubscriber::class)
            ->setArguments([
                $jwtProviderDef,
                '@' . $this->extension->prefix('hubsConfiguration'),
                $topicLocalizer,
            ])
            ->setAutowired()
        ;

        $appDef->addSetup('?->onRequest[] = fn() => ?->addLinkFromCurrentRequest()', [
            '@self',
            $discoveryDef,
        ]);
    }
}
