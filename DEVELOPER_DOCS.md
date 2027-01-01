# KHALIL LIBRARY (`boak`) — Developer Documentation

> Technical reference for developers maintaining, extending, or deploying **KHALIL LIBRARY**.

---

## 1. Tech Stack & Environment

* **Backend:** PHP 8+ (`declare(strict_types=1)` across core pages)
* **Database:** MySQL / MariaDB (`utf8mb4` charset) via PHP **PDO**
* **Frontend:** Server-rendered PHP + Vanilla CSS (`assets/css/`) + Vanilla JS (`assets/js/`)
* **Icons:** Font Awesome (classes `fa-solid ...`)
* **Local Environment:** XAMPP (`c:\xampp\htdocs\boak`)

---

## 2. Project Directory Structure

```text
boak/
├── admin/                      # Admin panel (separate auth & layout)
│   ├── includes/
│   │   ├── auth.php            # Admin session, CSRF, rate limiting
│   │   ├── head.php            # Admin HTML <head>
│   │   ├── header.php          # Admin topbar
│   │   └── sidebar.php         # Admin navigation sidebar
│   ├── books.php               # Book CRUD + cover/PDF uploads
│   ├── categories.php          # Category CRUD
│   ├── dashboard.php           # Admin statistics & top/latest users
│   ├── index.php               # Admin entry redirect
│   ├── login.php               # Admin login
│   ├── logout.php              # Admin logout
│   ├── setup_admin.php         # Initial admin setup script (remove in prod)
│   └── users.php               # User management
├── assets/
│   ├── css/                    # admin.css, components.css, dashboard.css, frontend.css, login.css
│   ├── js/                     # frontend.js, main.js
│   └── uploads/
│       ├── avatars/            # User profile pictures
│       ├── covers/             # Book cover images
│       └── pdfs/               # Protected PDF files (served via pdf.php)
├── config/
│   └── database.php            # PDO singleton (getDBConnection)
├── database/
│   ├── migrations/
│   │   └── 001_points_system.sql
│   ├── migrate_comment_approval.php  # CLI-only migration for book_comments.status
│   └── migrate_points.php            # CLI-only migration for points system
├── includes/
│   ├── footer.php              # Public footer
│   ├── header.php              # Public <head> & layout start
│   ├── navbar.php              # Public navigation bar + language switcher
│   ├── points.php              # Server-side points system & transaction helpers
│   └── user_auth.php           # Reader session, CSRF, escaping (h), i18n helpers
├── languages/
│   ├── ar.php                  # Arabic translations
│   └── en.php                  # English translations
├── book-details.php            # Book details, ratings, comments, PDF links
├── books.php                   # Public catalog with search, category filter, pagination
├── index.php                   # Public home page (hero, latest books, live stats)
├── leaderboard.php             # Gamification leaderboard & podium
├── login.php                   # Reader login
├── logout.php                  # Reader logout
├── pdf.php                     # Authenticated PDF streaming/download endpoint
├── profile.php                 # Reader profile & avatar upload
├── register.php                # Reader registration
├── statistics.php              # Public library & category statistics
└── test-php.php                # Environment test script (remove in prod)
```

---

## 3. Database Configuration & Schema Overview

### Connection (`config/database.php`)
* **Constants:** `DB_HOST` (`localhost`), `DB_NAME` (`khalil_library`), `DB_USER` (`root`), `DB_PASS` (`''`), `DB_CHARSET` (`utf8mb4`).
* **Helper:** `getDBConnection(): PDO` returns a static `PDO` instance configured with:
  * `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`
  * `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`
  * `PDO::ATTR_EMULATE_PREPARES => false`

### Core Tables Referenced in Codebase
* `users`: `id`, `name`, `email`, `password`, `profile_picture`, `total_points`, `created_at`
  * Index: `idx_users_total_points (total_points, id)`
* `categories`: `id`, `name`
* `books`: `id`, `title`, `author`, `description`, `cover_image`, `pdf_file`, `category_id`
* `book_comments`: `id`, `book_id`, `user_id`, `comment`, `status` (`ENUM('pending','approved','rejected')`), `created_at`
  * Index: `idx_book_comments_book_status (book_id, status, created_at)`
* `book_ratings`: `book_id`, `user_id`, rating value
* `points_transactions`: `id`, `user_id`, `points`, `activity_type` (`ENUM('comment','rating')`), `reference_id`, `created_at`
  * Unique key: `uq_points_user_activity_ref (user_id, activity_type, reference_id)`
  * Foreign key: `fk_points_transactions_user` (`users.id`, `ON DELETE CASCADE`, `ON UPDATE CASCADE`)

