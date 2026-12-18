<?php

declare(strict_types=1);

namespace Tests\Unit\Raneomik\NetteMercure\Bridge\Latte;

require \dirname(__DIR__, 3) . '/bootstrap.php';

use Raneomik\NetteMercure\Bridge\Latte\Function\Mercure;
use Raneomik\NetteMercure\Bridge\Latte\Function\MercureJWTToken;
use Raneomik\NetteMercure\Bridge\Latte\MercureExtension;
use Raneomik\NetteMercure\Core\Publish\Broadcasters;
use Raneomik\NetteMercure\Core\Publish\PlainBroadcaster;
use Symfony\Component\Mercure\Exception\InvalidArgumentException;
use Symfony\Component\Mercure\ProtocolVersion;
use Tester\Assert;
use Tester\Attributes\DataProvider;
use Tester\TestCase;
use Tests\Fixtures\Dummies\Core\MockHubFactory;
use Tests\Fixtures\Dummies\Core\Subscribe\DummyJwtProvider;

/**
 * @testCase
 */
final class MercureExtensionTest extends TestCase
{
    private static Broadcasters $broadcasters;

    private static MercureExtension $extension;

    protected function setUp(): void
    {
        self::$broadcasters ??= new Broadcasters([
            'test' => new PlainBroadcaster(
                MockHubFactory::create(
                    'http://hub.example.com',
                    protocolVersion: ProtocolVersion::Legacy,
                ),
            ),
            'v1' => new PlainBroadcaster(
                MockHubFactory::create('http://v1.example.com'),
            ),
        ]);

        self::$extension ??= new MercureExtension(
            new DummyJwtProvider(),
            static fn (): Broadcasters => self::$broadcasters,
        );
    }

    /**
     * @return iterable<string, array{
     *     topics: mixed,
     *     hub: ?string,
     *     options: array<string, mixed>,
     *     expected: string,
     * }>
     */
    public function provideUrls(): iterable
    {
        yield 'legacy, lastEventId' => [
            'topics' => 'test',
            'hub' => 'test',
            'options' => [
                'lastEventId' => '123',
            ],
            'expected' => 'http://hub.example.com?topic=test&lastEventID=123',
        ];

        yield 'legacy, "exact" matcher' => [
            'topics' => [
                'exact' => ['test'],
            ],
            'hub' => 'test',
            'options' => [
                'lastEventId' => '123',
            ],
            'expected' => 'http://hub.example.com?topic=test&lastEventID=123',
        ];

        yield 'no topic' => [
            'topics' => null,
            'hub' => 'test',
            'options' => [
                'lastEventId' => '123',
            ],
            'expected' => 'http://hub.example.com?lastEventID=123',
        ];

        yield '1.0, matcher type' => [
            'topics' => [
                'urlpattern' => ['foo', 'bar'],
            ],
            'hub' => 'v1',
            'options' => [
                'lastEventId' => '987',
            ],
            'expected' => 'http://v1.example.com?match_urlpattern=foo&match_urlpattern=bar&lastEventID=987',
        ];

        yield 'hub from options' => [
            'topics' => 'test',
            'hub' => null,
            'options' => [
                'hub' => 'v1',
            ],
            'expected' => 'http://v1.example.com?match=test',
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideUrls')]
    public function testMercure(mixed $topics, ?string $hub, array $options, string $expected): void
    {
        Assert::same($expected, $this->function('mercure')($topics, $hub, $options));
    }

    /**
     * @return iterable<string, array{
     *     topics: mixed,
     *     hub: string,
     *     message: string,
     * }>
     */
    public function provideInvalidTopics(): iterable
    {
        yield '1.0, integer matcher key' => [
            'topics' => [
                67 => ['foo', 'bar'],
            ],
            'hub' => 'v1',
            'message' => '~Topics must be either a flat list of exact topics or an associative array~',
        ];

        yield 'legacy, non "exact" matcher' => [
            'topics' => [
                'test' => 'test',
            ],
            'hub' => 'test',
            'message' => '~require the Mercure protocol 1.0~',
        ];

        yield 'nested topics' => [
            'topics' => [['test']],
            'hub' => 'v1',
            'message' => '~Topics must be strings~',
        ];
    }

    #[DataProvider('provideInvalidTopics')]
    public function testMercureInvalidTopics(mixed $topics, string $hub, string $message): void
    {
        $mercure = $this->function('mercure');

        Assert::exception(static fn (): string => $mercure($topics, $hub), InvalidArgumentException::class, $message);
    }

    /**
     * @return iterable<string, array{
     *     subscribe: mixed,
     *     hub: ?string,
     *     expected: string,
     * }>
     */
    public function provideJwtTokens(): iterable
    {
        yield 'default grants' => [
            'subscribe' => ['*'],
            'hub' => null,
            'expected' => 'dummy-jwt-token-test-provider-token-*-',
        ];

        yield 'topics' => [
            'subscribe' => ['foo', 'bar'],
            'hub' => null,
            'expected' => 'dummy-jwt-token-test-provider-token-foo|bar-',
        ];

        yield '1.0, matcher map' => [
            'subscribe' => [
                'test' => ['foo', 'bar'],
            ],
            'hub' => 'v1',
            'expected' => 'dummy-jwt-token-test-provider-token-foo|bar-',
        ];

        yield '1.0, matcher string' => [
            'subscribe' => [
                'urlpattern' => 'test',
            ],
            'hub' => 'v1',
            'expected' => 'dummy-jwt-token-test-provider-token-test-',
        ];
    }

    #[DataProvider('provideJwtTokens')]
    public function testMercureJWTToken(mixed $subscribe, ?string $hub, string $expected): void
    {
        $token = $this->function('mercureJWTToken');

        Assert::same($expected, $token($subscribe, [], $hub));
    }

    public function testMercureJWTTokenDefaultSubscribeIsWildcard(): void
    {
        Assert::same(
            'dummy-jwt-token-test-provider-token-*-',
            ($this->function('mercureJWTToken'))(),
        );
    }

    private function function(string $name): Mercure|MercureJWTToken
    {
        return self::$extension->getFunctions()[$name];
    }
}

(new MercureExtensionTest())->run();
