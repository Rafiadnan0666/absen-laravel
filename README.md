# ABS - Attendance & Employee Management System

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-12.x-red?style=for-the-badge&logo=laravel" alt="Laravel Version">
  <img src="https://img.shields.io/badge/PHP-8.3-blue?style=for-the-badge&logo=php" alt="PHP Version">
  <img src="https://img.shields.io/badge/Tailwind-CSS-3.x?style=for-the-badge&logo=tailwind-css" alt="Tailwind Version">
  <img src="https://img.shields.io/badge/MySQL-8.0-4479A1?style=for-the-badge&logo=mysql" alt="MySQL">
  <img src="https://img.shields.io/badge/License-MIT-green?style=for-the-badge" alt="License">
</p>

## Overview

**ABS (Attendance & Employee Management System)** is a comprehensive web application for managing employee attendance, leaves, payroll, and reimbursements. Built with Laravel 12, Tailwind CSS, Alpine.js, and Leaflet for GPS location tracking, with a Sanctum-authenticated REST API for mobile clients.

## Table of Contents

- [Features](#features)
- [Screenshots](#screenshots)
- [Quick Start](#quick-start)
- [Setup Workflow](#setup-workflow-admin-configuration)
- [Admin Panel Setup Guide](#admin-panel-setup-guide)
- [Technology Stack](#technology-stack)
- [Database Schema (ERD)](#database-schema-erd)
- [Installation](#installation)
- [Default Roles](#default-roles)
- [Default Accounts](#default-accounts-localdevelopment-only)
- [Default Seeded Data](#default-seeded-data)
- [Project Structure](#project-structure)
- [Security Features](#security-features)
- [Testing](#testing)
- [Authorization Matrix](#authorization-matrix)
- [Production Deployment](#production-deployment)
- [Known Limitations](#known-limitations)
- [CI/CD](#cicd)
- [License](#license)

## Features

### Employee Panel
- **Smart Attendance** - Check-in/check-out with GPS location tracking via Leaflet maps
- **Leave Management** - Request leaves with date range and reason
- **Reimbursements** - Submit expense claims with approval workflow
- **Payroll View** - View salary slips and payment history
- **Announcements** - Stay updated with company announcements
- **Email Notifications** - Queued emails for leave, reimbursement, and payroll status changes

### HR Panel
- **Attendance Monitoring** - View all employee attendance records
- **Leave Approval** - Approve or reject leave requests
- **Reimbursement Approval** - Process employee expense claims
- **Payroll Viewing** - View payroll records

### Admin Panel
- **User Management** - Create, edit, and manage employee accounts
- **Department Management** - Organize employees by department
- **Role & Permission System** - Granular access control (Admin, HR, Employee)
- **Shift Management** - Configure work schedules and shifts
- **Location Management** - Manage office locations with GPS coordinates (Leaflet map picker)
- **Holiday Calendar** - Set company holidays
- **Salary Rules** - Configure salary calculation rules
- **Overtime Rules** - Define overtime policies
- **Payroll Confirmation Workflow** - Payroll must be confirmed before it can be marked as paid
- **Audit Trail** - Immutable log of payroll and approval actions with actor, IP, and changed values
- **System Settings** - Configure application settings
- **Dashboard Analytics** - Key metrics and reports

### REST API (Sanctum Authentication)
- **Attendance API** - Employee check-in/check-out with GPS validation, duplicate prevention, overnight shift support, positive late-minute tracking, overtime calculated at check-out, and ownership enforcement; admins/HR manage attendance records and export through `/api/admin/attendances`
- **Payroll Calculation API** - Server-side calculation with attendance, overtime, approved reimbursements, and late/absent/early-leave penalties; bulk calculation; payroll generation from calculations (client-supplied amounts are ignored)
- **Role-based Access** - `/api/employee/*` requires the `employee` role and only exposes the caller's own records; `/api/admin/*` requires `admin` or `hr` plus per-action permission checks (HR can view/create/update/export attendance and calculate payrolls, but cannot delete attendance or generate payrolls)
- **Active Account Check** - Rejects inactive accounts on all API routes
- **Payroll Lock** - Paid payrolls cannot be modified or deleted
- **Token Login** - `POST /api/login` returns a Sanctum bearer token (rate limited to 5 attempts/minute); `POST /api/logout` revokes it

## Screenshots

<table>
<tr>
<td align="center" width="50%">
<b>Admin Dashboard</b><br>
<img src="screen/admin-dashboard.png" alt="Admin Dashboard" width="600">
</td>
<td align="center" width="50%">
<b>HR Panel</b><br>
<img src="screen/hr-dashboard.png" alt="HR Dashboard" width="600">
</td>
</tr>
<tr>
<td align="center" width="50%">
<b>Attendance Tracking</b><br>
<img src="screen/attendance-tracking.png" alt="Attendance Tracking" width="600">
</td>
<td align="center" width="50%">
<b>Departments Management</b><br>
<img src="screen/departments-management.png" alt="Departments Management" width="600">
</td>
</tr>
<tr>
<td align="center" width="50%">
<b>Employee Panel</b><br>
<img src="screen/employee-panel.png" alt="Employee Panel" width="600">
</td>
<td align="center" width="50%">
<b>Attendance Records</b><br>
<img src="screen/attendance-records.png" alt="Attendance Records" width="600">
</td>
</tr>
<tr>
<td align="center" width="50%">
<b>Profile Modal</b><br>
<img src="screen/profile-modal.png" alt="Profile Modal" width="600">
</td>
<td align="center" width="50%">
<b>Settings</b><br>
<img src="screen/settings.png" alt="Settings" width="600">
</td>
</tr>
</table>

## Quick Start

```bash
# Clone and setup
git clone https://github.com/Rafiadnan0666/absen-laravel.git
cd absen-laravel

# Install dependencies
composer install
npm install

# Configure environment
cp .env.example .env
# Edit .env with your database credentials

# Setup (default data is seeded automatically by the migration)
php artisan key:generate
php artisan migrate

# Optional: re-run the idempotent seeders at any time
php artisan db:seed

# Build assets
npm run build

# Run server
php artisan serve

# In a second terminal: process queued emails
php artisan queue:work

# Visit http://localhost:8000
# Login: admin@example.com / password
```

## Setup Workflow (Admin Configuration)

### Initial System Configuration (Admin Only)

Default departments, job titles, shifts, locations, salary rules, and overtime rules are seeded automatically. The steps below are only needed when you want to customize them.

#### 1. **Create Departments** (Admin → Departments)
   - Create organizational departments (e.g., IT, HR, Finance)
   - Employees will be assigned to these departments

#### 2. **Create Job Titles** (Admin → Job Titles)
   - Define job positions (e.g., Developer, Manager, Analyst)
   - Used for employee profile and organizational structure

#### 3. **Create Shifts** (Admin → Shifts)
   - Define work schedules (e.g., Morning 08:00-17:00, Night 20:00-05:00)
   - Overnight shifts (end time earlier than start time) are supported
   - Example:
     - Morning Shift: 08:00 - 17:00 (15 min tolerance)
     - Night Shift: 20:00 - 05:00

#### 4. **Create Office Locations** (Admin → Locations)
   - Add office/check-in locations with GPS coordinates
   - Use the interactive Leaflet map picker to select coordinates or search an address
   - Set the radius (geo-fence area in meters)
   - Example: "Head Office Jakarta" at -6.2088, 106.8456 (Radius: 100m)
   - Employees must check-in within this radius

#### 5. **Create Salary Rules** (Admin → Salary Rules)
   - Define pay types, overtime rate, and penalties
   - Required fields:
     - **Tipe Gaji**: hourly, daily, or monthly
     - **Rate Lembur**: Overtime rate per hour (e.g., Rp 50,000/hour)
     - **Penalti Telat Per Menit**: Late penalty per minute (e.g., Rp 1,000/minute)
     - **Penalti Tidak Hadir**: Absent penalty (e.g., Rp 150,000)
     - **Gaji Per Hari / Gaji Per Jam**: Used for daily/hourly pay types
     - **Penalti Alfa / Penalti Pulang Cepat**: Absence and early-leave penalties

#### 6. **Create Overtime Rules** (Admin → Overtime Rules)
   - Define overtime eligibility and calculation
   - Required fields:
     - **Minimal Jam**: Minimum overtime hours to trigger the rule (e.g., 1.0)
     - **Multiplier**: Overtime pay multiplier (e.g., 1.5 for 1.5x pay)
   - Example: "1+ hour of overtime = 1.5x the hourly overtime rate"

#### 7. **Create Holidays** (Admin → Holidays)
   - Add national/company holidays
   - These are excluded from attendance calculations

#### 8. **Create Employees** (Admin → Users)
   - Add employee accounts with required fields:
     - **Nama Lengkap**: Full name
     - **Email**: Unique login email
     - **Job Title**: Select from created job titles
     - **Department**: Select from created departments
     - **Tipe Gaji**: salary type (hourly, daily, monthly)
     - **Jumlah Gaji**: Base salary amount
     - **Tanggal Masuk**: Join date
     - **No HP / Alamat**: Contact details
   - Assign the **Employee** role
   - A default shift is assigned automatically when one is configured

#### 9. **Create HR Users** (Admin → Users, same as step 8)
   - Create HR staff accounts
   - Assign the **HR** role
   - HR can approve leaves and reimbursements

#### 10. **Assign Shifts to Employees** (Admin → User Shifts)
   - Link employees to their work shifts
   - Supports rotation schedules

### Employee Operations

#### Attendance Workflow
1. **Check-in** (Employee Panel)
   - Click "Check In"
   - The browser requests GPS location
   - The system verifies the location is within the office radius
   - Check-in time and location are recorded
   - Duplicate check-ins for the same day are rejected

2. **Check-out** (Employee Panel or API)
   - Same GPS verification as check-in
   - The system calculates:
     - Work hours (check-out time - check-in time)
     - Lateness minutes as a positive value when past shift start + tolerance
     - Early leave minutes (if before shift end)
     - Overtime hours (if after shift end) — including overnight shifts (end time earlier than start time)

#### Leave Request Workflow
1. **Request Leave** (Employee → Leaves)
   - Fill the form: leave type, start date, end date, reason
   - Leave type is stored in `jenis_cuti` as `sick`, `annual`, or `unpaid`
   - Status: Pending (awaits HR approval)

2. **HR Approves/Rejects** (HR → Leaves)
   - Approve: the leave is counted in payroll calculations
   - Reject: the employee retains their quota
   - HR/admin cannot approve or reject their own request; the approver is stored in `approved_by`

#### Reimbursement Request Workflow
1. **Submit Reimbursement** (Employee → Reimbursements)
   - Fill the form: category, amount in Rupiah, description
   - Status: Pending

2. **HR Approves/Rejects** (HR → Reimbursements)
   - Approved reimbursements are included in the next payroll calculation
   - HR/admin cannot approve or reject their own request; the approver is stored in `approved_by`

### Payroll Processing

#### Prerequisites
- Salary rules configured
- Employees have a salary type and amount set
- Attendance records exist for the period
- Overtime rules configured

#### Payroll Calculation Steps
1. **System Auto-Calculates:**
   - **Absence records**: payroll calculation creates `absent` attendance records for elapsed working days with no attendance and no approved leave in the period. Weekends, holidays, future dates, and dates before the employee's join date are excluded. Re-running the calculation is idempotent.
   - **Gaji Pokok** (Base): fixed salary, or daily/hourly rate × attendance
   - **Total Lembur** (Overtime): overtime hours × overtime rate × applicable multiplier
   - **Total Potongan** (Deductions): late minutes, `absent` days × the salary rule's absent penalty (`penalti_tidak_hadir`, falling back to legacy `penalti_alfa_per_hari`), and early-leave minutes
   - **Bonus**: added manually by HR/Admin
   - **Reimbursements**: approved claims in the period, stored on `payrolls.reimbursements` and added to `total_gaji`
   - **Total Gaji** (Net): Pokok + Lembur + Bonus + Reimbursements - Potongan
   - **Breakdown**: stored in `payroll_details` as `base`, `overtime`, `bonus`, `reimbursement`, and negative `penalty` rows; admin and employee payslip views show the reimbursement line and detail table
   - **API generation**: `POST /api/admin/payrolls/generate-from-calculation` always calculates server-side, ignores client-submitted amounts, includes approved reimbursements, and requires the `payrolls.create` permission

2. **Create Payroll** (Admin → Payrolls)
   - Define the period (start date - end date)
   - Duplicate payroll periods for the same employee are rejected
   - Status: Pending

3. **Confirm Payroll** (Admin → Payrolls)
   - Review the calculation, then confirm or reject with a reason

4. **Mark as Paid** (Admin → Payrolls)
   - Only confirmed payrolls can be marked as paid
   - Paid payrolls are locked from further edits or deletion

5. **View Payroll** (Employee → Payroll)
   - Employees see only their own payslip and component breakdown

## Admin Panel Setup Guide

### Dashboard
- **Real-time metrics**: Total users, departments, attendances, leaves, payrolls
- **Charts**: Weekly/monthly attendance trends, department distribution
- **Recent records**: Latest attendance, leaves, reimbursements

### Users Management
- **List/Filter**: Search by name, department, status (active/inactive)
- **Create**: Add new employees with full details
- **Edit**: Update employee information
- **Delete**: Deactivate accounts (soft delete recommended)

### Departments
- **List**: View all departments
- **Create**: Add a new department with name and description
- **Edit**: Update department details

### Shifts
- **List**: View all configured shifts
- **Create**: Add a work shift with name, start time, end time, and late tolerance
- **Default flag**: Exactly one shift can be the default for new users

### Locations
- **List**: View all office locations
- **Create**: Add a location with name, interactive map coordinates, and radius
- **Edit**: Modify location and radius using the map

### Attendance
- **View**: All attendance records
- **Filter**: By date, department, status, employee
- **Edit**: Correct attendance errors
- **Export**: Download attendance report as CSV
- **Absent records**: Created automatically during payroll calculation for missed working days; weekends, holidays, approved leave, future dates, and pre-join dates are excluded

### Leaves
- **View**: All leave requests
- **Filter**: By date, type, status
- **Approve/Reject**: With optional rejection reason

### Payrolls
- **View**: All payroll periods
- **Create**: New payroll period (start-end dates), including the reimbursements amount; duplicate periods for the same employee are rejected
- **Calculate**: System auto-calculates based on attendance, overtime, and approved reimbursements, creates missing `absent` records, and stores breakdown details
- **Confirm / Reject / Mark Paid**: Explicit workflow with audit trail
- **Details**: Payroll details support `base`, `overtime`, `penalty`, `bonus`, and `reimbursement` types; updating a payroll preserves reimbursements when the field is omitted
- **Payslip**: Admin and employee payroll views display reimbursements and the component breakdown

### Salary Rules
- **Configure**: Pay types (hourly, daily, monthly)
- **Set**: Overtime rate, late/absent/early-leave penalties
- **Attendance penalty**: Saved to `penalti_tidak_hadir` and kept in sync with the legacy `penalti_alfa_per_hari` column; payroll calculation reads `penalti_tidak_hadir` first

### Overtime Rules
- **Set**: Minimum hours for overtime eligibility
- **Set**: Overtime pay multiplier

### Holidays
- **Add**: National/company holidays
- **Exclude**: These days don't count as absent

## Technology Stack

| Layer | Technology |
|-------|-----------|
| Backend | Laravel 12.x (PHP 8.3+) |
| Frontend | Tailwind CSS 3.x, Alpine.js 3.x |
| Design System | **Neuro-brutalism** (custom components in `resources/css/app.css`) |
| Maps | Leaflet.js (OpenStreetMap) with Nominatim Geocoder |
| Database | MySQL 8.0+ |
| Authentication | Laravel Breeze + Sanctum (web session + API tokens) |
| Icons | Font Awesome 7.0.1 |
| Build | Vite 8.x (`laravel-vite-plugin` 3.x, Node.js 22+) |
| Charts | Chart.js 4.x |

## Database Schema (ERD)

See [ERD.md](ERD.md) for the complete Entity Relationship Diagram with Mermaid visualization.

### Key Tables
- **users** - Core user table with profile, employment, and auth info
- **departments** - Organizational departments
- **job_titles** - Job positions/titles
- **roles** / **permissions** - Role-based access control
- **attendances** - Daily attendance records
- **attendance_logs** - Detailed check-in/out logs with GPS
- **leaves** - Leave requests and approvals
- **payrolls** / **payroll_details** - Payroll periods, totals, and component breakdown
- **reimbursements** - Expense claims
- **locations** - Office locations for GPS check-in
- **shifts** / **user_shifts** - Work shift definitions and assignments
- **salary_rules** - Salary, overtime, and penalty rules
- **overtime_rules** - Overtime thresholds and multipliers
- **holidays** - Company holidays
- **audit_logs** - Immutable audit trail for sensitive actions

## Installation

### Prerequisites
- PHP 8.3+ with `pdo_mysql`, `mbstring`, `zip`
- Composer 2.x
- Node.js 22+
- MySQL 8.0+

### Steps

See [Quick Start](#quick-start) for the complete setup commands.

For production, also run:
```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan optimize
```

## Default Roles

| Role | Access Level | Can Do |
|------|-------------|--------|
| Admin | Full system access | Manage all config, users, attendance, leave/reimbursement records, payrolls (calculate, confirm, reject, mark paid), and reports |
| HR | HR operations | Review attendance, approve/reject leave and reimbursement requests (not their own), view payrolls; via API can view/create/update/export attendance and calculate payrolls, but cannot delete attendance, generate payrolls, or manage payrolls |
| Employee | Standard user | Check-in/out, request leave, submit reimbursement, view own payroll and payslips |

### Self-Registration

Public registration (`/register`) always creates an **Employee** account. The form collects name, email, optional phone, optional department and job title, and password. Any submitted `role_id`, `tipe_gaji`, `jumlah_gaji`, or `tanggal_masuk` is ignored; admins assign the role, salary type/amount, and join date.

## Default Accounts (local/development only)

`DevUserSeeder` only runs when `APP_ENV=local` or `APP_ENV=development`. All demo accounts use the password `password`.

| Email | Role |
|-------|------|
| `admin@example.com` | Admin |
| `hr@example.com` | HR |
| `employee@example.com` | Employee |

> These accounts are skipped in `testing` and `production`. Create real users through the admin panel or change the passwords before deploying.

## Default Seeded Data

`php artisan migrate` (and `php artisan db:seed`) seeds the reference data the app needs to function:

| Data | Defaults |
|------|----------|
| Roles | admin, hr, employee |
| Permissions | 34 permissions assigned to roles (admin: all; HR: leave/reimbursement/attendance/payroll-view subset; employee: view/create subset) |
| Departments | Human Resources, Information Technology, Finance, Operations |
| Job Titles | Software Engineer, HR Manager, Finance Analyst, Operations Staff, Admin |
| Shifts | Regular (08:00-17:00, 15 min tolerance, default) |
| Locations | Kantor Pusat (-6.2088, 106.8456, 100 m radius) |
| Salary Rules | monthly, daily, hourly (overtime rate + late/absent/early-leave penalties) |
| Overtime Rules | 1 h → 1.5x, 2 h → 2.0x |

All seeders are idempotent, so running them again will not create duplicates.

## Project Structure

```
abs/
├── app/
│   ├── Http/Controllers/
│   │   ├── Admin/           # Admin panel controllers
│   │   ├── HR/              # HR panel controllers
│   │   ├── Employee/        # Employee panel controllers
│   │   ├── Api/V1/          # REST API controllers (Sanctum)
│   │   └── Auth/            # Authentication controllers
│   ├── Http/Middleware/     # Role and active-account middleware
│   ├── Models/              # Eloquent models
│   ├── Services/            # Payroll and business logic services
│   └── Providers/           # Service providers
├── resources/
│   ├── css/app.css          # Neuro-brutalism design system
│   ├── js/app.js            # Alpine.js + Chart.js entry
│   └── views/
│       ├── admin/           # Admin panel views
│       ├── hr/              # HR panel views
│       ├── employee/        # Employee panel views
│       ├── components/      # Reusable Blade components
│       └── layouts/         # Shared layouts
├── routes/
│   ├── web.php              # Main routes
│   ├── api.php              # API routes (Sanctum)
│   └── auth.php             # Authentication routes
├── database/
│   ├── migrations/          # 40 migration files
│   └── seeders/             # 12 idempotent seeders
├── lang/                    # English and Indonesian translations
├── tests/                   # PHPUnit tests (19 test files, 119 passing)
└── public/
    └── build/               # Compiled assets (Vite)
```

**Pattern:** MVC with Blade templates, resource controllers, service classes for payroll/calculations, and middleware-based authorization.

## Security Features

- Role-based access control (RBAC) for web and API
- Password hashing with bcrypt
- CSRF protection
- XSS protection via Blade escaping
- SQL injection prevention via Eloquent ORM
- Account status management (active/inactive) enforced on API routes
- Session-based web auth plus Sanctum API tokens
- API login rate limiting (`throttle:5,1`)
- Record-level ownership checks (employees can only access their own records)
- Role-scoped API groups: `/api/employee/*` is employee-only; `/api/admin/*` is admin/HR with per-action permission checks
- Self-registration is employee-only; role, salary, and join-date inputs are ignored
- Self-approval is blocked for leave and reimbursement requests (including admin/HR direct updates), and `approved_by` records the approver
- Location-based attendance verification
- Duplicate check-in, duplicate attendance date, and duplicate payroll period prevention
- Paid payroll locking and confirmation workflow
- Audit logging for sensitive operations

### API Authentication

```bash
# Login and get a token
curl -X POST http://localhost:8000/api/login \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"email":"admin@example.com","password":"password"}'

# Use the token
curl http://localhost:8000/api/user \
  -H "Authorization: Bearer <token>" \
  -H "Accept: application/json"

# Logout (revokes the current token)
curl -X POST http://localhost:8000/api/logout \
  -H "Authorization: Bearer <token>" \
  -H "Accept: application/json"
```

## Testing

Run the full test suite:

```bash
php artisan test
```

Run a specific test file:

```bash
php artisan test tests/Feature/LeaveTest.php
```

Run with coverage (requires Xdebug):

```bash
php artisan test --coverage
```

Dependency audits:

```bash
composer audit   # no security vulnerability advisories
npm audit        # 0 vulnerabilities
```

Current suite: **119 tests / 414 assertions** across 19 test files

| Test file | Scenarios |
|-----------|-----------|
| `LeaveTest` | 18 - leave request, validation, HR approval/rejection, employee/HR/admin access control, self-approval guard, admin direct update, employee update, `approved_by`, audit + queued email |
| `ReimbursementTest` | 16 - submission, validation, HR approval/rejection, ownership and role access, self-approval guard for HR/admin, `approved_by`, audit + queued email |
| `PayrollTest` | 16 - payroll creation, confirmation workflow, paid guard, rejection, audit trail, queued email, role access, paid payroll lock, reimbursement totals/details on payslips, preserving reimbursements on update, reimbursement payroll details |
| `AttendanceTest` | 13 - check-in, GPS geofence, validation, role access, positive late minutes, checkout work hours/overtime, overnight shifts |
| `ApiAuthorizationTest` | 20 - API auth, ownership, duplicate prevention, inactive users, role/permission boundaries, attendance CRUD + export, HR calculate vs generate denial, server-side generation with reimbursements |
| `PayrollCalculationTest` | 2 - absent record creation/penalty with exclusions, salary rule penalty fields sync |
| `UserSeederTest` | 1 - seeder resolves roles/departments/job titles by name and is idempotent |
| `Auth/*`, `ProfileTest` | 25 - login, employee-only registration, password reset/update, profile management |
| `ShiftTest`, `UserDefaultShiftTest`, `PayrollBulkTest`, `ExampleTest` | 8 - shifts (3), default shift (1), bulk payroll (2), smoke tests (2) |

## Authorization Matrix

Web role middleware redirects unauthorized users to `/dashboard`; record-level ownership checks return `403`. API role middleware returns `403` for the wrong role, and inactive API accounts are rejected with `401`.

| Area | Guest | Employee | HR | Admin |
|------|-------|----------|----|-------|
| `/employee/*` | → login | ✅ own records | ✅ own records | ✅ own records |
| `/hr/*` | → login | → dashboard | ✅ | ✅ |
| `/admin/*` | → login | → dashboard | → dashboard | ✅ |
| Other employee's leave/reimbursement | → login | 403 | ✅ (review/approve) | ✅ |
| `/api/employee/*` | 401 | ✅ own records | 403 | 403 |
| `/api/admin/attendances` (view/create/update/export) | 401 | 403 | ✅ | ✅ |
| `DELETE /api/admin/attendances/{attendance}` | 401 | 403 | 403 | ✅ |
| `/api/admin/payrolls/calculate` and `bulk-calculate` | 401 | 403 | ✅ (`payrolls.view`) | ✅ |
| `/api/admin/payrolls/generate-from-calculation` | 401 | 403 | 403 (`payrolls.create` not granted) | ✅ |

- Self-approval of leave or reimbursement requests is blocked for HR and admin (validation error on web/JSON 422), including admin direct-update/store requests.
- HR and admin can open the `/employee/*` panel (linked from their layouts), but those controllers scope all data to the authenticated user's own records.
- API login: `POST /api/login` is public and throttled; `POST /api/logout` and `GET /api/user` require a valid Sanctum token.

## Production Deployment

1. **Configure environment**
   ```bash
   # In .env file
   APP_ENV=production
   APP_DEBUG=false
   DB_PASSWORD=strong_password_here
   ```

2. **Optimize Laravel**
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   php artisan optimize
   ```

3. **Configure web server**

   For Apache, ensure `.htaccess` is configured properly. For Nginx, configure your server block to point to the `public` directory.

4. **Set proper permissions**
   ```bash
   chmod -R 775 storage bootstrap/cache
   chown -R www-data:www-data storage bootstrap/cache
   ```

5. **Setup HTTPS**
   ```bash
   # Using Let's Encrypt with Certbot
   sudo certbot certonly --webroot -w /var/www/html -d yourdomain.com
   ```

6. **Run the queue worker** under a process manager (Supervisor/systemd):
   ```bash
   php artisan queue:work --tries=3
   ```

## Known Limitations

| Limitation | Impact | Workaround |
|------------|--------|------------|
| **Business logic in controllers** | Some CRUD logic still lives in controllers | Extract remaining workflows into services |
| **GPS tolerance** | Check-in radius is fixed per location | Adjust `radius_meter` per location |
| **Neuro-brutalism design** | Heavy CSS shadows may not render consistently | Test on target devices/browsers |
| **No 2FA** | No two-factor authentication | Add 2FA via Fortify |
| **Queue worker required** | Emails are queued and need a worker | Run `php artisan queue:work` in production |
| **REST API scope** | API covers auth, attendance, and payroll only | Use the web panel for leave and reimbursement workflows |

## CI/CD

GitHub Actions runs on pushes to `main` and `interface/neurobrutalism`, on pull requests to `main`, and daily at 06:00 UTC:
- Setup PHP 8.3 (`pdo_mysql`, `mbstring`, `zip`) and Node.js 22
- Install Composer dependencies and run `composer audit`
- Install npm dependencies with `npm ci` and run `npm audit --audit-level=high`
- Build frontend assets (`npm run build`)
- Start a MySQL 8.0 service and run migrations (`php artisan migrate --force`)
- Run PHPUnit tests (`php artisan test`)

See `.github/workflows/test.yml` for the pipeline configuration.

## License

MIT License.

## Support

For issues and feature requests, please create an issue on GitHub.
