<?php

declare(strict_types=1);

namespace OezCMS\Tests\Integration;

use OezCMS\Core\DatabaseException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The rules the media schema holds on its own, whatever writes to it.
 *
 * Every refusal is matched by the name of the constraint or the text of the
 * trigger that raises it. Before the schema exists, each of these statements
 * fails on a missing table, and a bare expectException would pass for that.
 */
final class MediaSchemaIntegrationTest extends SchemaDeploymentTestCase
{
    private function mediaTypeId(string $mimeType): int
    {
        $row = $this->database->fetchOne(
            'SELECT id FROM media_types WHERE mime_type = :mime_type',
            ['mime_type' => $mimeType],
        );

        self::assertNotNull($row);
        self::assertIsInt($row['id']);

        return $row['id'];
    }

    private function maxBytes(string $mimeType): int
    {
        $row = $this->database->fetchOne(
            'SELECT max_bytes FROM media_types WHERE mime_type = :mime_type',
            ['mime_type' => $mimeType],
        );

        self::assertNotNull($row);
        self::assertIsInt($row['max_bytes']);

        return $row['max_bytes'];
    }

    private function deactivateMediaType(string $mimeType): void
    {
        $this->database->execute(
            'UPDATE media_types SET is_active = FALSE WHERE mime_type = :mime_type',
            ['mime_type' => $mimeType],
        );
    }

    private function storeFile(
        string $sha256,
        string $mimeType = 'image/png',
        int $sizeBytes = 1024,
        ?int $width = 640,
        ?int $height = 480,
    ): string {
        $this->database->execute(
            'INSERT INTO media_files (sha256, media_type_id, size_bytes, width, height)
                VALUES (:sha256, :media_type_id, :size_bytes, :width, :height)',
            [
                'sha256' => $sha256,
                'media_type_id' => $this->mediaTypeId($mimeType),
                'size_bytes' => $sizeBytes,
                'width' => $width,
                'height' => $height,
            ],
        );

        return $this->database->lastInsertId();
    }

    /**
     * @param array{
     *     slug?: string,
     *     creator?: string,
     *     credit_text?: string,
     *     copyright_notice?: string,
     *     license?: string,
     *     acquire_license_url?: string,
     *     source_url?: string,
     *     digital_source_type?: string,
     * } $columns The license is named by its code.
     */
    private function createMedia(string $fileId, string $originalName = 'photo.png', array $columns = []): string
    {
        $this->database->execute(
            'INSERT INTO media (public_id, media_file_id, original_name, slug, creator, credit_text,
                    copyright_notice, license_id, acquire_license_url, source_url, digital_source_type)
                VALUES (:public_id, :media_file_id, :original_name, :slug, :creator, :credit_text,
                    :copyright_notice, (SELECT l.id FROM media_licenses AS l WHERE l.code = :license),
                    :acquire_license_url, :source_url, :digital_source_type)',
            [
                'public_id' => self::uuid(),
                'media_file_id' => $fileId,
                'original_name' => $originalName,
                'slug' => $columns['slug'] ?? 'photo',
                'creator' => $columns['creator'] ?? null,
                'credit_text' => $columns['credit_text'] ?? null,
                'copyright_notice' => $columns['copyright_notice'] ?? null,
                'license' => $columns['license'] ?? null,
                'acquire_license_url' => $columns['acquire_license_url'] ?? null,
                'source_url' => $columns['source_url'] ?? null,
                'digital_source_type' => $columns['digital_source_type'] ?? null,
            ],
        );

