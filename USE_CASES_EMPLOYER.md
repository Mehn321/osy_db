# Employer Use-Case Diagram

```mermaid
usecase-beta
direction LR
actor Employer
systemBoundary "Panaon Youth Portal"
    Signup("Register employer account")
    Login("Log in")
    Logout("Log out")
    Dashboard("View employer dashboard")
    Jobs("My job openings")
    Matching("Skills matching")
    Notifications("My notifications")
    MarkRead("Mark notification as read")
    Reports("Reports page")
    Account("Manage account")
    Help("View help and FAQ")
    Documents("Upload employer documents")
    OTP("Verify login OTP")
    ResendOTP("Resend login OTP")
    ForgotPassword("Forgot password")
    VerifyResetOTP("Verify password")
    ResendResetOTP("Resend OTP")
    ResetPassword("Reset password")
    Create("Create job opening")
    Edit("Edit job opening")
    Delete("Delete job opening")
    Status("Update opening status")
    SelectOpportunity("Select job opening")
    GenerateMatches("Generate matches")
    FilterMatches("Filter matches")
    ViewMatch("View matched youth")
    AcceptMatch("Accept match")
    RejectMatch("Reject match")
    BroadcastMatches("Notify matched youth")
    Applications("Review matched applicants")
    Search("Search and filter applicants")
    View("View applicant profile")
    Decide("Accept or reject applicant")
    FilterReports("Filter report data")
    ExportReports("Export report")
    Details("Update details")
    Password("Change password")
    SubmitSupport("Submit support request")
end
Signup ..> : include Documents
Login ..> : extend OTP
Login ..> : extend ResendOTP
Login ..> : extend ForgotPassword
ForgotPassword ..> : include VerifyResetOTP
ForgotPassword ..> : extend ResendResetOTP
VerifyResetOTP ..> : include ResetPassword
Jobs ..> : extend Create
Jobs ..> : extend Edit
Jobs ..> : extend Delete
Jobs ..> : extend Status
Matching ..> : include SelectOpportunity
Matching ..> : include GenerateMatches
Matching ..> : include FilterMatches
Matching ..> : include ViewMatch
Matching ..> : include Applications
Matching ..> : extend AcceptMatch
Matching ..> : extend RejectMatch
Matching ..> : extend BroadcastMatches
Applications ..> : include Search
Applications ..> : include View
Applications ..> : extend Decide
Notifications ..> : extend MarkRead
Reports ..> : include FilterReports
Reports ..> : extend ExportReports
Account ..> : extend Details
Account ..> : extend Password
Help ..> : extend SubmitSupport
Employer --> Signup
Employer --> Login
Employer --> Logout
Employer --> Dashboard
Employer --> Jobs
Employer --> Matching
Employer --> Notifications
Employer --> Reports
Employer --> Account
Employer --> Help
```

## Button coverage

| Screen | Controls covered |
|---|---|
| Registration | Business details, document upload, Submit, verification |
| Login and recovery | Username, password, Log in, login OTP, Resend, Forgot Password, password-reset OTP, Verify, Reset Password, Log out |
| Job openings | Create, Edit, Delete, status, Save, Cancel |
| Skills matching | Select job opening, Generate matches, filter matches, view matched youth, Accept, Reject, Notify matched youth |
| Matched applicants | Search and filter applicants, View Profile, Accept, Reject |
| Notifications | View notifications, Mark as read |
| Reports | Filter report data, View/Generate, Export |
| Account and help | Save details, Change password, FAQ, Contact Support, Submit support request |
