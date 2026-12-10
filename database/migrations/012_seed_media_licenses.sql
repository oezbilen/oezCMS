-- -------------------------------------------------------------------------------------------------
-- Seed Data: Media Licenses
--
-- The licenses every site may meet: CC0 1.0, which asks for no attribution, and the six
-- Creative Commons 4.0 licenses, which all require it. Names are written the way
-- Creative Commons writes them, and URLs lead to the human-readable deed.
--
-- Agency licenses are not seeded. Which ones a site needs depends on where it buys, so
-- the operator adds them (ADR 0020).
--
-- ORDER BY keeps the ids reproducible, as in the locale seed.
-- -------------------------------------------------------------------------------------------------

INSERT INTO media_licenses (code, name, url, is_attribution_required)
SELECT seed.code, seed.name, seed.url, seed.is_attribution_required
FROM (
    SELECT 'cc0-1.0' AS code, 'CC0 1.0' AS name,
           'https://creativecommons.org/publicdomain/zero/1.0/' AS url,
           FALSE AS is_attribution_required, 10 AS sort_order
    UNION ALL SELECT 'cc-by-4.0',       'CC BY 4.0',       'https://creativecommons.org/licenses/by/4.0/',       TRUE, 20
    UNION ALL SELECT 'cc-by-sa-4.0',    'CC BY-SA 4.0',    'https://creativecommons.org/licenses/by-sa/4.0/',    TRUE, 30
    UNION ALL SELECT 'cc-by-nd-4.0',    'CC BY-ND 4.0',    'https://creativecommons.org/licenses/by-nd/4.0/',    TRUE, 40
    UNION ALL SELECT 'cc-by-nc-4.0',    'CC BY-NC 4.0',    'https://creativecommons.org/licenses/by-nc/4.0/',    TRUE, 50
    UNION ALL SELECT 'cc-by-nc-sa-4.0', 'CC BY-NC-SA 4.0', 'https://creativecommons.org/licenses/by-nc-sa/4.0/', TRUE, 60
    UNION ALL SELECT 'cc-by-nc-nd-4.0', 'CC BY-NC-ND 4.0', 'https://creativecommons.org/licenses/by-nc-nd/4.0/', TRUE, 70
) AS seed
ORDER BY seed.sort_order;
