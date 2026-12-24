# Prompt Log: Store Order & Inventory Mini ERP

Candidate: Sastha Kumar KS
Task: Mallow Technologies, Laravel Developer take-home (Store Order & Inventory Mini-System)
AI tool used: Cursor (implementation prompts, in the order they were run)

Contents

- B0 Project rules (rules file, not typed in chat)
- B1 Core build (19 prompts)
- B2 Multi-company and users (10 prompts)
- B3 UI improvements (8 prompts, screenshots attached)
- B4 Sales and purchase receipts (9 prompts)
- B5 Fix and follow-up prompts
- Appendix: Rules added to .cursor/rules

---

# Implementation prompts (in order)

## B0. Project rules (rules file)

The business rules were saved as a Cursor project rule at `.cursor/rules/erp-business-rules.mdc` (alwaysApply: true), and the strict schema at `docs/schema.md`. These are referenced in the prompts with `@docs/schema.md`. Their text is in the repository and in the Appendix.

---

## B1. Core build

### 01. Inspect and plan

```
This is a Laravel project. Inspect it first: Laravel version, composer.json, package.json, .env database settings and existing folders. Read @docs/schema.md and the project rules. Then propose, without writing any code: (1) the folder structure for controllers, services, form requests, API resources, jobs, enums, views and Blade components; (2) the route plan, separating /api routes from web routes; (3) the build order. The frontend is Blade, Tailwind CSS and jQuery only. Keep the three assignment APIs as first-class routes: POST /api/orders, GET /api/customers/{email}/orders, GET /api/products/low-stock.
```

### 02. Migrations, models, factories, seeders

```
Using @docs/schema.md exactly, create the migrations, Eloquent models (relationships, casts, PHP backed enums for statuses, payment status and stock movement types), factories and seeders. Do not add columns or cascade deletes that are not in the schema. Add CHECK constraints with DB::statement where supported. Seed about 20 products (some below the low-stock threshold), 10 customers and 5 vendors. Create config/inventory.php with low_stock_threshold read from env LOW_STOCK_THRESHOLD. Then run php artisan migrate:fresh --seed and fix any errors.
```

### 03. Core services

```
Create these services without controllers yet: StockService (the only place that changes stock; locks product rows with lockForUpdate in ascending id order, updates stock_on_hand, writes a stock_movements row with stock_after, expects to run inside the caller's DB transaction; methods for sale, purchase, credit note, debit note, adjustment and reversal; throws a custom InsufficientStockException with product name and available quantity); DocumentNumberService (locked sequences from number_sequences, formats like INV-2026-0001, PUR-, CN-, DN-); InvoiceCalculator (per-line subtotal and tax in paise, grand total rounded to the nearest rupee with signed round_off_paise, snapshot-ready line arrays). Add short comments explaining the locking approach.
```

### 04. POST /api/orders

```
Build POST /api/orders with a Form Request, an OrderService and an API Resource. Input: customer_email, customer_name, items [{product_id, quantity}], amount_received. In one DB transaction: find or create the customer by email, merge duplicate product lines, validate stock through StockService, calculate totals with InvoiceCalculator, reject amount_received below the grand total, create a posted sales invoice with snapshot item rows, create the payment row, deduct stock, and return the invoice with balance to return and its denomination breakdown. Support an Idempotency-Key header (repeat key returns the same invoice). Return clear 422 errors, including which product has insufficient stock and how many are available.
```

### 05. Other required APIs and queued job

```
Add GET /api/customers/{email}/orders (paginated, eager loaded, newest first), GET /api/customers/lookup?email= (returns name for auto-fill), and GET /api/products/low-stock with an optional threshold query parameter defaulting to config('inventory.low_stock_threshold'). Then create the queued job SendOrderConfirmation, dispatched after commit when an order is created: it generates a PDF bill with dompdf and sends a mail through the log mailer, writes a log entry, and has retries and a backoff. Run php artisan queue:work and verify the log.
```

