<?php

declare(strict_types=1);

namespace OezCMS\Modules\Media;

use OezCMS\Modules\Media\Api\MediaStorageException;

/**
 * The directory stored files live in, resolved and checked once (ADR 0016).
 *
 * The configured path is resolved with every symbolic link and every ".."
 * followed, and only the result is used afterwards. The check against the
 * document root runs on that result rather than on the text that names it,
 * so no link and no detour reaches a directory the web server could serve
 * (SEC-61).
 *
 * The document root is resolved the same way where it exists. Before it does,
 * as on an installation without the HTTP layer, its path is compared as given:
 * no existing directory lies below one that is missing.
 *
 * The root is not created here. A mistyped path would otherwise create a
 * storage directory wherever it happened to point.
 */
final class StorageRoot
{
    public const string VARIABLE = 'MEDIA_STORAGE_PATH';

    private function __construct(private readonly string $path)
    {
    }

    public static function resolve(?string $configured, string $documentRoot): self
    {
        if (null === $configured || '' === $configured) {
            throw new MediaStorageException(sprintf('%s is not set.', self::VARIABLE));
        }

        if (!str_starts_with($configured, '/')) {
            throw new MediaStorageException(
                sprintf('%s must be an absolute path, got "%s".', self::VARIABLE, $configured),
            );
        }

        $resolved = realpath($configured);

        if (false === $resolved || !is_dir($resolved)) {
            throw new MediaStorageException(
                sprintf('%s "%s" is not an existing directory.', self::VARIABLE, $configured),
            );
        }

        $resolvedDocumentRoot = realpath($documentRoot);

        if (false === $resolvedDocumentRoot) {
            $resolvedDocumentRoot = $documentRoot;
        }

        if (self::isWithin($resolved, $resolvedDocumentRoot)) {
            throw new MediaStorageException(
                sprintf(
                    '%s "%s" resolves to "%s" inside the document root "%s".',
                    self::VARIABLE,
                    $configured,
                    $resolved,
                    $resolvedDocumentRoot,
                ),
            );
        }

        return new self($resolved);
    }

    /**
     * The resolved path, without a trailing separator.
     */
    public function path(): string
    {
        return $this->path;
    }

    /**
     * Compared by path segment, so /srv/public-media is not inside /srv/public.
     * Both sides end in a separator first, which also makes "/" contain
     * everything.
     */
    private static function isWithin(string $path, string $directory): bool
    {
        return str_starts_with($path . '/', rtrim($directory, '/') . '/');
    }
}
