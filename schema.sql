CREATE TABLE IF NOT EXISTS owners (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  email VARCHAR(254) NULL,
  email_verified_at DATETIME NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_settings (
  setting_key VARCHAR(40) NOT NULL PRIMARY KEY,
  setting_value JSON NOT NULL,
  owner_updated TINYINT(1) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS media_files (
  id CHAR(36) NOT NULL PRIMARY KEY,
  storage_name VARCHAR(80) NOT NULL UNIQUE,
  original_name VARCHAR(180) NOT NULL,
  media_kind ENUM('photo', 'cv', 'voice') NOT NULL,
  mime_type VARCHAR(80) NOT NULL,
  byte_size BIGINT UNSIGNED NOT NULL,
  status ENUM('draft', 'published') NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  published_at DATETIME NULL,
  INDEX media_kind_status (media_kind, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS owner_sessions (
  session_hash CHAR(64) NOT NULL PRIMARY KEY,
  owner_id TINYINT UNSIGNED NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  user_agent VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  INDEX owner_sessions_expiry (expires_at),
  CONSTRAINT owner_sessions_owner_fk FOREIGN KEY (owner_id) REFERENCES owners(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  was_successful TINYINT(1) NOT NULL DEFAULT 0,
  INDEX login_attempt_window (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_activity (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  owner_id TINYINT UNSIGNED NOT NULL,
  action VARCHAR(80) NOT NULL,
  detail JSON NULL,
  ip_address VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX admin_activity_created (created_at),
  CONSTRAINT admin_activity_owner_fk FOREIGN KEY (owner_id) REFERENCES owners(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recovery_tokens (
  token_hash CHAR(64) NOT NULL PRIMARY KEY,
  owner_id TINYINT UNSIGNED NOT NULL,
  purpose ENUM('verify_email', 'password_reset') NOT NULL,
  expires_at DATETIME NOT NULL,
  consumed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT recovery_tokens_owner_fk FOREIGN KEY (owner_id) REFERENCES owners(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS backup_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  operation ENUM('export', 'restore') NOT NULL,
  status ENUM('success', 'failure') NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX backup_history_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES
  ('profile', JSON_OBJECT(
    'name', 'MUBTASIM FUAD',
    'title', 'HR, ADMIN & COMPLIANCE EXECUTIVE',
    'intro', 'Dedicated Human Resources, General Administration, and Statutory Compliance professional in Bangladesh focused on structured people operations, regulatory accuracy, and sustainable organizational growth.',
    'bio', 'HR professional with 2+ years of hands-on experience in human resource management, general administration and statutory compliance at one of Bangladesh''s leading plastic toy manufacturers. Skilled in recruitment, attendance and leave management, employee records and license documentation. Currently pursuing an EMBA at the University of Dhaka and looking to contribute to organizational growth through sound HR practices.',
    'email', 'fh0062910@gmail.com',
    'phone', '+88 01956-963676',
    'alternatePhone', '+88 01821-616290',
    'location', 'Dhaka, Bangladesh',
    'address', 'Molla Bari 02, South Shanarpar, Siddhirgonj, Narayanganj, Bangladesh.',
    'photoId', NULL,
    'photoRemoved', FALSE,
    'social', JSON_OBJECT('linkedin', '', 'facebook', '', 'instagram', '')
  )),
  ('cv', JSON_OBJECT('fileId', NULL, 'publicDownload', TRUE, 'removed', FALSE)),
  ('experience', JSON_ARRAY()),
  ('education', JSON_ARRAY()),
  ('skills', JSON_ARRAY()),
  ('languages', JSON_ARRAY()),
  ('certifications', JSON_ARRAY()),
  ('references', JSON_ARRAY()),
  ('appearance', JSON_OBJECT(
    'theme', 'classic',
    'navy', '#101d35',
    'gold', '#c8a45d',
    'fontBody', 'Inter',
    'fontHeading', 'Playfair Display',
    'sectionSpacing', '4.5rem',
    'layout', 'executive',
    'background', '#ffffff',
    'animations', TRUE
  )),
  ('sections', JSON_OBJECT(
    'items', JSON_ARRAY(
      JSON_OBJECT('id', 'home', 'label', 'Home', 'enabled', TRUE, 'order', 1),
      JSON_OBJECT('id', 'about', 'label', 'About', 'enabled', TRUE, 'order', 2),
      JSON_OBJECT('id', 'experience', 'label', 'Experience', 'enabled', TRUE, 'order', 3),
      JSON_OBJECT('id', 'education', 'label', 'Education', 'enabled', TRUE, 'order', 4),
      JSON_OBJECT('id', 'skills', 'label', 'Skills', 'enabled', TRUE, 'order', 5),
      JSON_OBJECT('id', 'languages', 'label', 'Languages', 'enabled', TRUE, 'order', 6),
      JSON_OBJECT('id', 'references', 'label', 'References', 'enabled', TRUE, 'order', 7),
      JSON_OBJECT('id', 'contact', 'label', 'Contact', 'enabled', TRUE, 'order', 8)
    ),
    'footer', 'Dedicated HR, administration, and compliance professional focused on thoughtful people operations, regulatory accuracy, and sustainable organizational growth.'
  )),
  ('seo', JSON_OBJECT(
    'title', 'Mubtasim Fuad | HR, Admin & Compliance Executive',
    'description', 'Explore Mubtasim Fuad''s professional portfolio, featuring HR management, administration, statutory compliance, recruitment, professional experience and education.',
    'canonicalUrl', '',
    'socialImage', '',
    'robots', 'index,follow',
    'structuredDataEnabled', TRUE,
    'structuredData', JSON_OBJECT()
  )),
  ('website', JSON_OBJECT(
    'name', 'Mubtasim Fuad',
    'domain', '',
    'maintenanceMode', FALSE,
    'sitemapEnabled', TRUE,
    'voicePlayer', JSON_OBJECT(
      'title', 'Mubtasim Fuad – Personal Introduction',
      'subtitle', 'Get to know me through my personal voice introduction.'
    ),
    'publicFeatures', JSON_OBJECT('voiceIntroduction', TRUE, 'contactForm', TRUE, 'cvDownload', TRUE)
  )),
  ('security', JSON_OBJECT('sessionMinutes', 480, 'recoveryEmail', ''));
