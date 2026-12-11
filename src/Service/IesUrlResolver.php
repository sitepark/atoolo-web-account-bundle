<?php

declare(strict_types=1);

namespace Atoolo\WebAccount\Service;

use Atoolo\Resource\ResourceChannel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class IesUrlResolver
{
    /**
     * Tenant attribute the IES 3 writes into the `context.php`: the context path under which
     * it serves the client's APIs, `""` with one enabled client, `"/<anchor>"` with several.
     * IES 4 and later serve the APIs at the root and do not write it.
     */
    public const CONTEXT_PATH_ATTRIBUTE = 'contextPath';

    public function __construct(
        #[Autowire(service: 'atoolo_resource.resource_channel')]
        private readonly ResourceChannel $resourceChannel,
        #[Autowire('%env(default::IES_SCHEME)%')]
        private readonly ?string $iesScheme,
        #[Autowire('%env(default::IES_HOST)%')]
        private readonly ?string $iesHost,
        #[Autowire('%env(default::IES_PORT)%')]
        private readonly ?string $iesPort,
    ) {}

    public function getBaseUrl(): string
    {
        return $this->getHostUrl() . $this->getContextPath();
    }

    private function getHostUrl(): string
    {
        if ($this->iesHost) {
            $scheme = $this->iesScheme ?: 'https';
            $port = $this->iesPort ? ':' . $this->iesPort : '';
            return sprintf('%s://%s%s', $scheme, $this->iesHost, $port);
        }

        return 'https://' . $this->resourceChannel->tenant->host;
    }

    private function getContextPath(): string
    {
        $contextPath = trim(
            $this->resourceChannel->tenant->attributes->getString(self::CONTEXT_PATH_ATTRIBUTE),
            '/',
        );

        return $contextPath === '' ? '' : '/' . $contextPath;
    }
}
