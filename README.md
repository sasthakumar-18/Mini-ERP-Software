# Mini ERP

Mini ERP for multi-company counter sales, purchases, returns, inventory, and reports. The UI is Blade, Tailwind CSS, and jQuery. Money is stored as integer paise. Stock changes only through `StockService`. Each company has its own catalog, customers, vendors, documents, and stock.

## Requirements

- PHP 8.3 or newer
- Composer
- Node.js 20.19+ or 22.12+ and npm
- MySQL or MariaDB, or SQLite

## Setup

1. Install PHP dependencies:

```bash
composer install
```

2. Install frontend dependencies and build assets:

```bash
npm install
npm run build
```

3. Create the environment file and application key:

```bash
copy .env.example .env
php artisan key:generate
```

On macOS or Linux use `cp .env.example .env`.

4. Configure the database in `.env`.

SQLite (the `.env.example` default):

```env
DB_CONNECTION=sqlite
```

Then create the database file if it does not exist:

```bash
type nul > database/database.sqlite
```

On macOS or Linux use `touch database/database.sqlite`.

MySQL or MariaDB:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=order_task
DB_USERNAME=root
DB_PASSWORD=
```

Optional inventory setting:

```env
LOW_STOCK_THRESHOLD=10
QUEUE_CONNECTION=database
MAIL_MAILER=log
```

5. Run migrations and seed two companies, demo users, and sample catalog and invoices:

```bash
php artisan migrate --seed
```

To rebuild from scratch:

```bash
php artisan migrate:fresh --seed
```

The seeder prints the demo logins. Every demo password is `password`.

6. Serve the app. With Laravel Herd the site is available at `http://mini-erp-software.test`. Otherwise:

```bash
php artisan serve
```

For local frontend work you can also run `npm run dev`.

## Demo logins

Sign in at `/login`. A user with one company goes straight to the dashboard. A user with two companies chooses a company first. The top bar can switch company later.

| Role | Email | Password | Companies |
| --- | --- | --- | --- |
| Admin | `test@example.com` | `password` | Default Company, Northwind Traders |
| Manager | `manager@example.com` | `password` | Default Company |
| Cashier | `cashier@example.com` | `password` | Northwind Traders |
| Unassigned | `unassigned@example.com` | `password` | None |

The unassigned user can sign in, then sees that the account is not assigned to an active company. After a fresh seed, Default Company is id `1` and Northwind Traders is id `2`. Assam Tea 500g (`TEA-500G`) is product id `7` in Default Company and id `27` in Northwind Traders.

## Queue worker

Order confirmation mail is queued after a successful `POST /api/orders`. With `QUEUE_CONNECTION=database`, start a worker:

```bash
php artisan queue:work
```

The job builds a PDF bill, sends mail through the log mailer, and writes `Order confirmation sent.` to `storage/logs/laravel.log`. It retries up to 3 times with backoff of 10, 60, and 180 seconds.

To process whatever is already queued and then exit:

```bash
php artisan queue:work --stop-when-empty
```

## Tests

PHPUnit uses in-memory SQLite. Pest is not installed.

```bash
php artisan test
```

Or:

```bash
composer test
```

## Postman

Import `docs/postman/Mini-ERP.postman_collection.json` and `docs/postman/Mini-ERP.postman_environment.json`. Select the **Mini ERP** environment. Run **Login** first so the test script stores `token` and `company_id`, then run the other requests in order. Logout revokes the token, so send it last if you still need the later authenticated calls to succeed.

The collection sends `Accept: application/json`, `Authorization: Bearer {{token}}`, and `X-Company-Id: {{company_id}}`. Login uses no auth. JSON bodies also send `Content-Type: application/json`. Create Order sends `Idempotency-Key: {{$guid}}`. Money in request bodies is integer paise.

## API documentation

Base URL: `http://mini-erp-software.test/api` (or `http://127.0.0.1:8000/api`).

Send `Accept: application/json`. Money fields are integer paise (`22100` = ₹221.00). After a fresh `migrate --seed`, Assam Tea 500g (`TEA-500G`) is product id `7` in Default Company (`X-Company-Id: 1`). Invoice numbers, row ids, timestamps, and stock on hand change as the database is used.

The three assignment endpoints are documented here. The sales screen also uses `GET /api/customers/lookup?email=`, `POST /api/orders/preview`, and `GET /api/customers/{email}/outstanding`. Those UI calls use the web session, not a Bearer token.

