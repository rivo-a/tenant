# Presenting and closing with Urbahan

A field guide: what to show, in what order, what to say at each step, how to answer the hard
questions, and how to ask for the money. Written against what the system actually does today —
including its limits, because over-claiming on a demo is the fastest way to lose a landlord who then
tries the thing you promised.

---

## 1. Positioning (memorise this, don't read it)

> **Urbahan is the rent sheet and the repair book for a rental property, kept properly.**
> It knows what each tenant owes for every month they have lived there, and it puts every repair on a
> named person with a written trail. The landlord sees the money; the staff see their jobs; the tenant
> sees the truth.

Why this framing wins: landlords in Kampala already run this system — in a book, on WhatsApp, and in
their head. You are not selling "software". You are selling the end of "let me check and get back to
you".

**30-second version for a corridor conversation:** "Every month a tenant stays, the system adds what
they owe at the rent that applied then — so a rent increase never rewrites March. Payments get recorded
by one person and approved by another, and when a tap leaks it goes to a specific caretaker who marks
it done. Do you want me to show you on your own building?"

---

## 2. What you can honestly claim (and the proof to show)

| Capability | What it means to the client | Where you prove it on screen |
|---|---|---|
| Billing from move-in, month by month | "Nobody argues about how many months" | Dashboard arrears card → tenant row |
| Rent changes never rewrite history | Rent rises don't create fake arrears | Reports → tenant ledger, past months unchanged |
| Negotiated rent per tenant survives room changes | Discounts don't silently vanish | Rooms → edit a room rent, tenant keeps their figure |
| Pending ≠ collected | You don't count money you haven't verified | Verification queue shows pending separately |
| One person records, another approves | Stops the classic "I already paid you" | Payments → confirm; a collector cannot approve their own |
| Repair goes to a named person | No group-chat promises | Assign form → staff member's own queue "My tasks" |
| Assignee moves it, tenant is informed | The loop closes without a phone call | Tenant portal → maintenance timeline |
| Tenant self-service | Fewer calls: balance, receipts, statements, alerts | Portal → statement, receipt, notifications |
| Checkout settles arrears then closes the portal | No ex-tenant keeps seeing the building | Tenant exit screen |
| Everything is written down | "Who changed this?" answered | Audit log with actor and business |
| One landlord's data is walled off | Safe to host several landlords | New landlord sees zero foreign room types or tenants |
| Works on a phone | Tenants will actually use it | Open the portal on your own phone in front of them |
| Fast | Not another waiting game | Pages render in tens of milliseconds; gzip on |

Current measured numbers you may quote: server render of public pages **11–40 ms**, admin pages
~0.5 s end-to-end on a laptop, and **gzip cuts page weight by ~75–82%** (login 7.3 KB → 1.8 KB,
stylesheet 60 KB → 10.7 KB).

---

## 3. The demo, in order (12 minutes, never deviate)

Set up first: one property with **6–8 rooms**, three tenants with different situations (one paid up, one
one-month behind, one three months behind), one open repair, and one recorded-but-unapproved payment.
Never demo on an empty account.

1. **Landing page (30 s).** "This is what a landlord sees before signing up." Do not read the page.
   Ask instead: *"How many rooms are you collecting for right now?"* — their answer sets the pitch.
2. **Sign up and name the property (90 s).** Create the account live, name their actual building.
   Say: "This is the only paperwork. One property, then rooms."
3. **Rooms (90 s).** Create a room type, then add `A001-A008`. Say: "Eight rooms in one line, one rent
   figure — and notice you cannot see any other landlord's templates. That is not cosmetic; it is why
   you can safely keep your ledger here."
4. **Tenant (90 s).** Add a tenant to a room. Point at the temporary password: "They sign in with their
   phone number. No app store, no email needed."
5. **The rent sheet (2 min — the centre of the demo).** Dashboard arrears, then Reports for the same
   tenant. Say: "Same number in both places, because there is one calculation. Most systems, and most
   books, disagree with themselves by month three."
6. **Record and approve a payment (90 s).** Record as one user, approve as another. Say: "The person who
   takes the money cannot be the person who says it arrived. That is your protection against both
   mistakes and dishonesty."
7. **The repair (2 min).** Open the tenant's request with a photo; assign it to a staff member; switch to
   that staff member's **My tasks**; move it to *Completed* with a note; show the tenant timeline.
   Say: "The tenant stops calling you. The caretaker has one queue. You have a record."
8. **Checkout (45 s).** Try to close a tenancy with arrears: it refuses until you acknowledge the
   balance, then it revokes portal access. Say: "Ex-tenants keep logging in everywhere else."
9. **Audit log (30 s).** "Every change, by whom, in which business."
10. **Their phone (30 s).** Hand it over. Do not narrate.

**Demo discipline:** never open a screen you cannot explain in one sentence; never let them drive
before step 8; if something breaks, say "that is my test data" and move to the next step — do not
debug on stage.

---

## 4. Match the pitch to the buyer

**A. Owner with 10–40 rooms (one or two buildings).** Cares about: who owes, how much, what to do about
it. Pitch the arrears sheet and the reminder quoting the same figure. Price anchor: less than one
month's rent for the whole block per year. Close on: "Start with this one building this month."

**B. Property manager / agent running several landlords.** Cares about: accountability of staff and
tenant complaints. Pitch staff accounts, per-business isolation, the assignee queue and the audit log.
Price anchor: per door per month, with a floor. Close on: "Put your two biggest buildings in for 30
days and compare the arrears you recover."

**C. Institutional / NGO / diaspora owner.** Cares about: controls, reporting, continuity, no surprises.
Pitch role separation, checkout controls, CSV export for their accountant, audit trail, and the fact
that the data is a single portable file they own. Ask about procurement early — they will need
invoices, a contract and a data-processing answer.

