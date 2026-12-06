<?php

declare(strict_types=1);

namespace OezCMS\Tests\Modules\Media;

use OezCMS\Modules\Media\Api\MediaStorageException;
use OezCMS\Modules\Media\StorageRoot;
use OezCMS\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * SEC-61: the storage root is refused if it resolves to the document root or
 * below it. Each refusal below reaches the document root a different way, and
 * the check has to see through all of them.
 */
final class StorageRootTest extends TestCase
{
    private string $basePath;
    private string $documentRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basePath = TemporaryDirectory::create('oezcms-storage-root-test-');
        $this->documentRoot = $this->directory('public');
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

    public function testResolvesAnExistingDirectory(): void
    {
        $storage = $this->directory('storage');

        self::assertSame($storage, StorageRoot::resolve($storage, $this->documentRoot)->path());
    }

    public function testDropsATrailingSeparator(): void
    {
        $storage = $this->directory('storage');

        self::assertSame($storage, StorageRoot::resolve($storage . '/', $this->documentRoot)->path());
    }

    public function testResolvesALinkToTheDirectoryItLeadsTo(): void
    {
        $storage = $this->directory('storage');

        self::assertSame(
            $storage,
            StorageRoot::resolve($this->link($storage, 'storage-link'), $this->documentRoot)->path(),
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

        StorageRoot::resolve($value, $this->documentRoot);
    }

    public function testRefusesARelativePath(): void
    {
        // Relative to what would depend on the working directory of whoever
        // runs the command, which is not a property of the installation.
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/^MEDIA_STORAGE_PATH must be an absolute path/');

        StorageRoot::resolve('storage/media', $this->documentRoot);
    }

    public function testRefusesAMissingDirectory(): void
    {
        // The store does not create its root: a typo in the configuration
        // would otherwise create a storage directory wherever it pointed.
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/^MEDIA_STORAGE_PATH ".*" is not an existing directory\./');

        StorageRoot::resolve($this->basePath . '/missing', $this->documentRoot);
    }

    public function testRefusesAFile(): void
    {
        $file = $this->basePath . '/storage';
        self::assertNotFalse(file_put_contents($file, 'not a directory'));

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/^MEDIA_STORAGE_PATH ".*" is not an existing directory\./');

        StorageRoot::resolve($file, $this->documentRoot);
    }

    public function testRefusesTheDocumentRoot(): void
    {
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/inside the document root/');

        StorageRoot::resolve($this->documentRoot, $this->documentRoot);
    }

    public function testRefusesADirectoryBelowTheDocumentRoot(): void
    {
        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/inside the document root/');

        StorageRoot::resolve($this->directory('public/media/files'), $this->documentRoot);
    }

    public function testRefusesALinkThatLeadsBelowTheDocumentRoot(): void
    {
        $link = $this->link($this->directory('public/media'), 'storage');

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/inside the document root/');

        StorageRoot::resolve($link, $this->documentRoot);
    }

    public function testRefusesAPathThatClimbsBackIntoTheDocumentRoot(): void
    {
        $this->directory('storage');
        $this->directory('public/media');

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/inside the document root/');

        StorageRoot::resolve($this->basePath . '/storage/../public/media', $this->documentRoot);
    }

    public function testRefusesADirectoryBelowADocumentRootThatIsALink(): void
    {
        $documentRootLink = $this->link($this->documentRoot, 'web');

        $this->expectException(MediaStorageException::class);
        $this->expectExceptionMessageMatches('/inside the document root/');

        StorageRoot::resolve($this->directory('public/media'), $documentRootLink);
    }

    public function testAcceptsASiblingWhoseNameBeginsLikeTheDocumentRoot(): void
    {
        // Compared by path segment: public-media is beside public, not in it.
        $storage = $this->directory('public-media');

        self::assertSame($storage, StorageRoot::resolve($storage, $this->documentRoot)->path());
    }

    public function testAcceptsAnyDirectoryWhileTheDocumentRootDoesNotExist(): void
    {
        // An installation without the HTTP layer may have no public/ yet, and
        // no existing directory can lie below one that is missing.
        $storage = $this->directory('storage');

        self::assertSame($storage, StorageRoot::resolve($storage, $this->basePath . '/missing')->path());
    }
}
