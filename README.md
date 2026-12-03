# Grant Portal

Publish grants and fellowships, collect applications online, and review, score and award them, all in WordPress.

**Live:** https://grant-portal.online

![Grant Portal home page](themes/grant-portal-theme/screenshot.png)

## Features

- **Programs:** grants and fellowships with deadlines, budgets and eligibility; search and filters without page reloads.
- **Applicants:** register and log in on the site's own pages, apply in steps with drafts saved as they go, upload documents, and follow every application on a dashboard.
- **Reviewers:** a fast queue in wp-admin (search, filters, sorting, CSV export), scoring against a rubric, internal notes, and live "who's viewing" updates.
- **Decisions:** award from a program's budget (the budget can't be overspent), request changes or decline, with an email to the applicant.
- **Security:** documents stored outside the web root, invisible reCAPTCHA, and protection against two staff deciding at once.

## Tech stack

| Part | Tech |
|---|---|
| Plugin (`plugins/grant-portal`) | PHP 8.2+, custom blocks, REST API, React + DataViews for the review workspace |
| Theme (`themes/grant-portal-theme`) | Block theme (theme.json, templates, patterns) |
| Build | `@wordpress/scripts` (webpack), Composer, PHPCS (WordPress Coding Standards) |
| Hosting | Docker on a VPS, Caddy for HTTPS, deployed with GitHub Actions |

This repository is the site's `wp-content` folder. All logic lives in the plugin; the theme only handles layout and design.

## Running locally

Set up WordPress (e.g. with [Local](https://localwp.com)) using this folder as `wp-content`, then build the plugin and theme:

```bash
cd plugins/grant-portal && composer install && npm install && npm run build
cd ../../themes/grant-portal-theme && composer install && npm install && npm run build
```

Activate the **Grant Portal** plugin and theme. Optional, in `wp-config.php`:

```php
define( 'GRANT_PORTAL_RECAPTCHA_SITE_KEY', '...' );   // reCAPTCHA v2 Invisible
define( 'GRANT_PORTAL_RECAPTCHA_SECRET_KEY', '...' );
```

Use `npm run start` to rebuild while you work, and `vendor/bin/phpcs` to check PHP code style.

## Deploying

Every push to `main` builds and deploys automatically. First-time server setup: [deploy/README.md](deploy/README.md).
