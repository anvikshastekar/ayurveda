# Ayurveda / Marma Educational Platform

A secure, modular educational platform for studying Ayurveda Marma anatomy, classical Sanskrit shlokas, transliterations, meanings, and verified teacher audio recordings.

## Technology Stack
- **Frontend**: HTML5, CSS3, Vanilla JavaScript, Bootstrap 5, Interactive 2D SVG, HTML5 Audio API
- **Backend**: Core PHP, PHP Sessions, PHP PDO
- **Database**: MySQL (`utf8mb4`)

## Directory Layout
- `frontend/` — Static HTML5 pages, CSS, modular Vanilla JS, SVG diagrams, and UI components
- `backend/` — PHP configuration, security/session helpers, JSON APIs, auth endpoints, admin endpoints, and protected MP3 upload storage
- `database/` — MySQL `schema.sql` and `seed.sql` template
- `docs/` — Architecture, database, API, setup, and user documentation
- `tests/` — Verification tests

See [docs/setup-guide.md](docs/setup-guide.md) to configure MySQL and launch the platform via a PHP web server.
