-- CareerTrack TEST database schema for MySQL 8.0.16 or newer.
-- This file is for the careertrack_test database only. Never use it against careertrack.
-- 8.0.16 is required so CHECK constraints are enforced (not only parsed).
-- Do not run this file until the database setup has been approved.
-- This script does not drop databases or tables.

CREATE DATABASE IF NOT EXISTS careertrack_test
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_0900_ai_ci;

USE careertrack_test;

CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY users_email_unique (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE applications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    company_name VARCHAR(150) NOT NULL,
    job_title VARCHAR(150) NOT NULL,
    location VARCHAR(150) NULL,
    job_url VARCHAR(2048) NULL,
    salary_min INT UNSIGNED NULL,
    salary_max INT UNSIGNED NULL,
    salary_currency CHAR(3) NULL,
    status ENUM(
        'saved',
        'applied',
        'screening',
        'interview',
        'offer',
        'accepted',
        'rejected',
        'withdrawn'
    ) NOT NULL DEFAULT 'saved',
    applied_on DATE NULL,
    deadline_on DATE NULL,
    description TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY applications_id_user_id_unique (id, user_id),
    KEY applications_user_id_status_index (user_id, status),
    -- Enforced CHECK requires MySQL 8.0.16 or newer.
    CONSTRAINT applications_salary_range_check CHECK (
        salary_min IS NULL OR salary_max IS NULL OR salary_min <= salary_max
    ),
    CONSTRAINT applications_user_id_foreign
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE application_status_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    old_status ENUM(
        'saved',
        'applied',
        'screening',
        'interview',
        'offer',
        'accepted',
        'rejected',
        'withdrawn'
    ) NULL,
    new_status ENUM(
        'saved',
        'applied',
        'screening',
        'interview',
        'offer',
        'accepted',
        'rejected',
        'withdrawn'
    ) NOT NULL,
    note VARCHAR(500) NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY application_status_history_user_id_index (user_id),
    KEY application_status_history_application_id_changed_at_index (application_id, changed_at),
    CONSTRAINT application_status_history_application_user_foreign
        FOREIGN KEY (application_id, user_id) REFERENCES applications (id, user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE interviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    interview_type ENUM('phone', 'video', 'onsite', 'technical') NOT NULL,
    scheduled_at DATETIME NOT NULL,
    location_or_link VARCHAR(2048) NULL,
    interviewer_name VARCHAR(150) NULL,
    outcome ENUM('scheduled', 'completed', 'passed', 'failed', 'cancelled') NOT NULL DEFAULT 'scheduled',
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY interviews_user_id_scheduled_at_index (user_id, scheduled_at),
    CONSTRAINT interviews_application_user_foreign
        FOREIGN KEY (application_id, user_id) REFERENCES applications (id, user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE notes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY notes_user_id_created_at_index (user_id, created_at),
    CONSTRAINT notes_application_user_foreign
        FOREIGN KEY (application_id, user_id) REFERENCES applications (id, user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE api_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    name VARCHAR(100) NULL,
    expires_at TIMESTAMP NULL,
    revoked_at TIMESTAMP NULL,
    last_used_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY api_tokens_token_hash_unique (token_hash),
    KEY api_tokens_user_id_index (user_id),
    CONSTRAINT api_tokens_user_id_foreign
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
