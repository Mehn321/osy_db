# Training Provider / TESDA Use-Case Diagram

```mermaid
usecase-beta
direction LR
actor TESDA
systemBoundary "Panaon Youth Portal"
    Login("Log in to official TESDA account")
    RememberLogin("Stay signed in for up to 90 days")
    VerifyLoginOTP("Verify login OTP")
    ResendLoginOTP("Resend login OTP")
    ForgotPassword("Forgot password")
    VerifyResetOTP("Verify password-reset OTP")
    ResendResetOTP("Resend password-reset OTP")
    ResetPassword("Reset password")
    Dashboard("View TESDA dashboard")
    Programs("Manage vocational training programs")
    CreateProgram("Create training program")
    EditProgram("Edit training program")
    CloseProgram("Close training program")
    Applicants("Review program applicants")
    SearchApplicants("Search and filter applicants")
    ViewApplicant("View applicant profile")
    TrainingStatus("Update training status")
    NotifyApplicants("Notify eligible applicants")
    Reports("View provider reports")
    FilterReports("Filter reports by date and status")
    DownloadReports("Download report files")
    Notifications("View notifications")
    MarkRead("Mark notification as read")
    RoleProfile("Manage TESDA office account profile")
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
Programs ..> : extend CreateProgram
Programs ..> : extend EditProgram
Programs ..> : extend CloseProgram
Applicants ..> : extend SearchApplicants
Applicants ..> : extend ViewApplicant
Applicants ..> : extend TrainingStatus
Applicants ..> : extend NotifyApplicants
Notifications ..> : extend MarkRead
Reports ..> : extend FilterReports
Reports ..> : extend DownloadReports
Help ..> : extend SubmitSupport
TESDA --> Login
TESDA --> ForgotPassword
TESDA --> Dashboard
TESDA --> Programs
TESDA --> Applicants
TESDA --> Reports
TESDA --> Notifications
TESDA --> RoleProfile
TESDA --> Help
TESDA --> Logout
```

## Button coverage

| Screen | Controls covered |
|---|---|
| Login and account | Official TESDA login, conditional login OTP, resend OTP, forgot password, password-reset OTP, temporary-password reset, Log out |
| Office profile | Update office information and account details; change password |
| Training programs | Create, Edit, Close, Save, Cancel |
| Applicants | Search applicants, view profile, update training lifecycle status |
| Communications | View notifications, mark as read, notify eligible applicants |
| Reports | Filter report data by date, posting status, and application status, then download the available report files |
| Help center | View FAQ/guides and submit a support request |
