# ServiceAnker – End-User & Requester Guide (Self-Service)

> **Version:** 1.6.0  
> **Target Audience:** End Users, Customers, Requesters, Employees using the Self-Service Portal  
> **Scope:** Self-Service, Incident Reporting, Service Catalog Orders, Status Tracking, Knowledge Base & Feedback  
> **Related Documents:** [User Manual (Complete Reference)](../USER_MANUAL.md) · [Module Manual: Application Base](../modules/user/00_base.md) · [Module Manual: Ticketing](../modules/user/01_ticketing.md) · [Module Manual: Self-Service Orders](../modules/user/15_self_service_orders.md)

---

## Table of Contents

1. [Getting Started & Basics](#1-getting-started--basics)
    - 1.1 [Signing In & Signing Out](#11-signing-in--signing-out-authcontroller-login-logout)
    - 1.2 [Forgot Password & Password Reset](#12-forgot-password--password-reset-passwordresetcontroller-password-reset)
    - 1.3 [Your Profile, Appearance Mode (Dark Mode) & Changing Your Password](#13-your-profile-appearance-mode-dark-mode--changing-your-password-profilecontroller-profile)
    - 1.4 [Setting Up Two-Factor Authentication (MFA / TOTP)](#14-setting-up-two-factor-authentication-mfa--totp-profilemfacontroller-profilemfa)
    - 1.5 [Modular Notification Preferences (Email Controls)](#15-modular-notification-preferences-email-controls-profilenotificationcontroller-profilenotifications)
    - 1.6 [Personal Deputy Rules (Approvals & Absences)](#16-personal-deputy-rules-approvals--absences-profiledeputycontroller-profiledeputies)
    - 1.7 [Topbar Ergonomics: Global Quick Search (Ctrl + K) & Personal Favorites](#17-topbar-ergonomics-global-quick-search-ctrl--k--personal-favorites-globalsearchcontroller-userquicklinkcontroller)
    - 1.8 [Accessible Confirmation Dialogs & Notifications](#18-accessible-confirmation-dialogs--notifications)
2. [Universal Order & Request Management (/orders)](#2-universal-order--request-management-ordercontroller-orders)
3. [Reporting an Incident with Smart-Search Ticket Deflection](#3-reporting-an-incident-with-smart-search-ticket-deflection)
    - 3.1 [Step-by-Step Instructions](#31-step-by-step-instructions)
    - 3.2 [Standardized Ticket Number Format](#32-standardized-ticket-number-format)
4. [Submitting a Service Request via the Service Catalog](#4-submitting-a-service-request-via-the-service-catalog)
5. [Viewing & Tracking Your Tickets](#5-viewing--tracking-your-tickets)
    - 5.1 [Ticket Statuses Explained](#51-ticket-statuses-explained)
    - 5.2 [Searching & Filtering Your Requests](#52-searching--filtering-your-requests)
6. [Communicating with Support (Comments & Email)](#6-communicating-with-support-comments--email)
7. [Uploading & Downloading File Attachments](#7-uploading--downloading-file-attachments)
8. [Confirming a Resolution or Reopening a Ticket](#8-confirming-a-resolution-or-reopening-a-ticket)
9. [Submitting a Satisfaction Rating (CSAT)](#9-submitting-a-satisfaction-rating-csat-feedbackcontroller-feedback)
10. [Using the Knowledge Base & FAQ](#10-using-the-knowledge-base--faq-knowledgebasecontroller-documentationcontroller)
11. [Checking the Public Status Page During Outages](#11-checking-the-public-status-page-during-outages-statuspagecontroller-status)
12. [Requesting New Permissions & Viewing Your Access (IRM)](#12-requesting-new-permissions--viewing-your-access-irm-accessrequestcontroller)
13. [Frequently Asked Questions (FAQ for Requesters)](#13-frequently-asked-questions-faq-for-requesters)

---

## 1. Getting Started & Basics

### 1.0 Dashboard Overview (`DashboardController`, `/`)
After signing in, you are greeted by your personal dashboard:
* **Open Tickets & Orders:** An immediate quick overview of your ongoing incident reports and orders.
* **Knowledge Search Bar:** Fast entry into the Knowledge Base and Self-Service options.
* **System Status:** A quick overview of the current operational status of IT services.

### 1.1 Signing In & Signing Out (`AuthController`, `/login`, `/logout`)
* Open the home page of the web application (`/login`, handled by `AuthController`).
* Enter your **Username** (or email address) and your **Password**.
* If Two-Factor Authentication (MFA) is enabled for your account, after clicking *"Sign In"* you will be prompted to enter the 6-digit TOTP one-time code from your authenticator app (e.g., Google Authenticator, Microsoft Authenticator).
* To sign out, click your username in the top-right corner and select **"Sign Out"** (`/logout`).

### 1.2 Forgot Password & Password Reset (`PasswordResetController`, `/password-reset`)
* On the login page, click the **"Forgot password?"** link (`/password-reset`, managed by `PasswordResetController`).
* Enter your registered business email address and submit the form.
* You will receive an email containing a cryptographically secure, time-limited reset link (default: valid for 60 minutes).
* Open the link, set a new strong password, and sign in again.
* *Security note:* The confirmation message is always displayed even if the email address does not exist (protection against user enumeration).

### 1.3 Your Profile, Appearance Mode (Dark Mode) & Changing Your Password (`ProfileController`, `/profile`)
Via the profile menu in the top-right corner (`/profile`, `ProfileController`):
* **View master data:** Username, first and last name, email address, and assigned organizational unit.
* **Switch appearance mode (System / Light / Dark):** Directly in the expanded user dropdown in the top-right corner as well as under *"My Profile"*, you can use the 3-way toggle to switch between **System** (automatically matches your operating system), **Light**, and **Dark** (eye-friendly Slate Dark Mode). The switch takes effect immediately without reloading the page; the global corporate color scheme is automatically delivered via `AppearanceController` (`/appearance/custom-scheme.css`).
* **Switch language (`LocaleController`, `/locale`):** If multiple languages are enabled, you can select your preferred display language at any time in the user dropdown, under *"My Profile → Language & Region"*, as well as on guest and sign-in pages.
* **Change password:** Enter your current password and your desired new password (observe minimum length and complexity requirements).

### 1.4 Setting Up Two-Factor Authentication (MFA / TOTP) (`ProfileMfaController`, `/profile/mfa`)
* In your profile, switch to the **Two-Factor Authentication** tab (`/profile/mfa`, `ProfileMfaController`).
* Scan the displayed QR code using the authenticator app on your smartphone.
* Enter the current 6-digit code to verify and confirm activation.
* **Important:** Write down and store the displayed backup codes in a safe place in case you lose your mobile device.

### 1.5 Modular Notification Preferences (Email Controls) (`ProfileNotificationController`, `/profile/notifications`)
Under **Profile → Notifications** (`/profile/notifications`, `ProfileNotificationController`), you define which events trigger email notifications to you:
* **Ticket status changes:** Notification when your ticket is picked up, paused, or resolved.
* **New support comments:** Email copy of all public follow-up questions from IT.
* **Resolution confirmation & feedback:** Invitation to rate your service experience.
* You can enable or disable each category granularly.

### 1.6 Personal Deputy Rules (Approvals & Absences) (`ProfileDeputyController`, `/profile/deputies`)
Under **Profile → Deputies** (`/profile/deputies`, `ProfileDeputyController`):
* Designate a covering person for periods of vacation, business travel, or illness.
* During the defined period, approvals and notifications addressed to you are automatically routed to your deputy for decision as well.

### 1.7 Topbar Ergonomics: Global Quick Search (Ctrl + K) & Personal Favorites (`GlobalSearchController`, `UserQuickLinkController`)
* **Global Quick Search (`Ctrl + K` or clicking the magnifying glass):**
  * Powered by `GlobalSearchController` (`/api/search/global`). Opens a Spotlight search bar where you can search across modules in real time for tickets (e.g., `#123` or `INC#2026-10-27-0001`), Service Catalog items, your own procurement requests, Knowledge Base articles, monitored IT services, and—depending on your permissions and active modules—also contracts, licenses, assets, Major Incidents, Changes, Problems, IRM areas, and people.
* **Personal Quick Links (Pins):**
  * Managed via `UserQuickLinkController` (`/api/quick-links/*`). Using the pin icon in tables and forms, you can pin frequently used views to your personal top bar so you can reach them with a single click.

### 1.8 Accessible Confirmation Dialogs & Notifications
* The system uses standards-compliant, accessible modal dialogs with keyboard support (`Escape` to close, `Enter` to confirm).
* Confirmations and status notices appear as unobtrusive toast notifications in the bottom-right corner and dismiss themselves automatically after a few seconds.

---

## 2. Universal Order & Request Management (`OrderController`, `/orders`)

If classic helpdesk ticketing is disabled in your ServiceAnker instance or switched to pure IRM operation, the streamlined **Orders** section (`OrderController`, `/orders`) replaces the **Tickets** menu item:
* **My Orders & Rights:** Complete overview of all permissions you have requested, their origin (Target Blueprint vs. direct request), and processing status.
* **New Request:** Clicking *"New Request / Request Access"* takes you directly to the permission catalog (`/irm/request`).
* **History & Audit Transparency:** Full traceability of who approved or authorized your request.

> [!NOTE]
> The "Self-Service Orders" module can be disabled by administrators in System Settings (`self_service_orders`). When the module is disabled, the "Orders" menu item is hidden from the sidebar and direct access to `/orders` is blocked. In this case, the **"Navigation & Quick Access"** widget on the home page guides you to all remaining active functional areas.

---

## 3. Reporting an Incident with Smart-Search Ticket Deflection

An **Incident** occurs when an existing IT service is interrupted or not working properly (e.g., monitor stays black, print job fails, VPN disconnects).

### 3.1 Step-by-Step Instructions
1. In the main navigation, click **Tickets → Report Incident** (`/tickets/create-incident`). The creation form mirrors the ticket detail view's two-column layout: on the left, a guided 3-step structure leads through intake area, template/device, and description, while the sticky right sidebar consistently holds the collapsible cards **Requester & Co-Requesters**, **Classification**, **Linked Devices / Systems (CMDB)**, and **Attachments**.
2. **Steps 1 & 2 — Area, Template, Affected Device / Application & Routing:** First click your **Intake Area** (e.g., *Hardware & Workplace*, *Software & Applications*, or *Other*). Next, optionally pick a matching **Incident Template** and/or the **affected device / application** (from your personally assigned devices, devices at your location, or approved shared applications & services). The responsible support team is determined automatically (device/application takes precedence over template — 1st-level first, or 2nd-level directly if no 1st-level is set; otherwise an intake area's default center may apply). If none of these defines a team and multiple active 1st-level Service Centers exist, you make an intentional required selection without preselection. No category selection is required for incidents.
3. **Step 3 — Smart-Search Ticket Deflection (Live Solution Search):**
   * Enter a descriptive **Title** (e.g., *"2nd floor printer produces streaks"*). As you type, the system searches the Knowledge Base in the background for matching articles.
   * If a relevant suggestion appears, click it to view the instructions immediately.
   * Did the guide solve your issue? Click **"Problem solved (no ticket needed)"** — you save waiting time and take load off the support desk!
4. If no immediate solution was found:
   * Describe the symptoms in the **Description** text box on the left as precisely as possible (you can paste screenshots directly via `Ctrl+V` — the **Attachments** card on the right automatically expands with a preview).
   * Right below in Step 3, answer the two objective questions (**"Who is affected?"** and **"Can you continue working?"**, intentionally preselected at their lowest levels for conscious escalation) — the **Classification** card on the right and the live badge immediately show the automatically calculated priority.
   * **Optional — Requester & Co-Requesters:** When permitted by the target Service Center, use the **Requester & Co-Requesters** card on the right to submit **On Behalf Of** another person (automatically staying attached as a co-requester) and add up to 20 active users as **Additional Requesters / Co-Requesters**. Co-requesters receive all public updates and can reply to follow-ups or leave anytime via **"Leave Ticket"**; internal staff notes remain strictly hidden.
   * Attach additional files inside the **Attachments** card if needed (see [Chapter 7](#7-uploading--downloading-file-attachments)).
5. Click **"Report Incident"** in the sticky footer bar at the bottom right. You will immediately receive a confirmation with your ticket number.

### 3.2 Standardized Ticket Number Format
In ServiceAnker, record numbers follow a standardized scheme:
* **Incidents:** `INC#YYYY-MM-DD-SeqNumber` (e.g., `INC#2026-10-27-0001`)
* **Service Requests (Inquiries & Orders):** `SRQ#YYYY-MM-DD-SeqNumber` (e.g., `SRQ#2026-10-27-0002`)
* **Changes:** `CHG#YYYY-MM-DD-SeqNumber` (e.g., `CHG#2026-10-27-0003`)
* **IRM Orders (Permissions):** `IRM#YYYY-MM-DD-SeqNumber` (e.g., `IRM#2026-10-27-0004`)

> [!NOTE]
> **Reclassification & Previous Ticket Numbers:** If support later reclassifies your Service Request (`SRQ#`) as an Incident (`INC#`) — or vice versa — your ticket receives a new type-conformant number and you receive an email update. Your **previous number remains permanently valid**: replies to earlier emails, searches using the old number, and direct links continue to open your ticket automatically.

---

## 4. Submitting a Service Request via the Service Catalog

A **Service Request** is used when you want to order, expand, or request something new (e.g., an additional monitor, headset, software license, or guest Wi-Fi access).

1. Click **Tickets → Service Catalog** (`/tickets/create-request`).
2. Select the desired service from the **Service Catalog** categories.
3. In the two-column form, fill out **Subject**, **Justification** (including direct `Ctrl+V` screenshot paste), and—if defined by the service—the dedicated **Additional Information** card directly below on the left (e.g., cost center, delivery location). In the sticky right sidebar you manage **Requester & Co-Requesters** (optional *On Behalf Of* and co-requesters when permitted by the Service Center and template), **Classification** (Service Center, category, optional workflow indicator, and urgency), and **Attachments** in the exact same positions as in incident creation and the ticket detail view.
4. Click **"Submit Request"** in the sticky footer bar at the bottom right.
5. *Automated approval workflow:* If the service requires approval (e.g., budget exceeding €50), the request is automatically routed to your line manager or cost center owner for approval. You will be notified by email as soon as approval is granted.

### 4.1 Requesting New Software or a Cloud Solution (`AppProcurementController`, `/app-procurement/create`)
If you want to introduce a brand-new application or SaaS solution that does not yet exist in the standard catalog, a structured workflow is available under **Procurement → Start Procurement** (`/app-procurement/create`):
1. **Blueprint Selection:** If multiple procurement blueprints exist, first choose the matching workflow via visual blueprint cards. Inside the wizard, a compact banner displays the selected workflow directly with its icon and badge.
2. **Master Data & Service Center Selection:** Enter the name, vendor, version, deployment model, and target CMDB type (CI type for the resulting Configuration Item). The lead Service Center is a required field restricted to the Service Centers permitted for this blueprint: if the blueprint specifies exactly 1 Service Center, it is locked in automatically; if multiple Service Centers are permitted, choose the appropriate Service Center from a filtered dropdown (preselected with the default Service Center). Optionally, expand the AI document analysis panel (collapsed by default) to upload a product datasheet or quote and have the request fields prefilled automatically.
3. **Responsibilities & Budget:** Select the business owner and technical owner (when the IRM module is active, organizational positions take precedence over system roles; both are required fields) and enter the planned user count and estimated budget.
4. **Intake Questionnaire:** Carefully answer regulatory preliminary questions (e.g., GDPR personal data processing, cloud region).
5. **Summary & Supporting Documents:** Review all entries.
   * **Save as Draft:** You can save the request as a draft at any time without being blocked by required fields (`status = draft`).
   * **Resume Draft:** Saved drafts can be continued and expanded at any time from the dossier view (**"Edit Draft"**, `/app-procurement/{id}/edit`) with all previous inputs and the full questionnaire intact.
   * **Re-apply After Rejection ("Start New Draft from Template"):** If a procurement request was rejected in a review step, you do not have to re-enter the data from scratch. Using the **"Start New Draft from Template"** button in the rejected dossier, you immediately generate a new draft. All master data, intake questionnaire answers, and general attachments are copied over. An info box shows the rejecting review step and its justification so you can specifically correct your submission.
   * **Submit Formally:** Once completely filled out, submit the request formally.
* **Process Tracking & Phase 0 Triage:** In the procurement dossier (`/app-procurement/{id}`), the **chevron progress bar** displays the current status. Before the actual specialist reviews begin, the request passes through **Phase 0: Triage & Role Acceptance**: the lead Service Center performs a preliminary check and releases the workflow, and the designated business and technical owners confirm acceptance of their responsibilities. Only then are the subsequent specialist review gates unlocked.
* **Requester Review Gates & Date Inputs:** If the blueprint includes a gate assigned to you as the requester (e.g., confirming terms of use or Go-Live sign-off), you can evaluate and approve that gate directly within your dossier. Questionnaires and checklists also support native date fields (e.g., for planned Go-Live dates or signature dates).
* **Testing Phase & Quality Assurance (Functional Tests):** After the specialist reviews (Architecture, InfoSec/ISB, Data Protection/DSB) are completed, you as the requester are responsible for the two gates **Functional Integration** (`test_functional_integration`) and **Functional Features** (`test_functional_features`):
  * Inside the dossier, a **structured test matrix** lets you document tested features row by row with expected and observed behavior as well as status (*Passed*, *Passed with Conditions*, *Failed*).
  * **Clipboard Screenshots:** You can attach screenshots directly to any test row using `Ctrl+V` (or via drag & drop).
  * **Delegate Testing:** Using the *"Delegate Test"* button, you can hand off the test gate to business colleagues or key users if needed.
  * **Approval Lock:** A test gate can only be approved once at least one test case has been documented and no open failures (`failed`) remain.

---

## 5. Viewing & Tracking Your Tickets

Under **Tickets** (`/tickets`), you have full visibility into the status of your requests at all times:

### 5.1 Ticket Statuses Explained
| Status Badge | Label | What It Means for You |
| :--- | :--- | :--- |
| <span style="color:#0284c7;font-weight:bold;">New</span> | Received | Your ticket is logged in the system and waiting for initial assignment to a support team. |
| <span style="color:#ea580c;font-weight:bold;">In Progress</span> | Being Worked On | An IT agent is actively working on your resolution. |
| <span style="color:#9333ea;font-weight:bold;">Pending Customer</span> | **Action Required!** | The IT team needs additional information or test results from you. Please reply promptly! |
| <span style="color:#64748b;font-weight:bold;">Pending Vendor</span> | With External Partner | Waiting on an external delivery or fix from a third-party vendor or service provider. |
| <span style="color:#16a34a;font-weight:bold;">Resolved</span> | Solution Provided | The IT team has documented a resolution. Please verify that everything works and confirm the resolution. |
| <span style="color:#475569;font-weight:bold;">Closed</span> | Completed | The ticket is permanently completed. |

### 5.2 Searching & Filtering Your Requests
* Use the quick filters **"Open Only"**, **"Pending My Response"**, or **"Resolved / Closed"**.
* Use the search bar to search for keywords across ticket subjects and histories.

---

## 6. Communicating with Support (Comments & Email)

You do not necessarily have to be signed in to the web portal to communicate with agents:
* **Via the Web Portal:** Open the ticket at `/tickets/{id}`, scroll to the **Comments** section, type your reply, and click **"Add Comment"**.
* **Conveniently via Email:** Simply reply directly to the notification email in your email client (e.g., Outlook). The system automatically parses your reply through the email gateway and appends your message to the ticket timeline.

---

## 7. Uploading & Downloading File Attachments

* **Attach files:** In the form or beneath the comment box, click **"Choose File"** or drag & drop screenshots directly into the upload area.
* **Allowed formats:** Common document and image formats (PNG, JPG, PDF, TXT, LOG, ZIP).
* **Security:** All uploads undergo strict server-side MIME-type and security validation.
* **Download files:** Simply click the filename of the desired attachment in the ticket timeline.

---

## 8. Confirming a Resolution or Reopening a Ticket

As soon as the support team sets your ticket to **Resolved**, you receive a notification containing the resolution summary:
* **Is everything working as expected?**  
  Click the green **"Confirm Resolution & Close Ticket"** button inside the ticket. The ticket is closed immediately.
* **Does the problem still persist?**  
  Click **"Reopen"** or simply post a public reply in the portal or reply directly to the email — whenever allowed by the transition rules, the ticket immediately returns to **In Progress** and notifies the support team.
* **Automatic closure after waiting period:**  
  Resolved tickets display the scheduled automatic closure date. If no reply is received by that date, the ticket is closed automatically (optionally preceded by a one-time reminder email).

---

## 9. Submitting a Satisfaction Rating (CSAT) (`FeedbackController`, `/feedback/*`)

After a ticket is closed, you receive a brief satisfaction survey (managed by `FeedbackController` at `/feedback/*`):
* Rate friendliness, expertise, and resolution speed from **1 to 5 stars**.
* Optional: Leave praise or a concrete suggestion for improvement in the comment field.
* Your feedback flows directly into the Service Desk's quality metrics.

---

## 10. Using the Knowledge Base & FAQ (`KnowledgeBaseController`, `DocumentationController`)

Under **Knowledge Base** (`KnowledgeBaseController`, `/kb`):
* Browse verified knowledge articles, how-to guides, and troubleshooting tips.
* Articles are organized into clear categories (e.g., *Network & Wi-Fi*, *Hardware*, *Business Applications*, *Telephony*).
* Use the *"Was this article helpful?"* buttons to rate articles and provide valuable feedback to IT.
* **Documentation Center (`DocumentationController`, `/documentation/user`):** Access all system manuals through the Documentation Center.

---

## 11. Checking the Public Status Page During Outages (`StatusPageController`, `/status`)

Suspect a global outage (e.g., corporate Wi-Fi completely down, intranet unreachable)?
* Before opening a ticket, visit the **Status Page** (`StatusPageController`, `/status`).
* There, the IT team provides real-time updates on scheduled maintenance, service degradations, and ongoing Major Incidents.
* This saves you the effort of writing a ticket for already known outages.

---

## 12. Requesting New Permissions & Viewing Your Access (IRM) (`AccessRequestController`)

Under **Identity & Rights → Request Access** (`/irm/request`, `AccessRequestController`):
* First choose the **Access Recipient** (an **organizational position** as the default path, or an **individual person** as a documented special entitlement).
* Next select **Application / System** and **Requested Entitlement / Role**: permissions already assigned or currently pending for the chosen recipient are detected automatically, separated into a disabled group with status labels (*In blueprint*, *Already active*, *Already requested*) to prevent duplicate requests, and fully covered applications are shown as disabled.
* Set the **Validity Period** and enter a clear **Business Justification** (plus the separate exception justification directly in step 5 when requesting for an individual).
* The system automatically routes the request for review to your line manager and/or the business owner.
* **My Permissions (`/irm/my-access`):** Gives you full transparency into all permissions currently assigned to you, including origin (Position Target Blueprint vs. individual request) and validity period.
* **Team Permissions (`/irm/team-access`):** Managers can view the active permissions of their direct reports here.

---

## 13. Frequently Asked Questions (FAQ for Requesters)

### Why can I no longer comment on my closed ticket?
**Answer:** Permanently closed tickets (`closed`) are archived in an audit-proof state. If an old problem reoccurs, please create a new incident report and reference the previous ticket number in the description (e.g., *"See also INC#2026-10-27-0001"*).

### How do I know if someone is working on my ticket?
**Answer:** As soon as an agent takes ownership of the ticket, its status changes to *In Progress* and you receive a short email alert (provided this is enabled in your notification preferences).

### Why do I see the message "Maintenance Mode Active (HTTP 503)"?
**Answer:** IT is performing scheduled maintenance or database updates. The interface will automatically become available again once the work is complete.
