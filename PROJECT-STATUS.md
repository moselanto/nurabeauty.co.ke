# NURA Beauty - project status and next steps

Last updated: 13 Dec 2026, 6:40 pm by Town assistant (Nestor). **Next steps: [docs/NEXT-STEPS.md](docs/NEXT-STEPS.md).** Read this first, then `HANDOVER.md` (version table, release rows, session log) and `README.md`.

## Live versions
| Component | Version | Notes |
|---|---|---|
| Theme `nura-beauty/` (parent) | **1.161.50** (28 Nov; GA4 Google tag loads immediately, only the Ads AW- loader stays delayed; commit eaf05cb) | Child theme `nura-beauty-child` is the active theme. Always upload the parent with "Replace current with uploaded". |
| Plugin `nura-experience/` | **1.146.2** (live since 13 Dec; **1.147.0** GA4 view_item / installation_booking / UTM clean-up live 13 Dec; **1.148.0** structured data (Maps sameAs, en-KE, Service, glossary) built 13 Dec, to install). 1.145.x Accounts redesign, staff float, shop-number / owner's-money payment methods, till reconciliation entries; 1.146.0-1.146.2 Phase 1 search fixes (see docs/SEO-AUDIT-2026-12-13.md). Unreleased branch `release-1.145.4` (backdated till sales). | NURA Desk back office, WhatsApp orders, AI stylist, bookings, accounts/P&L, M-Pesa statement, Stock, staff sign-in, customer sign-in hardening. Books balance (13 Dec). |

