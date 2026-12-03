# Owner decisions and defaults (change only when the owner says so)

## Money
- **Labour is a cost when it is PAID** (wages, salaries, advances paid), not when work is entered; unpaid work is "labour earned / still unpaid" (2026-11-05). Per-order costing still uses the work entries.
- Money paid toward **dues from before the app** IS counted in Total costs (2026-11-04); a worker's *previous due* is a liability, not a cost.
- Customer **advances held** and **overpayments** are liabilities; receivables are per invoice (one customer's overpayment never hides another's debt). Advance payments are not revenue until invoiced.
- **Invoice adjustments** (customer settled part of a balance with services) move no cash and are **deducted from revenue on their date** (default chosen 2026-11-21; owner may switch to a cost line).
- Cash ⇄ Bank transfers are not expenses. Vendor credit purchases are costs when bought; payments clear bills oldest-first.
- Expense **Paid via** defaults to Bank / app.

## Orders and production
- Order numbers are **per customer** (`ABC-0006`, `XYZ-0001`); existing orders were renamed 2026-11-09. A new customer gets a code from the first 3 letters of the name.
- One expense category name exists once and can carry several types.
- A purchase for several orders is split **by pieces** by default (editable); only in-progress orders are offered.
- **Delivering is a Delivery (challan), not a production stage.** The board's Delivered column shows the last 30 days (tick "Show all delivered orders" for older). New Delivery lists only orders that still have pieces; it fills the finished pieces, else everything remaining.
- A part-delivered order sits where its undelivered pieces are; progress % counts delivered pieces as done at every stage.
- An order's price lines set its total pieces and amount; the average rate is shown; invoices get one line per price line. Editing an invoice only *links* ticked orders (a button adds the line).
- Order pickers show `number · customer · brand · collection`.

## System
- **No public/signed links** for PDFs or receipts. SVG uploads rejected. Urdu in PDFs is not shaped (known limit).
- Columns picker is per browser (localStorage), exports always contain every column.
- Backups: nightly + restore only by Super Admin; off-site destination not chosen yet.
- **Laravel OpConsole** postponed until production deployment (review source first; Gates = Super Admin only; `migrate` off).
- Commit and push only when the owner asks.
- **Money log** (2026-12-03): *Money available* history is a view over the real records (no separate ledger table), so it can never disagree with the dashboard; the balance column is the real running balance. A negative Money available is pink. Small card notes live in an info tooltip.

