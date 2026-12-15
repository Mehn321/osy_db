# Integrated Web Based Information System for Youth Profiling and Skills Matching

A complete implementation of the Integrated Web Based Information System for Youth Profiling and Skills Matching using **PHP (OOP), MySQL, Tailwind CSS, HTML, CSS, and JavaScript**.

## 🚀 Features

- ✅ **Object-Oriented PHP Design** - Clean, modular, and scalable architecture
- ✅ **MySQL Database** - Normalized schema with sample data included
- ✅ **Tailwind CSS Styling** - Modern, responsive UI matching the original design
- ✅ **User Authentication** - Secure login system with role-based access
- ✅ **youth Profile Management** - Create, read, update, delete youth profiles
- ✅ **Opportunity Management** - Job openings and vocational training programs
- ✅ **Skills Matching Engine** - Matches youth with opportunities
- ✅ **Notifications System** - Broadcasting notifications to matched candidates
- ✅ **Reports & Analytics** - Dashboard with key metrics and statistics
- ✅ **Responsive Design** - Works on desktop and mobile devices

## 📋 System Requirements

- **PHP 7.4+** or higher
- **MySQL 5.7+** or MariaDB
- **XAMPP** (recommended) or any PHP/Apache server
- **Web Browser** with modern JavaScript support

## 🔧 Installation & Setup

### Step 1: Extract Files

Place the `osy_db` folder in your XAMPP `htdocs` directory:

```
C:\xampp\htdocs\osy_db
```

### Step 2: Create Database

1. Open phpMyAdmin: `http://localhost/phpmyadmin`
2. Create a new database named `municipal_kk_profiling`
3. Import the SQL dump:
   - Go to **Import** tab
   - Select `database_dump.sql` file from the `osy_db` folder
   - Click **Go**

**OR use command line:**

```bash
mysql -u root -p < database_dump.sql
```

### Step 3: Configure Database Connection

Edit `config/database.php` and update credentials if needed:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');  // Add password if set
define('DB_NAME', 'municipal_kk_profiling');
```

### Step 4: Start Apache & MySQL

- Open XAMPP Control Panel
- Start **Apache** and **MySQL**

### Step 5: Access the Application

Visit: `http://localhost/osy_db`

## 👤 Default Login Credentials

### Admin Accounts (4 Accounts Available)

| Username | Password  | Role  | Status |
| -------- | --------- | ----- | ------ |
| admin1   | Admin@123 | Admin | Active |
| admin2   | Admin@456 | Admin | Active |
| admin3   | Admin@789 | Admin | Active |
| admin4   | Admin@999 | Admin | Active |

### Staff Accounts

| Username | Password  | Role    |
| -------- | --------- | ------- |
| jsmith   | Staff@123 | Staff   |
| mgarcia  | Staff@123 | Staff   |
| rsantos  | Staff@123 | Manager |

## 📦 Database Schema

### Tables

1. **users** - System users (admin, staff, managers)
2. **youth_profiles** - Out-of-School Youth profiles with skills
3. **opportunities** - Job openings and vocational training listings
4. **youth_matches** - Matching between youth and opportunities
5. **notifications** - System notifications and broadcasts

## 🏗️ Project Structure

```
youth_db/
├── Classes/
│   ├── Database.php          # Database connection & operations
│   ├── User.php              # User authentication & management
│   ├── youthProfile.php        # youth profile CRUD operations
│   ├── Opportunity.php       # Opportunity management
│   ├── Matching.php          # Skills matching algorithm
│   ├── Notification.php      # Notification system
│   ├── Report.php            # Report generation
│   └── Dashboard.php         # Dashboard statistics
├── config/
│   └── database.php          # Database configuration
├── pages/
│   ├── login.php             # Login page
│   ├── dashboard.php         # Main dashboard
│   ├── profiles.php          # youth profiles list
│   ├── opportunities.php     # Opportunities management
│   ├── matching.php          # Skills matching interface
│   ├── notifications.php     # Notifications management
│   ├── reports.php           # Reports & analytics
│   ├── settings.php          # User settings
│   └── logout.php            # Logout handler
├── includes/
│   ├── header.php            # Page header with sidebar
│   └── footer.php            # Page footer
├── api/                       # API endpoints (for future use)
├── assets/                    # Static files (for future use)
├── init.php                   # Application initializer
├── index.php                  # Entry point
└── database_dump.sql         # SQL dump with schema & sample data
```

## 🔑 OOP Classes

### Database Class

Handles all database connections and queries with prepared statements for security.

```php
$database = new Database(DB_HOST, DB_USER, DB_PASS, DB_NAME);
```

### User Class

Manages authentication, registration, and user operations.

```php
$user = new User($database);
$result = $user->login('admin1', 'Admin@123');
```

