# 04 — Authorization and Approvals

> **Scope change 2026-12-07 (owner decision, see `docs/08` decision log):** Department Returns, Supplier Returns and Stock Verification are **removed from the product** (code, screens and tables deleted). Any section below that describes them, their approvals, stock adjustments from counts, or "net of returns" consumption is **superseded**: consumption is now posted Outward value only, and stock changes only through Opening Stock, Inward and Outward. The Stock Management menu is: Opening Stock, Inward, Outward, Stock Ledger.

## 1. Roles

> **Changed 2026-12-23 (project author):** an Admin can create custom roles and choose their permissions (section 1A). The two built-in roles below remain.

Two built-in roles exist:

- `Admin` (full access, locked)
- `Stores Operator` (starts with the access Operators always had; an Admin may edit it; it cannot be deleted)

Multiple users may share a role; each user holds exactly one. No Employee role or employee self-service access is permitted in V1.

## 1A. Custom roles and permissions (2026-12-23)

Admin > Roles creates a role (name, purpose) and ticks permissions in a module x action grid:

- Modules: Dashboard, Items, Categories, Suppliers, Departments, Machines, Units of measure, Opening Stock, Inward, Outward, Stock Ledger, Reports.
- Actions (where the module has them): View, Create / draft, Edit any, Post, Reverse, Approve / reject, Activate / deactivate, Export. Any action on a module also gives View.
- Money is a separate permission (`money.view`): prices, values and cost reports. Without it a role sees quantities only, everywhere, and the data is never selected.
- Users, Roles, Settings, Audit Trail, Recycle Bin and backups are Admin-only and are not permissions, so a custom role can never grant itself more.
- The Admin role cannot be edited or deleted; Stores Operator can be edited but not deleted; a role held by users cannot be deleted. Approval of Items, Categories and Suppliers still applies: records created by users without the Approve permission wait for someone who has it (Admin-created records are approved directly).
- Enforcement is server-side: policies read `User::hasPermission()`, report and export gates use the same keys, and menus follow the policies. Role creation, edits, deletion and assignment are audited.

## 2. High-level permission matrix

| Capability | Admin | Stores Operator |
|---|---:|---:|
| View operational dashboard | Yes | Yes, quantity-focused |
| View monetary stock valuation | Yes | No |
| View monetary consumption (cost-centre) reports | Yes | No |
| Manage users and invitations | Yes | No |
| Manage system settings and backups | Yes | No |
| View audit trail / Recycle Bin | Yes | No |
| Manage UOM Master | Yes | No |
| Create Category | Yes, direct approval | Yes, submit for approval |
| Create Item | Yes, direct approval | Yes, submit for approval |
| Create Supplier | Yes, direct approval | Yes, submit for approval |
| Manage Department/Machine masters | Yes | Select/use only, subject to assigned approved records |
| Enter Opening Stock | Yes | Yes |
| Enter/post normal Inward | Yes | Yes |
| Enter/post normal Outward | Yes | Yes |
| Create Department Return | Yes | Yes |
| Create Supplier Return | Yes | Yes, requires Admin approval before posting |
| Enter Stock Verification | Yes | Yes, requires Admin approval before adjustment posting |
| Approve/reject master submissions | Yes | No |
| Approve Supplier Return | Yes | No |
| Approve Stock Verification adjustment | Yes | No |
| Export permitted reports | Yes | Yes, quantity-only reports within permission |

This matrix is a baseline. Implement explicit policies and tests for each resource/action rather than relying on navigation visibility alone.

## 3. Approval workflow

### Master submissions

1. Stores Operator creates Category, Item or Supplier.
2. Record is saved as Draft or submitted for approval, according to the screen workflow.
3. On submission, status becomes Pending Approval and the Admin is notified.
4. Any one Admin may approve or reject.
5. Store the deciding Admin and decision timestamp.
6. Rejection reason is mandatory.
7. On rejection, the submitting operator can correct and resubmit.
8. Approved records become selectable in operational transactions.
9. Admin-created records may be directly approved/active.

### Supplier Return

1. Stores Operator creates Supplier Return referencing original Inward.
2. Submit for Admin approval.
3. Admin approves or rejects; rejection reason is captured.
4. Approval alone does not deduct stock.
5. After the physical material leaves the factory, a Stores Operator performs the separate Post Return action.
6. Posting creates the stock deduction and immutable ledger movement.

### Physical Stock Verification

1. Admin or Stores Operator enters a physical count.
2. System shows system quantity, counted quantity and variance.
3. Submit verification for Admin approval.
4. Admin approves/rejects the proposed adjustment.
5. Only the approved posting action changes ledger quantity.

## 4. Posted transaction restrictions

- Drafts can be edited by authorized users according to the resource policy.
- Once posted, a transaction cannot be silently edited or deleted.
- Corrections require an explicit reversal/correction transaction, a reason and audit record.
- Restrict correction actions to authorized Admin workflows unless a specific exception is approved.
- Keep the original posted transaction visible and linked to its correction.

## 5. User invitation and account lifecycle

- An Admin can create an invitation for either role.
- The invitation is single-use and expires after 24 hours.
- The invited person sets their own password.
- **Interim (until mail is configured; owner-approved 2026-12-07):** an Admin creates the user in Users → Create user (name, login email, role). The system generates a random 14-character temporary password, shows it once to the Admin only (never stored in plain text, never in the audit log) and the Admin passes it to the user privately. The user is confined to My profile until they set their own password (min 12 characters, letters and numbers). Admin → Reset password issues a new temporary password, signs the user out everywhere and forces the same change. Admins cannot reset their own password here (they use My profile). The invitation flow above replaces this once mail is available.
- Account status supports Active and Disabled.
- Disabling a user revokes active sessions.
- Secure password hashing, reset flow, rate limiting and secure session handling are required.
- V1 does not include Two-Factor Authentication.
- V1 does not require automatic inactivity logout. Users must still sign out on shared devices.

## 6. Server-side enforcement

Every privileged operation must be authorized on the server. Hiding a menu item or button is not authorization. Add policies, action-level authorization and tests for:

- Monetary fields and exports
- Master approval/rejection
- Supplier Return approval and posting
- Stock Verification approval/posting
- User management
- Audit trail and Recycle Bin
- Posted transaction corrections
- System settings and backup administration
