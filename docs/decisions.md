# Decisions

Newest at the bottom of each list. An OPEN item must not be built on until
the owner answers it; then move it to Decided with the date.

## Decided (2026-12-09, project setup)

**Product**
- OtitBD is a non-profit digital memorial for Bangladesh: families keep
  photos, videos and stories of loved ones who have passed away.
- No profit. A public cost ledger shows every cost (storage, server, domain,
  SMS, payment fees) and the cost per memorial.
- Every page shows "funded until <year>" with a Contribute option.
- Users: family member, visitor, donor.
- Home page: one large name search with District > Upazila > Union > Village
  filters, and "আজ স্মরণে" showing today's birth and death anniversaries,
  only for people whose family turned the public setting on.
- Families can opt in to a yearly reminder on the death anniversary and the
  birthday (details OPEN below).

**Stack**
- Latest stable Laravel, PostgreSQL, Blade + Livewire, Redis queues.
- Cloudflare R2 with direct browser uploads; Cloudflare CDN in front.
- Images to WebP; video to 720p with FFmpeg.
- Login is phone or email + password; the login page never sends an SMS
  (2026-12-25, to save SMS cost; it was phone + code before). Register with
  a phone or an email and a password (name optional): one SMS code confirms
  the phone and opens the account, or the emailed link confirms the address
  and signs in once. A phone that already has an account takes the new
  password once the code is right, and its other devices are signed out.
  Someone without a password sees a note on "আমার পাতা" to set one. Unconfirmed email accounts are
  deleted after a day. Mail goes by the SMTP set in the live `.env`.
  On `/my/account` an email (saved when its link is clicked) or a phone
  (saved after its SMS code) can be added or changed. One email or phone
  belongs to one account; merging two accounts is not offered.
  Forgot password: a phone account logs in by SMS code and sets a new
  password without the old one for 10 minutes after; an email account
  gets a one-time 60-minute link (Laravel password broker), which also
  confirms the email. Either way every other device is signed out.
- Local dev in WSL2 at `otitbd.test` (nginx vhost + Windows hosts via
  `sync-vhosts` / `update-win-hosts`).

**Privacy**
- Page visibility: public, family only, or link only.
- Living people are never shown publicly without consent.
- Visitor messages appear only after the family approves them.

**Data**
- Family links: a graph with two relation types only, `parent_of` and
  `spouse_of`. A link needs approval from the page owner.
- Duplicate-merge requests supported.
- Built into the schema from day one, behind a feature flag that stays off
  at launch.

**Language and design**
- Bangla first with Bengali numerals; English second.
- Serene, garden-like look: warm off-white, muted sage green, soft grey text,
  small muted gold accent; Noto Serif Bengali headings, Hind Siliguri body (body changed to Noto Sans
  Bengali on 2026-12-09, see below).
- No religious symbols of any faith. Mobile first at 390px. Light pages.

**Working rules**
- Plan first and wait for approval; smallest possible change; small commits;
  no new dependency without asking; tests for money, privacy and permission
  logic; never commit `.env` or secrets.
- Skill precedence as in `CLAUDE.md` (karpathy-guidelines always;
  Superpowers default workflow; Matt Pocock only by name; ui-ux-pro-max once
  for the design system, then `DESIGN.md`; Impeccable for critique/polish).

**Tooling**
- Project-level plugin: `mattpocock-skills` (claude-plugins-official).
- User-level and shared with other projects: superpowers, ui-ux-pro-max,
  impeccable, andrej-karpathy-skills (karpathy-guidelines; installed at
  user scope on 2026-12-09, not project scope).

## Decided (2026-12-09, front-end mockup)

- The approved mockup in `design/otitbd-mockup/` is the visual reference;
  its tokens and contrast fixes are in `DESIGN.md`. ui-ux-pro-max has run
  its one time; its generic palette and fonts were not used.
- Memorial page "পরিবার" section: shown only when the family-graph flag is
  on, and then lists only people who have died or who gave consent. Off at
  launch, so hidden.
- "অবদান রাখুন" links to a placeholder page until donations (OPEN 3) are
  decided.
- Body font is Noto Sans Bengali, not Hind Siliguri. Fonts are self-hosted:
  `laravel-vite-plugin` (already installed) downloads them at build time into
  `public/build`; visitors never call Google. Headings use serif weight 500
  only, to keep pages light.
