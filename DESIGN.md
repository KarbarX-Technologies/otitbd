# OtitBD — Design

Source of truth for the look. ui-ux-pro-max drafts the full system once;
after that this file wins. Impeccable is used for critique and polish.

## Mood

Serene, calm, garden-like. A quiet place to sit with a memory, not a
social feed. Generous space, soft contrast, slow and gentle motion (and none
for `prefers-reduced-motion`).

## Colour

| Role | Direction |
|---|---|
| Background | Warm off-white |
| Primary | Muted sage green |
| Text | Soft grey (must still pass 4.5:1 on the background) |
| Accent | Small, muted gold: used sparingly (a date, a divider, a focus ring) |

Exact values: to be set by the ui-ux-pro-max draft and the mockup below.

## Type

- **Headings:** Noto Serif Bengali
- **Body:** Noto Sans Bengali (replaced Hind Siliguri, 2026-12-09)
- Bengali numerals in Bangla text.
- Fonts self-hosted, Bengali subset, `font-display: swap`.

## Rules

- **No religious symbols of any faith.** No crescents, crosses, oms, lotus
  as a religious sign, prayer hands, candles as a religious sign. Nature
  motifs (leaves, branches, light) are fine.
- **Mobile first at 390px.** Desktop is the wider version, not the other way.
- **Light pages for slow mobile data.** Small HTML, little JS, images as
  resized WebP with `loading="lazy"`, video only on tap.
- Touch targets at least 44px. Real buttons, links and labels.

## From the Claude Design mockup

