# AyurLearn Topic Scalability Guide (Topics 04–21)

## Overview
AyurLearn separates the **specialized module renderers** (`topic-1` Garbha, `topic-2` Asthi, `topic-3` Marma) from a **reusable generic 8-section renderer** (`frontend/assets/js/modules/generic.js` + `#view-topic-generic` in `frontend/index.html`) so future approved topics (`topic-4` through `topic-21`) can be added without duplicating router cases or HTML views.

## Architecture
1. **Backend (`backend/api/get-modules.php` & MySQL `modules` table)**
   - Insert approved module metadata (`id` e.g. `topic-4`, `code`, `title`, `subtitle`, `description`, `sort_order`) and authorized faculty/student assignments (`teacher_topic_assignments`).
   - Optionally include a validated relative `thumbnail` / `image` path on the module object; if omitted, `getTopicCardImage()` in `frontend/assets/js/student-dashboard.js` renders the neutral `assets/svg/topic-neutral.svg` icon.
2. **Router (`frontend/assets/js/router.js`)**
   - `handleRoute()` checks `getTopicRenderer(hash)`.
   - If a specialized renderer is registered via `registerTopicRenderer('topic-N', fn)`, it runs that renderer.
   - Otherwise, any `topic-<number>` route automatically falls back to `#view-topic-generic`, calls `renderGenericTopic(topicId)`, and activates the standardized 8-section navigation (`setModuleSection`).
3. **Standardized 8-Section Navigation (`frontend/assets/js/learning-navigation.js`)**
   - Dynamically tracks active section state per `topicId` and persists per-user, per-topic resume state in `ayurlearn_last_learning_<user_id>`.
   - Clears in-memory section state on logout (`resetLearningNavigationState()`).
