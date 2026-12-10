# Deployment and backups (Part 3)

## Deploying on a fresh Ubuntu 24.04 server

1. **Base hardening.** Create a `deploy` user with sudo and log in with an SSH key. Set `PasswordAuthentication no` and `PermitRootLogin no` in `sshd_config`. Install `unattended-upgrades` for security patches and `fail2ban` for SSH.
2. **Firewall.** `ufw default deny incoming`, `ufw limit OpenSSH`, `ufw allow 80,443/tcp`, `ufw enable`. Nothing else listens publicly. PHP-FPM uses a Unix socket.
3. **PHP and web server.** `apt install nginx php8.3-fpm php8.3-{cli,gd,sqlite3,mbstring,xml,curl,intl,zip} composer`. Set `expose_php=Off`, and in the FPM pool `security.limit_extensions = .php`.
4. **Install git and clone the repository.**
   * `sudo apt update && sudo apt install -y git`.
   * As `deploy`, create a read-only deploy key just for this server: `ssh-keygen -t ed25519 -f ~/.ssh/miner_manager_deploy -N "" -C "deploy@<host>"`. Add the `.pub` file to the GitHub repository under **Settings → Deploy keys** with write access left off. The server can pull the code but can never push to it.
   * Tell SSH to use that key for GitHub by adding this to `~/.ssh/config`: `Host github.com` / `IdentityFile ~/.ssh/miner_manager_deploy` / `IdentitiesOnly yes`. Then check it with `ssh -T git@github.com`.
   * Clone into the web directory: `sudo mkdir -p /var/www/miner-manager && sudo chown deploy:deploy /var/www/miner-manager`, then `git clone --branch main git@github.com:mfgulshani/mm-practical-task.git /var/www/miner-manager`. The Laravel app is in the `Part-1/` folder, so the app root is `/var/www/miner-manager/Part-1`.
   * Later deploys: `cd /var/www/miner-manager && git pull --ff-only`, then repeat the `composer install`, `migrate` and `optimize` commands from step 5.
5. **Code and permissions.** In `/var/www/miner-manager/Part-1`, run `cp .env.example .env` and `composer install --no-dev --optimize-autoloader`. The code is owned by `deploy` and is read-only for `www-data`. Only `storage/`, `bootstrap/cache/` and the SQLite directory are writable by `www-data`. Make `.env` `640 deploy:www-data` with `APP_ENV=production` and `APP_DEBUG=false`, and generate the key with `php artisan key:generate`. Then run `php artisan migrate --force` and `php artisan optimize`.
6. **nginx.** Set `root /var/www/miner-manager/Part-1/public`. Only the front controller reaches PHP, with `location = /index.php { fastcgi_pass unix:/run/php/php8.3-fpm.sock; … }` and `location ~ \.php$ { return 404; }`, so no other `.php` path can execute. Add `server_tokens off`, `client_max_body_size 3m` and `deny all` for dotfiles.
7. **SSL.** Run `certbot --nginx -d example.com --redirect` (Let's Encrypt; a systemd timer renews it). Add HSTS and set `SESSION_SECURE_COOKIE=true`.
8. **Background work.** A systemd unit runs `php artisan queue:work`, and a cron entry runs `php artisan schedule:run` every minute. Both run as `www-data`.

## Backups the web server can't read or delete

The rule: **the web server can only write new backups. It holds no key that can decrypt, list, overwrite or delete them.**

* **Snapshot.** A nightly root cron job runs `sqlite3 database.sqlite ".backup /tmp/db.sqlite"`, which gives a consistent copy while the app is running. It tars that with `storage/app/private/avatars`.
* **Encrypt with a public key.** The archive is encrypted with `age -r <public key>`. The private key is kept offline (password manager or hardware key) and never touches the server. So someone on the server can't read old backups, even if they get hold of one.
* **Upload to write-only, immutable storage.** The archive goes to an S3-compatible bucket in a **separate account**. The server's credentials have only `s3:PutObject` (no Get/List/Delete). The bucket has versioning and **Object Lock in compliance mode** (for example, 35 days), so nobody can delete or overwrite a backup until its retention ends, not even the account admin. A lifecycle rule then expires old backups.
* **Alternative (pull model).** A separate backup host pulls over SSH with a key restricted by a forced command to the backup script. Nothing on the web server knows the backup host exists.
* **Secrets.** `APP_KEY` is stored separately in the password manager, not in the archive. Without it, the encrypted 2FA secrets in a restored database are useless.
* **Verify.** Alert if no new object appears within 26 hours. Do a monthly test restore to a scratch VM.
