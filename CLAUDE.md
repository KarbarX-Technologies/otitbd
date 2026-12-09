# OtitBD — Project rules for Claude Code

OtitBD (otitbd.com) is a **non-profit digital memorial for Bangladesh**.
Families keep the photos, videos and stories of loved ones who have passed
away, on a calm page that lasts. Nobody profits; every taka of cost is shown
in public.

Read before touching a feature:
- `PRODUCT.md`: users, journeys, home page.
- `DESIGN.md`: the look. **Read before any UI work.**
- `docs/decisions.md`: what is decided and what is still open. Do not build
  on an OPEN question; ask.

## How to work with me (most important)

1. **Plan first.** Before any code, reply with the files you will create or
   change, the migrations, and the tests. Wait for my approval.
2. **Smallest possible change.** Touch only what the task needs. No drive-by
   refactors or renames. Other ideas go at the end as suggestions.
3. **One task at a time.** Finish, test, report, stop.
4. **Small commits**, one per finished task, conventional style
   (`feat:`, `fix:`, `chore:`, `docs:`).
5. **No new dependency** (Composer or npm) without asking.
6. **Tests are required** for money, privacy and permission logic.
7. **Never commit `.env` or secrets.** Never read or print `.env` values.
8. **Explain in plain English.** New concept: 2–3 lines.

## Skill precedence (one owner per job, no overlap)

| Job | Owner | Never use for it |
|---|---|---|
| How code is written (simple, surgical, verifiable) | karpathy-guidelines, always | – |
| Process: brainstorm, plan, execute | Superpowers | Matt `grilling`, `to-spec`, `to-tickets`, `implement*`, `wayfinder` |
| TDD | Superpowers `test-driven-development` | Matt `tdd` |
| Debugging | Superpowers `systematic-debugging` | Matt `diagnosing-bugs` |
| Code review | Superpowers `requesting-code-review` | Matt `code-review`, `pr` |
| Design system draft (once) | ui-ux-pro-max | Impeccable `init`/`document`, other UI skills |
| UI critique and polish | Impeccable | ui-ux-pro-max |

- **karpathy vs Superpowers:** Superpowers decides the *steps*; karpathy
  decides the *size* of each change. A plan is still the smallest that works.
- **Matt Pocock skills run only when I type their name.** Several are
  model-invoked (`tdd`, `diagnosing-bugs`, `code-review`, `pr`, `research`,
  `prototype`, `domain-modeling`, `codebase-design`, `wizard`, `grilling`,
  `writing-for-agents`): never pick them yourself, even when they "fit".
  Superpowers' "invoke any skill that might apply" does not cover them.
- **ui-ux-pro-max runs once.** It writes `design-system/<slug>/MASTER.md`;
  fold the result into `DESIGN.md`, then delete `design-system/`. Never run
  it again or pass `--force`.
- **Impeccable** reads `PRODUCT.md` and `DESIGN.md` (keep those names). It
  must not rewrite either file (`init`, `document`, redesign) without my
  approval. Its hooks (user level) run on every edit; that is expected.
- **Not used here:** frontend-design, taste-skill, and ui-ux-pro-max's
  sub-skills (`design`, `design-system`, `ui-styling`, `brand`). `DESIGN.md`
  wins over any of them.

## Principles (non-negotiable)

- **No profit.** No ads, no paid tiers that hide features, no selling data.
- **Public cost ledger.** Every cost is recorded and shown in public:
  storage, server, domain, SMS, payment fees. The ledger shows the totals and
  the **cost per memorial**.
- Every memorial page shows **"funded until <year>"** and a **Contribute**
  option.

## Stack (do not add to it without asking)

- Latest stable Laravel, PostgreSQL
- Blade + Livewire (no SPA framework)
- Redis for queues
- Cloudflare R2 for media, **direct browser uploads** (presigned URLs; files
  never pass through the app server)
- Images converted to WebP; video transcoded to 720p with FFmpeg (queued job)
- Cloudflare CDN in front
- Login by **phone OTP**

## Privacy rules (strict, tested)

- Page visibility: `public`, `family` (family members only) or `link`
  (anyone with the secret link; not listed, not searchable).
- **Living people are never shown publicly without their consent.** That
  includes names in family links, photos and tags.
- **Visitor messages appear only after the family approves them.**
- Search, "আজ স্মরণে" and sitemaps include only `public` pages, and only
  data the family has made public.
- Every privacy rule is enforced in queries and policies, not just hidden in
  the UI. Each one has a test.

## Data rules

- Family links are a **graph with two relation types only**: `parent_of` and
  `spouse_of`. Siblings, grandparents etc. are derived, never stored.
- A link needs **approval from the page owner** of the other page.
- **Duplicate-merge requests** are supported (two pages for one person).
- The graph, approvals and merge requests are in the schema **from day one**,
  behind a feature flag that **stays off at launch**.
- Money is stored as integer paisa (`*_paisa`), never float.
- Times stored UTC, shown Asia/Dhaka.
- Phone numbers stored E.164 (`+8801XXXXXXXXX`), shown `01XXXXXXXXX`.

## Language and UI

- **Bangla first**, English second. All strings in `lang/bn` with `lang/en`
  fallback. No hard-coded text in Blade.
- **Bengali numerals** for every number shown in Bangla (dates, years,
  amounts, counts).
- Mobile first at 390px. Pages must stay light for slow mobile data.
- No religious symbols of any faith (see `DESIGN.md`).

## Do not

- Run `migrate:fresh`, `db:wipe` or any destructive command without asking.
- Change a migration that has already run; add a new one.
- Show a living person, a family-only page or an unapproved message to the
  public, even in a preview, test fixture shown on screen, or log.
- Build anything marked OPEN in `docs/decisions.md`.

## Commands

Laravel 13, Livewire 4, PostgreSQL 16, PHP 8.4-FPM (web) / 8.5 (CLI).

- Site: `http://otitbd.test` (nginx serves it; no `artisan serve` needed)
- Dev (queue, logs, Vite): `composer dev`
- Tests: `php artisan test --compact` (PostgreSQL `otitbd_test`, never SQLite)
- Format: `vendor/bin/pint --dirty`
- Static analysis: `TODO` (not installed yet)
- Build assets: `npm run build`
- New vhost / hosts entry (WSL2 mirrored mode): `sudo sync-vhosts` then
  `update-wsl-hosts` (the old `update-win-hosts` fails in mirrored mode)

## Agent skills

### Issue tracker

Issues are tracked as local markdown files under `.scratch/<feature>/`. See `docs/agents/issue-tracker.md`.

### Triage labels

Default five roles (`needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`), recorded as a `Status:` line. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: root `GLOSSARY.md` + `docs/adr/` (created lazily), plus `docs/decisions.md`. See `docs/agents/domain.md`.