### Running Migrations (CLI Only)
Both PHP migration scripts enforce `PHP_SAPI === 'cli'` and will return HTTP `403` if accessed via browser:
```powershell
php database/migrate_points.php
php database/migrate_comment_approval.php
```

---

## 4. Core Architecture & Security Patterns

### 4.1 Authentication & Sessions
The project separates **Reader** sessions (`includes/user_auth.php`) and **Admin** sessions (`admin/includes/auth.php`).
* Both enable `session.use_strict_mode = 1`, `session.use_only_cookies = 1`, `httponly = true`, `samesite = Lax`, and auto-enable `secure` on HTTPS.
* **Reader Auth (`includes/user_auth.php`):**
  * `isUserLoggedIn(): bool` checks `$_SESSION['user_id']`.
  * `requireUserAuth()` protects authenticated reader pages (e.g., `profile.php`).
* **Admin Auth (`admin/includes/auth.php`):**
  * Protects `admin/*` via `requireAdminAuth()` (`$_SESSION['admin_id']`).
  * Includes session-based login rate limiting: `MAX_LOGIN_ATTEMPTS = 5`, `LOGIN_LOCKOUT_SECONDS = 300` (5 minutes).

### 4.2 CSRF & Output Escaping
* **Public Frontend (`includes/user_auth.php`):**
  * `getFrontendCsrfToken()` / `verifyFrontendCsrfToken()` (uses `hash_equals`).
  * `h(?string $value): string` for HTML escaping (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`).
* **Admin Panel (`admin/includes/auth.php`):**
  * `generateCsrfToken()` / `verifyCsrfToken()` (uses `hash_equals`).
  * `e(?string $value): string` for HTML escaping.

### 4.3 Protected File Delivery & Uploads
* **PDFs (`pdf.php`):**
  * Accessible only to logged-in readers (`isUserLoggedIn()`) or logged-in admins (`$_SESSION['admin_id']`).
  * Resolves paths with `realpath()` and verifies `str_starts_with($fullPath, $pdfRoot)` against `assets/uploads/pdfs` to prevent path traversal.
  * Supports `?id=<book_id>` (inline view) and `?id=<book_id>&download=1` (attachment download).
* **Avatars (`profile.php`):**
  * Stored in `assets/uploads/avatars/` with randomized filenames (`bin2hex(random_bytes(16))`).
  * Enforces `MAX_AVATAR_BYTES = 2MB`, extension allowlist (`jpg`, `jpeg`, `png`, `webp`), `finfo` MIME check, and `getimagesize()`.

### 4.4 Points & Gamification (`includes/points.php`)
* **Constants:**
  * `POINTS_FOR_COMMENT = 10` (`POINTS_ACTIVITY_COMMENT = 'comment'`)
  * `POINTS_FOR_RATING = 2` (`POINTS_ACTIVITY_RATING = 'rating'`)
* **Integrity Guarantees (`awardUserPoints()`):**
  * Point values are resolved strictly server-side (`getPointsForActivity()`), never from client input.
  * Runs inside an atomic PDO transaction (creates one if not already in a transaction).
  * Prevents duplicate point awards via pre-check + `UNIQUE KEY uq_points_user_activity_ref`.
  * Updates `points_transactions` and `users.total_points` atomically.

### 4.5 Internationalization (i18n)
* Language files live in `languages/ar.php` and `languages/en.php`.
* `currentLang()` and `t($key)` (in `includes/user_auth.php`) handle bilingual rendering across all public pages.

---

## 5. Known Issues & Pre-Production Checklist

### Critical Bugs (Fix Immediately)
Running `php -l` across the project currently reports **2 PHP syntax errors**:
1. **`leaderboard.php` (line 44):** Unescaped single quotes around `'approved'` inside a single-quoted SQL string (`bc.status = 'approved'`).
2. **`admin/dashboard.php` (line 37):** Same unescaped single quotes (`bc.status = 'approved'`) inside a single-quoted SQL string.

### Incomplete Features
* **Comment Moderation UI:** `database/migrate_comment_approval.php` adds `book_comments.status` (`pending`, `approved`, `rejected`), and queries filter by `'approved'`, but there is currently no `admin/comments.php` page or link in `admin/includes/sidebar.php` to approve/reject comments.

### Pre-Deployment Security Cleanup
* Remove or restrict access to `test-php.php` and `admin/setup_admin.php`.
* Move database credentials in `config/database.php` to environment-specific configuration (or update for production host).
* Ensure `assets/uploads/` has proper permissions and prevents direct PHP execution in upload directories.
