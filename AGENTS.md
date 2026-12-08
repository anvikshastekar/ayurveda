# AGENTS.md — Engineering Rules for Ayurveda / Marma Platform

1. **Strict Tech Stack**: Use only HTML5, CSS3, Vanilla JS, Bootstrap 5, SVG, Core PHP, PHP Sessions, PHP PDO, and MySQL. Do not add frameworks, Node.js, or external AI/TTS services.
2. **Strict Folder Separation**: Keep frontend files in `frontend/`, backend PHP & private uploads in `backend/`, SQL in `database/`, and docs in `docs/`.
3. **Educational Integrity**: Never invent Marma locations, anatomical descriptions, or Sanskrit shlokas. Use only client-approved source content.
4. **Security Standards**:
   - Use PDO prepared statements everywhere.
   - Enforce server-side session auth, `requireRole()`, and CSRF token checks on all state-changing requests.
   - Escape HTML output and use `textContent` (never `innerHTML` with DB data) on the frontend.
   - Sanitize SVG DOM before rendering and never expose `backend/config/`, `backend/includes/`, or `backend/uploads/` publicly.
