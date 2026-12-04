<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Config;

use LiveUX\FileManager\Cache\ArrayCache;
use LiveUX\FileManager\Cache\CacheInterface;
use LiveUX\FileManager\Event\EventDispatcherInterface;
use LiveUX\FileManager\Event\SimpleEventDispatcher;
use LiveUX\FileManager\Security\AuthorizerInterface;
use LiveUX\FileManager\Security\CsrfProviderInterface;
use LiveUX\FileManager\Security\NativeSessionCsrfProvider;

final readonly class FileManagerConfig
{
    /**
     * @param list<VolumeConfig> $volumes
     * @param list<string>       $uploadAllow
     * @param list<string>       $uploadDeny
     */
    public function __construct(
        public array $volumes,
        public string $baseUrl = '/_liveux-file-manager',
        public bool $csrfRequired = true,
        public bool $trashEnabled = true,
        public int $uploadMaxSizeBytes = 10_485_760,
        public array $uploadAllow = [],
        public array $uploadDeny = [],
        public string $shareSecret = '',
        public string $defaultLocale = 'en',
        public ?string $thumbnailCacheDir = null,
        public ?AuthorizerInterface $authorizer = null,
        public ?CsrfProviderInterface $csrfProvider = null,
        public ?EventDispatcherInterface $eventDispatcher = null,
        public ?CacheInterface $cache = null,
    ) {
    }

    public function resolveCsrfProvider(): CsrfProviderInterface
    {
        return $this->csrfProvider ?? new NativeSessionCsrfProvider();
    }

    public function resolveEventDispatcher(): EventDispatcherInterface
    {
        return $this->eventDispatcher ?? new SimpleEventDispatcher();
    }

    public function resolveCache(): CacheInterface
    {
        return $this->cache ?? new ArrayCache();
    }
}
