# Occasions, part 16a: lists and picking guests

> **For agentic workers:** use superpowers:executing-plans. Test first, one commit at the end.

**Goal:** A family member makes a private occasion and ticks living relatives
in the two-family view.

**Architecture:** Two tables and a policy that only the maker passes. The
two-family view takes `list=<slug>`, puts a tick in place of each living
person's letter, and keeps the list in every link. Names and relations are read
live through `FamilyTree`.

**Spec:** `docs/superpowers/specs/2026-12-25-occasions-design.md`

## Constraints

- No new dependency. All text in `lang/bn/occasions.php` and `lang/en/occasions.php`.
- Everyone but the maker gets 404. Pages are `noindex` and `private, no-store`.
- Works without a script. Touch targets at least 44px.

## Files

| File | What it does |
|---|---|
| `database/migrations/2026_12_25_130000_create_occasions_tables.php` | `occasions`, `occasion_guests` |
| `app/Models/Occasion.php`, `app/Models/OccasionGuest.php`, factories | Encrypted name and notes |
| `app/Policies/OccasionPolicy.php` | `view`: maker, still family. `delete`: maker |
| `app/Support/FamilyTree.php` | `mayInvite(Person): bool` |
| `app/Support/FamilyBracket.php` | `?Occasion $list` kept in its addresses |
| `app/Http/Controllers/OccasionController.php`, `routes/web.php` | Make, change, delete, tick and untick |
| `app/Http/Controllers/FamilyTreeController.php` | `both()` reads `list` |
| `resources/views/occasions/{index,form,show}.blade.php` | The pages |
| `resources/views/components/tree/{person,tick}.blade.php`, `tree/{both,bracket-half,search,show}.blade.php` | Ticks, the bar, links |
| `resources/css/scene.css`, `resources/js/family-bracket.js` | Looks; ticking without a reload |
| `lang/*/{occasions,privacy}.php` | Text |
| `tests/Feature/OccasionTest.php` | Below |

## Steps

- [x] Write `OccasionTest`: who may open, what may be added, encryption,
      deletion with a person or an account, limits, the list kept in every
      link, a tick only for the living. See it fail.
- [x] Migration, models, factories, policy, `mayInvite`.
- [x] Controller, routes, pages, text. Tests pass.
- [x] Ticks and bar in the two-family view, then the script.
- [x] Look at 390px and 1440px in a browser, with and without the script.
- [x] All tests, `pint --dirty`, `phpstan`, `npm run build`. Commit.
