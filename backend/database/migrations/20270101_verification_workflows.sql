-- Ethio Venture verification workflow migration
-- Run once after backing up the database.

ALTER TABLE users
    ADD COLUMN verification_status ENUM(
        'INCOMPLETE',
        'PENDING',
        'APPROVED',
        'REJECTED'
    ) NOT NULL DEFAULT 'INCOMPLETE'
        AFTER status,
    ADD COLUMN verification_submitted_at DATETIME NULL
        AFTER verification_status,
    ADD COLUMN verification_reviewed_at DATETIME NULL
        AFTER verification_submitted_at,
    ADD COLUMN verification_rejection_reason TEXT NULL
        AFTER verification_reviewed_at;

CREATE TABLE verification_applications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    role ENUM('startup','investor') NOT NULL,
    status ENUM('INCOMPLETE','PENDING','APPROVED','REJECTED')
        NOT NULL DEFAULT 'INCOMPLETE',
    application_data JSON NOT NULL,
    rejection_reason TEXT NULL,
    submitted_at DATETIME NULL,
    reviewed_at DATETIME NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_verification_application_user (user_id),
    KEY idx_verification_status (status),
    CONSTRAINT fk_verification_application_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_verification_application_reviewer
        FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE documents
    ADD COLUMN application_id BIGINT UNSIGNED NULL AFTER user_id,
    ADD COLUMN document_category VARCHAR(40) NULL AFTER application_id,
    ADD KEY idx_documents_application (application_id),
    ADD CONSTRAINT fk_documents_application
        FOREIGN KEY (application_id)
        REFERENCES verification_applications(id)
        ON DELETE CASCADE;

UPDATE users
SET verification_status = CASE
    WHEN role = 'admin' THEN 'APPROVED'
    WHEN role IN ('startup','investor') THEN 'APPROVED'
    ELSE 'INCOMPLETE'
END;

UPDATE users
SET status = 'active'
WHERE role IN ('startup','investor')
  AND status = 'pending';