### 06. Tests for the assignment core

```
Write feature tests (Pest, or PHPUnit if Pest is not installed) for: successful order creation with correct subtotal, tax, round-off and grand total; stock deducted and a stock_movements row written; insufficient stock returns 422 and leaves stock unchanged; duplicate product lines merged; underpayment rejected; repeated Idempotency-Key returns the same invoice and does not deduct stock twice; the SendOrderConfirmation job is dispatched; order history by email; low-stock endpoint with default and custom threshold. Use factories. Run the tests and fix failures.
```

### 07. Layout, Tailwind, jQuery

```
Set up Tailwind CSS with Vite if not already configured and add jQuery through npm. Create a base Blade layout with a sidebar (Dashboard, Products, Customers, Sales, Purchase, Inventory, Reports), a top bar, and flash messages. Create reusable Blade components: button, input, select, table, pagination, status badge, modal, card. Add a global jQuery AJAX setup that sends the CSRF token, plus a helper that shows Laravel validation errors under each field.
```

### 08. Billing screen (wireframe)

```
Build the New Sales Invoice page in Blade, Tailwind and jQuery following my wireframe. Customer email field that auto-fills the name from the lookup API on blur; dynamic product rows (product select, quantity, price, line total, remove button) and an Add Product button; live subtotal, tax and grand total (the server stays the source of truth); amount received; balance to return with a denomination breakdown; a Low Stock Alert panel on the right loaded from the low-stock API; a Generate Bill button that submits via AJAX to POST /api/orders. Show validation errors inline, disable the button while submitting, and on success show the bill on the page with Print and Download PDF buttons.
```

### 09. Products and customers

```
Create CRUD pages for products and customers using Blade, Tailwind and jQuery: list with search and pagination, create, edit, view, soft delete with confirmation modal. On the product list show stock on hand and a Low Stock badge. On the customer view page show order history.
```

### 10. Sales invoice pages

```
Create sales invoice pages: list with search, date range and status filters and pagination; view page; edit (draft only); cancel with a required reason (posted invoices are never hard deleted; cancelling reverses stock through StockService with reversal movements); A4 print layout; PDF download. Show payment status badges. Reuse the existing components.
```

### 11. Vendors and purchase invoices

```
Create the purchase module: vendors CRUD, and purchase invoices (create with dynamic product rows and unit cost, view, edit draft, post, cancel with reason, print layout, PDF download). Posting adds stock through StockService and generates a PUR- number via DocumentNumberService. Enforce UNIQUE (vendor_id, vendor_bill_number) with a friendly validation message.
```

### 12. Debit notes

```
Create debit notes linked to a posted purchase invoice: create (select invoice, then items with quantity limited to purchased minus already returned), view, post, cancel, print, PDF. Posting deducts stock through StockService and must fail if stock would go below zero. Use DN- numbers.
```

### 13. Credit notes

```
Create credit notes linked to a posted sales invoice: create (select invoice, then items with quantity limited to sold minus already credited), view, post, cancel, print, PDF. Posting adds stock back through StockService. Use CN- numbers and show the credit note on the original invoice view page.
```

### 14. Inventory

```
Create an Inventory page listing current stock per product with a low-stock filter, and a stock ledger page for stock_movements filterable by product, date range and movement type, showing quantity change and stock after each movement with a link to the source document. Add a manual stock adjustment form (product, signed quantity, required reason) that goes through StockService.
```

### 15. Dashboard

```
Create a dashboard with summary cards (today's sales, this month's sales, this month's purchases, low-stock count), a 7-day sales line chart and a top 5 products bar chart using Chart.js (installed via npm), a low-stock panel with a Create Purchase shortcut, and a recent invoices table. Load chart data through small JSON endpoints with jQuery.
```

### 16. Reports