### POST /api/login

Exchanges email and password for a Sanctum token and the user's active companies. Use a company `id` from that list as `X-Company-Id` on later calls.

```http
POST /api/login
Accept: application/json
Content-Type: application/json
```

```json
{
  "email": "test@example.com",
  "password": "password"
}
```

#### Sample success response (200)

```json
{
  "token": "1|plainTextTokenFromSanctum",
  "token_type": "Bearer",
  "companies": [
    {
      "id": 1,
      "name": "Default Company",
      "code": "DEFAULT",
      "role": "admin"
    },
    {
      "id": 2,
      "name": "Northwind Traders",
      "code": "NORTH",
      "role": "admin"
    }
  ]
}
```

Invalid credentials or an inactive account return 422. Login is rate limited.

### POST /api/logout

Revokes the current token. Send `Authorization: Bearer {token}`.

```http
POST /api/logout
Accept: application/json
Authorization: Bearer 1|plainTextTokenFromSanctum
```

```json
{
  "message": "Logged out."
}
```

### Calling the assignment endpoints

Every assignment request needs:

- `Authorization: Bearer {token}` from `POST /api/login`
- `X-Company-Id: {company id}` for a company the user belongs to

Missing or invalid token: 401. Missing `X-Company-Id`, or a company the user does not belong to: 403. A record that belongs to another company: 404.

### POST /api/orders

Creates a posted counter sale in the selected company in one transaction: find or create the customer by email, merge duplicate product lines, check stock, calculate totals, reject underpayment, write the invoice and cash payment, deduct stock, and queue the confirmation job.

Optional header: `Idempotency-Key` (max 100 characters). A repeated key in the same company returns the same invoice with HTTP 200 and does not deduct stock again. The first successful create returns HTTP 201.

#### Sample request

```http
POST /api/orders
Accept: application/json
Content-Type: application/json
Authorization: Bearer 1|plainTextTokenFromSanctum
X-Company-Id: 1
Idempotency-Key: readme-sample-1
```

```json
{
  "customer_email": "readme.sample@example.com",
  "customer_name": "Asha Rao",
  "items": [
    { "product_id": 7, "quantity": 1 }
  ],
  "amount_received": 25000
}
```

`amount_received` is paise. `25000` is ₹250.00.

#### Sample success response (201)

```json
{
  "data": {
    "id": 7,
    "invoice_number": "INV-2026-0006",
    "status": "posted",
    "invoice_date": "2026-12-22",
    "customer": {
      "id": 16,
      "name": "Asha Rao",
      "email": "readme.sample@example.com",
      "phone": null
    },
    "items": [
      {
        "id": 8,
        "product_id": 7,
        "product_code": "TEA-500G",
        "product_name": "Assam Tea 500g",
        "quantity": 1,
        "unit_price_paise": 21000,
        "tax_percent": "5.00",
        "line_subtotal_paise": 21000,
        "line_tax_paise": 1050,
        "line_total_paise": 22050
      }
    ],
    "subtotal_paise": 21000,
    "tax_paise": 1050,
    "round_off_paise": 50,
    "grand_total_paise": 22100,
    "amount_received_paise": 25000,
    "balance_returned_paise": 2900,
    "change_denominations": {
      "notes": [
        { "denomination_rupees": 20, "count": 1 },
        { "denomination_rupees": 5, "count": 1 },
        { "denomination_rupees": 2, "count": 2 }
      ],
      "remaining_paise": 0
    },
    "payment_status": "paid",
    "payments": [
      {
        "id": 6,
        "amount_paise": 22100,
        "method": "cash",
        "paid_at": "2026-12-22T22:46:56+00:00"
      }
    ],
    "posted_at": "2026-12-22T22:46:56+00:00"
  }
}
```

Invoice numbers, IDs, and timestamps vary. Totals for this product and quantity stay the same: tax ₹10.50, round-off +₹0.50, grand total ₹221.00, change ₹29.00.

#### Sample insufficient-stock response (422)

```json
{
  "message": "Insufficient stock for Packaged Drinking Water 1L. Available quantity: 1.",
  "errors": {
    "items": [
      "Insufficient stock for Packaged Drinking Water 1L. Available quantity: 1."
    ]
  },
  "product_id": 20,
  "product_name": "Packaged Drinking Water 1L",
  "available_quantity": 1,
  "requested_quantity": 5
}
```

