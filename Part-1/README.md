# Miner Manager (Part 1)

A small Laravel 13 app where a logged-in user manages their crypto mining machines.

| Requirement | Where |
|---|---|
| Register / log in + **TOTP 2FA** (implemented) | Laravel Fortify, `app/Providers/FortifyServiceProvider.php`, `resources/views/auth/*`, `resources/views/profile/two-factor.blade.php` |
| Add miner, change pool URL of **own** miners only | `app/Policies/MinerPolicy.php`, `app/Http/Requests/UpdateMinerPoolRequest.php`, `app/Http/Controllers/MinerPoolController.php` |
| Pool URL validation (`stratum+tcp://` / `stratum+ssl://`) | `app/Rules/StratumUrl.php` |
| Rate limiting | `app/Providers/AppServiceProvider.php` (`pool-updates`), `routes/web.php` |
| Audit log (user, time, old, new, IP) | `app/Actions/Miners/ChangeMinerPool.php`, `app/Models/PoolChangeLog.php` |
| Safe profile picture upload | `app/Http/Controllers/ProfileController.php`, `app/Actions/Profile/StoreAvatar.php`, `config/filesystems.php` (`avatars` disk) |
| Feature tests | `tests/Feature/MinerPoolAuthorizationTest.php`, `tests/Feature/AvatarUploadTest.php`, `tests/Feature/TwoFactorAuthenticationTest.php` |

## Setup

Requirements: PHP 8.3+ with `gd`, `fileinfo`, `pdo_sqlite`; Composer. No Node build is needed (views use plain CSS).

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

Open http://localhost:8000, register, then go to **Profile → Manage two-factor authentication** to turn on 2FA.

Run the tests:

```bash
php artisan test
```

## Security decisions

### 1. Authentication and TOTP 2FA

* Laravel Fortify provides login, registration and RFC 6238 TOTP (via `pragmarx/google2fa`). Views are plain Blade.
* Enabling 2FA is a two-step flow (`'confirm' => true`): a secret is generated and shown as a QR code, but 2FA only turns on after the user submits a valid code. That way nobody locks themselves out with a mis-scanned secret.
* Enabling, disabling or viewing recovery codes requires a fresh password confirmation (`password.confirm` middleware).
* The TOTP secret and recovery codes are stored encrypted with `APP_KEY` and are hidden from model serialisation.
* Login is limited to 5 attempts per minute per email+IP, and the 2FA challenge to 5 per minute per pending login. That stops brute-forcing the 6-digit code.
* `'window' => 1` accepts the previous/next 30 s code to tolerate clock drift.
* In production, passwords must be at least 12 characters and are checked against the HaveIBeenPwned k-anonymity API (`Password::defaults`).

### 2. Miners: ownership, validation, rate limiting, audit

**Ownership (no IDOR).**
* `MinerPolicy::updatePool()` / `view()` compare `$user->id === $miner->user_id`.
* `UpdateMinerPoolRequest::authorize()` runs the policy **before** validation. A non-owner gets `403` even with an invalid payload, so they can't probe other users' miners.
* `user_id` is not mass-assignable. Miners are created only through `$request->user()->miners()->create(...)`, so a crafted `user_id` field is ignored.
* The list page queries only `$user->miners()`.
* The pool endpoint validates and uses **only** `pool_url`. Other fields in the payload are dropped.

**Pool URL validation** (`App\Rules\StratumUrl`):
* Accepted shape: `stratum+(tcp|ssl)://<host>:<port>` with an optional trailing `/`. The scheme must match exactly.
* The host must be a valid IPv4/IPv6 address or a dotted hostname. The port must be 1–65535.
* Rejected: credentials (`user:pass@`), query strings, fragments, paths, whitespace/control characters (header/log injection) and anything over 255 characters.
* Input is trimmed first. IP addresses use Laravel's `ip` rule. Worker names are limited to `[A-Za-z0-9._-]`.

**Rate limiting.**
* `PATCH /miners/{miner}/pool` uses `throttle:pool-updates`: 10/min per user **and** 30/min per IP.
* Miner creation (20/min) and avatar uploads (5/min) are throttled too.
* Over the limit the endpoint returns `429`.

