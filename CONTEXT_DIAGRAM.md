# Panaon Youth Portal — Context Diagram

This Level-0 context diagram shows the system as one process with five
account-holding roles. The web application, matching logic, notification
workflows, and MySQL database are inside the system boundary.

```mermaid
%%{init: {'theme': 'base', 'themeVariables': {'primaryColor': '#ffffff', 'primaryTextColor': '#000000', 'primaryBorderColor': '#000000', 'lineColor': '#000000', 'secondaryColor': '#ffffff', 'tertiaryColor': '#ffffff'}}}%%
flowchart LR
    Youth["Youth"]
    Employer["Employer"]
    Provider["Training Provider"]
    System(("0<br/>PANAON YOUTH PORTAL"))
    LYDO["LYDO"]
    SK["SK Chairman"]
    Email["Brevo Email API"]
    SMS["Semaphore SMS API"]
    Push["Web Push<br/>VAPID"]
    Gemini["Gemini API"]

    Youth -- "Registration details" --> System
    Youth -- "Login credentials" --> System
    Youth -- "Profile updates" --> System
    Youth -- "Applications and match inquiries" --> System
    Youth -- "Notification actions" --> System
    Youth -- "Email or phone verification codes" --> System
    System -- "Verification status" --> Youth
    System -- "Verified profile" --> Youth
    System -- "Matched opportunities" --> Youth
    System -- "Applications and notifications" --> Youth

    Employer -- "PESO official-account credentials" --> System
    Employer -- "Organization profile" --> System
    Employer -- "Job postings" --> System
    Employer -- "Applicant decisions" --> System
    Employer -- "Provider notifications" --> System
    System -- "Dashboard, listings, applicants, reports" --> Employer
    System -- "Notifications" --> Employer

    Provider -- "TESDA official-account credentials" --> System
    Provider -- "Organization profile" --> System
    Provider -- "Training program details" --> System
    Provider -- "Applicant decisions" --> System
    Provider -- "Provider notifications" --> System
    System -- "Dashboard, programs, applicants, reports" --> Provider
    System -- "Notifications" --> Provider

    LYDO -- "Login credentials" --> System
    LYDO -- "Youth and SK account administration" --> System
    LYDO -- "Municipal opportunity postings and scholarships" --> System
    LYDO -- "Notifications" --> System
    LYDO -- "Report and matching requests" --> System
    LYDO -- "System and Gemini settings" --> System
    LYDO -- "Provider approvals and training completion decisions" --> System
    System -- "Youth registry, opportunities, matches" --> LYDO
    System -- "Providers, SK accounts, reports" --> LYDO
    System -- "Notifications and system outputs" --> LYDO

    SK -- "Login credentials" --> System
    SK -- "Barangay youth profile updates" --> System
    SK -- "Barangay verification decisions" --> System
    SK -- "Profile transfer requests" --> System
    System -- "Scoped youth registry and dashboard" --> SK
    System -- "Scoped verification status and notifications" --> SK

    System -- "Email payloads and attachments" --> Email
    Email -- "Delivery status" --> System
    System -- "SMS payloads and delivery links" --> SMS
    SMS -- "Delivery status" --> System
    System -- "Push payloads and notification links" --> Push
    Push -- "Subscription and delivery status" --> System
    System -- "Grouped profile-opportunity context" --> Gemini
    Gemini -- "Semantic equivalents and match explanations" --> System

    style System fill:#ffffff,stroke:#000000,stroke-width:2px
    style Youth fill:#ffffff,stroke:#000000,stroke-width:1px
    style SK fill:#ffffff,stroke:#000000,stroke-width:1px
    style LYDO fill:#ffffff,stroke:#000000,stroke-width:1px
    style Employer fill:#ffffff,stroke:#000000,stroke-width:1px
    style Provider fill:#ffffff,stroke:#000000,stroke-width:1px
```
