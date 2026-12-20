# Barangay Health Center Records Management System - Complete System Documentation

## 1. Document Scope

This document describes the project as implemented in the inspected Laravel source code. It is not a proposal or a rewritten specification. The primary evidence is:

- Laravel routes in `routes/web.php` and `routes/console.php`
- Controllers in `app/Http/Controllers/`
- Eloquent models in `app/Models/`
- Database migrations in `database/migrations/`
- Blade views in `resources/views/`
- JavaScript in `resources/js/`
- Jobs, services, commands, notifications, middleware, rules, and tests

Features are marked as implemented only when there is an actual route, controller/model, database schema, view, or test. Features that only appear in migrations or documentation but have no application workflow are explicitly identified as incomplete or historical.

## 2. Overall System Overview

### 2.1 Purpose

The system is the records and operations platform for Barangay Esperanza Health Center in Pilar, Sorsogon. It centralizes:

- Residents and household profiles
- Household membership and household heads
- Health visits and general health records
- Immunization, maternal care, child health, and senior-citizen health programs
- Medical inventory and stock releases
- Schedule and event management
- Announcements and SMS notifications
- In-app notifications
- Reports and analytics
- System users and roles
- Audit logs
- Database backups
- Health-center system settings
- A read-only database assistant

It replaces or reduces separate paper or spreadsheet workflows by linking a resident profile to medical and program records and presenting administrative summaries through dashboards and reports.

### 2.2 Problems It Addresses

The implemented workflows support:

- Keeping one resident profile and one household structure
- Recording repeated health encounters and program participation
- Finding residents by name, health identifier, contact number, or demographic filters
- Preventing duplicate resident health records and duplicate senior-citizen records
- Tracking medicine quantity, expiry, and which resident received it
- Generating and managing announcements by resident population or health-program target
- Sending in-app alerts for schedules and inventory conditions
- Producing population, program, and schedule summaries
- Restricting sensitive operational functions by role
- Recording important activities for accountability

### 2.3 Major Modules

| Module | Implementation summary |
| --- | --- |
| Welcome/public overview | Public aggregate-only overview |
| Authentication | Login, logout, role-based redirection |
| User management | Administrator-managed staff accounts |
| Residents | Resident CRUD, household linkage, demographic filters |
| Households | Household and family-member management |
| Health records | One general medical record per resident |
| Health visits | Encounter recording and search |
| Immunization | Resident immunization records |
| Maternal care | Pregnancy and delivery care records |
| Child health | Growth, nutrition, breastfeeding, vitamin A, and deworming |
| Senior citizens | Resident senior-citizen profile and benefits |
| Medical inventory | Medicine quantities, expiry, alerts, stock-out history |
| Schedule | Health-center events and in-app reminders |
| Announcements | Targeted resident/in-household announcements |
| SMS | UniSMS queued sending, status lookup, webhook handling |
| Notifications | Database-backed Laravel notifications |
| Reports | Summary report dashboard |
| Analytics | Aggregations and graphical summaries |
| Database assistant | Role-aware read-only natural-language database queries |
| Audit logs | Activity history and filtering |
| Backups | MySQL `mysqldump` create/download/delete |
| Settings | Health-center information and preferences |

## 3. Technology and Architecture

### 3.1 Core Stack

- PHP 8.3
- Laravel 13
- Laravel authentication and session middleware
- Eloquent ORM
- MySQL for the intended operational features and backup workflow
- SQLite, MySQL, PostgreSQL, and SQL Server connection support exists in Laravel configuration, but the analytics and backup code contain MySQL-specific assumptions
- Blade templates
- Tailwind CSS 4
- Alpine.js 3
- Vite 8
- Chart.js loaded from a CDN for the administrator dashboard
- Laravel database queue
- UniSMS HTTP API
- PHPUnit 12
- Livewire 4 package exists, but no application Livewire components or Livewire views are implemented

### 3.2 Request Architecture

```mermaid
flowchart LR
    Browser --> Routes["routes/web.php"]
    Routes --> Auth["auth / guest middleware"]
    Routes --> Role["role middleware"]
    Auth --> Controllers["HTTP Controllers"]
    Role --> Controllers
    Controllers --> Models["Eloquent Models"]
    Models --> Database[(Laravel Database)]
    Controllers --> Blade["Blade Views"]
    Controllers --> Services["Services"]
    Controllers --> Jobs["Queued Jobs"]
    Services --> UniSMS["UniSMS API"]
    Jobs --> JobsTable["jobs table"]
    Schedule["routes/console.php"] --> Commands["Scheduled Commands"]
    Commands --> Services
    Services --> Notifications["Database Notifications"]
```

Most requests follow this sequence:

1. The browser requests a URL.
2. Laravel middleware applies authentication and role restrictions.
3. Route model binding loads Eloquent records where a route parameter is a model.
4. The controller validates the request.
5. The controller performs one or more Eloquent or database operations.
6. The controller can call an application service or dispatch a job.
7. The controller redirects with a success, warning, error, or info session flash.
8. Blade renders validation errors and flash messages, with JavaScript toast handling.

### 3.3 Frontend

The frontend is primarily server-rendered Blade with Tailwind utility classes and custom CSS. JavaScript provides:

- Alpine.js initialization
- Search autocomplete
- Form input filtering and mobile-number formatting
- Birth-date age display
- Delete confirmation dialogs
- Toast notifications
- Action menus
- Chart rendering in the administrator dashboard
- Database-assistant JSON fetch communication
- Mobile sidebar behavior

AJAX/fetch is used for:

- Search autocomplete in pages that expose `[data-search-autocomplete]`
- Announcement recipient preview at `POST /announcements/preview`
- Database assistant chat at `POST /assistant/chat`

## 4. Authentication and Authorization

### 4.1 Implemented Roles

The role migration adds a `role` string to `users` with a default of `Health Worker`. The standard roles are:

- System Administrator
- Health Worker
- Official

The role is stored in `users.role`. The account status is stored in `users.status` with `active` and `inactive` values.

### 4.2 Login

Actual route and implementation:

- `GET /login` -> `Auth\LoginController@showLoginForm`
- `POST /login` -> `Auth\LoginController@login`
- `POST /logout` -> `Auth\LoginController@logout`

The login view submits `email`, `password`, and optional `remember`.

`LoginController::login()` validates:

- `email`: required, valid email, maximum 255 characters
- `password`: required string, minimum 8 characters

Laravel `Auth::attempt()` checks the credentials and optionally creates a long-lived remember-me session. On success, the session is regenerated and `login` is written to the audit log.

After login, `LoginController::redirectByRole()` sends users to:

- `/admin/dashboard` for System Administrator
- `/official/dashboard` for Official
- `/healthworker/dashboard` for Health Worker

An unknown role is logged, the session is invalidated, and the user is logged out.

