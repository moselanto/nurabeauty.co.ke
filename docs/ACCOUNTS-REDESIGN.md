# NURA Desk Accounts + Excel redesign (release 1.145.0) - spec

Owner request (13 Dec 2026): Accounts page and every Excel workbook must look very organised, professional, international and simple to understand.

## What exists today (audit 13 Dec)
- `class-nura-xlsx.php` - shared one-sheet writer used by 13 downloads (sales, sales by item, contacts, sourcing, WhatsApp orders, payments, appointments, plans, team, activity, P&L, expenses & income, profit by product). Already has a black/gold band, logo, frozen header, zebra rows, KSh format, totals and print setup.
- `class-nura-xlsx-statement.php` - IAS 1 profit or loss workbook.
- `class-nura-xlsx-book.php` - 10-sheet double-entry Book of Accounts (cover, P&L, financial position, cash flows, trial balance, journal, accounts, sales register, unpaid orders, notes). Correct but written for an accountant: hard for the owner to read.
- Accounts page (`class-nura-desk-accounts.php`, ~2,200 lines): many tabs and two Excel buttons ("Excel report", "Book of accounts").

## Design rules (all downloads)
1. One look: NURA black band + logo, thin gold line, report title, period and "prepared on", then an **At a glance** strip with the 3-5 numbers that matter, then the table.
2. Plain column names in Title Case ("Date paid", "Amount (KSh)"), never codes or internal keys.
3. Money as `KSh 1,234` (no decimals unless cents exist), negatives red in brackets; dates `13 Dec 2026`.
4. Frozen header, filter on, zebra rows, totals row, landscape A4 fit-to-width, page numbers.
5. Every workbook ends with a short "How to read this" note.

## Accounts page
- Top: period picker (This month / Last month / This week / Custom) and **At a glance** cards: Sales, Cost of goods sold, Gross profit, Expenses, Profit, Money in till / cash / bank at period end.
- Tabs reduced to: Overview, Payments & receipts, M-Pesa statement, Profit by product, Staff float.
- One **Downloads** panel with three clear choices:
  1. **Monthly business report** (new, owner-friendly) - see below.
  2. **Detailed lists** - sales, expenses & income, profit by product (shared writer).
  3. **Accountant's book** - the existing Book of Accounts.

## New: Monthly business report (owner-friendly workbook)
Sheets: Summary, Sales, Expenses, Stock bought, Sourced sales, Notes.
- Summary: At a glance (sales, cost, gross profit and margin, expenses, profit), expenses by category, top 10 products, money in/out by payment method, owed to suppliers, open items (unpaid orders, items without buying price).
- Same style as the rules above; live SUM formulas so totals stay correct if rows are edited.

## Book of Accounts
- New first sheet **Read me first**: the period's key figures in plain words and what each sheet is for.
- Plain sheet names; keep all formulas and checks.

## Out of scope for 1.145.0
- Charts (OOXML charts are a separate step), PDF versions.
