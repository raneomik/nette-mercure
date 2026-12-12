<?php

declare(strict_types=1);

namespace Raneomik\NetteMercure\Core\Publish;

use Raneomik\NetteMercure\Core\Localization\TopicLocalizer;
use Raneomik\NetteMercure\Exception\BroadcastException;
use Raneomik\NetteRealtimeContracts\Locale\LocaleSwitcher;
use Raneomik\NetteRealtimeContracts\Locale\PerLocale;
use Symfony\Component\Mercure\HubInterface;

/**
 * Broadcaster of a "localized" hub: a templated publication is rendered once per locale, each rendering published
 * on the topics suffixed with its locale ("room/42/fr"); a page subscribes to its own locale only.
 * Untemplated data is not language-specific: one publication, on the topics of every locale.
 * The data is built once: its PerLocale values are resolved in each rendering's locale.
 *
 * Options: "locales" narrows the locales rendered (those of a room's players), "locale" renders a single one
 * (a private message in its recipient's language). Both default to every locale of the switcher.
 */
final readonly class LocalizedBroadcaster implements HubBroadcaster
{
    public function __construct(
        private HubBroadcaster $decorated,
        private LocaleSwitcher $switcher,
    ) {
    }

    /**
     * The broadcaster rendering each locale: the Tracy panel reads its traces through it.
     */
    public function decorated(): HubBroadcaster
    {
        return $this->decorated;
    }

    #[\Override]
    public function hub(): HubInterface
    {
        return $this->decorated->hub();
    }

    #[\Override]
    public function lastOptions(): array
    {
        return $this->decorated->lastOptions();
    }

    /*
     * @return string the id of the publication in the current locale (or of the first one rendered)
     */
    #[\Override]
    public function broadcast(
        array|string $topics,
        array|object|string $data,
        array $options = [],
        ?string $template = null,
    ): string {
        $locales = $this->locales($options);
        unset($options['locales']);

        $topics = array_values((array) $topics);

        if (null === $template) {
            if (\is_array($data) && self::hasPerLocale($data)) {
                throw new BroadcastException('PerLocale values need a template: an untemplated publication is published once, for every locale.');
            }

            $localized = [];
            foreach ($locales as $locale) {
                array_push($localized, ...TopicLocalizer::suffixList($topics, $locale));
            }

            return $this->decorated->broadcast($localized, $data, $options);
        }

        $ids = [];
        foreach ($locales as $locale) {
            $ids[$locale] = $this->switcher->inLocale(
                $locale,
                fn (): string => $this->decorated->broadcast(
                    TopicLocalizer::suffixList($topics, $locale),
                    \is_array($data) ? PerLocale::resolve($data, $locale) : $data,
                    [
                        'locale' => $locale,
                    ] + $options,
                    $template,
                ),
            );
        }

        return $ids[$this->switcher->current()] ?? (string) reset($ids);
    }

    /**
     * @param array<mixed> $data
     */
    private static function hasPerLocale(array $data): bool
    {
        foreach ($data as $value) {
            if ($value instanceof PerLocale || (\is_array($value) && self::hasPerLocale($value))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return list<string>
     */
    private function locales(array $options): array
    {
        $known = $this->switcher->locales();

        /** @var string[] $requested */
        $requested = (array) ($options['locale'] ?? $options['locales'] ?? $known);
        $unknown = array_diff($requested, $known);

        if ([] !== $unknown) {
            throw new BroadcastException(\sprintf('Unknown locale(s) "%s": expected one of "%s".', implode('", "', $unknown), implode('", "', $known)));
        }

        if ([] === $requested) {
            throw new BroadcastException('A localized publication needs at least one locale.');
        }

        return array_values(array_unique($requested));
    }
}
