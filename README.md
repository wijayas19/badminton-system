# Badminton Player Database System

A local web application for managing badminton club players — clubs, players,
photo uploads, search, and pagination — built with **pure PHP (no framework)**,
**MySQL**, and **Bootstrap 5**.

---

## 🛠 Tech Stack

- PHP 8+
- MySQL (via MySQLi, prepared statements)
- Bootstrap 5 + Bootstrap Icons
- Vanilla JavaScript
- XAMPP (Apache + MySQL + phpMyAdmin)

---

## 📁 Folder Structure

```
badminton-system/
├── assets/
│   ├── css/style.css        # Custom theme (white/blue/dark gray)
│   ├── js/script.js         # Sidebar toggle, photo preview, delete modal, validation
│   └── img/default-avatar.svg
├── uploads/
│   └── players/             # Uploaded player photos (protected by .htaccess)
├── config/
│   ├── database.php         # DB connection + auto-seeds default admin
│   └── config.php           # Session, constants, includes database.php
├── includes/
│   ├── header.php           # <head> + top navbar
│   ├── sidebar.php          # Left sidebar navigation
│   ├── footer.php           # Closing layout + scripts
│   ├── auth.php             # Blocks access if not logged in
│   └── functions.php        # CSRF, sanitization, flash messages, upload handler, pagination
├── pages/
│   └── dashboard.php        # Admin dashboard with stats + recent players
├── admin/
│   ├── clubs/                # index / create / edit / delete
│   └── players/               # index / create / edit / view / delete
├── login.php
├── logout.php
├── index.php                 # Entry point (redirects to dashboard or login)
├── database.sql              # Full schema
└── README.md
```

---

## 🚀 Installation (XAMPP)

1. **Copy the project folder** into your XAMPP `htdocs` directory, e.g.:
   ```
   C:\xampp\htdocs\badminton-system
   ```
2. **Start Apache and MySQL** from the XAMPP Control Panel.
3. **Import the database**:
   - Open `http://localhost/phpmyadmin`
   - Click **New**, or simply go to the **Import** tab
   - Choose the file `database.sql` from the project folder and click **Go**
   - This creates the `badminton_db` database with all tables.
4. **Check the DB config** (only needed if your MySQL user/password differs
   from the XAMPP default) in `config/database.php`:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_USER', 'root');
   define('DB_PASS', '');
   define('DB_NAME', 'badminton_db');
   ```
5. If your project folder name is different from `badminton-system`, update
   `BASE_URL` in `config/config.php` accordingly.
6. **Open the app** in your browser:
   ```
   http://localhost/badminton-system
   ```

The **default admin account is created automatically** the first time the
app connects to the database (no manual SQL insert needed):

| Username | Password  |
|----------|-----------|
| admin    | admin123  |

> ⚠️ Change this password (or create a new admin and remove this one) before
> using the system beyond local testing.

---

## ✨ Features

- 🔐 Secure login (prepared statements, `password_hash`/`password_verify`,
  CSRF tokens, session timeout after 30 minutes of inactivity, session
  regeneration on login)
- 📊 Dashboard with total clubs, total players, gender breakdown, and recent players
- 🏸 Full club CRUD (add / edit / delete / search / pagination)
- 🧑 Full player CRUD (add / edit / view / delete)
- 📷 Player photo upload with:
  - Client-side + server-side validation (type, size, real image check via `getimagesize`)
  - Automatic unique filename generation
  - Default avatar when no photo is set
  - `.htaccess` in `/uploads` blocks any script execution, even if a bad file slips through
- 🔎 Search & sorting on the players list, search on the clubs list
- 📄 Pagination on both list pages
- 💬 Flash messages (success/error) after every action
- 🗑 Delete confirmation modal (no accidental deletes)
- 📱 Fully responsive (collapsible sidebar on mobile)

---

## 🔒 Security Notes

- All SQL queries use **prepared statements** — no string concatenation.
- All output is escaped with `htmlspecialchars()` via the `e()` helper — prevents XSS.
- Every state-changing form (login, create, edit, delete) is protected by a **CSRF token**.
- Uploaded files are validated by extension, MIME type, and actual image content
  (`finfo` + `getimagesize`), renamed to a random filename, and the uploads folder
  is locked down against script execution.
- Passwords are stored using PHP's `password_hash()` (bcrypt) — never plain text.

---

## 🧩 Designed to Grow

The folder structure intentionally mirrors an MVC-like separation
(`config` / `includes` / `pages` / `admin`) so future modules can be added
without refactoring the core, for example:

- Tournaments & Match Results
- Rankings / ELO Rating
- Player Statistics & Certificates
- Live Score
- REST API
- Multi-admin & Role Permissions

---

## 🧑‍💻 Default Login

```
URL:      http://localhost/badminton-system
Username: admin
Password: admin123
```