### 4.3 Account Status

Administrators can activate or deactivate staff accounts through the user-management toggle. However, `LoginController::login()` does not currently check `users.status`; therefore an inactive staff account can still authenticate if its credentials remain valid unless an additional framework or application check is added. Notifications and scheduled inventory alerts do check active status in several places.

### 4.4 Logout

Logout is recorded in the audit log before `Auth::logout()`. Laravel then invalidates the session and regenerates the CSRF token before redirecting to login.

### 4.5 Registration

There is no public self-registration workflow. Staff accounts are created by a System Administrator through `/users/create`.

The administrator creates:

- First, middle, and last name
- Email
- Password and confirmed password
- Role: Health Worker or Official

Passwords require at least eight characters and confirmation. The `User` model's `password` cast hashes assigned passwords automatically.

No route allows administrators to create another System Administrator account. Existing System Administrator accounts are protected from staff-management edit, toggle, and delete operations.

### 4.6 Password Security

- Password values are hidden from Eloquent serialization.
- The password is hashed through the model cast.
- Login requires at least eight characters but does not show a strength policy beyond length.
- Account password changes require the current password and Laravel `Password::defaults()`.
- Staff account updates allow an optional replacement password with minimum eight characters and confirmation.

### 4.7 Role Middleware

`app/Http/Middleware/RoleMiddleware.php` reads the `role` route parameter and splits pipe-separated allowed roles. It:

- Redirects unauthenticated users to login
- Allows exact matching role values
- Aborts with 403 for an authenticated user with an unauthorized role

Middleware registration is in `bootstrap/app.php` under alias `role`.

Additional middleware:

- `NormalizePersonNames` trims and title-cases configured name fields
- `NormalizePhilippineMobileNumbers` normalizes mobile numbers
- `MarkDeletionToast` handles deletion flash behavior

Laravel CSRF protection applies to normal web routes. The UniSMS webhook explicitly excludes `PreventRequestForgery`, then uses its own shared-secret header validation.

### 4.8 Role Responsibilities

#### System Administrator

Verified access:

- Administrator dashboard
- Resident and household management
- Health records and health visits
- Health programs
- Medical inventory and stock release
- Announcements and SMS
- Schedule
- Notifications
- Reports and analytics
- Staff user management
- System settings
- Account profile/password
- Audit logs
- Database backups
- Read-only database assistant

#### Health Worker

Verified access:

- Health Worker dashboard
- Resident and household management
- Health records and health visits
- Health programs
- Medical inventory and stock release
- Announcements and SMS
- Schedule
- Notifications
- Reports and analytics
- Read-only database assistant

Health Workers cannot access staff user management, settings, audit logs, or backups.

#### Official

Verified access:

- Official dashboard
- Resident and household management
- Health records and health visits
- Health programs
- Announcements and SMS
- Schedule
- Notifications
- Reports and analytics
- Read-only database assistant

Officials cannot access medical inventory routes or administrator-only users, settings, audit logs, and backups.

```mermaid
flowchart TD
    Login["Login form"] --> Auth["Laravel Auth::attempt"]
    Auth --> Invalid{"Valid credentials?"}
    Invalid -->|No| LoginError["Return email/password error"]
    Invalid -->|Yes| Session["Regenerate session"]
    Session --> Role{"users.role"}
    Role -->|System Administrator| Admin["admin.dashboard"]
    Role -->|Official| Official["official.dashboard"]
    Role -->|Health Worker| Worker["healthworker.dashboard"]
    Role -->|Unknown| Reject["Audit, logout, login error"]
    Admin --> AdminMiddleware["role:System Administrator"]
    Official --> OfficialMiddleware["role:Official"]
    Worker --> WorkerMiddleware["role:Health Worker"]
    AdminMiddleware --> Access["Requested route"]
    OfficialMiddleware --> Access
    WorkerMiddleware --> Access
```

## 5. Dashboard Workflows

### 5.1 Administrator Dashboard

The implementation is `DashboardController::admin()` and `resources/views/dashboard/admin/dashboard.blade.php`.

It retrieves:

- Total residents
- Total households
- Total health visits
- Total senior-citizen records
- Today's health visits
- Visit counts grouped by day
- The last 30 days
- The last 12 weeks
- Monthly counts for the current year
- Yearly counts for the last five years
- All years where data exists
- Five latest health visits with resident relationships
- Five latest residents

The visit chart uses Chart.js. The range control switches between day, week, month, year, and all-years data. The style control switches between line, bar, and area styles.

The Blade dashboard also contains a doughnut chart for recent visit types and a doughnut chart for senior versus other residents. Chart data is derived from Eloquent queries and Blade/JavaScript interpolation.

### 5.2 Official Dashboard

The implementation is `DashboardController::official()`.

It displays:

- Resident count
- Household count
- Upcoming event count
- Announcement count
- Up to five upcoming events
- Five latest residents
- Three latest announcements

It is a community-monitoring dashboard rather than a clinical encounter dashboard.

### 5.3 Health Worker Dashboard

The implementation is `DashboardController::healthworker()`.

It displays:

- Resident count
- Household count
- Senior-citizen count
- Five latest residents

The dashboard text explains that all roles share the same database, so data entered by a Health Worker is visible to authorized roles querying the same tables.

## 6. Public Welcome Page

The public route is `/` and `WelcomeController::index()`.

It is accessible without authentication and uses database aggregates. It displays:

- Resident count
- Household count
- Event count
- Upcoming event count
- Inventory entry count
- Combined health/program entry count
- Monthly health visits for the current year
- Resident gender distribution
- Resident status distribution

The combined health/program entry count counts records and is hidden below five. Gender or status distributions are entirely hidden if any positive subgroup is smaller than five.

Monthly visit counts are not hidden below five. No individual names or clinical details are shown. The page may disclose small aggregate totals, but real deployment should review this public disclosure risk.

## 7. Residents Module

**Primary files**

- `app/Http/Controllers/ResidentController.php`
- `app/Models/Resident.php`
- `app/Models/Household.php`
- `resources/views/residents/*`
- `database/migrations/2026_09_29_023219_create_residents_table.php`
- `database/migrations/2026_09_30_003322_add_household_relationship_to_residents_table.php`
- `database/migrations/2026_09_30_014211_ensure_relationship_to_head_on_residents_table.php`

### 7.1 Create and Store

The create form provides existing households and barangay purok/address options.

The resident form distinguishes:

- Household head
- Existing household family member

A household head does not have to select a household. The controller creates a new household and an HH-year-random code, sets the resident relationship to `Household Head`, and links the resident to the household. A household head must not duplicate another head in the same household.

A family member must select an existing household. The controller verifies that the selected household has a head and copies the household head's valid contact number onto the family member.

Validation includes:

