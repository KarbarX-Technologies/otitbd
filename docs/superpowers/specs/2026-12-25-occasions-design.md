# Occasions and guest lists: design

Date: 2026-12-25. Status: approved by the owner. All three parts built.

## Goal

A family member makes a private guest list for an occasion (বোনের বিয়ে) by
walking through the family tree, prints it with phone numbers, and can later
see who was invited to what, with their own notes.

Only people in the tree can be on a list. Friends and neighbours are written
by hand on blank rows of the printout.

## Who may do what

- An occasion belongs to the person who made it. Nobody else can open it: not
  the page's owner, not other members, not an admin. To them it is "not found".
- It is made in one page's tree, and only by the family of that page.
- It can be opened only while its maker is still family of that page. After
  that, they can only delete it.
- A guest must be living, visible to the maker in that tree, and someone
  whose entry the maker may open (`PersonPolicy::view`). The server checks
  this on every add, not only the screen.
- Everything is behind `FamilyTreeOn` and sign-in. Pages are `noindex` and
  `private, no-store`.

## Data

`occasions`: `id`, `slug` (ulid, unique), `user_id` (cascade), `memorial_id`
(cascade), `name` (encrypted), `held_on` (date, optional), `note` (encrypted,
optional), timestamps.

`occasion_guests`: `id`, `occasion_id` (cascade), `person_id` (cascade),
`note` (encrypted, optional), `came` (boolean, default false), timestamps.
Unique on `occasion_id` + `person_id`.

- No phone number, name or relation is copied. All three are read live from
  `FamilyTree`, so its rules always apply. A number comes only from
  `FamilyTree::phoneOf()`.
- Someone removed from the tree leaves every list. Someone the maker can no
  longer see is not shown or counted.
- Someone who passes away after being added stays in the list, marked প্রয়াত,
  and is never printed.
- Deleting an account deletes its occasions.

## Screens

1. **My occasions** (`/my/occasions`): newest first, with date and number of
   guests, and a way to make a new one. Reached from the tree page. Someone in
   more than one family chooses which tree.
2. **One occasion**: name, date, note, and the guests grouped by side. For
   each guest: a note, "এসেছিলেন" and remove. Buttons: add from the tree,
   print, edit, delete (with a confirmation).
3. **Picking in the tree**: the two-family view (`/m/<page>/family/both`)
   opened with `list=<slug>`, starting from the maker when they are in the
   tree. Tapping someone puts them in the middle with
   their relatives around them, so tapping মা leads to her side and one's wife
   to hers. A bar shows the occasion's name, the number of guests and "done".
   Each living person has a tick beside the name, on a phone, on a computer and
   in search results. Every link in this view keeps the list. Ticks are plain
   forms that work without a script; the script only avoids a reload. The
   whole tree has no ticks for now.
4. **Print**: opens ready to print, like the QR card. Occasion and date, then
   a table for each side: box, name, relation, phone. A person without a
   number gets a blank line, and ten blank rows follow for others. Guest notes
   are left out unless "print my notes" is ticked.
5. **Looking back**: the panel about a person in the whole tree, and the
   chosen person in the two-family view, list the occasions
   the viewer has invited them to, newest first, with the date, the viewer's
   note and whether they came. It is shown in any tree where the viewer sees
   that person. A list of a family the viewer has left, and the list being
   filled at the moment, are not shown there.

Taking a guest with a note or "এসেছিলেন" off a list asks first.

## Sides

The first step from the maker to the guest decides the side: father or an
unknown parent, mother, husband or wife, and everyone else (children,
brothers, sisters and their families) as one's own. An unknown parent is
headed "বাবা বা মায়ের দিক". `Kinship::side()` gives this from the path it has
already worked out; nothing is stored.

When the maker has not marked "এটি আমি" in the tree, the sides are not known:
the list is one group, and the page suggests marking it.

## Limits

- 50 occasions a person; a list holds at most the people in the tree.
- Name 120 characters, notes 500.

## Tests

- **Access:** a guest, another member, the page's owner and an admin all get
  "not found" for every occasion address; someone who left the family can only
  delete.
- **Adding:** refused for someone who has passed away, someone hidden, someone
  from another family and an unknown person; adding twice keeps one row.
- **Phones:** a number shows only when `phoneOf()` gives it, never for a child
  or for a joined page the maker is not a member of; a removed number is gone
  from the next print.
- **Print:** no one who has passed away; notes only when asked for; Bengali
  numerals.
- **Looking back:** the panel shows the viewer's own occasions and notes, and
  never another member's.
- **Storage:** names and notes are not readable in the database; deleting a
  person or an account deletes the rows.
- **Sides:** father's, mother's, spouse's, own, and not marked "এটি আমি".

## Order of work

1. Occasions, picking in the tree, privacy page text.
2. Print, with `Kinship::side()`.
3. Guest notes, "এসেছিলেন" and looking back in the panel.

## Not now

Adding a whole branch at once, heads per household (সপরিবারে), sharing a list
with a spouse, guests typed by hand, SMS invitations, gifts.
