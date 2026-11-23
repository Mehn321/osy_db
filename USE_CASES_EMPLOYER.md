# PESO / Employer Use-Case Diagram

```mermaid
usecase-beta
direction LR
actor PESO
systemBoundary "Panaon Youth Portal"
    Login("Log in to official PESO account")
    RememberLogin("Stay signed in for up to 90 days")
    VerifyLoginOTP("Verify login OTP")
    ResendLoginOTP("Resend login OTP")
    ForgotPassword("Forgot password")
    VerifyResetOTP("Verify password-reset OTP")
    ResendResetOTP("Resend password-reset OTP")
    ResetPassword("Reset password")
    Dashboard("View PESO dashboard")
    Jobs("Manage job openings")
    CreateJob("Create job opening")
    EditJob("Edit job opening")
    CloseJob("Close job opening")
    ViewApplicants("Review job applicants")
    SearchApplicants("Search and filter applicants")
    ViewApplicant("View applicant profile")
    UpdateStatus("Update application status")
    Matching("View matches")
    ViewFactors("View match factors")
    NotifyApplicants("Notify eligible applicants")
    Reports("View provider reports")
    FilterReports("Filter reports by date and status")
    DownloadReports("Download report files")
    Notifications("View notifications")
    MarkRead("Mark notifications as read")
    RoleProfile("Manage PESO office account profile")
    ChangePassword("Change account password")
    Help("View help and FAQ")
    SubmitSupport("Submit support request")
    Logout("Log out")
end
Login ..> : extend VerifyLoginOTP
Login ..> : extend ResendLoginOTP
Login ..> : extend RememberLogin
ForgotPassword ..> : include VerifyResetOTP
ForgotPassword ..> : extend ResendResetOTP
VerifyResetOTP ..> : include ResetPassword
RoleProfile ..> : extend ChangePassword
Jobs ..> : extend CreateJob
Jobs ..> : extend EditJob
Jobs ..> : extend CloseJob
ViewApplicants ..> : extend SearchApplicants
ViewApplicants ..> : extend ViewApplicant
ViewApplicants ..> : extend UpdateStatus
ViewApplicants ..> : extend NotifyApplicants
Matching ..> : extend ViewFactors
Notifications ..> : extend MarkRead
Reports ..> : extend FilterReports
Reports ..> : extend DownloadReports
Help ..> : extend SubmitSupport
PESO --> Login
PESO --> ForgotPassword
PESO --> Dashboard
PESO --> Jobs
PESO --> ViewApplicants
PESO --> Matching
PESO --> Reports
PESO --> Notifications
PESO --> RoleProfile
PESO --> Help
PESO --> Logout
```

## Button coverage

| Screen | Controls covered |
|---|---|
| Login and account | Official PESO login, conditional login OTP, resend OTP, forgot password, password-reset OTP, temporary-password reset, Log out |
| Office profile | Update office information and account details; change password |
| Job openings | Create, Edit, Close, Save, Cancel |
| Applicants and matching | Search applicants, view profile, view match factors, update status |
| Notifications | View notifications, mark as read, notify eligible applicants |
| Reports | Filter report data by date, posting status, and application status, then download the available report files |
| Help center | View FAQ/guides and submit a support request |