### youthProfile Class

CRUD operations for youth profiles with filtering.

```php
$youth = new youthProfile($database);
$profiles = $youth->getAll(['status' => 'Active']);
```

### Opportunity Class

Manages job opportunities and vocational training programs.

```php
$opportunity = new Opportunity($database);
$opps = $opportunity->getAll(['type' => 'Job Opening']);
```

### Matching Class

Skills-based matching algorithm between youth and opportunities.

```php
$matching = new Matching($database);
$score = $matching->calculateMatchScore($youth_id, $opp_id);
```

### Dashboard Class

Provides statistics and analytics for the dashboard.

```php
$dashboard = new Dashboard($database);
$stats = $dashboard->getStats();
```

## 📊 Sample Data Included

- **12 youth Profiles** with various skills (Welding, Culinary, IT, etc.)
- **8 Opportunities** including jobs and vocational training programs
- **15 Skill Matches** with scoring
- **6 Notifications** sent to users
- **9 User Accounts** (4 admins + 5 staff)

## 🎨 Features Implemented

### Dashboard

- Summary statistics cards
- Skill distribution chart
- Status breakdown (Active/In Training/Employed)
- Recent registrations table

### youth Profiles

- List all profiles with filters
- Search by name/email
- Filter by barangay, gender, education, status
- View profile details
- Add/Edit/Delete profiles

### Opportunities

- View all opportunities
- Filter by type (Job Opening / Vocational Training)
- Manage deadline and slots
- Track filled slots

### Skills Matching

- Intelligent matching algorithm (0-100 score)
- Filter by minimum match score
- Broadcast to matched candidates
- Accept/Reject matches

### Notifications

- Send notifications to youth
- Broadcast system notifications
- Track notification status
- Archive notifications

### Reports

- youth Statistics
- Opportunity Analysis
- Matching Success Rate
- Employment Metrics
- Export to CSV

## 🔐 Security Features

- Password hashing with bcrypt
- Prepared statements to prevent SQL injection
- Session-based authentication
- Role-based access control
- Input validation and sanitization

## 🎯 Future Enhancements

- [ ] Email notifications
- [ ] SMS integration
- [ ] Image upload for profiles
- [ ] Advanced analytics
- [ ] Mobile app integration
- [ ] Real-time notifications
- [ ] Payment gateway integration
- [ ] Automated matching algorithm

## 📧 Support & Contact

For issues or questions, please contact the development team.

---

## Local Philippine Demo Data

`seed_demo_data.php` provides repeatable, synthetic data using fictional people and organizations, Philippine pesos, and Panaon barangay names. It covers LYDO, SK Chairman, youth (OSY and Regular), employer, and training-provider accounts; pending provider review; job and training listings; matches and applications; notifications and templates.

Preview the seed plan without inserting demo records:

```powershell
php .\seed_demo_data.php
```

To apply it, use a local/development database only. Set the database-confirmation variable to the exact database name from your local configuration, and choose a unique demo password that is at least 8 characters with uppercase and lowercase letters, a number, and a symbol:

```powershell
$env:DEMO_SEED_CONFIRM_DATABASE = "<your-local-database-name>"
$env:DEMO_SEED_PASSWORD = "<your-local-demo-password>"
php .\seed_demo_data.php --apply
Remove-Item Env:\DEMO_SEED_CONFIRM_DATABASE, Env:\DEMO_SEED_PASSWORD
```

The script is CLI-only, requires explicit database confirmation to write, and can be rerun to refresh its `demo_` accounts and related records. Demo accounts use reserved `.test` email addresses and share the password supplied in `DEMO_SEED_PASSWORD`. The pending employer remains pending, no real provider documents are supplied, and the seeder does not send email, SMS, push notifications, or AI requests. Use the existing signup pages separately when testing contact verification.

## Automated Checks

Run the automated checks from the project root:

```powershell
npm test
```

The runner checks PHP syntax throughout the application (excluding dependencies,
uploads, and runtime cache files), then runs the focused PHP and JavaScript
regression tests in `tests/`. It does not initialize the application or connect
to a database, and the regression tests use mock data or temporary files.

These checks cover important regressions in account and provider workflows,
profiles, opportunities and training, matching, notifications, uploads,
reporting, and browser-side behavior. They are not a full end-to-end certification:
real database migrations, role-specific browser journeys, and configured email,
SMS, push, or Gemini delivery still need to be tested in a separate, disposable
development environment. Passing tests cannot guarantee that the system has no
bugs.

### Local browser and API smoke tests

The opt-in Playwright suite starts its own PHP development server bound to
`127.0.0.1`, seeds the existing synthetic demo records, checks every PHP page
route, probes classified read-only APIs, exercises each role's navigation, and
clicks selected non-destructive UI controls. It does not submit forms that
change profile/opportunity/application state or trigger email, SMS, push, or
Gemini delivery. Those mutating flows remain covered only where a focused
regression test explicitly exercises them.

