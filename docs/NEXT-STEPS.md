# NEXT-STEPS.md - what the next developer / AI agent should do

Last updated: 13 Dec 2026, 6:40 pm (Nairobi), by Town assistant (Nestor). Read this first, then the top of [HANDOVER.md](../HANDOVER.md) and [AGENTS.md](../AGENTS.md).

**This repository is public.** Never write the staff login address, passwords, API secrets, Google/Bing account security details or customer phone numbers here.

## 1. Where things stand

| Component | Live version | Notes |
|---|---|---|
| Plugin `nura-experience/` | **1.148.0** live (13 Dec, verified) | Zips are built from `main`. | Zips are built from `main`. |
| Parent theme `nura-beauty/` | 1.161.50 | Unchanged since 28 Nov. |
| Child theme `nura-beauty-child/` | 1.0.2 (active) | Unchanged. |
| Branch `release-1.145.4` | not released | Six backdated till sales; waiting for the owner's product list (see 3.1). |

What 13 Dec delivered (details in HANDOVER, newest first):
- **Accounts / books:** plugins 1.145.0-1.145.3 (Accounts page and Excel redesign, Monthly business report, staff float in the book, "Shop M-Pesa number" and "Owner's own money" payment methods, Paystack payout and till-correction categories, 21 website orders moved to the till, one-time till reconciliation entries). Owner-entered in NURA Desk: RV-0009 to RV-0012, PV-0118, PV-0014 to Owner's own money, PV-0060 split. Books till 55,408.98; the Accountant's book balances (debits = credits 749,954.52). Reconciliation to the statement (70,978.98) is in the owner's Town workbook "NURA Till Reconciliation 1 Nov - 12 Dec 2026" (not in this repo - customer payment data).
- **Search / AI visibility:** read-only audit [docs/SEO-AUDIT-2026-12-13.md](SEO-AUDIT-2026-12-13.md); plugin 1.146.0-1.146.2 Phase 1 fixes (Curly wigs filled and indexed, retired product redirects + auto-redirect for deleted products, archive Product schema removed - the source was Rank Math's ProductsPage graph, priceValidUntil, robots rules for ?nura_bundle= / ?tryon=, bundle link is a POST button, crawlable "popular styles and guides" link band). Bing Webmaster verified (import from Search Console), sitemap submitted, Rank Math Instant Indexing (IndexNow) auto-submits Products, Pages and Posts. FAQ Lipa Mdogo Mdogo deposit corrected to 50%.

## 2. Waiting on Google (check, do not redo)

| Item | Started | Status 13 Dec 6:40 pm | When to check |
|---|---|---|---|
| Search Console > Pages > Not found (404) validation | 13 Dec | Pending 33, Failed 0 | From ~20 Dec; Google can take up to 28 days |
| Search Console > Product snippets > "Either offers, review, or aggregateRating should be specified" | 13 Dec | Pending 12, Passed 0, Failed 0 | Same |
| Bing sitemap (sitemap_index.xml) | 13 Dec | Processing | Same |

If an item fails: open it, run URL Inspection > Test live URL (always with LiteSpeed cache purged for that URL first - a cached copy made the first Product-snippets validation fail), fix, and restart validation. Also retry **Request indexing** for /brand/nura-beauty/ (Google returned an error on 13 Dec) and request indexing for Curly wigs, Jerry curl wigs, Human blend wigs, /best-wigs-in-kenya-buying-guide/ and /buying-wigs-in-nairobi-guide/.

## 3. Waiting on the owner

1. **Six till sales (branch `release-1.145.4`):** products, quantities and prices for UKKTQ8J93N Joy Mutheu 900 (20 Nov), UL1D54DNHU Jacinta Mwangi 400, UL1JU3WRY2 Carizone Omondi 5,000, UL1J43XQDQ Terry Ngugi 5,500, UL1R53XC1L Hadassah Ngaii 4,500 (all 1 Dec), UL5GY4MTA5 Nancy Kungu 500 (5 Dec). Fill `fix_1454_sales_list()` in `class-nura-desk-accounts.php` on that branch, bump to the next free version (1.146.x+ or 1.147.0 - main is already 1.146.2), test offline, merge, zip. The update does nothing until every sale has products whose prices add up.
2. **Till payments to Leonora:** UKN5Q435QW 700 (23 Nov) and UL25Q58N45 530 (2 Dec) - category to confirm, then a payment voucher each, Paid by M-Pesa.
3. **Shop M-Pesa number at (150):** check that phone's statement for 5-9 Dec; if it was a top-up, record Owner capital in 150, Paid by Shop M-Pesa number, 9 Dec.
4. **#2573 Esther 2,500** was booked as cash (assumption, PV-0114) - change Paid by if it went elsewhere.
5. **Catalogue matches** for four custom items (Bob colour 33, Bob straight piano, Tint, Mousse) - owner to choose; **PV-0111** 5,800 unidentified stock wig; Deepwave supplier name.
6. **Buying prices:** 21 December items (48 all-time, KSh 68,649 of sales) have no buying price, so profit is overstated (NURA Desk > Accounts > Profit by product).
7. **Prepaid rent 44,000:** months not set on the Accounts page.
8. **Wig Installation test booking** the owner paid online was not found - order number or M-Pesa code needed.
9. **Google Business Profile - partly applied 13 Dec (description, delivery wording, 15 products, first post, review link; see HANDOVER 8:10 pm). Still needs the owner's answers: holiday hours, attributes, opening date, service area, VIP At-Home price; plus real photos and the weekly posts.** Original note: a ready-to-paste update pack (Town document, not in the repo) needs the owner's confirmation of holiday hours, attributes, service area and the VIP At-Home price before it is applied. Then post weekly from 14 Dec.

## 4. Ready to build next (no owner input needed)

Priority order from the audit (Phase 2-4 in docs/SEO-AUDIT-2026-12-13.md):
1. **GA4 measurement - code DONE in plugin 1.147.0 (13 Dec, see HANDOVER); left: link Merchant Center to GA4 in the owner's Google account and confirm the events in GA4 after install.** Original item: `view_item` with item data on product pages (GA4 shows 0 items viewed vs 95 add-to-carts), fire `installation_booking` on the booking confirmation (key event receives no data), fix UTM tags on emails/cards (sources like "card / (not set)", "3Dnura_="). Theme `inc/nura-ga4-events.php` is the place. Link Merchant Center to GA4 (owner's Google account, browser).
2. **Content for target searches:** one strong page per intent with a 40-60 word direct answer, KSh price table, real photos and FAQs - wig installation Nairobi, wig care (human hair + fibre), bob, pixie, bone straight, body wave, jerry curl category copy, Pure Human vs Semi Human comparison. Real facts and prices only.
3. **Schema blueprint items - DONE in plugin 1.148.0 (13 Dec): Maps sameAs, business as author, en-KE, installation Service on /installation/, wig glossary. Still open: named stylist authors (need names + consent) and VideoObject (need videos).** Original item: one shared business @id with sameAs incl. the Google Maps profile and hasMap; Wig Installation as a Service (not only a Product); guides as Article with a named stylist author and dates; hair-type glossary (DefinedTermSet); JSON-LD inLanguage en-KE instead of en-US; VideoObject when videos exist. No ratings except from real reviews.
4. **Sign-in follow-ups:** theme 1.161.50 `inc/nura-security.php` section 8 masks every failed sign-in (including lockout) as "Invalid login details" - show the real lockout message and restore the anti-bot fields on My Account (offered, not built). Registration still reveals whether an email is registered. Untested live: emailed sign-in codes, the generic error, the silent lost-password reply, password needed to turn off two-step.
5. **Till quick buttons** for Installation, Styling, Flat iron and Tonging using the real service products (from docs/ACCOUNTS-REDESIGN.md).
6. **Housekeeping seen in wp-admin:** Rank Math SEO notice to redirect the trashed product /product/wig-type-and-colour-to-confirm/; one plugin update waiting; Contact Form 7 update needs a newer PHP; 17 low-stock products; 1 order awaiting processing.
7. **Make this repository private** (owner decision) - the operations log contains customer names.

## 5. How to work here (short)
- Release method, one-time migrations and business rules: [PROJECT-STATUS.md](../PROJECT-STATUS.md) and [AGENTS.md](../AGENTS.md).
- Verify live with a cache-buster (`?v=<random>`) - LiteSpeed serves cached copies; purge a URL before asking Google to re-test it.
- Bookkeeping day-by-day detail: [docs/operations-log-2026-12.md](operations-log-2026-12.md). Accounts design: [docs/ACCOUNTS-REDESIGN.md](ACCOUNTS-REDESIGN.md).
- Every change goes into HANDOVER.md as a dated "UPDATE" section at the top, plus this file's tables.
