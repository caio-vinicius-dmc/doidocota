-- DoidoCota. Esquema completo para instalação em um banco vazio.
CREATE TABLE IF NOT EXISTS admins (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(48) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_limits (
    client_key CHAR(64) CHARACTER SET ascii PRIMARY KEY,
    attempts SMALLINT UNSIGNED NOT NULL,
    expires_at DATETIME NOT NULL,
    INDEX login_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS people (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    joined_month DATE NOT NULL,
    archived_month DATE NULL,
    photo MEDIUMBLOB NULL,
    photo_key CHAR(32) CHARACTER SET ascii NULL,
    INDEX people_membership (joined_month, archived_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS monthly_status (
    month DATE NOT NULL,
    person_id INT UNSIGNED NOT NULL,
    status ENUM('pago', 'em_dia', 'devendo', 'isento', 'contribuiu') NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (month, person_id),
    CONSTRAINT monthly_person FOREIGN KEY (person_id) REFERENCES people(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS expenses (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    month DATE NOT NULL,
    series_key CHAR(32) CHARACTER SET ascii NOT NULL,
    description VARCHAR(120) NOT NULL,
    cents INT UNSIGNED NOT NULL,
    quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    recurring TINYINT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY expense_series_month (month, series_key),
    CONSTRAINT expense_positive CHECK (cents > 0),
    CONSTRAINT expense_quantity CHECK (quantity BETWEEN 1 AND 9999)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_state (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    last_closed_month DATE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quota_rates (
    month DATE NOT NULL PRIMARY KEY,
    cents INT UNSIGNED NOT NULL,
    CONSTRAINT quota_positive CHECK (cents > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS monthly_quotas (
    month DATE NOT NULL PRIMARY KEY,
    cents INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS monthly_due_dates (
    month DATE NOT NULL PRIMARY KEY,
    due_date DATE NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS month_closures (
    month DATE NOT NULL PRIMARY KEY,
    opening_cents BIGINT NOT NULL,
    collected_cents BIGINT UNSIGNED NOT NULL,
    spent_cents BIGINT UNSIGNED NOT NULL,
    balance_cents BIGINT NOT NULL,
    quota_cents INT UNSIGNED NULL,
    closed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS expense_consolidations (
    month DATE NOT NULL PRIMARY KEY,
    total_cents BIGINT UNSIGNED NOT NULL,
    consolidated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS closed_month_people (
    month DATE NOT NULL,
    person_id INT UNSIGNED NOT NULL,
    status ENUM('pago', 'em_dia', 'devendo', 'isento', 'contribuiu') NOT NULL,
    share_cents BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (month, person_id),
    CONSTRAINT closed_people_month FOREIGN KEY (month) REFERENCES month_closures(month) ON DELETE CASCADE,
    CONSTRAINT closed_people_person FOREIGN KEY (person_id) REFERENCES people(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wall_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    password_hash VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A reimportação acrescenta o status nas instalações oficiais anteriores.
SET @doidocota_status_sql = IF(
    (SELECT COLUMN_TYPE LIKE '%contribuiu%' FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'monthly_status' AND COLUMN_NAME = 'status'),
    'DO 0',
    'ALTER TABLE monthly_status MODIFY COLUMN status ENUM(''pago'', ''em_dia'', ''devendo'', ''isento'', ''contribuiu'') NOT NULL'
);
PREPARE doidocota_status FROM @doidocota_status_sql;
EXECUTE doidocota_status;
DEALLOCATE PREPARE doidocota_status;

SET @doidocota_closed_status_sql = IF(
    (SELECT COLUMN_TYPE LIKE '%contribuiu%' FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'closed_month_people' AND COLUMN_NAME = 'status'),
    'DO 0',
    'ALTER TABLE closed_month_people MODIFY COLUMN status ENUM(''pago'', ''em_dia'', ''devendo'', ''isento'', ''contribuiu'') NOT NULL'
);
PREPARE doidocota_closed_status FROM @doidocota_closed_status_sql;
EXECUTE doidocota_closed_status;
DEALLOCATE PREPARE doidocota_closed_status;

CREATE TABLE IF NOT EXISTS monthly_contribution_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    month DATE NOT NULL,
    person_id INT UNSIGNED NOT NULL,
    description VARCHAR(120) NOT NULL,
    quantity SMALLINT UNSIGNED NOT NULL,
    INDEX contribution_month_person (month, person_id),
    CONSTRAINT contribution_status FOREIGN KEY (month, person_id) REFERENCES monthly_status(month, person_id) ON DELETE CASCADE,
    CONSTRAINT contribution_quantity CHECK (quantity BETWEEN 1 AND 9999)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO finance_state (id) VALUES (1);
