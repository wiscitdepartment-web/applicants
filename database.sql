CREATE DATABASE IF NOT EXISTS applicant_intake
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE applicant_intake;

CREATE TABLE IF NOT EXISTS submissions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    applicant_name VARCHAR(120) NOT NULL,
    email VARCHAR(254) NOT NULL,
    phone VARCHAR(40) DEFAULT NULL,
    department VARCHAR(80) DEFAULT NULL,
    position VARCHAR(160) NOT NULL,
    application_type VARCHAR(30) DEFAULT NULL,
    details MEDIUMTEXT DEFAULT NULL,
    current_address VARCHAR(255) NOT NULL,
    date_of_birth DATE NOT NULL,
    age SMALLINT UNSIGNED NOT NULL,
    software_proficiency TEXT NOT NULL,
    educational_attainment VARCHAR(60) NOT NULL,
    year_graduated VARCHAR(20) NOT NULL,
    years_of_experience DECIMAL(4,1) NOT NULL,
    willing_deploy VARCHAR(3) NOT NULL,
    licenses_certificates TEXT NOT NULL,
    prc_tesda_number VARCHAR(60) DEFAULT NULL,
    photo_path VARCHAR(255) DEFAULT NULL,
    tor_path VARCHAR(255) DEFAULT NULL,
    cv_path VARCHAR(255) DEFAULT NULL,
    status ENUM('Pending', 'Reviewed', 'Shortlisted', 'Rejected') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_submissions_created_at (created_at),
    KEY idx_submissions_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS intake_sessions (
    id VARCHAR(128) NOT NULL,
    data MEDIUMBLOB NOT NULL,
    expires_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_intake_sessions_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS intake_files (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    session_id VARCHAR(128) NOT NULL,
    field_name VARCHAR(20) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    extension VARCHAR(10) NOT NULL,
    contents LONGBLOB NOT NULL,
    size INT UNSIGNED NOT NULL,
    submission_id BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_intake_files_session (session_id),
    KEY idx_intake_files_submission (submission_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS intake_upload_chunks (
    upload_id CHAR(64) NOT NULL,
    session_id VARCHAR(128) NOT NULL,
    field_name VARCHAR(20) NOT NULL,
    chunk_index INT UNSIGNED NOT NULL,
    total_chunks INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    data MEDIUMBLOB NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (upload_id, chunk_index),
    KEY idx_intake_chunks_session (session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(80) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admins_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