- Household existence
- Household-head/family-member relationship
- First, middle, and last name rules
- Birth date cannot be future
- Gender is Male or Female
- Household head contact number
- Email format
- Purok membership and address length
- Civil status
- Digit-only PhilHealth number
- Active or Inactive status

The resident is then inserted in a database transaction. If the resident is a household head, the household head name, address, and contact number are synchronized.

### 7.2 Search and Filters

`GET /residents` accepts:

- `search`: name, PhilHealth number, or contact number
- `filter`: `senior_age`, `senior_registered`, `pregnant`, `children_18`, or `children_5`

Name search uses `Resident::scopeWhereNameMatches()`. Results are eager-loaded with household data and paginated at 15 records.

### 7.3 Update

The update preserves old values for audit logging and runs inside a transaction.

It prevents a household head from moving to another household through the resident edit form. It creates or reuses a household where needed and updates household head information. A resident moving away from a household can leave the old household with no head name.

### 7.4 Delete

A household head cannot be deleted while family members remain. A normal resident is permanently deleted. If the last resident in a household is the deleted household head, the empty household is also deleted. Resident deletion records old values in the audit log.

## 8. Households Module

**Primary files**

- `app/Http/Controllers/HouseholdController.php`
- `app/Models/Household.php`
- `app/Models/Resident.php`
- `resources/views/households/*`

### 8.1 Create

The controller accepts a household address/purok/status plus:

- One household head
- Zero or more family members

It validates each person's names, birth date, gender, civil status, PhilHealth number, mobile number, and household relationship.

Inside one `DB::transaction()` it:

1. Generates a unique household code.
2. Creates the household.
3. Creates the household head as a resident with `is_household_head = true`.
4. Creates each family member with `is_household_head = false`.
5. Assigns every family member the head's contact number.

### 8.2 Display and Search

The household index uses `withCount('residents')`, searches household code, head name, address, and contact number, and paginates at ten records. The show page loads the household's residents.

### 8.3 Update

The edit form loads the household head and family members. It validates household code uniqueness and updates:

- Household code, address, status, head name, and contact number
- Existing household head
- Existing family-member residents
- New family members
- Family members removed from the edit form

The controller synchronizes family-member contact numbers and addresses based on the head and submitted member address.

### 8.4 Delete

The controller deletes the household and related residents according to the implementation in `HouseholdController::destroy()`. SMS, health, and announcements that reference residents or households can be affected by database cascade or restrict rules, so deletion is not a soft-archive workflow.

## 9. Health Records and Visits

### 9.1 Health Records

**Primary files**

- `app/Http/Controllers/HealthRecordController.php`
- `app/Models/HealthRecord.php`
- `app/Models/Resident.php`
- `resources/views/health-records/*`
- `database/migrations/2026_11_23_160846_ensure_health_records_table_exists.php`

The create form lists only residents that do not already have a health record. The system enforces a one-to-one relationship between `Resident` and `HealthRecord`.

A health record stores:

- Resident
- Blood type
- Allergies
- Chronic conditions
- Medical history
- Current medications
- Disabilities
- Family medical history
- Emergency contact name
- Emergency contact number
- Emergency contact relationship
- Notes

Validation limits text fields to 5,000 characters and mobile numbers to supported Philippine format. Emergency contact names are split into fields in the form and combined before storage.

Updates cannot move a health record to another resident. Deletion is permanent.

### 9.2 Health Visits

**Primary files**

- `app/Http/Controllers/HealthVisitController.php`
- `app/Models/HealthVisit.php`
- `resources/views/health-visits/*`
- `database/migrations/2026_11_23_104211_ensure_health_visits_table_exists.php`

A health visit belongs to one resident.

At creation:

- Resident is required
- Visit date is set to the server's current date/time
- Visit type is chosen from the supported list
- Complaint, assessment, treatment, remarks, and attending staff are optional

At update:

- Resident remains selectable
- Visit date is editable but cannot be future
- The same visit-type and text validation rules apply

Search uses resident name. Visits are ordered by latest visit date and paginated at ten.

Deletion is permanent.

## 10. Health Programs

### 10.1 Immunization

**Primary files**

- `app/Http/Controllers/ImmunizationController.php`
- `app/Models/Immunization.php`
- `resources/views/immunizations/*`

Eligibility is residents born:

- Not earlier than one year ago
- Not later than six weeks ago

An immunization record stores:

- Resident
- Vaccine name/type
- Dose number
- Date administered
- Next dose date
- Batch number
- Administrator
- Administration site
- Remarks

The creation form forces `date_administered` to today. The next dose date cannot precede the administration date. Search covers vaccine name/type/dose and resident name.

### 10.2 Maternal Care

**Primary files**

- `app/Http/Controllers/MaternalCareController.php`
- `app/Models/MaternalCare.php`
- `resources/views/maternal-care/*`

The create form lists female residents.

Each record stores:

- A sequential pregnancy number per resident
- Last menstrual period
- Expected delivery date
- Actual delivery date
- Pregnancy status
- Prenatal visit date and count
- Delivery type and place
- Birth outcome
- Risk factors
- Medical conditions
- Medications
- Remarks

Pregnancy status options are:

- Pregnant
- Delivered
- Miscarriage
- Stillbirth
- Completed

The actual delivery date is validated against last menstrual period and cannot be future. The next pregnancy number is calculated by taking the resident's highest existing pregnancy number plus one.

### 10.3 Child Health

**Primary files**

- `app/Http/Controllers/ChildHealthController.php`
- `app/Models/ChildHealth.php`
- `resources/views/child-health/*`

Eligible residents are from birth through six years old. A record contains:

- Assessment date
- Weight and height
- Nutritional status
- Breastfeeding status
- Vitamin A status/date
- Deworming status/date
- Developmental milestones
- Health assessment
- Remarks

Weight and height ranges are explicitly validated. Assessment and service dates cannot be future.

### 10.4 Senior Citizens

**Primary files**

- `app/Http/Controllers/SeniorCitizenController.php`
- `app/Models/SeniorCitizen.php`
- `resources/views/senior-citizens/*`

The create form allows residents aged 60 or older who do not already have a senior-citizen record.

It stores OSCA ID, registration date, status, classification, blood type, medical conditions, medications, disabilities, living arrangement, caregiver, benefits received, and remarks.

Resident and OSCA uniqueness are enforced. Updates preserve the original resident relationship.

## 11. Medical Inventory

**Primary files**

- `app/Http/Controllers/MedicalInventoryController.php`
- `app/Models/MedicalInventory.php`
- `app/Models/MedicalInventoryTransaction.php`
- `resources/views/medical-inventories/*`
- `app/Services/MedicalInventoryExpiryService.php`
- `app/Services/MedicalInventoryLowStockService.php`

### 11.1 Create and Update

Inventory fields:

- Medicine name
- Expiry date
- Quantity

