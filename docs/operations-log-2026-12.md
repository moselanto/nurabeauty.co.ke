# NURA Desk operations log - December 2026

Books work done in wp-admin (no code unless stated). Source of truth for amounts: the M-Pesa till statement for till 1207531 (store), 1 Nov to 9 Dec 2026 (`MPESA_Statement_2026-11-01_to_2026-12-09_1207531_unlocked.pdf`, supplied by the owner on 9 Dec; not stored in this public repo). Customer phone numbers are left out on purpose.

Sessions: 9-10 Dec 2026, Town assistant (Nestor) with the owner (Moses), working through a browser in wp-admin.

## 1. Sales (WooCommerce orders)

| Order | Sale date | Customer | Items | Total (KSh) | Payment | State |
|---|---|---|---|---:|---|---|
| #2641 | - | - | opened, never saved | 0 | - | Empty draft, ignore |
| #2642 | 5 Dec | Miriam Mwende | Styling | 500 | UL5N34ZZL5 (till) | OK |
| #2643 | 5 Dec | Walk-in | Luxury Body Wave 613 + install + Luodais Wig Serum | 5,900 | UL5AP54V9W (till) | Date + source fixed 9 Dec |
| #2644 | 5 Dec | Walk-in | Asstylist Edge Gel + Serum big | 1,000 | UL5KN55DLB, paid to the shop M-Pesa number, NOT the till (owner confirmed) | Date + source fixed; note added |
| #2645 | 5 Dec | Walk-in | Loose Wave Frontal Burgundy + install | 4,500 | UL5C34UTW1 (till) | Date + source fixed |
| #2646 | 7 Dec | Walk-in | 4x4 Loose Wave Closure Black + install | 3,500 | UL7UH9P4M4 (till) | Date + source fixed |
| #2647 | 7 Dec | Josphat Ithagu | Bob headband (sourced, buying price 1,300) | 1,800 | Josphat paid UL7355XHN6 1,000 + UL7355YTWN 1,200 = 2,200 for #2647 + #2648 (owner confirmed) | Date + source fixed; codes + cost noted |
| #2648 | 7 Dec | Josphat Ithagu | Luodais Wig Serum | 400 | UL7355YTWN (see #2647) | Date + source fixed |
| #2651 | 9 Dec | Walk-in | Wig Installation 1,000 + Luodais Curl Keeper 400 | 1,400 | UL91Q6B8EE (till) | Completed |
| #2652 | 9 Dec | Walk-in | Loose Wave Frontal Black 3,500 + install 1,000 | 4,500 | UL9A05HUF6 (till) | Completed |
| #2653 | - | - | opened, never saved | 0 | - | Empty draft, ignore |
| #2654 | 5 Dec | Doreen Muthoni Wandia | Piano JC 30 inch 29,500 + transport 100 | 29,600 | UL5B64XRDK 30,850 (till); the extra 1,250 was for items that were not NURA's | Completed |
| #2655 | 7 Dec | Winfred Gakure | Frontal 3,500 + installation 1,000 | 4,500 | UL7B54QN9N (till) | Completed |
| #2656 | - | - | technical draft, superseded by #2659 | 0 | Transaction ID cleared | Draft, ignore |
| #2657 | 8 Dec (paid 9 Dec) | Whitney Wairimu Kimeu | Styling | 500 | UL9SBAA8HE (till, 9 Dec) | Completed |
| #2658 | - | - | technical draft, superseded by #2660 | 0 | - | Draft, ignore |
| #2659 | 7-8 Dec | Charleen (CHARLYNE NYAKUNDI) | Loose Wave Colour 2 Frontal 3,500 + 2 installs 2,000 + curl keeper 400 + small melting 500 | 6,400 | UL7C559MXI 2,000 (7 Dec, till; note: ends in I, not L) + UL8C55ERQS 3,400 (8 Dec, till) + 1,000 M-Pesa to the shop number (8 Dec). The "install paid by bank" the owner first mentioned IS this 1,000, not a separate sale. | Completed |
| #2660 | 7 Dec | PR / advert | Bob colour 30 | 0 | none, PR order, source Other | Completed |

