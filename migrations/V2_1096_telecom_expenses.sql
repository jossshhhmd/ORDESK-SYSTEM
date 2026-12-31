CREATE TABLE IF NOT EXISTS tem_files (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    control_no VARCHAR(20) NOT NULL,
    status VARCHAR(10) NOT NULL DEFAULT 'DRAFT',
    branch VARCHAR(80) NOT NULL,
    company VARCHAR(150) NOT NULL,
    total DECIMAL(12,2) NOT NULL DEFAULT 0,
    prepared_by INT NOT NULL,
    prepared_name VARCHAR(150) NOT NULL DEFAULT '',
    submitted_at DATETIME NULL,
    decided_by INT NULL,
    decided_name VARCHAR(150) NULL,
    decided_title VARCHAR(150) NULL,
    decided_at DATETIME NULL,
    remark VARCHAR(500) NULL,
    signature_path VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tem_control (control_no),
    KEY idx_tem_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS tem_lines (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    file_id INT UNSIGNED NOT NULL,
    load_type VARCHAR(100) NOT NULL DEFAULT '',
    mobile_no VARCHAR(30) NOT NULL DEFAULT '',
    loaded_at DATETIME NULL,
    cover_from DATE NULL,
    cover_to DATE NULL,
    amount DECIMAL(10,2) NULL,
    paid_via VARCHAR(30) NOT NULL DEFAULT '',
    ref_no VARCHAR(60) NOT NULL DEFAULT '',
    ref_key VARCHAR(60) NULL,
    receipt_path VARCHAR(255) NULL,
    receipt_name VARCHAR(255) NULL,
    receipt_mime VARCHAR(60) NULL,
    receipt_hash CHAR(64) NULL,
    receipt_key CHAR(64) NULL,
    UNIQUE KEY uq_tem_ref (ref_key),
    UNIQUE KEY uq_tem_receipt (receipt_key),
    KEY idx_tem_file (file_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS tem_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    file_id INT UNSIGNED NOT NULL,
    control_no VARCHAR(20) NOT NULL,
    action VARCHAR(20) NOT NULL,
    details VARCHAR(600) NOT NULL DEFAULT '',
    user_id INT NOT NULL,
    user_name VARCHAR(150) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_tem_log_file (file_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS tem_seq (
    year SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
    last_no INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
