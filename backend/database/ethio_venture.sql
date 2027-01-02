-- Ethio Venture complete fresh-install schema.
-- Create and select an empty database before importing this file.
-- Includes the profile, matching, messaging, notification, and password-reset
-- schema currently required by the application.

CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('startup','investor','admin') NOT NULL,
  status ENUM('pending','active','suspended') NOT NULL DEFAULT 'pending',
  verification_status ENUM(
    'INCOMPLETE','PENDING','APPROVED','REJECTED'
  ) NOT NULL DEFAULT 'INCOMPLETE',
  verification_submitted_at DATETIME NULL,
  verification_reviewed_at DATETIME NULL,
  verification_rejection_reason TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- New and existing startup/investor accounts may sign in before
-- their verification application is reviewed.

CREATE TABLE industries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE startups (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(180) NOT NULL,
  industry_id INT UNSIGNED NULL,
  description TEXT NULL,
  funding_needed DECIMAL(15,2) DEFAULT 0,
  stage VARCHAR(80) NULL,
  location VARCHAR(120) NULL,
  website VARCHAR(255) NULL,
  contact_email VARCHAR(190) NULL,
  contact_phone VARCHAR(40) NULL,
  founded_year SMALLINT UNSIGNED NULL,
  team_size INT UNSIGNED NULL,
  logo_path VARCHAR(255) NULL,
  UNIQUE KEY unique_startup_user (user_id),
  CONSTRAINT fk_startups_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_startups_industry
    FOREIGN KEY (industry_id) REFERENCES industries(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE investors (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(180) NOT NULL,
  firm VARCHAR(180) NULL,
  investment_range_min DECIMAL(15,2) DEFAULT 0,
  investment_range_max DECIMAL(15,2) DEFAULT 0,
  description TEXT NULL,
  investor_type VARCHAR(40) NULL,
  location VARCHAR(120) NULL,
  website VARCHAR(255) NULL,
  contact_phone VARCHAR(40) NULL,
  investment_interests TEXT NULL,
  preferred_industries TEXT NULL,
  preferred_stages TEXT NULL,
  preferred_locations TEXT NULL,
  profile_image_path VARCHAR(255) NULL,
  UNIQUE KEY unique_investor_user (user_id),
  CONSTRAINT fk_investors_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_verification_application_user (user_id),
  KEY idx_verification_status (status),
  CONSTRAINT fk_verification_application_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_verification_application_reviewer
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE funding_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  startup_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT NULL,
  status ENUM('draft','open','closed','funded') DEFAULT 'draft',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_funding_requests_startup
    FOREIGN KEY (startup_id) REFERENCES startups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE matches (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  startup_id BIGINT UNSIGNED NOT NULL,
  investor_id BIGINT UNSIGNED NOT NULL,
  score DECIMAL(5,2) DEFAULT 0,
  industry_score DECIMAL(5,2) NOT NULL DEFAULT 0,
  stage_score DECIMAL(5,2) NOT NULL DEFAULT 0,
  investment_score DECIMAL(5,2) NOT NULL DEFAULT 0,
  location_score DECIMAL(5,2) NOT NULL DEFAULT 0,
  reasons TEXT NULL,
  status ENUM(
    'suggested',
    'connection_requested',
    'connected',
    'accepted',
    'declined'
  ) NOT NULL DEFAULT 'suggested',
  connection_request_message TEXT NULL,
  connection_requested_by_user_id BIGINT UNSIGNED NULL,
  connection_requested_at DATETIME NULL,
  connection_responded_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY unique_match (startup_id, investor_id),
  KEY idx_matches_startup_score (startup_id, score),
  KEY idx_matches_investor_score (investor_id, score),
  KEY idx_matches_request_status (status, connection_requested_at),
  KEY idx_matches_requester (connection_requested_by_user_id),
  CONSTRAINT fk_matches_startup
    FOREIGN KEY (startup_id) REFERENCES startups(id) ON DELETE CASCADE,
  CONSTRAINT fk_matches_investor
    FOREIGN KEY (investor_id) REFERENCES investors(id) ON DELETE CASCADE,
  CONSTRAINT fk_matches_requester_user
    FOREIGN KEY (connection_requested_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE conversations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  match_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_conversations_match (match_id),
  CONSTRAINT fk_conversations_match
    FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  conversation_id BIGINT UNSIGNED NOT NULL,
  sender_id BIGINT UNSIGNED NOT NULL,
  recipient_id BIGINT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at DATETIME NULL,
  KEY idx_messages_recipient_read (recipient_id, read_at),
  KEY idx_messages_conversation_created (conversation_id, created_at),
  CONSTRAINT fk_messages_conversation
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
  CONSTRAINT fk_messages_sender
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_messages_recipient_user
    FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE documents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  application_id BIGINT UNSIGNED NULL,
  document_category VARCHAR(40) NULL,
  title VARCHAR(180) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  file_type VARCHAR(80) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_documents_application (application_id),
  CONSTRAINT fk_documents_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_documents_application
    FOREIGN KEY (application_id)
    REFERENCES verification_applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(180) NOT NULL,
  body TEXT NULL,
  notification_type VARCHAR(32) NOT NULL DEFAULT 'general',
  related_type VARCHAR(32) NULL,
  related_id BIGINT UNSIGNED NULL,
  action_url VARCHAR(500) NULL,
  is_read BOOLEAN NOT NULL DEFAULT FALSE,
  read_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notifications_user_read_created (user_id, is_read, created_at),
  CONSTRAINT fk_notifications_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE investments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  investor_id BIGINT UNSIGNED NOT NULL,
  startup_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  status ENUM('pending','approved','completed','cancelled') DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_investments_investor
    FOREIGN KEY (investor_id) REFERENCES investors(id) ON DELETE CASCADE,
  CONSTRAINT fk_investments_startup
    FOREIGN KEY (startup_id) REFERENCES startups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_reset_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_password_reset_token_hash (token_hash),
  KEY idx_password_reset_user_unused (user_id, used_at, expires_at),
  CONSTRAINT fk_password_reset_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_reset_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email_hash CHAR(64) NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  requested_at DATETIME NOT NULL,
  KEY idx_password_reset_rate_email (email_hash, requested_at),
  KEY idx_password_reset_rate_ip (ip_hash, requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