Creation requires a future-or-current expiry date and a nonnegative integer quantity. Update may permit expiry-date changes without reapplying the creation rule.

The inventory model uses soft deletes. A stock-without-history item can be force-deleted. An item with stock-out history can only be soft-deleted if its expiry date is in the past or today.

### 11.2 Stock Release

The stock-out form lists:

- Available nonexpired inventory
- Expired inventory for information
- All residents
- The authenticated releasing user

The submit request requires:

- Inventory
- Resident
- Purpose
- Quantity
- Explicit confirmation

Inside a database transaction with a row lock:

1. Confirm the medicine exists and is not trashed.
2. Confirm it is not expired.
3. Confirm requested quantity is available.
4. Decrement inventory quantity.
5. Insert a `medical_inventory_transactions` record containing resident, releasing user, method, purpose, quantity, and release time.

The method is fixed to `Handed directly to resident`.

### 11.3 Inventory Alerts

The expiry command runs daily at 8:00 AM Asia/Manila. It groups inventory into:

- Expired
- Expiring today
- Within seven days
- Within 15 days
- Within 30 days

It sends database notifications to active staff and administrators. Alert flags prevent repeated processing.

The low-stock command runs every 30 minutes. At quantity 10 or less, it creates one low-stock notification period per inventory item. When quantity rises above 10, the flag resets and a later low-stock period can alert again.

## 12. Schedule and Events

**Primary files**

- `app/Http/Controllers/EventController.php`
- `app/Models/Event.php`
- `app/Services/EventReminderService.php`
- `app/Console/Commands/CheckEventReminders.php`

An event stores:

- Title
- Event type
- Date
- Optional start/end time
- Optional location
- Description
- Reminder state
- Creator

Event creation and update validate future-or-current dates and require the end time to follow the start time.

Create, update, and cancellation create in-app notifications for all active role types. The notification implementation queries all three roles.

The reminder command runs daily at 8:00 AM Asia/Manila. It finds events today or tomorrow whose `reminder_sent` flag is false and whose start time is in the future. It notifies all three role types and sets `reminder_sent = true`.

## 13. Announcements and SMS

### 13.1 Announcement Recipients

**Primary files**

- `app/Http/Controllers/AnnouncementController.php`
- `app/Services/AnnouncementRecipientService.php`
- `app/Models/Announcement.php`
- `app/Models/AnnouncementRecipient.php`
- `app/Models/AnnouncementSmsDelivery.php`

Announcement targets:

- Specific residents
- Senior-citizen residents
- Children aged 0–5
- Maternal-care residents
- Immunization participants
- General/all active residents
- Custom age bracket

The preview endpoint resolves the recipient list without publishing the announcement. It returns:

- Qualifying resident count
- SMS recipient count
- Affected household count
- Resident and recipient details
- A SHA-256 preview hash

For household-based targets, an announcement recipient SMS is sent once to the active household head per household. Specific, maternal-care, and immunization targets resolve direct resident contacts. Direct and household recipient numbers are normalized and deduplicated.

### 13.2 Publication

Publishing creates:

- An `announcements` record with status `Published`
- An `announcement_recipients` record for every qualifying resident
- An SMS delivery for every valid eligible SMS recipient
- A failed SMS delivery record for invalid recipients
- In-app notifications for all staff roles
- Optional queue jobs for prepared SMS deliveries

A submission token and a unique constraint provide duplicate-submission protection.

If SMS is disabled or configuration is incomplete, the announcement still publishes and a warning/success message explains that no SMS was queued.

If queue insertion fails, the announcement and in-app notifications remain committed, and a warning reports that SMS processing could not be started.

### 13.3 SMS States

The final SMS delivery model supports:

- Prepared
- Unknown
- Pending
- Failed
- Delivered

The UI does not treat provider `sent` status as verified handset delivery. Only the application `Delivered` state counts as delivered/sent. Provider `sent` is typically stored as `Unknown` until stronger delivery information exists.

### 13.4 SMS Sending

`AnnouncementSmsSender`:

1. Claims a prepared delivery with a database transaction.
2. Marks it `Unknown` during the submission attempt.
3. Validates the Philippine mobile number.
4. Removes URLs from SMS content.
5. Limits normal content to 670 characters or 335 characters for GSM-extension characters.
6. Calls `UniSmsService::send()`.
7. Marks the delivery `Pending` and saves provider reference/status for HTTP 201 acceptance.
8. Marks rejected submissions `Failed`.
9. Marks uncertain network or server outcomes `Unknown`.

`UniSmsService::send()` sends to:

- `UNISMS_BASE_URL`, default `https://unismsapi.com/api`
- Basic authentication using `UNISMS_SECRET_KEY`
- `sender_id` from `UNISMS_SENDER_ID`

Only a validated HTTP 201 and provider status `pending` plus a message reference is recognized as accepted.

### 13.5 Queue Processing

The queue default is database unless `QUEUE_CONNECTION` overrides it. Published announcements dispatch `SendAnnouncementSms` jobs with a delivery ID and queue token.

The job is only successfully consumed when:

- The delivery still exists
- The queue token matches
- SMS is enabled and configured

Each job has one attempt and a 60-second timeout. The database queue requires `php artisan queue:work database`.

The application checks that the database queue connection is on the announcement database before dispatching. If a connection mismatch or dispatch failure occurs, publishing remains successful but queue processing does not start.

### 13.6 Status Checks and Webhooks

`AnnouncementSmsStatusSyncService` and `UniSmsService` retrieve status without sending SMS.

Provider status mapping:

- `pending` -> delivery `Pending`
- `retrying` -> `Pending`
- `failed` -> `Failed`
- `sent` -> delivery `Unknown`
- Handset `Delivered` is not an explicitly documented UniSMS status handled as confirmed by the project

Manual status refresh is `POST /announcements/{announcement}/refresh-sms-status`.

Automatic status checks run every five minutes through `announcements:sync-sms-status`. The command processes up to 25 eligible pending or unknown records and prevents overlapping runs.

The webhook route is `POST /webhooks/unisms`, excludes CSRF middleware, and requires `UNISMS_WEBHOOK_SECRET` plus the `webhook-secret-key` header. It validates the event and message reference and updates an existing delivery under a database row lock.

Status updates protect:

- Failed and Delivered from being overwritten
- Retry states from replacing sent status
- Repeated status events

It is not a fully deduplicated event system because provider references and event ordering may be unstable.

### 13.7 Retry and Failure Handling

Only failed submissions meeting strict conditions can be prepared for retry:

- Status is Failed
- Attempt has started
- Provider reference/status are absent
- HTTP status is 401 or 422

Retry preparation is manual and does not send the SMS. It archives retry history and restores the delivery to Prepared.

Pending, Unknown, accepted, or provider-sent submissions cannot be manually resent.

Connection failures and ambiguous HTTP outcomes are Unknown. A crash or uncertain provider outcome is not automatically retried.

