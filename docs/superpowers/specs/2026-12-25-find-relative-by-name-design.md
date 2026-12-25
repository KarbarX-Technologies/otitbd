# Finding a relative by name

Status: built (2026-12-25). The owner agreed with both recommendations at the
end. Finding by phone comes after this, in a spec of its own.

## Why

Type a name, see how that person is related to you. Now that trees can be joined,
the answer can lie in another family's tree. Three things are missing:

- The search works inside one open tree. Someone in three trees must try each.
- The drawing stops at a hidden person, so everyone beyond them cannot be found,
  even those who passed away.
- Nobody living in another family can be found, even when they would like to be.

## What the person sees

1. "আমার পাতা" and "পরিবারের গাছ" get one search field: "আত্মীয় খুঁজুন".
2. Each result shows the name, the years of someone who passed away, and the
   relation: "নাজমা, আপনার চাচাতো বোন".
3. Tapping it opens the way between the two, one step a line:

   > আপনি → বাবা রহিম → দাদা করিম → একজন আত্মীয় → নাজমা

   Whoever the searcher may not see is "একজন আত্মীয়", with no name, years or link.
   Someone they do see links to their place in the tree.
4. Nobody found: "এই নামে কাউকে পাওয়া যায়নি।" The words are always the same. They
   never say that someone exists but is hidden, or is here but not related.

The relation is told from the searcher's own entry. Someone who has not said
"এটি আমি" in a tree is asked to do that first.

## Who can be found

| Person | Found by |
|---|---|
| In a tree I am family of | Me, as today |
| Passed away, only a name, in a joined family's tree | Me, also beyond a hidden person |
| Passed away, with a page of their own | As that page allows |
| Living, in a joined family's tree, switch off or no account | Nobody |
| Living, switch on | The families joined to one they are in |
| Anyone in a tree not joined to mine | Nobody: there is no relation to show |

So the search never covers all of OtitBD, and a stranger cannot use it to learn
who has an account.

## The switch

"আত্মীয়রা নাম দিয়ে আমাকে খুঁজে পাক", on the account page.

- Off for everyone at first, also for those who already have an account.
- Beside it: "জোড়া পরিবারের মানুষ আপনার নাম আর তাঁদের সাথে আপনার সম্পর্ক দেখবেন।
  ফোন নম্বর, ছবি বা পাতা দেখবেন না।"
- Only the person can turn it on, never the owner of a tree they are in.
- It counts only for an entry they have claimed ("এটি আমি") and only when they are
  surely 18, by the rule already used for phone numbers. Without a birth year it
  says why it cannot be turned on yet.
- Turning it off works at once.
- If any joined family says they passed away while another says living, they are
  not found through the switch.

Being findable changes the search only. The drawn tree stays as it is now: they do
not appear in another family's tree.

## How it works

- `FamilyTree` already loads everyone it reaches, then drops those the viewer may
  not see. The search needs the way through the dropped ones, so a new class,
  `RelativeSearch`, walks the full graph and gives out only names that pass the
  table above. Hidden people leave it as a step without an identity.
- `FamilyTree` is not loosened. Its rule "nothing shows that somebody is missing"
  stays true for every drawing.
- `Kinship` gives the words, as now.
- It goes as far as the tree does today: five rounds of pages.

One migration: `users.findable_at`, a time that is empty while the switch is off.
No new package.

## Files

- `app/Support/PeopleGraph.php` (what both share), `app/Support/RelativeGraph.php`
  (also holds the hidden people; only the search uses it)
- `app/Support/RelativeSearch.php`, `app/Http/Controllers/FindRelativeController.php`
- `app/Support/FamilyTree.php`: loading and joining made usable by both classes
- `app/Support/Kinship.php`: words for a path as well as for a tree
- the account page and its controller: the switch
- `resources/views/find/index.blade.php`, `resources/views/find/way.blade.php`
- `lang/bn/find.php`, `lang/en/find.php`, both privacy pages, `routes/web.php`

## Limits

- Signed in only, 30 searches a minute.
- At least two letters, and 20 results at most.
- What is typed is not stored or written to a log.

## Tests

- Every row of "who can be found", for owner, member, someone waiting to join, a
  visitor and an unrelated account
- Switch on, off, on and off again; under 18; no birth year; entry not claimed
- A hidden person's name, years, slug and page are nowhere in the results, the way
  or the address
- The same answer for "nobody", "hidden" and "not related"
- Parting two trees ends every result that went through them
- Nobody new appears in any drawing
- The number of queries with three joined families

## Decided by the owner (2026-12-25)

1. **A hidden step shows that someone is there.** "আপনার চাচাতো বোন" with "একজন
   আত্মীয়" in the middle tells the searcher that they have an uncle they cannot
   see. The relation cannot be shown without this. Recommended: accept it, for
   people who have passed away or turned the switch on, as decided on 2026-12-25.
2. **Who may find someone with the switch on.** Recommended: only families joined
   to theirs. The other choice, everyone on OtitBD, would show no relation for
   most people and would work as a public directory of the living.
