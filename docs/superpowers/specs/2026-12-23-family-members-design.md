# Family members, shared photos and handing over a page

Date: 2026-12-23. Status: the owner agreed to D, E and F, and approved the
screens, on 2026-12-23. Build plan:
`docs/superpowers/plans/2026-12-24-family-members.md`, waiting for approval.

Look: `design/family-members/` (pictures), and the second row of the canvas at
https://claude.ai/artifact/172JGjLzdQt8jCPSFxwyHQ. All people in it are invented.

Built before the family tree (`2026-12-23-family-tree-design.md`), which uses
it. It is useful without the tree, so it is not behind the tree's switch.

## Goal

One person, one page, one family around it. Cousins join the page that is
already there instead of making a second one. Each adds the photos and
memories the others do not have, and the page can pass to another relative
when its owner wants, or can no longer look after it.

## Decisions

Decided by the owner on 2026-12-23:

- A family member who has joined adds photos and stories straight away. The
  page's owner has the last word: they approve what the public sees and can
  remove anything.
- The owner can hand the page to someone else by themselves. An admin can
  also move it.

- **D.** The new owner must accept before the page moves. The old owner stays
  as a family member.
- **E.** A family member can ask an admin for the page when its owner has
  died or cannot be reached.
- **F.** A family member's name is shown to the public beside their story only
  if they tick it. Otherwise it says "পরিবারের একজন". This follows the rule
  that no living person is named in public without their consent.

## Who can do what

| | Owner | Family member | Anyone else |
|---|---|---|---|
| Open a family-only or link-only page | Yes | Yes | As today |
| See photos and stories waiting, or kept in the family | All | All | No |
| Add photos, videos, one story | Yes, public at once | Yes, family at once, public after approval | No |
| Edit or remove own photos and story | Yes | Yes | No |
| Remove anyone's photo or story | Yes | No | No |
| Invite someone | Yes | Yes | No |
| Accept someone who asks to join | Yes | No | No |
| Remove a member | Yes | Only themselves | No |
| Edit name, dates, main story, visibility | Yes | No | No |
| Approve visitors' messages, hand over the page | Yes | No | No |

Admins get no new right to look inside a family's page.

These have no members: a person's own page while alive (OPEN 6), a বরেণ্য
page, and any page without an owner. When an owner's account is deleted, the
members who had joined can still open the page and ask an admin for it, but
nobody can join or add to it until it has an owner.

Putting photos in order is not part of this: no such screen exists yet.

## Joining

### By invitation

1. An owner or member taps "পরিবারের কাউকে ডাকুন" and gets a link with a ready
   WhatsApp message. We send nothing ourselves.
2. The link works once and for 14 days. Only a hash of its secret is stored.
3. The person opening it sees whose page it is and who invited them, signs in,
   and types their name and how they are related.
4. The one who invited, or the owner, confirms: "রাফি হোসেন (…৪৫৬) যোগ দিতে
   চান। ইনিই কি তিনি?" Until then they see nothing more. This stops a
   forwarded link from letting a stranger in.
5. Someone the owner removed or declined can be invited again, but only the
   owner can let them back in.

The link's preview in WhatsApp names nobody, and the page is `noindex`.

### By asking

A public page, and a link-only page opened with its link, has "আমি এই
পরিবারের একজন". The person signs in, gives their name and relation, and waits
for the owner. At most 5 requests waiting for one account. A declined person
can ask the same page again after 30 days.

### Leaving

A member can leave; the page asks whether their photos and story should stay
or go with them. When an owner removes a member, their photos and story stay
and the owner can remove them. Access ends at once in both cases.

## Photos and stories

- Everyone in the family sees who added each photo. The public does not.
- The limits per page (300 photos, 20 videos, set by the admin) are shared by
  the whole family.
- The portrait is the first photo **everyone may see** in the owner's order.
- For each photo, video and story from a member, the owner chooses one of three:
  "সবাই দেখুক", "শুধু পরিবার" or "মুছে দিন". The first two take it off the
  waiting list and can be changed later. "সব কটি সবাইকে দেখান" approves all at
  once. The screen reminds them:
  "ছবিতে জীবিত কেউ থাকলে তাঁর সম্মতি নিয়ে নিন।"
- On a family-only page approval still applies, so nothing becomes public by
  surprise if the owner opens the page to everyone later.
- When a photo everyone could see goes back to the family only, the file gets a new name, as already happens
  when a page leaves public view.
- Each member has one story, up to 5,000 characters, shown under the main
  story with their name and relation. Editing an approved story sends it back
  for approval, and so does a member changing the caption of an approved photo.

## Handing over a page

### By the owner

1. On the edit page, "পাতাটি অন্য কাউকে দিন": choose a family member, or type a
   mobile number. The answer is the same whether or not the number has an
   account.
2. A last screen names the page and the person, and says what changes.
3. The new owner sees the request under "আমার পাতা" after signing in with that
   phone, and accepts or declines. We send no SMS; the owner gets a WhatsApp
   message to send.
4. On accepting, the page moves, and the old owner becomes a family member.
   Visibility, photos, stories, members and funding do not change.

