<?php

declare(strict_types=1);

namespace Raneomik\NetteMercure\Core\Publish;

use Raneomik\NetteMercure\Broadcaster;
use Raneomik\NetteMercure\Exception\BroadcastException;
use Symfony\Component\Mercure\HubInterface;

/**
 * @implements \IteratorAggregate<string, HubBroadcaster>
 * @implements \ArrayAccess<string, HubBroadcaster>
 */
final readonly class Broadcasters implements Broadcaster, \ArrayAccess, \IteratorAggregate
{
    /**
     * @param array<string, HubBroadcaster> $broadcasters
     */
    public function __construct(
        private iterable $broadcasters,
    ) {
    }

    /**
     * The hub of that name, the first one by default.
     */
    public function hub(?string $name = null): HubInterface
    {
        return (null === $name ? $this->first() : $this->getHub($name))
            ->hub();
    }

    #[\Override]
    public function broadcast(
        array|string $topics,
        array|object|string $data,
        array $options = [],
        ?string $template = null,
    ): string {
        $hub = $options['hub'] ?? null;

        if ('*' !== $hub) {
            return (null === $hub ? $this->first() : $this->getHub($hub))
                ->broadcast($topics, $data, $options, $template)
            ;
        }

        $publishId = [];
        foreach ($this->broadcasters as $broadcaster) {
            $publishId[] = $broadcaster->broadcast($topics, $data, $options, $template);
        }

        return implode(';', $publishId);
    }

    public function count(): int
    {
        return \count($this->broadcasters);
    }

    private function first(): HubBroadcaster
    {
        foreach ($this->broadcasters as $broadcaster) {
            return $broadcaster;
        }

        throw new BroadcastException('No broadcaster defined.');
    }

    public function offsetGet(mixed $offset): HubBroadcaster
    {
        return $this->broadcasters[$offset] ?? $this->first();
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->broadcasters[$offset]);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('Cannot modify readonly collection.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('Cannot modify readonly collection.');
    }

    private function getHub(string $name): HubBroadcaster
    {
        if (false === $this->offsetExists($name)) {
            throw new BroadcastException(\sprintf('The hub "%s" is not defined.', $name));
        }

        return $this[$name];
    }

    public function getIterator(): \Traversable
    {
        yield from $this->broadcasters;
    }
}