## 14. Notifications

Laravel database notifications are stored in `notifications`.

Notification triggers:

- Event creation
- Event update
- Event cancellation
- Schedule reminders
- Medical inventory expiry/expiry-soon
- Medical inventory low stock
- Announcement publication

`NotificationController`:

- Lists the current user's notifications
- Marks one notification read after verifying ownership
- Marks all unread notifications read

The notification bell partial is included in role dashboards and lists unread/in-app notification content.

Event and announcement notifications are targeted to all valid staff roles. Inventory services filter active users. Schedule reminders include all three roles.

## 15. Reports and Analytics

**Primary files**

- `app/Http/Controllers/ReportController.php`
- `app/Http/Controllers/AnalyticsController.php`
- `resources/views/reports/index.blade.php`
- `resources/views/analytics/index.blade.php`

### 15.1 Reports Dashboard

The reports route has no report filters or export options. It calculates current totals for:

- Residents
- Households
- Household heads
- Health records
- Immunizations
- Maternal care
- Child health
- Senior citizens
- Medical inventory entries

It also provides:

- Gender summary
- Resident status summary
- Five upcoming events
- Inventory records expiring within 30 days
- Five latest residents

The route is authentication-protected, and no implemented PDF, Excel, CSV, print, or download report generation exists.

### 15.2 Analytics Dashboard

Analytics includes:

- Gender and resident status totals
- Age groups: 0–4, 5–17, 18–59, 60+, Unknown
- Health-record, immunization, maternal-care, child-health, and senior-citizen totals
- Immunization totals by vaccine
- Immunization monthly trend
- Maternal-care status and monthly trend
- Child-health nutrition status and monthly trend
- Senior living arrangements and pension count
- Inventory quantities, expired items, 30-day expiry items, and quantity below or equal to 10
- Event totals, upcoming events, event types, and monthly event trend

Trends use `DATE_FORMAT(date, "%Y-%m")` and therefore assume MySQL-compatible SQL. Gender and status values are grouped in PHP or SQL. Age is calculated from birth date using Carbon.

The analytics page uses inline SVG pie/donut charts and horizontal bar tracks. It has no date, purok, gender, or category filters.

## 16. Database Structure

### 16.1 Core Tables

| Table | Purpose |
| --- | --- |
| users | Staff accounts, roles, status, password |
| sessions | Database-backed sessions |
| password_reset_tokens | Password reset token lookup |
| residents | Central person record |
| households | Household identity and household head display |
| health_records | One general health profile per resident |
| health_visits | Individual clinical encounters |
| immunizations | Vaccination records |
| maternal_cares | Pregnancy and delivery records |
| child_healths | Child growth and health assessments |
| senior_citizens | Senior-citizen status and assistance data |
| medical_inventories | Medicine inventory and expiry alert state |
| medical_inventory_transactions | Stock releases to residents |
| events | Scheduled activities |
| announcements | Published or deleted announcement messages |
| announcement_recipients | Resident recipients of an announcement |
| announcement_sms_deliveries | Individual SMS attempts/deliveries |
| announcement_sms_status_checks | Provider status lookup history |
| announcement_sms_retry_history | Retry preparation history |
| notifications | Laravel in-app/database notifications |
| audit_logs | Human-readable activity history |
| system_settings | Key-value health-center settings |
| certificates | Historical table created by migration; no implemented app module |
| jobs | Database queue jobs |
| job_batches | Laravel queue batch metadata |
| failed_jobs | Failed queue jobs |
| cache/cache_locks | Laravel cache and locks |

### 16.2 Relationships

```mermaid
erDiagram
    USERS ||--o{ AUDIT_LOGS : creates
    USERS ||--o{ EVENTS : creates
    USERS ||--o{ ANNOUNCEMENTS : creates
    USERS ||--o{ MEDICAL_INVENTORY_TRANSACTIONS : releases

    HOUSEHOLDS ||--o{ RESIDENTS : contains
    RESIDENTS ||--o| HOUSEHOLDS : belongs_to

    RESIDENTS ||--o| HEALTH_RECORDS : has
    RESIDENTS ||--o{ HEALTH_VISITS : has
    RESIDENTS ||--o{ IMMUNIZATIONS : has
    RESIDENTS ||--o{ MATERNAL_CARES : has
    RESIDENTS ||--o{ CHILD_HEALTHS : has
    RESIDENTS ||--o| SENIOR_CITIZENS : has

    MEDICAL_INVENTORIES ||--o{ MEDICAL_INVENTORY_TRANSACTIONS : has
    RESIDENTS ||--o{ MEDICAL_INVENTORY_TRANSACTIONS : receives

    ANNOUNCEMENTS ||--o{ ANNOUNCEMENT_RECIPIENTS : targets
    RESIDENTS ||--o{ ANNOUNCEMENT_RECIPIENTS : receives

    ANNOUNCEMENTS ||--o{ ANNOUNCEMENT_SMS_DELIVERIES : has
    HOUSEHOLDS o|--o{ ANNOUNCEMENT_SMS_DELIVERIES : receives_for
    RESIDENTS o|--o{ ANNOUNCEMENT_SMS_DELIVERIES : direct_or_head

    ANNOUNCEMENT_SMS_DELIVERIES ||--o{ ANNOUNCEMENT_SMS_STATUS_CHECKS : has
    ANNOUNCEMENT_SMS_DELIVERIES ||--o{ ANNOUNCEMENT_SMS_RETRY_HISTORY : has
```

### 16.3 Relationship Types

- Household to residents: one-to-many
- Resident to household: many-to-one
- Resident to health record: one-to-one
- Resident to health visits: one-to-many
- Resident to immunization: one-to-many
- Resident to maternal care: one-to-many
- Resident to child health: one-to-many
- Resident to senior citizen: one-to-one
- Inventory to transactions: one-to-many
- Resident to transactions: one-to-many
- Announcements to recipient records: one-to-many
- Residents to announcement recipient records: one-to-many
- Announcements to SMS deliveries: one-to-many
- SMS deliveries to status checks/retry history: one-to-many

No many-to-many pivot table is used for the main resident and health modules. The announcement recipient table is a junction table with an announcement and resident.

### 16.4 Cascade and Restrict Behavior

Examples from migrations:

- Resident deletion cascades to health records, visits, immunizations, maternal care, child health, and senior-citizen records.
- Resident deletion cascades to announcement recipients.
- Announcement deletion cascades to recipients and SMS delivery records.
- SMS delivery deletion cascades to status-check and retry-history records.
- Medical inventory transactions restrict inventory and resident deletion.
- User deletion nulls or restricts foreign keys depending on migration/model use.

The controller's resident deletion checks prevent deleting a household head who still has family members, but the database-level cascade for other connected records should still be considered carefully.

## 17. Database Assistant

