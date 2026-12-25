ALTER TABLE startups
  ADD COLUMN website VARCHAR(255) NULL AFTER location,
  ADD COLUMN contact_email VARCHAR(190) NULL AFTER website,
  ADD COLUMN contact_phone VARCHAR(40) NULL AFTER contact_email,
  ADD COLUMN founded_year SMALLINT UNSIGNED NULL AFTER contact_phone,
  ADD COLUMN team_size INT UNSIGNED NULL AFTER founded_year,
  ADD COLUMN logo_path VARCHAR(255) NULL AFTER team_size,
  ADD UNIQUE KEY unique_startup_user (user_id);
