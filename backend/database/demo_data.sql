-- Synthetic local-development fixtures for Ethio Venture.
-- Import only after ethio_venture.sql into a fresh, empty database.
-- All demo accounts use the public local-only password documented in README.
-- Never reuse these accounts or credentials in a deployed environment.

START TRANSACTION;

INSERT INTO industries (id, name) VALUES
  (1, 'agriculture'),
  (2, 'education'),
  (3, 'climate-energy'),
  (4, 'technology'),
  (5, 'finance');

INSERT INTO users (id, name, email, password_hash, role, status) VALUES
  (1, 'Demo Administrator', 'demo.admin@example.test', '$2y$10$RG5KFQSZpz5Yfq/pTgSUTOwHys6GtC8.ofQZPfdvScgsRnFqEv3HG', 'admin', 'active'),
  (2, 'Abel Tesfaye', 'demo.startup1@example.test', '$2y$10$RG5KFQSZpz5Yfq/pTgSUTOwHys6GtC8.ofQZPfdvScgsRnFqEv3HG', 'startup', 'active'),
  (3, 'Mimi Bekele', 'demo.startup2@example.test', '$2y$10$RG5KFQSZpz5Yfq/pTgSUTOwHys6GtC8.ofQZPfdvScgsRnFqEv3HG', 'startup', 'active'),
  (4, 'Yonas Alemu', 'demo.startup3@example.test', '$2y$10$RG5KFQSZpz5Yfq/pTgSUTOwHys6GtC8.ofQZPfdvScgsRnFqEv3HG', 'startup', 'active'),
  (5, 'Sara Mekonnen', 'demo.investor1@example.test', '$2y$10$RG5KFQSZpz5Yfq/pTgSUTOwHys6GtC8.ofQZPfdvScgsRnFqEv3HG', 'investor', 'active'),
  (6, 'Daniel Girma', 'demo.investor2@example.test', '$2y$10$RG5KFQSZpz5Yfq/pTgSUTOwHys6GtC8.ofQZPfdvScgsRnFqEv3HG', 'investor', 'active');

INSERT INTO startups
  (id, user_id, name, industry_id, description, funding_needed, stage,
   location, website, contact_email, founded_year, team_size)
VALUES
  (1, 2, 'Blue Nile AgriTech', 1,
   'Climate-smart inputs, market information, and mobile-first advisory services help smallholder farmers improve yields and resilience.',
   750000.00, 'seed', 'Bahir Dar, Ethiopia',
   'https://example.test/blue-nile-agritech', 'demo.startup1@example.test', 2022, 12),
  (2, 3, 'Lemat Learning', 2,
   'Localized digital learning and teacher tools bring low-bandwidth lessons in Ethiopian languages to secondary students.',
   450000.00, 'pre-seed', 'Addis Ababa, Ethiopia',
   'https://example.test/lemat-learning', 'demo.startup2@example.test', 2023, 8),
  (3, 4, 'Walia Solar Works', 3,
   'Productive-use solar systems and local service networks support small businesses and community facilities outside major cities.',
   1200000.00, 'series-a', 'Hawassa, Ethiopia',
   'https://example.test/walia-solar', 'demo.startup3@example.test', 2021, 19);

INSERT INTO investors
  (id, user_id, name, firm, investment_range_min, investment_range_max,
   description, investor_type, location, website, investment_interests,
   preferred_industries, preferred_stages, preferred_locations)
VALUES
  (1, 5, 'Sara Mekonnen', 'Rift Valley Impact Partners',
   100000.00, 1500000.00,
   'Early-stage impact investor supporting Ethiopian ventures in agriculture, education, and climate resilience.',
   'angel', 'Addis Ababa, Ethiopia',
   'https://example.test/rift-valley-impact',
   'Climate-smart agriculture, education access, and measurable social impact.',
   '["agriculture","education","climate-energy"]',
   '["pre-seed","seed","series-a"]',
   '["Bahir Dar","Addis Ababa","Hawassa"]'),
  (2, 6, 'Daniel Girma', 'Addis Frontier Ventures',
   250000.00, 2500000.00,
   'Diaspora-backed venture investor interested in scalable technology and clean-energy businesses operating in Ethiopia.',
   'venture-capital', 'Washington, DC, United States',
   'https://example.test/addis-frontier',
   'Renewable energy, software platforms, and technology-enabled services.',
   '["climate-energy","technology","finance"]',
   '["seed","series-a","growth"]',
   '["Hawassa","Addis Ababa","Ethiopia"]');

INSERT INTO matches
  (id, startup_id, investor_id, score, industry_score, stage_score,
   investment_score, location_score, reasons, status,
   connection_request_message, connection_requested_by_user_id,
   connection_requested_at, connection_responded_at, created_at, updated_at)
