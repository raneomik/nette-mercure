<?php

declare(strict_types=1);

namespace Tests\Fixtures\Dummies\Core;

use Nette\Http\IRequest;
use Nette\Http\UrlScript;

final readonly class DummyRequest implements IRequest
{
    private UrlScript $url;

    /**
     * @param array<string,string> $headers
     */
    public function __construct(
        private array $headers = [],
        private string $method = 'GET',
        string $fromUrl = '/',
    ) {
        $this->url = new UrlScript($fromUrl);
    }

    /**
     * @param array<int, mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        return match ($name) {
            'getReferer' => null,
            'isFrom' => '/' === $this->url->getBaseUrl(),
            default => throw new \BadMethodCallException(\sprintf('Method %s does not exist.', $name)),
        };
    }

    public function getUrl(): UrlScript
    {
        return $this->url;
    }

    /**
     * @return ($key is null ? array<string, mixed> : mixed)
     */
    public function getQuery(?string $key = null): mixed
    {
        return null === $key
            ? $this->url->getQueryParameters()
            : $this->url->getQueryParameter($key);
    }

    /**
     * @return ($key is null ? array{} : null)
     */
    public function getPost(?string $key = null): ?array
    {
        return null === $key ? [] : null;
    }

    public function getFile(string $key): null
    {
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getFiles(): array
    {
        return [];
    }

    public function getCookie(string $key): true
    {
        return true;
    }

    /**
     * @return array<string, string>
     */
    public function getCookies(): array
    {
        return [];
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function isMethod(string $method): bool
    {
        return $method === $this->method;
    }

    public function getHeader(string $header): ?string
    {
        return $this->headers[$header] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function isSecured(): bool
    {
        return false;
    }

    public function isAjax(): bool
    {
        return false;
    }

    public function getRemoteAddress(): ?string
    {
        return null;
    }

    public function getRemoteHost(): ?string
    {
        return null;
    }

    public function getRawBody(): ?string
    {
        return null;
    }
}
