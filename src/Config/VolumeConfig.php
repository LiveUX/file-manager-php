<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Config;

use LiveUX\FileManager\Storage\StorageAdapterInterface;

final readonly class VolumeConfig
{
    public function __construct(
        public string $name,
        public string $label,
        public string $root = '',
        public ?string $urlPrefix = null,
        public int $maxStorageBytes = 0,
        public bool $readOnly = false,
        public bool $network = false,
        public ?string $icon = null,
        public ?StorageAdapterInterface $adapter = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toFrontendArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'driver' => $this->network ? 'Cloud' : 'LocalFileSystem',
            'network' => $this->network,
            'icon' => $this->icon ?? ($this->network ? 'cloud' : 'disk'),
        ];
    }
}
