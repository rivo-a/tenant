# Urbahan ad brief

For the videographer. What the product is, what to shoot, what never to put on screen.

---

## 1. What is being sold

Urbahan is the rent sheet and repair book for a rental property: every month a tenant owes is
on record at the rent that applied **then**, payments need a second person to approve them, and
every repair goes to a named staff member with a written trail.

One sentence for the voice-over: *"Every month a tenant stays is on the record, and every repair
has a name on it."*

Three proof points the ad must land, in this order:

1. **The arrears number is one number.** Dashboard and reports agree, because there is one calculation.
2. **Record, then approve.** The person who takes the money is not the person who says it arrived.
3. **Repairs go to a person.** The tenant sees the status; the caretaker sees their own queue.

---

## 2. Assets already captured

Desktop 1440 × 900 and mobile 390 × 844 captures live in `.kombai/tmp/shots/`:

| File | Use in the ad |
|---|---|
| `desktop-landing.png` | Opening hook (ignore-hero-safe area) |
| `desktop-register.png` | "Two fields to start" |
| `desktop-rooms.png` | The visual money shot — rent per room type |
| `desktop-dashboard.png` | Arrears + month calendar: the central claim |
| `desktop-payments.png` | Record a payment |
| `desktop-reports.png` | Reports agree with the dashboard |
| `desktop-maintenance.png` | Repairs inbox with assignee |
| `desktop-tenants.png` | Tenant records |
| `desktop-properties.png` | More than one building |
| `desktop-login.png`, `desktop-portal_login.png` | Sign-in beats |
| `mobile-*.png` | Phone hand-holds, cropped into device frames |

These are 1× captures for reference and mockups. **Re-capture at 2× for the final edit** (or send
the editor the pages and let them screen-record at 2560 wide) so the footage stays sharp when cropped
or zoomed.

---

## 3. Hard rules

- **No real tenant data.** The current database contains life-like names, phone numbers and amounts
  (`Kisakye Ronnie`, `Nkizi Cincia`, `sister`, `UGX 2,000,000`). Film against a seeded demo property
  ("Kiwatule Block B": 8 rooms, 3 tenants — one paid up, one a month behind, one three months behind).
  Never publish screenshots from a real landlord's account.
- **Never show the address bar.** `localhost/tenant-system/public/...` kills credibility instantly.
  Crop browser chrome or use a device frame.
- Light mode only, no dev tools, no error toasts, no empty states, no `UGX 0`.
- Amounts must look plausible for the market (UGX 250,000–700,000 for rooms; not round millions).
- No claim we cannot demo: no "collects mobile money automatically", no "sends reminders by itself",
  no "works offline". Reminders are prepared and sent by a person today.

---

## 4. The 30-second ad

Vertical 1080 × 1920 is the primary cut (WhatsApp status, TikTok, Reels). Landscape 1920 × 1080 for
YouTube and pitch decks. Burn in captions — most viewers watch with sound off.

| Time | Picture | On-screen text | Voice-over |
|---|---|---|---|
| 0:00–0:03 | Close crop of the rent sheet: room, months, ticks | *Rent. Months. Rooms.* | "Every landlord keeps this in their head." |
| 0:03–0:07 | Dashboard: arrears figure, then the tenant with "3 months behind" | *One number. Not a guess.* | "Urbahan keeps it on the record — every month, at the rent that applied then." |
| 0:07–0:12 | Rooms grid, rent per type; drag to rooms list | *Rent per room. Per month.* | "Rooms, tenants and rent — set once, and it bills from the day they moved in." |
| 0:12–0:18 | Payment recorded → switch user → approve → receipt | *Recorded by one. Approved by another.* | "The person who takes the money is not the person who says it arrived." |
| 0:18–0:24 | Repair with photo → assigned → caretaker's queue → closed | *Every repair has a name.* | "A leaking tap goes to a specific person, and the tenant sees it close." |
| 0:24–0:27 | Phone in hand, tenant screen: balance and receipt | *The tenant sees the truth.* | "No more 'let me check and get back to you'." |
| 0:27–0:30 | Logo on the landing page hero, CTA | *Urbahan · start with one building* | "Thirty days, one building. If the number doesn't match your book, you don't pay." |

Cutdowns: 15 s = beats 2, 4, 6 (one line each); 6 s bumper = beat 2 plus logo.

---

## 5. What to screen-record rather than screenshot

Three moments carry more weight moving than still:

1. Typing a room range (`A001-A008`) and the grid filling — proves speed.
2. Approving a payment and watching the arrears figure drop — proves the single calculation.
3. Moving a repair from *Assigned* to *Completed* and the tenant timeline updating — proves the loop.

Everything else can be stills with slow push-ins.

---

## 6. Shooting specs

- 1080 × 1920 (vertical) primary, 1920 × 1080 secondary; 30 fps, H.264, audio −14 LUFS.
- Keep text and faces out of the top 14% and bottom 20% (platform UI overlays).
- Two-second minimum per shot, never more than four; one idea per shot.
- Brand: slate/graphite surfaces, white cards, red only for arrears, emerald for paid. Don't introduce
  a new palette in the edit; pull colours from the product.
- Font on screen: same family as the product (Inter / IBM Plex Sans) so titles look native.
- Produce an English cut and a Luganda cut with the same picture.

---

## 7. Handover checklist

- [ ] Demo dataset seeded and screenshotted (reshoot at 2×)
- [ ] No real names, phones, receipts or property addresses anywhere in frame
- [ ] Address bar cropped; no `localhost`
- [ ] Claims checked against what the demo actually does
- [ ] English and Luganda captions
- [ ] 30 s, 15 s and 6 s versions delivered
- [ ] Raw captures archived so a re-edit doesn't need a reshoot