```
Create a Reports section with filters and CSV export for: sales by date range, purchase by date range, stock valuation (stock on hand times unit price), customer outstanding and vendor outstanding. Show totals at the bottom of each report.
```

### 17. Remaining tests

```
Add tests for: purchase posting increases stock; debit note reduces stock and fails below zero; debit and credit note quantity limits; credit note adds stock back; cancelling a sales invoice reverses stock with reversal movements; cancelled or posted documents cannot be edited; document numbers are unique and sequential; stock_after in the ledger always matches stock_on_hand. Add one concurrency-style test that places two orders for the last unit and asserts only one succeeds. Run the whole suite and fix failures.
```

### 18. Review and polish

```
Review the whole project against the rules in .cursor/rules and @docs/schema.md. List any place where stock is changed outside StockService, any controller containing business logic, any missing validation, any N+1 query, and any missing index. Fix what you find, then run the tests again.
```

### 19. README

```
Write a README.md with: setup steps (composer, npm, .env, migrate --seed), how to run the queue worker, how to run tests, the API documentation with sample requests and responses for the three assignment endpoints, a schema overview, a module overview, and an Assumptions and Trade-offs section covering: rounding to the nearest rupee, the wireframe's inconsistent sample amounts, integer paise for money, locking strategy, posted documents never hard deleted, no authentication on the API, and the items left for future scope.
```

---

## B2. Multi-company and users

### C-A. Inspect and plan (no code)

```
We are adding multi-company and user support to the existing app. Inspect all current migrations, models, services, controllers, jobs, seeders and tests. Without writing code, list: (1) every table that needs company_id, created_by and updated_by; (2) every unique constraint that must become unique per company; (3) every place that queries or creates records outside normal Eloquent (services, jobs, reports, raw queries, sequences) and needs company handling; (4) a step-by-step migration plan that keeps existing seeded data working. Use @docs/schema.md and the project rules.
```

### C-B. Migrations

```
Create NEW migrations (do not edit old ones): companies (name, code unique, gstin nullable, address, phone, email, is_active, timestamps, softDeletes); company_user pivot (company_id, user_id, role string admin/manager/cashier, unique pair); add is_active to users. Add company_id foreign key (restrictOnDelete, indexed) to products, customers, vendors, sales_invoices, sales_invoice_items, purchase_invoices, purchase_invoice_items, credit_notes, credit_note_items, debit_notes, debit_note_items, payments, stock_movements, number_sequences. Add created_by and updated_by (nullable foreign keys to users) to every master and document table, and created_by to stock_movements and payments. Replace the global unique constraints with composite unique constraints including company_id: product code, customer email, vendor email, invoice numbers, note numbers, idempotency key, and number_sequences (company_id, type, year). Backfill existing rows into a default company. Do not run migrate:fresh yet; show me the migrations first.
```

### C-C. Tenancy core

```
Create a CurrentCompany service (set, get, id, user membership check), a BelongsToCompany trait (global scope on company_id, creating hook setting company_id and created_by, updating hook setting updated_by, helper to run code withoutCompanyScope), an Auditable trait if needed, and apply them to every business model. Update DocumentNumberService and StockService so sequences and stock movements are written with the company_id and the acting user. Controllers must never accept company_id, created_by or updated_by from request input. Explain how the global scope behaves in queued jobs and artisan commands.
```

### C-D. Auth and company switching

```
Add simple custom authentication without any starter kit: login and logout pages in Blade with Tailwind, a company selection page shown after login (skipped if the user has one company), and a company switcher in the top bar. Create middleware EnsureCompanySelected that validates the session company against company_user membership and sets CurrentCompany. Protect all web routes. Add role checks with policies: admin manages companies and users, manager manages all operational modules, cashier can only create and view sales invoices.
```

### C-E. Company and user management

