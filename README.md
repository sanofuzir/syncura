# SynCura

A web app (mobile later) that brings people together without swiping. It builds a profile from what the user enters
and the data they allow it to use, finds a match the user never sees, and creates or suggests events where the matched
person will be, giving hints only. After a confirmed match the user sees a log of the app's attempts.

- **Two sides:** Soulmate (dating) and Orbit (friends). Both use hidden matches and events.
- **Mutual matching:** both users must be "available for match". Both get the same event notification and decide
  whether to go.
- **Search criteria in tiers:** main criteria, main goal, flexible preferences with alternatives.
- **Scam-free:** only verified users, no fake profiles (verification comes from Verita, `~/Sites/Projects/anti-scam`).
- **Launch:** big cities first.

## Stack

Symfony 8.2, PHP ≥ 8.4, Doctrine ORM 3 + Migrations on MySQL 8.4, Twig with AssetMapper + importmap and Bootstrap 5.3
(no Node build), SecurityBundle, Form, Validator, Mailer, Messenger (beanstalkd), Scheduler, Codeception 5.
It follows the shared Symfony standard (`Claude Workspace/_symfony-standard/STACK.md`); edrustva is the example app.

## Running it (development)

```bash
composer install
# .env holds defaults only; put your real values in .env.local (git-ignored), e.g.
#   DATABASE_URL="mysql://USER:PASSWORD@127.0.0.1:3306/syncura?serverVersion=8.4.0&charset=utf8mb4"
# APP_SECRET is not committed: create your own for development
echo "APP_SECRET=$(php -r 'echo bin2hex(random_bytes(16));')" >> .env.dev.local
symfony console doctrine:database:create
symfony console doctrine:migrations:migrate
symfony serve -d          # https://127.0.0.1:8000
```

## Tests

```bash
composer test             # vendor/bin/codecept run
vendor/bin/codecept run Functional
```

Unit tests live in `tests/Unit`, HTTP tests (Cest classes) in `tests/Functional`. See `AGENTS.md`.

## Code structure

| Path | What |
|------|------|
| `src/Controller` | Thin controllers with `#[Route]` attributes |
| `src/Entity`, `src/Repository` | Doctrine entities and repositories |
| `templates/` | Twig templates (`base.html.twig` loads Bootstrap through `assets/app.js`) |
| `src/Migrations/` | Doctrine migrations (the only way to change the schema) |
| `deploy/` | Server facts (`SERVER.md`) and, later, nginx/fail2ban/logrotate/backup configs |

## Go-live checklist

### Required
- [ ] Production server set up (see `deploy/SERVER.md`)
- [ ] `PRODUCTION-DEPLOY-README.md` and `deploy-to-production.sh`
- [ ] Domain, DNS, SSL
- [ ] Mail sending (Brevo) with SPF/DKIM/DMARC
- [ ] Real `.env.local` on the server (APP_SECRET, DATABASE_URL, MAILER_DSN …)
- [ ] Backups (database and uploads) tested with a restore
- [ ] Verita verification connected

### Optional
- [ ] Analytics with cookie consent
