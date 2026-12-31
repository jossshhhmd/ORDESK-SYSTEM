-- Display Asset: one code per asset type + SC. Keeps display_code (old stickers stay searchable) and updated_at (row dates).
UPDATE display_assets d
JOIN (
    SELECT asset_type, sc_tag, SUBSTRING_INDEX(GROUP_CONCAT(base_code ORDER BY updated_at DESC, id DESC), ',', 1) AS keep_code
    FROM display_assets
    WHERE base_code IS NOT NULL AND base_code <> ''
    GROUP BY asset_type, sc_tag
) k ON k.asset_type = d.asset_type AND k.sc_tag = d.sc_tag
SET d.base_code = k.keep_code, d.updated_at = d.updated_at;
