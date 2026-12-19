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
