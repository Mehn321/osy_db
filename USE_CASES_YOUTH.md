# Youth Member Use-Case Diagram

```mermaid
usecase-beta
direction LR
actor Youth
systemBoundary "Panaon Youth Portal"
    Signup("Register youth account")
    VerifySignup("Verify signup")
    Login("Log in")
    OTP("Verify login OTP")
    ResendOTP("Resend login OTP")
    ForgotPassword("Forgot password")
    VerifyOTP("Verify password")
    ResendResetOTP("Resend OTP")
    ResetPassword("Reset password")
    Logout("Log out")
    Dashboard("View personal dashboard")
    Profile("Manage my profile")
    View("View profile")
    Edit("Edit profile")
    Save("Save changes")
    Opportunities("Browse opportunities")
    Search("Search and filter")
    Details("View opportunity details")
    Apply("Apply to opportunity")
    Notifications("View notifications")
    MarkRead("Mark as read")
    Account("Manage account")
    EditAccount("Edit account details")
    SaveAccount("Save account changes")
    Password("Change password")
    Help("View help and contact support")
    Send("Submit support request")
end
Signup ..> : include VerifySignup
Login ..> : include OTP
Login ..> : extend ResendOTP
Login ..> : extend ForgotPassword
ForgotPassword ..> : include VerifyOTP
ForgotPassword ..> : extend ResendResetOTP
VerifyOTP ..> : include ResetPassword
Profile ..> : include View
Profile ..> : extend Edit
Edit ..> : include Save
Opportunities ..> : include Search
Opportunities ..> : include Details
Details ..> : extend Apply
Notifications ..> : extend MarkRead
Account ..> : extend EditAccount
Account ..> : extend Password
EditAccount ..> : include SaveAccount
Help ..> : extend Send
Youth --> Signup
Youth --> Login
Youth --> Logout
Youth --> Dashboard
Youth --> Profile
Youth --> Opportunities
Youth --> Notifications
Youth --> Account
Youth --> Help
```

## Button coverage

| Screen             | Controls covered                                                                                             |
| ------------------ | ------------------------------------------------------------------------------------------------------------ |
| Registration       | Registration fields, document upload, Submit, OTP/verification                                               |
| Login and recovery | Login, Forgot Password, login OTP, Resend Code, password-reset OTP, Verify Code, Resend Code, Reset Password, Log out |
| Profile            | View, Edit, Save Changes, Cancel                                                                             |
| Opportunities      | Search, filters, View Details, Apply                                                                         |
| Notifications      | Open notification, Mark as read                                                                              |
| Account and help   | Edit account details, Save changes, Change password, Contact Support, Submit                                 |
