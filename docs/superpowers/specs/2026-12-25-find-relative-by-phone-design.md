# Finding a relative by phone number

Status: built (2026-12-25). The owner agreed with both recommendations at the
end. Builds on
`2026-12-25-find-relative-by-name-design.md`.

## Why

Names repeat and are spelled in many ways; a number is exact. But a number also
belongs to one living person, and a search that answers "yes, they are here" tells
any stranger who has an account. So a number is never looked up: its owner is asked.

Already decided (2026-12-25): they are asked first, both see the relation only when
both agree, and the answer to the one searching is the same whether or not the
number is here.

## What the person sees

**The one who asks**

1. On "আত্মীয় খুঁজুন", the same field takes a name or a number.
2. If the number is written in a tree where they may already see it, that person
   is shown at once, as when searching by name.
3. Otherwise a page says what will be sent, with one button: "জিজ্ঞেস করুন".
4. Then, always: "এই নম্বরের কেউ আপনার আত্মীয় হলে তাঁকে জিজ্ঞেস করা হবে। তিনি
   রাজি হলে এখানে দেখতে পাবেন।"
5. A list, "যাঁদের জিজ্ঞেস করেছেন", shows each number as "উত্তরের অপেক্ষায়" for
   30 days, and then it is gone. A "no", no account and no relation all look like
   this.

**The one who is asked**

1. "আমার পাতা" shows: "করিম (০১৭…) জানতে চান আপনারা কীভাবে আত্মীয়।" With a
   confirmed email they also get one email, without the name or the number.
   Never an SMS: it costs money and could be used to pester people.
2. "হ্যাঁ, দেখান", "না", or "আর কেউ যেন নম্বর দিয়ে জিজ্ঞেস না করেন".
3. After "yes", both see the other's name, the relation and the way between them,
   on the page the name search already has. Nothing else opens: no photo, page
   or place in the drawn tree.

Either of the two can take it back at any time, and it ends for both.

## Who is asked

All of these must be true; otherwise nothing is sent, and nobody is told:

- The number is confirmed by SMS code on an account.
- That person has claimed an entry ("এটি আমি") and is surely 18, by the rule used
  for phone numbers.
- A path joins the two, through their own trees and trees joined to them.
- They have not turned this off, have not said no to this person (or taken a yes
  back) in the last six months, and were not asked by them in the last 30 days.

The one who asks must also have a confirmed number, a claimed entry, and be surely
18. If something is missing, they are told what, about themselves only.

A number that a family wrote in a tree is never used to reach anyone. Its owner did
not put it there.

## Keeping the answer the same

- The request is stored first and checked by a queued job, so the page takes the
  same time for every number.
- The page, the list, the limits and the 30 days are the same in every case.
- Limits: 5 numbers a day, 20 a month, for each account.
- Numbers are posted, never in an address. They are stored encrypted, only for the
  asker's list, and deleted on "yes" or after 30 days. The privacy pages say so.

## How it works

One new table, `relative_requests`: who asked, the encrypted number, who was asked
(empty when nobody), status, and times. One new column on `users`: when they turned
being asked off.

After "yes" the relation is worked out each time, never stored. If two trees part,
or someone gives up their entry, it is gone.

`RelativeGraph::face()` stays the only place that says who may be shown. It gains
one case: someone who has agreed with this viewer. The name search finds them too,
for this viewer only.

## Files

- a migration, `app/Models/RelativeRequest.php`, an enum for its status, a factory
- `app/Actions/AskRelative.php`, `app/Jobs/DeliverRelativeRequest.php`
- a daily command that deletes numbers and requests after their time
- `FindRelativeController`, `RelativeGraph`, `RelativeSearch`, "আমার পাতা", the
  account page, one email, both languages, both privacy pages

No new package.

## Tests

- The page and the list are the same for: no account, unconfirmed number, no
  entry, under 18, no path, turned off, said no, and waiting
- Nothing reaches the other person in any of those cases except the last
- The relation is shown to both after "yes", to nobody before, and to no one else
- Taking it back, parting the trees and giving up the entry each end it
- Limits by day and month; asking twice sends one request
- The number is in no address, log, email or page of anyone else, and is deleted
  on time
- A number in a tree answers at once only for those who may see it there

## Decided by the owner (2026-12-25)

1. **When no path joins the two.** Recommended: do not ask. Otherwise anyone with a
   list of numbers could send a question to strangers. The cost: two real cousins
   whose trees are not joined yet get no answer. For them there is already the
   link to join two trees, sent by the family themselves.
2. **Showing the asker's number to the one who is asked.** Recommended: yes, and
   the asker is told before sending. A name alone is not enough to know who is
   asking, and anybody can type any name.
