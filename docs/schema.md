products
  id, code (string 50, UNIQUE), name (string 150, index),
  unit_price_paise, tax_percent, stock_on_hand (unsignedInteger default 0),
  reorder_level (unsignedInteger NULL; overrides global threshold),
  is_active (bool default true), timestamps, softDeletes
  CHECK stock_on_hand >= 0

customers
  id, name (150), email (UNIQUE), phone (20 NULL), address (text NULL),
  timestamps, softDeletes

vendors
  id, name (150), email (UNIQUE NULL), phone (20 NULL), gstin (20 NULL),
  address (text NULL), timestamps, softDeletes

number_sequences
  id, type (string 30), year (unsignedSmallInteger), last_number (unsignedInteger default 0)
  UNIQUE (type, year)
  -- types: sales_invoice, purchase_invoice, credit_note, debit_note

sales_invoices
  id, invoice_number (UNIQUE), customer_id FK, status, invoice_date (date),
  subtotal_paise, tax_paise, round_off_paise (signed), grand_total_paise,
  amount_received_paise, balance_returned_paise,
  payment_status (unpaid|partial|paid),
  idempotency_key (string 100 NULL, UNIQUE),
  notes (text NULL), created_by NULL, posted_at NULL, cancelled_at NULL,
  cancel_reason (string NULL), timestamps, softDeletes
  INDEX (customer_id, invoice_date), INDEX (status, invoice_date)

sales_invoice_items
  id, sales_invoice_id FK (cascade on delete), product_id FK,
  product_code, product_name,          -- snapshots
  quantity, unit_price_paise, tax_percent,   -- snapshots
  line_subtotal_paise, line_tax_paise, line_total_paise, timestamps
  UNIQUE (sales_invoice_id, product_id)  -- duplicates merged before insert
  CHECK quantity > 0

purchase_invoices
  id, invoice_number (UNIQUE), vendor_id FK, vendor_bill_number (string 50 NULL),
  status, invoice_date, subtotal_paise, tax_paise, round_off_paise (signed),
  grand_total_paise, payment_status, notes NULL, created_by NULL,
  posted_at NULL, cancelled_at NULL, cancel_reason NULL, timestamps, softDeletes
  UNIQUE (vendor_id, vendor_bill_number)
  INDEX (vendor_id, invoice_date)

purchase_invoice_items
  id, purchase_invoice_id FK (cascade), product_id FK,
  product_code, product_name, quantity, unit_cost_paise, tax_percent,
  line_subtotal_paise, line_tax_paise, line_total_paise, timestamps
  UNIQUE (purchase_invoice_id, product_id), CHECK quantity > 0

credit_notes
  id, note_number (UNIQUE), sales_invoice_id FK, customer_id FK, status,
  note_date, reason (string 255), subtotal_paise, tax_paise,
  round_off_paise (signed), total_paise, created_by NULL,
  posted_at NULL, cancelled_at NULL, timestamps, softDeletes

credit_note_items
  id, credit_note_id FK (cascade), sales_invoice_item_id FK, product_id FK,
  quantity, unit_price_paise, tax_percent,
  line_subtotal_paise, line_tax_paise, line_total_paise, timestamps
  UNIQUE (credit_note_id, sales_invoice_item_id), CHECK quantity > 0

debit_notes / debit_note_items
  same structure as credit notes, linked to purchase_invoices and
  purchase_invoice_items, with vendor_id and unit_cost_paise.

payments
  id, payable_type, payable_id (morphs: sales or purchase invoice),
  amount_paise, method (cash|upi|card|bank), reference (string NULL),
  paid_at, created_by NULL, timestamps
  INDEX (payable_type, payable_id)

stock_movements   -- append-only ledger: no updated_at, no softDeletes
  id, product_id FK, type
  (purchase|sale|credit_note|debit_note|adjustment|reversal),
  quantity_change (signed integer), stock_after (unsignedInteger),
  reference_type NULL, reference_id NULL (nullableMorphs),
  reason (string NULL), created_by NULL, created_at
  INDEX (product_id, created_at), INDEX (reference_type, reference_id)