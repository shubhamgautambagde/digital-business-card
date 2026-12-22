<div align="center">

# 💼 CardForge — Digital Business Card

**Shareable digital business cards with a real QR code, tap-to-call/WhatsApp, Save Contact (.vcf), lead capture, and analytics.**

[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Live Demo](https://img.shields.io/badge/Live%20Demo-Open%20in%20browser-14b8a6)](https://shubhamgautambagde.github.io/digital-business-card/demo/)

### 🚀 [Live Demo →](https://shubhamgautambagde.github.io/digital-business-card/demo/)

*Interactive browser demo — every tool works client-side with clearly labeled sample data and honest simulations where a server is required. The full app is Core PHP + MySQL for your own hosting.*

</div>

---


## ✨ Features

- **Multiple cards per account** — name, job title, company, photo upload (validated, ≤2 MB, private storage; initials avatar fallback), phone, WhatsApp, email, website, address, bio, social links with domain validation, services/tags
- **Themes** — color presets or a custom brand color, unique slug (reserved slugs rejected), publish/unpublish, default card
- **Per-field visibility** — hidden fields disappear from the public page **and** the vCard
- **Public card page** — tap-to-call/WhatsApp/email/website (clicks counted), Save Contact as vCard 3.0 (correct escaping, CRLF, 75-byte line folding), Web Share API with copy-link fallback
- **Real QR codes** — bundled pure-PHP encoder (byte mode, ECC level M, auto version 1–10, penalty-scored mask), SVG on page + downloadable PNG; no external QR API
- **Lead capture** — exchange-contact form (honeypot + hourly rate limit) into an owner inbox with mark-read, delete, and CSV export
- **Analytics** — views and call/WhatsApp/email/website/vCard clicks, daily unique estimate from salted IP hashes (raw IPs never stored), 14-day bar chart, per-card breakdown
- **Admin** — user enable/disable, card moderation (unpublish/delete), audit log

### 🛡️ Platform (all apps in this series)
- **Auth** — register/login/logout with `password_hash`, session rotation, login rate limiting; the first registered user becomes admin
- **Admin panel** — user management, moderation, plans, and an audit log
- Landing / features / pricing (sample) / FAQ pages; privacy and terms are placeholders marked for owner review
- **No framework, no Composer, no CDN** — Core PHP, PDO prepared statements, CSRF on all POSTs, output escaping, vanilla CSS/JS

## 🛠 Tech Stack

| Layer | Technology |
|---|---|
| Backend | Core PHP 8.3 (8.1+ works), no framework, no Composer |
| Database | MySQL 8 via PDO prepared statements (InnoDB / utf8mb4) |
| Demo fallback | Labeled SQLite demo when `config/config.php` is absent |
| Frontend | Vanilla HTML/CSS/JS (no CDN) |
| Hosting | cPanel / shared hosting friendly |

## 💰 Pricing (sample — owner-editable)

| Plan | Price | Includes |
|---|---:|---|
| Free (sample) | ₹0/month | 1 card · QR + vCard · lead capture |
| Pro (sample) | ₹199/month | Unlimited cards · custom color · analytics |
| Team (sample) | ₹999/month | Team templates · aggregate analytics · admin moderation |

> Sample pricing only. **No payment gateway is connected** — nothing can be purchased online in this build; an admin assigns plans manually until the owner connects a gateway and sets real prices.

## 📦 Installation

### Quick demo (no MySQL needed)

```bash
php -S localhost:1831 -t public
```

Without `config/config.php` the app runs a clearly bannered **SQLite demo** with sample data. Register the first account to become admin.

### Production (cPanel / shared hosting)

1. Select **PHP 8.3+** with `pdo_mysql`, `openssl`, `mbstring`, `fileinfo` (plus `zip` where noted below). Create a MySQL database and a least-privilege user.
2. Upload the project; point the domain/subdomain document root at `public/` if possible (the root `.htaccess` is a shared-hosting fallback).
3. Open `public/install.php`, enter the database details, then **delete `public/install.php` afterwards**. Manual alternative: import `database/schema.sql` and copy `config/config.example.php` to `config/config.php` with real credentials (tables also auto-create on boot).
4. Enable HTTPS, register the first account (admin), and replace the sample pricing and privacy/terms placeholders before launch.
5. Set `base_url` correctly in config — QR codes and vCard links embed it. Optional daily cron prunes expired tokens and old analytics.

## 🧪 Demo vs Full App — Honest Limits

| | Browser demo (`demo/`) | Full PHP app |
|---|---|---|
| Card editor + preview + QR + vCard | Fully working in the browser (real scannable QR, real .vcf) | Published at your own URL; QR/vCard generated server-side |
| Leads + analytics | Simulated in browser storage | Stored on the server; raw IPs never stored |
| Apple/Google Wallet passes | Labeled not connected | **Not connected** — the .vcf download is the save-to-contacts method |
| NFC | Info only | Write the card URL to any NFC tag with a writer app; no integration claimed |
| Email / payments | Not connected | Not connected — sample pricing; plan limits not enforced |

The MySQL path uses the same portable PDO code as the tested SQLite demo; it was not live-tested against a MySQL server in the build environment.

## 📁 Project Structure

```text
.gitignore
.htaccess
README.md
app/bootstrap.php
app/definition.php
app/lib.php
config/config.example.php
database/schema.sql
demo/index.html
public/assets/app.js
public/assets/style.css
public/index.php
public/install.php
scripts/cron.php
storage/.gitkeep
storage/logs/.gitkeep
storage/private/.gitkeep
tests/run.php
```

## 🔐 Security

- Passwords via `password_hash`; HttpOnly + SameSite=Lax session cookies with rotation on login; CSRF on every POST
- Uploads validated by real image type, random names, stored outside the public root, served through an access-checked route
- Lead form honeypot + rate limit; analytics store daily-salted IP hashes only; security headers including CSP
- Published card fields are public to anyone with the link — use visibility toggles for anything private. No live `config.php` or secrets in this repo

## 🧪 Tests

`php tests/run.php` — slug/social validation, visibility, vCard generation/escaping/folding, QR structural tests (format bits, Reed–Solomon syndrome-zero, payload round-trip, PNG/SVG), lead validation, analytics counting + per-user isolation, ownership, photo validation. Run them before deploying changes; both suites exit non-zero on failure.

## 🗺 Roadmap / Owner Setup

- [ ] Set real pricing and connect a payment gateway with verified webhooks
- [ ] Connect an SMTP sender for password-reset and notification email
- [ ] Replace placeholder brand, privacy, and terms with reviewed text
- [ ] Serve over HTTPS and delete `public/install.php` after installing

---

<div align="center">

**Built by Shubham Bagde** · Pixelio, Nagpur

</div>
