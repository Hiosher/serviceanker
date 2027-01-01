# Module Manual (User): 00. Application Base & Core Features

> **Version:** 1.6.2  
> **Target Audience:** All Roles (Requester, Agent, Teamlead, Approver, Asset Manager, Auditor (Revisor), Administrator)  
> **Scope:** Operational use of the Application Base & Core Features (System Core, always active)  
> **Related Documents:** [Admin Manual: Application Base](../admin/00_base.md) · [User Manual](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **Application Base** forms the foundation of ServiceAnker. It provides authentication (including Single Sign-On and Two-Factor Authentication), the personal user profile, deputy and notification controls, the role-adaptive dashboard, global Spotlight Search (`Ctrl + K`), customizable top bar quick links, the central Documentation Center, data import/export, and the tamper-evident Audit Log.

| Functional Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Login, SSO & Logout** | `/login`, `/logout`, `/auth/oidc/*` | `AuthController` | All Users |
| **Forgot Password & Reset** | `/password-reset`, `/password-reset/confirm` | `PasswordResetController` | All Users (local accounts) |
| **Personal Profile, Location & Devices** | `/profile`, `/profile/location` | `ProfileController` | All Users |
| **Locations & Rooms (Hierarchy)** | `/locations`, `/api/locations/active` | `LocationController`, `LocationApiController` | Agent, Teamlead, Asset Manager, Auditor (Revisor), Admin (or Facility roles) |
| **Language Selection & Localization** | `/locale`, `/i18n/{locale}.js` | `LocaleController` | All Users & Guests |
| **Corporate Design Stylesheet** | `/appearance/custom-scheme.css` | `AppearanceController` | All Users & Guests |
| **Two-Factor Authentication (TOTP)** | `/profile/mfa` | `ProfileMfaController` | All Users |
| **Notification Preferences** | `/profile/notifications` | `ProfileNotificationController` | All Users |
| **Personal Deputy Management** | `/profile/deputies` | `ProfileDeputyController` | All Users (esp. Approvers) |
| **Main Dashboard (Home)** | `/` | `DashboardController` | All Users |
| **Global Spotlight Search (`Ctrl+K`)** | `/api/search/global` | `GlobalSearchController` | All Users |
| **Top Bar Quick Links (Pins)** | `/api/quick-links/*` | `UserQuickLinkController` | All Users |
| **Documentation Center** | `/documentation`, `/documentation/user`, `/documentation/admin` | `DocumentationController` | All Users |
| **Data Management (Import & Export)** | `/data`, `/data/export`, `/data/import` | `DataManagementController` | Agent, Teamlead, Asset Manager, Admin |
| **Tamper-Evident Audit Log** | `/audit`, `/audit/export` | `AuditLogController` | Auditor (Revisor), Admin |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 The ITIL Role Model (RBAC)
ServiceAnker controls all navigation items, buttons, and data views through a fine-grained, role-based access control model (`App\Enums\UserRole`):
* **Requester (End User):** Creates Incidents, Service Requests, access requests, or Application Procurement requests, tracks their own items, and submits feedback.
* **Agent (Support Agent):** Works on tickets and operational records in their assigned Service Centers, maintains Configuration Items (CIs), and authors Knowledge Base articles.
* **Teamlead:** Monitors queues, SLA escalations, and KPIs, coordinates assignments, and grants management approvals.
* **Approver (CAB Member):** Decides on approval requests in Service Requests, Changes (CAB), IRM recertifications, and procurement review gates.
* **Asset Manager:** Owns the CMDB, inventory scans, license and contract records, and go-live transitions.
* **Auditor (Revisor):** Holds system-wide, strictly read-only access to all operational modules and the immutable Audit Log.
* **Admin (System Administrator):** Configures system settings, roles, integrations, workflows, and modules (see [Base Administrator Manual](../admin/00_base.md)).

### 2.2 Authentication & Deep-Link Preservation (Post-Login Redirect)
* **Local Login & LDAP/Active Directory:** Verification against the internal database or your organization's central directory service.
* **Enterprise Single Sign-On (OIDC / OAuth 2.0):** Direct login via Identity Providers such as Microsoft Entra ID, Keycloak, or Okta with PKCE protection.
* **Two-Factor Authentication (TOTP per RFC 6238):** Protects your account with 6-digit one-time codes and 8 personal emergency recovery codes (`xxxx-xxxx`).
* **Seamless Deep-Link Preservation:** When you open a direct link from an email (e.g., `/tickets/1042` or `/app-procurement/18`), ServiceAnker securely stores the target URL in your session and automatically redirects you straight to the record after a successful login (including the MFA step).

### 2.3 Accessible Dialogs & Toast System
ServiceAnker completely avoids native browser dialogs:
* **Modal Confirmation Dialogs (`modal.js`):** Critical actions open an accessible dialog styled in the ServiceAnker design system. For deletions or destructive actions, initial focus is placed on *"Cancel"* to prevent accidental confirmations (`Esc` closes the dialog).
* **Unified Toast Notifications & Scroll Preservation:** All action feedback (success, info, warning, and error) appears consistently in the bottom-right corner of the screen (full-width at the bottom on mobile). Success, info, and warning toasts auto-dismiss with a subtle progress bar (pausing on hover or focus), while error toasts stay visible until you close them manually; at three or more open notifications, a *"Dismiss all"* action is offered. When performing actions in scrolled views or wide tables, your scroll position is automatically preserved across same-page reloads.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For All Users: Account, Appearance Mode, MFA, Notifications & Deputies
1. **Adjust Password & Appearance Mode (Dark Mode) (`/profile`):**
   * Click the user icon in the top-right corner: right inside the dropdown menu, you can use the 3-way toggle (**System**, **Light**, **Dark**) to switch brightness mode immediately without reloading the page (default is *System*, meaning ServiceAnker automatically follows your operating system preference). The platform's overarching corporate color theme is configured centrally by your System Administrator in System Settings, delivered via `AppearanceController` (`/appearance/custom-scheme.css`), and automatically adapts to your chosen brightness mode.
   * Select **My Profile & Password** (`/profile`) to view or change your appearance mode or display language (`LocaleController`), voluntarily maintain your **workplace location** (to speed up on-site incident support), review your currently assigned personal devices with 1-click incident reporting, or update your password.
2. **Enable Two-Factor Authentication (`/profile/mfa`):**
   * Open the **Two-Factor Authentication (MFA)** section in your profile.
   * Scan the displayed QR code with your authenticator app (e.g., Microsoft/Google Authenticator, Bitwarden).
   * Enter the 6-digit verification code and store the 8 displayed **Recovery Codes** in a secure location.
3. **Configure Email Notifications (`/profile/notifications`):**
   * Choose one of the **1-Click Presets** at the top (*Urgent & Assignments Only*, *Default (My Records)*, *Enable All*, or *Mute All*), or toggle individual events per module with the switches.
   * *Note:* Security-critical system emails (such as password resets) are mandatory notifications and cannot be disabled.
4. **Configure Deputies for Absences (`/profile/deputies`):**
   * Open **My Profile → Deputies**.
   * Select an active colleague, optionally specify a validity period (*Valid from / Valid until*), and click **Add Deputy**.
   * During the active period, your deputy sees all approvals assigned to you and can decide on them in an audit-proof manner marked as *(on behalf of / deputy)*.

### 3.2 Using Productivity Tools in the Top Bar
1. **Global Spotlight Search (`Ctrl + K`):**
   * Press **`Ctrl + K`** (or `Cmd + K` on macOS) from anywhere in the application.
   * Type at least 2 characters (e.g., ticket number `INC#2026`, hostname `srv-db01`, or a keyword).
   * Navigate through the results grouped by module using the `↑`/`↓` arrow keys and open the selected item with `Enter`.
2. **Pin Personal Quick Links (`UserQuickLinkController`):**
   * Click the pushpin icon (**Pin**) next to the current page title in the top bar to save the current view (including active filter parameters!) as a quick-link chip in your top bar (up to 8 entries).
   * Use the **`+`** icon at the end of the quick-links bar to customize the title, icon, and order of your pins at any time.

### 3.3 For Agents & Specialists: Guided Data Import & Export (`/data`)
1. **Export Data (`/data/export`):**
   * Select the target domain (e.g., *CMDB Assets*, *IRM Target Permissions*, *Tickets*), choose the output format (**CSV** or **JSON**), and select an optional mapping template.
   * Click **Start Export** to download the file.
2. **Import Data with Dry-Run (`/data/import`):**
   * Upload your CSV or JSON file and choose the matching import template as well as the transaction mode (*All-or-Nothing* vs. *Best-Effort*).
   * **Step 2 (In-Memory Dry-Run):** Review the validation preview. Invalid rows are highlighted with exact error descriptions before any data is written to the database.
   * **Step 3 (Execution):** Confirm the import. The source file is archived in an audit-proof manner.

### 3.4 For Auditors (Revisors): Audit Review in the Audit Log (`/audit`)
1. Open **Audit Log** (`/audit`) from the left sidebar.
2. Filter the chronological append-only stream by **Entity Type** (e.g., `ticket`, `cmdb_ci`, `role`, `module_setting`), **Action**, **Actor**, or **Date Range**.
3. Open the detail view of an entry to compare structured JSON diffs (`old_values` vs. `new_values`) with millisecond-precision timestamps (`TIMESTAMP(3)`).
4. Use **CSV/JSON Export** (`/audit/export`) to save audit evidence for ISO 27001, BSI IT-Grundschutz, or annual financial audits.

---

## 4. Module Integrations, SLAs & Notifications

* **Dynamic Module Integration (`NavigationService`):** On every page load, the Application Base checks which operational modules are enabled and automatically hides navigation items, dashboard widgets (`navigation_tiles`), search categories in `Ctrl + K`, and manuals for disabled modules.
* **Central Notification Routing (`NotificationPreferenceService`):** All operational modules hand off their email events to the Application Base's central notification router, which evaluates your settings under `/profile/notifications` to determine whether an email should be queued for delivery.
* **Universal Deputy Principle (`UserDeputyService`):** Deputies maintained under `/profile/deputies` apply across modules for Service Request approvals, Change approvals, and Application Procurement review gates.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Tip – Pin Filtered Work Queues:** If you frequently need a specific ticket filter as an Agent (e.g., *Status = New* and *Service Center = IT Service Desk*), apply the filters and click the pin icon in the top bar. Going forward, you can jump straight to that exact queue with a single click.
* **Why can't I change my password under `/profile`?**  
  If your user account is managed via **LDAP / Active Directory** or **OIDC Single Sign-On**, password management is handled centrally in your organization's Identity Provider.
* **What happens if I lose my second factor (smartphone)?**  
  Use one of your 8 personal **Recovery Codes** when signing in. If you no longer have those either, a System Administrator can reset your MFA status after verifying your identity.
* **Why don't I see Save or Delete buttons as an Auditor (Revisor)?**  
  The *Auditor (Revisor)* role operates strictly in read-only mode at both the controller and service layers so that no accidental data modifications can occur during audits.
