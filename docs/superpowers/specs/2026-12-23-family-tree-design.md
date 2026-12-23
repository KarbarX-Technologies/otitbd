# Family tree: core and tree view

Date: 2026-12-23. Status: waiting for the owner's review.

Look: `design/family-tree/` (pictures) and the canvas at
https://claude.ai/artifact/172JGjLzdQt8jCPSFxwyHQ. All people in it are
invented.

## Goal

A family can build its tree from a memorial page: add relatives, living or
passed away, with as little as a name, and look at the tree calmly on a
phone. Strangers see only what the family chose to show, and never a living
person without consent.

## Scope

The whole feature has five pieces. This spec covers the first two.

1. **Core:** people, links, privacy rules, adding relatives by hand
2. **Tree view:** close family (phone first), whole tree, Bangla relation names
3. Later: asking to link with a page another family looks after
4. Later: family members who can see and edit, beyond the owner
5. Later: merging two entries for one person

Until piece 4, "the family" means the one person who looks after the page,
as it does everywhere else on the site today.

Not in this spec: photos for people without a page, adoption or step
relations, divorce, GEDCOM import, printing the tree, any SMS or email.

## Decisions

Decided by the owner on 2026-12-23:

- Anyone can be in the tree. A memorial page is optional. This changes the
  earlier wording: links join **people**, not pages.
- The mockup's look is approved.
- Every page of this feature uses the scene. Admin pages and the printed QR
  card stay without it, as decided earlier the same day.

Proposed here, for the owner to confirm with this spec:

- **A.** A relative who has passed away and has no page is hidden from the
  public until the family turns on "show to everyone" for that person.
- **B.** Two sets of relation words, chosen by the family by example, never
  by naming a religion (see Relation names).
- **C.** An account can hold at most 500 people.

## Data

Two relation types only, `parent_of` and `spouse_of`. Everything else
(siblings, uncles, grandparents) is worked out, never stored.

### `people`

| Column | Notes |
|---|---|
| `id`, `slug` | `slug` is a random ULID used in addresses |
| `owner_id` | Account that looks after the entry. Null when nobody does |
| `memorial_id` | Null or one memorial; unique |
| `user_id` | Null or the account this person *is* ("this is me"); unique |
| `name_bn`, `name_en` | `name_bn` required; `name_en` optional |
| `gender` | `male`, `female` or null (not known) |
| `is_living` | Required; no default, so it is never guessed |
| `birth_year`, `birth_about`, `death_year`, `death_about` | Year only, with an "about" mark |
| `show_publicly` | Default false. Has no effect on a living person |

- When a person has a memorial, the name, dates, living state and portrait
  come from the memorial. The person's own columns are not shown.
- When a memorial is deleted, its name, years and living state are copied to
  the person first, so the tree keeps no hole.
- `memorials` does not change.

### `family_links`

| Column | Notes |
|---|---|
| `type` | `parent_of` or `spouse_of` |
| `from_person_id`, `to_person_id` | `parent_of`: from parent to child. `spouse_of`: the smaller id first |
| `requested_by`, `approved_at` | A link counts only when `approved_at` is set |

Unique on type and both people. Deleting a person deletes their links.

In this spec a link can be made only between two people with the same owner, so
it is approved when it is made. If one of them later gets another owner, the
link stays; either owner may remove it. Piece 3 adds asking.

### `person_merge_requests`

`person_id`, `duplicate_id`, `requested_by`, `status`, `decided_by`,
`decided_at`. The table is made now because the schema must hold it from day
one (`CLAUDE.md`). Nothing uses it until piece 5.

### Rules for links

Checked in one action, `LinkPeople`, inside a transaction that locks the
owner's account row, so two taps at once cannot break a rule:

- nobody is linked to themselves
- a person has at most two parents
- nobody becomes their own ancestor
- a parent and child cannot also be spouses
- more than one spouse is allowed
- a parent born after their child, by years that are both exact, is refused;
  with an "about" year it is allowed

## Who can see and do what

Enforced in `PersonPolicy` and in query scopes, not only in the views.

| Who | Sees | Can do |
|---|---|---|
| The entry's owner | Everyone they look after | Add, edit, link, remove |
| Anyone who may open the memorial page | The public view below | Nothing |
| Admin, not the owner | The same as any visitor | Nothing |