Approved mockup: `design/otitbd-mockup/` (open `index.html`; canvas at
https://claude.ai/artifact/UnYoTNoaopVjMLUjBWaJj7). It is the visual
reference for colour, type, spacing, copy and layout. Screens: Home,
আজ স্মরণে empty day, Search results, No results, Memorial page; each at
390px and 1440px.

The one-time ui-ux-pro-max draft (2026-12-09) proposed a generic blue/orange
palette, Lora/Raleway and GSAP motion. Those were rejected: the mockup wins.
Kept from it: the accessibility checks, visible focus, reduced motion, and
the contrast fixes below.

### Colour tokens

| Token | Hex | Use |
|---|---|---|
| `bg` | `#F7F3EA` | Page background |
| `surface` | `#FDFBF5` | Cards, selects, panels |
| `surface-raised` | `#FFFEFA` | Search input; text on sage |
| `line` | `#E3DDCF` | Hairlines and card borders (decorative only) |
| `field` | `#8E8879` | Borders of inputs, selects, textareas (≥3:1) |
| `sage` | `#4F6B55` | Primary buttons, links, icons |
| `sage-dark` | `#3D5543` | Hover on sage |
| `sage-line` | `#77917B` | Search box border (≥3:1) |
| `sage-mid` | `#8FA691` | Outline-button border, decorative branch |
| `sage-tint` | `#E6ECE1` | Tint panels |
| `ink` | `#3F3D38` | Headings |
| `text` | `#5A564E` | Body text |
| `muted` | `#6E6A61` | Labels, captions, placeholder |
| `gold` | `#7D6229` | Gold text (dates, funded-until), focus ring |
| `gold-tint` | `#F3EAD6` | Gold panel |
| `gold-soft` | `#DCC694` | Sun dot and small decorative accents |

Leaf and photo-placeholder fills (`#BFCDBC`, `#C9D6C6`, `#B5C6B3`,
`#D5DFD1`, `#D6C7AB`, `#EADFCB`, `#CBC5B8`, `#BFCBC8`, `#DCE3E1`,
`#B8975A`) are for SVG art only, never for text or borders.

Checked contrast: ink 9.8, text 6.6, muted 4.9, sage 5.3, gold 5.2 on `bg`;
`surface-raised` on sage 5.8; gold on `gold-tint` 4.8.

### Contrast fixes to the mockup

- Field borders use `field` (`#8E8879`), not `line` (`#E3DDCF`, 1.2:1).
- Search box border uses `sage-line` (`#77917B`), not `sage-mid` (2.4:1).
- `muted` text never sits on `sage-tint` (4.48:1); use `text` there.
- **Focus:** every link, button and field shows `2px solid gold` with a
  `2px` offset on `:focus-visible`. The mockup had no focus style.

### Type

| Element | Font | Mobile | Desktop |
|---|---|---|---|
| Body | Noto Sans Bengali 400, line-height 1.75 | 17px | 18px |
| Small / meta | Noto Sans Bengali | 14.5–16.5px | same |
| h1 home | Noto Serif Bengali 500, line-height 1.5 | 29px | 44px |
| h1 memorial | Noto Serif Bengali 500 | 31px | 36px |
| h1 search / no results | Noto Serif Bengali 500 | 21–23px | 26–30px |
| h2 section | Noto Serif Bengali 500 | 22–24px | 24–30px |
| Logo | Noto Serif Bengali 500 | 21px | 24px |

Weights: body 400–600 (one variable file); headings serif 500 only, to keep
the serif file small (about 70 KB instead of 190 KB). Fonts are downloaded at
build time by `laravel-vite-plugin` (`google()` in `vite.config.js`) and
served from `public/build`, Bengali + Latin subsets, `font-display: swap`.
No request to Google from visitors' browsers.

### Shape, depth, layout

- Radius: 12px fields, 16px buttons, 18px cards and search box, 999px pills.
- Shadow: card `0 2px 10px rgba(92,84,66,.06)`; search box
  `0 6px 20px rgba(92,84,66,.10)`. Nothing deeper.
- Container max 1120px; mobile side padding 20px; reading width 760px
  (story), 520px (short text).
- Spacing on a 4px grid; sections breathe (28–36px apart on mobile, more on
  desktop). Grids collapse with `auto-fit, minmax(...)` rather than many
  breakpoints.
- Touch targets ≥44px; primary button 56px tall (52px inside search box).

### Motion

Colour, border and shadow transitions only, `.6s ease`. No transforms on
hover, no scroll reveals, no animation library. All transitions off under
`prefers-reduced-motion: reduce`.

### The scene (exception, owner 2026-12-23)

Every public and account page. The admin pages and the printed QR card do not use it and keep the
rules above. Source: `resources/css/scene.css`,
`resources/js/scene.js`; reference drawing: `design/serene-frontpage.html`.

- **One scene:** sky, banyan, misty tree line, water and grass behind the whole page. Drawn with
  code; no images, no library.
- **How much of it a page gets** (`mood` on `x-layouts.app`):
  - `full`: the home page only. Everything, with petals, fireflies and rain.
  - `quiet` (the default): reading pages. A low sky, leaves in the top corners, water at the end;
    leaf sprays at the sides from 1366px.
  - `calm`: a memorial page. As `quiet`, with no side leaves. The main portrait has the arch and wreath.
  - `still`: sign-in, account and form pages. As `calm`, and nothing sways.
  - `off`: admin.
- **Text on the sky:** long text sits on a soft panel (`glass sheet`). Short text may sit on the sky.
- **Four themes:** dawn, day, dusk, night, from the real sunrise and sunset. Colours are tokens
  under `.scene`; text keeps at least 4.5:1 in all four.
- **Motion allowed in the scene:** leaves sway, layers move with the scroll (parallax), blossoms open once.
  Only `transform`, `translate`, `rotate` and `opacity` move. All of it stops under
  `prefers-reduced-motion`, off screen and in a hidden tab.
- **Light on slow devices:** no blur, filter or mask effects; soft layers are small drawings, stretched.
  Leaves move 10 to 20 steps a second. A device that draws under about 30 frames a second
  keeps the picture and loses the movement (`.light`).
- **Sun and moon** stay fixed on the screen while the page scrolls and cross the sky with the
  clock. Below 1366px the moon dims once text scrolls over it.
- **A crescent** appears only as the real moon in its real phase, never as an ornament.
- **Portraits:** arch frame with a wreath of leaves and shiuli. Leaves never cover the face.
- **Type and corners:** headings are Noto Serif Bengali 600; panels are more rounded (up to 28px).
