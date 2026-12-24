# Mini ERP: Database Schema and Rules

Stack: Laravel, MySQL, Blade, Tailwind CSS, jQuery. This file is the source of truth for migrations, models and services.

---

## 1. Conventions (apply to every table)

- All money columns are `unsignedBigInteger`, named `*_paise`. `round_off_paise` is signed `bigInteger`, because it can be negative.
- `tax_percent` is `decimal(5,2)`. Quantities are `unsignedInteger` (no fractional quantities).
- Every business table has `company_id` (see section 2). Models use the `BelongsToCompany` trait.
- Documents (invoices and notes) use `softDeletes` and a `status` of `draft | posted | cancelled`. Receipts use `softDeletes` and a `status` of `posted | cancelled`.
- Master and document tables have `created_by` and `updated_by` (nullable FK to `users`, `restrictOnDelete`). They are set automatically and never accepted from request input.
- Foreign keys use `restrictOnDelete()` unless stated. Never cascade-delete business records.
- Enums are stored as strings and backed by PHP enums.
- All unique constraints on business data are **per company**, so they include `company_id`.

---

## 2. Companies and users

```
users
  id, name, email (UNIQUE), email_verified_at NULL,
  password, is_active (bool default true),
  remember_token, timestamps

companies
  id, name (string 150), code (string 20, UNIQUE),
  gstin (string 20 NULL), address (text NULL), phone (string 20 NULL),
  email (string 150 NULL), is_active (bool default true),
  timestamps, softDeletes

company_user   -- pivot: which users can work in which company, and with what role
  id, company_id FK, user_id FK,
  role (admin|manager|cashier),
  timestamps
  UNIQUE (company_id, user_id)

personal_access_tokens   -- Laravel Sanctum API tokens
  id, tokenable_type, tokenable_id, name, token (UNIQUE),
  abilities NULL, last_used_at NULL, expires_at NULL, timestamps
```

A user can belong to several companies, with a different role in each. The role on `company_user` is the permission source for the active company.

### Roles and permissions

| Capability | admin | manager | cashier |
|---|---|---|---|
| Companies CRUD, activate/deactivate | yes | no | no |
| Users CRUD, activate/deactivate, company assignment | yes | no | no |
| Products CRUD | yes | yes | no |
| Customers: list, view, lookup | yes | yes | yes |
| Customers: create, update, delete | yes | yes | no |
| Vendors CRUD | yes | yes | no |
| Sales invoices: list, view, create | yes | yes | yes |
| Sales invoices: edit draft, cancel | yes | yes | no |
| Credit notes | yes | yes | no |
| Sales receipts | yes | yes | no |
| Purchase invoices | yes | yes | no |
| Debit notes | yes | yes | no |
| Purchase receipts | yes | yes | no |
| Inventory: current stock | yes | yes | yes |
| Inventory: ledger and adjustments | yes | yes | no |
| Dashboard | yes | yes | yes |
| Reports | yes | yes | no |

Admin and manager share every operational module. Cashier is limited to counter sales: create and view sales invoices, look up customers, see current stock, and use the dashboard.

---

## 3. Tables

Every table below also has `company_id` (FK to `companies`, `restrictOnDelete`, indexed) unless noted.

