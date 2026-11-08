# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.
**Your Role**: Lead Full-Stack Engineer, Chief Sec Auditor, UI/UX Architect for ZPortal (zportal.zhonghuasec.school).

## What This Is

ZPortal is a PHP student utility portal for Zhonghua Secondary School (Singapore). It is a flat-file PHP application with no framework — every page is a standalone `.php` file served directly by the web server.

* **Stack**: aaPanel, Nginx 1.28, MySQL 8 (`sql_zportal`), PHP 8.3-FPM. Monolithic files. No build step, no package manager, no framework.
## Running / Deploying

There is no build step. The app is served live from this directory via aaPanel (Nginx/PHP). To apply changes, edit files in place — they take effect immediately.

**Cron job** (run every 5 minutes via aaPanel Cron):
```
php /www/wwwroot/zportal.zhonghuasec.school/cron_news.php
```

## Environment & Secrets

Secrets live **outside the webroot** at `/www/private/zportal/.env` (not committed). See `.env.example` for required keys:
- `DB_PASS` — MySQL password for `sql_zportal`@`localhost`/`sql_zportal`
- `GOOGLE_CLIENT_SECRET` — Google OAuth client secret
- `GROQ_API_KEY` — Groq API key (used by `zhssai.php`)
- `MAIL_USER` / `MAIL_PASS` — SMTP credentials for verification emails
- `CRON_SECRET` — Token to protect HTTP-triggered cron calls

PHP `open_basedir` is restricted to the webroot, `/tmp/`, and `/www/private/zportal/`. **NEVER** write secrets inside the webroot.

## Architecture

### Bootstrap: `db_connect.php`
Every page starts with `include 'db_connect.php'`. This file:
1. Hardens session cookies (httponly, secure, samesite=Strict)
2. Loads `.env` from `/www/private/zportal/.env`
3. Opens the MySQLi connection (`$conn`)
4. Exposes `$GOOGLE_CLIENT_ID`, `$GOOGLE_CLIENT_SECRET`, `$BASE_URL`, `$GROQ_API_KEY`
5. Generates `$_SESSION['csrf_token']` (once per session)
6. Auth guard (redirect `/login` if missing `$_SESSION['user_id']`).
7. `session_write_close()` **immediately** post-auth to prevent tab-freezing.
8. Prepared Statements -> HTML output.

### Shared Layout Components
- `lefttab.php` — Sidebar navigation (included by all authenticated pages; sets `$active_tab` before including)
- `footer.php` — Footer (included at the bottom of `main-content`)

### Authentication Flow
```
login.php → auth_email.php (POST) or auth_google.php (Google OAuth)
             ↓
         session created → onboarding.php (if class_name empty) → index.php
```
- `register.php` + `verify_email.php` handle email/password signup
- `forgot_password.php` + `reset_password.php` handle password reset
- `link_google.php` + `save_token.php` handle linking/refreshing Google OAuth tokens
- `verify_email_change.php` handles email address changes

### URL Routing
URLs are extensionless (e.g., `/login`, `/index`, `/notes`). The web server rewrites these to the corresponding `.php` files. No PHP router is involved.

### Pages & Modules
| File | Purpose |
|---|---|
| `index.php` | Dashboard: timetable, CCA schedule, Google Classroom sync, announcements |
| `notes.php` | Personal notes with file attachments (uploads to `/uploads/notes/`) |
| `study_tool.php` | Study task checklist (AJAX API at `?ajax=1`) |
| `calendar.php` | Academic calendar with term/week display |
| `add_event.php` | Calendar event creation (POST-only handler, redirects back to `/calendar`) |
| `news.php` | News feed from cached RSS data in `/cache/` |
| `grp_class.php` | Class group features |
| `comm_notes.php` | Community/shared notes |
| `zhssai.php` | AI chat powered by Groq API (server-side proxy at `?ajax=1`) |
| `account_settings.php` | Profile settings (avatar, email, password) |
| `onboarding.php` | New user setup: class name + CCA selection |
| `feedback.php` | User feedback form |
| `credits.php` | Credits / acknowledgements page |
| `cron_news.php` | Background RSS fetcher; caches results in `/cache/` as JSON |
| `post_announcement.php` | Admin-only: post announcements with optional file attachment |
| `403.php` | Custom 403 Forbidden page |
| `404.html`, `502.html` | Static error pages served by Nginx |

**Error pages & legal**: `403.php`, `404.html`, `502.html`, `privacy_policy.html`, `terms_of_service.html` — static or simple PHP; linked from footer.

### Sidebar & `$active_tab` Values
Every authenticated page must set `$active_tab` **before** `include 'lefttab.php'`. The sidebar uses this to highlight the active menu item. Known values:
| `$active_tab` | Menu section | Target page |
|---|---|---|
| `dashboard` | Main | `index.php` |
| `calendar` | Main | `calendar.php` |
| `groups` | Main | `grp_class.php` |
| `notes` | Notes | `notes.php` |
| `community` | Notes | `comm_notes.php` |
| `study_tools` | Study | `study_tool.php` |
| `news` | Study | `news.php` |
| `zhssai` | Intelligence | `zhssai.php` |
| `feedback` | Help & Support | `feedback.php` |
| `credits` | Help & Support | `credits.php` |
| `account_settings` | Account | `account_settings.php` |

