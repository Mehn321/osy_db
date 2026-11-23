# Youth Use-Case Diagram

```mermaid
usecase-beta
direction LR
actor Youth
systemBoundary "Panaon Youth Portal"
    Signup("Register youth account")
    VerifySignup("Verify email or phone")
    Login("Log in")
    RememberLogin("Stay signed in for up to 90 days")
    VerifyLoginOTP("Verify login OTP")
    ResendLoginOTP("Resend login OTP")
    ForgotPassword("Forgot password")
    VerifyResetOTP("Verify password-reset OTP")
    ResendResetOTP("Resend password-reset OTP")
    ResetPassword("Reset password")
    Dashboard("View youth dashboard")
    Profile("Manage own youth profile")
    ViewVerification("View verification and eligibility status")
    ViewProfileInformation("View profile information")
    EditProfileInformation("Edit profile information")
    BrowseOpp("Browse jobs, training and scholarships")
    PreviewMatch("View local job match preview")
    Apply("Apply to an opportunity")
    MatchStatus("View application and match status")
    MatchFactors("View match factors")
    Eligibility("Check youth eligibility status")
    Notifications("View notifications")
    MarkRead("Mark notification as read")
    Push("Manage browser push subscription")
    Help("View help and FAQ")
    SubmitSupport("Submit support request")
    Logout("Log out")
end
Signup ..> : include VerifySignup
Login ..> : extend VerifyLoginOTP
Login ..> : extend ResendLoginOTP
Login ..> : extend RememberLogin
ForgotPassword ..> : include VerifyResetOTP
ForgotPassword ..> : extend ResendResetOTP
VerifyResetOTP ..> : include ResetPassword
Profile ..> : extend ViewVerification
Profile ..> : extend ViewProfileInformation
Profile ..> : extend EditProfileInformation
BrowseOpp ..> : extend PreviewMatch
BrowseOpp ..> : extend Apply
Apply ..> : include Eligibility
Apply ..> : extend MatchStatus
MatchStatus ..> : extend MatchFactors
Notifications ..> : extend MarkRead
Help ..> : extend SubmitSupport
Youth --> Signup
Youth --> Login
Youth --> ForgotPassword
Youth --> Dashboard
Youth --> Profile
Youth --> BrowseOpp
Youth --> MatchStatus
Youth --> Notifications
Youth --> Push
Youth --> Help
Youth --> Logout
```

## Button coverage

| Screen | Controls covered |
|---|---|
| Registration | Youth details, documents, Submit, email or phone verification |
| Login and recovery | Log in, conditional login OTP, resend login OTP, forgot password, password-reset OTP, resend/reset |
| Help center | View role-specific guidance and submit a support request |
| Profile | View profile information and edit profile information |
| Verification | View profile registration, verification, and age eligibility status; submit corrections |
| Barangay transfer | Request a transfer to another barangay; follow pending transfer status |
| Opportunities | Browse, search, view details, view match preview, apply |
| Applications | View status and match factors |
| Notifications | View, open, mark as read, browser push subscription |
