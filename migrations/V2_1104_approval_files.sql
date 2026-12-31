-- V2.1104 Several attachments per LOG and LGT approval request.
CREATE TABLE IF NOT EXISTS log_approval_files (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    approval_id INT UNSIGNED NOT NULL,
    stored_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime VARCHAR(150) NOT NULL,
    size INT UNSIGNED NOT NULL DEFAULT 0,
    sort_no SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_log_approval_files_approval (approval_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS ceo_approval_files (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    approval_id INT UNSIGNED NOT NULL,
    stored_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime VARCHAR(150) NOT NULL,
    size INT UNSIGNED NOT NULL DEFAULT 0,
    sort_no SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ceo_approval_files_approval (approval_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