        return $this->database->lastInsertId();
    }

    private function updateMedia(string $mediaId, string $column, ?string $value): void
    {
        // The column comes from the test itself, never from a caller.
        $this->database->execute(
            sprintf('UPDATE media SET %s = :value WHERE id = :id', $column),
            ['value' => $value, 'id' => $mediaId],
        );
    }

    private function assignLicense(string $mediaId, string $code): void
    {
        $this->database->execute(
            'UPDATE media SET license_id = (SELECT l.id FROM media_licenses AS l WHERE l.code = :code)
                WHERE id = :id',
            ['code' => $code, 'id' => $mediaId],
        );
    }

    private function licenseId(string $code): string
    {
        $row = $this->database->fetchOne(
            'SELECT id FROM media_licenses WHERE code = :code',
            ['code' => $code],
        );

        self::assertNotNull($row);
        self::assertIsInt($row['id']);

        return (string) $row['id'];
    }

    private function deactivateLicense(string $code): void
    {
        $this->database->execute(
            'UPDATE media_licenses SET is_active = FALSE WHERE code = :code',
            ['code' => $code],
        );
    }

    private function addLicense(string $code, string $name = 'Agency Standard', string $url = 'https://example.org/license'): void
    {
        $this->database->execute(
            'INSERT INTO media_licenses (code, name, url) VALUES (:code, :name, :url)',
            ['code' => $code, 'name' => $name, 'url' => $url],
        );
    }

    private function addText(
        string $mediaId,
        string $localeCode,
        ?string $title,
        ?string $altText,
        ?string $caption = null,
        ?string $slug = null,
    ): void {
        $this->database->execute(
            'INSERT INTO media_texts (media_id, locale_id, title, alt_text, caption, slug)
                SELECT :media_id, id, :title, :alt_text, :caption, :slug FROM locales WHERE code = :code',
            [
                'media_id' => $mediaId,
                'title' => $title,
                'alt_text' => $altText,
                'caption' => $caption,
                'slug' => $slug,
                'code' => $localeCode,
            ],
        );
    }

    private function countRows(string $table, string $column, string $value): int
    {
        // Table and column come from the test itself, never from a caller.
        $row = $this->database->fetchOne(
            sprintf('SELECT COUNT(*) AS n FROM %s WHERE %s = :value', $table, $column),
            ['value' => $value],
        );

        self::assertNotNull($row);
        self::assertIsInt($row['n']);

        return $row['n'];
    }

    private static function sha256(string $content): string
    {
        return hash('sha256', $content);
    }

    /**
     * A random version 4 UUID, as the application will supply one.
     */
    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20),
        );
    }

    public function testDeploySeedsTheAcceptedMediaTypes(): void
    {
        // The exact list, so a type added without review fails here, and so
        // does image/svg+xml, which stays out until it has a decision of its own.
        $rows = $this->database->fetchAll(
            'SELECT mime_type, file_extension FROM media_types WHERE is_active = TRUE ORDER BY mime_type',
        );

        self::assertSame(
            [
                ['mime_type' => 'application/pdf', 'file_extension' => 'pdf'],
                ['mime_type' => 'image/avif', 'file_extension' => 'avif'],
                ['mime_type' => 'image/gif', 'file_extension' => 'gif'],
                ['mime_type' => 'image/jpeg', 'file_extension' => 'jpg'],
                ['mime_type' => 'image/png', 'file_extension' => 'png'],
                ['mime_type' => 'image/webp', 'file_extension' => 'webp'],
            ],
            $rows,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidFileExtensionProvider(): iterable
    {
        yield 'upper case' => ['PNG'];
        yield 'leading dot' => ['.png'];
        yield 'two parts' => ['tar.gz'];
        yield 'empty' => [''];
    }

    #[DataProvider('invalidFileExtensionProvider')]
    public function testRejectsAFileExtensionOfAnotherShape(string $extension): void
    {
        // The extension ends a URL (ADR 0021), so it is one lower-case word.
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_types_file_extension/');

        $this->database->execute(
            "UPDATE media_types SET file_extension = :extension WHERE mime_type = 'image/png'",
            ['extension' => $extension],
        );
    }

    public function testRejectsAFileExtensionThatTwoTypesShare(): void
    {
        // A URL's extension names exactly one type.
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/uk_media_types_file_extension/');

        $this->database->execute("UPDATE media_types SET file_extension = 'jpg' WHERE mime_type = 'image/png'");
    }

    public function testStoresAFileOfAnActiveType(): void
    {
        $sha256 = self::sha256('a');

        $this->storeFile($sha256);

        self::assertSame(1, $this->countRows('media_files', 'sha256', $sha256));
    }

    public function testStoresAFileWithoutDimensions(): void
    {
        $sha256 = self::sha256('a');

        $this->storeFile($sha256, 'application/pdf', 1024, null, null);

        self::assertSame(1, $this->countRows('media_files', 'sha256', $sha256));
    }

    public function testRejectsAnUpperCaseHash(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_files_sha256/');

        $this->storeFile(strtoupper(self::sha256('a')));
    }

    public function testRejectsAHashOfTheWrongLength(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_files_sha256/');

        $this->storeFile(substr(self::sha256('a'), 0, 63));
    }

    public function testRejectsASecondFileWithTheSameHash(): void
    {
        // Identical bytes are stored once (ADR 0016), whatever type a second
        // import claims for them.
        $this->storeFile(self::sha256('a'));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/uk_media_files_sha256/');

        $this->storeFile(self::sha256('a'), 'image/jpeg');
    }

    public function testRejectsAFileOfAnUnknownType(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/fk_media_files_type/');

        $this->database->execute(
            'INSERT INTO media_files (sha256, media_type_id, size_bytes)
                SELECT :sha256, MAX(id) + 1, 1024 FROM media_types',
            ['sha256' => self::sha256('a')],
        );
    }

    public function testRejectsAFileOfAnInactiveType(): void
    {
        $this->deactivateMediaType('image/gif');

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/A media type that is not active accepts no new files/');

        $this->storeFile(self::sha256('a'), 'image/gif');
    }

    public function testRejectsAFileAboveTheSizeLimitOfItsType(): void
    {
        $limit = $this->maxBytes('image/png');

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/A file exceeds the size limit of its media type/');

        $this->storeFile(self::sha256('a'), 'image/png', $limit + 1);
    }

    public function testStoresAFileAtTheSizeLimitOfItsType(): void
    {
        $sha256 = self::sha256('a');

        $this->storeFile($sha256, 'image/png', $this->maxBytes('image/png'));

        self::assertSame(1, $this->countRows('media_files', 'sha256', $sha256));
    }

    public function testDeactivatingATypeKeepsItsStoredFiles(): void
    {
        $sha256 = self::sha256('a');
        $this->storeFile($sha256, 'image/gif');

        $this->deactivateMediaType('image/gif');

        self::assertSame(1, $this->countRows('media_files', 'sha256', $sha256));
    }

    public function testRejectsAWidthWithoutAHeight(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_files_dimensions_paired/');

        $this->storeFile(self::sha256('a'), 'image/png', 1024, 640, null);
    }

    public function testRejectsAZeroDimension(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_files_dimensions_positive/');

        $this->storeFile(self::sha256('a'), 'image/png', 1024, 0, 480);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function storedFileColumnProvider(): iterable
    {
        yield 'hash' => ['sha256', sprintf("'%s'", self::sha256('b'))];
        yield 'type' => ['media_type_id', "(SELECT t.id FROM media_types AS t WHERE t.mime_type = 'image/jpeg')"];
        yield 'size' => ['size_bytes', '2048'];
        yield 'width' => ['width', '800'];
        yield 'height' => ['height', '600'];
    }

    #[DataProvider('storedFileColumnProvider')]
    public function testRefusesChangingAStoredFile(string $column, string $value): void
    {
        $fileId = $this->storeFile(self::sha256('a'));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/A stored file cannot be changed/');

        // Column and value come from the provider above, never from a caller.
        $this->database->execute(
            sprintf('UPDATE media_files SET %s = %s WHERE id = :id', $column, $value),
            ['id' => $fileId],
        );
    }

    public function testKeepsAFileWhileAMediaEntryRefersToIt(): void
    {
        $fileId = $this->storeFile(self::sha256('a'));
        $this->createMedia($fileId);

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/fk_media_file\b/');

        $this->database->execute('DELETE FROM media_files WHERE id = :id', ['id' => $fileId]);
    }

    public function testRemovesAFileNoMediaEntryRefersTo(): void
    {
        $fileId = $this->storeFile(self::sha256('a'));

        $this->database->execute('DELETE FROM media_files WHERE id = :id', ['id' => $fileId]);

        self::assertSame(0, $this->countRows('media_files', 'id', $fileId));
    }

    public function testSeveralMediaEntriesShareOneFile(): void
    {
        $fileId = $this->storeFile(self::sha256('a'));

        $this->createMedia($fileId, 'first.png');
        $this->createMedia($fileId, 'second.png');

        self::assertSame(2, $this->countRows('media', 'media_file_id', $fileId));
    }

    public function testRejectsABlankOriginalName(): void
    {
        $fileId = $this->storeFile(self::sha256('a'));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_original_name/');

        $this->createMedia($fileId, '   ');
    }

    public function testRefusesChangingThePublicIdOfAMediaEntry(): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/The public id of a media entry cannot change/');

        $this->updateMedia($mediaId, 'public_id', self::uuid());
    }

    public function testAllowsSoftDeletingAMediaEntry(): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));

        $this->database->execute(
            'UPDATE media SET deleted_at = NOW(3) WHERE id = :id',
            ['id' => $mediaId],
        );

        $row = $this->database->fetchOne('SELECT deleted_at FROM media WHERE id = :id', ['id' => $mediaId]);
        self::assertNotNull($row);
        self::assertNotNull($row['deleted_at']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSlugProvider(): iterable
    {
        yield 'upper case' => ['Leuchtturm'];
        yield 'leading hyphen' => ['-leuchtturm'];
        yield 'trailing hyphen' => ['leuchtturm-'];
        yield 'two hyphens' => ['leucht--turm'];
        yield 'underscore' => ['leucht_turm'];
        yield 'dot' => ['leuchtturm.png'];
        yield 'separator' => ['leucht/turm'];
        yield 'space' => ['leucht turm'];
        yield 'empty' => [''];
    }

    #[DataProvider('invalidSlugProvider')]
    public function testRejectsASlugOfAnotherShape(string $slug): void
    {
        // A slug never needs encoding and never holds a separator or a dot
        // (ADR 0021).
        $fileId = $this->storeFile(self::sha256('a'));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_slug/');

        $this->createMedia($fileId, 'photo.png', ['slug' => $slug]);
    }

    public function testSeveralMediaEntriesShareOneSlug(): void
    {
        // The public id identifies an entry; the slug only describes it.
        $fileId = $this->storeFile(self::sha256('a'));

        $this->createMedia($fileId, 'first.png', ['slug' => 'leuchtturm-2026']);
        $this->createMedia($fileId, 'second.png', ['slug' => 'leuchtturm-2026']);

        self::assertSame(2, $this->countRows('media', 'slug', 'leuchtturm-2026'));
    }

    public function testDeploySeedsTheCreativeCommonsLicenses(): void
    {
        $rows = $this->database->fetchAll(
            'SELECT code, name, url, is_attribution_required FROM media_licenses
                WHERE is_active = TRUE ORDER BY code',
        );

        self::assertSame(
            [
                [
                    'code' => 'cc-by-4.0',
                    'name' => 'CC BY 4.0',
                    'url' => 'https://creativecommons.org/licenses/by/4.0/',
                    'is_attribution_required' => 1,
                ],
                [
                    'code' => 'cc-by-nc-4.0',
                    'name' => 'CC BY-NC 4.0',
                    'url' => 'https://creativecommons.org/licenses/by-nc/4.0/',
                    'is_attribution_required' => 1,
                ],
                [
                    'code' => 'cc-by-nc-nd-4.0',
                    'name' => 'CC BY-NC-ND 4.0',
                    'url' => 'https://creativecommons.org/licenses/by-nc-nd/4.0/',
                    'is_attribution_required' => 1,
                ],
                [
                    'code' => 'cc-by-nc-sa-4.0',
                    'name' => 'CC BY-NC-SA 4.0',
                    'url' => 'https://creativecommons.org/licenses/by-nc-sa/4.0/',
                    'is_attribution_required' => 1,
                ],
                [
                    'code' => 'cc-by-nd-4.0',
                    'name' => 'CC BY-ND 4.0',
                    'url' => 'https://creativecommons.org/licenses/by-nd/4.0/',
                    'is_attribution_required' => 1,
                ],
                [
                    'code' => 'cc-by-sa-4.0',
                    'name' => 'CC BY-SA 4.0',
                    'url' => 'https://creativecommons.org/licenses/by-sa/4.0/',
                    'is_attribution_required' => 1,
                ],
                [
                    'code' => 'cc0-1.0',
                    'name' => 'CC0 1.0',
                    'url' => 'https://creativecommons.org/publicdomain/zero/1.0/',
                    'is_attribution_required' => 0,
                ],
            ],
            $rows,
        );
    }

    public function testAddsALicenseWithoutAMigration(): void
    {
        // An agency's license is data, entered by the operator (ADR 0020).
        $this->addLicense('agency-standard');

        self::assertSame(1, $this->countRows('media_licenses', 'code', 'agency-standard'));
    }

    public function testRejectsALicenseCodeOfAnotherShape(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_licenses_code/');

        $this->addLicense('Agency Standard');
    }

    public function testRejectsABlankLicenseName(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_licenses_name/');

        $this->addLicense('agency-standard', '   ');
    }

    /**
     * SEC-64: what is not http or https could run as script or carry its own
     * content once it is rendered as a link or written into structured data.
     *
     * @return iterable<string, array{string}>
     */
    public static function unsafeUrlProvider(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        yield 'ftp' => ['ftp://example.org/photo.jpg'];
        yield 'scheme-relative' => ['//example.org/photo.jpg'];
        yield 'relative' => ['/photo.jpg'];
        yield 'scheme only' => ['https://'];
        yield 'whitespace' => ['https://example.org/a photo.jpg'];
        yield 'leading whitespace' => [' https://example.org/photo.jpg'];
    }

    #[DataProvider('unsafeUrlProvider')]
    public function testRejectsALicenseUrlThatIsNotHttp(string $url): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_licenses_url/');

        $this->addLicense('agency-standard', 'Agency Standard', $url);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unsafeEntryUrlProvider(): iterable
    {
        foreach (['source_url', 'acquire_license_url'] as $column) {
            foreach (self::unsafeUrlProvider() as $name => [$url]) {
                yield $column . ', ' . $name => [$column, $url];
            }
        }
    }

    #[DataProvider('unsafeEntryUrlProvider')]
    public function testRejectsAnEntryUrlThatIsNotHttp(string $column, string $url): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches(sprintf('/chk_media_%s/', $column));

        $this->updateMedia($mediaId, $column, $url);
    }

    public function testStoresAnEntryWithEveryCredit(): void
    {
        $mediaId = $this->createMedia(
            $this->storeFile(self::sha256('a')),
            'IMG_0023.JPG',
            [
                'slug' => 'leuchtturm-bei-sonnenuntergang',
                'creator' => 'Jane Doe',
                'credit_text' => 'Foto: Jane Doe / Example Agency',
                'copyright_notice' => '© 2026 Jane Doe',
                'license' => 'cc-by-sa-4.0',
                'acquire_license_url' => 'https://example.org/licensing?photo=23',
                'source_url' => 'https://example.org/photos/23',
                'digital_source_type' => 'digitalCapture',
            ],
        );

        $row = $this->database->fetchOne(
            'SELECT l.code FROM media AS m JOIN media_licenses AS l ON l.id = m.license_id WHERE m.id = :id',
            ['id' => $mediaId],
        );

        self::assertSame(['code' => 'cc-by-sa-4.0'], $row);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function creditColumnProvider(): iterable
    {
        yield 'creator' => ['creator'];
        yield 'credit line' => ['credit_text'];
        yield 'copyright notice' => ['copyright_notice'];
    }

    #[DataProvider('creditColumnProvider')]
    public function testRejectsABlankCredit(string $column): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches(sprintf('/chk_media_%s/', $column));

        $this->updateMedia($mediaId, $column, '   ');
    }

    public function testRejectsAnEntryUnderAnAttributionLicenseWithoutACredit(): void
    {
        $fileId = $this->storeFile(self::sha256('a'));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_attribution/');

        $this->createMedia($fileId, 'photo.png', ['license' => 'cc-by-4.0']);
    }

    #[DataProvider('creditColumnProvider')]
    public function testAcceptsAnyOneCreditUnderAnAttributionLicense(string $column): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')), 'photo.png', ['license' => 'cc0-1.0']);
        $this->updateMedia($mediaId, $column, 'Jane Doe');

        $this->assignLicense($mediaId, 'cc-by-4.0');

        self::assertSame(1, $this->countRows('media', 'license_id', $this->licenseId('cc-by-4.0')));
    }

    public function testAcceptsAnEntryWithoutACreditUnderALicenseWithoutAttribution(): void
    {
        $this->createMedia($this->storeFile(self::sha256('a')), 'photo.png', ['license' => 'cc0-1.0']);

        self::assertSame(1, $this->countRows('media', 'license_id', $this->licenseId('cc0-1.0')));
    }

    public function testRejectsRemovingTheLastCreditUnderAnAttributionLicense(): void
    {
        $mediaId = $this->createMedia(
            $this->storeFile(self::sha256('a')),
            'photo.png',
            ['license' => 'cc-by-4.0', 'creator' => 'Jane Doe'],
        );

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_attribution/');

        $this->updateMedia($mediaId, 'creator', null);
    }

    public function testRejectsSwitchingToAnAttributionLicenseWithoutACredit(): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')), 'photo.png', ['license' => 'cc0-1.0']);

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_attribution/');

        $this->assignLicense($mediaId, 'cc-by-4.0');
    }

    public function testIgnoresAnAttributionFlagTheCallerSupplies(): void
    {
        // The flag is a copy of the license's, set by the triggers alone.
        $fileId = $this->storeFile(self::sha256('a'));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_attribution/');

        $this->database->execute(
            "INSERT INTO media (public_id, media_file_id, original_name, slug, license_id,
                    is_license_attribution_required)
                SELECT :public_id, :media_file_id, 'photo.png', 'photo', l.id, FALSE
                FROM media_licenses AS l WHERE l.code = 'cc-by-4.0'",
            ['public_id' => self::uuid(), 'media_file_id' => $fileId],
        );
    }

    public function testRejectsAnUnknownLicense(): void
    {
        $fileId = $this->storeFile(self::sha256('a'));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/fk_media_license\b/');

        $this->database->execute(
            "INSERT INTO media (public_id, media_file_id, original_name, slug, license_id)
                SELECT :public_id, :media_file_id, 'photo.png', 'photo', MAX(l.id) + 1
                FROM media_licenses AS l",
            ['public_id' => self::uuid(), 'media_file_id' => $fileId],
        );
    }

    public function testRejectsAssigningAnInactiveLicense(): void
    {
        $fileId = $this->storeFile(self::sha256('a'));
        $this->deactivateLicense('cc-by-4.0');

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/A license that is not active cannot be newly assigned/');

        $this->createMedia($fileId, 'photo.png', ['license' => 'cc-by-4.0', 'creator' => 'Jane Doe']);
    }

    public function testRejectsSwitchingToAnInactiveLicense(): void
    {
        $mediaId = $this->createMedia(
            $this->storeFile(self::sha256('a')),
            'photo.png',
            ['license' => 'cc0-1.0', 'creator' => 'Jane Doe'],
        );
        $this->deactivateLicense('cc-by-4.0');

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/A license that is not active cannot be newly assigned/');

        $this->assignLicense($mediaId, 'cc-by-4.0');
    }

    public function testAnEntryKeepsALicenseThatIsDeactivatedLater(): void
    {
        $mediaId = $this->createMedia(
            $this->storeFile(self::sha256('a')),
            'photo.png',
            ['license' => 'cc-by-4.0', 'creator' => 'Jane Doe'],
        );
        $this->deactivateLicense('cc-by-4.0');

        $this->updateMedia($mediaId, 'credit_text', 'Foto: Jane Doe');

        self::assertSame(1, $this->countRows('media', 'license_id', $this->licenseId('cc-by-4.0')));
    }

    public function testRefusesChangingTheAttributionFlagOfACitedLicense(): void
    {
        // The entry was checked against the flag (ADR 0020).
        $this->createMedia($this->storeFile(self::sha256('a')), 'photo.png', ['license' => 'cc0-1.0']);

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/fk_media_license_attribution/');

        $this->database->execute("UPDATE media_licenses SET is_attribution_required = TRUE WHERE code = 'cc0-1.0'");
    }

    public function testAllowsChangingTheAttributionFlagOfALicenseNoEntryCites(): void
    {
        $this->database->execute("UPDATE media_licenses SET is_attribution_required = TRUE WHERE code = 'cc0-1.0'");

        $row = $this->database->fetchOne("SELECT is_attribution_required FROM media_licenses WHERE code = 'cc0-1.0'");
        self::assertSame(['is_attribution_required' => 1], $row);
    }

    public function testAllowsCorrectingTheUrlOfACitedLicense(): void
    {
        // Every entry follows the license's URL (ADR 0020).
        $this->createMedia(
            $this->storeFile(self::sha256('a')),
            'photo.png',
            ['license' => 'cc-by-4.0', 'creator' => 'Jane Doe'],
        );

        $this->database->execute(
            "UPDATE media_licenses SET url = 'https://creativecommons.org/licenses/by/4.0/legalcode'
                WHERE code = 'cc-by-4.0'",
        );

        self::assertSame(
            1,
            $this->countRows('media_licenses', 'url', 'https://creativecommons.org/licenses/by/4.0/legalcode'),
        );
    }

    public function testRefusesDeletingACitedLicense(): void
    {
        $this->createMedia($this->storeFile(self::sha256('a')), 'photo.png', ['license' => 'cc0-1.0']);

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/fk_media_license/');

        $this->database->execute("DELETE FROM media_licenses WHERE code = 'cc0-1.0'");
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function digitalSourceTypeProvider(): iterable
    {
        yield 'captured' => ['digitalCapture'];
        yield 'generated' => ['trainedAlgorithmicMedia'];
        yield 'edited with generative AI' => ['compositeWithTrainedAlgorithmicMedia'];
    }

    #[DataProvider('digitalSourceTypeProvider')]
    public function testAcceptsATermOfTheDigitalSourceTypeVocabulary(string $term): void
    {
        $this->createMedia($this->storeFile(self::sha256('a')), 'photo.png', ['digital_source_type' => $term]);

        self::assertSame(1, $this->countRows('media', 'digital_source_type', $term));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDigitalSourceTypeProvider(): iterable
    {
        yield 'unknown' => ['aiGenerated'];
        yield 'retired' => ['digitalArt'];
        yield 'other case' => ['DigitalCapture'];
        yield 'full URI' => ['http://cv.iptc.org/newscodes/digitalsourcetype/digitalCapture'];
    }

    #[DataProvider('invalidDigitalSourceTypeProvider')]
    public function testRejectsADigitalSourceTypeOutsideTheVocabulary(string $term): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_digital_source_type/');

        $this->updateMedia($mediaId, 'digital_source_type', $term);
    }

    public function testStoresTextsPerLocale(): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));

        $this->addText(
            $mediaId,
            'de',
            'Leuchtturm',
            'Ein Leuchtturm bei Sonnenuntergang',
            'Der Leuchtturm von Westerhever im Abendlicht',
            'leuchtturm-bei-sonnenuntergang',
        );
        $this->addText($mediaId, 'en', null, 'A lighthouse at sunset');

        self::assertSame(2, $this->countRows('media_texts', 'media_id', $mediaId));
    }

    public function testStoresAMediaTextWithOnlyASlug(): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));

        $this->addText($mediaId, 'uk', null, null, null, 'mayak-na-zakhodi-sontsia');

        self::assertSame(1, $this->countRows('media_texts', 'media_id', $mediaId));
    }

    public function testRejectsAMediaTextWithNoneOfItsTexts(): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_texts_not_empty/');

        $this->addText($mediaId, 'de', null, null);
    }

    public function testRejectsABlankAltText(): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_texts_alt_text/');

        $this->addText($mediaId, 'de', 'Leuchtturm', '   ');
    }

    public function testRejectsABlankCaption(): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_texts_caption/');

        $this->addText($mediaId, 'de', 'Leuchtturm', null, '   ');
    }

    #[DataProvider('invalidSlugProvider')]
    public function testRejectsAMediaTextSlugOfAnotherShape(string $slug): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/chk_media_texts_slug/');

        $this->addText($mediaId, 'de', 'Leuchtturm', null, null, $slug);
    }

    public function testRejectsASecondTextForTheSameLocale(): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));
        $this->addText($mediaId, 'de', 'Leuchtturm', null);

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/uk_media_texts_media_locale/');

        $this->addText($mediaId, 'de', 'Turm', null);
    }

    public function testDeletingAMediaEntryRemovesItsTexts(): void
    {
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));
        $this->addText($mediaId, 'de', 'Leuchtturm', null);

        $this->database->execute('DELETE FROM media WHERE id = :id', ['id' => $mediaId]);

        self::assertSame(0, $this->countRows('media_texts', 'media_id', $mediaId));
    }

    public function testRefusesDeletingALocaleThatHasMediaTexts(): void
    {
        $this->database->execute(
            "INSERT INTO locales (code, english_name, native_name) VALUES ('xa', 'xa', 'xa')",
        );
        $mediaId = $this->createMedia($this->storeFile(self::sha256('a')));
        $this->addText($mediaId, 'xa', 'Leuchtturm', null);

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageMatches('/fk_media_texts_locale/');

        $this->database->execute("DELETE FROM locales WHERE code = 'xa'");
    }
}
