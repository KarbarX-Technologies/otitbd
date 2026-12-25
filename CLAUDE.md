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

### Session start: `go` / `continue`

1. Read `.scratch/roadmap.md` and `docs/decisions.md`; check `git log` and
   the code that the next task touches (docs can be stale).
2. Take the first task marked `ready-for-agent`. Never one marked
   `needs-info` or `needs-triage`.
3. Reply with the plan (rule 1) and wait for approval.
4. Build, test, commit, then update `.scratch/roadmap.md` (status, next
   task) in the same commit. Stop.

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
- **Laravel Boost skills** (block at the end of this file) give framework
  facts only; they never change the workflow above.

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
- Login by **phone or email + password**; an SMS code only confirms a new
  phone or resets a forgotten password (each SMS costs money)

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
- All tests: `composer test` (4 at once, about 1.5 minutes; a second session waits its turn).
  Some tests: `XDEBUG_MODE=off php artisan test --compact <files>`. PostgreSQL
  `otitbd_test`, never SQLite
- Format: `vendor/bin/pint --dirty`
- Static analysis: `vendor/bin/phpstan analyse` (Larastan level 6, 0 errors)
- While working: only the tests of the changed area. Before "done": those tests,
  `pint --dirty` and `phpstan` must all pass
- Before each push (it deploys to the live site): `composer test` once, on the exact
  commit being pushed. Only text or docs changed: just the related test, if there is one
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

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== livewire/core rules ===

# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it. Validate and authorize in actions as you would in HTTP requests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