First create a **disposable local database** whose name ends with `_test`, then
import `database_dump.sql` into it. Confirm the local database settings in
`.env` or `config/local.php`. The E2E runner overrides only `DB_NAME`; it refuses
remote database hosts, names without the `_test` suffix, or a missing exact-name
confirmation. It never creates or drops a database. Seeding updates the
synthetic demo rows, so use only a disposable test database.

From PowerShell, set a unique strong demo password locally (do not commit it):

```powershell
$env:TEST_DATABASE_NAME = "municipal_kk_profiling_test"
$env:TEST_CONFIRM_DATABASE = $env:TEST_DATABASE_NAME
$env:TEST_SEED_DEMO = "YES"
$env:TEST_DEMO_PASSWORD = "Use-A-Unique-Local-Test-Password-123!"
npm run test:e2e
Remove-Item Env:\TEST_DATABASE_NAME, Env:\TEST_CONFIRM_DATABASE, Env:\TEST_SEED_DEMO, Env:\TEST_DEMO_PASSWORD
```

The suite also requires the Playwright Chromium browser to be installed
(`npx playwright install chromium`). Login-session test setup is served only by
the local test runner and checks the confirmed test database; it is not an
application route. Successful OTP/email delivery and external integrations are
not tested end-to-end. Endpoint safety classifications and the role navigation
matrix live in `tests/e2e/feature-matrix.json`; mutating, background, or
externally-delivering endpoints are listed there as intentionally not probed.

The E2E command requires local database credentials already configured through
the project's normal configuration. Do not point it at a deployment or any
database containing non-test data. Test results are evidence for the exercised
paths, not proof that every control works or that the system is bug-free.

### Deployed public-site smoke tests

Run the separate browser suite against the deployed public site:

```powershell
npm run test:deployed
```

It defaults to `https://osy-db.onrender.com`; set `DEPLOYED_BASE_URL` to another HTTPS deployment when needed. This suite checks
the public homepage, role-specific sign-in routes and youth signup form,
same-origin HTTP failures, PHP diagnostics, browser exceptions, console errors,
cookie notice dismissal, the homepage FAQ accordion, and Alpine `x-collapse`
warnings. It does not sign in, submit forms, call application data APIs, or
change server-side data. It requires the Playwright Chromium browser
(`npx playwright install chromium`).

This is a public-page smoke test, not a full verification of authenticated
roles or production workflows. Never use it to submit test data to a live
deployment.

### Approved production test accounts

Authenticated deployed coverage is disabled unless approved test accounts are
set locally. Use non-privileged or explicitly designated test accounts, never
real personal accounts or account passwords from documentation. Set the
environment variables for only the roles you are authorized to test:

```powershell
$env:DEPLOYED_LYDO_USERNAME = "approved-lydo-test"
$env:DEPLOYED_LYDO_PASSWORD = "..."
$env:DEPLOYED_SK_USERNAME = "approved-sk-test"
$env:DEPLOYED_SK_PASSWORD = "..."
$env:DEPLOYED_YOUTH_USERNAME = "approved-youth-test"
$env:DEPLOYED_YOUTH_PASSWORD = "..."
$env:DEPLOYED_EMPLOYER_USERNAME = "approved-employer-test"
$env:DEPLOYED_EMPLOYER_PASSWORD = "..."
$env:DEPLOYED_TRAINING_PROVIDER_USERNAME = "approved-training-test"
$env:DEPLOYED_TRAINING_PROVIDER_PASSWORD = "..."
npm run test:deployed
Remove-Item Env:\DEPLOYED_LYDO_USERNAME, Env:\DEPLOYED_LYDO_PASSWORD
Remove-Item Env:\DEPLOYED_SK_USERNAME, Env:\DEPLOYED_SK_PASSWORD
Remove-Item Env:\DEPLOYED_YOUTH_USERNAME, Env:\DEPLOYED_YOUTH_PASSWORD
Remove-Item Env:\DEPLOYED_EMPLOYER_USERNAME, Env:\DEPLOYED_EMPLOYER_PASSWORD
Remove-Item Env:\DEPLOYED_TRAINING_PROVIDER_USERNAME, Env:\DEPLOYED_TRAINING_PROVIDER_PASSWORD
```

Do not enter credentials into repository files or commit them. The suite never
submits profile, opportunity, application, notification, settings, deletion,
verification, export, matching, or external-delivery forms. Account login may
create a session, but it does not change application data. OTP or external
verification steps stop that role's authentication journey and are reported as
blocked rather than bypassed.

**Created**: April 2024  
**Version**: 1.0  
**License**: MIT
