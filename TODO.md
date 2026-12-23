# TODO

Technical to-dos. Kept in sync with Todoist: My Web Apps › New Projects (In Progress) › SynCura.

## Setup
- [x] Local database: set `DATABASE_URL` (MySQL 8.4, database `syncura`) in `.env.local`, then create the database
- [x] Set the default `DATABASE_URL` in `.env` to a MySQL 8.4 placeholder (the recipe default is not MySQL)
- [x] Messenger: `async` transport on beanstalkd (`MESSENGER_TRANSPORT_DSN`), Doctrine transport in tests
- [ ] Tests: enable the Doctrine module (rolled-back transactions) and add `AppHelper` once the first entity exists

## Accounts and security
Build with Symfony components (check edrustva and Framework-app first):
- [ ] User entity + registration and login (SecurityBundle, form login, remember me)
- [ ] Email verification and password reset (Mailer)
- [ ] Two-factor authentication (TOTP + recovery codes) and password confirmation for sensitive actions
- [ ] Passkeys (WebAuthn) sign-in
- [ ] Account settings: profile, change password, light/dark appearance, delete account (GDPR)
