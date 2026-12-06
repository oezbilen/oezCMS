<?php

declare(strict_types=1);

namespace OezCMS\Modules\Media;

use OezCMS\Modules\Media\Api\MediaStorageException;
use Throwable;
use WeakMap;

/**
 * Stored file contents, each under the SHA-256 of its bytes (ADR 0016).
 *
 * A file arrives in two steps. stage() copies it into the storage root under a
 * random temporary name and hashes the copy, so the hash, the size and
 * whatever is later read from the staged path describe exactly the bytes that
 * will be stored, whatever happens to the source meanwhile. commit() renames
 * the copy to the path its hash names; discard() removes it instead, so a
 * refused file leaves nothing behind.
 *
 * The path of a stored file is built from its hash and nothing else, and
 * pathOf() refuses anything that is not a SHA-256 in lower-case hex (SEC-60).
 * The hash is always the store's own: only a StagedFile this store created is
 * accepted, and only once.
 *
 * A path that exists is never written again (SEC-63). Its name is its content,
 * so committing the same bytes a second time drops the new copy and leaves
 * the stored file as it is.
 *
 * Files are readable by owner and group only. Directories are accessible by
 * owner and group only, further limited by the umask.
 */
final class FileStore
{
    private const string HASH_PATTERN = '/^[0-9a-f]{64}\z/';
    private const int DIRECTORY_MODE = 0750;
    private const int FILE_MODE = 0640;

    /**
     * Files staged here and neither committed nor discarded yet.
     *
     * @var WeakMap<StagedFile, true>
     */
    private WeakMap $staged;

    public function __construct(private readonly StorageRoot $root)
    {
        $this->staged = new WeakMap();
    }

    public function stage(string $sourcePath): StagedFile
    {
        if (!is_file($sourcePath) || !is_readable($sourcePath)) {
            throw new MediaStorageException(
                sprintf('Source file "%s" does not exist or is not readable.', $sourcePath),
            );
        }

        // A hidden name that is never a hash path, so an integrity check can
        // tell a copy left behind by a crash from a stored file.
        $stagedPath = sprintf('%s/.incoming-%s', $this->root->path(), bin2hex(random_bytes(16)));

        try {
            $file = $this->copyAndMeasure($sourcePath, $stagedPath);
        } catch (Throwable $exception) {
            if (is_file($stagedPath)) {
                unlink($stagedPath);
            }

            throw $exception;
        }

        $this->staged[$file] = true;

        return $file;
    }

    public function commit(StagedFile $file): void
    {
        $this->release($file);

        $target = $this->pathOf($file->sha256);

        if (is_file($target)) {
            $this->remove($file->path);

            return;
        }

        $this->createDirectory(dirname($target, 2));
        $this->createDirectory(dirname($target));

        // Root and target share a filesystem, so the rename is atomic and the
        // path holds the complete file or nothing. Two processes committing
        // the same bytes at once can both reach this point; the later rename
        // then puts an identical file in place, since both carry one hash.
        if (!rename($file->path, $target)) {
            throw new MediaStorageException(
                sprintf('Unable to move staged file "%s" to "%s".', $file->path, $target),
            );
        }
    }

    public function discard(StagedFile $file): void
    {
        $this->release($file);
        $this->remove($file->path);
    }

    public function pathOf(string $sha256): string
    {
        if (1 !== preg_match(self::HASH_PATTERN, $sha256)) {
            throw new MediaStorageException(sprintf('"%s" is not a SHA-256 in lower-case hex.', $sha256));
        }

        return sprintf(
            '%s/%s/%s/%s',
            $this->root->path(),
            substr($sha256, 0, 2),
            substr($sha256, 2, 2),
            $sha256,
        );
    }

    private function copyAndMeasure(string $sourcePath, string $stagedPath): StagedFile
    {
        $this->copy($sourcePath, $stagedPath);

        clearstatcache(true, $stagedPath);
        $sha256 = hash_file('sha256', $stagedPath);
        $sizeBytes = filesize($stagedPath);

        if (false === $sha256 || false === $sizeBytes) {
            throw new MediaStorageException(sprintf('Unable to read staged file "%s".', $stagedPath));
        }

        if (0 === $sizeBytes) {
            throw new MediaStorageException(sprintf('Source file "%s" is empty.', $sourcePath));
        }

        return new StagedFile($stagedPath, $sha256, $sizeBytes);
    }

    private function copy(string $sourcePath, string $stagedPath): void
    {
        // "x" fails if the name exists, so a copy never lands on anything
        // that is already there.
        $target = fopen($stagedPath, 'xb');

        if (false === $target) {
            throw new MediaStorageException(sprintf('Unable to create staged file "%s".', $stagedPath));
        }

        try {
            // Narrowed before the first byte is written, not after the last.
            if (!chmod($stagedPath, self::FILE_MODE)) {
                throw new MediaStorageException(
                    sprintf('Unable to restrict the permissions of staged file "%s".', $stagedPath),
                );
            }

            $source = fopen($sourcePath, 'rb');

            if (false === $source) {
                throw new MediaStorageException(sprintf('Unable to open source file "%s".', $sourcePath));
            }

            try {
                if (false === stream_copy_to_stream($source, $target) || !fflush($target) || !fsync($target)) {
                    throw new MediaStorageException(
                        sprintf('Unable to copy source file "%s" to "%s".', $sourcePath, $stagedPath),
                    );
                }
            } finally {
                fclose($source);
            }
        } finally {
            fclose($target);
        }
    }

    /**
     * Takes a file off the list of those staged here, so it can be committed
     * or discarded once and only by this store. A StagedFile built anywhere
     * else names a path the store has no business moving or deleting.
     */
    private function release(StagedFile $file): void
    {
        if (!isset($this->staged[$file])) {
            throw new MediaStorageException(
                sprintf(
                    '"%s" was not staged by this store, or has been committed or discarded already.',
                    $file->path,
                ),
            );
        }

        unset($this->staged[$file]);
    }

    private function remove(string $path): void
    {
        if (is_file($path) && !unlink($path)) {
            throw new MediaStorageException(sprintf('Unable to remove staged file "%s".', $path));
        }
    }

    private function createDirectory(string $path): void
    {
        // Another process may create it in between, which serves just as well.
        if (!is_dir($path) && !mkdir($path, self::DIRECTORY_MODE) && !is_dir($path)) {
            throw new MediaStorageException(sprintf('Unable to create directory "%s".', $path));
        }
    }
}
