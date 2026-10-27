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

## LYDO use-case diagram

The diagram uses Mermaid's native `usecase-beta` UML notation:

- The LYDO is represented by a native stickman actor.
- Use cases are rendered using Mermaid's native use-case shape.
- `<<include>>` means the behavior is required as part of the base use case.
- `<<extend>>` means the behavior is optional or conditional.

```mermaid
usecase-beta
direction LR
actor LYDO
systemBoundary "Panaon Youth Portal"
    Login("Log in")
    LoginOTP("Verify login OTP")
    ResendLoginOTP("Resend login OTP")
    ForgotPassword("Forgot password")
    VerifyResetOTP("Verify password")
    ResendResetOTP("Resend OTP")
    ResetPassword("Reset password")
    Logout("Log out")
    Dashboard("View administrator dashboard")
    Profiles("Manage youth profiles")
    SearchProfiles("Search and filter youth profiles")
    ViewProfile("View youth profile details")
    CreateProfile("Create youth profile")
    EditProfile("Edit youth profile")
    DeleteProfile("Delete youth profile")
    Registry("View member registry")
    Opportunities("Manage opportunities")
    ViewOpportunities("View and filter opportunities")
    Notifications("Manage notifications")
    SearchNotifications("Search notifications")
    ViewNotifications("View notifications")
    CreateNotification("Create notification")
    SelectRecipients("Select notification recipients")
    ChooseTemplate("Choose notification template")
    SendNotification("Send or broadcast notification")
    DeleteNotification("Delete notification")
    MarkRead("Mark notification as read")
    Templates("Manage notification templates")
    CreateEditTemplate("Create or edit template")
    DeleteTemplate("Delete template")
    Reports("Reports page")
    GenerateReports("Generate reports")
    FilterReports("Filter report data")
    ExportReports("Export report data")
    ExportApplications("Export applications")
    ProviderManagement("Manage provider accounts")
    ViewProviderDocument("View provider documents")
    ApproveProvider("Approve provider")
    DeclineProvider("Decline provider")
    SKManagement("Manage SK Chairman accounts")
    CreateSK("Create SK Chairman account")
    AssignBarangay("Assign barangay")
    EditSK("Edit SK Chairman account")
    DeleteSK("Delete SK Chairman account")
    Messages("Manage messages and support")
    ViewMessages("View messages")
    SendMessage("Send message")
    ContactSupport("Contact support")
    Account("Manage account")
    UpdateDetails("Update personal details")
    ChangePassword("Change password")
    SettingsPage("Settings page")
    ProfileSettings("Manage profile settings")
    SecuritySettings("Manage security settings")
    NotificationSettings("Manage notification settings")
    SmsApiKey("Enter SMS API key/token")
    EmailApiKey("Enter email API key/token")
    TestNotification("Test email or SMS configuration")
    AIServices("Manage AI services")
    MatchYouth("Match youth")
    Appearance("Manage appearance")
    AboutSystem("View about system")
    Help("View help and FAQ")
    SubmitSupport("Submit support request")
end

LYDO --> Login
LYDO --> Logout
LYDO --> Dashboard
LYDO --> Profiles
LYDO --> Registry
LYDO --> Opportunities
LYDO --> Notifications
LYDO --> Reports
LYDO --> ProviderManagement
LYDO --> SKManagement
LYDO --> Messages
LYDO --> Account
LYDO --> SettingsPage
LYDO --> Help

Login ..> : include LoginOTP
Login ..> : extend ResendLoginOTP
Login ..> : extend ForgotPassword
ForgotPassword ..> : include VerifyResetOTP
ForgotPassword ..> : extend ResendResetOTP
VerifyResetOTP ..> : include ResetPassword
Profiles ..> : include SearchProfiles
Profiles ..> : include ViewProfile
Profiles ..> : extend CreateProfile
Profiles ..> : extend EditProfile
Profiles ..> : extend DeleteProfile
Opportunities ..> : include ViewOpportunities
Notifications ..> : include SearchNotifications
Notifications ..> : include ViewNotifications
Notifications ..> : extend CreateNotification
CreateNotification ..> : include SelectRecipients
CreateNotification ..> : extend ChooseTemplate
CreateNotification ..> : include SendNotification
Notifications ..> : extend DeleteNotification
Notifications ..> : extend MarkRead
Notifications ..> : extend Templates
Templates ..> : extend CreateEditTemplate
Templates ..> : extend DeleteTemplate
Reports ..> : include GenerateReports
Reports ..> : include FilterReports
Reports ..> : extend ExportReports
Reports ..> : extend ExportApplications
ProviderManagement ..> : include ViewProviderDocument
ProviderManagement ..> : extend ApproveProvider
ProviderManagement ..> : extend DeclineProvider
SKManagement ..> : extend CreateSK
CreateSK ..> : include AssignBarangay
SKManagement ..> : extend EditSK
SKManagement ..> : extend DeleteSK
Messages ..> : include ViewMessages
Messages ..> : extend SendMessage
Messages ..> : extend ContactSupport
Account ..> : extend UpdateDetails
Account ..> : extend ChangePassword
SettingsPage ..> : include ProfileSettings
SettingsPage ..> : include SecuritySettings
SettingsPage ..> : include NotificationSettings
SettingsPage ..> : include AIServices
SettingsPage ..> : include Appearance
SettingsPage ..> : include AboutSystem
NotificationSettings ..> : include SmsApiKey
NotificationSettings ..> : include EmailApiKey
NotificationSettings ..> : extend TestNotification
AIServices ..> : include MatchYouth
Help ..> : extend SubmitSupport
```

