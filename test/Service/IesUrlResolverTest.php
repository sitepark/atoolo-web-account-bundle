<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Test\Service;

use Atoolo\Resource\ResourceChannel;
use Atoolo\WebAccount\Service\IesUrlResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(IesUrlResolver::class)]
class IesUrlResolverTest extends TestCase
{
    public function testFallbackToResourceChannelHost(): void
    {
        $iesUrlResolver = new IesUrlResolver(
            $this->createResourceChannel(),
            null,
            null,
            null,
        );

        $this->assertEquals('https://test.com', $iesUrlResolver->getBaseUrl());
    }

    public function testWithCustomIesHost(): void
    {
        $iesUrlResolver = new IesUrlResolver(
            $this->createResourceChannel(),
            'https',
            'custom.ies.host',
            '443',
        );

        $this->assertEquals('https://custom.ies.host:443', $iesUrlResolver->getBaseUrl());
    }

    public function testFallbackToResourceChannelHostWithContextPath(): void
    {
        $iesUrlResolver = new IesUrlResolver(
            $this->createResourceChannel('/anchor'),
            null,
            null,
            null,
        );

        $this->assertEquals('https://test.com/anchor', $iesUrlResolver->getBaseUrl());
    }

    public function testWithCustomIesHostAndContextPath(): void
    {
        $iesUrlResolver = new IesUrlResolver(
            $this->createResourceChannel('/anchor'),
            'http',
            'custom.ies.host',
            '8080',
        );

        $this->assertEquals(
            'http://custom.ies.host:8080/anchor',
            $iesUrlResolver->getBaseUrl(),
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function contextPathProvider(): array
    {
        return [
            'root' => ['', 'https://test.com'],
            'slash only' => ['/', 'https://test.com'],
            'leading slash' => ['/anchor', 'https://test.com/anchor'],
            'without slashes' => ['anchor', 'https://test.com/anchor'],
            'trailing slash' => ['/anchor/', 'https://test.com/anchor'],
        ];
    }

    #[DataProvider('contextPathProvider')]
    public function testNormalizesContextPath(string $contextPath, string $expectedUrl): void
    {
        $iesUrlResolver = new IesUrlResolver(
            $this->createResourceChannel($contextPath),
            null,
            null,
            null,
        );

        $this->assertEquals($expectedUrl, $iesUrlResolver->getBaseUrl());
    }

    private function createResourceChannel(?string $contextPath = null): ResourceChannel
    {
        $attributes = $contextPath === null
            ? []
            : [IesUrlResolver::CONTEXT_PATH_ATTRIBUTE => $contextPath];

        return ResourceChannel::create([
            'tenant' => [
                'host' => 'test.com',
                'attributes' => $attributes,
            ],
        ]);
    }
}
