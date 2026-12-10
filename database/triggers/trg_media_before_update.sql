-- -------------------------------------------------------------------------------------------------
-- Enforce Media Entry Rules On Update
--
-- public_id is what other systems, and later URLs, refer to. A changed value would leave
-- every such reference pointing at nothing or at an entry it was never meant for.
-- Everything else about an entry may change, including the file it points at.
--
-- A license that is not active cannot be newly assigned (ADR 0020). An entry that already
-- cites it keeps it, so the test runs only when license_id changes.
--
-- The copy of the license's attribution flag is set again on every update, whatever the
-- caller supplied, as trg_media_before_insert sets it on insert. While the entry cites a
-- license, fk_media_license_attribution keeps the flag from changing, so the copy stays
-- what it was unless license_id changes.
--
-- The trigger runs with its definer's rights (ADR 0014). It only reads media_licenses,
-- refuses and sets a column of the row being written, which the runtime account may do
-- anyway.
-- -------------------------------------------------------------------------------------------------

CREATE OR REPLACE TRIGGER trg_media_before_update
BEFORE UPDATE ON media
FOR EACH ROW
BEGIN
    DECLARE v_is_active BOOLEAN DEFAULT NULL;

    IF NEW.public_id <> OLD.public_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'The public id of a media entry cannot change';
    END IF;

    IF NOT (NEW.license_id <=> OLD.license_id) THEN
        SET v_is_active = (SELECT l.is_active FROM media_licenses AS l WHERE l.id = NEW.license_id);

        IF v_is_active = FALSE THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'A license that is not active cannot be newly assigned';
        END IF;
    END IF;

    SET NEW.is_license_attribution_required = (
        SELECT l.is_attribution_required FROM media_licenses AS l WHERE l.id = NEW.license_id
    );
END;
