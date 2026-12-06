<?php

declare(strict_types=1);

namespace OezCMS\Modules\Media;

/**
 * A file copied into the storage root under a temporary name, hashed and
 * measured, and not yet stored under its hash.
 *
 * The path is there to read the staged bytes, to detect their type for
 * instance. Only the FileStore that staged a file commits or discards it.
 */
final readonly class StagedFile
{
    public function __construct(
        public string $path,
        public string $sha256,
        public int $sizeBytes,
    ) {
    }
}