```
Create admin-only pages: companies CRUD (with activate/deactivate), and users CRUD (name, email, password, active flag) with an assignment panel where an admin allocates companies and a role to each user. Prevent removing the last admin of a company and prevent a user from deactivating their own account. Use the existing Blade components and jQuery for modals and confirmations.
```

### C-F. API auth

```
Install Laravel Sanctum. Add POST /api/login (email, password) returning a token and the list of the user's companies, and POST /api/logout. Protect all /api routes with auth:sanctum and a middleware that reads the X-Company-Id header, validates membership, and sets CurrentCompany; return 403 if the user is not a member. Update the three assignment endpoints to work under this and return 404 for other companies' records. Update the New Sales Invoice page and dashboard AJAX calls so they work with the session company (use the web session for the UI, not tokens).
```

### C-G. Queue job and audit display

```
Update the order-confirmation job so it stores company_id and user_id, restores the company context inside handle(), and generates the PDF with that company's name, address and GSTIN in the header. Update all invoice and note print and PDF layouts to show the company details. On every list and view page, show "Created by" and "Updated by" with timestamps, and add the created_by user to the stock ledger rows.
```

### C-H. Seeders

```
Update the seeders: 2 companies; 4 users (an admin for both companies, a manager for company one, a cashier for company two, one user with no company assignments); products, customers, vendors and sample invoices per company with different stock levels. Print the demo logins in the seeder's console output and make all demo passwords "password". Then run migrate:fresh --seed and fix any errors.
```

### C-I. Tests

```
Update existing tests to authenticate and select a company, then add tests for: user cannot see or open another company's records (404); same product code and customer email allowed in two companies but rejected twice in one; document numbers sequential per company; stock movements and invoices carry the correct company_id and created_by; cashier cannot access purchase or user management; API returns 403 for a company the user does not belong to; the queued job restores the company context; stock is separate for each company. Run the full suite and fix failures.
```

### C-J. Docs

```
Update @docs/schema.md and the README: new tables and columns, roles and permissions table, demo logins, how to log in via the API and call the three assignment endpoints with the X-Company-Id header, and an Assumptions section covering per-company uniqueness and the role design.
```

---

## B3. UI improvements (screenshots attached to these prompts)

### UI-1. Action menu component (screenshots attached)

```
Create a reusable Blade component x-action-menu for table rows. It renders a small square kebab (three vertical dots) button in the last column; clicking opens a dropdown with icon plus label items. Requirements: menu items are passed as a slot or array with optional dividers and a danger style (red) for Delete or Cancel; the dropdown uses fixed positioning calculated with jQuery so it is never clipped by the table's overflow-x scroll; it closes on outside click, on Escape and on scroll; only one menu open at a time; keyboard accessible. Destructive items open the existing confirmation modal. Keep the current colour palette. Do not change any page yet except the sales invoice list, where you replace the View, Edit, Delete links with this component. Show actions by status: draft = View, Edit, Print, Delete; posted = View, Print, Download PDF, Create Credit Note, Cancel; cancelled = View, Print. Respect existing role permissions.
```

### UI-2. Listing toolbar (screenshot attached)

```
On the sales invoice list page, rebuild the header as a toolbar like the attached screenshot (same layout idea, keep our existing colours): page title on the left with a date range picker next to it (presets: Today, This Week, This Month, Previous Month, Custom; default This Month); on the right a search box with a magnifier icon and a clear (x) button, a Reset button that clears all filters, a Filter button that opens a side drawer (status, customer, payment status, amount range) and shows a red badge with the number of active filters, and an Export CSV button. Search is debounced (400 ms) and runs through AJAX that reloads only the table body and footer, and every control updates the URL query string so the page can be refreshed or shared. Create these as reusable Blade components (x-list-toolbar, x-filter-drawer) driven by a config array, so I can reuse them on other list pages.
```

### UI-3. Table, sorting, pagination, totals (screenshot attached)

