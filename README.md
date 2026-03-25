# SaaS Billing Assessment

Here's my submission for the billing system assessment. I built this focusing on clean business logic, predictability, and showing off some modern PHP features. 

## Setup Instructions

1. Make sure you have PHP 8.1+ and a MySQL/MariaDB database running.
2. Create a database named `billing_saas`.
3. Import the `schema.sql` file to set up the tables and initial dummy data. You can find it now at: `database/migrations/001_schema.sql`
4. If your local DB needs a password or a different user, just update the config at `src/Infrastructure/db.php` (it defaults to `root` with no password).
5. Run the application locally in your terminal. If you are on Windows using XAMPP and PowerShell, use these exact commands:
   - **For the Main App:** `& "C:\xampp\php\php.exe" src\Http\index.php`
   - **For the Tests:** `& "C:\xampp\php\php.exe" tests\BillingTest.php`
   *(Alternatively, you can just open `http://localhost/billing-app/src/Http/index.php` in your browser. I added a `<pre>` tag at the very top so it formats nicely and doesn't look like a mess.)*

---

## Architectural Decision Records (ADRs)

I made a few specific design choices here to keep things robust but avoid over-engineering for an assessment.

### 1. Integer-based Currency (Paise)
- **Decision:** All monetary values are stored and calculated as integers (paise). 
- **Rejected:** Using floating point numbers (like `99.99`). Floats introduce weird precision bugs in PHP when you start doing division/math, especially for proration. I also skipped using a heavy library like `bcmath` or `moneyphp` because raw integers are fast natively and perfectly handle the requirements if formatted only at the display layer.

### 2. No ORM (Raw PDO)
- **Decision:** I used barebones PDO with repository interfaces (`InvoiceRepository`, `SubscriptionRepository`, etc.).
- **Rejected:** Bringing in Eloquent or Doctrine. Since this is an assessment, I wanted to show that I actually know how to write SQL and handle DB connections cleanly without hiding behind heavy framework magic.

### 3. Subscription State Machine
- **Decision:** Moved the lifecycle logic (TRIAL -> ACTIVE -> GRACE -> CANCELLED) into its own `SubscriptionStateMachine` service.
- **Rejected:** Putting all the status transition logic inside the Repositories or a "fat model". Using a dedicated state machine keeps the business rules in one place and prevents invalid state jumps from happening (like CANCELLED straight back to TRIAL).

### 4. Basic 30-day Cycle
- **Decision:** Proration and billing cycles assume a flat 30-day month.
- **Rejected:** Complex calendar month calculations (28/31 days, leap years). For the scope of this project, flat 30-day cycles make the proration logic predictable, easy to test, and keeps the formulas clean.

---

## PHP 8.x Features Used

Since the requirements permitted modern PHP, I took advantage of it to keep the code clean and readable:
- **Enums (PHP 8.1):** Used for `SubscriptionStatus`. Way better than scattering string constants everywhere across the codebase.
- **Match Expressions (PHP 8.0):** Used inside the enum to map statuses to frontend user labels cleanly.
- **Constructor Property Promotion (PHP 8.0):** Saved a ton of boilerplate inside the services (e.g., `BillingService` and `SubscriptionStateMachine`).
- **Readonly Properties (PHP 8.1):** Applied to injected repositories and DTOs (like the `Tenant` class) so things can't be mutated accidentally after instantiation.
- **Named Arguments (PHP 8.0):** Used when initializing the gateway in `index.php` to make it super obvious what parameters I was passing (`failureRate: 0.0, failFirstN: 1`).

---

## Known Limitations

There's definitely room for improvement if this were going to production today:
- **Synchronous Webhooks:** The webhook dispatcher actually blocks the script execution while it retries. In a real environment, I'd toss that JSON payload into a background queue (like Redis/RabbitMQ) so the main request finishes instantly.
- **Mock Payments:** The payment gateway is just a mock interface. An actual Stripe/Razorpay integration would need async webhook handlers to confirm payments securely, rather than doing it sequentially inline.
- **Proration Granularity:** Proration is calculated by the day. Real billing systems often do it down to the second, though day-level was sufficient for the math here.
- **Missing Ledger:** The DB schema doesn't have an append-only audit log table. For a real billing/fintech system, I'd want an immutable ledger of every single invoice/wallet event for compliance.
