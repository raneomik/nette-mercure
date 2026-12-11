<?php

declare(strict_types=1);

namespace Raneomik\NetteMercure\Core\Publish\Latte;

use Latte\Attributes\TemplateFilter;
use Latte\Attributes\TemplateFunction;
use Latte\Engine;
use Nette\Application\LinkGenerator;
use Raneomik\NetteMercure\Core\Publish\HubBroadcaster;
use Symfony\Component\Mercure\HubInterface;

final readonly class TemplatingBroadcaster implements HubBroadcaster
{
    public function __construct(
        private HubBroadcaster $decorated,
        private TemplatePathResolver $templatePathResolver,
        private Engine $latte,
        ?LinkGenerator $linkGenerator = null,
    ) {
        if ($linkGenerator instanceof LinkGenerator) {
            $links = new BroadcastLinks($linkGenerator);
            $this->latte
                ->addProvider('uiControl', $links)
                ->addProvider('uiPresenter', $links)
            ;
        }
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

    #[\Override]
    public function broadcast(
        array|string $topics,
        array|object|string $data,
        array $options = [],
        ?string $template = null,
    ): string {
        if (null === $template) {
            return $this->decorated->broadcast($topics, $data, $options);
        }

        if (\is_object($data)) {
            $this->registerTemplateHelpers($data);
            $data = get_object_vars($data);
        }

        $data = \is_string($data)
            ? [
                'data' => $data,
            ]
            : $data;

        $contentType = $this->resolveContentType($template);
        $action = $this->resolveAction($options['action'] ?? null);
        $options['rendered_data'] = $renderedData = $this->latte->renderToString(
            $options['template'] = $this->templatePathResolver->resolve($template),
            $data + [
                'contentType' => $contentType->value,
                'target' => $options['target'] ?? null,
            ],
            $action?->value,
        );

        if (ContentType::TurboStream === $contentType) {
            $options['sse_type'] = 'turbo-stream';
        }

        return $this->decorated->broadcast(
            $topics,
            $renderedData,
            $options,
        );
    }

    /**
     *  #[TemplateFilter] / #[TemplateFunction] support for provided element
     */
    private function registerTemplateHelpers(object $parameters): void
    {
        // matched by name, without autoloading: no match on a Latte that predates the attributes
        foreach ((new \ReflectionObject($parameters))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ([] !== $method->getAttributes(TemplateFilter::class)) {
                $this->latte->addFilter($method->name, $method->getClosure($parameters));
            }

            if ([] !== $method->getAttributes(TemplateFunction::class)) {
                $this->latte->addFunction($method->name, $method->getClosure($parameters));
            }
        }
    }

    private function resolveContentType(string $template): ContentType
    {
        if (
            str_ends_with($template, 'Stream.latte')
            || str_ends_with($template, '.stream.latte')
        ) {
            return ContentType::TurboStream;
        }

        if (str_ends_with($template, '.json.latte')) {
            return ContentType::Json;
        }

        return ContentType::Html;
    }

    private function resolveAction(string|TurboStreamAction|null $action): ?TurboStreamAction
    {
        return match (true) {
            \is_string($action) => TurboStreamAction::from($action),
            $action instanceof TurboStreamAction => $action,
            default => null,
        };
    }
}
