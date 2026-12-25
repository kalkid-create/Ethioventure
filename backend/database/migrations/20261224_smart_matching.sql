ALTER TABLE matches
  ADD COLUMN industry_score DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER score,
  ADD COLUMN stage_score DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER industry_score,
  ADD COLUMN investment_score DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER stage_score,
  ADD COLUMN location_score DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER investment_score,
  ADD COLUMN reasons TEXT NULL AFTER location_score,
  ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP AFTER created_at,
  ADD KEY idx_matches_startup_score (startup_id, score),
  ADD KEY idx_matches_investor_score (investor_id, score);
