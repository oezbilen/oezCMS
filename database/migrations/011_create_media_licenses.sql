-- -------------------------------------------------------------------------------------------------
-- Media Licenses
--
-- The licenses media entries are used under, each kept once and cited by every entry
-- under it (ADR 0020). 012 seeds CC0 1.0 and the six Creative Commons 4.0 licenses, and
-- the operator adds the agreements with a site's own agencies. A license only describes
-- terms, so adding one needs no migration, unlike a media type.
--
-- code is the natural key that seeds and commands refer to (ADR 0006). name is shown in a
-- credit. It is a proper name, so it is not translated. url leads to the license text. It
-- ends up as a link and in structured data, so it uses http or https only (SEC-64).
--
-- is_attribution_required says whether an entry under the license has to carry a
-- creator, a credit line or a copyright notice. Entries keep a copy of the flag, and
-- fk_media_license_attribution references it together with the id through
-- uk_media_licenses_id_attribution. While an entry cites a license, the flag therefore
-- cannot change, and fk_media_license keeps the license from being deleted.
--
-- Deactivating a license stops it from being newly assigned. trg_media_before_insert and
-- trg_media_before_update read the flag, and entries that already cite the license keep
-- it.
-- -------------------------------------------------------------------------------------------------

CREATE TABLE media_licenses (
    id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(50)
        CHARACTER SET ascii
        COLLATE ascii_bin
        NOT NULL
        COMMENT 'Natural key, e.g. cc-by-4.0',
    name VARCHAR(100) NOT NULL COMMENT 'Name shown in a credit, e.g. CC BY 4.0',
    url VARCHAR(2048) NOT NULL COMMENT 'Where the license text can be read',
    is_attribution_required BOOLEAN NOT NULL DEFAULT TRUE
        COMMENT 'TRUE if an entry under this license needs a creator, credit line or copyright notice',
    is_active BOOLEAN NOT NULL DEFAULT TRUE COMMENT 'TRUE if the license may be newly assigned',
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    PRIMARY KEY (id),
    UNIQUE KEY uk_media_licenses_code (code),
    UNIQUE KEY uk_media_licenses_id_attribution (id, is_attribution_required),
    CONSTRAINT chk_media_licenses_code CHECK (code REGEXP '^[a-z0-9]+([.-][a-z0-9]+)*$'),
    CONSTRAINT chk_media_licenses_name CHECK (CHAR_LENGTH(TRIM(name)) > 0),
    CONSTRAINT chk_media_licenses_url CHECK (url REGEXP '^https?://[^[:space:]]+$'),
    CONSTRAINT chk_media_licenses_is_attribution_required CHECK (is_attribution_required IN (0,1)),
    CONSTRAINT chk_media_licenses_is_active CHECK (is_active IN (0,1))
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci
  COMMENT='Licenses media entries are used under';
