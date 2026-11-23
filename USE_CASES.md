# LYDO Use-Case Diagram

This is the use-case diagram for the **Local Youth Development Officer
(LYDO)**. LYDO is the only actor shown. The system boundary contains the
features, processes, and controls available to LYDO.

## Other user diagrams

- [SK Chairman](./USE_CASES_SK_CHAIRMAN.md)
- [Youth Member](./USE_CASES_YOUTH.md)
- [Employer](./USE_CASES_EMPLOYER.md)
- [Training Provider](./USE_CASES_TRAINING_PROVIDER.md)
- [Public Visitor](./USE_CASES_PUBLIC_VISITOR.md)

## LYDO use-case diagrams

The diagram uses Mermaid's native `usecase-beta` UML notation:

- The LYDO is represented by a native stickman actor.
- Use cases are rendered using Mermaid's native use-case shape.
- `<<include>>` means the behavior is required as part of the base use case.
- `<<extend>>` means the behavior is optional or conditional.

### LYDO Use-Case Diagram - Part 1

```mermaid
usecase-beta
direction LR
actor LYDO
systemBoundary "Panaon Youth Portal"
    Login("Log in")
    RememberLogin("Stay signed in for up to 90 days")
    LoginOTP("Verify login OTP")
    ResendLoginOTP("Resend login OTP")
    ForgotPassword("Forgot password")
    VerifyResetOTP("Verify password-reset OTP")
    ResendResetOTP("Resend password-reset OTP")
    ResetPassword("Reset password")
    Dashboard("View administrator dashboard")
    Profiles("Manage youth profiles")
    SearchProfiles("Search and filter youth profiles")
    ViewProfile("View youth profile details")
    EditProfile("Edit youth profile")
    DeleteProfile("Deactivate youth profile")
    BroadcastNotifications("Broadcast notifications or announcements")
    SearchBroadcasts("Search broadcast notifications")
    ViewBroadcasts("View broadcast notifications")
    CreateBroadcast("Create broadcast notification")
    SelectRecipients("Select notification recipients")
    ChooseTemplate("Choose notification template")
    SendBroadcast("Send or broadcast notification")
    DeleteBroadcast("Delete broadcast notification")
    BroadcastTemplates("Manage notification templates")
    CreateEditTemplate("Create or edit template")
    DeleteTemplate("Delete template")
end

LYDO --> Login
LYDO --> ForgotPassword
LYDO --> Dashboard
LYDO --> Profiles
LYDO --> BroadcastNotifications

Login ..> : extend LoginOTP
Login ..> : extend ResendLoginOTP
Login ..> : extend RememberLogin
ForgotPassword ..> : include VerifyResetOTP
ForgotPassword ..> : extend ResendResetOTP
VerifyResetOTP ..> : include ResetPassword
Profiles ..> : include SearchProfiles
Profiles ..> : include ViewProfile
Profiles ..> : extend EditProfile
Profiles ..> : extend DeleteProfile
BroadcastNotifications ..> : include SearchBroadcasts
BroadcastNotifications ..> : include ViewBroadcasts
BroadcastNotifications ..> : extend CreateBroadcast
CreateBroadcast ..> : include SelectRecipients
CreateBroadcast ..> : extend ChooseTemplate
CreateBroadcast ..> : include SendBroadcast
BroadcastNotifications ..> : extend DeleteBroadcast
BroadcastNotifications ..> : extend BroadcastTemplates
BroadcastTemplates ..> : extend CreateEditTemplate
BroadcastTemplates ..> : extend DeleteTemplate
```

### LYDO Use-Case Diagram - Part 2

