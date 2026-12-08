# Setup Guide

## 1. Prerequisites
- PHP 8.1+ with `pdo_mysql`, `mbstring`, `fileinfo`, and `json` extensions enabled
- MySQL 8.0+ (or MariaDB 10.6+ with JSON & `utf8mb4` support)
- Apache (e.g., XAMPP/WAMP) or Nginx with PHP-FPM

## 2. Database Setup
1. Import `database/schema.sql` and `database/seed.sql` into MySQL (using `utf8mb4`):
   ```bash
   mysql -u root -p --default-character-set=utf8mb4 < database/schema.sql
   mysql -u root -p --default-character-set=utf8mb4 < database/seed.sql
   ```
   `database/seed.sql` loads the client-approved AyurLearn curriculum:
   - **Module 1 (`Garbha Sharira`)**: 5 classical verses, vocabulary, terminology, mind maps, and 10 MCQs
   - **Module 2 (`Asthi Sankhya`)**: 7 Acharyas, Charaka/Ashtanga Hridaya/Sushruta breakdowns, Sushruta's 25-region table, and 10 MCQs
   - **Module 3 (`Marma Sharira`)**: 5 regions, 50 canonical Marma definitions (107 instances), 131 diagram hotspots, `Su. Sha. 6/5`, and 10 + 10 MCQs

2. Seeded Demo Accounts (bcrypt hashes stored in `database/seed.sql`):
   - **Student Demo**: `demo@client.com` (seeded for client demo sign-in)
   - **Teacher**: `teacher@ayurlearn.edu` (set/rotate password via `password_hash()` in `users` before production)
   - **Administrator**: `admin@ayurlearn.edu` (set/rotate password via `password_hash()` in `users` before production)

   To generate a new bcrypt/Argon2 password hash:
   ```bash
   php -r "echo password_hash('ReplaceWithStrongPassword!', PASSWORD_DEFAULT) . PHP_EOL;"
   ```

## 3. Database Credentials Configuration
Configure credentials outside version control using **either**:
- Environment variables: `MARMA_DB_HOST`, `MARMA_DB_PORT`, `MARMA_DB_NAME`, `MARMA_DB_USER`, `MARMA_DB_PASS`
- Or an untracked `backend/config/.env.php` file (gitignored):
  ```php
  <?php
  return [
      'host' => '127.0.0.1',
      'port' => '3306',
      'dbname' => 'ayurveda_marma_db',
      'user' => 'root',
      'pass' => '',
  ];
  ```

## 4. Web Server & Launch
- Place or alias the project root under your Apache document root (e.g. `C:\xampp\htdocs\ayurveda-marma-platform`) or start PHP's built-in server from the project root:
  ```bash
  php -S 127.0.0.1:8080
  ```
- Open `http://127.0.0.1:8080/frontend/index.html` in your browser (never open `frontend/*.html` via `file://`).
- Ensure `backend/config/`, `backend/includes/`, `backend/uploads/`, `database/`, `docs/`, and `tests/` are blocked from direct public HTTP access (`.htaccess` files are included for Apache; configure equivalent `location` deny rules in Nginx).
- In production, serve exclusively over HTTPS so `Secure` session cookies are enforced.
