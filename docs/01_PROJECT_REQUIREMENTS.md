# 01 — Project Requirements

> **Scope change 2026-12-07 (owner decision, see `docs/08` decision log):** Department Returns, Supplier Returns and Stock Verification are **removed from the product** (code, screens and tables deleted). Any section below that describes them, their approvals, stock adjustments from counts, or "net of returns" consumption is **superseded**: consumption is now posted Outward value only, and stock changes only through Opening Stock, Inward and Outward. The Stock Management menu is: Opening Stock, Inward, Outward, Stock Ledger.

## 1. Purpose

Build an internal Stores Management System modelled on the stores operations of a pipe-manufacturing factory (a personal portfolio project). The application will maintain reliable stock records, supplier and item masters, inward/outward transactions, return movements, physical verification, department/machine consumption and reports.

The system is intended for factory stores operations and management. It is not a public website, e-commerce application, maintenance system or employee self-service portal.

## 2. Business objectives

- Maintain a reliable, traceable stock balance for each approved item.
- Record Opening Stock, Inward, Outward, Department Returns, Supplier Returns and approved stock adjustments.
- Preserve the history of every posted stock movement.
- Track the monetary value of stock using Moving Weighted Average Cost (WAC).
- Attribute material consumption to Departments and optionally Machines.
- Control the creation and approval of master data.
- Provide operational dashboards and detailed, filterable reports.
- Restrict monetary information to Admin users.
- Maintain an audit trail and protected backups.

## 3. User roles

V1 has two built-in roles, and an Admin can create further custom roles with chosen permissions (decision 2026-12-23, see `docs/04` section 1A). The two built-in roles are:

### Admin

- Full access to the application.
- Can create other Admin and Stores Operator accounts.
- Can manage all masters and settings.
- Can approve or reject submissions that require approval.
- Can view stock valuation, monetary consumption, charts and financial reports.
- Can approve supplier returns and stock verification adjustments.
- Can access the Recycle Bin, audit trail, backup settings and administration screens.

### Stores Operator

- Performs daily stores operations.
- Can create Category, Item and Supplier records and submit them for Admin approval.
- Can select approved master records for transactions.
- Can enter Opening Stock, Inward and Outward transactions, returns and stock verification according to the defined workflows.
- Can view operational stock quantities and stock movements.
- Cannot view monetary cost values or Admin-only monetary reports.
- Cannot directly edit or delete posted transactions.

There may be multiple accounts for each role. There is no Employee Master and no employee self-service/login role.

## 4. Functional modules

### 4.1 Dashboard

A role-aware operational overview. It should prioritize useful alerts, counts, recent activity and quick actions. Detailed analytics and comparisons belong in Reports (Consumption Analysis covers cost-centre consumption), not on an overloaded dashboard.

### 4.2 Stock Management

- Opening Stock
- Inward
- Outward
- Department Returns
- Supplier Returns
- Physical Stock Verification
- Stock Ledger
- Item Details / movement history

### 4.3 Master Management

- Item Categories
- Items
- UOM Master
- Suppliers
- Departments
- Machines

No Employee Master is to be built.

### 4.4 Cost Centre Management (served by Reports → Consumption Analysis)

There is no separate Cost Centre screen: Consumption Analysis (Admin) offers the Department / Department → Machine / Machine / Item / Category / Month groupings (owner-approved merge, 2026-12-08).

- Department is the primary cost centre.
- Machine is a secondary/sub-cost-centre.
- A Machine can be shared by multiple Departments.
- Reports may analyze consumption by Department, Machine, Item, Category and period.
- If no Machine is selected on an Outward line, the issue is attributed to the system-generated reporting bucket `Machine Not Specified` within that Department.

### 4.5 Reports

Detailed stock, transaction, return, adjustment and consumption reports with date ranges, relevant filters and Excel/PDF exports. Admin-only monetary reporting is enforced server-side.

### 4.6 Administration & Control

- User management and invitations
- Approval management
- Notifications
- Audit trail
- Admin-only Recycle Bin
- System settings
- Backup and data protection

## 5. Operating assumptions

- The system is used by factory employees with individual Admin or Stores Operator accounts.
- The application is accessed through a browser over the internet after deployment.
- The first development and validation environment is local on Windows.
- Hostinger is the planned pilot/initial hosting environment. Deployment is a later phase.
- If the system is ever put into real use, the operating organisation should own the production hosting account, domain, source repository, database, documents and backup account.

## 6. Out of scope for V1

- Public company/marketing website
- Customer portal or supplier portal
- Employee Master or employee self-service
- Employee attendance/payroll/HR functions
- Machine maintenance, breakdown or preventive maintenance management
- Automatic UOM conversion
- Invoice image/PDF capture for Inward transactions
- Native Android/iOS app
- Separate React/Next.js frontend or Node backend
- Unapproved integrations or microservices
