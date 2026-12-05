# The Gold Standard — Insurance Sales CRM (Phase 1)

Laravel 13 (PHP 8.3) build of the Insurance Sales CRM spec v3.0 (23 Nov 2026),
owner Bonn Jean Karlot Caro Quiroz. Policy / carrier tracking, retention,
chargeback rescue, and an owner command center.

## Phase 0 — done (2026-12-01)

- Laravel scaffold + Bootstrap 5.3 / AdminLTE 4 layout (CDN) with the Gold
  Standard theme (dark sidebar, gold accent). No paid template.
- Auth (Laravel UI, Bootstrap) + 5 roles via Spatie Permission, enforced at
  route/middleware level with query-level scoping in the dashboards:
  Owner, VP, LOA Closer, Lead Vendor, Retention Officer.
- 29 migrations (19 CRM tables from the spec + permission/default tables):
  `php artisan migrate --seed` builds the whole database from scratch.
  Verified on SQLite here; production target is MySQL 8 (see `.env.example`).
- Seeders: 5 roles + permissions, 6 test users (below), demo carrier/product,
  vendor, team.
- Calling system removed for now (Transfer Desk, Agents admin, Workstation,
  Twilio provider, OneTimeSecret, queue) — to be rebuilt per spec; the code
  is in git history.
- 6 feature tests, all passing (`php artisan test`): each role lands on its
  own dashboard, a role cannot open another role's dashboard, guests go to login.
- Live smoke-tested: login page 200, owner login works, owner dashboard 200.

## Run it

```bash
cp .env.example .env   # set DB_CONNECTION=mysql for MySQL 8, or sqlite for local dev
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Test logins (password for all: `password`):

| Role | Email |
| --- | --- |
| Owner | owner@example.test |
| VP | vp@example.test |
| LOA agent | agent1@example.test / agent2@example.test |
| Vendor | vendor@example.test |
| Retention Officer | retention@example.test |

## Honest limits

- No calling system yet. The Transfer Desk, Agents admin, Workstation,
  Twilio provider and OneTimeSecret were removed for now and are to be
  rebuilt per the spec.
- `.env` is never committed; only `.env.example` is. Database is built only
  through migrations + seeders — never manual phpMyAdmin tables.

## Next

- Rebuild the calling system per spec (M0 telephony proof + M1 Calling).
- M2 Policy + Retention, M3 Money + Owner/VP, M4 Hardening + Launch.
