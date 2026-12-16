# Security in the Panaon Youth Portal

## The simple idea

Security is like having different keys for different doors. Each person signs
in with their own kind of account. The system then checks what that person is
allowed to see or do.

These features help protect accounts and information. They do **not** mean that
the system can never have a security problem.

## Safety steps used by all account types

### Passwords

- When someone creates or changes a password through the normal password form,
  it must be at least 8 characters long.
- It must have a capital letter, a small letter, a number, and a symbol.
- The system rejects common passwords and passwords that use the person's
  account details.
- When changing a password, the person cannot reuse their last five passwords.
- The system stores a scrambled check of the password, not the readable
  password. This is called **hashing**. Staff cannot use it to look up the
  original password.
- These rules do not prove that every old or specially created account already
  has a strong password.

### Sign-in codes (OTP)

An OTP is a short code sent to help check that someone can access their email
or phone.

- If a sign-in comes from a login context the system does not recognize, it
  sends a code to the person's email. The code is not needed every time if the
  login context is already recognized.
- After successful OTP verification, a person can choose to trust that device
  for up to 90 days. This option is available to Youth, SK Chairman, LYDO,
  Employer/PESO, and Training Provider/TESDA accounts.
- A code lasts 10 minutes. A person gets up to five tries to enter it, and
  must wait before asking for another code.
- The system stores a scrambled check of the code, not the code itself.
- Youth signing up must verify their email. If they give a phone number, they
  must verify that too.
- A code only shows access to that email or phone. It does **not** prove a
  person's identity, age, address, or qualifications.
- Email and phone codes only work if the related delivery service is set up.

### Other shared protections

- After repeated wrong password attempts, the system temporarily blocks more
  tries. The code sets this to five failed attempts and a 15-minute wait for
  the matching account, internet address, and browser information.
- The system gives each signed-in person a private session. Signing out ends
  that session.
- For most signed-in forms that change information, the system checks a
  special form token. This helps stop another website from secretly sending a
  form as you.
- Database queries use a safer method for handling typed-in values. This helps
  prevent someone from turning form text into a harmful databasevo command.
- Uploaded files have size and file-type checks. Private documents are served
  through pages that check who is asking for them.
- Some important actions, such as youth verification and applications, are
  written to an activity log. Not every action is logged.

## Extra checks for each role

### Youth

- A youth account must use the Youth sign-in.
- The youth verifies their email, and their phone too if they supplied one.
- A youth can see their own profile documents, not another youth's documents.
- A youth can apply only using their own profile. Their account and profile
  must meet the system's application rules, including profile verification.

### SK Chairman

- An SK Chairman must use the SK sign-in.
- The SK account is linked to a barangay. It can review and manage youth from
  that barangay, not every barangay.
- The system checks the barangay again when the SK tries to review a youth
  record or document.
- A suspended SK account cannot sign in. Some accounts may also be asked to
  change a temporary password.

### LYDO

- LYDO staff must use the LYDO sign-in.
- A suspended LYDO account cannot sign in. Some accounts may be asked to
  change a temporary password.
- LYDO has wider access for municipal work, such as reviewing providers and
  managing system settings. This powerful account should only be used by
  authorized staff.
- Some LYDO actions are recorded in the activity log.

### Employer / PESO

- The employer must use the Employer/PESO sign-in.
- The account must be active and be the official PESO account.
- PESO can create and manage job opportunities only. The create form fixes
  their listing type to Job Opportunity; it cannot create vocational training.
- It can manage its own allowed job listings and related applicants, not every
  provider's listings.
- For a job applicant, the employer may access certain certificate documents
  through an allowed workflow. That does not give it access to the youth's
  government ID through that document page.
- New employer/provider accounts cannot sign up through the public provider
  registration flow.

### Training Provider / TESDA

- The provider must use the Training Provider/TESDA sign-in.
- The account must be active and be the official TESDA account.
- TESDA creates vocational training programs; PESO is responsible for job
  opportunities.
- It can work with its own allowed training listings and applicants, not
  another provider's records.
- It does not get the Employer/PESO document access described above.
- New employer/provider accounts cannot sign up through the public provider
  registration flow.

### Visitors who are not signed in

Visitors can see public pages, but protected pages and actions require the
right account and role.

## Are all the data encrypted?

**No—not based on what the application code shows.**

- Passwords and one-time codes are stored as scrambled checks. That is hashing,
  not reversible encryption.
- I did not find code that encrypts all youth profile information before it is
  saved in the database. The hosting company might encrypt its disks or
  backups, but that must be checked in the hosting settings.
- The website and database can use secure connections when configured.
  However, the code does not prove that every connection in every setup uses
  encryption. The database connection can retry without its secure setting.

So, do not say “all information is encrypted.” A safer answer is:

> “Passwords and one-time codes are stored as hashes. Secure website and
> database connections are supported, but their use depends on the deployment.
> We have not confirmed that all saved profile data is encrypted.”

## Simple answer for a capstone panel

> “The system has strong-password rules, temporary blocks after repeated
> incorrect logins, and email codes for unfamiliar sign-ins. Each role has
> different access: youth use their own profiles, SK accounts are limited to
> their barangay, providers use official accounts and their own listings, and
> LYDO has wider administrator access. These protections reduce risk, but they
> do not make any system perfectly secure.”

## Source files, if you want to check

- [Password, sign-in, and OTP rules](../Classes/User.php)
- [Role and barangay checks](../includes/access_control.php)
- [Form-token checks](../init.php)
- [Session and connection settings](../config/database.php)
- [Database connection and prepared queries](../Classes/Database.php)
- [Youth application checks](../api/apply_to_opportunity.php)
- [SK youth registry](../pages/sk-barangay-youth.php)
- [Youth document access checks](../pages/youth-document.php)
- [Provider document access checks](../pages/provider-document.php)
- [Upload rules](../Classes/OSYProfile.php)