```
Restyle the sales invoice table like the attached screenshot, keeping our colours: a select-all checkbox column, S.NO that continues across pages, sortable column headers with up/down arrow icons (sort and direction in the query string, allow only whitelisted columns), a status pill (Unpaid red, Partial amber, Paid green, Cancelled grey), invoice number as a link, party name with a round avatar showing the first letter, and the action menu in the last column. Under the rows add summary rows for Subtotal and Grand Total calculated for the whole filtered result (all pages, excluding cancelled invoices), not just the current page. Add a footer in a soft background with "Showing X to Y of Z entries" on the left, a per-page dropdown (10, 25, 50, 100) and numbered pagination with previous and next on the right. Add a friendly empty state with an icon and a "Clear filters" button. When rows are selected show a small bulk bar with "Export selected". Create it as a reusable x-data-table component and keep all logic server side using Laravel's paginate and query string persistence (withQueryString).
```

### UI-4. Roll out to all list pages

```
Apply the x-list-toolbar, x-data-table, x-filter-drawer and x-action-menu components to these list pages: purchase invoices, credit notes, debit notes, products, customers, vendors, stock ledger, users and companies. Per page define sensible columns, filters, searchable fields and menu actions that follow our status rules. Show the totals rows only where they make sense (invoices and notes). Do not change business logic or routes. Run the existing tests and fix any failures caused by the changes.
```

### UI-5. Add page layout (screenshot attached)

```
Redesign the New Sales Invoice page like the attached screenshot, keeping our existing colours. Use a two-column layout: on the left a header form in bordered field cards (small label above, value or placeholder inside, dropdown arrow where needed) for Customer (searchable, with email and name auto-fill), Invoice Date, Due Date, Payment Mode and Notes; on the right a summary card showing Ledger Outstanding for the selected customer (loaded by AJAX from existing data) and an Order Summary card with subtotal, tax, round-off, grand total, amount received and balance to return (with the denomination breakdown). Create reusable Blade components for the field card (x-field) and the side card (x-summary-card). Keep all existing API calls and validation; this is a layout change only. Make it responsive (stacked on mobile). Do not add WhatsApp, agent, recurring or reminder features.
```

### UI-6. Line items table (screenshot attached)

```
Rebuild the line items section like the attached screenshot, keeping our colours. Columns: S.NO (with a drag handle), Product, Qty, Rate, Tax, Amount, and a remove button. In the Product cell use a searchable select with two small read-only boxes under it: Available Qty (live from stock, shown in red when quantity exceeds it) and Product Code. Qty has a numeric input; Rate is prefilled from the product price (editable by managers only); Tax shows the product's tax percentage and the tax amount; Amount is calculated live. Below the table add an Add Line Item button, a "scan or type product code" input where pressing Enter adds the matching product or increments its quantity if it already exists, and a Total QTY box on the right. Rules: duplicate products merge into one row, keyboard flow Tab then Enter adds a new row and focuses the product field, empty rows are ignored on submit, and server-side validation errors appear under the matching row. The server stays the source of truth for totals. Use jQuery only.
```

### UI-7. Other add pages

```
Apply the same add-page layout (x-field, x-summary-card) and the same line items component to the purchase invoice, credit note and debit note add pages. Extract the line items table into a reusable Blade partial plus one jQuery module configured per document type (rate source: price or cost; quantity limit: stock, purchased quantity or sold quantity). For credit and debit notes show the maximum returnable quantity per row. Keep existing validation and business rules. Run the tests and fix failures.
```

### UI-8. Final check

```
Review all changed pages for consistency: spacing, font sizes, button styles, focus states, empty and loading states, mobile layout at 375px and tablet at 768px, and keyboard navigation. List any inconsistencies you find and fix them. Do not change business logic.
```

---

## B4. Sales and purchase receipts

### R-A. Inspect and plan (no code)

