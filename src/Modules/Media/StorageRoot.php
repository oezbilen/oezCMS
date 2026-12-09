<?php

declare(strict_types=1);

namespace OezCMS\Modules\Media;

use OezCMS\Modules\Media\Api\MediaStorageException;

/**
 * The directory stored files live in, resolved and checked once (ADR 0016).
 *
 * The configured path is resolved with every symbolic link and every ".."
 * followed, and only the result is used afterwards. The checks run on that
 * result rather than on the text that names it, so no link and no detour
 * changes what they see.
 *
 * The root and the application directory must not overlap (SEC-61). Neither
 * may lie inside the other, which keeps stored files out of public/ and out
 * of reach of a deployment that replaces or cleans the application directory.
 *
 * The root must not be writable by every user, and no directory above it may
 * be unless its sticky bit is set (SEC-65). Every later access walks the path
 * again, and PHP cannot open a path without following links, so whoever could
 * replace a part of it could send the store's writes elsewhere. Permissions
 * prevent that, and they are checked here once.
 *
 * The root is not created here. A mistyped path would otherwise create a
 * storage directory wherever it happened to point.
 */
final class StorageRoot
{
    public const string VARIABLE = 'MEDIA_STORAGE_PATH';

    private const int WRITABLE_BY_OTHERS = 0002;
    private const int STICKY = 01000;

    private function __construct(private readonly string $path)
    {
    }

    public static function resolve(?string $configured, string $applicationRoot): self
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

        $resolvedApplicationRoot = realpath($applicationRoot);

        if (false === $resolvedApplicationRoot) {
            throw new MediaStorageException(
                sprintf('Application directory "%s" does not exist.', $applicationRoot),
            );
        }

        if (
            self::isWithin($resolved, $resolvedApplicationRoot)
            || self::isWithin($resolvedApplicationRoot, $resolved)
        ) {
            throw new MediaStorageException(
                sprintf(
                    '%s "%s" resolves to "%s", which overlaps the application directory "%s".',
                    self::VARIABLE,
                    $configured,
                    $resolved,
                    $resolvedApplicationRoot,
                ),
            );
        }

        self::refuseWritableByEveryUser($configured, $resolved);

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
     * The sticky bit keeps others from renaming an entry they do not own, so
     * it protects a directory above the root. It does not protect the root
     * itself, where anyone could still create the directories the store is
     * about to, as links to wherever they like.
     */
    private static function refuseWritableByEveryUser(string $configured, string $resolved): void
    {
        clearstatcache();

        if (0 !== (self::permissions($resolved) & self::WRITABLE_BY_OTHERS)) {
            throw new MediaStorageException(
                sprintf(
                    '%s "%s" resolves to "%s", which every user can write to.',
                    self::VARIABLE,
                    $configured,
                    $resolved,
                ),
            );
        }

        // The root is never "/" itself, since "/" contains the application
        // directory, so this reaches "/" and stops there.
        $directory = $resolved;

        while ('/' !== $directory) {
            $directory = dirname($directory);
            $permissions = self::permissions($directory);

            if (0 !== ($permissions & self::WRITABLE_BY_OTHERS) && 0 === ($permissions & self::STICKY)) {
                throw new MediaStorageException(
                    sprintf(
                        '%s "%s" resolves to "%s" below "%s", which every user can write to without the sticky bit.',
                        self::VARIABLE,
                        $configured,
                        $resolved,
                        $directory,
                    ),
                );
            }
        }
    }

    private static function permissions(string $path): int
    {
        $permissions = fileperms($path);

        if (false === $permissions) {
            throw new MediaStorageException(sprintf('Unable to read the permissions of "%s".', $path));
        }

        return $permissions;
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
