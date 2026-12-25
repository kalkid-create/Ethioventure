ALTER TABLE investors
  ADD COLUMN investor_type VARCHAR(40) NULL AFTER description,
  ADD COLUMN location VARCHAR(120) NULL AFTER investor_type,
  ADD COLUMN website VARCHAR(255) NULL AFTER location,
  ADD COLUMN contact_phone VARCHAR(40) NULL AFTER website,
  ADD COLUMN investment_interests TEXT NULL AFTER contact_phone,
  ADD COLUMN preferred_industries TEXT NULL AFTER investment_interests,
  ADD COLUMN preferred_stages TEXT NULL AFTER preferred_industries,
  ADD COLUMN preferred_locations TEXT NULL AFTER preferred_stages,
  ADD COLUMN profile_image_path VARCHAR(255) NULL AFTER preferred_locations,
  ADD UNIQUE KEY unique_investor_user (user_id);