```
We are adding sales receipts and purchase receipts. First inspect the existing payments table, sales and purchase invoice models and services, credit and debit note services, DocumentNumberService, the invoice list pages, the customer and vendor pages, dashboard and reports. Following the receipts rules and the Receipts section of @docs/schema.md, list without writing code: (1) every file and table that must change; (2) every place that currently calculates payment_status, outstanding or ledger outstanding; (3) how credit and debit notes must change the invoice balance; (4) a migration plan including backfill of paid_paise, credited_paise and debited_paise for existing data.
```

### R-B. Migrations and models

```
Create NEW migrations (do not edit old ones) for: sales_receipts, purchase_receipts, the added columns on payments, sales_invoices and purchase_invoices, and the new number sequence types, exactly as in the Receipts section of @docs/schema.md. Include backfill logic. Create models with BelongsToCompany and audit traits, PHP enums for receipt status and payment method, relationships (receipt hasMany payments, invoice hasMany payments), accessors for balance, and factories and seeders (a few receipts per company, including one partial payment and one advance). Run migrate:fresh --seed and fix errors.
```

### R-C. Allocation service

```
Create a ReceiptService used by both receipt types, with these methods: unpaidInvoices(party) returning posted invoices with balance > 0, oldest first, including due date and days overdue; suggestAllocation(party, amount) doing oldest-first allocation; create(data) that in one DB transaction validates the party, locks the invoice rows with lockForUpdate in ascending id order, rechecks each balance, rejects any allocation above the balance or any total above the amount, creates the receipt with a number from DocumentNumberService, creates one payments row per allocation, updates paid_paise and payment_status on each invoice, and stores the remainder as unallocated_paise; cancel(receipt, reason) that marks payments reversed_at and recalculates the invoices; allocateAdvance(receipt, allocations) that applies unallocated money later. Also update the credit and debit note services so posting or cancelling a note updates credited_paise or debited_paise and payment_status, and make invoice cancellation fail when active payments exist. Add clear exceptions with readable messages. No controllers yet.
```

### R-D. Sales receipt pages

```
Build the Sales Receipt module in Blade, Tailwind and jQuery using the existing components (x-field, x-summary-card, x-data-table, x-list-toolbar, x-action-menu). List page with search, date range, status filters, totals and an action menu (View, Print, Download PDF, Cancel). Add page layout: header cards for Customer (searchable), Receipt Date, Payment Method, Reference No, Amount Received, Notes; a right-side card showing the customer's outstanding balance and available advance. After a customer is selected, load their unpaid invoices by AJAX into a table with columns: checkbox, Invoice No, Date, Due Date (with an overdue badge), Total, Paid and Credited, Balance, Allocate Now (editable, max = balance). Buttons: Auto Allocate (oldest first from the amount received) and Clear. Selecting a row's checkbox fills its balance up to the remaining amount. Show a live footer: Amount Received, Allocated, Unallocated (will be kept as advance). Validate on the client and server, show errors inline per row, block submit when allocated exceeds the amount, and disable the button while submitting. All totals are rechecked by the server.
```

### R-E. Receipt view, print, cancel, advance

```
Add to sales receipts: a view page showing receipt details and the allocation table (invoice, amount, date), an A4 print layout and PDF download with company details, a Cancel action with a required reason (blocked if already cancelled), and an Allocate Advance action when unallocated_paise > 0 that opens the unpaid invoices of that customer. Show created by and updated by.
```

### R-F. Purchase receipts

```
Build the Purchase Receipt module as a mirror of Sales Receipts for vendors and purchase invoices, with the PAY- numbering, vendor outstanding card, unpaid purchase invoices table (net of debit notes), auto allocate, list, view, print, PDF, cancel and allocate advance. Reuse the shared ReceiptService and extract the UI into shared Blade partials and one jQuery module configured per side rather than duplicating code.
```

### R-G. Integrate receipts everywhere

