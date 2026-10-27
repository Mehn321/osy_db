# SK Chairman Use-Case Diagram

```mermaid
usecase-beta
direction LR
actor SK
systemBoundary "Panaon Youth Portal"
    Login("Log in")
    OTP("Verify login OTP")
    ResendOTP("Resend login OTP")
    ForgotPassword("Forgot password")
    VerifyResetOTP("Verify password")
    ResendResetOTP("Resend OTP")
    ResetPassword("Reset password")
    Logout("Log out")
    Dashboard("View barangay dashboard")
    Registry("Manage barangay youth registry")
    Search("Search and filter youth")
    View("View youth profile")
    Create("Encode youth profile")
    Edit("Edit youth profile")
    Verify("Verify youth registration")
    Approve("Approve youth")
    Return("Return for correction")
    Reject("Reject youth")
    Reports("View and export reports")
    FilterReports("Filter report data")
    ExportReports("Export reports")
    Notifications("View notifications")
    MarkRead("Mark notification as read")
    Account("Manage account")
    Details("Update personal details")
    Password("Change password")
    Help("View help and contact support")
    Send("Submit support request")
end
Login ..> : include OTP
Login ..> : extend ResendOTP
Login ..> : extend ForgotPassword
ForgotPassword ..> : include VerifyResetOTP
ForgotPassword ..> : extend ResendResetOTP
VerifyResetOTP ..> : include ResetPassword
Registry ..> : include Search
Registry ..> : include View
Registry ..> : extend Create
Registry ..> : extend Edit
Verify ..> : extend Approve
Verify ..> : extend Return
Verify ..> : extend Reject
Reports ..> : include FilterReports
Reports ..> : extend ExportReports
Notifications ..> : extend MarkRead
Account ..> : extend Details
Account ..> : extend Password
Help ..> : extend Send
SK --> Login
SK --> Logout
SK --> Dashboard
SK --> Registry
SK --> Verify
SK --> Reports
SK --> Notifications
SK --> Account
SK --> Help
```

## Button coverage

| Screen | Controls covered |
|---|---|
| Login and recovery | Username, password, Log in, login OTP, Resend, Forgot Password, password-reset OTP, Verify, Reset Password |
| Dashboard | Statistics cards and barangay registry link |
| Barangay registry | Search, filters, View Profile, Add/Encode, Edit, Save, Cancel |
| Youth verification | View submission, Approve, Return for Correction, Reject, remark, Submit |
| Reports | Filters, View/Generate, Export |
| Notifications | Open notification, Mark as read |
| Account, logout, and help | Save details, Change password, Log out, Contact Support, Submit |
