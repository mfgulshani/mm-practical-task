# mm-practical-task

Practical task for MM International Trading FZCO. It has four parts, each in its own folder.

| Part | Folder | What it is |
|---|---|---|
| 1 | [`Part-1/`](Part-1/) | Laravel app for managing mining machines |
| 2 | [`Part-2/`](Part-2/) | Code review of an insecure pool-update and avatar-upload snippet |
| 3 | [`Part-3/`](Part-3/) | Deployment and backup plan for an Ubuntu server |
| 4 | [`Part-4/`](Part-4/) | How AI was used, and one real mistake it made |

## Part 1: Miner Manager app

A Laravel 13 app where a logged-in user manages their mining machines. Full details are in [`Part-1/README.md`](Part-1/README.md).

* **Login and 2FA**
  * Register and log in with Laravel Fortify.
  * TOTP two-factor authentication is built in, not just described. It's switched on with a QR code and only takes effect after a valid code.
  * Changing 2FA settings asks for the password again.
  * Login and 2FA attempts are rate limited.
* **Miners**
  * A user adds a miner with a name, IP address, pool URL and worker name.
  * Only the owner can change a miner's pool URL. A policy enforces this, and another user gets a 403.
  * Pool URLs must be `stratum+tcp://` or `stratum+ssl://` with a host and port.
  * The pool-change endpoint is rate limited (10 per minute per user, 30 per IP).
  * Every change is written to an audit log with the user, time, old value, new value and IP. The log can't be edited or deleted.
* **Profile picture**
  * The file type is checked from the file's contents, not its name, so a PHP file renamed to `.jpg` is rejected.
  * The upload is never stored as sent. GD redraws it as a new JPEG, which strips any hidden code.
  * Files get a random name and live outside `public/`. A controller serves them with a fixed image type and `nosniff`.
* **Tests**
  * 49 tests. They prove a user can't change another user's miner, and that fake or booby-trapped images are rejected or neutralised.
* **Run it**
  * `cd Part-1 && composer install && cp .env.example .env && php artisan key:generate && php artisan migrate`
  * `php artisan serve`, then open http://localhost:8000.
  * `php artisan test` runs the tests.

## Part 2: Code review

A review of a short, insecure controller snippet, in [`Part-2/CODE_REVIEW.md`](Part-2/CODE_REVIEW.md).

* **`updatePool` problems**
  * No ownership check, so any user can change any miner (IDOR).
  * No validation of the pool URL or worker name.
  * Missing fields wipe data, and an unknown ID causes a 500.
  * No audit trail or rate limit.
* **`avatar` problems**
  * Files go into `public/` with no type check, so an uploaded PHP file can run (remote code execution).
  * HTML or SVG uploads allow stored XSS.
  * The client's filename is trusted, there are no size limits, and EXIF data is kept.
* **Fixed version**
  * Rewritten routes, policy, `updatePool` and `avatar`, with an explanation of how each fix closes its hole.

## Part 3: Deployment and backups

A plan for running the app on a fresh Ubuntu 24.04 server, in [`Part-3/README.md`](Part-3/README.md).

* **Deployment**
  * Server hardening: SSH keys only, firewall, automatic security updates, fail2ban.
  * PHP 8.3, nginx and SSL with Let's Encrypt.
  * Code is read-only for the web server. Only the front controller (`index.php`) can run PHP.
* **Backups the web server can't read or delete**
  * Nightly SQLite snapshot plus avatars, encrypted with a public key whose private key never touches the server.
  * Uploaded to write-only storage in a separate account, with Object Lock so backups can't be deleted or overwritten.
  * Alerts if a backup is missing, and a monthly test restore.

## Part 4: AI workflow

Notes on how AI was used, in [`Part-4/README.md`](Part-4/README.md).

* **Tool:** Claude Code.
* **One real mistake:** the AI misread "add part-2 and part-3 in separate commits" as a request to split the Part 1 history. It was caught before anything changed, because `git status` showed the new `Part-2/` and `Part-3/` folders.
* **How the output was checked**
  * Looking at the real state (git, files, database) before acting.
  * Breaking the code on purpose to confirm the tests fail.
  * Testing the app by hand in a browser.