#### Sample underpayment response (422)

Request with the same tea line and `"amount_received": 100`:

```json
{
  "message": "Amount received is below the grand total.",
  "errors": {
    "amount_received": [
      "Amount received is below the grand total."
    ]
  },
  "amount_received_paise": 100,
  "grand_total_paise": 22100
}
```

Validation failures for missing fields also return 422 with an `errors` object.

### GET /api/customers/{email}/orders

Paginated order history for one customer, newest first, with customer, items, and payments eager loaded. Page size is 15. URL-encode the email.

Unknown email: 404. Invalid email: 422.

#### Sample request

```http
GET /api/customers/readme.sample@example.com/orders
Accept: application/json
Authorization: Bearer 1|plainTextTokenFromSanctum
X-Company-Id: 1
```

#### Sample success response (200)

```json
{
  "data": [
    {
      "id": 7,
      "invoice_number": "INV-2026-0006",
      "status": "posted",
      "invoice_date": "2026-12-22",
      "customer": {
        "id": 16,
        "name": "Asha Rao",
        "email": "readme.sample@example.com",
        "phone": null
      },
      "items": [
        {
          "id": 8,
          "product_id": 7,
          "product_code": "TEA-500G",
          "product_name": "Assam Tea 500g",
          "quantity": 1,
          "unit_price_paise": 21000,
          "tax_percent": "5.00",
          "line_subtotal_paise": 21000,
          "line_tax_paise": 1050,
          "line_total_paise": 22050
        }
      ],
      "subtotal_paise": 21000,
      "tax_paise": 1050,
      "round_off_paise": 50,
      "grand_total_paise": 22100,
      "amount_received_paise": 25000,
      "balance_returned_paise": 2900,
      "change_denominations": {
        "notes": [
          { "denomination_rupees": 20, "count": 1 },
          { "denomination_rupees": 5, "count": 1 },
          { "denomination_rupees": 2, "count": 2 }
        ],
        "remaining_paise": 0
      },
      "payment_status": "paid",
      "payments": [
        {
          "id": 6,
          "amount_paise": 22100,
          "method": "cash",
          "paid_at": "2026-12-22T22:46:56+00:00"
        }
      ],
      "posted_at": "2026-12-22T22:46:56+00:00"
    }
  ],
  "links": {
    "first": "http://mini-erp-software.test/api/customers/readme.sample@example.com/orders?page=1",
    "last": "http://mini-erp-software.test/api/customers/readme.sample@example.com/orders?page=1",
    "prev": null,
    "next": null
  },
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 1,
    "path": "http://mini-erp-software.test/api/customers/readme.sample@example.com/orders",
    "per_page": 15,
    "to": 1,
    "total": 1
  }
}
```

### GET /api/products/low-stock

Active products whose stock is at or below the threshold. If `reorder_level` is set, that value is the threshold. Otherwise the product uses `threshold` from the query string, or `LOW_STOCK_THRESHOLD` / `config('inventory.low_stock_threshold')` (default 10).

#### Sample request

```http
GET /api/products/low-stock
Accept: application/json
Authorization: Bearer 1|plainTextTokenFromSanctum
X-Company-Id: 1
```

```http
GET /api/products/low-stock?threshold=5
Accept: application/json
Authorization: Bearer 1|plainTextTokenFromSanctum
X-Company-Id: 1
```

A negative or non-integer `threshold` returns 422.

#### Sample success response (200)

Default threshold of 10. Names are sorted A–Z. Stock on hand below is from a running database after seed; a fresh seed starts Packaged Drinking Water 1L at `0`.