VALUES
  (1, 1, 1, 100.00, 100.00, 100.00, 100.00, 100.00,
   '["Industry alignment","Stage fit","Funding range fit","Location fit"]',
   'connection_requested',
   'We are scaling our farmer advisory service and would value a conversation about our seed round.',
   2, '2026-12-20 09:00:00', NULL,
   '2026-12-20 09:00:00', '2026-12-20 09:00:00'),
  (2, 2, 1, 96.00, 100.00, 100.00, 100.00, 80.00,
   '["Education impact","Early-stage fit","Funding range fit","Regional fit"]',
   'accepted',
   'We are expanding localized digital learning and would be glad to share our pilot results.',
   3, '2026-12-18 10:30:00', '2026-12-19 08:15:00',
   '2026-12-18 10:30:00', '2026-12-19 08:15:00'),
  (3, 3, 2, 92.00, 100.00, 100.00, 100.00, 60.00,
   '["Clean-energy alignment","Growth potential","Funding range fit","Location fit"]',
   'declined',
   'We are raising a growth round for productive-use solar deployments in southern Ethiopia.',
   4, '2026-12-15 12:00:00', '2026-12-16 14:45:00',
   '2026-12-15 12:00:00', '2026-12-16 14:45:00'),
  (4, 1, 2, 78.00, 40.00, 100.00, 100.00, 80.00,
   '["Adjacent sector fit","Stage fit","Funding range fit","Location fit"]',
   'suggested', NULL, NULL, NULL, NULL,
   '2026-12-24 09:00:00', '2026-12-24 09:00:00');

INSERT INTO funding_requests
  (id, startup_id, amount, title, description, status)
VALUES
  (1, 1, 750000.00, 'Farmer onboarding and field operations',
   'ETB funding for farmer onboarding, field operations, and expansion of advisory services.',
   'open'),
  (2, 2, 450000.00, 'Localized learning content and school pilots',
   'ETB funding for localized learning content and additional school pilots.',
   'open'),
  (3, 3, 1200000.00, 'Solar inventory and service network expansion',
   'ETB funding for solar inventory and service network expansion.',
   'funded');

INSERT INTO investments
  (id, investor_id, startup_id, amount, status)
VALUES
  (1, 1, 2, 300000.00, 'approved'),
  (2, 1, 3, 500000.00, 'completed');

INSERT INTO conversations (id, match_id, created_at, updated_at)
VALUES (1, 2, '2026-12-19 08:30:00', '2026-12-19 09:15:00');

INSERT INTO messages
  (id, conversation_id, sender_id, recipient_id, body, created_at, read_at)
VALUES
  (1, 1, 3,  5,
   'Thank you for accepting. I can share our pilot outcomes and expansion budget this week.',
   '2026-12-19 08:45:00', '2026-12-19 09:00:00'),
  (2, 1, 5,  3,
   'Thanks for the introduction. Please send the school pilot summary and current unit economics.',
   '2026-12-19 09:15:00', NULL);

INSERT INTO notifications
  (id, user_id, title, body, notification_type, related_type, related_id,
   action_url, is_read, read_at, created_at)
VALUES
  (1, 5, 'New connection request',
   'Blue Nile AgriTech wants to connect with you.',
   'connection_request', 'match', 1, '/pages/matching/index.html',
   FALSE, NULL, '2026-12-20 09:00:00'),
  (2, 3, 'Connection accepted',
   'Rift Valley Impact Partners accepted your connection request.',
   'connection_accepted', 'match', 2, '/pages/matching/index.html',
   TRUE, '2026-12-19 08:30:00', '2026-12-19 08:15:00'),
  (3, 4, 'Connection request declined',
   'Addis Frontier Ventures declined your connection request.',
   'connection_declined', 'match', 3, '/pages/matching/index.html',
   FALSE, NULL, '2026-12-16 14:45:00'),
  (4, 3, 'New message',
   'Sara Mekonnen sent you a message.',
   'new_message', 'conversation', 1,
   '/pages/messages/conversation.html?conversation=1',
   FALSE, NULL, '2026-12-19 09:15:00');

INSERT INTO documents (id, user_id, title, file_path, file_type) VALUES
  (1, 2, 'Blue Nile AgriTech - Pitch Deck.pdf',
   'storage/documents/demo-blue-nile-agritech-pitch.pdf', 'application/pdf'),
  (2, 3, 'Lemat Learning - Pilot Summary.pdf',
   'storage/documents/demo-lemat-learning-pilot.pdf', 'application/pdf'),
  (3, 4, 'Walia Solar Works - Pitch Deck.pdf',
   'storage/documents/demo-walia-solar-pitch.pdf', 'application/pdf');

COMMIT;
