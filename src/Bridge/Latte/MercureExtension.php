<?php

declare(strict_types=1);

namespace Raneomik\NetteMercure\Bridge\Latte;

use Latte\Extension;
use Raneomik\NetteMercure\Bridge\Latte\Function\Mercure;
use Raneomik\NetteMercure\Bridge\Latte\Function\MercureJWTToken;
use Raneomik\NetteMercure\Core\Localization\TopicLocalizer;
use Raneomik\NetteMercure\Core\Publish\Broadcasters;
use Raneomik\NetteMercure\Core\Subscribe\JWTProvider;

final class MercureExtension extends Extension
{
    private readonly Mercure $mercureFunction;

    private readonly MercureJWTToken $JWTTokenFunction;

    /**
     * @param \Closure(): Broadcasters $broadcastersLoader
     */
    public function __construct(
        JWTProvider $jwtProvider,
        \Closure $broadcastersLoader,
        ?TopicLocalizer $topicLocalizer = null,
    ) {
        $this->mercureFunction = Mercure::build($broadcastersLoader, $topicLocalizer);
        $this->JWTTokenFunction = MercureJWTToken::build($jwtProvider, $topicLocalizer);
    }

    /**
     * @return array{
     *      mercure: Mercure,
     *      mercureJWTToken: MercureJWTToken,
     * }
     */
    #[\Override]
    public function getFunctions(): array
    {
        return [
            'mercure' => $this->mercureFunction,
            'mercureJWTToken' => $this->JWTTokenFunction,
        ];
    }
}
