-- -------------------------------------------------------------------------------------------------
-- Media
--
-- The entries of the media library. An entry points at its stored file, and several
-- entries may point at the same one: importing the same bytes twice gives two entries
-- and one file.
--
-- public_id is the identifier that leaves the system; the internal id never does
-- (ADR 0004). The application supplies it as a random version 4 UUID. A default from
-- UUID() would be a version 1 value, which carries the time it was created.
-- trg_media_before_update keeps the value fixed once others may hold it.
--
-- original_name is the file name the client sent, kept as display text. It never takes
-- part in a path (ADR 0016).
--
-- slug is the entry's own descriptive name for its URL, the last step of the chain that
-- media_texts.slug starts (ADR 0021). It consists of lower-case ASCII letters and digits in
-- groups joined by single hyphens, so it never holds a separator, a dot or anything that
-- needs encoding. It is not unique; public_id is.
--
-- The credits follow the IPTC fields and schema.org properties of the same names
-- (ADR 0020). Each is optional and, when present, not blank. Both URLs use http or https
-- only (SEC-64). digital_source_type is a current term of the IPTC Digital Source Type
-- vocabulary, without its URI prefix. A term added to the vocabulary later arrives with a
-- migration.
--
-- An entry under a license that requires attribution carries a creator, a credit line or
-- a copyright notice (chk_media_attribution). A check cannot read another table, so
-- is_license_attribution_required holds a copy of the license's flag. The triggers set it
-- from license_id on every write, whatever a caller supplies, and
-- fk_media_license_attribution references the license by id and flag together. While an
-- entry cites a license, its flag therefore cannot change, and as a foreign key the rule
-- also holds between concurrent transactions. A foreign key with a NULL column checks
-- nothing, so fk_media_license references the id alone and refuses an unknown license,
-- whose copied flag is NULL.
--
-- Soft deletion hides an entry and keeps its file and its license referenced, as
-- schema-conventions.md describes. Deleting the row removes its texts with it.
-- -------------------------------------------------------------------------------------------------

CREATE TABLE media (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    public_id UUID NOT NULL COMMENT 'Random identifier that leaves the system',
    media_file_id INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL COMMENT 'File name as the client sent it, display only',
    slug VARCHAR(100)
        CHARACTER SET ascii
        COLLATE ascii_bin
        NOT NULL
        COMMENT 'Descriptive name in the URL, used where no locale has one',
    creator VARCHAR(255) DEFAULT NULL COMMENT 'Author, named as they are to be credited',
    credit_text VARCHAR(500) DEFAULT NULL COMMENT 'Credit line in the wording a licensor requires',
    copyright_notice VARCHAR(255) DEFAULT NULL COMMENT 'Copyright notice, as it is to be shown',
    license_id SMALLINT UNSIGNED DEFAULT NULL COMMENT 'License the entry is used under',
    is_license_attribution_required BOOLEAN DEFAULT NULL
        COMMENT 'Copy of the attribution flag of the license, set by the triggers',
    acquire_license_url VARCHAR(2048) DEFAULT NULL COMMENT 'Page where a license for the image can be obtained',
    source_url VARCHAR(2048) DEFAULT NULL COMMENT 'Page of the original, for the credits list',
    digital_source_type VARCHAR(50)
        CHARACTER SET ascii
        COLLATE ascii_bin
        DEFAULT NULL
        COMMENT 'How the image was made, as an IPTC Digital Source Type term',
    deleted_at DATETIME(3) DEFAULT NULL COMMENT 'Soft-delete timestamp',
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    UNIQUE KEY uk_media_public_id (public_id),
    INDEX idx_media_file (media_file_id),
    INDEX idx_media_license (license_id, is_license_attribution_required),
    INDEX idx_media_listing (deleted_at, created_at),
    CONSTRAINT chk_media_original_name CHECK (CHAR_LENGTH(TRIM(original_name)) > 0),
    CONSTRAINT chk_media_slug CHECK (slug REGEXP '^[a-z0-9]+(-[a-z0-9]+)*$'),
    CONSTRAINT chk_media_creator CHECK (creator IS NULL OR CHAR_LENGTH(TRIM(creator)) > 0),
    CONSTRAINT chk_media_credit_text CHECK (credit_text IS NULL OR CHAR_LENGTH(TRIM(credit_text)) > 0),
    CONSTRAINT chk_media_copyright_notice CHECK (
        copyright_notice IS NULL OR CHAR_LENGTH(TRIM(copyright_notice)) > 0
    ),
    CONSTRAINT chk_media_is_license_attribution_required CHECK (is_license_attribution_required IN (0,1)),
    CONSTRAINT chk_media_attribution CHECK (
        is_license_attribution_required IS NULL
        OR is_license_attribution_required = 0
        OR creator IS NOT NULL
        OR credit_text IS NOT NULL
        OR copyright_notice IS NOT NULL
    ),
    CONSTRAINT chk_media_acquire_license_url CHECK (
        acquire_license_url IS NULL OR acquire_license_url REGEXP '^https?://[^[:space:]]+$'
    ),
    CONSTRAINT chk_media_source_url CHECK (source_url IS NULL OR source_url REGEXP '^https?://[^[:space:]]+$'),
    CONSTRAINT chk_media_digital_source_type CHECK (digital_source_type IN (
        'digitalCapture',
        'computationalCapture',
        'negativeFilm',
        'positiveFilm',
        'print',
        'humanEdits',
        'compositeWithTrainedAlgorithmicMedia',
        'algorithmicallyEnhanced',
        'digitalCreation',
        'dataDrivenMedia',
        'trainedAlgorithmicMedia',
        'algorithmicMedia',
        'screenCapture',
        'virtualRecording',
        'composite',
        'compositeCapture',
        'compositeSynthetic'
    )),
    CONSTRAINT fk_media_file
        FOREIGN KEY (media_file_id) REFERENCES media_files (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,
    CONSTRAINT fk_media_license
        FOREIGN KEY (license_id) REFERENCES media_licenses (id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,
    CONSTRAINT fk_media_license_attribution
        FOREIGN KEY (license_id, is_license_attribution_required)
        REFERENCES media_licenses (id, is_attribution_required)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci
  COMMENT='Entries of the media library, with their credits';
