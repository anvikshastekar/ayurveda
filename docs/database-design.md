# Database Design

All tables use `InnoDB` and `utf8mb4` (`utf8mb4_unicode_ci`) to preserve Devanagari Sanskrit Unicode text and IAST diacritics.

## Schema Summary (`database/schema.sql`)

1. **`users`**: Stores authenticated user accounts (`student`, `teacher`, `admin`), `cohort`, `password_hash` (via PHP `password_hash()`), `is_active`, and `last_login_at`.
2. **`content_sources`**: Classical texts or institutional source documents linked to Marma and Shloka records.
3. **`regions`**: Anatomical body regions (`ul`, `ll`, `ta`, `bk`, `nk`) with `slug`, `name_en`, `name_sa`, `description`, `meta_json`, and `display_order`.
4. **`marmas`**: 50 canonical Marma definitions (covering all 107 anatomical instances) referencing `regions.id` and `content_sources.id`, including `code`, `slug`, `name_sa`, `name_translit`, `name_en`, `instance_count_label`, `color_var`, `anatomical_location`, `clinical_significance`, `injury_effects`, and `is_published`.
5. **`hotspots`**: Separates 2D diagram hotspot mapping (`view_type`: `front` | `back` | `hand` | `b` | `h` | `l` | `k`, `hotspot_uid`, `svg_element_id`, `shape_type`, `coordinates_json`) from educational text.
6. **`shlokas`**: Marma-linked Sanskrit verses (`sanskrit_text`, `transliteration`, `meaning`, `verse_reference`), teacher attribution (`verified_teacher_name`), and private MP3 metadata.
7. **`modules`**: Top-level AyurLearn curriculum modules (`topic-1` Garbha Sharira, `topic-2` Asthi Sankhya, `topic-3` Marma Sharira) with `learning_objectives_json` and `metadata_json`.
8. **`module_shlokas`**: Classical module-level verses (5 Garbha verses + `Su. Sha. 6/5`), word-by-word Sanskrit-English vocabulary (`words_json`), terminology cards (`terminology_json`), exam points, and radial mind map definitions (`mind_map_json`).
9. **`asthi_acharyas`**: Seven classical Acharyas (`sushruta`, `charaka`, `ashtanga_hridaya`, `ashtanga_sangraha`, `bhavaprakasha`, `kashyapa`, `bhela`), regional bone divisions, and Sushruta's 25-region anatomical breakdown (`sushruta_sections_json`).
10. **`quizzes`**, **`quiz_questions`**, **`quiz_attempts`**: Server-side assessment bank (`correct_index` and `rationale` stored exclusively in MySQL) and graded student attempt history.
11. **`user_progress`**: Per-user best/last quiz scores and completion state per module.
12. **`practice_notes`**: Per-user Student Practice Canvas drawings, shapes, text items, and height persisted per module and shloka/acharya context.
13. **`audit_logs`**: Immutable security and activity trail (`LOGIN`, `LOGIN_FAILED`, `LOGOUT`, `REGISTER_STUDENT`, `QUIZ_ATTEMPT`, `USER_CREATE`, `USER_UPDATE`, `USER_DELETE`, `CONTENT_DELETE`, `QUIZ_QUESTION_*`).
