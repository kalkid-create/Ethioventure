CREATE DATABASE IF NOT EXISTS ethio_venture CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ethio_venture;

CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('startup','investor','admin') NOT NULL,
  status ENUM('pending','active','suspended') DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE industries (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL UNIQUE);

CREATE TABLE startups (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(180) NOT NULL,
  industry_id INT UNSIGNED,
  description TEXT,
  funding_needed DECIMAL(15,2) DEFAULT 0,
  stage VARCHAR(80),
  location VARCHAR(120),
  website VARCHAR(255),
  contact_email VARCHAR(190),
  contact_phone VARCHAR(40),
  founded_year SMALLINT UNSIGNED,
  team_size INT UNSIGNED,
  logo_path VARCHAR(255),
  UNIQUE KEY unique_startup_user (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (industry_id) REFERENCES industries(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE investors (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(180) NOT NULL,
  firm VARCHAR(180),
  investment_range_min DECIMAL(15,2) DEFAULT 0,
  investment_range_max DECIMAL(15,2) DEFAULT 0,
  description TEXT,
  investor_type VARCHAR(40),
  location VARCHAR(120),
  website VARCHAR(255),
  contact_phone VARCHAR(40),
  investment_interests TEXT,
  preferred_industries TEXT,
  preferred_stages TEXT,
  preferred_locations TEXT,
  profile_image_path VARCHAR(255),
  UNIQUE KEY unique_investor_user (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE funding_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  startup_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT,
  status ENUM('draft','open','closed','funded') DEFAULT 'draft',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (startup_id) REFERENCES startups(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE matches (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  startup_id BIGINT UNSIGNED NOT NULL,
  investor_id BIGINT UNSIGNED NOT NULL,
  score DECIMAL(5,2) DEFAULT 0,
  industry_score DECIMAL(5,2) NOT NULL DEFAULT 0,
  stage_score DECIMAL(5,2) NOT NULL DEFAULT 0,
  investment_score DECIMAL(5,2) NOT NULL DEFAULT 0,
  location_score DECIMAL(5,2) NOT NULL DEFAULT 0,
  reasons TEXT,
  status ENUM('suggested','connected','accepted','declined') DEFAULT 'suggested',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY unique_match (startup_id, investor_id),
  KEY idx_matches_startup_score (startup_id, score),
  KEY idx_matches_investor_score (investor_id, score),
  FOREIGN KEY (startup_id) REFERENCES startups(id) ON DELETE CASCADE,
  FOREIGN KEY (investor_id) REFERENCES investors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE conversations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  match_id BIGINT UNSIGNED,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  conversation_id BIGINT UNSIGNED NOT NULL,
  sender_id BIGINT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
  FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE documents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(180) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  file_type VARCHAR(80),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(180) NOT NULL,
  body TEXT,
  is_read BOOLEAN DEFAULT FALSE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE investments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  investor_id BIGINT UNSIGNED NOT NULL,
  startup_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  status ENUM('pending','approved','completed','cancelled') DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (investor_id) REFERENCES investors(id) ON DELETE CASCADE,
  FOREIGN KEY (startup_id) REFERENCES startups(id) ON DELETE CASCADE
) ENGINE=InnoDB;