- First front-end pass: Blade views and components with sample data from
  the route, all text in `lang/bn` and `lang/en`. Models and Livewire search
  come later. Built one screen at a time, mobile first.

## Decided (2026-12-09, search and areas)

- Areas: district > upazila (or city thana) > union, Bangla and English, in
  `database/data/bd_areas.php` (nuhil/bangladesh-geocode, MIT, plus the
  owner's KarbarX aliases and city thanas). Loaded by `AreaSeeder`; run it in
  every environment. Villages are typed by people, not a fixed list.
- Upazilas created in 2026 (not yet in any dataset) are added by hand from
  the government notifications.
- Search is guptodhan-style: Bangla, English and Banglish names by sound,
  rough village match, and vague phrases ("died around 1950", "20 years
  ago", "age around 50"); "around" means ±5 years.
- A minimal `memorials` table is built with search; dates store how exact
  they are (full date, year, about a year). Only `public` pages are searched.
  A date known only "about" a year matches searches within 5 years of it; a
  search already "around" a year is not widened again. A new page is
  `family` until the family chooses otherwise.
- "আমার এলাকা" is a button the visitor taps, never automatic; the position is
  used once and never stored. Upazila borders: geoBoundaries (CC BY 3.0 IGO),
  credited in the footer.

## Decided (2026-12-14, ledger, districts, about)

- Cost ledger: admins enter each bill in paisa; SMS cost comes from the SMS
  log (never entered by hand). Cost per memorial = this year's total ÷ all
  pages, whatever their visibility (a count only).
- Districts page counts only publicly listed pages.
- OtitBD is run by **KarbarX Technologies** for now; not a registered NGO.
  Ready to hand it over to a suitable non-profit. Said on the About page.
- Consent wording: nobody's name or photo is shown publicly without consent,
  living or passed away (the family's for the dead, the person's own for
  the living).
- The About page says a way to prepare your own page while alive is being
  built. Its details stay OPEN (item 6).

- Privacy page (2026-12-14): SMS records lose their phone number after 90
  days (reason and cost stay for the ledger). Families cannot delete their
  own page yet; they ask us. A page made without consent is taken out of
  public view quickly on request. The owner accepts the text without a
  legal review for now.
- Repeating bills (2026-12-14): server, domain and other monthly or yearly
  bills are entered once and added to the ledger by a daily job on each due
  date (day 1 to 28). A new amount (for example after a RAM upgrade) applies
  from the next bill; past entries stay. Rates such as per SMS and per GB go
  in `.env`. Storage used is measured once media uploads exist.
- Media (2026-12-14): R2 bucket `otitbd-media`, public at `media.otitbd.com`
  through the CDN. File names are random; when a page leaves public view
  its files get new names so saved links stop working (cache 1 hour). A
  page that was never public never exposes its file names. Originals are not
  kept: photos become WebP (1600px and 480px, EXIF and location removed),
  videos 720p MP4. Limits are set on the admin panel (defaults: photo 20 MB,
  video 1000 MB and 30 minutes, 300 photos and 20 videos per page). Each item
  may have a short public caption. Only the page owner uploads for now.
  `league/flysystem-aws-s3-v3` is approved for the switch to R2.
- Integrations (2026-12-14): like Guptodhan, settings and credentials are
  entered on the admin panel (ইন্টিগ্রেশন), secrets encrypted with the app key
  and never shown back; not in `.env`. SMS through `xenon/laravelbdsms`
  (approved), sent by a queued job; the cost per SMS (paisa) is counted only
  when the gateway accepts; a daily cap stops bots running up the bill. The
  gateway's full answer is not stored (it can hold the phone number). R2 keys
  will be entered the same way.
- R2 and backups (2026-12-14): one R2 key, two buckets, saved on the admin
  panel: `otitbd-media` (public through `media.otitbd.com`) and
  `otitbd-backups` (private, no domain; the media bucket is refused for
  backups). Backups cover the database only (media stay in R2), go to the
  server, R2 and Dropbox, on a schedule set on the admin panel. Restore only
  from the server command line after a confirmation, never from a button.
  An admin can delete a run from the backup history (2026-12-14): after a
  confirm, its file goes from every place that is switched on (server, R2,
  Dropbox) and the row goes; a failed run just loses its row.
- Media uploads (2026-12-14), as on Guptodhan but straight to R2: the phone
  shrinks a photo (1600px JPEG) and sends it to R2 with an address the server
  signs for 15 minutes (`uploads/<page>/<random>`); the server checks the real
  size once it is there (the address cannot limit it), then a queued job makes
  WebP at 1600px and 480px with EXIF removed and deletes the upload. Unfinished
  uploads are pruned after a day, failed ones after a week. Without R2, off the
  live site only, our own disks stand in. The R2 media bucket needs a CORS rule
  allowing `PUT` from the site's address with the `Content-Type` header.
- Video uploads (2026-12-14): sent as they are, straight to R2 (no 100 MB
  Cloudflare cap; re-recording on the phone, as Guptodhan does, would take as
  long as the video). A queued job checks the length with ffprobe (refused over
  the limit), converts with ffmpeg to 720p H.264 at about 1.5 Mbit/s with
  metadata removed, and keeps a 960px WebP poster. It runs on the `video`
  queue of a `-long` connection (retried only after 65 minutes), so a long
  video never holds up sign-in SMS and is never converted twice at once.
- Storage cost (2026-12-14): the rate per GB a month (paisa) and the free GBs
  (default 10, R2's free tier) are set on the admin panel (ইন্টিগ্রেশন). On
  the first days of each month the month just ended is added to the public
  ledger once: media in R2 plus backups in R2, as stored at that moment (not
  R2's daily average). Files on our own server are covered by the server bill.

- বরেণ্য (2026-12-14): a separate section for notable Bangladeshis who have
  died: writers, poets, scientists, doctors, researchers, artists,
  educators, social reformers (for example Begum Rokeya, Kazi Nazrul
  Islam). No politicians. Pages are entered by admins from public sources,
  each fact with a source. An admin setting turns the section on or off.
  Built (2026-12-14): a বরেণ্য page is a memorial with `notable_field` and
  `sources`, no owner. While the switch is off (the default) the pages are
  not public at all (404, not in search or "আজ স্মরণে"). Who is included:
  born in present-day Bangladesh, or did their life's main work here. A
  date is stored to the day only where no source gives another day. No
  photos yet (copyright); later only public-domain images with credit. The
  first 27 people are in `database/data/notable_people.php`, loaded by
  `NotablePeopleSeeder`, which never overwrites a page that exists.
- Portraits (2026-12-14): every page's first ready photo is its portrait,
  on the page and in cards; no photo keeps the placeholder. বরেণ্য photos come
  only from Wikimedia Commons under a free licence (public domain, CC0,
  CC BY, CC BY-SA), never "non-free" Wikipedia images, and show their credit
  and a link. 20 of the first 27 have one; `php artisan otitbd:notable-photos`
  fetches them (as `OtitBD/1.0 (https://otitbd.com)`). Turning the বরেণ্য
  switch off renames their files, as for any page leaving public view.
- বরেণ্য widened (2026-12-14, owner): the seven বীরশ্রেষ্ঠ; every deceased 1971
  sector commander, for the war role only (later political life gets at most
  one neutral line); deceased chief justices; heads of state only if they led
  no party (justices who served as president); Sufi saints and mystic poets
  (field সাধক). Party leaders stay out. A person is added only when a source
  confirms the death. Pages carry groups (সাত বীরশ্রেষ্ঠ, সেক্টর কমান্ডার,
  প্রধান বিচারপতি, শহীদ বুদ্ধিজীবী) and relations (father/son,
  teacher/student) that link them; both come from the data file only.
  Stories are 3–4 short paragraphs from the listed sources. The seeder
  updates field, story and sources only on pages nobody has edited.

## Decided (2026-12-14, owner answers to OPEN 1, 3, 4, 6)

- **NID (was OPEN 1):** no national ID is stored. A person is identified
  by phone number only.
- **Donations (was OPEN 3):** both. A family can pay once to fund N years
  up front, or give monthly or yearly. Gateway, amounts and receipts are
  planned when the task starts.
- **Funding runs out (was OPEN 4):** the page is never taken down. The
  family is told at every step: (1) the page's funding is running short,
  (2) the page now runs on the general fund, (3) its media is moving to
  cheaper storage. Planned 2026-12-25: (1) on 1 October of the last funded year,
  (2) on 1 January after it; an email to the owner, once each, and the same on
  "আমার পাতা"; no SMS. The page then says that the general fund pays. (3) is not built:
  there is no cheaper storage yet. A page with no year gets no notice.
- **Prepare my own page while alive (was OPEN 6):**
  - The owner names heirs by phone number.
  - An heir proves who they are with an OTP. An heir who can still get the
    OTP on the dead person's own phone number may sign in with it. The heir
    then marks the person as died, with the death details, or at least
    applies to an admin. Admin approval is the safe default: one heir alone
    must not be able to make a living person's page public.
  - An heir may also claim any page of a living person (one they were not
    named on) by sending what they have: phone, name, photos, documents.
    An admin checks it and approves or declines.
  - It must be easy for the heir: few steps, Bangla first, plain words.
  - Still open: whether the owner may share the page by link or make it
    public on their own consent while alive. Needs media uploads first.
  - After an admin approves a death report, the heir who reported it
    becomes the page's owner. The dead person's account stays linked as the
    page's subject but can no longer edit (owner, 2026-12-14).
  - Until OPEN 6 is answered, your own page is family-only (only you). Its tree
    may have members since 2026-12-25.
  - Claims (6d, owner 2026-12-14): papers and photos sent with a claim go
    straight from the phone to the private R2 backup bucket (`claims/`),
    never the media bucket; only admins open them, by a 10-minute link. They
    are deleted 30 days after the claim is decided. The backup bucket needs
    the same CORS rule as the media bucket (`PUT` from the site with the
    `Content-Type` header). The claim form never says whether a page exists.

## Decided (2026-12-15, gifts without a gateway)

- No payment gateway yet. Gifts are sent by bKash or bank transfer and
  reported on `/contribute` (no sign-in): amount, transaction id or bank
  reference, the bKash number sent from, an optional name, an optional
  receipt. An admin checks the statement and approves or declines; only
  approved gifts reach the public ledger.
- The ledger never shows the sender's number, the transaction id or the
  receipt. The giver's name only when they tick "show my name"; a page's
  name only when the page is publicly listed.
- Receipts go to the private backup bucket (`receipts/`) like claim papers
  and are deleted 30 days after the decision.
- "Funded until" moves only when the admin types the new year while
  approving a page's gift; no formula.
- The bKash number, its type (personal, agent, merchant) and the bank
  details are set on the admin panel.
- Recurring giving waits for a gateway; a giver simply sends again.
- When approving, the admin may correct the amount to what the statement
  shows (the ledger uses the corrected amount) and type the fee paid to
  take the money out (such as a bKash cash-out fee); a fee goes to the
  ledger under "payment fees" with the gift's number in the note.

## Decided (2026-12-23, home page scene)

- The home page is one calm scene that follows the time of day in
  Bangladesh. The look is in `DESIGN.md`, "The scene".
- Weather comes from Open-Meteo.com for Shariatpur, fetched by our server
  every 30 minutes and cached. The visitor's own location is never used.
  When the fetch fails or is over 2 hours old, the sky is clear with a light
  wind and no weather words are shown. The footer credits the source.
- The moon has its real phase, so a crescent is allowed as the moon in the
  sky and nowhere else. It crosses from sunset to sunrise every night; its
  real rising and setting times are not followed.
- "আজ স্মরণে": one person gets a large frame, two or more get equal smaller
  frames, and a day without anyone shows a quiet message in the same panel.

## Decided (2026-12-23, the scene on every page)

- Every public and account page uses the scene, quieter than the home page.
  A memorial page is the calmest of the public pages: no petals, fireflies
  or rain. Pages with forms keep still.
- The admin pages and the printed QR card do not use it.

## Decided (2026-12-23, pages an admin prepares)

- An admin may add photos and videos to a page only while it has no owner.
  Once it is given to a relative (by phone, or by the confirmed email of an
  account), only the relative manages them. Never on a বরেণ্য page, whose
  photos need a free licence and credit.

## Decided (2026-12-23, family tree)

- Anyone can be in the family tree, living or passed away, with only a name.
  A memorial page is optional. Links (`parent_of`, `spouse_of`) join people,
  not pages; this replaces "links between pages" above.
- The look is approved: `design/family-tree/`. Every page of the feature uses
  the scene. Since 2026-12-25 the look of the whole tree (cards, a circle for
  the living, an upright picture frame for those who passed away) is the look of every
  family tree page; the arches and name plates in those pictures are replaced.
- The whole tree on a phone (2026-12-25): one vertical tree of cards that fold
  (`<details>`, so it works without a script). A couple shares one green card with
  two rings, the blood relative on the left; no rings when no marriage is recorded.
  Someone with more than one spouse has one card: the person on top, then a row for
  each spouse with their own children's bar. The viewer's line (ancestors, self,
  descendants) is gold and open at first, the rest closed. Children step in 16px,
  for six generations. The computer's columns stay as they are.
- Two families in one drawing (2026-12-25): a couple in the middle, the parents
  of each on their own side and the grandparents furthest out, like the fixtures
  of a tournament. Choosing anyone, with either mouse button, draws the same
  around them. The whole tree stays as it is.
- "See the family tree" opens the whole tree (2026-12-25), on a phone too. The page of
  the close family opens instead while nobody else is in the tree, and from the menu
  until a member has answered the questions asked there once.
- Husband or wife (2026-12-25): nobody is asked "man or woman". The family's own
  word says it: a wife, mother, sister or daughter is a woman, a husband, father,
  brother or son a man, and a husband and wife are always one of each. Only when
  no word has said it yet does a form ask, and then in those words (স্ত্রী or
  স্বামী). A correction for one of a couple corrects the other.
- Brothers and sisters (2026-12-25): a new one gets the same parents without being
  asked. A closed line on the form is for those who share only one; the word
  stays ভাই or বোন, never সৎ ভাই.
- The tree of one's own page while alive (2026-12-25): its owner may invite family
  to the tree. They see everyone in it, add relatives and invite others, as on a
  memorial page, but never open the page. Nobody can ask to join; an invitation
  is the only way. After an approved death report the page is a memorial and they
  are its family; the owner is told so before inviting. Sharing the page itself
  stays open (item 6).
- Finding a relative (2026-12-25): the tree's goal is to type a name or a number
  and see how someone is related. A living person outside the viewer's family is
  not found by name unless they turn that on; by number they are asked first, and
  both see the relation only when both agree. The answer to the one searching is
  the same whether or not the number is here. A living person on the way who has
  not agreed is "একজন আত্মীয়". Order: joining trees, then by name, then by phone.
- Joining two families' trees (2026-12-25): the owner of one sends a link, the
  other owner chooses the same person in their tree, and the first says yes. Both
  entries stay; the tree draws them as one; either owner can part them at any
  time. The two families, and any family joined to either, see the names and years
  of those who passed away and have only a name; never the living or a number. The
  tree of a living person's own page can be joined; the page stays closed. A living
  person in both trees must answer themselves.
  Spec: `docs/superpowers/specs/2026-12-25-joining-trees-design.md`.
- Finding a relative by name (2026-12-25): searches all of one's own trees and
  those joined to them, never all of OtitBD, and shows the relation and the way
  between the two. Someone hidden on the way is only "একজন আত্মীয়". Someone
  living in a joined family is found only after turning it on in their own
  account: off at first, only for an entry they claimed, only when surely 18.
  "Nobody", "hidden" and "not related" get the same answer, and what is typed is
  not kept. Spec: `docs/superpowers/specs/2026-12-25-find-relative-by-name-design.md`.
- Finding a relative by phone (2026-12-25): a number is never looked up; its owner
  is asked, on "আমার পাতা" and by email, never by SMS. Only when a path through
  joined trees leads to them, both have a confirmed number and a claimed entry,
  and both are surely 18. They see the asker's name and number. The asker sees the
  same in every case but a yes. 5 numbers a day, 20 a month; numbers are encrypted
  and forgotten after 30 days; a no counts for six months; anyone can turn being
  asked off. Spec: `docs/superpowers/specs/2026-12-25-find-relative-by-phone-design.md`.
- One person has one page, and the family shares it. A relative who has joined
  adds photos, stories and relatives straight away; the page's owner approves
  what the public sees and can remove anything.
- An owner can hand their page to someone else by themselves; an admin can
  also move it.
- Order: (1) family members, shared photos and handing over a page, (2) the
  tree, (3) finding and merging repeats, (4) "are we related?". Specs for the
  first two are in `docs/superpowers/specs/`.
- The tree is built and on for the live site since 2026-12-24
  (`FEATURE_FAMILY_TREE`), as the owner decided. Merging two families' trees
  comes next.
- Signing in opens "আমার পাতা", the place to look after the family tree and
  pages, unless the person was on their way to another page. The menu has
  "পরিবারের গাছ" (2026-12-24).
- A relative who has passed away and has only a name is always shown to anyone
  who may open the page; there is no switch. Living people stay hidden without
  their consent, and so does a relative whose own page is family-only or
  link-only.
- The family says who is older among the children of one parent (2026-12-25):
  a place on each `parent_of` link, so siblings are still worked out, never
  stored. It comes before birth years; exact years that contradict it are
  refused; "not known" means nobody is called elder or younger. Anyone who may
  add relatives may set it.
- Phone numbers in the tree (2026-12-25): optional, encrypted, and seen by the
  owner and joined members of the page the person was added from; not by
  guests, pending requests or members of another page joined to it. Only for
  the living who are surely 18: 18 by exact date, or a difference of 19 when
  only the year is known; with no birth year the form asks for it first. The
  page's owner, whoever added the person and the person themselves may add,
  change or remove it. It is deleted when the person is marked as passed away
  or moves to their own page.
- Photos in the tree (2026-12-25): a page's portrait stands in place of the letter for
  anyone who may open that page. A living person's photo, children's too, is seen by
  those who may see a phone number given there: the owner and joined members of the page
  they were added from. It is kept in the media bucket under a random name, like photos
  of a family-only page. A photo of someone who has died and has only a name starts
  their family-only page; that family sees that one photo in the tree, but the page and
  its later photos stay closed to them. Guests then no longer see that person, or relatives reached only
  through them, and the form says so before the upload.
- An age worked out from years alone is shown as "আনু."; with no birth year it
  is left out (2026-12-25).
- Families choose their relation words by example (দাদা/চাচা/ফুফু or
  ঠাকুরদা/কাকা/পিসি); religion is never named. A tree holds at most 500 people
  per page.
- Family members are built (2026-12-24): joining, shared photos and stories,
  handing over a page. The owner always gets an email when a member asks an
  admin for the page.
- Handing over a page: the new owner must accept, and the old owner stays as a
  family member. A family member may ask an admin for the page when its owner
  has died or cannot be reached.
- A family member's name is public beside their story only if they tick it;
  otherwise it says "পরিবারের একজন".

- Joining by invitation is short (2026-12-25): the link itself opens an account
  with a phone or email and one password (it can be shown, so it is not typed
  twice). Someone invited as an entry in the tree is asked only "is this you?";
  their name and relation come from the tree. The name is shown only after
  signing in, as a link can be passed on. Sending a link from someone's entry
  is the yes: once they say it is them, they join at once. Whoever says it is not
  them, uses the general link, asks by themselves, or was refused or removed
  before still waits for a yes.

## Decided (2026-12-25, occasions and guest lists)

- A family member can make private guest lists (a wedding) by picking living
  people from the tree, print them with phone numbers, and later see who was
  invited to what. Built before "finding and merging repeats".
- Lists and notes are seen only by the person who made them. Phone numbers are
  never copied into a list; the rule for numbers in the tree applies.
- Only people in the tree, for now; the printout has blank rows for others.
  Spec: `docs/superpowers/specs/2026-12-25-occasions-design.md`.

## OPEN (owner to answer)

2. **Famous people.** Partly decided (see বরেণ্য above). Still open:
   party politicians and living public figures, how disputes are handled,
   and whether a family may later take over a বরেণ্য page.
5. **Yearly reminders** (requested 2026-12-09). Channel (SMS, whose cost goes
   in the public cost ledger; email; push), opt-in per family member, sent on
   the day or the day before, the Bangla text, and how to stop them.
6. **Own page while alive, sharing.** May the owner share their page by
   link, or make it public on their own consent, while alive? (The rest of
   item 6 is decided above.)
