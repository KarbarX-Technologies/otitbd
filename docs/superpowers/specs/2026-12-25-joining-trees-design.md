# Joining two families' trees

Status: both parts are built (2026-12-25). The owner said yes to both questions
at the end.

## Why

The goal is to find a relative: type a name or a number and see how you are
related. An answer exists only when the two trees meet. This spec makes them
meet. The next two, finding by name and finding by phone, are not in it.

## Part A: two people already in the tree marry

Today a wife or husband can only be a new name, or the person of another page.
When two cousins marry, both are already in the tree.

- The add form gets one more line when স্ত্রী or স্বামী is chosen: "তিনি কি এই
  গাছেই আছেন?". It opens a list of the people it can be.
- On the list: people of this page, or of a page with the same owner. Not on
  it: the person, everyone straight up or down from them, their brothers and
  sisters, someone they are already married to, and someone known to be of the
  wrong gender for the word.
- The rules in `LinkPeople` stay as they are. The drawings already show such a
  couple once, with a pointer in the second place.

No migration.

## Part B: the same person in two families' trees

Two trees always meet in one person who is in both: a great-grandfather whom
both families wrote down, or a wife who is a name in her husband's tree and the
person of her own page. So there is one act: "এঁরা একই মানুষ".

### How it goes

1. The owner of page A opens a person and taps "অন্য পরিবারের গাছের সাথে জুড়ুন".
   They get a link to send themselves, on WhatsApp for example. It works once,
   for 14 days, like an invitation to join.
2. The owner of page B opens it, signs in, chooses which of their pages it is
   about, and picks the same person in their own tree. People with the same name
   or years come first in the list.
3. If both entries have a father, a mother, or a husband or wife, B is asked
   for each whether they are the same person too.
4. The owner of A sees B's entry beside their own, with those answers, and says
   yes or no. Only a yes joins the trees.

Only owners ask and answer, since it concerns the whole page. Nobody is found
or suggested by the app here: a link reaches only someone the sender knows.

### Nothing is moved or deleted

Both entries stay, each with its own family, name, years and phone number. The
tree draws them as one. So either owner can part the trees at any time, not
only for 30 days, and both are exactly as they were.

- The viewer's own family's entry is the one shown.
- Two memorial pages for one person both stay. Combining photos and stories is
  not part of this.
- Removing an entry, or deleting its page, ends the join.

### Who sees whom afterwards

| Person in the other family | What my family sees |
|---|---|
| Passed away, only a name in the tree | Name and years |
| Passed away, with a page of their own | As that page allows, as today |
| Living | Nothing, as today |
| Phone numbers | Never |

- This is for the owner and joined members only. Visitors see what they see now.
- It passes on: when A is joined to B, and B to C, A sees the names of C's
  people who passed away. Each owner is told this before saying yes. It reaches
  as many pages as the tree follows today (five rounds).
- Joining gives no right to add, change or remove anything in the other family.
- As now, the drawing goes only from one visible person to the next. People
  beyond a living person who is hidden are not drawn. "একজন আত্মীয়" without a
  name comes with the next spec.

### When the person is living

A link must not tell a stranger the name of someone living. So:

- the link says only whose family sent it, and that it is about someone living;
- it can be answered only by that person, choosing their own entry ("এটি আমি")
  in a page they own;
- their yes is their consent for the sender's family.

### Rules, checked in one action with both pages locked

- The two entries belong to pages with different owners. With one owner the
  pages can already be joined.
- One living and one passed away, or a man and a woman, are refused.
- Nobody may end up with two fathers, two mothers or more than two parents, be
  their own ancestor, or be both parent and spouse of someone. When the fathers
  are said not to be the same person, the join is refused with that reason.
- One entry is the same as at most one entry on each other page.

As built:

- A living parent or spouse is left out of the questions and the refusals. The
  other family never sees them, and must not learn of them from an answer.
- When two families each write down a father later, each keeps seeing its own.
- If any joined family still calls someone living, the others do not see them.
- Children are not asked about. A son in both trees is shown twice until the
  owners join his two entries as well.

### Data

`person_merge_requests` exists and is empty. One new migration:

- `duplicate_id` may be null until B has chosen
- `token_hash` (unique, null once used) and `expires_at`
- `part_of_id`: a father, mother or spouse said to be the same belongs to the
  request it came with, and is decided and undone together with it

`status`: `sent`, `chosen`, `joined`, `declined`, `parted`.

### Files

- `app/Actions/JoinTrees.php`: ask, choose, decide, part; all the rules
- `app/Models/PersonMergeRequest.php`, `app/Enums/JoinStatus.php`
- `app/Policies/PersonPolicy.php`: who may ask, answer and part
- `app/Support/FamilyTree.php`: joined entries as one, and the table above
- a controller, its routes and three small pages: the link, choosing, deciding
- the person page: the button, what is waiting, and "আলাদা করুন"
- `lang/bn/tree.php`, `lang/en/tree.php`, and an email that an answer waits

No new package.

### Tests

- Every row of "who sees whom", for owner, member, visitor and another page's
  family, before joining, after it and after parting
- A living name is in no link, page or email before their own yes
- A joined family can add, change and remove nothing in the other
- Only the two owners ask, decide and part; a used or old link does nothing
- Each rule above, and two answers at the same moment
- Parting leaves both trees with exactly the links they had
- Three joined families; two pages for one person; the number of queries
- Part A: cousins marry; every person who must not be on the list

## Order

Part A first, as its own commit. Then part B: rules and data, what is seen,
the pages.

## To decide with this spec

1. **Passing on.** Do joined families of joined families see each other's
   people who passed away? Written above as yes; without it no network grows.
2. **Own page while alive.** Until now only the person sees the tree of their
   own page. Joining it would show the names of those who passed away in it to
   the other family, never the page itself. Written above as allowed. Sharing
   the page itself stays open (item 6 in `docs/decisions.md`).
