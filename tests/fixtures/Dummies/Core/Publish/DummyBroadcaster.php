<?php

declare(strict_types=1);

namespace Tests\Fixtures\Dummies\Core\Publish;

use Raneomik\NetteMercure\Core\Publish\HubBroadcaster;
use Symfony\Component\Mercure\HubInterface;

final readonly class DummyBroadcaster implements HubBroadcaster
{
    /**
     * @var \Closure(mixed...): string
     */
    private \Closure $publisher;

    /**
     * @param callable(mixed...): string $publisher
     */
    public function __construct(
        private HubInterface $hub,
        callable $publisher,
    ) {
        $this->publisher = $publisher(...);
    }

    public function hub(): HubInterface
    {
        return $this->hub;
    }

    public function lastOptions(): array
    {
        return [];
    }

    public function broadcast(array|string $topics, object|array|string $data, array $options = [], ?string $template = null): string
    {
        return ($this->publisher)(
            $topics,
            $data,
            $options,
            $template,
        );
    }
}
