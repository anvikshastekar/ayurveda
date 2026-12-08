# API Documentation

All API responses return JSON with `Content-Type: application/json; charset=utf-8` (except MP3 audio streaming). State-changing `POST` requests require a valid `X-CSRF-Token` header matching the active PHP session.

## Authentication (`backend/auth/`)
- `GET backend/auth/login.php` — Returns `{ success, authenticated, user, csrf_token }`.
- `POST backend/auth/login.php` — Authenticates email + password via `password_verify()`, regenerates session ID, logs `LOGIN`, and returns user & fresh `csrf_token`.
- `POST backend/auth/register.php` — Registers a new `student` account (role forced server-side) and logs `REGISTER_STUDENT`.
- `POST backend/auth/logout.php` — Logs `LOGOUT`, destroys active session, and clears session cookie.

## Educational Modules, Quiz, Progress & Canvas APIs (`backend/api/`)
- `GET backend/api/get-modules.php` — (`requireAuth`) Returns published modules (`topic-1`, `topic-2`, `topic-3`), nested `module_shlokas`, `asthi_acharyas` (with `sushrutaDocSections`), and per-user `progress`.
- `GET backend/api/get-quiz.php?module_id=...` (or `?quiz_key=...`) — (`requireAuth`) Returns quiz metadata and questions (`id`, `order`, `q`, `options`) **without** `correct_index` or `rationale`.
- `POST backend/api/submit-quiz.php` — (`requireAuth`, CSRF)
  - `action: "check_answer"` (`module_id`/`quiz_key`, `question_id`, `selected_index`): Validates single answer server-side and returns `{ is_correct, correct_index, correct_option, rationale }`.
  - `action: "submit_attempt"` (`module_id`/`quiz_key`, `answers`): Grades all questions server-side, records `quiz_attempts`, updates `user_progress`, logs `QUIZ_ATTEMPT`, and returns `{ correct_count, total, score_pct, percentage, passed, results, progress }`.
- `GET backend/api/get-progress.php` — (`requireAuth`) Returns authenticated user's `user_progress` and recent `quiz_attempts`.
- `GET/POST backend/api/practice-notes.php` — (`requireAuth`, CSRF on `POST`) Loads or saves per-user Student Practice Canvas strokes/text/shapes (`module_id`, `context_key`, `items`, `canvas_height`).

## Marma Anatomy & Audio APIs (`backend/api/`)
- `GET backend/api/get-regions.php` — (`requireAuth`) Lists regions with Marma counts and `meta` (`REG_INFO` details). Optional `include_sources=1`, `include_unpublished=1` (teacher/admin).
- `GET backend/api/get-marma.php` — (`requireAuth`) Lists/filters Marmas (`?search=...&region_id=...&view_type=front|back|hand|b|h|l|k`) along with matching hotspots; or fetches single Marma detail (`?id=...`, `?slug=...`, `?code=...`, `?hotspot_uid=...`) with `hotspots` and `shlokas`.
- `GET backend/api/get-shloka.php` — (`requireAuth`) Returns shloka JSON (`?id=...` or `?marma_id=...`), or streams verified MP3 audio with HTTP `Range` support (`?stream=1&id=...`).
- `POST backend/api/upload-audio.php` — (`requireRole(['teacher', 'admin'])`, CSRF) Multipart `.mp3` upload (`audio`, optional `shloka_id`, `verified_teacher_name`). Validates size (<= 10 MB), `.mp3` extension, `finfo` MIME, and MP3 header bytes; stores under `backend/uploads/shlokas/` with a random filename.

## Faculty & Admin Endpoints (`backend/admin/`)
- `GET backend/admin/cohort-progress.php` — (`requireRole(['teacher', 'admin'])`) Returns enrolled student count, average quiz score, module completion percentages, and student progress table.
- `GET/POST backend/admin/manage-quiz.php` — (`requireRole(['teacher', 'admin'])`, CSRF on `POST`; `delete` requires `admin`) Manages assessment questions in `quiz_questions`.
- `GET backend/admin/audit-logs.php` — (`requireRole(['admin'])`) Returns paginated security and activity audit log records from `audit_logs`.
- `POST backend/admin/add-marma.php` — (`requireRole(['teacher', 'admin'])`, CSRF) Creates `resource`: `marma` | `region` | `hotspot` | `shloka` | `source`.
- `POST backend/admin/edit-marma.php` — (`requireRole(['teacher', 'admin'])`, CSRF) Updates `resource`: `marma` | `region` | `hotspot` | `shloka`.
- `POST backend/admin/delete-marma.php` — (`requireRole(['admin'])`, CSRF) Deletes `resource`: `marma` | `region` | `hotspot` | `shloka` | `source` and removes orphaned uploaded MP3 files.
- `GET/POST backend/admin/manage-users.php` — (`requireRole(['admin'])`, CSRF on `POST`) Lists users or performs `action`: `create` | `update` | `delete`.
