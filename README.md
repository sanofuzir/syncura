# SynCura

A web app (mobile later) that brings people together without swiping. It builds a profile from what the user enters
and the data they allow it to use, finds a match the user never sees, and creates or suggests events where the matched
person will be, giving hints only. After a confirmed match the user sees a log of the app's attempts.

Live: not deployed yet  ·  Version: none yet (no release tag)

## Features
Built so far: accounts (18+, email confirmation, consents), verification (fake provider), profile and search criteria, hidden
matching every night, events, suggestions with hints, answers, confirmation by codes, report and block, dashboard, challenges
(truth or dare), account settings (email, password, appearance, download my data, delete account), admin area. In English and Slovenian.
The list below is the goal; the build order is in Todoist.
- **Two sides:** Soulmate (dating) and Orbit (friends). Both use hidden matches and events.
- **Mutual matching:** both users must be "available for match". Both get the same event notification and decide
  whether to go.
- **Answers stay private:** nobody sees what somebody else answered. One exception (decided 2026-12-25): a person who is
  going is told that their match for the event has fallen through, one hour after the last answer and once per suggestion.
  Never who it was, that they said no, or why.
- **Challenges:** small truth or dare tasks from the admin's list. Everybody who is going gets one before the event and one at it,
  matched or not, so they say nothing about a match. One more after a confirmed match. Nobody sees what somebody else did.
- **Search criteria in tiers:** main criteria, main goal, flexible preferences with alternatives.
- **Scam-free:** only verified users, no fake profiles (verification comes from Verita, `~/Sites/Projects/Verita`).
- **Launch:** big cities first.

## Tech stack
- Symfony 8.2 (from composer.json), PHP ≥ 8.4
- Doctrine ORM 3 + Migrations on MySQL 8.4, Messenger on beanstalkd, Scheduler
- Twig with AssetMapper + importmap and Bootstrap 5.3 (no Node build)
- Two-step login with scheb/2fa-bundle (TOTP and recovery codes), QR code with bacon/bacon-qr-code
- Passkeys with web-auth/webauthn-symfony-bundle (`App\Passkey`)
- Strict Content-Security-Policy (`App\EventListener\SecurityHeadersListener`): every inline script needs `nonce="{{ csp_nonce() }}"`, inline
  styles don't work outside `/admin`. Logs are cleaned of personal data (`App\Log\PersonalDataRemover`)
- SecurityBundle, Form, Validator, Mailer, reset-password-bundle, EasyAdmin 5 (`/admin`)
- Codeception 5
- External services: Verita (verification), Brevo (mail) – planned

It follows the shared Symfony standard (`Claude Workspace/_symfony-standard/STACK.md`); eDrustva is the example app.

## Requirements
- PHP 8.4 with `ctype` and `iconv`, Composer, Symfony CLI
- MySQL 8.4
- beanstalkd (the Messenger queue)

## Local setup
```bash
git clone git@github.com:sanofuzir/syncura.git
cd syncura
git switch develop
composer install
# .env holds defaults only; put your real values in .env.local (git-ignored), e.g.
#   DATABASE_URL="mysql://USER:PASSWORD@127.0.0.1:3306/syncura?serverVersion=8.4.0&charset=utf8mb4"
# APP_SECRET is not committed: create your own for development
echo "APP_SECRET=$(php -r 'echo bin2hex(random_bytes(16));')" >> .env.dev.local
symfony console doctrine:database:create
# Tests use their own database (syncura_test): put the same DATABASE_URL line in .env.test.local, then
symfony console doctrine:database:create --env=test
symfony console doctrine:migrations:migrate
symfony console doctrine:migrations:migrate --env=test
```

### Configuration (`.env.local`)
| Variable | What it's for |
|---|---|
| `APP_SECRET` | Symfony secret (dev: in `.env.dev.local`, see above). Never change it on a live server: two-step login keys and recovery codes stop working |
| `DATABASE_URL` | MySQL 8.4 database `syncura` |
| `MESSENGER_TRANSPORT_DSN` | Messenger async transport (beanstalkd) |
| `MAILER_DSN` | mail sending (Brevo in production) |
| `DEFAULT_URI` | base URL for links generated outside a request (e.g. emails) |
| `LOCK_DSN` | Lock component store |

