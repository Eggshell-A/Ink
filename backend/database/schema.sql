-- Ink database tables. Import into a new, dedicated database.
-- No existing databases or tables are dropped by this script.

CREATE TABLE ink_users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(20) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  birth_year SMALLINT UNSIGNED NOT NULL,
  contact VARCHAR(100) NULL,
  in_daily_pool TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ink_lines (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  position TINYINT UNSIGNED NOT NULL,
  body VARCHAR(120) NOT NULL,
  UNIQUE KEY uq_user_position (user_id, position),
  FOREIGN KEY (user_id) REFERENCES ink_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  body VARCHAR(280) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  INDEX idx_posts_timeline (id DESC),
  FOREIGN KEY (user_id) REFERENCES ink_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE post_resonances (
  user_id INT UNSIGNED NOT NULL,
  post_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, post_id),
  FOREIGN KEY (user_id) REFERENCES ink_users(id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE discover_views (          -- a card the viewer has already responded to
  viewer_id INT UNSIGNED NOT NULL,
  target_id INT UNSIGNED NOT NULL,
  picked_count TINYINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (viewer_id, target_id),
  FOREIGN KEY (viewer_id) REFERENCES ink_users(id) ON DELETE CASCADE,
  FOREIGN KEY (target_id) REFERENCES ink_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE line_picks (               -- which lines were picked
  viewer_id INT UNSIGNED NOT NULL,
  line_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (viewer_id, line_id),
  FOREIGN KEY (viewer_id) REFERENCES ink_users(id) ON DELETE CASCADE,
  FOREIGN KEY (line_id) REFERENCES ink_lines(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE interests (                -- from_user reached the threshold on to_user's lines
  from_user_id INT UNSIGNED NOT NULL,
  to_user_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (from_user_id, to_user_id),
  FOREIGN KEY (from_user_id) REFERENCES ink_users(id) ON DELETE CASCADE,
  FOREIGN KEY (to_user_id) REFERENCES ink_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE matches (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_a_id INT UNSIGNED NOT NULL,      -- always the smaller id
  user_b_id INT UNSIGNED NOT NULL,
  source ENUM('discover','daily') NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pair (user_a_id, user_b_id),
  CHECK (user_a_id < user_b_id),
  FOREIGN KEY (user_a_id) REFERENCES ink_users(id) ON DELETE CASCADE,
  FOREIGN KEY (user_b_id) REFERENCES ink_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE daily_draws (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  draw_date DATE NOT NULL,              -- Hong Kong date
  line_id INT UNSIGNED NOT NULL,
  target_user_id INT UNSIGNED NOT NULL,
  status ENUM('pending','matched','passed') NOT NULL DEFAULT 'pending',
  UNIQUE KEY uq_user_day (user_id, draw_date),
  FOREIGN KEY (user_id) REFERENCES ink_users(id) ON DELETE CASCADE,
  FOREIGN KEY (line_id) REFERENCES ink_lines(id) ON DELETE CASCADE,
  FOREIGN KEY (target_user_id) REFERENCES ink_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE blocks (
  blocker_id INT UNSIGNED NOT NULL,
  blocked_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (blocker_id, blocked_id),
  FOREIGN KEY (blocker_id) REFERENCES ink_users(id) ON DELETE CASCADE,
  FOREIGN KEY (blocked_id) REFERENCES ink_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reporter_id INT UNSIGNED NOT NULL,
  target_user_id INT UNSIGNED NOT NULL,
  post_id INT UNSIGNED NULL,
  reason VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reporter_id) REFERENCES ink_users(id) ON DELETE CASCADE,
  FOREIGN KEY (target_user_id) REFERENCES ink_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type ENUM('post_resonance','interest','match') NOT NULL,
  actor_id INT UNSIGNED NOT NULL,
  ref_id INT UNSIGNED NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user_unread (user_id, is_read),
  FOREIGN KEY (user_id) REFERENCES ink_users(id) ON DELETE CASCADE,
  FOREIGN KEY (actor_id) REFERENCES ink_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(20) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_attempts (username, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
