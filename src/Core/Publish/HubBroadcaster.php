<?php

declare(strict_types=1);

namespace Raneomik\NetteMercure\Core\Publish;

use Raneomik\NetteMercure\Broadcaster;
use Symfony\Component\Mercure\HubInterface;

/**
 * @internal the broadcaster of one hub, as its decorators chain it: the application types against Broadcaster
 */
interface HubBroadcaster extends Broadcaster
{
    public function hub(): HubInterface;

    /**
     * The options of the last publication, completed by the chain ("template" resolved, "rendered_data"): for the trace.
     *
     * @return array<string, mixed>
     */
    public function lastOptions(): array;
}