One offer at a time for a page. The owner can cancel it until it is
accepted; it ends by itself after 30 days. A person's own page while alive
cannot be handed over: heirs and the death report cover that.

### By an admin

- **On request.** A family member can ask for the page and say why: the owner
  has died, cannot be reached, or another reason. The owner is told and can
  agree or object. The admin sees the reason, the owner's answer and how many
  days it has waited, then decides. An admin should wait 14 days when there
  is no answer; the screen shows this but does not block.
- **Directly**, on the admin form, as today. When the page already has an
  owner, a reason is now required.

Either way the old owner stays as a family member and is told, and the change
is recorded: who, from, to, when and why. A page whose owner's account was
deleted keeps its members, and the admin form lists them first as the next
owner.

## Telling people

- A count of what is waiting shows under "আমার পাতা": people to confirm,
  photos and stories to approve, a page offered to you.
- An owner with a confirmed email gets one email for the first thing waiting,
  and none again until all are dealt with, as for visitors' messages. No
  names or content in it.
- An email also tells an old owner that an admin moved their page.
- No SMS.

## Data

### `memorial_members`

`memorial_id`, `user_id`, `name`, `relation`, `status` (`pending`, `active`,
`declined`), `invited_by`, `decided_by`, `decided_at`. Unique on page and
account. The owner has no row.

### `memorial_invites`

`memorial_id`, `created_by`, `token_hash`, `expires_at`, `used_by`, `used_at`.

### `memorial_stories`

`memorial_id`, `user_id`, `body`, `author_name`, `author_relation`,
`show_name`, `audience`. Unique on page and account. The name and relation are
copied so the story is still signed after its writer leaves the family;
deleting the account clears both.

### `memorial_transfers`

`memorial_id`, `from_user_id`, `to_user_id`, `to_phone`, `kind` (`owner`,
`request`, `admin`, `death`), `status` (`pending`, `accepted`, `declined`,
`cancelled`), `cause` (`died`, `unreachable`, `other`), `reason`,
`owner_answer`, `decided_by`, `decided_at`. At most one pending per page and
kind, held by a partial unique index, so a member's request to an admin never
stops the owner handing the page over. `to_phone` is cleared
once it is decided.

### `media`

New column `audience`: `waiting` (new from a member; only the family sees it),
`family` (the owner decided so) or `everyone` (whoever may open the page).
Every existing photo and video becomes `everyone` in the migration, so no page
changes on the day this ships. Stories use the same three.

When an account is deleted: memberships, invitations and requests go; photos
stay, as today; the story stays with "পরিবারের একজন" as its writer.

## Where it goes in the code

- `MemorialPolicy::view` lets active members open the page. New abilities:
  `contribute`, `tellStory`, `seeFamily`, `invite`, `manageMembers`,
  `confirmMember`, `approve`, `transfer`, `requestPage`.
  `manageMedia` stays the owner's; a member may touch only their own media.
- `Media::visibleTo($user, $memorial)` is the one place that decides which photos a
  person gets. The memorial page, cards, portrait and QR card all use it.
- `TransferMemorial` is the one action that changes an owner. The owner's
  hand-over, the admin form and `ApproveDeathReport` all go through it. The
  person a page is about never becomes a member of it.
- The family list is at `/m/{memorial}/members`; `/family` is kept for the tree.

## Screens

All in the scene, mood `still`, phone first: the family list with "invite",
the invitation, waiting for a yes, the page as the family sees it, approving
photos and stories, handing over (choose, last look, waiting for an answer), and
the offer under "আমার পাতা". Drawn in `design/family-members/`.

The admin list of requests stays in the plain admin style.

## Tests

Pest feature tests on PostgreSQL, written first.

- **Access:** a pending, declined, removed or departed person cannot open a
  family-only page; a member of one page gets nothing on another; an invite
  that is used, expired or altered fails; a forwarded link does not let
  anyone in without a yes.
- **Approval:** an unapproved photo or story never reaches a visitor, in HTML,
  Livewire state, cards, portrait, home page or QR card; existing photos stay
  visible after the migration; a photo or story kept for the family
  never reaches a visitor either; going back to the family only renames the file.
- **Members' limits:** every "No" in the table above, tried directly against
  the server.
- **Names:** a member's name is not in the public page unless they ticked it.
- **Hand-over:** nothing moves before it is accepted; only the chosen person
  can accept; cancelled and expired requests fail; two acceptances at once;
  the old owner becomes a member; an own page while alive is refused; an
  admin's move of an owned page needs a reason and leaves a record; the form
  does not reveal whether a number has an account.

## Privacy page

Before it ships, `lang/*/privacy.php` says what the family sees about a
member (name, relation, last three digits of the phone while joining) and
what the public sees.

## Build order

One commit each, each with its tests, as in the build plan:

1. Members, and who may open a page
2. `TransferMemorial`, the record, and a reason on the admin form
3. The owner hands over the page
4. Invitations
5. Asking to join, leaving, removing
6. Members' photos and videos
7. Members' stories
8. The owner's approval screen
9. Asking an admin for the page
10. Counts, email, privacy page