Known limits of these entries:
- Custom wigs (frontals, Bob, Piano JC) were entered as named fee lines because the order screen would not add custom/sourced items. They do not deduct stock and carry no buying price, so profit for these orders is overstated until buying costs are linked. Supplier cost for #2654 is in PV-0080 (inventory) but not linked to the sale.
- The M-Pesa statement checker matches one code per order, so split payments (Josphat, Charleen, Doreen's 30,850) still show as differences there even though the orders are right. Do not book them again.

## 2. Payments and receipts (NURA Desk > Accounts)

| Voucher | Date | What | KSh | Paid by / code | Notes |
|---|---|---|---:|---|---|
| PV-0053 | 21 Nov | Rider for order #2597 (Raphael Mwangangi, 3,200 incl. delivery) | 730 | Till UKL5Q3TP2H to Leonora Makena | Corrected 10 Dec: 700 delivery + 30 added to cover sending. Was wrongly dated 23 Nov with UKN5Q435QW. |
| PV-0068-PV-0079 | 4, 5, 7 Dec | 12 small expenses (spirit, deliveries, medicine, band, serum big, bottle, wig caps) | 2,780 | M-Pesa, not the till; codes unknown | Serum big 250 is stock |
| PV-0080 | 6 Dec | Piano JC 30 inch from supplier Winie Edward (stock) | 23,300 | Till UL6KN5928A to Moses's 0714 number, then to the supplier | Cost of #2654 |
| PV-0081 | 8 Dec | Frontal wig cap (stock) | 2,550 | Shop M-Pesa number, not the till | code unknown |
| PV-0082 | 8 Dec | Delivery | 100 | Shop M-Pesa number, not the till | code unknown |
| PV-0083 | 9 Dec | Loose Wave packets (stock) | 6,655 | Till UL9FX5R1M8 | owner says bought 8 Dec; till paid 9 Dec |
| PV-0084 | 6 Dec | Marketing | 1,000 | Till UL68I54ESN | |
| PV-0085 | 9 Dec | Latisha dupe packets 7,044 (stock) + electric extension for the shop 800 (Furniture & equipment) | 7,844 | Till UL9FX5S4BW | one payment |
| PV-0086 | 1 Dec | Chair (Furniture & equipment) | 2,500 | Till UL1FX4NTSG | |
| PV-0087 | 1 Dec | Advert | 2,000 | Till UL1FX4ND3I | |
| PV-0088 | 4 Dec | Loans: Vincent 10,000 + Moses 1,500 | 11,500 | Till UL4FX54NRF | Owner: LOANS (repayable). NURA Desk has no loan-receivable category, so they sit in the Staff float group (not in profit) with descriptions "Loan receivable - Vincent / Moses". Add a proper category later. |
| PV-0089-PV-0092 | 1, 4, 6, 9 Dec | M-Pesa charges on the withdrawals above | 263 | Till | |
| PV-0093 | 4 Dec | December rent | 22,000 | Till UL4TM89ZBB, Pay Bill 522533 (KCB acc. 8100699) | charge in PV-0090 |
| PV-0094 | 9 Dec | Remaining December till charges | 507.42 | Till | December charges total 770.42 = PV-0089-0092 + PV-0094 |
| PV-0064 | 28 Nov | Naveen birthday items top-up | 2,000 | Till UKSFX49RUS | already existed, not duplicated |
| RV-0001 | 6 Dec | Cash deposited to the till by Leonora Makena (cash from the 4x4 colour 33 sale, 5 Dec) | 3,000 | Till UL6B457EUX | First use of category "Cash deposited to the till" (plugin 1.141.0). Not income. |

## 3. Still open (owner to answer, one by one)

Unmatched money INTO the till (statement 1 Nov-9 Dec):

| Date | Code | Payer on statement | KSh | Likely |
|---|---|---|---:|---|
| 3 Nov | UK3FX10PPU | Moses Munyi | 10 | owner test/top-up |
| 4 Nov | UK4FX17H6T | Moses Munyi | 100 | owner test/top-up |
| 11 Nov | UKBFX208M4 | Moses Munyi | 10 | owner test/top-up (400 settled back to owner the same night, UKB8I1RYK4) |
| 19 Nov | UKJJR2TYLH | Weddy Gituma | 300 | sale? |
| 20 Nov | UKKTQ8J93N | Co-op Bank transfer, ref Joy Mutheu Kingoo | 900 | sale? |
| 1 Dec | UL1D54DNHU | Jacinta Mwangi | 400 | sale? |
| 1 Dec | UL1JU3WRY2 | Carizone Omondi | 5,000 | sale? |
| 1 Dec | UL1J43XQDQ | Terry Ngugi | 5,500 | sale? |
| 1 Dec | UL1R53XC1L | Hadassah Ngaii | 4,500 | sale? |
| 3 Dec | UL3OO41570 | Ochieng' Atieno (Fuliza) | 1,000 | sale? |
| 5 Dec | UL5GY4MTA5 | Nancy Kungu | 500 | M-Pesa half of the 4x4 colour 33 install (owner's account). Check whether an order exists for that sale; if not, create it (closure 2,500 cash + install 1,000 = 500 cash + 500 M-Pesa) and link this code. |

Unmatched money OUT of the till:

| Date | Code | Recipient | KSh | Status |
|---|---|---|---:|---|
| 11 Nov | UKB8I1RYK4 | "Settle funds to owner", Moses Munyi | 400 | probably owner drawing returning the test top-ups; confirm |
| 23 Nov | UKN5Q435QW | Leonora Makena | 700 (+7 charge) | pending identification; NOT the #2597 rider (that is PV-0053 / UKL5Q3TP2H) |
| 2 Dec | UL25Q58N45 | Leonora Makena | 530 (+7 charge) | pending |

Order differences flagged by the statement checker:
- **#2573** Esther Bahati, 20 Nov: 4x4 Loose Wave Closure Black 2,500 + installation 1,000 = 3,500 marked fully paid (paid date 25 Nov). Statement: UKKKQ3K9T3 1,000 on 20 Nov. Order note: how the 2,500 closure was paid is still to confirm (cash, shop number, or owed). Paid date probably should be 20 Nov.
- **#2576** Alice Wanjiku Njoki, 23 Nov: Loose Wave Frontal Black 3,500 + wig cap 50 = 3,550. Statement UKN8836XW4 3,500; owner confirmed the 50 was cash (note on order). Probably no change.

Other open items:
- Codes for PV-0068-PV-0079, PV-0081, PV-0082 (paid from the shop M-Pesa number, not the till) - that phone's statement would confirm them, together with #2644 and Charleen's 1,000.
- Buying costs for custom-line orders (#2647 1,300 known; #2654 = PV-0080 23,300) are not in cost of sales.
- A proper "Loans to staff / owner" category for PV-0088.
- Last full statement check (Accounts > M-Pesa statement, 10 Dec 13:08): money in 172,433, 48 of 67 matched; money out 106,889, 24 of 27 matched; all charges booked. Re-upload the full statement after the answers above are entered - later uploads that day held only a few lines.


## 13 Dec 2026 (4:55 pm) - entries made and status of the unmatched till lines

| Code | Date | KSh | Entry | Status |
|---|---|---:|---|---|
| UK3FX10PPU | 3 Nov | 10 | RV-0009 Owner capital in | Booked |
| UK4FX17H6T | 4 Nov | 100 | RV-0010 Owner capital in | Booked |
| UKBFX208M4 | 11 Nov | 10 | RV-0011 Owner capital in | Booked |
| UKB8I1RYK4 | 11 Nov | (400) | PV-0118 Owner drawings out | Booked |
| UKJJR2TYLH | 19 Nov | 300 | RV-0012 Money received for someone else; PV-0060 300 -> Money passed on | Booked |
| UKKTQ8J93N | 20 Nov | 900 | Till sale (1.145.4) | Waiting for product |
| UL1D54DNHU | 1 Dec | 400 | Till sale (1.145.4) | Waiting for product |
| UL1JU3WRY2 | 1 Dec | 5,000 | Till sale (1.145.4) | Waiting for product |
| UL1J43XQDQ | 1 Dec | 5,500 | Till sale (1.145.4) | Waiting for product |
| UL1R53XC1L | 1 Dec | 4,500 | Till sale (1.145.4) | Waiting for product |
| UL5GY4MTA5 | 5 Dec | 500 | Till sale (1.145.4) | Waiting for product |
| UKN5Q435QW | 23 Nov | (700) | Voucher, category to confirm with Leonora | Pending |
| UL25Q58N45 | 2 Dec | (530) | Voucher, category to confirm with Leonora | Pending |

Also: PV-0014 (Kanju Constructions 2,000) Paid by -> Owner's own money, so the bank account is 0. The shop number is at (150) until the shop number statement for 5-9 Dec shows the missing 150. Note: #3 Dec UL3OO41570 above is already booked on #2632 (code corrected by 1.145.3).
