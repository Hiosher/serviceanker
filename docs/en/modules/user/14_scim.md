# User Module Manual: 14. SCIM 2.0 Identity Provisioning

> **System Module:** `SystemModule::SCIM` (`scim`)  
> **Target Audience:** All Users (Automatically Managed Cloud Identities), Teamlead, Auditor, Administrator  
> **Corresponding Admin Manual:** [`docs/en/modules/admin/14_scim.md`](../admin/14_scim.md)  
> **Complete Reference:** [`docs/en/USER_MANUAL.md`](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **SCIM 2.0 Identity Provisioning (`scim`)** module provides a standards-compliant enterprise interface based on **RFC 7643 and RFC 7644**, allowing cloud identity providers (such as **Microsoft Entra ID / Azure AD**, **Okta**, **OneLogin**, or **Keycloak**) to automatically synchronize user accounts, profile attributes, department assignments, and group memberships into ServiceAnker in real time.

| Feature Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Personal Profile (SCIM-Synchronized Attributes)** | `/profile` | `ProfileController` | All Users |
| **SCIM 2.0 ServiceProviderConfig & Schemas** | `/api/scim/v2/ServiceProviderConfig`, `/api/scim/v2/Schemas` | `ScimApiController` | Cloud IdP (Automated Service) |
| **SCIM 2.0 Users & Groups Endpoints** | `/api/scim/v2/Users`, `/api/scim/v2/Groups` | `ScimApiController` | Cloud IdP (Automated Service) |
| **Audit Review of SCIM Operations** | `/audit` | `AuditLogController` | Auditor, Administrator |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 What Does SCIM Provisioning Mean for Users and Managers?
When `SystemModule::SCIM` is enabled in your organization, your central cloud identity provider (e.g., Microsoft Entra ID) acts as the **authoritative source system (Single Source of Truth)** for your user lifecycle in ServiceAnker:
* **Joiner (New Hire):** As soon as your account is created by HR / in the cloud IdP and assigned to the ServiceAnker enterprise application, your ServiceAnker profile exists automatically — even before your first sign-in. This allows managers or colleagues to request equipment or access rights for you prior to your first working day.
* **Mover (Department or Name Change):** When your last name, email address, department, or group membership changes in the IdP, SCIM automatically updates those attributes in ServiceAnker in the background.
* **Leaver (Offboarding / Lockout):** When an account is deactivated in the cloud IdP (`active: false`), ServiceAnker locks access within seconds, invalidates active sessions, and protects the system from unauthorized access.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For End Users (Requesters & Agents): Working with SCIM-Managed Profiles (`/profile`)
1. **View profile attributes (`/profile`):**
   * Open **My Profile** from the top bar.
   * There you can view your synchronized display name, email address, assigned system role, and external identity identifier (`external_id`).
2. **Updating master data:**
   * Because your name, email address, and active status are mastered in the central directory service, corrections (such as a name change) are made centrally via HR or the identity team in the Identity Provider and automatically synced to ServiceAnker.
3. **Managing personal preferences in ServiceAnker:**
   * Independently of SCIM, you can freely manage your personal **Notification Preferences** (`/profile/notifications`), your **Deputies** (`/profile/deputies`), and your **Top Bar Quick Links** in ServiceAnker at any time.

### 3.2 For Auditors: Reviewing Automated Identity Operations (`/audit`)
1. Open the **Audit Log (`/audit`)** and filter by entity types `user`, `scim_user`, or `scim_group`.
2. Every account creation (`scim.user.created`), attribute modification (`scim.user.updated`), group assignment (`scim.group.patched`), or immediate deactivation (`scim.user.deactivated`) triggered by the cloud IdP is tamper-proof logged with millisecond timestamps and before/after values.

---

## 4. Module Integrations, SLAs & Notifications

* **OIDC Single Sign-On (`00_base`):** SCIM 2.0 is the ideal complement to OIDC SSO: while OIDC handles authentication when clicking *"Sign in with SSO"*, SCIM ensures all users and groups remain continuously up to date in the database, approval lists, and deputy selectors even without prior login.
* **Identity & Rights Management (`04_irm`):** Groups and user attributes synchronized via SCIM are immediately available for access requests and recertification campaigns.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Why does a new employee already appear in the user selector for tickets and requests even though they have never signed in?**  
  That is precisely the major advantage of SCIM 2.0 over pure Just-in-Time SSO: the cloud IdP pre-provisions the account (*Pre-Provisioning*) ahead of time so onboarding tickets and access requests can be submitted for the new employee right away.
* **Where is the technical SCIM integration (Bearer tokens, attribute mapping) configured?**  
  Token management and monitoring are handled by system administrators under `/admin/scim` (see [SCIM 2.0 Admin Manual](../admin/14_scim.md)).