```mermaid
usecase-beta
direction LR
actor LYDO
systemBoundary "Panaon Youth Portal"
    MyNotifications("View received notifications")
    ViewMyNotifications("View LYDO notifications")
    MarkRead("Mark received notification as read")
    Reports("Reports page")
    FilterReports("Filter report data")
    DownloadReports("Download report files")
    SKManagement("Manage SK Chairman accounts")
    CreateSK("Create SK Chairman account")
    AssignBarangay("Assign barangay")
    EditSK("Edit SK Chairman account")
    DeleteSK("Delete SK Chairman account")
    RoleProfile("Manage LYDO account and office profile")
    UpdateDetails("Update personal details")
    ChangePassword("Change account password")
    SettingsPage("Settings page")
    ProfileSettings("Manage profile settings")
    ViewProfileInformation("View profile information")
    EditProfile("Edit profile")
    SecuritySettings("Manage security settings")
    NotificationSettings("Manage notification settings")
    SmsApiKey("Enter SMS API key/token")
    EmailApiKey("Enter email API key/token")
    TestNotification("Test email or SMS configuration")
    AIServices("Manage AI services")
    MatchYouth("Match youth")
    AboutSystem("View about system")
    Help("View help and FAQ")
    SubmitSupport("Submit support request")
    Logout("Log out")
end

LYDO --> MyNotifications
LYDO --> Reports
LYDO --> SKManagement
LYDO --> RoleProfile
LYDO --> SettingsPage
LYDO --> Help
LYDO --> Logout

MyNotifications ..> : include ViewMyNotifications
MyNotifications ..> : extend MarkRead
Reports ..> : extend FilterReports
Reports ..> : extend DownloadReports
SKManagement ..> : extend CreateSK
CreateSK ..> : include AssignBarangay
SKManagement ..> : extend EditSK
SKManagement ..> : extend DeleteSK
RoleProfile ..> : extend UpdateDetails
SettingsPage ..> : extend ProfileSettings
SettingsPage ..> : extend SecuritySettings
SettingsPage ..> : extend NotificationSettings
SettingsPage ..> : extend AIServices
SettingsPage ..> : extend MatchYouth
SettingsPage ..> : extend AboutSystem
ProfileSettings ..> : include ViewProfileInformation
ProfileSettings ..> : extend EditProfile
SecuritySettings ..> : extend ChangePassword
NotificationSettings ..> : extend SmsApiKey
NotificationSettings ..> : extend EmailApiKey
NotificationSettings ..> : extend TestNotification
AIServices ..> : include MatchYouth
Help ..> : extend SubmitSupport
```

## Relationship rationale

### `<<include>>` relationships

These are required parts of the parent use case:

- `<<include>>` means a behavior is required whenever the base use case occurs.
- `<<extend>>` means a behavior is optional or occurs only under a condition.
- **Forgot password** includes verifying the reset OTP. Resending the OTP and
  resetting the password are conditional steps in the recovery flow.
- **Manage youth profiles** includes searching/filtering and viewing profiles.
- **Broadcast notifications** includes searching and viewing broadcasts. Creating
  a broadcast includes selecting recipients and sending the notification.
- **My notifications** includes viewing notifications received by LYDO. Marking
  a notification as read is an optional extend.
- **Reports page** can extend to filtering and downloading report files.
- **Create SK Chairman account** includes assigning a barangay.
- **Settings page** is the base system-settings use case. Profile, Security,
  Notifications, AI Services, Match Youth, and About System are selected tabs,
  so they extend from Settings Page.
- **Profile settings** includes viewing profile information and extends to editing it.
- **Security settings** extends to changing the LYDO account password.

### `<<extend>>` relationships

These are optional, conditional, or action-specific behaviors:

- **Log in** extends to **Verify login OTP** when login verification is required.
- **Log in** extends to **Resend login OTP** when the LYDO requests another
  verification code.
- Resending an OTP is optional during login verification.
- Password-reset OTP verification and resending the reset OTP are recovery
  flow steps that are conditional on the selected recovery path.
- Creating, editing, and deleting profiles are selected management actions.
- Creating, templating, and deleting broadcasts are optional broadcast actions.
  Marking received notifications as read is optional within My Notifications.
- Downloading report files is optional after viewing and filtering reports.
- Monitoring the designated PESO or TESDA official account is a read/administrative action.
- Creating, editing, or deleting an SK Chairman account are selected actions.
- Sending notifications, changing account details/password,
  testing notification services, and changing the theme are optional actions.

## LYDO button and control coverage matrix

The matrix maps LYDO screens and visible controls to the use cases. Form
fields, save/cancel buttons, modal controls, and filters are grouped with the
business action they support.