```
Integrate receipts everywhere: (1) on sales and purchase invoice view pages show Total, Credited or Debited, Paid, Balance and a payment history table linking to each receipt; (2) in the invoice list action menu add "Receive Payment" (sales) and "Make Payment" (purchase) for posted invoices with a balance, opening the receipt add page with the party and that invoice preselected; (3) make the Ledger Outstanding card on the add invoice pages use real balances; (4) update the customer and vendor view pages with outstanding, advance and a statement (invoices, notes, receipts with a running balance) and a CSV export; (5) update the dashboard with total receivable, total payable and an overdue count; (6) update the outstanding reports to use the new balances and add an ageing report (0 to 30, 31 to 60, 61 to 90, over 90 days). Do not change the business rules.
```

### R-H. Tests

```
Write tests for: receipt created with full, partial and oldest-first allocation; allocation above an invoice balance rejected; total allocated above amount rejected; remainder stored as advance and allocated later; payment_status moves unpaid, partial, paid correctly; credit note reduces balance and can make an invoice paid; cancelled receipt reverses allocations and restores balances; invoice with active payments cannot be cancelled; cancelled or already paid invoices cannot be allocated; two simultaneous receipts cannot overpay the same invoice; receipts and unpaid lists are isolated per company; purchase side mirrors the sales side; unpaid invoices endpoint excludes drafts and cancelled invoices. Run the whole suite and fix failures.
```

### R-I. Docs

```
Update @docs/schema.md and the README with the receipts tables and columns, the balance formula, allocation and cancellation rules, new routes and a short explanation of the advance behaviour in the Assumptions section.
```

---

## B5. Fix and follow-up prompts

### F-1. Customer order history route

```
The route GET api/customers/{email}/orders exists in route:list but a request to /api/customers/asha@example.com/orders returns NotFoundHttpException. Check routes/api.php for a where constraint or route cache issue and fix it so emails with @ and dots work. Also add GET /api/customers/orders?email= as an equivalent endpoint using the same controller method, keeping Sanctum and the X-Company-Id middleware. Add feature tests for both URLs with an email address, and update the README examples with the exact working URLs and required headers.
```

### F-2. Threshold validation

```
Validate the threshold query parameter on GET /api/products/low-stock as an optional integer between 0 and 100000, return 422 for invalid values, and add feature tests for valid, missing and invalid thresholds.
```

---

# Appendix: Rules added to .cursor/rules/erp-business-rules.mdc

These were added to the rules file (applied automatically by Cursor), not typed as chat prompts.

### Company and user rules

```
# Companies and users
- Every business table has company_id. Models use the BelongsToCompany trait: a global scope filters by the active company and a creating hook sets company_id and created_by.
- Product code, customer email, vendor email, document numbers and idempotency keys are unique per company.
- Active company comes from the session (web) or the X-Company-Id header (API), always validated against company_user membership.
- Jobs must carry company_id and restore the company context; never rely on the session inside a job.
- Records of another company must return 404.
- created_by and updated_by are set automatically on every document and master record; never accept them from request input.
```

### Receipt rules

```
# Receipts
- Sales receipts (customer pays us) and purchase receipts (we pay a vendor) allocate money to posted invoices through payments rows linked to the receipt. No other place stores paid amounts.
- Invoice balance = grand_total - credited (or debited) - paid, never below zero. Only posted invoices with balance > 0 can receive allocations.
- Each allocation <= the invoice balance; total allocated <= receipt amount; the remainder is kept as unallocated (advance).
- Allocation locks invoice rows with lockForUpdate in ascending id order and rechecks balances inside the transaction.
- Posted receipts are immutable; cancel only, with a reason. Cancelling marks the payment rows reversed_at and recalculates paid_paise and payment_status.
- An invoice with active payments cannot be cancelled until its receipts are cancelled.
- payment_status: unpaid when paid + credited = 0, paid when balance = 0, otherwise partial.
- Receipt numbers per company and year: RCT- (sales), PAY- (purchase), through DocumentNumberService.
```
