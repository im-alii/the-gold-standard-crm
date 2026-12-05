# The Gold Standard — Insurance Sales CRM (Phase 1)

Laravel 13 (PHP 8.3) build of the Insurance Sales CRM spec v3.0 (23 Nov 2026),
owner Bonn Jean Karlot Caro Quiroz. Live warm transfers from lead vendors to
licensed agents through one shared DID with per-agent back-to-back queues,
policy / carrier tracking, retention, chargeback rescue, and an owner command
center.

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
  vendor, team, 2 agents licensed in TX.

## M0 telephony (spec section 3) — built, awaiting the live Twilio proof

- One Twilio conference per prospect call. The server adds every leg with
  the Participants API: vendor (browser softphone, callback to their mobile,
  or their own dialer handing in on the shared DID with a 6-digit code),
  prospect (dialled from the shared DID) and the chosen agent (browser
  softphone or phone). The vendor can leave after the warm intro; the client
  and agent stay connected.
- Screens: Vendor Transfer Desk, Closer Workstation (softphone, incoming
  pop-up, Next Call Queued), Owner Live Call Board, Agents admin (licensed
  states, ring endpoint), Settings tabs (Telephony + Auto-configure, Call
  Routing & Queue, Transfer Script, OneTimeSecret).
- Engine (`app/Services/Telephony/TransferService.php`): server-side
  eligibility (licensed state, active seat, live presence), atomic
  reservation, idempotent request ids, per-agent FIFO queue with announced
  hold, ring timeout, max wait, owner overflow rule, full event timeline.
- OneTimeSecret: one fresh secret per transfer, redeemed once by the
  receiving agent inside the CRM; the share id is stored encrypted.
- Demo mode (`TELEPHONY_PROVIDER=null`) clicks through the whole flow with no
  Twilio account. Live mode: Settings > Telephony (SID, Auth Token, DID),
  `TELEPHONY_WEBHOOK_BASE_URL` = public https URL (ngrok locally), then
  "Auto-configure Twilio". Keep `php artisan schedule:work` running.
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

- The M0 proof needs real calls on the company Twilio account; the automated
  tests fake Twilio, so live calls still have to be demonstrated.
- `.env` is never committed; only `.env.example` is. Database is built only
  through migrations + seeders — never manual phpMyAdmin tables.

## Next

- Live M0 demo with the company Twilio account (P0-01..05, P0-16..19).
- M2 Policy + Retention, M3 Money + Owner/VP, M4 Hardening + Launch.