### The public view

A person is in it only if one of these is true:

- they have a memorial that is publicly listed today
  (`Memorial::publiclyListed()`, so a living person only with consent)
- they have no memorial, have passed away, and `show_publicly` is on

The person whose page is open is always included, for a visitor allowed to
open that page.

Rules that stop a leak:

- The walk through the tree goes only from one visible person to another. If
  someone hidden stands between two people, the visitor sees no connection.
- No count, gap or "hidden" note says that somebody is missing.
- A family-only or link-only page of a relative is not shown, not even as a
  name.
- The living, hidden people and their number never appear in the HTML,
  Livewire state, page titles, sitemaps or logs.
- Name-only people are not in search, "আজ স্মরণে" or the sitemap.
- A person's own page address (`/my/family/...`) answers 404 to everyone but
  the owner.
- The public view is `noindex` in this spec.

### When things change hands

- **Page gets a new owner** (an admin gives it to a relative, or an heir's
  death report is approved): the person entry follows the page. Links stay.
  Each owner sees the people they look after; the other side follows the
  public rules until piece 4.
- **Account deleted:** people without a page are deleted with it, because
  they may be living and nobody is left to answer for them. People with a
  page stay, with no owner, like the page. `DeleteUser` does this.
- **Page without an owner** (বরেণ্য, or one an admin is preparing): no tree
  can be started from it.
- **A living relative dies:** the owner marks the entry as passed away. A
  living person's own page still goes only through the death report.

## Relation names

`App\Support\Kinship` takes two people and the links, finds the shortest path
and returns a key such as `father.brother`. The words are in
`lang/bn/kinship.php` and `lang/en/kinship.php`.

- The owner sees names from their own side, if they marked an entry as
  "this is me". Otherwise, and for every visitor, names are from the side of
  the person in the middle.
- Bangla words cover parents, grandparents, great-grandparents, children,
  grandchildren, siblings, spouses, uncles and aunts on both sides, nieces,
  nephews, first cousins and parents-, sons- and daughters-in-law.
- One step beyond that is put together: দাদার বোন, দাদার ভাই.
- Anything further says আত্মীয়. It never guesses.
- When gender is not known, a neutral word is used: সন্তান, ভাই বা বোন,
  স্বামী বা স্ত্রী, বাবা বা মা.

Two word sets, asked once, by example, when the first relative is added, and
changeable later on the tree page. Kept on the account (`users.kin_words`):

- দাদা, নানা, চাচা, ফুফু, খালা
- ঠাকুরদা, দাদু, কাকা, পিসি, মাসি

The question is "আপনাদের পরিবারে কী বলে ডাকেন?". No religion is named or
stored. A visitor sees the words of the page owner's choice.

## Screens

Shared marks. Shape carries the meaning, not colour alone:

| Mark | Meaning |
|---|---|
| Arch with wreath | Has a memorial page |
| Leaf with first letter | Passed away, name only |
| Circle with first letter | Living; only the family sees them |
| Pair of leaves on a line | Spouses |
| Dark name plate | The person in the middle |
| Outlined plate with "আপনি" | You |

Each person is one link whose screen-reader text gives name, relation, years
and state. Lines are decoration for screen readers; the same relations are
available as a nested list.

1. **Close family**, `/m/{memorial}/family`, and `?person={slug}` for another
   person in the middle. The default view below 1024px. Parents, the person,
   spouses, children, and siblings as a list. Tapping someone puts them in
   the middle; "পাতা খুলুন" on the middle person opens their page, or the
   person screen when they have none. Works without JavaScript, as links.
   With several spouses, each spouse is a row with their own children.
   More than three children wrap into rows; siblings are always a list.
2. **Whole tree**, `/m/{memorial}/family/tree`. The default from 1024px, one
   tap away on a phone. A tree wider than the screen scrolls sideways in its
   own box, with the middle person in view at the start.
3. **Add a relative.** Offers only what is possible: no "বাবা" when a father
   is known. Father, mother, son, daughter, brother and sister set the
   gender. Name and living or passed away are required; years are not. For a
   child, asks who the other parent is, from the known spouses or "জানা
   নেই". A brother or sister gets the same known parents; with no parent
   known, the form asks for a parent first.
