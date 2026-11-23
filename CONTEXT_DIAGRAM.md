# Panaon Youth Portal — Context Diagram

This Level-0 context diagram shows the system as one process with five
account-holding roles. The web application, matching logic, and MySQL database
are inside the system boundary.

```mermaid
%%{init: {'theme': 'base', 'themeVariables': {'primaryColor': '#ffffff', 'primaryTextColor': '#000000', 'primaryBorderColor': '#000000', 'lineColor': '#000000', 'secondaryColor': '#ffffff', 'tertiaryColor': '#ffffff'}}}%%
flowchart LR
    Youth["Youth"]
    Employer["Employer"]
    Provider["Training Provider"]
    System(("0<br/>PANAON YOUTH PORTAL"))
    LYDO["LYDO"]
    SK["SK Chairman"]
    Email["Email Service"]
    SMS["SMS Service"]
    Push["Push Service"]
    Gemini["Gemini API"]

    Youth -- "Registration details" --> System
    Youth -- "Login credentials" --> System
    Youth -- "Profile updates" --> System
    Youth -- "Applications and match inquiries" --> System
    Youth -- "Notification actions" --> System
    System -- "Verification status" --> Youth
    System -- "Verified profile" --> Youth
    System -- "Matched opportunities" --> Youth
    System -- "Applications and notifications" --> Youth

    Employer -- "Official PESO account credentials" --> System
    Employer -- "Organization profile" --> System
    Employer -- "Job postings" --> System
    Employer -- "Applicant decisions" --> System
    Employer -- "Provider notifications" --> System
    System -- "Dashboard, listings, applicants, reports" --> Employer
    System -- "Notifications" --> Employer

    Provider -- "Official TESDA account credentials" --> System
    Provider -- "Organization profile" --> System
    Provider -- "Training program details" --> System
    Provider -- "Applicant decisions" --> System
    Provider -- "Provider notifications" --> System
    System -- "Dashboard, programs, applicants, reports" --> Provider
    System -- "Notifications" --> Provider

    LYDO -- "Login credentials" --> System
    LYDO -- "Youth and SK account administration" --> System
    LYDO -- "Municipal opportunity postings" --> System
    LYDO -- "Notifications" --> System
    LYDO -- "Report and matching requests" --> System
    LYDO -- "System and Gemini settings" --> System
    System -- "Youth registry, opportunities, matches" --> LYDO
    System -- "Providers, SK accounts, reports" --> LYDO
    System -- "Notifications and system outputs" --> LYDO

    SK -- "Login credentials" --> System
    SK -- "Youth profile updates" --> System
    SK -- "Barangay verification decisions" --> System
    SK -- "Profile transfer requests" --> System
    System -- "Scoped youth registry and dashboard" --> SK
    System -- "Verification status and notifications" --> SK

    System -- "Email payloads" --> Email
    Email -- "Delivery status" --> System
    System -- "SMS payloads" --> SMS
    SMS -- "Delivery status" --> System
    System -- "Push payloads" --> Push
    Push -- "Subscription and delivery status" --> System
    System -- "Profile-opportunity context" --> Gemini
    Gemini -- "Semantic equivalents and match insight" --> System

    style System fill:#ffffff,stroke:#000000,stroke-width:2px
    style Youth fill:#ffffff,stroke:#000000,stroke-width:1px
    style SK fill:#ffffff,stroke:#000000,stroke-width:1px
    style LYDO fill:#ffffff,stroke:#000000,stroke-width:1px
    style Employer fill:#ffffff,stroke:#000000,stroke-width:1px
    style Provider fill:#ffffff,stroke:#000000,stroke-width:1px
```