```
products
  id, company_id, code (string 50), name (string 150, index),
  unit_price_paise, tax_percent, stock_on_hand (unsignedInteger default 0),
  reorder_level (unsignedInteger NULL; overrides the global threshold),
  is_active (bool default true), created_by, updated_by,
  timestamps, softDeletes
  UNIQUE (company_id, code)
  CHECK stock_on_hand >= 0

customers
  id, company_id, name (150), email (string 150),
  phone (20 NULL), address (text NULL), created_by, updated_by,
  timestamps, softDeletes
  UNIQUE (company_id, email)

vendors
  id, company_id, name (150), email (string 150 NULL),
  phone (20 NULL), gstin (20 NULL), address (text NULL),
  created_by, updated_by, timestamps, softDeletes
  UNIQUE (company_id, email)

number_sequences
  id, company_id, type (string 30), year (unsignedSmallInteger),
  last_number (unsignedInteger default 0), timestamps
  UNIQUE (company_id, type, year)
  -- types: sales_invoice, purchase_invoice, credit_note, debit_note,
  --        sales_receipt, purchase_receipt

sales_invoices
  id, company_id, invoice_number, customer_id FK, status,
  invoice_date (date), due_date (date NULL),
  subtotal_paise, tax_paise, round_off_paise (signed), grand_total_paise,
  amount_received_paise, balance_returned_paise,
  paid_paise (default 0), credited_paise (default 0),
  payment_status (unpaid|partial|paid),
  idempotency_key (string 100 NULL),
  notes (text NULL),
  posted_at NULL, cancelled_at NULL, cancel_reason (string 255 NULL),
  created_by, updated_by, timestamps, softDeletes
  UNIQUE (company_id, invoice_number)
  UNIQUE (company_id, idempotency_key)
  INDEX (company_id, customer_id, invoice_date)
  INDEX (company_id, status, invoice_date)

sales_invoice_items
  id, company_id, sales_invoice_id FK (cascade on delete), product_id FK,
  product_code, product_name,                 -- snapshots
  quantity, unit_price_paise, tax_percent,    -- snapshots
  line_subtotal_paise, line_tax_paise, line_total_paise, timestamps
  UNIQUE (sales_invoice_id, product_id)       -- duplicates merged before insert
  CHECK quantity > 0

purchase_invoices
  id, company_id, invoice_number, vendor_id FK,
  vendor_bill_number (string 50 NULL),
  status, invoice_date, due_date (date NULL),
  subtotal_paise, tax_paise, round_off_paise (signed), grand_total_paise,
  paid_paise (default 0), debited_paise (default 0),
  payment_status, notes (text NULL),
  posted_at NULL, cancelled_at NULL, cancel_reason NULL,
  created_by, updated_by, timestamps, softDeletes
  UNIQUE (company_id, invoice_number)
  UNIQUE (company_id, vendor_id, vendor_bill_number)
  INDEX (company_id, vendor_id, invoice_date)

purchase_invoice_items
  id, company_id, purchase_invoice_id FK (cascade), product_id FK,
  product_code, product_name, quantity, unit_cost_paise, tax_percent,
  line_subtotal_paise, line_tax_paise, line_total_paise, timestamps
  UNIQUE (purchase_invoice_id, product_id)
  CHECK quantity > 0

credit_notes
  id, company_id, note_number, sales_invoice_id FK, customer_id FK, status,
  note_date, reason (string 255),
  subtotal_paise, tax_paise, round_off_paise (signed), total_paise,
  posted_at NULL, cancelled_at NULL, cancel_reason (string 255 NULL),
  created_by, updated_by, timestamps, softDeletes
  UNIQUE (company_id, note_number)

credit_note_items
  id, company_id, credit_note_id FK (cascade), sales_invoice_item_id FK,
  product_id FK, quantity, unit_price_paise, tax_percent,
  line_subtotal_paise, line_tax_paise, line_total_paise, timestamps
  UNIQUE (credit_note_id, sales_invoice_item_id)
  CHECK quantity > 0

debit_notes
  id, company_id, note_number, purchase_invoice_id FK, vendor_id FK, status,
  note_date, reason (string 255),
  subtotal_paise, tax_paise, round_off_paise (signed), total_paise,
  posted_at NULL, cancelled_at NULL, cancel_reason (string 255 NULL),
  created_by, updated_by, timestamps, softDeletes
  UNIQUE (company_id, note_number)

debit_note_items
  id, company_id, debit_note_id FK (cascade), purchase_invoice_item_id FK,
  product_id FK, quantity, unit_cost_paise, tax_percent,
  line_subtotal_paise, line_tax_paise, line_total_paise, timestamps
  UNIQUE (debit_note_id, purchase_invoice_item_id)
  CHECK quantity > 0

sales_receipts
  id, company_id, receipt_number, customer_id FK, receipt_date (date),
  method (cash|upi|card|bank|cheque), reference (string 100 NULL),
  amount_paise, allocated_paise, unallocated_paise,
  status (posted|cancelled), notes (text NULL),
  cancelled_at NULL, cancel_reason (string 255 NULL),
  created_by, updated_by, timestamps, softDeletes
  UNIQUE (company_id, receipt_number)
  INDEX (company_id, customer_id, receipt_date)
  CHECK allocated_paise + unallocated_paise = amount_paise

purchase_receipts
  id, company_id, receipt_number, vendor_id FK, receipt_date (date),
  method (cash|upi|card|bank|cheque), reference (string 100 NULL),
  amount_paise, allocated_paise, unallocated_paise,
  status (posted|cancelled), notes (text NULL),
  cancelled_at NULL, cancel_reason (string 255 NULL),
  created_by, updated_by, timestamps, softDeletes
  UNIQUE (company_id, receipt_number)
  INDEX (company_id, vendor_id, receipt_date)
  CHECK allocated_paise + unallocated_paise = amount_paise

payments
  id, company_id, payable_type, payable_id   -- morphs: sales or purchase invoice
  receipt_type NULL, receipt_id NULL         -- nullableMorphs: sales or purchase receipt
  amount_paise, method (cash|upi|card|bank|cheque), reference (string NULL),
  paid_at, reversed_at NULL, created_by, timestamps
  INDEX (payable_type, payable_id)
  INDEX (receipt_type, receipt_id)
  -- receipt_id NULL: counter-sale payment taken at billing
  -- receipt_id set: one allocation of that receipt to one invoice
  -- reversed_at set: allocation reversed by receipt cancellation

stock_movements   -- append-only ledger: no updated_at, no softDeletes
  id, company_id, product_id FK,
  type (purchase|sale|credit_note|debit_note|adjustment|reversal),
  quantity_change (signed integer), stock_after (unsignedInteger),
  reference_type NULL, reference_id NULL    -- nullableMorphs
  reason (string 255 NULL), created_by, created_at
  INDEX (company_id, product_id, created_at)
  INDEX (reference_type, reference_id)
```

