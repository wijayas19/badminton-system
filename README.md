# Tarkam — Badminton Community System

A public badminton community platform: browse players, clubs, rankings,
events and articles — plus an admin area to manage them all. Built with
**pure PHP (no framework)**, **MySQL** and **Bootstrap 5**.

> **This repo is the design / code of the Tarkam site, with dummy data
> only.** No real player, club or admin data from the live site is included.
> Upload folders are empty placeholders; player photos are not stored here.
>
> **GitHub Pages cannot run this app.** Pages is static-only hosting — this
> is a PHP + MySQL app. Run it on XAMPP or any PHP 8 + MySQL host (see
> Installation below). This repo is a code/backup copy, not a live deployment.

## Features

- **Public site:** home with hero + stats, player profiles, club directory,
  rankings (ELO, by category: Men's Doubles, Women's Doubles, Men's Doubles
  Junior), events, articles, search, bilingual UI (ID/EN)
- **Admin:** dashboard with stats, full CRUD for clubs, players, articles,
  events, matches and users, plus site settings
- **Tournaments:** event brackets, match results, ELO recalculation, and a
  Challonge import flow (see `IMPORT_CHALLONGE_PLAN.md`)
- **Players:** profiles with club, gender, birth date, ELO ratings, bonus
  points, wallets and financial transactions; import / merge tools
- **Shuttlecock stock:** products, receipts, usage tracking and payments
- **Security:** prepared statements, `password_hash` / `password_verify`,
  CSRF tokens, session timeout, upload validation, `.htaccess` protection
  on the uploads folder

## Tech stack

- PHP 8+ (MySQLi, prepared statements)
- MySQL / MariaDB
- Bootstrap 5 + Bootstrap Icons
- Vanilla JavaScript
- XAMPP (Apache + MySQL + phpMyAdmin) for local development

## Folder structure

```text
├── assets/            # css, js, placeholder svg images
├── uploads/           # player / article / club / event photos (empty here)
├── config/
│   ├── database.php   # DB connection + auto-seeds default admin
│   └── config.php     # session, constants, ELO defaults
├── includes/          # header, sidebar, footer, auth, elo, bracket, challonge
├── pages/             # dashboard
├── admin/             # clubs, players, articles, events, matches, settings, users
├── database/          # migration notes
├── index.php          # public home
├── login.php / logout.php
├── players.php / player.php / clubs.php / club.php
├── rankings.php / events.php / event.php / articles.php / article.php
├── about.php / contact.php / search.php
├── database.sql       # full schema (23 tables) + dummy data
└── README.md
```

## Installation (XAMPP)

1. Copy this project folder into your XAMPP `htdocs` directory, e.g.
   `C:\xampp\htdocs\tarkam`
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Import the database: open `http://localhost/phpmyadmin`, go to the
   **Import** tab, choose `database.sql` and click **Go**. This creates the
   `tarkam_db` database (23 tables) with a few dummy clubs, players and one
   dummy article.
4. Check the DB settings in `config/database.php` (only needed if your
   MySQL user/password differ from the XAMPP default: `localhost` / `root` /
   empty password / `tarkam_db`).
5. Open the app: `http://localhost/tarkam`

The default admin account is created automatically the first time the app
connects to the database:

| Username | Password |
|----------|----------|
| admin    | admin123 |

> Change this password (or create a new admin and remove this one) before
> using the system beyond local testing.

## Dummy data

`database.sql` ships with clearly fake sample data only, for local testing:

- 3 dummy clubs: PB Contoh Jaya, PB Dummy Mutiara, PB Latihan Cendana
- 4 dummy players: Andi Contoh, Budi Dummy, Citra Contoh, Dewi Dummy
  (no phone numbers, addresses or photos)
- 1 dummy published article and a default `site_settings` row

Replace them with your own data. Do not import a live database dump into a
public repository.

## Docs in this repo

- `PROJECT_OVERVIEW.md` — system overview
- `DATABASE_ANALYSIS.md` — database design notes
- `EVENT_MATCH_FLOW.md` — event / match flow
- `IMPORT_CHALLONGE_PLAN.md` — Challonge import design
