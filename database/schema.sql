-- Ayurveda / Marma Educational Platform (AyurLearn)
-- MySQL Database Schema (utf8mb4)
-- Engine: InnoDB

CREATE DATABASE IF NOT EXISTS ayurveda_marma_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE ayurveda_marma_db;

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ---------------------------------------------------------------------------
-- 1. Users (Student, Teacher, Administrator)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('student', 'teacher', 'admin') NOT NULL DEFAULT 'student',
  cohort VARCHAR(80) NULL DEFAULT 'BAMS Year 1 - Section A',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_active (role, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 2. Approved Content Sources (Citations / Classical References)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS content_sources (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(255) NOT NULL,
  author_or_tradition VARCHAR(180) NULL DEFAULT NULL,
  reference_code VARCHAR(100) NULL DEFAULT NULL,
  verified_by_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_sources_verified_by (verified_by_user_id),
  CONSTRAINT fk_sources_verified_by
    FOREIGN KEY (verified_by_user_id) REFERENCES users (id)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 3. Anatomical Body Regions (Shadanga / Approved Regional Classification)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS regions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(100) NOT NULL,
  name_en VARCHAR(150) NOT NULL,
  name_sa VARCHAR(150) NULL DEFAULT NULL,
  description TEXT NULL,
  meta_json JSON NULL,
  display_order INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_regions_slug (slug),
  KEY idx_regions_order (display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 4. Marma Points (Educational Content)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS marmas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  region_id BIGINT UNSIGNED NOT NULL,
  content_source_id BIGINT UNSIGNED NULL DEFAULT NULL,
  code VARCHAR(80) NOT NULL,
  slug VARCHAR(120) NOT NULL,
  name_sa VARCHAR(180) NOT NULL,
  name_translit VARCHAR(180) NOT NULL,
  name_en VARCHAR(180) NULL DEFAULT NULL,
  instance_count_label VARCHAR(80) NULL DEFAULT NULL,
  color_var VARCHAR(30) NULL DEFAULT NULL,
  classification_type VARCHAR(120) NULL DEFAULT NULL,
  prognosis_type VARCHAR(120) NULL DEFAULT NULL,
  pramana VARCHAR(120) NULL DEFAULT NULL,
  anatomical_location TEXT NOT NULL,
  clinical_significance TEXT NULL,
  injury_effects TEXT NULL,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NULL DEFAULT NULL,
  updated_by BIGINT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_marmas_code (code),
  UNIQUE KEY uq_marmas_slug (slug),
  KEY idx_marmas_region (region_id),
  KEY idx_marmas_published (is_published),
  KEY idx_marmas_names (name_translit, name_en),
  FULLTEXT KEY ft_marmas_search (name_sa, name_translit, name_en, anatomical_location, clinical_significance),
  CONSTRAINT fk_marmas_region
    FOREIGN KEY (region_id) REFERENCES regions (id)
    ON DELETE RESTRICT
    ON UPDATE CASCADE,
  CONSTRAINT fk_marmas_source
    FOREIGN KEY (content_source_id) REFERENCES content_sources (id)
    ON DELETE SET NULL
    ON UPDATE CASCADE,
  CONSTRAINT fk_marmas_created_by
    FOREIGN KEY (created_by) REFERENCES users (id)
    ON DELETE SET NULL
    ON UPDATE CASCADE,
  CONSTRAINT fk_marmas_updated_by
    FOREIGN KEY (updated_by) REFERENCES users (id)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 5. SVG & Diagram Hotspots (Separated from Educational Content)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS hotspots (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  marma_id BIGINT UNSIGNED NOT NULL,
  hotspot_uid VARCHAR(100) NOT NULL,
  view_type ENUM('front', 'back', 'hand', 'b', 'h', 'l', 'k') NOT NULL,
  svg_element_id VARCHAR(120) NULL DEFAULT NULL,
  shape_type ENUM('circle', 'path', 'polygon', 'ellipse') NOT NULL DEFAULT 'circle',
  coordinates_json JSON NOT NULL,
  label_offset_x INT NOT NULL DEFAULT 0,
  label_offset_y INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_hotspots_uid (hotspot_uid),
  KEY idx_hotspots_marma (marma_id),
  KEY idx_hotspots_view_active (view_type, is_active),
  CONSTRAINT fk_hotspots_marma
    FOREIGN KEY (marma_id) REFERENCES marmas (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 6. Sanskrit Shlokas & Verified Audio Recordings (Marma-linked)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS shlokas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  marma_id BIGINT UNSIGNED NOT NULL,
  content_source_id BIGINT UNSIGNED NULL DEFAULT NULL,
  title VARCHAR(180) NULL DEFAULT NULL,
  sanskrit_text TEXT NOT NULL,
  transliteration TEXT NOT NULL,
  meaning TEXT NOT NULL,
  verse_reference VARCHAR(150) NULL DEFAULT NULL,
  audio_file_path VARCHAR(255) NULL DEFAULT NULL,
  audio_original_name VARCHAR(255) NULL DEFAULT NULL,
  audio_mime_type VARCHAR(100) NULL DEFAULT NULL,
  audio_size_bytes INT UNSIGNED NULL DEFAULT NULL,
  verified_teacher_name VARCHAR(150) NULL DEFAULT NULL,
  display_order INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_shlokas_marma (marma_id),
  KEY idx_shlokas_source (content_source_id),
  CONSTRAINT fk_shlokas_marma
    FOREIGN KEY (marma_id) REFERENCES marmas (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT fk_shlokas_source
    FOREIGN KEY (content_source_id) REFERENCES content_sources (id)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 7. Educational Modules (Garbha Sharira, Asthi Sankhya, Marma Sharira)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS modules (
  id VARCHAR(50) NOT NULL,
  code VARCHAR(50) NOT NULL,
  title VARCHAR(180) NOT NULL,
  subtitle VARCHAR(255) NOT NULL,
  category VARCHAR(150) NULL DEFAULT NULL,
  badge VARCHAR(150) NULL DEFAULT NULL,
  icon VARCHAR(32) NULL DEFAULT NULL,
  description TEXT NOT NULL,
  learning_objectives_json JSON NULL,
  metadata_json JSON NULL,
  display_order INT UNSIGNED NOT NULL DEFAULT 1,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_modules_order (display_order, is_published)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 8. Module-Level Classical Shlokas (Garbha Sharira & Marma Summary)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS module_shlokas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  module_id VARCHAR(50) NOT NULL,
  sloka_uid VARCHAR(80) NOT NULL,
  ref VARCHAR(200) NOT NULL,
  acharya VARCHAR(150) NOT NULL,
  topic VARCHAR(255) NOT NULL,
  lines_json JSON NOT NULL,
  spoken_lines_json JSON NULL,
  phonetic_lines_json JSON NULL,
  connected_meaning TEXT NOT NULL,
  recall_cue TEXT NULL,
  words_json JSON NULL,
  terminology_json JSON NULL,
  exam_points_json JSON NULL,
  mind_map_json JSON NULL,
  audio_file_path VARCHAR(255) NULL DEFAULT NULL,
  display_order INT UNSIGNED NOT NULL DEFAULT 1,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_module_shloka_uid (sloka_uid),
  KEY idx_module_shlokas_mod (module_id, display_order),
  CONSTRAINT fk_module_shlokas_module
    FOREIGN KEY (module_id) REFERENCES modules (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 9. Asthi Sankhya — Seven Classical Acharyas & Regional Breakdowns
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS asthi_acharyas (
  id VARCHAR(60) NOT NULL,
  module_id VARCHAR(50) NOT NULL DEFAULT 'topic-2',
  acharya VARCHAR(150) NOT NULL,
  title VARCHAR(255) NOT NULL,
  bone_count INT UNSIGNED NOT NULL,
  ref VARCHAR(200) NOT NULL,
  tradition VARCHAR(180) NULL DEFAULT NULL,
  shloka_lines_json JSON NULL,
  spoken_lines_json JSON NULL,
  phonetic VARCHAR(500) NULL DEFAULT NULL,
  recall_cue VARCHAR(500) NULL DEFAULT NULL,
  connected_meaning TEXT NULL,
  regional_divisions_json JSON NULL,
  words_json JSON NULL,
  sushruta_sections_json JSON NULL,
  display_order INT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_asthi_module (module_id, display_order),
  CONSTRAINT fk_asthi_module
    FOREIGN KEY (module_id) REFERENCES modules (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 10. Assessments: Quizzes, Questions & Server-Graded Attempts
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS quizzes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  module_id VARCHAR(50) NOT NULL,
  quiz_key VARCHAR(60) NOT NULL,
  title VARCHAR(200) NOT NULL,
  passing_pct DECIMAL(5,2) NOT NULL DEFAULT 70.00,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_quizzes_key (quiz_key),
  KEY idx_quizzes_module (module_id),
  CONSTRAINT fk_quizzes_module
    FOREIGN KEY (module_id) REFERENCES modules (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quiz_questions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  quiz_id BIGINT UNSIGNED NOT NULL,
  question_order INT UNSIGNED NOT NULL DEFAULT 1,
  question_text TEXT NOT NULL,
  options_json JSON NOT NULL,
  correct_index TINYINT UNSIGNED NOT NULL,
  rationale TEXT NULL,
  created_by BIGINT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_qq_quiz_order (quiz_id, question_order),
  KEY idx_qq_quiz_order (quiz_id, question_order),
  CONSTRAINT fk_qq_quiz
    FOREIGN KEY (quiz_id) REFERENCES quizzes (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT fk_qq_created_by
    FOREIGN KEY (created_by) REFERENCES users (id)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quiz_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  quiz_id BIGINT UNSIGNED NOT NULL,
  score INT UNSIGNED NOT NULL,
  total INT UNSIGNED NOT NULL,
  percentage DECIMAL(5,2) NOT NULL,
  passed TINYINT(1) NOT NULL DEFAULT 0,
  answers_json JSON NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_qa_user (user_id, attempted_at),
  KEY idx_qa_quiz (quiz_id),
  CONSTRAINT fk_qa_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT fk_qa_quiz
    FOREIGN KEY (quiz_id) REFERENCES quizzes (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 11. Per-User Module Progress
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS user_progress (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  module_id VARCHAR(50) NOT NULL,
  best_score INT UNSIGNED NOT NULL DEFAULT 0,
  last_score INT UNSIGNED NOT NULL DEFAULT 0,
  is_completed TINYINT(1) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_module_progress (user_id, module_id),
  CONSTRAINT fk_up_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT fk_up_module
    FOREIGN KEY (module_id) REFERENCES modules (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 12. Student Practice Canvas Persistence
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS practice_notes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  module_id VARCHAR(50) NOT NULL,
  context_key VARCHAR(120) NOT NULL,
  items_json MEDIUMTEXT NOT NULL,
  canvas_height INT UNSIGNED NOT NULL DEFAULT 240,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_canvas_ctx (user_id, module_id, context_key),
  CONSTRAINT fk_pn_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 13. Security & Activity Audit Logs
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NULL DEFAULT NULL,
  action VARCHAR(80) NOT NULL,
  resource VARCHAR(150) NOT NULL,
  ip_address VARCHAR(45) NULL DEFAULT NULL,
  user_agent VARCHAR(255) NULL DEFAULT NULL,
  metadata_json JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_user (user_id),
  KEY idx_audit_action_time (action, created_at),
  CONSTRAINT fk_audit_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 14. Teacher Topic Assignments & Student Teaching Allocation
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS teacher_topic_assignments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  module_id VARCHAR(50) NOT NULL,
  assigned_by BIGINT UNSIGNED NULL DEFAULT NULL,
  allocated_to_students TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_module (teacher_id, module_id),
  KEY idx_tta_module_active (module_id, is_active, allocated_to_students),
  CONSTRAINT fk_tta_teacher
    FOREIGN KEY (teacher_id) REFERENCES users (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT fk_tta_module
    FOREIGN KEY (module_id) REFERENCES modules (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT fk_tta_assigned_by
    FOREIGN KEY (assigned_by) REFERENCES users (id)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
