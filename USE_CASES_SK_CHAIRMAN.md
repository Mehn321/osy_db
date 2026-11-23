# SK Chairman Use-Case Diagram

```mermaid
usecase-beta
direction LR
actor SKChairman
systemBoundary "Panaon Youth Portal"
    Login("Log in")
    RememberLogin("Stay signed in for up to 90 days")
    VerifyLoginOTP("Verify login OTP")
    ResendLoginOTP("Resend login OTP")
    ForgotPassword("Forgot password")
    VerifyResetOTP("Verify password-reset OTP")
    ResendResetOTP("Resend password-reset OTP")
    ResetPassword("Reset password")
    Dashboard("View barangay dashboard")
    Registry("View barangay youth registry")
    SearchYouth("Search and filter youth")
    ViewProfile("View authorized youth profile")
    EditProfile("Edit youth profile")
    Review("Review youth profile")
    Verify("Verify youth registration")
    Eligibility("Apply or view youth eligibility status")
    Transfer("Review barangay transfer")
    Reports("View barangay youth reports")
    FilterReports("Filter reports for assigned barangay")
    DownloadReports("Download report files")
    Notifications("View notifications")
    MarkRead("Mark notification as read")
    RoleProfile("Manage SK office account profile")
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
Registry ..> : include SearchYouth
Registry ..> : include ViewProfile
Registry ..> : extend EditProfile
Review ..> : extend Verify
Review ..> : extend Eligibility
Registry ..> : extend Transfer
Reports ..> : extend FilterReports
Reports ..> : extend DownloadReports
Notifications ..> : extend MarkRead
Help ..> : extend SubmitSupport
SKChairman --> Login
SKChairman --> ForgotPassword
SKChairman --> Dashboard
SKChairman --> Registry
SKChairman --> Review
SKChairman --> Notifications
SKChairman --> Reports
SKChairman --> RoleProfile
SKChairman --> Help
SKChairman --> Logout
```

## Button coverage

| Screen             | Controls covered                                                                                         |
| ------------------ | -------------------------------------------------------------------------------------------------------- |
| Login and recovery | Log in, conditional login OTP, resend OTP, forgot password, password-reset OTP, temporary-password reset |
| Dashboard          | Barangay statistics and registry activity                                                                |
| Barangay registry  | Barangay-scoped search, filters, View Profile, Add/Encode, Edit                                          |
| Youth review       | View profile and documents, verify or request correction                                                 |
| Barangay transfer  | Review incoming transfer requests within the assigned barangay                                          |
| Eligibility        | Review `Youth Eligibility Ended` status                                                                  |
| Reports            | Filter barangay report data, then download the available report files                                    |
| Notifications      | Open notification and mark as read                                                                       |
| Help center        | View FAQ/guides and submit a support request                                                             |