---

## 4. Business rules

### Company context
- The active company comes from the session (web) or the `X-Company-Id` header (API), and is always validated against `company_user` membership.
- All business models use a global scope on `company_id`. A creating hook sets `company_id` and `created_by`; an updating hook sets `updated_by`.
- Records of another company return 404, never 403 and never the data.
- Queued jobs carry `company_id` and `user_id` and restore the company context inside `handle()`. Never rely on the session in a job.
- Stock is per company: products are company-owned rows, so two companies never share stock.
- Product code, customer email, vendor email, document numbers, vendor bill numbers, and idempotency keys are unique per company. The same product code or customer email may exist in two companies.
- Controllers never accept `company_id`, `created_by` or `updated_by` from request input.

### Stock
- Stock changes ONLY through `StockService`, which locks product rows with `lockForUpdate` in ascending id order, updates `stock_on_hand`, and writes a `stock_movements` row with `stock_after`, all in the caller's transaction.
- Sales invoice posted: movement type `sale`, negative quantity.
- Purchase invoice posted: `purchase`, positive.
- Credit note posted: `credit_note`, positive.
- Debit note posted: `debit_note`, negative.
- Cancelling a posted document writes opposite `reversal` movements.
- A sale or debit note must never take stock below zero.
- `stock_movements` is append-only: no updates, no deletes.

### Returns
- Credit note item quantity <= original sold quantity minus quantity already on posted credit notes for that `sales_invoice_item`.
- Debit note item quantity follows the same rule against `purchase_invoice_items`.
- Credit notes must reference a sales invoice; debit notes a purchase invoice.

### Totals and money
- Money is stored as integer paise. Never use floats for money.
- `line_subtotal = quantity * unit price`.
- `line_tax = round(line_subtotal * tax_percent / 100)`.
- `grand_total` is rounded to the nearest rupee (100 paise); `round_off_paise` stores the signed difference.
- Snapshot `product_code`, `product_name`, unit price and `tax_percent` on every line item.
- Merge duplicate product lines before saving.

### Payments
- A counter sale creates one `payments` row for the grand total, with `receipt_id` NULL.
- `amount_received` below the grand total is rejected on `POST /api/orders`.
- `POST /api/orders` supports an `Idempotency-Key` header; a repeated key (same company) returns the same invoice.
- Paid amounts live only on `payments` rows. Invoice `paid_paise` is the sum of active (`reversed_at` NULL) payments for that invoice.