```json
{
  "data": [
    {
      "id": 17,
      "code": "PEN-BLU",
      "name": "Blue Ball Pen Pack of 10",
      "unit_price_paise": 8000,
      "tax_percent": "12.00",
      "stock_on_hand": 2,
      "reorder_level": 8,
      "is_active": true
    },
    {
      "id": 14,
      "code": "DETG-1KG",
      "name": "Detergent Powder 1kg",
      "unit_price_paise": 12500,
      "tax_percent": "18.00",
      "stock_on_hand": 14,
      "reorder_level": 16,
      "is_active": true
    },
    {
      "id": 12,
      "code": "SHAMP-180",
      "name": "Herbal Shampoo 180ml",
      "unit_price_paise": 16500,
      "tax_percent": "18.00",
      "stock_on_hand": 9,
      "reorder_level": null,
      "is_active": true
    },
    {
      "id": 19,
      "code": "BULB-9W",
      "name": "LED Bulb 9W",
      "unit_price_paise": 14500,
      "tax_percent": "18.00",
      "stock_on_hand": 11,
      "reorder_level": 12,
      "is_active": true
    },
    {
      "id": 20,
      "code": "WATER-1L",
      "name": "Packaged Drinking Water 1L",
      "unit_price_paise": 2000,
      "tax_percent": "18.00",
      "stock_on_hand": 1,
      "reorder_level": null,
      "is_active": true
    },
    {
      "id": 3,
      "code": "SUGAR-5KG",
      "name": "Refined Sugar 5kg",
      "unit_price_paise": 24500,
      "tax_percent": "5.00",
      "stock_on_hand": 8,
      "reorder_level": null,
      "is_active": true
    },
    {
      "id": 5,
      "code": "OIL-1L",
      "name": "Sunflower Oil 1L",
      "unit_price_paise": 16500,
      "tax_percent": "5.00",
      "stock_on_hand": 18,
      "reorder_level": 20,
      "is_active": true
    },
    {
      "id": 9,
      "code": "MILK-1L",
      "name": "Toned Milk 1L",
      "unit_price_paise": 6200,
      "tax_percent": "0.00",
      "stock_on_hand": 3,
      "reorder_level": null,
      "is_active": true
    },
    {
      "id": 6,
      "code": "DAL-1KG",
      "name": "Toor Dal 1kg",
      "unit_price_paise": 14200,
      "tax_percent": "5.00",
      "stock_on_hand": 6,
      "reorder_level": 12,
      "is_active": true
    },
    {
      "id": 2,
      "code": "WHEAT-10KG",
      "name": "Whole Wheat Atta 10kg",
      "unit_price_paise": 52000,
      "tax_percent": "5.00",
      "stock_on_hand": 4,
      "reorder_level": null,
      "is_active": true
    }
  ]
}
```

## Schema overview

Full column lists are in [`docs/schema.md`](docs/schema.md).

| Table | Role |
| --- | --- |
| `users` | Sign-in accounts. `is_active` blocks login when false. Email is unique globally. |
| `companies` | Tenant records: name, unique `code`, GSTIN, address, phone, email, `is_active`. Soft deleted. |
| `company_user` | Membership and role (`admin`, `manager`, `cashier`). Unique `(company_id, user_id)`. |
| `personal_access_tokens` | Sanctum API tokens. |
| `products` | Per-company catalog, selling price, tax, `stock_on_hand`, optional `reorder_level`. Soft deleted. Unique `(company_id, code)`. `stock_on_hand >= 0`. |
| `customers` | Per-company counter-sale customers. Unique `(company_id, email)`. Soft deleted. |
| `vendors` | Per-company purchase vendors. Unique `(company_id, email)`. Soft deleted. |
| `number_sequences` | Per-company, per-type, per-year counters for `INV-`, `PUR-`, `CN-`, `DN-`, `RCT-`, and `PAY-` numbers. Unique `(company_id, type, year)`. |
| `sales_invoices` / `sales_invoice_items` | Sales documents. Line snapshots of code, name, price, and tax. Stores `paid_paise`, `credited_paise`, `due_date`, and `payment_status`. Unique `(company_id, invoice_number)` and `(company_id, idempotency_key)`. |
| `purchase_invoices` / `purchase_invoice_items` | Purchase documents. Stores `paid_paise`, `debited_paise`, `due_date`, and `payment_status`. Unique vendor bill per vendor in the company. |
| `credit_notes` / `credit_note_items` | Returns against a posted sales invoice. Unique `(company_id, note_number)`. |
| `debit_notes` / `debit_note_items` | Returns against a posted purchase invoice. Unique `(company_id, note_number)`. |
| `sales_receipts` | Customer receipts. `RCT-` numbers, amount, allocated and unallocated paise, status `posted` or `cancelled`. Unique `(company_id, receipt_number)`. |
| `purchase_receipts` | Vendor payments. `PAY-` numbers and the same amount, allocation, and status columns as sales receipts. Unique `(company_id, receipt_number)`. |
| `payments` | Allocation ledger. Morphs to a sales or purchase invoice. Optional morph to a receipt. `reversed_at` marks a cancelled allocation. Counter-sale rows have `receipt_id` NULL. |
| `stock_movements` | Append-only ledger: `purchase`, `sale`, `credit_note`, `debit_note`, `adjustment`, `reversal`. Stores signed `quantity_change`, `stock_after`, `company_id`, and `created_by`. |