**Primary files**

- `app/Http/Controllers/DatabaseAssistantController.php`
- `resources/views/partials/database-assistant.blade.php`
- `config/database_assistant.php`

The database assistant is an authenticated read-only endpoint at `POST /assistant/chat`.

It:

- Accepts a maximum-length natural-language question
- Maintains session conversation context
- Blocks mutation words
- Uses a permitted table and permitted column schema
- Blocks sensitive columns
- Blocks clinical tables for roles that are not all three roles
- Blocks medical inventory for Officials
- Hides users and audit logs from non-administrators
- Limits query rows
- Runs read-only queries
- Supports Ollama/flexible planning configuration

The frontend sends JSON with `message` and `conversation_id` and handles 401, 419, 403, 422, 500, and invalid response states.

The assistant is not an arbitrary SQL execution endpoint; it validates query plans against schema and relationship rules.

## 18. Audit Log and Account Activity

`AuditLogService` inserts audit logs with:

- Acting user
- Lowercase action
- Module
- Auditable model type and ID
- Human-readable description
- Old values
- New values
- IP address
- User agent

It is used for login, logout, resident changes, staff account changes, settings changes, and backups. It is viewable only by System Administrators.

Deleted residents may retain audit old values after the resident row is gone. The audit table's `auditable_id` is a loose polymorphic identifier rather than a foreign key.

## 19. Backups

**Primary files**

- `app/Http/Controllers/BackupController.php`
- `app/Services/BackupService.php`
- `resources/views/backups/index.blade.php`

Backups are `.sql` files under `storage/app/private/backups`.

Creation uses the configured MySQL connection and `mysqldump` with:

- Single transaction
- Routines
- Triggers
- Events
- A result file

The service searches `MYSQLDUMP_PATH`, then a hardcoded Laragon MySQL executable path. It does not support SQLite backup or restore.

The interface supports:

- Create
- Download
- Delete

There is no restore workflow.

## 20. System Settings

**Primary files**

- `app/Http/Controllers/SystemSettingController.php`
- `app/Services/SystemSettingService.php`
- `app/Models/SystemSetting.php`
- `resources/views/settings/index.blade.php`

Settings include:

- Health center name
- Barangay
- Municipality
- Province
- Address
- Contact number
- Email
- Timezone
- Locale
- Date format
- Records per page
- Event reminders enabled
- Event reminder days

The settings table stores typed key/value entries. Updates log changed setting names to the audit log.

## 21. File and Frontend Security

### 21.1 CSRF

Blade forms use Laravel CSRF through normal form methods. POST, PUT, and DELETE actions are protected by web middleware. The UniSMS webhook intentionally bypasses CSRF but uses a secret header.

### 21.2 Validation

Controllers validate request fields before calling Eloquent create/update methods. Custom rules include:

- `PersonName`
- `PhilippineMobileNumber`
- `AddressFitsStorage`

The normalization middleware also strips and normalizes names and mobile numbers before controller validation.

### 21.3 Password and Sensitive Data

- Password fields are hidden from serialization.
- Database assistant blocks sensitive columns.
- Public welcome data uses aggregates and hides eligible small demographic groups.
- Backup SQL files are kept in private storage.
- UniSMS secret and webhook secret values are environment configuration.

### 21.4 File Uploads

The inspected routes and controllers do not implement resident photographs, supporting-document uploads, or general file attachments. The backup download is a server-generated SQL file, not an uploaded file.

### 21.5 Current Security Concerns

1. Inactive staff accounts are currently not blocked by login code.
2. The public welcome page exposes all monthly visit counts, even counts below five.
3. Chart.js and Google/Lottie assets depend on CDNs; CSP or network outages can affect UI rendering.
4. The analytics SQL uses MySQL `DATE_FORMAT`, reducing portability.
5. Public backup SQL download routes rely on filename basename and `.sql` extension checks; authorization is admin-only.
6. The database assistant calls Ollama if configured and includes sanitized schema/query planning; it must remain constrained and monitored.
7. SMS provider integration is complex and cannot prove handset delivery solely from provider `sent`.
8. Some user status and clinical data is sensitive and should be treated under stricter production logging, retention, and access policies.

## 22. Complete Role Workflows

### 22.1 System Administrator

1. Open `/login` and authenticate.
2. Laravel redirects to `/admin/dashboard`.
3. Review totals and recent data.
4. Manage staff accounts:
   - Search/filter staff
   - Create staff
   - Edit staff
   - Change passwords
   - Activate/deactivate
   - Delete Health Worker or Official accounts
5. Manage residents and households.
6. Record health visits and health records.
7. Enter health-program records.
8. Manage inventory and stock releases.
9. Manage schedule and announcements.
10. Review notifications.
11. Review reports and analytics.
12. Configure settings.
13. Review audit logs.
14. Create/download/delete database backups.
15. Use the read-only database assistant.
16. Log out.

### 22.2 Health Worker

1. Open `/login`.
2. Redirect to `/healthworker/dashboard`.
3. Review resident and household totals.
4. Register or update residents and households.
5. Record health visits and general health records.
6. Add immunization, maternal care, child health, and senior-citizen records.
7. Manage available medical inventory and stock releases.
8. Create, update, or cancel schedule events.
9. Create announcements and initiate eligible SMS processing.
10. Review notifications and status.
11. Review reports and analytics.
12. Use the read-only database assistant.
13. Log out.

### 22.3 Official

1. Open `/login`.
2. Redirect to `/official/dashboard`.
3. Review resident, household, event, and announcement summaries.
4. Review or maintain residents and households.
5. Review or maintain health records and health visits.
6. Review or maintain health-program records.
7. Create schedule events and announcements.
8. Review notifications.
9. Review reports and analytics.
10. Use the read-only database assistant.
11. Log out.

Officials cannot manage medical inventory or administrator-only accounts, settings, audit logs, and backups.

## 23. System Flowcharts

### 23.1 Overall Architecture

```mermaid
flowchart LR
    PublicUser["Public visitor"] --> Welcome["Welcome page"]
    Staff["Authenticated staff"] --> Login["Login"]
    Login --> Role["Role middleware"]
    Role --> Admin["System Administrator"]
    Role --> Health["Health Worker"]
    Role --> Official["Official"]

    Admin --> Records["Residents / health / programs"]
    Health --> Records
    Official --> Records

    Records --> Eloquent["Eloquent models"]
    Eloquent --> Database[(MySQL / configured database)]

    Admin --> AdminOps["Users / settings / audit / backup"]
    Health --> Inventory["Inventory"]
    Health --> Schedule["Schedule"]
    Official --> Schedule

    Schedule --> Notifications["Database notifications"]
    Announcements["Announcements"] --> Queue["Database queue"]
    Queue --> UniSMS["UniSMS API"]
    UniSMS --> Status["Status sync / webhook"]
    Status --> SMSDB["SMS delivery status"]
```

