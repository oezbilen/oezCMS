<?php

declare(strict_types=1);

namespace OezCMS\Tests\Modules\Media;

use OezCMS\Modules\Media\Api\MediaStorageException;
use OezCMS\Modules\Media\StorageRoot;
use OezCMS\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * SEC-61: the storage root is refused if it and the application directory
 * overlap, which keeps it out of public/ as well. Each refusal below reaches
 * the application directory a different way, and the check has to see
 * through all of them.
 *
 * SEC-65: the storage root is refused if every user can write to it, or to a
 * directory above it that lacks the sticky bit.
 */
final class StorageRootTest extends TestCase
{
    private string $basePath;
    private string $applicationRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basePath = TemporaryDirectory::create('oezcms-storage-root-test-');
        $this->applicationRoot = $this->directory('application');
    }

    protected function tearDown(): void
    {
        TemporaryDirectory::remove($this->basePath);

        parent::tearDown();
    }

    private function directory(string $relativePath): string
    {
        $path = $this->basePath . '/' . $relativePath;
        self::assertTrue(mkdir($path, 0700, true));

        return $path;
    }

    private function link(string $target, string $name): string
    {
        $path = $this->basePath . '/' . $name;
        self::assertTrue(symlink($target, $path));

        return $path;
    }

    private function permit(string $path, int $mode): void
    {
        self::assertTrue(chmod($path, $mode));
        clearstatcache(true, $path);
        $permissions = fileperms($path);
        self::assertNotFalse($permissions);
        self::assertSame($mode, $permissions & 07777);
    }

    public function testResolvesAnExistingDirectory(): void
    {
        $storage = $this->directory('storage');

        self::assertSame($storage, StorageRoot::resolve($storage, $this->applicationRoot)->path());
    }

    public function testDropsATrailingSeparator(): void
    {
        $storage = $this->directory('storage');

        self::assertSame($storage, StorageRoot::resolve($storage . '/', $this->applicationRoot)->path());
    }

    public function testResolvesALinkToTheDirectoryItLeadsTo(): void
    {
        $storage = $this->directory('storage');

        self::assertSame(
            $storage,
            StorageRoot::resolve($this->link($storage, 'storage-link'), $this->applicationRoot)->path(),
        );
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function unsetValueProvider(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
    }

    #[DataProvider('unsetValueProvider')]
    public function testRefusesAValueThatIsNotSet(?string $value): void
    {
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/^MEDIA_STORAGE_PATH is not set\./');

        StorageRoot::resolve($value, $this->applicationRoot);
    }

    public function testRefusesARelativePath(): void
    {
        // Relative to what would depend on the working directory of whoever
        // runs the command, which is not a property of the installation.
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/^MEDIA_STORAGE_PATH must be an absolute path/');

        StorageRoot::resolve('storage/media', $this->applicationRoot);
    }

    public function testRefusesAMissingDirectory(): void
    {
        // The store does not create its root: a typo in the configuration
        // would otherwise create a storage directory wherever it pointed.
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/^MEDIA_STORAGE_PATH ".*" is not an existing directory\./');

        StorageRoot::resolve($this->basePath . '/missing', $this->applicationRoot);
    }

    public function testRefusesAFile(): void
    {
        $file = $this->basePath . '/storage';
        self::assertNotFalse(file_put_contents($file, 'not a directory'));

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/^MEDIA_STORAGE_PATH ".*" is not an existing directory\./');

        StorageRoot::resolve($file, $this->applicationRoot);
    }

    public function testRefusesAMissingApplicationDirectory(): void
    {
        // The application directory is where the code runs from, so it always
        // exists. A path that does not is a wiring mistake, and comparing with
        // it would let every root pass.
        $storage = $this->directory('storage');

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/^Application directory ".*" does not exist\./');

        StorageRoot::resolve($storage, $this->basePath . '/missing');
    }

    public function testRefusesTheApplicationDirectory(): void
    {
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/overlaps the application directory/');

        StorageRoot::resolve($this->applicationRoot, $this->applicationRoot);
    }

    public function testRefusesTheDocumentRoot(): void
    {
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/overlaps the application directory/');

        StorageRoot::resolve($this->directory('application/public'), $this->applicationRoot);
    }

    public function testRefusesADirectoryBelowTheDocumentRoot(): void
    {
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/overlaps the application directory/');

        StorageRoot::resolve($this->directory('application/public/media/files'), $this->applicationRoot);
    }

    public function testRefusesADirectoryElsewhereBelowTheApplicationDirectory(): void
    {
        // Not served, but a deployment that replaces or cleans the application
        // directory would take the stored files with it.
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/overlaps the application directory/');

        StorageRoot::resolve($this->directory('application/var/media'), $this->applicationRoot);
    }

    public function testRefusesADirectoryThatContainsTheApplicationDirectory(): void
    {
        // The store's directories would sit among the application's files.
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/overlaps the application directory/');

        StorageRoot::resolve($this->basePath, $this->applicationRoot);
    }

    public function testRefusesALinkThatLeadsIntoTheApplicationDirectory(): void
    {
        $link = $this->link($this->directory('application/public/media'), 'storage');

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/overlaps the application directory/');

        StorageRoot::resolve($link, $this->applicationRoot);
    }

    public function testRefusesAPathThatClimbsBackIntoTheApplicationDirectory(): void
    {
        $this->directory('storage');
        $this->directory('application/public/media');

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/overlaps the application directory/');

        StorageRoot::resolve($this->basePath . '/storage/../application/public/media', $this->applicationRoot);
    }

    public function testRefusesADirectoryBelowAnApplicationDirectoryThatIsALink(): void
    {
        $applicationLink = $this->link($this->applicationRoot, 'current');

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/overlaps the application directory/');

        StorageRoot::resolve($this->directory('application/var/media'), $applicationLink);
    }

    public function testAcceptsASiblingWhoseNameBeginsLikeTheApplicationDirectory(): void
    {
        // Compared by path segment: application-media is beside application,
        // not in it.
        $storage = $this->directory('application-media');

        self::assertSame($storage, StorageRoot::resolve($storage, $this->applicationRoot)->path());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function writableByEveryUserProvider(): iterable
    {
        yield 'without the sticky bit' => [0777];
        yield 'with the sticky bit' => [01777];
    }

    #[DataProvider('writableByEveryUserProvider')]
    public function testRefusesADirectoryEveryUserCanWriteTo(int $mode): void
    {
        // Anyone could create the directories the store is about to, as links
        // to wherever they like. The sticky bit does not prevent that.
        $storage = $this->directory('storage');
        $this->permit($storage, $mode);

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/, which every user can write to\.$/');

        StorageRoot::resolve($storage, $this->applicationRoot);
    }

    public function testRefusesADirectoryBelowOneEveryUserCanWriteTo(): void
    {
        // Anyone could rename the storage directory away and put a link in its
        // place, and every later access would follow it.
        $shared = $this->directory('shared');
        $storage = $this->directory('shared/media');
        $this->permit($shared, 0777);

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/which every user can write to without the sticky bit\.$/');

        StorageRoot::resolve($storage, $this->applicationRoot);
    }

    public function testAcceptsADirectoryBelowOneEveryUserCanWriteToWithTheStickyBit(): void
    {
        // The sticky bit keeps others from renaming an entry they do not own,
        // which is why a root below /tmp passes.
        $shared = $this->directory('shared');
        $storage = $this->directory('shared/media');
        $this->permit($shared, 01777);

        self::assertSame($storage, StorageRoot::resolve($storage, $this->applicationRoot)->path());
    }
}