## How a release is done (the working method)
1. Edit in the repo, run `php -l` on every changed file.
2. Bump the version in two places: theme `functions.php` (`NURA_VERSION`) + `style.css` (`Version:`); plugin header + `NURAX_VERSION`.
3. Update `HANDOVER.md` (version table, release row, previous row's "(this commit)" -> sha, session log row) and `README.md` badges.
4. Commit to `main`, zip the folder (`nura-beauty/` or `nura-experience/` at the zip root), upload in wp-admin, then LiteSpeed Cache > Purge All.
5. Verify live with `curl -A "Mozilla/5.0" "<url>?v=$(date +%s)"` (cache-buster).
6. Data changes ship as **one-time migrations** in the theme: run on the first wp-admin load by an admin, guarded by an option, with a log shown on Tools > NURA images. Never run twice; to re-run, delete the `*_done` option.

| Migration file | Option guard | What it did |
|---|---|---|
| `inc/nura-hair-types-2026.php` | `nura_ht_2026_done` | Hair Type attribute per product, two renames, product text, hair categories |
| `inc/nura-site-words-2026.php` | `nura_sw_2026_done` | Hair-type wording on 32 published pages/posts, Human Blend Wigs category |
| `inc/nura-audit-fixes-2026.php` | `nura_af_2026_done` | Product SEO titles/descriptions, leftover product text, local attributes, links to deleted products |
| `inc/nura-audit-fixes-2026.php` | `nura_inst_2026_done` | Installation price list theme_mod + 'installation from KSh 1,500' -> 1,000 on pages |
| `inc/nura-audit-fixes-2026.php` | `nura_svc_2026_done` | All service prices on pages/posts and Rank Math meta |

## Business rules (do not break)
- **Stock (owner, 14 Nov 2026): nothing goes out of stock by itself.** The shop keeps samples to see the trend; suppliers are on standby, so customers can order any quantity even when 1-2 are in the shop. Only staff 'Stop selling' on NURA Desk > Stock shows an item as Out of stock (plugin 1.111.0). Shoppers never see 'N in stock' text (1.111.1).
- Real reviews, prices, clients and photos only. Never invent anything.
- **Bookings (owner, 14 Nov 2026):** any time the shop is open; before 8:00 am +KSh 1,000 paid in advance; 50% deposit (min KSh 500); late and someone is being served = wait, deposit non-refundable; no-show = non-refundable.
- Delivery wording: same-day Nairobi delivery; **same-day dispatch countrywide** (never "1-3 days").
- Hair types (owner, 13 Nov 2026): **Pure Human** = 100% human hair. **Semi Human** = human hair mixed with good-quality fibre; low heat is fine. **Human Blend** = Bob Wavy only, its own label, no extra definition; low heat is fine. **Luxury Fibre Bone Straight Frontal** (274) and **4x4 Luxury Bone Straight Closure Wig** (251) state no hair type. The product-to-type map is `nura_ht_map()` in `inc/nura-hair-types-2026.php`. Semi Human is now the cheapest tier; do not write "fibre is the cheapest".
- Categories: `human-hair-wigs` = Pure Human Wigs, `human-hair-blend-wigs` = Semi Human Wigs, `human-blend-wigs` = Human Blend Wigs (Bob Wavy), High Fibre = only 274. Slugs never change.
- Care products returns: unopened, original packaging, within 48 hours; opened care products can't be returned (hygiene).
- Product slugs never change on renames (Rank Math follows titles). Old supplier names live in `nura_pai_alt_names()` (schema alternateName, llms.txt).

## Done (13 Dec 2026)
- **Accounts (plugin 1.145.0-1.145.3):** Accounts page cards + Downloads, Monthly business report, Accountant's book "Read me first", staff float in the book, payment methods "Shop M-Pesa number" (1025) and "Owner's own money" (3000), Paystack payout and till-correction categories, 21 website orders moved to the till, one-time till reconciliation (58 vouchers re-tagged, opening balance, payouts, corrections). Books balance; till 55,408.98 in the books vs 70,978.98 on the statement - the gap is the unbooked items listed in docs/NEXT-STEPS.md section 3.
- **Search (plugin 1.146.0-1.146.2):** audit in docs/SEO-AUDIT-2026-12-13.md; Curly wigs indexed (3 products), retired product redirects, archive Product schema removed, priceValidUntil, robots rules, bundle button, popular-links band. Bing verified + IndexNow for products. Search Console validations for 404s and Product snippets started (pending).
- **Business rule (owner, 13 Dec):** Lipa Mdogo Mdogo = **50% deposit**, balance within 1 or 2 weeks, wigs from KSh 7,000 (FAQ corrected). Pay on delivery (cash or M-Pesa) only within 5 km of Nairobi CBD.

## Done (9-10 Dec 2026)
- **Security (plugin 1.139.0-1.140.0):** the 8 Dec commit had dropped the staff sign-in module from the loader; restored. My Account: one generic login error, silent lost-password answer, password needed to turn off two-step, other devices signed out on password change, "Email me a sign-in code" for customers. All checked live. Staff login address: see NURA Desk > Settings > Staff sign-in (not in this repo);
- **Books 1-10 Dec:** orders #2642-#2660 and vouchers PV-0053 (corrected), PV-0064-PV-0094, RV-0001 entered and checked against the till statement (1 Nov-9 Dec). Plugin 1.141.0 adds "Cash deposited to the till". Full detail and open lines: docs/operations-log-2026-12.md.

## Done (27-28 Nov 2026)
- **Staff sign-in (plugin 1.137.0-1.137.1):** authenticator app required for administrators and shop managers; private login address. 28 Nov: address changed from [staff login address - not in this public repo] to a random one (kept out of this public repo; owner has it, e-mailed to admin_email). Old address, /wp-login.php and /wp-admin/ return 404 signed-out. Only staff account: `moses` (admin), app set up; no shop managers yet. Emergency switches: `NURAX_LOGIN_SLUG_OFF`, `NURAX_STAFF_2FA_OFF` in wp-config.php.
- **M-Pesa statement charges (plugin 1.138.0, installed 28 Nov):** the charges card now adds up all M-Pesa charges vouchers in the statement period (Paystack/card/bank fees excluded). 11-28 Nov statement: green, KSh 449.35 in PV-0049 + PV-0061 + PV-0062 + PV-0063.
- **Books 26-27 Nov:** orders #2609-#2619, vouchers PV-0055-PV-0063 (see docs/operations-log-2026-11.md).
- Speed/analytics 27-28 Nov: block-cart script trim, contrast fixes, Add to Bag black and gold, one Google Ads loader (1.137.2), GA4 tag immediate (theme 1.161.50). Check GA4 sessions vs Search Console clicks in the week after 28 Nov.

## Done (16 Nov 2026)
- **Booking hours (owner confirmed 16 Nov): Mon-Sat 9:00 am-7:30 pm, Sunday closed.** NURA Desk > Settings saved: First slot 09:00, Last slot 19:00, Early booking before 08:00 (unchanged; only applies to special early bookings), open days Mon-Sat, Sunday closed. Settings only, no code release.
- **Phone speed (jQuery/WooCommerce/theme JS, 14 Nov request) - closed, no new release needed.** Theme 1.161.9-1.161.18 (head-CSS sizing, content-visibility for drawers/footer/below-fold cards, deferred overlap check) already brought mobile TBT to 0 ms. Removing jQuery/WooCommerce scripts was not attempted: it would risk cart, checkout, My Account and the WhatsApp order pop-up for no measurable gain.
- **PageSpeed Insights 16 Nov (pagespeed.web.dev, Lighthouse 13.6; API quota exhausted, sandbox Chrome cannot start):** all targets met, desktop guide test now runs.

  | Page | Mobile | FCP / LCP | TBT | CLS | Desktop | Desktop CLS |
  |---|---|---|---|---|---|---|
  | `/` | 99 | 1.1 / 2.3 s | 0 | 0.006 | 100 | 0.046 |
  | `/shop/` | 100 | 1.1 / 1.1 s | 0 | 0 | 100 | 0.002 |
  | `/product/bob-wig/` | 95 | 1.1 / 2.9 s | 0 | 0 | 100 | 0.001 |
  | `/hd-lace-vs-transparent-lace/` | 96 | 0.9 / 2.7 s | 0 | 0 | 100 | 0 |

## Done (11-14 Nov 2026)
- **Book of Accounts (plugin 1.112.0, 14 Nov):** NURA Desk > Accounts > "Book of accounts" downloads a double-entry workbook: Cover (period dates drive every formula), Profit or loss (IAS 1, comparative), Financial position (balance check), Cash flows (IAS 7 direct, agreed to cash), Trial balance, General journal (manual rows picked up automatically), Chart of accounts, Sales register, Unpaid orders, Notes. Code: `includes/class-nura-xlsx-book.php`, `NURAX_Desk_Accounts::book_data()`. "Sold - record payment" asks method, M-Pesa/bank code (duplicate codes refused) and date paid (`_nura_paid_method`, `_nura_paid_ref`, `_nura_paid_on`). Paid WhatsApp orders not billed through the till now count as WhatsApp sales.
- Theme 1.148.0 + plugin 1.111.3 installed 14 Nov, NURA Desk newsletter delay 12 -> 4 s, Purge All. Desktop logged-out: WhatsApp pop-up OK on all 14 categories + Human Hair Bob, product pictures load, menus open. Newsletter bar shows an inline e-mail form and does not open the Join The House pop-up (footer button does) - to fix. Phone checks and PSI not yet re-run (PSI API daily quota hit).
- **NURA Desk > Stock (plugin 1.110.0, 14 Nov):** On shelf / Reserved / Available per wig and colour, owner-named stock places, stock changes with a required reason, stock-take, moves, full history, CSV downloads; WhatsApp orders reserve when placed, come off the shelf when paid, go back when cancelled. Owner installed and tested a website order, a till sale and a WhatsApp order. Stock plan, opening stock register (v4.1, making cost KES 85,375) and data: moselanto/NURA_STOCKS.
- Care product photos and short descriptions (9 products); glue remover rename; short titles without ml (12 products).
- Lace Tint is a variable product with 3 shades.
- Checkout: "Pay on delivery (cash or M-Pesa)", "Studio pickup (free)", totals no longer go blank while delivery recalculates (1.129.2).
- AI/search visibility: brand, descriptions, per-product Q&A, llms.txt, "Where can I buy ... in Kenya?" questions (1.126.0-1.129.3).
- Sharper photos: sharpened quality-86 WebP for every product image, also used in shop cards (1.130.0).
- Hair types Pure Human / Semi Human / Human Blend across products, categories, guides, FAQ, price page, Swahili pages (1.131.0-1.132.0).
- WooCommerce > Ask for reviews: one row per paying customer, opens WhatsApp with per-product review links, records the date (plugin 1.109.0).
- Prices: Luodais Wig Serum (renamed from Wig Repair Serum) KSh 400; CSCR Lace Melting Spray KSh 1,000 (all 4 options).
- Google Merchant Center (account 5874670354, login nurabeautyke@gmail.com): free listings on, site verified, 132 product entries approved, Kenya shipping set, return policy "Standard for Kenya" saved 13 Nov (Google review up to 10 days).
- Service prices (1.134.0-1.135.0), the same on every page, FAQ, schema and Google snippet: installation KSh 1,000, half up half down 1,500, tonging 800, flat ironing 500, revamp 1,500, bridal styling 3,500, colouring 2,500-3,500 (human hair only), re-lacing/repair 2,000. Source of truth: `nura_services()` in inc/nura-services.php and theme_mod `nura_inst_services`.
- Google Business Profile (login nurabeautyke@gmail.com), 13 Nov 2026: services and prices edited to match the banner. Wig Installation KSh 1,000; Tonging KSh 800 (renamed from Wig Styling & Restyle); Wig Colouring price field "From KSh 2,500" with KSh 2,500-3,500, human hair only, in the description (Google has no range field); Wig Wash & Revamp KSh 1,500; Wig Re-lacing & Repair KSh 2,000; added Half up half down KSh 1,500, Flat ironing KSh 500, Bridal styling KSh 3,500. **Status at 20:35 EAT 13 Nov (second check): still pending Google review.** There is one "Your edit is pending review" notice for the whole panel, no service shows "rejected" or "not approved", and all 8 values are saved. Public Search and Maps show no Services menu; Maps has only the Overview, Reviews and About tabs. This was checked while signed in, with personalization off, because no fully signed-out check was possible.
- Full-site audit 13 Nov (131 URLs, 47 internal links, 292 images): no PHP errors, no broken images, valid JSON-LD. Fixed old hair words in product SEO titles, leftover product text, 6 links to deleted products (301 redirects + guide links rewritten), 3 missing meta descriptions (1.133.0).

## Booking form closed days (fixed 16 Nov, theme 1.161.20)
- The form reads open days from NURA Desk > Settings (`appt_days`, printed as `data-open-days` on `[data-nura-book]`). Time is disabled until a date is picked ("Pick a date first"); picking any unticked day (Sunday today) clears the date and keeps Time disabled. Code: `nbSync()` in `assets/js/main.js` and `main.min.js`. Settings changes need LiteSpeed Purge All, because the open days are in the cached page.
- The "Before 8:00 am: KSh 1,000 extra" line only shows when a slot before "Early booking before" exists (none now: first slot 9:00).
- Server side (plugin, unchanged): `stylist-booking` refuses a time not in `NURAX_Desk_Appts::slots( $date )` and refuses closed days (`nurax_closed`, 409) before anything is saved. Live `/wp-json/nurax/v1/slots?date=2026-11-22` returns `closed: true`. Not tested with a live POST.
- Theme 1.161.21: a visible message under the date field (`[data-nb-closed-msg]`) shows "We are closed on Sundays. Please pick another day." (or the matching day) for any unticked day, and hides again when an open day is picked. It no longer depends on the browser pop-up.

## Pending - owner input needed
0. **Till statement lines still unclassified (Dec books):** 11 money-in lines (3 small owner top-ups, Weddy Gituma 300, Co-op/Joy Mutheu Kingoo 900, Jacinta Mwangi 400, Carizone Omondi 5,000, Terry Ngugi 5,500, Hadassah Ngaii 4,500, Ochieng' Atieno 1,000, Nancy Kungu 500), 3 money-out lines (owner settlement 400 on 11 Nov, Leonora Makena 700 on 23 Nov and 530 on 2 Dec), and order #2573 (how the 2,500 closure was paid). Owner will answer one by one. Table: docs/operations-log-2026-12.md section 3.
0. **Order #2585** (26 Nov, KSh 1,000 cash installation, no name, entered 10:25 am): not a duplicate of #2609/#2610 on the records (M-Pesa 26 Nov receipts = exactly the five M-Pesa orders), but staff should confirm it was a real cash sale.
0. **Cart page**: switch to the classic cart shortcode to drop the React/block stack (mobile PSI 76)? Owner decision.
0. **Referral programme** branch `referral-programme` unreleased: needs three owner decisions and a version above 1.138.0.
1. **Checkout totals on a phone**: the "updating..." fix (1.129.2) is not yet confirmed by the owner.
2. **New wig photos (1200 px or larger)**: softest originals are Human Hair Bob, Bob Wavy, Latisha Sensational Headband, 12 Inch Jerry Curls, Loose Wave Frontal, Luxury Body Wave, Minky Headband. Two care images are only 680 px (Texture Spray `2026/11/2-3.jpg`, Melting Spray `2026/11/cscr-1.jpg`).
3. **October orders**: most were marked Test, so revenue shows KSh 0; one cash-on-delivery order (#1777, KSh 8,800) and 13 WhatsApp orders (KSh 58,410) are unpaid. Mark real ones as paid in NURA Desk > Accounts; they then appear in Ask for reviews.
4. **Customer reviews**: start asking from WooCommerce > Ask for reviews (only 1 paid customer listed today).
5. Business decisions: Apple Business Connect (certificate still shows old Imenti House address), Bing Places, paid directories, missing colour photos for some options, two-factor login for admin accounts.

## Next for the developer/agent
- Stock (14 Nov): tracking on for 9 colours only (22 pieces: LWF Black 5, Burgundy 2, 33 4, Red Wine 2, 30 1; 4x4 closure C199J 2, Black 2, C33 2; Bone Straight Black 2); everything else stays 'In stock' untracked. Opening buying prices loaded. Test order #2361 cancelled. Both known gaps fixed in 1.110.2 (test order #2363). Stock places: only 'Studio' (owner, all stock at the Studio). Draft products with stock and buying prices, prices blank: Bob Amanda #2364 (Black, 33), 2x2 Negatron Closure #2367 (1/30), LWF #364 colour 2/30 var #2369 (disabled). Stock tab On shelf 26. Prices set 14 Nov: Bob Amanda Black/33 KSh 4,000, Negatron 1/30 KSh 1,800 (both still Draft), LWF 2/30 KSh 3,500 (enabled, live). Waiting on owner: real photos + details for Bob Amanda and Negatron, then publish; the 6 unmatched stock lines (Bob Amanda, Empress, Wonderful Frontal, 2x2 Negatron, LWF 2/30) stay off the website until the owner decides. Further stock work is planned in moselanto/NURA_STOCKS (PRD.md, HANDOVER.md).
0. Google Business Profile: re-check the services panel after 14 Nov. Confirm the "pending review" notice is gone and nothing is rejected. Also check whether a Services menu now shows publicly on Search/Maps; if one shows, confirm the 8 prices match `nura_services()`.
1. Merchant Center (parked by owner until website work is done): check the return policy was approved; consider richer descriptions for the 110 entries Google flagged; review the 5 products Google found on the site (avoid duplicates).
2. Long SEO titles: many product titles are 80-120 characters (Google shows about 60). Shorten the template in `class-nura-desk-catalogue.php::seo_meta()` and the stored `rank_math_title` values.
3. Replace soft wig photos when the owner sends them (Tools > NURA images rebuilds WebP).
4. Turn on admin two-factor login once the owner agrees.
5. Re-run the site audit after big changes: crawl `sitemap_index.xml`, check HTTP codes, PHP notices, JSON-LD, old wording, broken links and images.
