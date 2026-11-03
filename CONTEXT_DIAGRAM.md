# Panaon Youth Portal — Context Diagram

This Level-0 context diagram shows the system as one process with five
account-holding roles. The web application, matching logic, and MySQL database
are inside the system boundary.

```mermaid
%%{init: {'theme': 'base', 'themeVariables': {'primaryColor': '#ffffff', 'primaryTextColor': '#000000', 'primaryBorderColor': '#000000', 'lineColor': '#000000', 'secondaryColor': '#ffffff', 'tertiaryColor': '#ffffff'}}}%%
flowchart LR
    %% Standalone roles; three on the left and two on the right
    Youth["Youth"]
    Employer["Employer"]
    Provider["Training Provider"]
    System(("0<br/>PANAON YOUTH PORTAL"))
    LYDO["LYDO"]
    SK["SK Chairman"]

    %% Youth
    Youth -- "Registration details" --> System
    Youth -- "Login credentials" --> System
    Youth -- "Profile updates" --> System
    Youth -- "Match search criteria" --> System
    Youth -- "Opportunity applications" --> System
    System -- "Verification status" --> Youth
    System -- "Verified profile" --> Youth
    System -- "Matched opportunities" --> Youth
    System -- "Notifications" --> Youth

    %% Employer
    Employer -- "Registration details" --> System
    Employer -- "Company profile" --> System
    Employer -- "Login credentials" --> System
    Employer -- "Job postings" --> System
    Employer -- "Skills match request" --> System
    Employer -- "Applicant decisions" --> System
    System -- "Verification status" --> Employer
    System -- "Dashboard" --> Employer
    System -- "Job listings" --> Employer
    System -- "Skills matches" --> Employer
    System -- "Applicant details" --> Employer
    System -- "Notifications" --> Employer

    %% Training provider
    Provider -- "Registration details" --> System
    Provider -- "Provider documents" --> System
    Provider -- "Login credentials" --> System
    Provider -- "Training program details" --> System
    Provider -- "Applicant decisions" --> System
    System -- "Approval status" --> Provider
    System -- "Dashboard" --> Provider
    System -- "Training programs" --> Provider
    System -- "Applicant details" --> Provider
    System -- "Notifications" --> Provider

    %% LYDO
    LYDO -- "Login credentials" --> System
    LYDO -- "Profile updates" --> System
    LYDO -- "Opportunity postings" --> System
    LYDO -- "Provider approvals" --> System
    LYDO -- "SK account updates" --> System
    LYDO -- "Notification requests" --> System
    LYDO -- "Report requests" --> System
    LYDO -- "System settings" --> System
    LYDO -- "Matching requests" --> System
    System -- "Dashboard" --> LYDO
    System -- "Youth profiles" --> LYDO
    System -- "Provider records" --> LYDO
    System -- "SK accounts" --> LYDO
    System -- "Notifications" --> LYDO
    System -- "Reports" --> LYDO
    System -- "Match results" --> LYDO

    %% SK Chairman
    SK -- "Login credentials" --> System
    SK -- "Youth profile updates" --> System
    SK -- "Verification requests" --> System
    SK -- "Approval decisions" --> System
    System -- "Dashboard" --> SK
    System -- "Youth registry" --> SK
    System -- "Verification status" --> SK
    System -- "Notifications" --> SK

    %% Monochrome context-diagram styling
    style System fill:#ffffff,stroke:#000000,stroke-width:2px
    style Youth fill:#ffffff,stroke:#000000,stroke-width:1px
    style SK fill:#ffffff,stroke:#000000,stroke-width:1px
    style LYDO fill:#ffffff,stroke:#000000,stroke-width:1px
    style Employer fill:#ffffff,stroke:#000000,stroke-width:1px
    style Provider fill:#ffffff,stroke:#000000,stroke-width:1px
```