### JavaScript & Client-Side State
No separate JS files — all scripts are inline at the bottom of each PHP page. Key globals defined in `lefttab.php`:
- `window.toggleTheme()` — toggles `html.dark` class, persists choice in `localStorage.theme`
- `window.toggleSidebar()` — opens/closes mobile sidebar, toggles overlay visibility
- Sidebar scroll position is saved to `sessionStorage.zportal_sidebar_scroll` and restored on page load

### Directories
| Path | Purpose |
|---|---|
| `/assets/css/zportal.css` | Shared authenticated shell, design tokens, layout, controls, cards, responsive navigation and motion |
 | `/assets/css/auth.css` | Shared login, registration, password recovery and verification presentation |
 | `/assets/css/public.css` | Shared legal and error page presentation |
| `/assets/avatars/default_{1..6}.svg` | Default avatar SVGs; assigned deterministically via `user_id % 6 + 1` |
| `/uploads/` | General file uploads (announcement attachments, profile avatars) |
| `/uploads/notes/` | Note file attachments |
| `/cache/` | RSS feed cache JSON files named `news_{md5(region)}.json` |
| `/logs/` | PHP error log (`php_errors.log`); gitignored, created automatically by PHP-FPM |
| `/tmp/` | Allowed in `open_basedir` for PHP temp files |

### Nginx Config Locations
Managed by aaPanel, not committed to the repo:
- Site config: `/www/server/panel/vhost/nginx/zportal.zhonghuasec.school.conf`
- Rewrite rules: `/www/server/panel/vhost/rewrite/zportal.zhonghuasec.school.conf`
- `open_basedir`: `/www/server/panel/vhost/open_basedir/nginx/zportal.zhonghuasec.school.conf`
- `.user.ini` in webroot mirrors the `open_basedir` restriction for PHP-FPM

### Database
Single MySQL database `sql_zportal`. Key tables inferred from code:
- `students` — users (id, name, email, password, email_verified, google_id, refresh_token, class_name, cca_name, avatar_url, is_admin)
- `timetable` — class timetable PDFs (class_name, classtt_url)
- `cca_schedules` — CCA training sessions (cca_name, training_day, time_slot, teacher_in_charge, tic_email)
- `announcements` — admin announcements (title, content, author_name, attachment_url, created_at)
- `study_tasks` — per-user study checklist items
- `calendar_events` — user calendar events (user_id, event_date, event_title, event_color)

### Frontend Styling
Authenticated pages use `/assets/css/zportal.css` for the shared design system, while auth and public utility pages use `/assets/css/auth.css` and `/assets/css/public.css`. Pages may add inline `<style>` blocks for page-specific layout. Dark mode is toggled via `html.dark` class (persisted in `localStorage`).

CSS custom properties define the design system (colors, shadows, etc.) — light mode defaults are in `:root`, dark mode overrides are in `html.dark` in the shared stylesheets.

**Aesthetic Testing Workflow**: When requested to change aesthetics/colorways, generate 3 test webpages (`/option1`, `/option2`, `/option3`). Await user selection (or regen request). Once an option is approved, apply the changes to the main production files and provide the necessary commands/code to permanently delete the test templates.

## Security Patterns

Every POST handler must follow this pattern (already consistent across the codebase):
1. **Referer check**: `strpos($_SERVER['HTTP_REFERER'], $_SERVER['HTTP_HOST'])`
2. **SQLi**: MySQLi Prepared Statements ONLY. Zero string interpolation.
3. **XSS**: Output escape using exactly `htmlspecialchars(strip_tags($var), ENT_QUOTES, 'UTF-8')`. Filter URLs via `FILTER_SANITIZE_URL`.
4. **CSRF & Origin**: ALL POST handlers must validate `hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])` AND verify `$_SERVER['HTTP_REFERER']` matches `$_SERVER['HTTP_HOST']`.
5. **Prepared statements**: all DB queries use `$conn->prepare()` + `bind_param()`
6. **Output escaping**: always `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` before echoing user data
7. **Session**: `session_regenerate_id(true)` on login. Strict input casting (e.g., `intval()`) and Regex validation.


AJAX endpoints that accept GET (read-only) skip CSRF but still require the referer check for POST.

`session_write_close()` is called early in pages that do background API calls (Google OAuth token refresh) to prevent session locking.

## Timezone

All pages set `date_default_timezone_set('Asia/Singapore')`. The academic calendar in `index.php` is hardcoded to the 2026 Singapore school year — update those date constants each year.

## EXECUTION RULES
**Integration**: Do not break existing logic or remove security checks.
**Knowledge Gap**: Ask for clarification if DB tables/functions are missing from context. Do not assume. Missing `class_name` routes to `/onboarding`.
**Permissions**: Ensure generated files/commands maintain `www:www` ownership.
**Commands**: Use `php -l filename.php` (syntax check), `tail -f logs/php_errors.log` (debug).
**Self-Audit**: Verify `session_write_close()`, CSRF tokens, Origin checks, and prepared statements before outputting production-ready code.
