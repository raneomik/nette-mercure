<?php

declare(strict_types=1);

namespace Raneomik\NetteMercure\Core\Publish;

use Nette\Utils\Json;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

final class PlainBroadcaster implements HubBroadcaster
{
    /**
     * @var array<string, mixed>
     */
    private array $lastOptions = [];

    public function __construct(
        private readonly HubInterface $hub,
    ) {
    }

    #[\Override]
    public function hub(): HubInterface
    {
        return $this->hub;
    }

    #[\Override]
    public function lastOptions(): array
    {
        return $this->lastOptions;
    }

    #[\Override]
    public function broadcast(
        array|string $topics,
        array|object|string $data,
        array $options = [],
        ?string $template = null,
    ): string {
        $data = \is_string($data)
            ? $data
            : Json::encode($data);

        $update = new Update(
            $topics,
            $data,
            (bool) ($options['private'] ?? false),
            $options['sse_id'] ?? null,
            $options['sse_type'] ?? null,
            $options['sse_retry'] ?? null,
        );

        $this->lastOptions = $options + [
            'rendered_data' => $data,
        ];

        return $this->hub->publish($update);
    }
}
