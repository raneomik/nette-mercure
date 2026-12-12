<?php

declare(strict_types=1);

namespace Raneomik\NetteMercure;

use Raneomik\NetteMercure\Core\Publish\Latte\TurboStreamAction;

interface Broadcaster
{
    /**
     * @param string|string[] $topics
     * @param array<string, mixed>|object|string $data
     * @param array{
     *     hub?: string,
     *     private?: bool,
     *     action?: string|TurboStreamAction,
     *     target?: string,
     *     sse_id?: string,
     *     sse_type?: string,
     *     sse_retry?: int,
     *     locale?: string,
     *     locales?: string[],
     * } $options "hub": a hub name, "*" for every hub (default: the first one);
     *            "locale" / "locales": on a localized hub, the locale(s) to render (default: every locale)
     *
     * @return string the id of the publication ("id1;id2" for every hub)
     */
    public function broadcast(
        array|string $topics,
        array|object|string $data,
        array $options = [],
        ?string $template = null,
    ): string;
}
