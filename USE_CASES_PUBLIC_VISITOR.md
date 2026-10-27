# Public Visitor Use-Case Diagram

```mermaid
usecase-beta
direction LR
actor Visitor
systemBoundary "Panaon Youth Portal"
    Landing("View landing page")
    About("Read about the portal")
    Legal("Read privacy policy and terms")
    Help("View help and FAQ")
    Contact("Contact support")
    YouthSignup("Register as youth")
    YouthVerify("Verify youth signup")
    ProviderSignup("Register as employer or provider")
    Documents("Upload registration documents")
    Login("Open role-specific login")
    LoginOTP("Verify login OTP")
    ResendLoginOTP("Resend login OTP")
    ForgotPassword("Forgot password")
    VerifyResetOTP("Verify password")
    ResendResetOTP("Resend OTP")
    ResetPassword("Reset password")
    Logout("Log out")
end
Landing ..> : extend About
Help ..> : extend Contact
YouthSignup ..> : include YouthVerify
ProviderSignup ..> : include Documents
Login ..> : include LoginOTP
Login ..> : extend ResendLoginOTP
Login ..> : extend ForgotPassword
ForgotPassword ..> : include VerifyResetOTP
ForgotPassword ..> : extend ResendResetOTP
VerifyResetOTP ..> : include ResetPassword
Visitor --> Landing
Visitor --> Legal
Visitor --> Help
Visitor --> YouthSignup
Visitor --> ProviderSignup
Visitor --> Login
Visitor --> ForgotPassword
Visitor --> Logout
```

## Button coverage

| Screen | Controls covered |
|---|---|
| Public pages | Home, About, Privacy Policy, Terms of Service |
| Help and support | FAQ, Contact Support, Submit |
| Youth registration | Registration fields, document upload, Submit, OTP |
| Provider registration | Organization fields, document/proof upload, Submit |
| Login, recovery, and logout | Role-specific login, login OTP, Resend, Forgot Password, password-reset OTP, Verify, Reset Password, Log out |