## Relationship rationale

### `<<include>>` relationships

These are required parts of the parent use case:

- **Forgot password** sends an OTP and includes verifying the OTP. Resending an
  OTP is optional, and resetting the password follows successful verification.
- **Manage youth profiles** includes searching/filtering and viewing profiles.
- **Manage opportunities** includes viewing and filtering available
  opportunities.
- **Create notification** includes selecting recipients and sending the
  notification.
- **Reports page** includes generating and filtering report data.
- **Create SK Chairman account** includes assigning a barangay.
- **Settings page** includes profile, security, notification, AI services,
  appearance, Match Youth, and About System sections.

### `<<extend>>` relationships

These are optional, conditional, or action-specific behaviors:

- **Log in** includes **Verify login OTP** when login verification is required.
- **Log in** extends to **Resend login OTP** when the LYDO requests another
  verification code.
- Resending an OTP is optional during login verification.
- Password-reset OTP verification and resending the reset OTP are recovery
  flow steps that are conditional on the selected recovery path.
- Creating, editing, and deleting profiles are selected management actions.
- Creating, templating, deleting, and marking notifications as read are
  optional notification actions.
- Exporting reports or applications is optional after viewing reports.
- Approving or declining a provider is a selected decision.
- Creating, editing, or deleting an SK Chairman account are selected actions.
- Sending messages, contacting support, changing account details/password,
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
| Member Registry        | Search, filters, View Profile, Edit member, Save status, Cancel                                                                                                          | View member registry; Manage youth profiles                                                                                                                                                                               |
| Opportunities          | Search, type/status filters, Reset List                                                                                                                                  | View and filter opportunities                                                                                                                                                                                             |
| Notifications          | Search, Send New Notification, recipients/groups, title/message, delivery options, Send/Broadcast, Delete                                                                | Manage notifications                                                                                                                                                                                                      |
| Notification Templates | Message Templates, create, edit, delete, Save, Cancel                                                                                                                    | Manage notification templates                                                                                                                                                                                             |
| Reports                | Report filters, View/Generate, CSV/export actions                                                                                                                        | Reports page                                                                                                                                                                                                              |
| Application exports    | Status filters and Export Applications                                                                                                                                   | Export applications                                                                                                                                                                                                       |
| Provider Approvals     | View document, remark, Approve, Decline                                                                                                                                  | Manage provider accounts                                                                                                                                                                                                  |
| SK Chairman Management | Add/Create, assign barangay, Edit, Delete, Save, Cancel                                                                                                                  | Manage SK Chairman accounts                                                                                                                                                                                               |
| Messages               | Recipient, subject, message, Send                                                                                                                                        | Manage messages and support                                                                                                                                                                                               |
| Account                | Save personal details, Change password                                                                                                                                   | Manage account                                                                                                                                                                                                            |
| Settings page          | Profile, security, notification settings, SMS API key/token, email API key/token, AI services, Match Youth, appearance/theme, About System, Save Changes, test email/SMS | Settings page; Manage profile settings; Manage security settings; Manage notification settings; Enter SMS API key/token; Enter email API key/token; Manage AI services; Match youth; Manage appearance; View about system |
| Help and support       | FAQ, guides, Contact Support, Submit support request, Back to Help Center                                                                                                    | View help and FAQ; Submit support request                                                                                                                                                                                 |
| Logout                 | Confirm Logout, Cancel                                                                                                                                                   | Log out                                                                                                                                                                                                                   |

## LYDO workflow

1. LYDO logs in using credentials and completes OTP verification when required.
2. If access is forgotten, LYDO requests a password-reset OTP, verifies it,
   and creates a new password.
3. LYDO views the dashboard and manages youth profiles and the member registry.
4. LYDO reviews provider documents and approves or declines provider accounts.
5. LYDO views and filters available opportunities.
6. LYDO creates notifications, selects recipients, uses templates when needed,
   sends notifications, and manages notification records.
7. LYDO generates reports and exports report or application data.
8. LYDO manages SK Chairman accounts, messages, settings, account details,
   help, and logout.
