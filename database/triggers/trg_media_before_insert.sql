-- -------------------------------------------------------------------------------------------------
-- Enforce Media Entry Rules On Insert
--
-- A license that is not active cannot be newly assigned (ADR 0020).
--
-- The entry gets a copy of its license's attribution flag, whatever the caller supplied,
-- so that chk_media_attribution and fk_media_license_attribution can hold the attribution
-- rule (013_create_media). An entry without a license gets NULL, and so does one with an
-- unknown license, which fk_media_license then refuses.
--
-- The lookups are scalar subqueries, so an unknown license leaves both values NULL and
-- passes the test here. Deactivating a license while it is being assigned may let that
-- one assignment through; the entry then keeps the license like any that cited it before.
--
-- The trigger runs with its definer's rights (ADR 0014). It only reads media_licenses,
-- refuses and sets a column of the row being written, which the runtime account may do
-- anyway.
-- -------------------------------------------------------------------------------------------------

CREATE OR REPLACE TRIGGER trg_media_before_insert
BEFORE INSERT ON media
FOR EACH ROW
BEGIN
    DECLARE v_is_active BOOLEAN DEFAULT NULL;

    SET v_is_active = (SELECT l.is_active FROM media_licenses AS l WHERE l.id = NEW.license_id);

    IF v_is_active = FALSE THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A license that is not active cannot be newly assigned';
    END IF;

    SET NEW.is_license_attribution_required = (
        SELECT l.is_attribution_required FROM media_licenses AS l WHERE l.id = NEW.license_id
    );
END;
