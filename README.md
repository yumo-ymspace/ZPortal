# 🎓 ZPortal — Student Academic & Productivity Platform

[![PHP Version](https://img.shields.io/badge/PHP-8.3%2B-777BB4?style=flat&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8.0-4479A1?style=flat&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Nginx](https://img.shields.io/badge/Nginx-1.28-009639?style=flat&logo=nginx&logoColor=white)](https://nginx.org/)
[![License](https://img.shields.io/badge/License-MIT-green.svg)](#license)

**ZPortal** is a centralized, lightweight, and modern student web portal designed to enhance student organization, productivity, and academic collaboration. Built as a high-performance, zero-framework PHP application, ZPortal brings schedules, study tools, Google Classroom synchronization, and AI-powered learning aids into a unified, responsive dashboard.

---

## 🌟 Key Features

### 📊 1. Unified Student Dashboard (`index.php`)
* **Live Timetable Viewer**: Instant access to class timetable documents and schedules.
* **CCA Tracking**: Direct access to Co-Curricular Activity (CCA) training days, timings, and Teacher-in-Charge details.
* **School Announcements**: Admin-curated announcements with multi-format attachment downloads.
* **Upcoming Events**: Real-time display of academic calendar milestones and user-scheduled events.

### 🤖 2. ZHSS Intelligence — AI Study Assistant (`zhssai.php`)
* **LLM Integration**: Server-side proxy interfacing with Groq API (LLaMA 3.3 70B) for ultra-fast, intelligent academic assistance.
* **Study Capabilities**: Summarizes notes, explains complex concepts, reviews pending assignments, and offers wellness tips.
* **Rich UI**: Client-side Markdown parsing (Marked.js), syntax-highlighted code blocks (Highlight.js), and XSS sanitization (DOMPurify).
* **Rate Limiting**: Built-in anti-spam cooldown protection per session.

### 📚 3. Google Classroom Synchronization (`auth_google.php`, `save_token.php`)
* **Google OAuth 2.0 Integration**: One-click Google sign-in and account linking.
* **Real-Time Sync**: Synchronizes active Google Classroom courses, coursework, and announcements directly into the dashboard using read-only Google API scopes.
* **Background Token Refresh**: Automatic OAuth token renewal without freezing user sessions.

### 📝 4. Personal & Community Study Notes (`notes.php`, `comm_notes.php`)
* **Personal Notes Vault**: Organize notes by subject, tags, and date with file attachment support (PDFs, images).
* **Community Notes Hub**: Shared repository enabling students to discover and share revision materials across classes and levels.
* **Secure Attachment Sandboxing**: Strict MIME verification, randomized file naming, and upload size restrictions.

### ✅ 5. Study Checklist & Task Tracker (`study_tool.php`)
* **Interactive Task Manager**: Create, prioritize, and check off study tasks.
* **Real-Time AJAX Updates**: Low-latency task state toggling without full page reloads.

### 📅 6. Singapore Academic Calendar (`calendar.php`, `add_event.php`)
* **Term & Week Visualizer**: Built-in Singapore MOE school term and holiday timeline.
* **Custom Event Scheduler**: Add and color-code personal revision sessions, deadlines, and exams.

### 👥 7. Class Group Workspace (`grp_class.php`)
* **Class Roster & Noticeboard**: Dedicated space for class-specific schedules, announcements, and peer contact info.

### 📰 8. Background News Aggregator (`news.php`, `cron_news.php`)
* **Curated News Streams**: Automated background fetcher parsing RSS feeds across Singapore, Asia, Middle East, Americas, and Global categories.
* **Cached Delivery**: JSON-cached data for instantaneous page loads with zero external API lag.

### 🎨 9. Modern, Responsive Interface
* **Dark / Light Mode**: Instant theme toggling persisted in `localStorage`.
* **Mobile-First Layout**: Off-canvas sidebar navigation, responsive cards, and clean typography.
* **Customizable Avatars**: Deterministic SVG avatars with optional custom profile image uploads.

---

## 🔒 Security Architecture

ZPortal is engineered with strict defense-in-depth security principles:

* **SQL Injection Prevention**: 100% prepared statements (`mysqli::prepare` + parameter binding) across all database transactions.
* **Cross-Site Request Forgery (CSRF)**: Cryptographically secure, session-bound CSRF tokens validated on all state-changing POST requests.
* **Origin & Referer Validation**: Strict verification of `HTTP_ORIGIN` and `HTTP_REFERER` headers against the host server.
* **XSS Mitigation**: Context-aware HTML entity escaping (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`) and client-side DOMPurify sanitization.
* **Session Hardening**: Configured with `SameSite=Strict`, `HttpOnly`, and `Secure` cookie flags, alongside `session_regenerate_id()` on authentication state transitions.
* **Secure File Upload Pipeline**:
  1. Strict MIME-type inspection via `finfo_file` (disallowing spoofed extensions).
  2. Whitelist-only file extension enforcement (`jpg`, `png`, `webp`, `pdf`, `docx`, `txt`).
  3. Strict blacklist rejecting executable file types (`php`, `phar`, `sh`, `exe`, etc.).
  4. Cryptographically randomized storage filenames (`bin2hex(random_bytes(16))`).
* **Authenticated SMTP Delivery (`mail_helper.php`)**: Direct RFC 5321 socket client supporting STARTTLS, AUTH LOGIN, and DKIM/SPF alignment.
* **Environment Isolation**: Secrets stored in `.env` outside webroot with PHP `open_basedir` isolation.

---

## 📁 Directory Structure

```text
zportal/
├── 403.php                 # Custom 403 Forbidden handler
├── 404.html                # Static 404 Not Found error page
├── 502.html                # Static 502 Bad Gateway error page
├── account_settings.php    # User profile, password change & avatar settings
├── add_event.php           # Calendar event creation POST endpoint
├── auth_email.php          # Email/password authentication handler
├── auth_google.php         # Google OAuth 2.0 Authorization Code handler
├── calendar.php            # Academic calendar and term tracker
├── comm_notes.php          # Community notes discovery and download hub
├── credits.php             # Credits, acknowledgements and open-source licenses
├── cron_news.php           # Background cron worker for RSS news fetching
├── db_connect.php          # Database bootstrap, session hardening & env loader
├── feedback.php            # Student feedback submission system
├── footer.php              # Shared global footer layout component
├── forgot_password.php     # Password reset request and email dispatcher
├── grp_class.php           # Class hub, timetable view & classmate directory
├── index.php               # Main student dashboard
├── lefttab.php             # Global sidebar navigation and theme controller
├── link_google.php         # Google account linking handler for existing users
├── login.php               # Student sign-in page (Email & Google OAuth)
├── logout.php              # Session destruction and logout handler
├── mail_helper.php         # Zero-dependency authenticated SMTP mailer (STARTTLS)
├── news.php                # Aggregated news reader interface
├── notes.php               # Personal notes organizer and upload manager
├── onboarding.php          # New student profile setup (Class/CCA selection)
├── post_announcement.php   # Admin announcement creation with file attachment
├── privacy_policy.html     # Privacy Policy (Google API & Student data disclosure)
├── register.php            # Student registration with verification dispatch
├── reset_password.php      # Secure token-based password reset form
├── save_token.php          # Google Classroom OAuth token exchange handler
├── study_tool.php          # Interactive study checklist & task manager
├── terms_of_service.html   # Terms of Service & acceptable use policy
├── verify_email.php        # Account email verification confirmation
├── verify_email_change.php # Email address update confirmation handler
├── zhssai.php              # ZHSS Intelligence AI assistant (Groq proxy)
├── assets/
│   ├── avatars/            # Default SVG avatar illustrations
│   └── css/
│       ├── zportal.css     # Authenticated shell, design tokens & components
│       ├── auth.css        # Login, registration & account recovery surfaces
│       └── public.css      # Legal, verification & error surfaces
├── cache/                  # Cached JSON news feeds (Git ignored)
├── uploads/                # User uploads & note attachments (Git ignored)
└── .env.example            # Template for environment configuration
```

---

## 🚀 Getting Started

### Prerequisites

* **PHP**: 8.2 or higher (with `php-mysqli`, `php-curl`, `php-fileinfo`, `php-openssl`, `php-xml` extensions)
* **Web Server**: Nginx (preferred) or Apache
* **Database**: MySQL 8.0+ / MariaDB 10.5+
* **Mail Server**: Local or remote SMTP service (Postfix, Sendgrid, Mailgun, etc.)

---

### Installation

#### 1. Clone the Repository
```bash
git clone https://github.com/your-username/zportal.git /www/wwwroot/zportal
cd /www/wwwroot/zportal
```

#### 2. Configure Environment Variables
Copy `.env.example` to your secure environment location (preferably outside the public webroot or in the project root if protected):

```bash
cp .env.example .env
```

Edit `.env` with your production credentials:
```ini
# Database
DB_HOST=localhost
DB_USER=sql_zportal
DB_PASS=your_strong_mysql_password
DB_NAME=sql_zportal

# Google OAuth 2.0
GOOGLE_CLIENT_ID=your-client-id.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=GOCSPX-your_client_secret

# AI Features (Groq Cloud)
GROQ_API_KEY=gsk_your_groq_api_key

# SMTP Mail Delivery
MAIL_USER=no-reply@yourdomain.com
MAIL_PASS=your_smtp_password

# Background Tasks
CRON_SECRET=your_random_secret_token
```

#### 3. Set Up the Database
Import your schema into MySQL:
```bash
mysql -u sql_zportal -p sql_zportal < schema.sql
```

Key tables required:
- `students` — User accounts, auth credentials, class/CCA metadata, tokens.
- `timetable` — Class timetable PDF paths.
- `cca_schedules` — CCA training schedules and teacher-in-charge contacts.
- `announcements` — Admin notices and attachments.
- `study_tasks` — User study checklists.
- `calendar_events` — Custom user calendar events.
- `feedback` — User feedback submissions.

#### 4. Configure Web Server (Nginx)

Ensure extensionless URL rewriting is enabled so requests to `/login`, `/index`, `/notes` route to the corresponding `.php` scripts:

```nginx
server {
    listen 80;
    server_name zportal.yourdomain.com;
    root /www/wwwroot/zportal;
    index index.php index.html;

    # Protect hidden files and environment configs
    location ~ /\. {
        deny all;
    }

    # Protect uploads from executing PHP
    location ~* ^/uploads/.*\.php$ {
        deny all;
    }

    # Extensionless PHP routing
    location / {
        try_files $uri $uri/ $uri.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
}
```

#### 5. Permissions
Ensure runtime directories are writable by the web server user (`www` or `www-data`):
```bash
mkdir -p uploads/notes cache
chown -R www:www uploads cache
chmod -R 755 uploads cache
```

#### 6. Configure Cron Jobs
Set up a recurring cron job to update news feeds every 5 minutes:
```bash
*/5 * * * * php /www/wwwroot/zportal/cron_news.php > /dev/null 2>&1
```

---

## 🛠️ Integrations & APIs

| Service | Purpose | Documentation |
|---|---|---|
| **Google Cloud Console** | OAuth 2.0 Client & Classroom API (`classroom.courses.readonly`, `classroom.announcements.readonly`, `classroom.coursework.me.readonly`) | [Google Identity](https://developers.google.com/identity) |
| **Groq Cloud API** | Ultra-low latency LLaMA 3.3 70B inference for ZHSS Intelligence | [Groq Docs](https://console.groq.com/docs) |
| **Marked.js** | Client-side Markdown parser for AI responses | [Marked Docs](https://marked.js.org/) |
| **DOMPurify** | Client-side HTML sanitization preventing XSS | [DOMPurify](https://github.com/cure53/DOMPurify) |
| **Highlight.js** | Syntax highlighting for code snippets in chat | [Highlight.js](https://highlightjs.org/) |

---

## 📄 License

This project is open source and available under the [MIT License](LICENSE).
