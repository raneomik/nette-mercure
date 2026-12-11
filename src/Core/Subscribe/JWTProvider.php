<?php

declare(strict_types=1);

namespace Raneomik\NetteMercure\Core\Subscribe;

use Lcobucci\JWT\Token\RegisteredClaims;
use Raneomik\NetteMercure\Core\Subscribe\Value\JWTToken;
use Symfony\Component\Mercure\Jwt\Grant;

interface JWTProvider
{
    /**
     * Provides JWT token for the given hub.
     *
     * @param null|string $hub the hub to generate the token for
     * @param array<array<string,string|string[]>>|array<string, string|string[]>|Grant[]|string|string[] $subscribedTopics a list of topics that the authorization cookie will allow subscribing to
     * @param array<string, mixed> $additionalClaims an array of additional claims for the JWT token @see RegisteredClaims
     */
    public function provide(?string $hub = null, array|string $subscribedTopics = [], array $additionalClaims = []): JWTToken;
}
