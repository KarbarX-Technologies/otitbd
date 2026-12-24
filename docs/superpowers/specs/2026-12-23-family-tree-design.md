# Family tree: core and tree view

Date: 2026-12-23. Status: approved; plan written on 2026-12-24
(`docs/superpowers/plans/2026-12-24-family-tree.md`), not built yet.

Look: `design/family-tree/` (pictures) and the canvas at
https://claude.ai/artifact/172JGjLzdQt8jCPSFxwyHQ. All people in it are
invented.

## Goal

A family can build its tree from a memorial page: add relatives, living or
passed away, with as little as a name, and look at the tree calmly on a
phone. Strangers see only what the family chose to show, and never a living
person without consent.

## Scope

Built after `2026-12-23-family-members-design.md`, which lets relatives join a
page. "The family" of a page below means its owner and its active members.

This spec covers people, links, privacy rules, adding relatives, the tree view
and the relation names. Two later specs build on it:

- **Finding and merging repeats:** suggesting a page that may already exist,
  linking with a page another family looks after, merging two entries
- **"Are we related?"** between a visitor and a page, or two people who agree

Not in this spec: photos for people without a page, adoption or step
relations, divorce, GEDCOM import, printing the tree, any SMS or email.

## Decisions

Decided by the owner on 2026-12-23:

- Anyone can be in the tree. A memorial page is optional. This changes the
  earlier wording: links join **people**, not pages.
- The mockup's look is approved.
- Every page of this feature uses the scene. Admin pages and the printed QR
  card stay without it, as decided earlier the same day.

- **A.** A relative who has passed away and has only a name is always shown to
  anyone who may open the page, because they are part of the family. There is
  no switch for it. A living person stays hidden, and so does a relative whose
  own page is family-only or link-only.
- **B.** Two sets of relation words, chosen by the family by example, never
  by naming a religion (see Relation names).
- **C.** A page can hold at most 500 people.

## Data

Two relation types only, `parent_of` and `spouse_of`. Everything else
(siblings, uncles, grandparents) is worked out, never stored.

### `people`

| Column | Notes |
|---|---|
| `id`, `slug` | `slug` is a random ULID used in addresses |
| `home_memorial_id` | The page this person was added from. Its family looks after the entry |
| `added_by` | The account that added them; null once that account is gone |
| `memorial_id` | Null or one memorial; unique |
| `user_id` | Null or the account this person *is*; once in each page's tree, so a cousin may be in his father's side and his mother's. Set only by that person, by "এটি আমি" or by accepting an invitation |
| `name_bn`, `name_en` | `name_bn` required; `name_en` optional |
| `gender` | `male`, `female` or null (not known) |
| `is_living` | Required; no default, so it is never guessed |
| `birth_year`, `birth_about`, `death_year`, `death_about` | Year only, with an "about" mark |

- When a person has a memorial the viewer may open, the name, dates, living
  state and portrait come from the memorial. A viewer from the home page's
  family who may not open it sees the entry's own name and years, without a
  link.
- When a memorial is deleted, the people added from it are deleted too, unless
  they have a page of their own, which then becomes their home page. A family
  asking us to remove a page means the names on it as well. The confirmation says how many.
- `memorials` does not change. `memorial_invites` gets a `person_id`, so an
  invitation can say "you are this person". `memorial_members` gets
  `asked_side_at`: when the question about the mother's side was asked.

### `family_links`

| Column | Notes |
|---|---|
| `type` | `parent_of` or `spouse_of` |
| `from_person_id`, `to_person_id` | `parent_of`: from parent to child. `spouse_of`: the smaller id first |
| `requested_by`, `approved_at` | A link counts only when `approved_at` is set |

Unique on type and both people. Deleting a person deletes their links.

In this spec a link joins two people with the same home page, or two pages with
the same owner, so it is approved when it is made. If one of the pages later
gets another owner, the link stays; either owner may remove it. Asking another
page's owner comes with the next spec.

### `person_merge_requests`

`person_id`, `duplicate_id`, `requested_by`, `status`, `decided_by`,
`decided_at`. The table is made now because the schema must hold it from day
one (`CLAUDE.md`). Nothing uses it until the next spec.

### Rules for links

Checked in one action, `LinkPeople`, inside a transaction that locks the
home page's row, so two taps at once cannot break a rule:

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
| Owner of the home page | Everyone added from it | Add, edit, link, remove anyone |
| Member of the home page | Everyone added from it | Add relatives; edit and remove those they added |
| The person themselves | Their own entry | Correct their name; say "এটি আমি নই"; take themselves out |
| Anyone else who may open the page | The public view below | Nothing |
| Admin, not in the family | The same as any visitor | Nothing |

Only the page's owner may mark someone who has an account as passed away,
because that makes the name public. The owner of either page may part two
joined pages.

A living person can start a tree from their own page; while they live only
they see it.

A living person is therefore seen only by the family of the page they were
added from. Someone who belongs to two pages, say their father's side and
their mother's side, sees both joined together; their cousins on each side see
only their own.

### The public view

A person is in it only if one of these is true:

- they have a memorial that is publicly listed today
  (`Memorial::publiclyListed()`, so a living person only with consent)
- they have no memorial, have passed away, and were added from a page this
  viewer may open

The person whose page is open is always included, for a visitor allowed to
open that page.

Rules that stop a leak:

- The walk through the tree goes only from one visible person to another. If
  someone hidden stands between two people, the visitor sees no connection.
- No count, gap or "hidden" note says that somebody is missing.
- A family-only or link-only page of a relative is not shown, not even as a
  name.