Every business table has `company_id`. Master and document tables also store `created_by` and `updated_by`.

Invoices and notes use statuses `draft`, `posted`, and `cancelled`. Receipts use `posted` and `cancelled`. Posted rows stay on record. Cancel writes a reason and, when stock had moved, opposite `reversal` movements.

## Module overview

| Module | What it does |
| --- | --- |
| Login and companies | Custom login and logout. Company selection after login when the user has more than one company. Top-bar company switcher. |
| Companies and users | Admin-only CRUD. Assign companies and a role to each user. Prevent removing the last admin of a company and prevent a user from deactivating their own account. |
| Dashboard | Today and month sales, month purchases, low-stock count, total receivable, total payable, overdue invoice count, 7-day sales chart, top 5 products, low-stock panel with Create Purchase, recent invoices. Chart JSON: `/dashboard/charts/sales`, `/dashboard/charts/top-products`. |
| Products | CRUD, search, stock on hand, low-stock badge. Opening stock is applied through `StockService`. |
| Customers | CRUD, order history, outstanding, advance, running statement, and CSV export on the customer view. |
| Vendors | CRUD, purchase history, outstanding, advance, running statement, and CSV export on the vendor view. |
| Sales invoices | Counter sale from New Sales Invoice (`POST /api/orders`), list, view with balance and payment history, draft edit, cancel with reason, print, PDF. Receive Payment opens a sales receipt with the customer and invoice preselected. |
| Credit notes | Return against a posted sales invoice. Quantity cannot exceed sold minus already credited on posted notes. Posting adds stock and reduces the invoice balance. Numbers use `CN-`. |
| Sales receipts | Record money received from a customer, allocate it to unpaid posted invoices, keep any remainder as advance, allocate advance later, cancel with reason, print, PDF. Numbers use `RCT-`. |
| Purchase invoices | Draft, edit, post (`PUR-` number, stock in), cancel, print, PDF. View shows balance and payment history. Make Payment opens a purchase receipt with the vendor and invoice preselected. |
| Debit notes | Return against a posted purchase invoice. Posting deducts stock, cannot take stock below zero, and reduces the invoice balance. Numbers use `DN-`. |
| Purchase receipts | Record money paid to a vendor, allocate it to unpaid posted invoices, keep any remainder as advance, allocate advance later, cancel with reason, print, PDF. Numbers use `PAY-`. |
| Inventory | Current stock with low-stock filter, stock ledger filterable by product, date, and type, manual adjustment with signed quantity and required reason. |
| Reports | Sales, purchases, stock valuation (`stock_on_hand * unit_price_paise`), customer outstanding, vendor outstanding, and ageing (0–30, 31–60, 61–90, over 90 days). Each report has filters, totals, and CSV export. |

Business logic lives in services (`OrderService`, `StockService`, `InvoiceCalculator`, `DocumentNumberService`, `ReceiptService`, `InvoiceBalanceService`, `PartyStatementService`, and the document services). Controllers validate with Form Requests and return API Resources or Blade views.

## Receipt routes

Sales receipts:

- `GET /sales/receipts` list
- `GET /sales/receipts/create` add form; optional `customer_id` and `invoice_id`
- `GET /sales/receipts/customers/{customer}/open-invoices` unpaid posted invoices
- `POST /sales/receipts` create and allocate
- `GET /sales/receipts/{salesReceipt}` view
- `GET /sales/receipts/{salesReceipt}/allocate` and `POST /sales/receipts/{salesReceipt}/allocate` apply advance
- `POST /sales/receipts/{salesReceipt}/cancel` cancel with reason
- `GET /sales/receipts/{salesReceipt}/print` and `GET /sales/receipts/{salesReceipt}/pdf`

Purchase receipts use the same pattern under `/purchases/receipts`, with `vendor_id` and `GET /purchases/receipts/vendors/{vendor}/open-invoices`.

Related routes: `GET /customers/{customer}/statement`, `GET /vendors/{vendor}/statement`, `GET /api/customers/{email}/outstanding`, `GET /purchases/invoices/vendors/{vendor}/outstanding`, `GET /reports/ageing`, `GET /reports/ageing/export`.