### 23.2 Resident Registration and Household Workflow

```mermaid
flowchart TD
    Start["Open Resident or Household form"] --> Identify{"Household head?"}
    Identify -->|Resident form: Head| ValidateHead["Validate head details"]
    ValidateHead --> NewHousehold["Create household and HH code"]
    NewHousehold --> CreateHead["Create resident as household head"]

    Identify -->|Resident form: Member| SelectHousehold["Select existing household"]
    SelectHousehold --> ValidateMember["Validate member details"]
    ValidateMember --> HasHead{"Household has active/head resident?"}
    HasHead -->|No| Reject["Reject with validation error"]
    HasHead -->|Yes| CreateMember["Create resident member"]

    Identify -->|Household form| ValidateHousehold["Validate household, head, and members"]
    ValidateHousehold --> Transaction["Start database transaction"]
    Transaction --> CreateHH["Create household"]
    CreateHH --> CreateHHHead["Create head resident"]
    CreateHHHead --> CreateMembers["Create family-member residents"]
    CreateMembers --> Audit["Write audit log"]
    Audit --> Done["Redirect with success"]
```

### 23.3 Health Service Recording

```mermaid
flowchart TD
    Program["Choose health program"] --> Eligibility{"Eligible resident?"}
    Eligibility -->|No| Error["Show no/invalid resident choices"]
    Eligibility -->|Yes| Form["Submit health-service form"]
    Form --> Validate["Controller validation"]
    Validate -->|Invalid| Back["Return errors and input"]
    Validate -->|Valid| Duplicate{"One-record uniqueness?"}
    Duplicate -->|Already exists| DuplicateError["Reject duplicate"]
    Duplicate -->|Allowed| Save["Create/update Eloquent record"]
    Save --> Related["Use resident_id relationship"]
    Related --> Complete["Redirect to index or show"]
```

### 23.4 Analytics and Reports

```mermaid
flowchart TD
    User["Authorized user"] --> Reports["Reports or Analytics route"]
    Reports --> Controller["ReportController / AnalyticsController"]
    Controller --> ResidentQuery["Resident aggregates"]
    Controller --> ProgramQuery["Program aggregates"]
    Controller --> InventoryQuery["Inventory aggregates"]
    Controller --> EventQuery["Event aggregates"]
    ResidentQuery --> Database[(Database)]
    ProgramQuery --> Database
    InventoryQuery --> Database
    EventQuery --> Database
    Database --> Summaries["Totals / trends / groups"]
    Summaries --> Blade["Blade cards and SVG/bar charts"]
    Blade --> Browser["Authenticated browser"]
```

### 23.5 Event-Driven Notification

```mermaid
flowchart TD
    Trigger["Create/update/cancel event or inventory threshold"] --> Notify["Notification service/controller"]
    Notify --> Recipients["Resolve active staff roles"]
    Recipients --> DatabaseNotification["notifications table"]
    DatabaseNotification --> Bell["Notification bell and list"]
    Bell --> Read["Mark one or all read"]

    Schedule["Laravel scheduler"] --> Expiry["Expiry command"]
    Schedule --> LowStock["Low-stock command"]
    Schedule --> Reminder["Event reminder command"]
    Schedule --> SmsStatus["SMS status sync"]
```

### 23.6 SMS Delivery

```mermaid
sequenceDiagram
    participant Staff
    participant Controller as AnnouncementController
    participant DB as Database
    participant Queue as Queue
    participant Job as SendAnnouncementSms
    participant UniSMS
    participant Sync as Status Sync/Webhook

    Staff->>Controller: Publish announcement
    Controller->>DB: Insert announcement
    Controller->>DB: Insert recipients and delivery records
    Controller->>DB: Insert in-app notifications
    Controller->>Queue: Dispatch SMS jobs
    Queue->>Job: Claim prepared delivery
    Job->>DB: Mark Unknown and claim token
    Job->>UniSMS: POST SMS
    UniSMS-->>Job: Pending or error/uncertain result
    Job->>DB: Save Pending/Failed/Unknown and provider reference
    Sync->>UniSMS: Scheduled or manual status lookup
    UniSMS-->>Sync: Pending/retrying/sent/failed
    UniSMS-->>Sync: Webhook status event
    Sync->>DB: Update existing delivery with protection rules
```

### 23.7 Database Interaction

```mermaid
flowchart TD
    Form["Blade form / fetch request"] --> Validation["Request validation"]
    Validation --> Controller["Controller method"]
    Controller --> Model["Eloquent model"]
    Model --> SQL["Generated SQL"]
    SQL --> Database[(Database)]
    Database --> Model
    Model --> Controller
    Controller --> View["Blade view or redirect"]
```

### 23.8 Role-Based Workflow

```mermaid
flowchart TD
    Auth["Authenticated account"] --> Role{"Role"}
    Role -->|System Administrator| Admin["Admin dashboard"]
    Role -->|Health Worker| Worker["Health Worker dashboard"]
    Role -->|Official| Official["Official dashboard"]

    Admin --> AllAdmin["All modules"]
    Worker --> Operational["Residents, records, inventory, announcements"]
    Official --> Community["Residents, records, schedule, announcements"]

    AllAdmin --> AdminOnly["Users, settings, audit logs, backups"]
```

## 24. Important Source Files

