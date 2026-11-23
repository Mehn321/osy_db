# Public Visitor Use-Case Diagram

```mermaid
usecase-beta
direction LR
actor Visitor
systemBoundary "Panaon Youth Portal"
    Landing("View landing page")
    About("Read about the portal")
    Legal("Read privacy policy and terms")
    YouthSignup("Register as youth")
    YouthVerify("Verify youth signup")
    Login("Open role-specific login")
end
Landing ..> : extend About
YouthSignup ..> : include YouthVerify
Visitor --> Landing
Visitor --> Legal
Visitor --> YouthSignup
Visitor --> Login
```

## Button coverage

| Screen | Controls covered |
|---|---|
| Public pages | Home, About, Privacy Policy, Terms of Service |
| Help and information | Public information, help links, privacy, terms, and role-specific login links |
| Youth registration | Registration fields, supporting documents, Submit, verification |
| Role-specific login | Open the Youth, LYDO, SK Chairman, PESO, or TESDA login page |

Public provider registration is closed. PESO and TESDA are designated official accounts provisioned for their respective roles.