## Assumptions and Trade-offs

### Rounding to the nearest rupee

Each line tax is `round(line_subtotal * tax_percent / 100)` to the nearest paisa. The invoice grand total is then rounded to the nearest rupee (100 paise). `round_off_paise` stores the signed difference. Example: line total 22050 paise rounds to 22100, so round-off is +50. A remainder of 50 paise or more rounds up.

Change is broken into ₹500, ₹200, ₹100, ₹50, ₹20, ₹10, ₹5, ₹2, and ₹1. Any leftover paise is returned as `remaining_paise`.

### Wireframe sample amounts

The sales wireframe showed sample line totals and bill totals as layout examples. Those figures do not always follow quantity × unit price, per-line tax rounding, and nearest-rupee grand total. The screen therefore treats the server as the source of truth: live totals come from `POST /api/orders/preview`, and the posted bill comes from `POST /api/orders`. Displayed amounts follow `InvoiceCalculator`, even when that differs from a mockup number.

### Integer paise for money

All money columns are integers named `*_paise`. Calculations use integer arithmetic. The sales screen accepts rupees with up to two decimal places and converts them to paise before calling the API.

### Locking strategy

Stock updates lock product rows with `lockForUpdate` in ascending product id order, then update `stock_on_hand` and append a `stock_movements` row, all inside the caller’s transaction. Document numbers lock the matching `number_sequences` row in the same transaction as the document insert. Receipt allocation locks invoice rows with `lockForUpdate` in ascending id order and rechecks each balance inside the transaction. Sales, purchases, credit notes, debit notes, receipts, cancels, and adjustments share this path so concurrent posts cannot oversell, skip a number, or overpay an invoice.

### Invoice balance and receipt advances

Sales invoice balance is `grand_total_paise - credited_paise - paid_paise`. Purchase invoice balance is `grand_total_paise - debited_paise - paid_paise`. The stored balance never goes below zero. `paid_paise` is the sum of active payments for that invoice.

A receipt can be larger than the invoices it settles. Each allocation must fit the invoice balance, and the allocated total must fit the receipt amount. The remainder is stored as `unallocated_paise` and treated as an advance for that customer or vendor. Allocate Advance later applies that remainder to posted invoices that still have a balance. Cancelling a receipt reverses its allocations and restores invoice balances; unused advance is cancelled with the receipt.

### Posted documents are never hard deleted

Posted sales invoices, purchase invoices, credit notes, debit notes, and receipts stay on record. The later action is cancel with a required reason. Cancelling a posted invoice or note writes opposite `reversal` stock movements. An invoice with active payments cannot be cancelled until those receipts are cancelled. Cancelling a receipt sets `reversed_at` on its payment rows and recalculates invoice balances. Draft sales and purchase invoices can be edited. Soft deletes are used for catalog records such as products, customers, and vendors.

### Per-company uniqueness

Product code, customer email, vendor email, document numbers, vendor bill numbers, and idempotency keys are unique inside one company. Two companies may both stock `TEA-500G` or both have a customer `asha@example.com`. The same code or email twice in one company is rejected. Document numbers such as `INV-2026-0001` start again in each company. Stock is also per company: selling tea in Default Company does not change Northwind Traders stock.

### Role design

Roles live on `company_user`, so the same person can be an admin in one company and a cashier in another. Admin manages companies, users, and assignments, and can use every operational module. Manager runs operations (products, customers, vendors, sales, purchases, notes, receipts, inventory, reports) and cannot manage companies or users. Cashier is a counter role: create and view sales invoices, look up customers, view current stock, and use the dashboard. Cashier cannot open purchases, notes, receipts, reports, product CRUD, or user management. Records of another company return 404 so one tenant cannot confirm that another tenant's row exists.

### Authentication

The web UI uses session login. After login the user selects a company; middleware checks `company_user` membership and sets the active company. The assignment API uses Sanctum tokens. `POST /api/login` returns the token and companies. Protected calls send `Authorization: Bearer {token}` and `X-Company-Id`. The browser sales screen calls the same API with the session cookie. CSRF still applies to browser form posts. `created_by` and `updated_by` are set from the acting user.

### Future scope

- SMTP or another real mail transport instead of the log mailer
- Cost-based stock valuation (the current report uses selling `unit_price_paise`)
- Multi-warehouse stock
- Restoring cancelled or soft-deleted records from the UI