| Area | Important files |
| --- | --- |
| Routes | `routes/web.php`, `routes/console.php`, `bootstrap/app.php` |
| Authentication | `app/Http/Controllers/Auth/LoginController.php`, `app/Http/Middleware/RoleMiddleware.php`, `app/Models/User.php` |
| Dashboards | `app/Http/Controllers/DashboardController.php`, `resources/views/dashboard/*` |
| Residents | `app/Http/Controllers/ResidentController.php`, `app/Models/Resident.php`, `app/Support/BarangayAddress.php` |
| Households | `app/Http/Controllers/HouseholdController.php`, `app/Models/Household.php` |
| Health visits | `app/Http/Controllers/HealthVisitController.php`, `app/Models/HealthVisit.php` |
| Health records | `app/Http/Controllers/HealthRecordController.php`, `app/Models/HealthRecord.php` |
| Immunization | `app/Http/Controllers/ImmunizationController.php`, `app/Models/Immunization.php` |
| Maternal care | `app/Http/Controllers/MaternalCareController.php`, `app/Models/MaternalCare.php` |
| Child health | `app/Http/Controllers/ChildHealthController.php`, `app/Models/ChildHealth.php` |
| Senior citizens | `app/Http/Controllers/SeniorCitizenController.php`, `app/Models/SeniorCitizen.php` |
| Inventory | `app/Http/Controllers/MedicalInventoryController.php`, `app/Models/MedicalInventory.php`, `app/Models/MedicalInventoryTransaction.php` |
| Schedule | `app/Http/Controllers/EventController.php`, `app/Models/Event.php`, `app/Services/EventReminderService.php` |
| Announcements | `app/Http/Controllers/AnnouncementController.php`, `app/Services/AnnouncementRecipientService.php`, `app/Models/Announcement.php` |
| SMS | `app/Services/UniSmsService.php`, `app/Services/AnnouncementSmsSender.php`, `app/Services/AnnouncementSmsStatusSyncService.php`, `app/Jobs/SendAnnouncementSms.php` |
| Notifications | `app/Http/Controllers/NotificationController.php`, `app/Notifications/*.php` |
| Reports | `app/Http/Controllers/ReportController.php`, `resources/views/reports/index.blade.php` |
| Analytics | `app/Http/Controllers/AnalyticsController.php`, `resources/views/analytics/index.blade.php` |
| Audit | `app/Http/Controllers/AuditLogController.php`, `app/Services/AuditLogService.php`, `app/Models/AuditLog.php` |
| Backup | `app/Http/Controllers/BackupController.php`, `app/Services/BackupService.php` |
| Settings | `app/Http/Controllers/SystemSettingController.php`, `app/Services/SystemSettingService.php`, `app/Models/SystemSetting.php` |
| Staff users | `app/Http/Controllers/UserController.php`, `app/Models/User.php` |
| Assistant | `app/Http/Controllers/DatabaseAssistantController.php`, `resources/views/partials/database-assistant.blade.php` |
| Frontend | `resources/js/app.js`, `resources/js/search-autocomplete.js`, `resources/js/toast-notifications.js`, `resources/css/app.css` |
| Database | `database/migrations/*`, `database/seeders/*` |

## 25. Implemented, Partial, and Missing Features

### 25.1 Implemented

- Public aggregate welcome page
- Three-role authentication and role route protection
- Staff account administration
- Resident and household CRUD
- Health record and visit CRUD
- Immunization, maternal care, child health, and senior-citizen CRUD
- Medical inventory and stock-out transactions
- Inventory expiry and low-stock notifications
- Event schedule and reminders
- In-app notifications
- Targeted announcements
- UniSMS queued sending and status infrastructure
- Reports summary dashboard
- Analytics dashboard
- Audit logs
- MySQL backups
- System settings
- Read-only database assistant

### 25.2 Partial

- SMS handset delivery verification
- SMS status synchronization, which may remain Pending/Unknown
- Database assistant, depending on Ollama configuration and planner behavior
- Account status deactivation, because login does not check status
- Queue worker and scheduler deployment, because they require external host processes
- PDF/Excel/CSV report export
- MySQL-only backup and analytics compatibility
- Soft deletion is implemented only for inventory and normal Laravel deletion/notification behavior elsewhere

### 25.3 Missing or Not Implemented

- Public user registration
- Barangay map
- Backup restore
- PDF report export
- Excel report export
- CSV report export
- Automated report-file generation
- Certificate CRUD despite the certificates migration
- Fully verified handset-delivery callback
- Configurable report filters in reports/analytics routes
- Any Livewire application components despite the Livewire dependency

The retired certificate migration remains in the database path, and tests confirm historical certificate routes are not implemented. The migration does not create an application certificate feature.

## 26. Existing Problems and Incomplete Areas

1. Inactive user status is not enforced during login.
2. Public monthly health-visit counts reveal exact small aggregate values.
3. The public welcome page is not privacy-minimized for all health-related counts.
4. Reports and analytics lack export and configurable filters.
5. Analytics uses MySQL-only date SQL.
6. Backup uses MySQL and a Laragon-specific executable fallback.
7. Backup restore is absent.
8. SMS `sent` is not treated as proven delivery.
9. SMS webhook event semantics cannot prove full handset delivery or robust provider event ordering.
10. User passwords have an 8-character minimum but no stronger password policy.
11. Public account registration is absent.
12. No route-level/field-level audit exists for every model operation.
13. Certificate table exists but no module uses it.
14. Health visit creation sets server time rather than allowing a visit date.
15. No explicit database encryption or field-level encryption is implemented.
16. The system is largely server-rendered and not a separate API frontend.
17. Livewire is a dependency but not used for application components.
18. Chart.js uses a CDN, and welcome also uses external fonts/Lottie assets.

### 26.1 Verification Run

An existing PHPUnit suite run was completed during the analysis. The run reported:

- 316 tests
- 300 passed
- 11 failed
- 2,195 assertions

The failures include announcement publishing/queue expectations, SMS safety/summary views, and a child-health age-validation expectation. The test output also included null queue-token construction failures in announcement job tests. These are existing test failures in the inspected worktree; this documentation task did not edit application or test code, and it does not claim that the failures are unrelated to the user's current uncommitted work without a separate code-change comparison.

## 27. Recommendations

1. Enforce `users.status = active` during login and log disabled-login attempts.
2. Add higher-level password rules and password-reset capability.
3. Reduce public aggregate disclosure or require approval before publication.
4. Add date, gender, purok, category, and program filters to reports and analytics.
5. Implement PDF/CSV/Excel exports with role authorization and audit logging.
6. Port MySQL `DATE_FORMAT` aggregates to database-agnostic Laravel expressions or enforce MySQL-only deployment.
7. Add backup restore and scheduled backup automation.
8. Remove the Laragon-only executable assumption or configure it entirely through environment variables.
9. Add SMS delivery states with explicit provider/webhook limitations and optional handset confirmation.
10. Add webhook event deduplication if UniSMS provides a stable event ID.
11. Add queue worker health monitoring and failed-job alerting.
12. Add an explicit public-login inactivity timeout policy.
13. Add soft-delete to resident and health records where a barangay needs historical records without permanent data loss.
14. Add model-level policies instead of only route middleware if authorization becomes more granular.
15. Add field-level audit coverage for every CRUD operation.
16. Add data retention policies for residents, SMS logs, audit logs, backups, and notifications.
17. Implement certificate workflows or remove the unused migration/table.
18. Add more feature tests for role restrictions, cascade behavior, health-service eligibility, deactivation, and backup failure conditions.
19. Add database indexes for frequent search and report columns according to actual production query plans.
20. Add configuration for chart/CDN assets and Content Security Policy headers.

## 28. Final Technical Summary

The application is an operational Laravel monolith with server-rendered Blade pages, role middleware, Eloquent models, MySQL-oriented analytics and backups, database-backed notifications and queues, and UniSMS integration.

Residents are the central entity. They belong to households and can connect to:

- One health record
- Many health visits
- Many immunization records
- Many maternal-care records
- Many child-health records
- One senior-citizen record

Inventory and events are operational modules maintained through separate controllers and scheduled services. Announcements connect qualifying residents to recipient records and SMS delivery records. The database assistant provides read-only aggregate and record answers without direct SQL mutation.
