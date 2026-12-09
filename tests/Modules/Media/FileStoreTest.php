<?php

declare(strict_types=1);

namespace OezCMS\Tests\Modules\Media;

use OezCMS\Modules\Media\Api\MediaStorageException;
use OezCMS\Modules\Media\FileStore;
use OezCMS\Modules\Media\StagedFile;
use OezCMS\Modules\Media\StorageRoot;
use OezCMS\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * SEC-60 and SEC-63 on the filesystem: a stored file's path is built from the
 * hash of its bytes and nothing else, and a path that exists is never written
 * again.
 */
final class FileStoreTest extends TestCase
{
    /**
     * SHA-256 of "a", written out so the expected path does not repeat how
     * the store builds it.
     */
    private const string HASH_OF_A = 'ca978112ca1bbdcafac231b39a23dc4da786eff8147c4e72b9807785afee48bb';

    private string $basePath;
    private string $storagePath;
    private FileStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basePath = TemporaryDirectory::create('oezcms-file-store-test-');
        $this->storagePath = $this->basePath . '/storage';
        self::assertTrue(mkdir($this->storagePath, 0700));

        $applicationRoot = $this->basePath . '/application';
        self::assertTrue(mkdir($applicationRoot, 0700));

        $this->store = new FileStore(StorageRoot::resolve($this->storagePath, $applicationRoot));
    }

    protected function tearDown(): void
    {
        TemporaryDirectory::remove($this->basePath);

        parent::tearDown();
    }

    private function source(string $content, string $name = 'lighthouse.png'): string
    {
        $path = $this->basePath . '/' . $name;
        self::assertNotFalse(file_put_contents($path, $content));

        return $path;
    }

    private function storeContent(string $content): StagedFile
    {
        $file = $this->store->stage($this->source($content));
        $this->store->commit($file);

        return $file;
    }

    /**
     * Every file below the storage root, relative to it and sorted, so a test
     * sees anything left behind, staged copies included.
     *
     * @return list<string>
     */
    private function storedEntries(): array
    {
        /** @var iterable<string, SplFileInfo> $files */
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->storagePath, RecursiveDirectoryIterator::SKIP_DOTS),
        );
        $entries = [];

        foreach ($files as $file) {
            if ($file->isFile()) {
                $entries[] = substr($file->getPathname(), strlen($this->storagePath) + 1);
            }
        }

        sort($entries);

        return $entries;
    }

    private function permissions(string $path): int
    {
        clearstatcache(true, $path);
        $permissions = fileperms($path);
        self::assertNotFalse($permissions);

        return $permissions & 0777;
    }

    public function testStagingHashesAndMeasuresTheCopy(): void
    {
        $file = $this->store->stage($this->source('a'));

        self::assertSame(self::HASH_OF_A, $file->sha256);
        self::assertSame(1, $file->sizeBytes);
        self::assertSame('a', file_get_contents($file->path));
    }

    public function testStagesInsideTheStorageRootUnderANameOfItsOwn(): void
    {
        // The client's file name never takes part in a path (SEC-24).
        $file = $this->store->stage($this->source('a', 'holiday.png'));

        self::assertSame($this->storagePath, dirname($file->path));
        self::assertStringNotContainsString('holiday', $file->path);
    }

    public function testStagingLeavesTheSourceAsItIs(): void
    {
        $source = $this->source('a');

        $this->store->stage($source);

        self::assertSame('a', file_get_contents($source));
    }

    public function testRefusesAMissingSource(): void
    {
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/does not exist or is not readable/');

        $this->store->stage($this->basePath . '/missing.png');
    }

    public function testRefusesADirectoryAsSource(): void
    {
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/does not exist or is not readable/');

        $this->store->stage($this->storagePath);
    }

    public function testRefusesAnEmptySourceAndKeepsNothingOfIt(): void
    {
        try {
            $this->store->stage($this->source(''));
            self::fail('An empty source was staged.');
        } catch (MediaStorageException $exception) {
            self::assertStringContainsString('is empty', $exception->getMessage());
        }

        self::assertSame([], $this->storedEntries());
    }

    public function testCommitStoresTheFileUnderItsHash(): void
    {
        $file = $this->storeContent('a');

        self::assertSame(['ca/97/' . self::HASH_OF_A], $this->storedEntries());
        self::assertSame('a', file_get_contents($this->store->pathOf(self::HASH_OF_A)));
        self::assertFileDoesNotExist($file->path);
    }

    public function testPathOfNamesTwoLevelsFromTheHashAndNoExtension(): void
    {
        self::assertSame(
            $this->storagePath . '/ca/97/' . self::HASH_OF_A,
            $this->store->pathOf(self::HASH_OF_A),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notAHashProvider(): iterable
    {
        yield 'upper case' => [strtoupper(self::HASH_OF_A)];
        yield 'one digit short' => [substr(self::HASH_OF_A, 0, 63)];
        yield 'one digit long' => [self::HASH_OF_A . '0'];
        yield 'a trailing line break' => [self::HASH_OF_A . "\n"];
        yield 'not hex' => [str_repeat('g', 64)];
        yield 'a climb out of the root' => ['../' . substr(self::HASH_OF_A, 3)];
        yield 'empty' => [''];
    }

    #[DataProvider('notAHashProvider')]
    public function testPathOfRefusesAnythingButAHashInLowerCaseHex(string $value): void
    {
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/is not a SHA-256 in lower-case hex/');

        $this->store->pathOf($value);
    }

    public function testNeverWritesAnExistingPathAgain(): void
    {
        // Even a path whose bytes no longer match its name is left alone.
        // Repairing it is not the store's call; the integrity check reports it.
        $path = $this->store->pathOf(self::HASH_OF_A);
        self::assertTrue(mkdir(dirname($path), 0700, true));
        self::assertNotFalse(file_put_contents($path, 'changed on disk'));

        $this->storeContent('a');

        self::assertSame('changed on disk', file_get_contents($path));
    }

    public function testCommittingTheSameBytesAgainKeepsTheStoredFile(): void
    {
        $this->storeContent('a');
        $path = $this->store->pathOf(self::HASH_OF_A);
        clearstatcache(true, $path);
        $inode = fileinode($path);

        $second = $this->storeContent('a');

        clearstatcache(true, $path);
        self::assertSame($inode, fileinode($path));
        self::assertFileDoesNotExist($second->path);
        self::assertSame(['ca/97/' . self::HASH_OF_A], $this->storedEntries());
    }

    public function testDiscardRemovesTheStagedCopy(): void
    {
        $file = $this->store->stage($this->source('a'));

        $this->store->discard($file);

        self::assertSame([], $this->storedEntries());
    }

    public function testRefusesCommittingAFileItDidNotStage(): void
    {
        $file = new StagedFile($this->source('a'), self::HASH_OF_A, 1);

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/was not staged by this store/');

        $this->store->commit($file);
    }

    public function testRefusesDiscardingAFileItDidNotStage(): void
    {
        // discard() deletes, so a path handed to it from anywhere else must
        // survive the call.
        $source = $this->source('a');

        try {
            $this->store->discard(new StagedFile($source, self::HASH_OF_A, 1));
            self::fail('A file the store did not stage was discarded.');
        } catch (MediaStorageException $exception) {
            self::assertStringContainsString('was not staged by this store', $exception->getMessage());
        }

        self::assertFileExists($source);
    }

    public function testRefusesCommittingTheSameStagedFileTwice(): void
    {
        $file = $this->storeContent('a');

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/was not staged by this store/');

        $this->store->commit($file);
    }

    public function testStagedCopiesAreReadableByOwnerAndGroupOnly(): void
    {
        $file = $this->store->stage($this->source('a'));

        self::assertSame(0640, $this->permissions($file->path));
    }

    public function testStoredFilesAreReadableByOwnerAndGroupOnly(): void
    {
        $this->storeContent('a');

        self::assertSame(0640, $this->permissions($this->store->pathOf(self::HASH_OF_A)));
    }
}