Names and purpose only. Never real values in this file.

## Running
```bash
symfony serve -d                          # https://127.0.0.1:8000
symfony console messenger:consume async scheduler_default   # queue and timed tasks (needs beanstalkd running)
```

### Accounts and emails in development
- Register at `/register`. No email is really sent: click the toolbar at the bottom of the page after the form, open the
  profile of the POST request ("302 redirect from"), then **Emails**: the link is in the text.
- Emails wait in the queue until a worker runs (command above); the profiler shows them either way.
- Test accounts without a password, on this computer only: `symfony console app:dev:test-accounts`, then open
  `/_dev/login/test-a`, `/_dev/login/test-b` or `/_dev/login/test-admin`. `--reset` starts again with empty accounts.
- Demo data: `symfony console app:demo-data` makes 40 made-up users, 4 cities and an admin, fills in test-a and test-b,
  and prints a new password. Safe to run again; `--reset` removes and remakes only the demo users and test accounts.
- Hidden matches without waiting for the night: `symfony console app:match:run --send` looks for matches, plans the events and
  sends the suggestions at once. Admin > Matches and Admin > Suggestions show the result.
- After an event: `symfony console app:demo-data --events-over` moves the demo events somebody is going to to two days ago, so
  the question "Did you meet someone?" is open.
- When a match isn't going: the other person is told one hour after the last answer. `symfony console app:demo-data --hour-over`
  makes the answers to the demo events one hour older and sends the message at once.
- Challenges: Admin > Challenges. `symfony console app:challenges:import` adds the first 60, all switched off; safe to run again, it
  never changes one that is there. The demo data command imports them too and switches on the easier ones if none is on.
  They are given by the timed tasks (worker). Without waiting: `symfony console app:demo-data --challenges=before` moves the demo
  events somebody is going to to tomorrow, `at` lets them start now, `after` makes confirmed matches two days old.
  An admin can also send one by hand (Send on an active challenge): first who, then a page with the number of people to confirm.
- "Get verified" opens a fake page with buttons for the result. The real check (Verita) isn't connected yet.
- Two-step login: Settings > Account. Needs an authenticator app, or the recovery codes. Admins must have it in prod
  (`app.admin_needs_two_factor` in `config/services.yaml`), not in dev and test.
- Passkeys: Settings > Account. They work only for the domain in `app.passkey_domain` (`config/services.yaml`), so in dev open
  the site as `localhost`, not `127.0.0.1`. Set the real domain before the first live user and never change it afterwards.
- Delete an account for good, for people who can't do it in their settings: `symfony console app:user:delete you@example.com`.
  Consents, reports and the admin log stay without anything that points to the person. The address of a blocked account can't
  be used again for 12 months (only a keyed hash is kept; it depends on APP_SECRET).
- Old data is deleted every night. How long we keep what: `src/Enum/Kept.php`, the only list. `symfony console app:data:clean
  --dry-run` shows the times and counts what would go; without `--dry-run` it deletes now.
- Make an existing account an admin (the only way): `symfony console app:user:promote you@example.com`

## Tests
```bash
composer test             # vendor/bin/codecept run
vendor/bin/codecept run Functional
composer lint             # container, Twig, YAML
composer style            # code style; composer style:fix repairs it
composer stan             # PHPStan level 6
```
GitHub runs all of this on pushes to `develop` and on pull requests (`.github/workflows/tests.yml`).

Unit tests live in `tests/Unit`, HTTP tests (Cest classes) in `tests/Functional`. See `AGENTS.md`.

## Health and alerts
- `/health` answers `ok` (200) or `error` (503): database, queue, and a matching run finished in the last 26 hours. Point a free
  uptime checker at it. It is `error` until the first run, so run `app:match:run` once after the first deployment.