| LYDO screen            | Buttons and controls covered                                                                                                                                             | Diagram use case                                                                                                                                                                                                          |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| LYDO login             | Username, password, Log in, Forgot password, show/hide password                                                                                                          | Log in; Forgot password                                                                                                                                                                                                   |
| Login verification     | 6-digit OTP field, Verify and Continue, Resend Code, Cancel/Back to login                                                                                                | Verify login OTP; Resend login OTP; Log out                                                                                                                                                                               |
| Password recovery      | Username/email, Send Verification Code, OTP field, Verify password, Resend Code, new password, confirmation, Reset Password                                              | Forgot password; Verify password; Resend OTP; Reset password                                                                                                                                                              |
| Dashboard              | Statistics cards, charts, View Full Report, View All, opportunity links                                                                                                  | View administrator dashboard; Reports page                                                                                                                                                                                |
| Youth Profiles         | Search, barangay/gender/education/status filters, View Profile, Edit, Delete, Create Profile, Save, Cancel                                                               | Manage youth profiles                                                                                                                                                                                                     |
| Opportunities          | Search, type/status filters, Reset List                                                                                                                                  | View and filter opportunities                                                                                                                                                                                             |
| Matching               | Generate synchronization, view match factors, request match explanation                                                                                                  | Generate and review youth matches                                                                                                                                                                                         |
| Youth Eligibility      | Review age-based eligibility status and ending eligibility                                                                                                               | Manage youth eligibility status                                                                                                                                                                                           |
| Broadcast Notifications | Search broadcasts, create/send announcements, select recipients/groups, choose templates, delete broadcasts                                                              | Broadcast notifications or announcements                                                                                                                                                                                  |
| My Notifications       | View notifications received by LYDO, open notification details, Mark as Read                                                                                             | View personal LYDO notifications                                                                                                                                                                                          |
| Notification Templates | Message Templates, create, edit, delete, Save, Cancel                                                                                                                    | Manage broadcast notification templates                                                                                                                                                                                    |
| Reports                | Date range and profile filters, report analytics, and available report-file downloads                                                                                    | Reports page; Filter report data; Download report files                                                                                                                                                                    |
| Official Providers     | View provider documents and account information                                                                                                                         | Monitor official PESO and TESDA accounts                                                                                                                                                                                 |
| SK Chairman Management | Add/Create, assign barangay, Edit, Delete, Save, Cancel                                                                                                                  | Manage SK Chairman accounts                                                                                                                                                                                               |
| Account and role profile | Save personal details and LYDO office/role fields                                                                                                                         | Manage LYDO account and office profile                                                                                                                                                                                    |
| Security settings      | Enter current password, new password, confirm password, submit Change Password                                                                                           | Manage security settings; Change account password                                                                                                                                                                        |
| Settings page          | Profile tab with profile information and edit controls; Security, Notification, AI, Match Youth, and About tabs                                                       | Settings page; Manage profile settings; View profile information; Edit profile; Manage security settings; Change password; Manage notification settings; Manage AI and Match Youth settings; View About System |
| Help and support       | FAQ, guides, Contact Support, Submit support request, Back to Help Center                                                                                                    | View help and FAQ; Submit support request                                                                                                                                                                                 |
| Logout                 | Confirm Logout, Cancel                                                                                                                                                   | Log out                                                                                                                                                                                                                   |

## LYDO workflow

1. LYDO logs in using credentials and completes OTP verification when required.
2. If access is forgotten, LYDO requests a password-reset OTP, verifies it,
   and creates a new password.
3. LYDO views the dashboard and manages youth profiles.
4. LYDO monitors official PESO and TESDA provider accounts and documents.
5. LYDO creates or oversees job, training, and scholarship opportunities.
6. LYDO uses Broadcast Notifications to create announcements, select recipients,
   use templates when needed, send broadcasts, and manage broadcast records.
7. LYDO uses My Notifications to view received announcements and mark them as read.
8. LYDO generates reports and exports report or application data.
9. LYDO manages SK Chairman accounts, eligibility status,
   matching synchronization, notification settings, account details,
   help, and logout.