4. **Person without a page.** Make a memorial page (passed away only, opens
   the existing form with name and years filled in), add a relative, correct
   the name or years, connect a page the owner already has, "এটি আমি", "show
   to everyone" (passed away only), remove.
5. **First time.** The person alone, with dashed places for father, mother,
   spouse and child.

The memorial page gets a "পরিবার" section with a link to the tree. The owner
always sees it; a visitor only when at least one relative is visible.

Removing a person asks first and says what is lost: "তাঁর সাথে ৩ জনের সম্পর্ক
মুছে যাবে।" Those people stay. Removing a person with a page takes them out
of the tree and leaves the page alone.

### Whole-tree layout

Families are not always neat trees: cousins marry, and a spouse has parents
too. To keep the picture readable:

- It starts from the oldest known ancestor above the middle person, going up
  by the father where known, else the mother, and shows that ancestor's
  descendants with their spouses.
- A spouse's own parents are not drawn. The spouse carries a small "তাঁর
  পরিবার" link that puts them in the middle.
- Nobody is drawn twice. When both of a couple descend from the same
  ancestor, they are drawn on one branch, and the other shows a small card
  that points there.

`App\Support\TreeLayout` works out positions on the server and returns plain
numbers. The view draws the curved branches as SVG. No JavaScript library and
no new dependency.

### Look and motion

- Scene moods: `calm` for the two tree views, `still` for forms.
- Tokens, arch, wreath and buttons come from `resources/css/scene.css` and
  the existing components. New: leaf badge, living circle, name plate, branch.
- Contrast at least 4.5:1 in dawn, day, dusk and night. Touch targets at
  least 44px. Focus outline visible on every person.
- Portraits lazy-load as the small WebP. No wreath canvas on small arches
  when a screen has more than 12, to stay light on slow phones.
- Only the existing scene moves. Lines and people are still.

### Messages

| When | Bangla |
|---|---|
| Name missing | নামটি লিখুন। |
| Living or not is not chosen | তিনি জীবিত না প্রয়াত, বেছে নিন। |
| Already two parents | বাবা ও মা দুজনেই গাছে আছেন। |
| Parent younger than child | বাবা বা মায়ের জন্মের বছর সন্তানের পরে হতে পারে না। |
| Would be their own ancestor | এভাবে যোগ করলে সম্পর্ক মেলে না। আবার দেখে নিন। |
| 500 people reached | একটি হিসাবে ৫০০ জন পর্যন্ত রাখা যায়। |

What was typed stays in the form after an error.

## Switch

`config/features.php`, `family_tree`, from `FEATURE_FAMILY_TREE`, default
false. While it is off, every route here answers 404 and the memorial page
shows no family section. It is turned on for the live site only when the
owner says so.

## Privacy page

`lang/*/privacy.php` gets a line before the switch goes on: what we keep about
relatives, that the living are seen only by the person who added them, and
that a person can ask us to remove their name.

## Tests

Pest feature tests on PostgreSQL, written first.

- **Privacy:** a living person without consent, a hidden name-only person, a
  relative's family-only page and a link-only page never appear in the
  public response, in either view, in HTML or Livewire state; no connection
  is shown through a hidden person; a relative vanishes from the public view
  when their page stops being public or the বরেণ্য switch goes off; other
  accounts and admins cannot open, edit or remove an entry.
- **Links:** each rule above, two spouses, two requests at once.
- **Hand-over:** new page owner, deleted account, deleted memorial, approved
  death report.
- **Relation names:** every listed relation in both word sets, unknown
  gender, a distant relative.
- **Layout:** no overlap, cousin marriage, two spouses, a single person, 500
  people in under 20 queries.
- **Switch off:** every route is 404 and the memorial page is unchanged.

## Build order

One commit each, each with its tests:

1. Tables, models, factories, switch
2. `LinkPeople` and its rules
3. Who sees what: policy, public view, hand-over, account deletion
4. Relation names
5. Close family, first time, and the memorial page's section
6. Add a relative; person screen
7. Whole tree
8. Privacy page text, and a check of all four themes at 390px and 1440px
