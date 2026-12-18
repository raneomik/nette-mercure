<?php

declare(strict_types=1);

namespace Tests\Fixtures\Dummies\Core;

use Nette\Utils\Json;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\ProtocolVersion;
use Symfony\Component\Mercure\Update;

final class MockHubFactory
{
    /**
     * @param null|callable(Update): string $publisher
     */
    public static function create(
        ?string $url = null,
        ?string $jwtSecret = null,
        ?string $jwtToken = null,
        bool $withoutJWTFactory = false,
        ProtocolVersion $protocolVersion = ProtocolVersion::V1,
        ?callable $publisher = null,
    ): HubInterface {
        return new MockHub(
            $url ?? 'http://hub.example.com',
            new StaticTokenProvider($jwtToken ?? 'dummy-jwt-token'),
            $publisher ?? static fn (Update $update): string => Json::encode([
                'data' => $update->getData(),
                'topics' => $update->getTopics(),
            ] + ($update->getType() ? [
                'sse_type' => $update->getType(),
            ] : [])),
            $withoutJWTFactory ? null : new DummyJwtFactory($jwtSecret ?? 'secret'),
            protocolVersion: $protocolVersion,
        );
    }
}