**Audit log** (`pool_change_logs`):
* Each entry records the user, `created_at`, old URL, new URL, client IP (`$request->ip()`) and user agent.
* The pool update and its audit row are written in **one DB transaction**, and the miner row is locked (`lockForUpdate`). A change without an audit record is impossible, and concurrent edits log the correct "old" value.
* No-op submissions (same URL) don't create entries.
* The model is append-only: `updating`/`deleting` events throw.
* Foreign keys use `restrictOnDelete`, so history can't vanish via cascades.
* In production I'd also revoke `UPDATE`/`DELETE` on this table from the app's DB user, or ship entries to an external log store.
* Behind a load balancer, configure `TrustProxies` so `$request->ip()` is the real client IP and not a spoofable header.
* The audit history is shown on each miner's page.

### 3. Profile picture upload: why a PHP file renamed to `.jpg` can never run

The handling lives in `ProfileController::updateAvatar()` and `App\Actions\Profile\StoreAvatar`. It uses defence in depth: each layer would stop the attack on its own.

1. **Content sniffing, not trusting the name.**
   * `mimetypes:image/jpeg,image/png,image/webp` checks the type that `finfo` detects from the file's **bytes**. `shell.php` renamed to `avatar.jpg` is detected as `text/x-php` and rejected with 422.
   * `extensions:jpg,jpeg,png,webp` additionally rejects a `.php` client extension, even when the bytes are a real image.
   * `dimensions` and `max:2048` cap size and resolution.
   * SVG is not allowed (it can carry script).
2. **Re-encoding.**
   * A *polyglot* (a real JPEG with PHP appended or hidden in EXIF/PNG text chunks) passes sniffing. So the uploaded bytes are **never stored**.
   * `getimagesize()` must report JPEG/PNG/WebP within 4000×4000 (decompression-bomb guard).
   * GD then decodes the pixels and writes a **brand new** 256×256 JPEG. Trailing data, metadata and comments are gone.
3. **Server-chosen file name.**
   * The name is `Str::random(40).'.jpg'`. The client filename is never used, so tricks like `x.php.jpg`, `x.phtml`, `../` or null bytes don't apply.
4. **Stored outside the web root.**
   * The `avatars` disk is `storage/app/private/avatars`, not `public/`, so there is no URL the web server could map to the file, let alone hand to PHP-FPM.
   * `serve` is disabled for that disk.
5. **Served by a controller with forced headers.**
   * `GET /profile/avatar` checks the stored path against `^[A-Za-z0-9]{40}\.jpg$`.
   * It always responds with `Content-Type: image/jpeg`, `X-Content-Type-Options: nosniff` and `Content-Security-Policy: default-src 'none'; sandbox`. A browser can't be tricked into treating the file as HTML/JS.

Web server hardening I'd add in production (outside this repo):
* Make nginx pass **only** `index.php` to PHP-FPM: `location = /index.php { fastcgi_pass ...; }` instead of the common `location ~ \.php$`.
* Never `php artisan storage:link` user uploads into `public/`.

### 4. Tests

```
tests/Feature/MinerPoolAuthorizationTest.php   ownership (403 + DB unchanged + no audit row), IDOR on view,
                                               list scoping, mass-assignment of user_id, audit contents incl. IP,
                                               append-only log, 16 invalid / 5 valid URL cases, 429 rate limit
tests/Feature/AvatarUploadTest.php             PHP-as-.jpg rejected, "GIF89a<?php" rejected, real image with .php
                                               extension rejected, SVG rejected, JPEG+PHP polyglot neutralised,
                                               PHP in PNG tEXt chunk stripped, forced response headers, old file
                                               cleanup, guests blocked
tests/Feature/TwoFactorAuthenticationTest.php  register, login, TOTP challenge (wrong / right code),
                                               enable + confirm, password confirmation required
tests/Feature/PagesRenderTest.php              every page renders, incl. each 2FA state
tests/Unit/StratumUrlTest.php                  validation rule edge cases
```

The upload tests deliberately build **real files** wrapped in `new UploadedFile(..., test: true)` instead of `UploadedFile::fake()`. The fake reports a MIME type from the file *name*, which would make `evil.php → avatar.jpg` look like a JPEG and give a false pass.