- The details are in the admin area under System.
- Alerts go to `app.alert_email` in `config/services.yaml`, at most one per problem per hour: a message in the failed queue, a
  nightly job that is late or didn't finish, and in prod every serious error.

## Languages
The texts in the code are English, and they are the keys of `translations/*.sl.yaml` (Slovenian, informal "ti"). The admin area
stays in English. Public pages have the language in the address (`/contact`, `/sl/contact`); the other pages follow the user's
setting, the switch in the footer or the browser. Emails are in the language of the reader.
- **New text:** write it in English with `|trans` and add it to the files. A missing translation fails the tests.
- **New language:** add it to `enabled_locales` in `config/packages/framework.yaml`, then run
  `MISSING_TRANSLATIONS=missing.txt vendor/bin/codecept run Functional` to collect everything that is missing. Names of cities and
  interests are translated in the admin area.

## Project structure
| Path | What |
|------|------|
| `src/Controller` | Thin controllers with `#[Route]` attributes |
| `src/Entity`, `src/Repository` | Doctrine entities and repositories |
| `src/Account`, `src/Consent`, `src/Age` | Registration, email confirmation, password reset, blocking; consents; the 18+ rule |
| `src/Verification`, `src/Security` | Identity check by a provider; the rule "verified and 18+" (`VERIFIED_ADULT`) |
| `src/Side`, `src/City`, `src/Profile`, `src/Criteria` | Soulmate and Orbit, cities, profile, search criteria |
| `src/Availability` | The only place that decides who may be matched |
| `src/Matching` | Who fits whom, the nightly run, when a hidden match ends |
| `src/Event`, `src/Suggestion`, `src/Notification` | Events and answers; the event for a hidden match and everything timed; messages with safe hints |
| `src/Meeting`, `src/Safety`, `src/Dashboard` | Codes, confirmation and the log; reports and blocks; the first page after login |
| `src/Challenge` | Which challenge somebody gets and when, sending by hand, the first 60 |
| `src/Locale`, `src/Routing` | Which language a page has; the public pages in every language |
| `src/System` | Health check, alerts to the admin |
| `src/Dev`, `src/Controller/Dev` | Test login, demo data and fake verification; none of it exists in production |
| `src/Controller/Admin` | EasyAdmin pages |
| `templates/` | Twig templates (`base.html.twig` loads Bootstrap through `assets/app.js`) |
| `src/Migrations/` | Doctrine migrations (the only way to change the schema) |
| `deploy/` | Server facts (`SERVER.md`) and, later, nginx/fail2ban/logrotate/backup configs |

## Deployment
- Branches: `develop` = daily work, `master` = production. Releases are git tags (`vX.Y.Z`).
- Not deployed yet. Production deploy: `PRODUCTION-DEPLOY-README.md` (to be written). Server facts: `deploy/SERVER.md`.

### Go-live checklist
Required:
- [ ] Production server set up (see `deploy/SERVER.md`)
- [ ] `PRODUCTION-DEPLOY-README.md` and `deploy-to-production.sh`
- [ ] Domain, DNS, SSL
- [ ] Web server access log without query strings and without the addresses `/reset-password/…`, `/verify-email…` and `/met/…`
- [ ] In `config/services.yaml`: sender, contact and alert address, name and address of the operator, passkey domain
- [ ] Mail sending (Brevo) with SPF/DKIM/DMARC
- [ ] Real `.env.local` on the server (APP_SECRET, DATABASE_URL, MAILER_DSN …)
- [ ] Backups (database and uploads) tested with a restore
- [ ] Verita verification connected
- [ ] Slovenian texts read by a native speaker; the legal texts by a lawyer

Optional:
- [ ] Analytics with cookie consent

## More documentation
- `AGENTS.md` – code conventions (for Claude Code and other AI tools)
- `TODO.md` – technical to-dos (synced with Todoist)
- Project documents: Google Drive › Claude Workspace/SynCura
