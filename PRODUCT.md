# OtitBD — Product

A non-profit digital memorial for Bangladesh. Families keep the photos,
videos and stories of loved ones who have passed away. Costs are public;
nobody profits.

## Users

| User | Who | What they want |
|---|---|---|
| **Family member** | Child, spouse, sibling or relative of the person who passed away. Signs in with a phone or email and a password. | Create a page, add memories, decide who can see it, keep it funded, be reminded of the yearly dates. |
| **Visitor** | Neighbour, friend, classmate, distant relative. Usually no account. | Find the person, read and look, leave a message of remembrance. |
| **Donor** | Anyone, often a family member or diaspora relative. | Pay a page's costs, or the costs of pages that nobody funds, and see where the money went. |

## Core journeys

1. **Create.** A family member opens an account with a phone (one SMS code) or
   an email (a link) and a password, then creates a page:
   name (Bangla and English), birth and death dates, place (District >
   Upazila > Union > Village), a photo, a short story. Then adds photos and
   videos, uploaded straight from the browser to storage.
2. **Choose privacy.** The page is `public`, `family` (family members only)
   or `link` (anyone with the link). Living people named on the page stay
   hidden from the public unless they consent. Visitor messages wait for
   family approval.
3. **See cost.** The page shows what it costs to keep (storage, its share of
   server, domain, SMS, payment fees) and **"funded until <year>"**. The
   public cost ledger shows every cost and the cost per memorial.
4. **Share.** Copy the link, share to WhatsApp or Facebook, print a QR card.
5. **Visit.** A visitor opens the page on a phone over slow data: photo,
   name, dates, story, memories, approved messages. Leaves a message.
6. **Find.** From the home page: search by name, narrow by place.
7. **Connect.** *(behind a feature flag, off at launch)* Link pages as a
   family: `parent_of` and `spouse_of`. The other page's owner approves the
   link. Two pages for one person can be merged on request.
8. **Contribute.** Anyone can fund a page or the general fund; the page's
   "funded until" moves forward.
9. **Yearly reminder.** The family can choose to get a reminder every year
   on the **death anniversary** and the **birthday** of their loved one.
   (Channel, opt-in and timing are OPEN, see `docs/decisions.md`.)

## Home page

- **One large name search** in the middle of the page, Bangla or English.
- **Place filters** under it: District > Upazila > Union > Village. Each
  narrows the next.
- **"আজ স্মরণে"** ("Remembered today"): today's birth and death
  anniversaries. Only people whose family turned the **public setting** for
  it on. Only `public` pages. No living people. When nobody is remembered
  today, the section says so quietly (empty state), it does not disappear.
- A short line on what OtitBD is, and a link to the public cost ledger.

## Not in version 1

- Family graph screens (schema exists, flag off).
- Paid tiers of any kind.
- Native app.