### Receipts
- Sales receipts record money received from a customer. Purchase receipts record money paid to a vendor.
- Receipt numbers come from `number_sequences`: `RCT-YYYY-0001` for sales, `PAY-YYYY-0001` for purchase, per company and year.
- Invoice balance = `grand_total_paise - credited_paise - paid_paise` on sales invoices, and `grand_total_paise - debited_paise - paid_paise` on purchase invoices. The stored balance never goes below zero.
- `payment_status` is `unpaid` when `paid_paise + credited_paise` (or `debited_paise`) is 0, `paid` when the balance is 0, otherwise `partial`.
- Only posted invoices with balance > 0 can receive allocations. Draft, cancelled, and fully paid invoices are rejected.
- Each allocation must be <= the invoice balance. The total allocated must be <= the receipt amount. The remainder is stored as `unallocated_paise` (advance).
- Allocation locks invoice rows with `lockForUpdate` in ascending id order and rechecks balances inside the transaction, so two receipts cannot overpay the same invoice.
- Advance on a posted receipt can be allocated later to that party's unpaid posted invoices. The later allocation cannot exceed the remaining advance or the invoice balance.
- Posted receipts are immutable: no edit, no hard delete; only cancel with a reason. Cancelling sets `reversed_at` on the receipt's payment rows and recalculates `paid_paise` and `payment_status` on each affected invoice.
- An invoice with active payments cannot be cancelled until those receipts are cancelled.
- Credit notes increase `credited_paise`; debit notes increase `debited_paise`. Posting or cancelling a note recalculates the invoice balance and `payment_status`. A note can make an invoice paid when credited or debited plus paid covers the grand total.

### Documents
- Invoice and note statuses: draft, posted, cancelled. Receipt statuses: posted, cancelled.
- Posted documents are immutable: no edit, no hard delete; only cancel (with a reason).
- Edit is allowed only in draft status.
- Document numbers come from `number_sequences` (for example `INV-2026-0001`, `RCT-2026-0001`, `PAY-2026-0001`), incremented under `lockForUpdate` inside the same transaction as the document insert, per company.

### API
- `POST /api/login` returns a Sanctum token and the user's active companies; `POST /api/logout` revokes the current token.
- Protected `/api` routes use `auth:sanctum`. Assignment endpoints also require `X-Company-Id`, validated against `company_user` membership. Missing token: 401. Missing header or a company the user does not belong to: 403.
- The web UI calls the same assignment endpoints with the session cookie and the session company; it does not send a Bearer token.
- Assignment endpoints: `POST /api/orders`, `GET /api/customers/{email}/orders`, `GET /api/products/low-stock`.
- Sales invoice create also uses `GET /api/customers/{email}/outstanding`, which returns `outstanding_paise` and `advance_paise` for that customer.

### Web routes added for receipts
- Sales receipts: `GET/POST /sales/receipts`, `GET /sales/receipts/create`, `GET /sales/receipts/customers/{customer}/open-invoices`, `GET /sales/receipts/{salesReceipt}`, `GET/POST /sales/receipts/{salesReceipt}/allocate`, `POST /sales/receipts/{salesReceipt}/cancel`, `GET /sales/receipts/{salesReceipt}/print`, `GET /sales/receipts/{salesReceipt}/pdf`.
- Purchase receipts: `GET/POST /purchases/receipts`, `GET /purchases/receipts/create`, `GET /purchases/receipts/vendors/{vendor}/open-invoices`, `GET /purchases/receipts/{purchaseReceipt}`, `GET/POST /purchases/receipts/{purchaseReceipt}/allocate`, `POST /purchases/receipts/{purchaseReceipt}/cancel`, `GET /purchases/receipts/{purchaseReceipt}/print`, `GET /purchases/receipts/{purchaseReceipt}/pdf`.
- Related: `GET /customers/{customer}/statement`, `GET /vendors/{vendor}/statement`, `GET /purchases/invoices/vendors/{vendor}/outstanding`, `GET /reports/ageing`, `GET /reports/ageing/export`.
- Create accepts optional `customer_id`/`vendor_id` and `invoice_id` so Receive Payment and Make Payment can preselect the party and invoice.