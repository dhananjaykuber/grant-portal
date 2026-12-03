# Deploying Grant Portal

Grant Portal runs on the same VPS as SafeCollar, the same way: WordPress in
Docker, HTTPS through the server's **caddy-docker-proxy**, and deploys by
**GitHub Actions** on every push to `main` (`.github/workflows/deploy.yml`).

```
git push → Actions builds the plugin + theme → rsync to the server → docker compose up -d
```

On the server, everything lives in `/srv/sites/grant-portal/`:

```
/srv/sites/grant-portal/
├── .env                  secrets (you create this once, never in git)
├── docker-compose.yml    from deploy/ (synced on every deploy)
├── docker/php.ini        from deploy/docker/ (synced on every deploy)
└── wp-content/
    ├── plugins/          grant-portal + composer plugins (synced on every deploy)
    ├── themes/grant-portal-theme/   (synced on every deploy)
    └── uploads/          media (stays on the server)
```

Applicants' documents are in the Docker volume `private`, mounted at
`/var/www/grant-portal-private`, outside the web root.

---

## First-time setup (once)

### 1. DNS

At your domain registrar, point both names to the server's IP (same IP as SafeCollar):

| Type | Name | Value |
|---|---|---|
| A | `grant-portal.online` | server IP |
| A | `www.grant-portal.online` | server IP |

Caddy gets the HTTPS certificates by itself once DNS points to the server.

### 2. Folder and secrets on the server

```bash
ssh <user>@<server>
mkdir -p /srv/sites/grant-portal
cd /srv/sites/grant-portal
nano .env      # paste the contents of deploy/.env.example and fill it in
```

- `DB_PASSWORD`: run `openssl rand -hex 32` and paste the result.
- `RECAPTCHA_SITE_KEY` / `RECAPTCHA_SECRET_KEY`: your v2 Invisible keys. In Google's
  reCAPTCHA console, add `grant-portal.online` to the key's domains.

> `.env` is read when `wp-config.php` is **first** created. To change a value later,
> edit `wp-config.php` inside the container (see "Useful commands").

### 3. GitHub secrets

In the GitHub repo: **Settings → Environments → New environment → `Production`**,
then add the same secrets SafeCollar uses:

| Secret | Value |
|---|---|
| `SSH_HOST` | server IP or hostname |
| `SSH_USER` | the deploy user |
| `SSH_KEY` | that user's private SSH key (the whole key) |

### 4. First deploy

GitHub → **Actions → Deploy → Run workflow** (or push to `main`).
It builds, syncs the files and starts the containers. WordPress is now running,
but empty.

### 5. Move your local content (pages, programs, settings)

The pages (`/register/`, `/login/`, `/forgot-password/`, `/reset-password/`,
`/apply/`, `/dashboard/`), programs, menus and settings live in the database.
Copy your local one:

**On your Mac** (Local's database):

```bash
cd "/Users/dhananjaykuber/Local Sites/grant-portal/app/public"
php -d mysqli.default_socket="$HOME/Library/Application Support/Local/run/Zgr_f0PpR/mysql/mysqld.sock" \
  $(which wp) db export ~/grant-portal.sql

scp ~/grant-portal.sql <user>@<server>:/srv/sites/grant-portal/wp-content/
rsync -rz wp-content/uploads/ <user>@<server>:/srv/sites/grant-portal/wp-content/uploads/
rsync -rz ../grant-portal-private/ <user>@<server>:/srv/sites/grant-portal/private-import/
```

**On the server:**

```bash
cd /srv/sites/grant-portal

# Database: import, then change every local address to the real one.
docker compose run --rm cli wp db import wp-content/grant-portal.sql
docker compose run --rm cli wp search-replace 'http://grant-portal.local' 'https://grant-portal.online' --all-tables
rm wp-content/grant-portal.sql

# Applicants' documents into the private volume.
docker compose cp private-import/. wordpress:/var/www/grant-portal-private/
rm -rf private-import

# Ownership (the deploy does this too) and permalinks.
docker compose exec -u root wordpress chown -R www-data:www-data /var/www/html/wp-content/uploads /var/www/grant-portal-private
docker compose run --rm cli wp rewrite flush
```

Your local admin login works on the live site, because it came with the database.
**Change that password** after the first login.

### 6. Email (needed for password resets and decision emails)

wp-admin → **Plugins → WP Mail SMTP → Activate**, then follow its setup wizard with
your email provider (Brevo, Mailgun, Amazon SES, Gmail/Google Workspace, …).
Send the test email from **WP Mail SMTP → Tools**.

### 7. Before opening to the public

- Remove the test data: the 40 dummy applications and 8 `dummy_applicant_*` users,
  the `[TEST]` programs, the `test_gp_*` users and the old "Untitled application" posts.
- Check the home page wording (e.g. "When will I hear back?").
- Test the whole journey on the live site: register → apply → upload → submit →
  review → award → email arrives.
- Any page cache must **not** cache pages for logged-in users.

---

## Every deploy after that

Just push to `main`. The workflow:

1. installs the third-party plugins from `composer.lock` (WP Mail SMTP),
2. builds the plugin and the theme (`composer install --no-dev`, `npm ci`, `npm run build`),
3. syncs `plugins/`, the theme and the server config with rsync,
4. pulls the latest WordPress image and restarts with `docker compose up -d`.

When the plugin's version number goes up, its database tables are updated automatically.

**Plugins are managed from git only.** The deploy replaces `wp-content/plugins/`
with what is in git and `composer.json`, so a plugin installed from wp-admin
would be removed on the next deploy. To add one: add it to `composer.json`
(from wpackagist.org), commit, push.

---

## Useful commands (on the server, in `/srv/sites/grant-portal`)

```bash
docker compose ps                                   # what's running
docker compose logs -f wordpress                    # PHP / Apache logs
docker compose run --rm cli wp plugin list          # WP-CLI
docker compose run --rm cli wp user list
docker compose exec wordpress cat /var/www/html/wp-config.php   # see the config
docker compose run --rm cli wp db export - > backup-$(date +%F).sql   # database backup
```
