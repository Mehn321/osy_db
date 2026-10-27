# Training Provider Use-Case Diagram

```mermaid
usecase-beta
direction LR
actor TrainingProvider
systemBoundary "Panaon Youth Portal"
    Signup("Register provider account")
    Login("Log in")
    Logout("Log out")
    Dashboard("View provider dashboard")
    Programs("My training programs")
    Applications("Program applicants")
    Notifications("My notifications")
    Reports("Reports page")
    Account("Manage account")
    Help("View help and FAQ")
    Documents("Upload provider documents")
    OTP("Verify login OTP")
    ResendOTP("Resend login OTP")
    ForgotPassword("Forgot password")
    VerifyResetOTP("Verify password")
    ResendResetOTP("Resend OTP")
    ResetPassword("Reset password")
    Create("Create training program")
    Edit("Edit training program")
    Delete("Delete training program")
    Status("Update program status")
    Select("Select training program")
    Search("Search and filter applicants")
    View("View applicant profile")
    Decide("Accept or reject applicant")
    NotifyApplicants("Notify applicants")
    Audience("Select recipients")
    Message("Write message")
    Send("Send update")
    MarkRead("Mark notification as read")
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
Programs ..> : extend Create
Programs ..> : extend Edit
Programs ..> : extend Delete
Programs ..> : extend Status
Applications ..> : include Select
Applications ..> : include Search
Applications ..> : include View
Applications ..> : extend Decide
Applications ..> : extend NotifyApplicants
NotifyApplicants ..> : include Audience
NotifyApplicants ..> : include Message
NotifyApplicants ..> : include Send
Notifications ..> : extend MarkRead
Reports ..> : include FilterReports
Reports ..> : extend ExportReports
Account ..> : extend Details
Account ..> : extend Password
Help ..> : extend SubmitSupport
TrainingProvider --> Signup
TrainingProvider --> Login
TrainingProvider --> Logout
TrainingProvider --> Dashboard
TrainingProvider --> Programs
TrainingProvider --> Applications
TrainingProvider --> Notifications
TrainingProvider --> Reports
TrainingProvider --> Account
TrainingProvider --> Help
```

## Button coverage

| Screen | Controls covered |
|---|---|
| Registration | Organization details, document upload, Submit, verification |
| Login and recovery | Username, password, Log in, login OTP, Resend, Forgot Password, password-reset OTP, Verify, Reset Password, Log out |
| Training programs | Create, Edit, Delete, status, Save, Cancel |
| Program applicants | Program selector, Search, status filter, View Profile, Accept, Reject, recipient selection, message composition, Send update |
| Notifications | View notifications, Mark as read |
| Reports | Filter report data, View/Generate, Export |
| Account and help | Save details, Change password, FAQ, Contact Support, Submit support request |