---

## 5. Benefits, in the client's language

- **Cash in, faster.** The overdue list is the first thing you see each morning, with months behind and a
  balance you can quote in a reminder without checking.
- **Disputes end.** One calculation, used by the dashboard, the report, the reminder and the tenant's own
  statement.
- **Staff accountability without suspicion.** Recording and approving are separate roles; every action is
  attributed.
- **Repairs stop vanishing.** Each issue has an owner, a state and a history.
- **Tenants stop calling.** Balance, receipts, statements, alerts and repair status are self-service.
- **You can hand over.** Charts and exports for an accountant or a partner; a business-by-business wall
  so one manager cannot see another's numbers.
- **It runs where you are.** Phone-first, no app store required, works on modest Android devices.

---

## 6. Closing: the actual ask

Three closes, in increasing commitment. Use the one the conversation has earned.

**Close 1 — the 30-day pilot (default).** "Put one property in for thirty days. If the arrears figure
does not match your book by the end of it, you don't pay." Terms: one property, up to 40 rooms, you
enter the rooms and tenants (I do it with you), one training session for staff, no card details.

**Close 2 — the paid start.** "Two buildings, twelve months, invoiced quarterly." Include onboarding
(room and tenant import), staff training, and a named support contact.

**Close 3 — the operator deal.** For an agent: per-door pricing with a floor, plus a one-off setup fee
that covers import, training and their first month of support.

### How to price (structure, not a magic number)

1. Compute their **recoverable arrears**: take the three-months-behind tenant and the one-month-behind
   tenant — the pilot is usually justified by collecting one of them.
2. Price at **10–20% of realistic monthly recoverable cash**, or **one month's rent per 12–15 rooms per
   year**, whichever is higher. Adjust for support expectations, not for the software.
3. Always quote **per building**, never per feature. "Per room type template" is a developer's unit;
   "this block" is theirs.
4. Never discount the setup fee — reduce scope instead (fewer buildings, no data import).

### Pilot success criteria (write these into the pilot agreement)

- Arrears figure agrees with the client's own book within one month.
- Every payment in the pilot has a recorder and a separate approver.
- Every repair raised in the pilot has an assignee and a closing note.
- Tenant logins issued for at least 70% of occupied rooms.

When those four are met, the renewal conversation is arithmetic, not persuasion: "You recovered
X this month; the system costs Y."

---

## 7. Objections, answered plainly

| They say | You say |
|---|---|
| "Excel is free." | "Excel does not know that rent changed in August or that this tenant paid for June. Your book already has that knowledge; Excel makes you retype it." |
| "My tenants won't use it." | "They use WhatsApp. This is a phone number and a password — no app store. The pilot tells us in two weeks; that is one of the success criteria." |
| "Is my data safe?" | "Each landlord's data is walled off at the query level, not just hidden in the menu. Everything is written to an audit log with who did it. Your data is one file you own and can take away." |
| "What if the internet goes down?" | "The landlord side needs a connection; there is no offline mode yet. The pilot will show you whether that is a real problem in your building." |
| "SMS costs?" | "SMS is billed by the provider, at their rate. In-app alerts to the tenant are free; the SMS is for people who will not log in." |
| "Can it take mobile money directly?" | "Not today. It records and verifies payments; the money still lands in your account the way it does now. That is deliberate — the verification step is what protects you." |
| "Who else uses it?" | "You would be an early client, which is exactly why the pilot terms are generous and why your feedback shapes the product." |

---

## 8. Do not claim these (they are not built)

- Online payment collection or mobile-money integration.
- Automatic scheduled reminders (reminders are prepared and sent by a person today).
- Multiple branches across separate servers; today it is one application and one database.
- Native iOS app, or an Android build you have signed and published (the wrapper exists and builds via CI;
  signing and store listing are still to be done).
- Leases with a full billing schedule workflow, or automated late fees.

If they ask for one of these, the answer is: "Not in this version. I can quote it separately." That
sentence has closed more deals than any promise.

---

## 9. Pre-demo checklist

- [ ] Demo account seeded: one property, 6–8 rooms, three tenants (paid / one month behind / three
      months behind), one open repair, one pending payment.
- [ ] Site reachable over HTTPS or on the LAN, and opened once so OPcache is warm.
- [ ] Your phone signed in to the tenant portal, with one maintenance photo ready.
- [ ] Screenshots of the dashboard and tenant portal saved offline, in case the venue's network fails.
- [ ] Gzip confirmed (`curl -I -H 'Accept-Encoding: gzip'` → `Content-Encoding: gzip`).
- [ ] A printed one-page summary of the pilot terms, so the ask does not depend on memory.

---

## 10. Follow-up email (send within two hours)

> Subject: Kiwatule Block B — the rent sheet we built on Tuesday
>
> Hello [Name],
>
> Here is what we set up: [X] rooms in [Property], [Y] tenants, and the rent sheet starting from each
> tenant's move-in date. Your arrears figure is [amount], which matches what we counted together.
>
> The pilot I proposed: this property only, thirty days, no card details. If the figure does not agree
> with your book at the end, you do not pay. If it does, we agree the annual figure in that meeting.
>
> Two things I need from you: the tenant list as you keep it today, and thirty minutes with whoever
> handles repairs so they see their own queue.
>
> [Your name] · [phone]

---

## 11. After the close: what to actually do on day one

1. Import rooms first, then tenants — the order matters because a tenant needs a room.
2. Create staff accounts before training, so the "My tasks" screen is not empty during the session.
3. Send every tenant their temporary password the same day; logins decay fast if left for a week.
4. Book the thirty-day check-in on the calendar before you leave the building.