- Hidden people and their number never appear in the HTML, Livewire state,
  page titles, sitemaps or logs.
- A name is public as soon as somebody in the family marks the person as
  passed away. So the form never picks living or passed away by itself, and
  says who will see the name before it is saved (see Messages). The owner can
  correct or remove an entry a member added.
- Name-only people are not in search, "আজ স্মরণে" or the sitemap.
- A person's own page address (`/my/family/...`) answers 404 to everyone
  outside the home page's family.
- The public view is `noindex` in this spec.

### When things change hands

- **Page gets a new owner:** the people added from it stay with the page. The
  new owner looks after them. Nothing else changes.
- **Account deleted:** the people they added stay with the page, whose family
  looks after them. Their own entry stays as a name, no longer tied to an
  account.
- **Page without an owner** (বরেণ্য, or one an admin is preparing): no tree
  can be started from it.
- **A living relative dies:** the family marks the entry as passed away, and
  the name is then in the public view. The same notice is shown first. A
  living person's own page still goes only through the death report.

## Relation names

`App\Support\Kinship` takes two people and the links, finds the shortest path
and returns a key such as `father.brother`. The words are in
`lang/bn/kinship.php` and `lang/en/kinship.php`.

- A family member sees names from their own side, once an entry is marked as
  them. Otherwise, and for every visitor, names are from the side of
  the person in the middle.
- Bangla words cover parents, grandparents, great-grandparents, children,
  grandchildren, siblings, spouses, uncles and aunts on both sides, nieces,
  nephews, first cousins and parents-, sons- and daughters-in-law.
- One step beyond that is put together: দাদার বোন, দাদার ভাই.
- Anything further says আত্মীয়. It never guesses.
- Elder and younger are told apart only when both birth years are known and
  neither is "about": জেঠা or কাকা, ভাবি, দুলাভাই. When not, a plain word:
  বাবার ভাই, ভাইয়ের স্ত্রী, বোনের স্বামী.
- When gender is not known, a neutral word is used: সন্তান, ভাই বা বোন,
  স্বামী বা স্ত্রী, বাবা বা মা.

Two word sets, asked once, by example, the first time someone opens the tree,
and changeable later on the tree page. Kept on the account (`users.kin_words`):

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
   নেই". A second parent has a ticked box, "they were
   married". A brother or sister gets the same known parents; with no parent
   known, the form asks for a parent first.
4. **Person without a page.** Make a memorial page (passed away only, opens
   the existing form with name and years filled in), add a relative, correct
   the name or years, connect a page they already own, "এটি আমি", remove.
   For a living person, "WhatsApp-এ ডাকুন" sends an invitation to join as that
   person.
5. **First time.** The person alone, with dashed places for father, mother,
   spouse and child. A member who has just joined from an invitation gets one
   gentle question about the side only they know: "আপনার নানাবাড়ির কথা যোগ
   করবেন?" It is asked once.

The memorial page gets a "পরিবার" section with a link to the tree. The family
always sees it; a visitor only when at least one relative is visible.

Removing a person asks first and says what is lost: "তাঁর সাথে ৩ জনের সম্পর্ক
মুছে যাবে।" Those people stay. When others are joined to the tree only through
them, the name and details go and a place without a name ("নাম নেই") stays, so
nobody is lost. Removing a person with a page takes them out of the tree and
leaves the page alone, with whatever that page's family added.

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
| "জীবিত" is chosen | জীবিত মানুষের নাম শুধু আপনার পরিবার দেখবে। তাঁর সম্মতি ছাড়া বাইরের কেউ দেখবে না। |
| "প্রয়াত" is chosen | এই পাতা যাঁরা খুলতে পারেন, সবাই তাঁর নাম দেখবেন। |
| Name missing | নামটি লিখুন। |
| Living or not is not chosen | তিনি জীবিত না প্রয়াত, বেছে নিন। |
| Already two parents | বাবা ও মা দুজনেই গাছে আছেন। |
| Parent younger than child | বাবা বা মায়ের জন্মের বছর সন্তানের পরে হতে পারে না। |
| Would be their own ancestor | এভাবে যোগ করলে সম্পর্ক মেলে না। আবার দেখে নিন। |
| 500 people reached | একটি পাতায় ৫০০ জন পর্যন্ত রাখা যায়। |

What was typed stays in the form after an error.

## Switch

`config/features.php`, `family_tree`, from `FEATURE_FAMILY_TREE`, default
false. While it is off, every route here answers 404 and the memorial page
shows no family section. It is turned on for the live site only when the
owner says so.

## Privacy page

`lang/*/privacy.php` gets a line before the switch goes on: what we keep about
relatives, that the living are seen only by the family of the page they were
added from, and that a person can take their own name out or ask us to.

The tree page says once, in small text, that it is a family's memory and not
a legal document: "এটি পরিবারের স্মৃতি থেকে লেখা, কোনো আইনি দলিল নয়।" Trees can be
pulled into inheritance disputes, and ours is not checked by anyone.

## Tests

Pest feature tests on PostgreSQL, written first.

- **Privacy:** a living person without consent, a relative's family-only page
  and a link-only page never appear in the public response, in either view, in
  HTML or Livewire state; no connection is shown through a hidden person; a
  relative vanishes from the public view when their page stops being public or
  the বরেণ্য switch goes off; a name-only person is shown once marked as passed
  away, and gone again if marked as living; people outside the family, and
  admins, cannot open, edit or remove an entry; a member of two pages does not
  carry one side's living people to the other.
- **Links:** each rule above, two spouses, two requests at once.
- **Hand-over:** new page owner, deleted account, deleted memorial, approved
  death report, a member who leaves.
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
