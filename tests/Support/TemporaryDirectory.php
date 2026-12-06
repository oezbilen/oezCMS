<?php

declare(strict_types=1);

namespace OezCMS\Tests\Support;

use RuntimeException;

/**
 * A directory of its own for a test that works with files, and its removal.
 */
final class TemporaryDirectory
{
    /**
     * Returns the resolved path, so a test can compare it with paths that code
     * under test resolved itself, even where the system's temporary directory
     * is reached through a link.
     */
    public static function create(string $prefix): string
    {
        $path = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(8));

        if (!mkdir($path, 0700)) {
            throw new RuntimeException(sprintf('Unable to create temporary directory "%s".', $path));
        }

        $resolved = realpath($path);

        if (false === $resolved) {
            throw new RuntimeException(sprintf('Unable to resolve temporary directory "%s".', $path));
        }

        return $resolved;
    }

    /**
     * Removes a directory and everything in it. A symbolic link is removed as
     * a link and never followed, so a test that links to a directory outside
     * its own cannot have that directory emptied.
     */
    public static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        $entries = scandir($path);

        if (false === $entries) {
            throw new RuntimeException(sprintf('Unable to read temporary directory "%s".', $path));
        }

        foreach ($entries as $entry) {
            if ('.' !== $entry && '..' !== $entry) {
                self::remove($path . '/' . $entry);
            }
        }

        rmdir($path);
    }
}
