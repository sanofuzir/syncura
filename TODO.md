# TODO

Technical to-dos. Kept in sync with Todoist: My Web Apps › New Projects (In Progress) › SynCura.

## Setup
- [x] Local database: set `DATABASE_URL` (MySQL 8.4, database `syncura`) in `.env.local`, then create the database
- [x] Set the default `DATABASE_URL` in `.env` to a MySQL 8.4 placeholder (the recipe default is not MySQL)
- [x] Messenger: `async` transport on beanstalkd (`MESSENGER_TRANSPORT_DSN`), Doctrine transport in tests
- [x] Tests: enable the Doctrine module (rolled-back transactions) and add `AppHelper` once the first entity exists
- [x] Base layout, navigation and error pages

## Accounts and security
Build with Symfony components (check edrustva and Framework-app first):
- [x] User entity + registration and login (SecurityBundle, form login, remember me)
- [x] Email verification and password reset (Mailer)
- [x] Two-factor authentication (TOTP + recovery codes) and password confirmation for sensitive actions
- [x] Passkeys (WebAuthn) sign-in
- [x] Account settings: profile, change password, light/dark appearance, delete account (GDPR)
- [x] 18+ check at registration
- [x] Consent records and legal pages (draft texts: a lawyer has to check them before launch)
- [x] Admin area with EasyAdmin
- [x] Local test login (dev only) and small wording fixes
- [x] Security headers, clean logs and rate limits
- [x] Data retention and automatic clean-up
- [x] Public pages: home, how it works, contact
- [x] Translations: Slovenian first
- [x] Health check and error alerts
- [x] Code style, static analysis and tests on GitHub

## Who you are
- [x] Verification status and verified-only access (fake provider until Verita is connected)
- [x] Soulmate and Orbit as two sides of one account
- [x] Cities and launch cities
- [x] User profile
- [x] Search criteria in tiers
- [x] "Available for match" switch
- [x] Demo data command for local testing

## Matching and events
- [x] Shorter "Nice to have" form: rows appear when they are needed
- [x] Mutual matching rules and score
- [x] Hidden matches and scheduled matching run
- [x] Events and venues
- [x] Event suggestion for a hidden match
- [x] Event notifications with hints
- [x] Event answers: going or not going
- [x] Match confirmation and attempt log
- [x] Report and block
- [x] User dashboard
- [x] Admin: a click on a row opens Show
- [x] Admin: link from a match to its suggestions
- [x] Tell the person who is going when their match isn’t
- [x] Full journey, privacy and accessibility check
- [x] Small fixes from the browser test of steps 25a to 36

## Challenges feature
- [x] Challenge list in admin
- [x] First set of challenges in English and Slovenian
- [x] SynCura suggests challenges by itself
- [x] Admin sends a challenge by hand
- [x] Small fixes to the challenges

The steps after this are in Todoist (card "SynCura build order – read first").
