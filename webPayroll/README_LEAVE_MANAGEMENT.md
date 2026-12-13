# Kenyan Statutory Leave Management System - SmartNow Payroll

## Overview

This is an enhanced leave management module for SmartNow Payroll that complies with Kenyan Employment Act 2007 requirements. It adds comprehensive statutory leave tracking for Kenyan companies.

## Installation

### 1. Run Database Migration

For a **new installation only**, first use the original schema migration after confirming the target database is empty. That original script drops and recreates leave tables and must not be run against an installation containing live leave records. Then run the additive statutory-units migration below to add unit-aware entitlements and the corrected defaults.

For an existing installation that already has the Leave Management tables, deploy the updated PHP files and run only this additive migration **once**:

```bash
mysql -u root -p webpayroll < SQL/leave_statutory_units_migration.sql
```

Or import `SQL/leave_statutory_units_migration.sql` through phpMyAdmin. This migration adds entitlement units and corrects the statutory defaults without dropping leave tables or existing applications.

### 2. Access New Modules

Navigate to: **Resource Management → Leave Management**

## Features Implemented

### 1. Statutory Leave Types (Kenya Employment Act 2007)

| Leave Type | Statutory default | Duration unit and conditions |
|------------|------------------|------------------------------|
| Annual Leave | 21 | Working days with full pay after each 12 consecutive months of service. The current balance model also applies a 1.75-working-day monthly pro-rata accrual policy for partial calendar years; this is an employer accrual policy, while section 28(1)(b) expressly provides 1.75 days per completed month on termination after at least two consecutive months of service. |
| Maternity Leave | 3 | Calendar months with full pay. Female employees only. |
| Paternity Leave | 14 | Calendar days (two weeks) with full pay. Male employees only; the request records a birth-evidence reference. |
| Sick Leave (Full Pay) | 7 | Calendar days at full pay after two consecutive months of service, within each 12-month service period; medical certificate required. |
| Sick Leave (Half Pay) | 7 | The next seven calendar days at half pay, available only after the seven full-pay sick-leave days are exhausted in the same 12-month service period. |
| Pre-Adoptive Leave | 1 | Calendar month with full pay; at least 14 days' notice is checked and the placement-document reference is recorded in Reason / Notes. HR must retain the required adoption-society documents. |
| Compassionate Leave | Employer configured | Company policy; not a fixed statutory entitlement under the Employment Act. |
| Study Leave | Employer configured | Company policy; not a fixed statutory entitlement under the Employment Act. |

### 2. Core Modules

| Module | File | Description |
|--------|------|-------------|
| Leave Types Setup | `prlleavetypes.php` | Configure leave types with statutory settings |
| Kenya Holidays | `prlkenyaholidays.php` | Manage gazetted public holidays |
| Leave Balances | `prlleavebalances.php` | View/manage employee leave balances |
| Leave Application | `prlleaveapplication.php` | Submit leave requests with AJAX calculations |
| Leave Approval | `prlleaveapproval.php` | Multi-level approval workflow |
| Leave Carryover | `prlleavecarrovers.php` | Manage end-of-year carryover |
| Leave Encashment | `prlleaveencashment.php` | Process leave encashment |
| Leave Reports | `prlleavereports.php` | Summary, liability, and calendar reports |

### 3. Key Features

- **Unit-Aware Date Calculator**: Applies working days, calendar days or calendar months according to the leave type; weekends and public holidays are excluded only for working-day leave
- **Pro-Rata Calculation**: Proportional leave for employees joining mid-year
- **Annual Leave Carryover**: Carries eligible unused current-year entitlement forward for up to 18 months; prior-year carryover is not re-carried and is consumed FIFO
- **Medical Certificate Tracking**: Driven by leave-type policy and statutory requirements; sick leave requires medical evidence
- **Multi-Level Approval**: HOD → HR workflow
- **Leave Encashment**: Reserves working-day balances while requests are pending and deducts them only after approval; limits are configured per leave type
- **Leave Liability Reports**: Financial reporting limited to encashable working-day balances; calendar-month and calendar-day balances are excluded from day-rate calculations
- **Gender-Based Eligibility**: Maternity/Paternity leave restrictions
- **Service Period Requirements**: Minimum service before entitlement

### 4. Database Tables Created

1. `prlleavetypes` - Leave type configuration
2. `prlkenyaholidays` - Kenya gazetted holidays
3. `prlleavebalances` - Per-employee, per-type, per-year balances
4. `prlleaveapplications` - Leave application records
5. `prlleaveapprovaltrans` - Approval workflow tracking
6. `prlleavecarrovers` - Carryover tracking with expiry
7. `prlleaveencashments` - Encashment requests
8. `prlleavenotifications` - Email/SMS notifications queue
9. `prlleaveaudit` - Comprehensive audit trail
10. `prlleaveworkflows` - Approval workflow configuration
11. `prlweekends` - Working days configuration
12. Views: `prlv_leave_summary`, `prlv_active_leaves`

### 5. API Endpoints

Access via `AjaxLeaveCalculator.php`:

- `getLeaveBalance` - Get employee leave balances
- `calculateDates` - Calculate end date and return date
- `checkEligibility` - Check if employee is eligible for leave type
- `getProRata` - Calculate pro-rata leave entitlement
- `calculateWorkingDays` - Calculate working days between dates
- `getUpcomingHolidays` - List upcoming holidays
- `getApprovalChain` - Get approval chain for employee

## Configuration

### Leave Type Settings

| Setting | Description |
|---------|-------------|
| `default_quantity` | Configured entitlement quantity (supports decimal values) |
| `entitlement_unit` | `WORKING_DAYS`, `CALENDAR_DAYS`, or `CALENDAR_MONTHS` |
| `pay_percentage` | Pay rate for the leave type: 100 for full pay, 50 for half pay, 0 for unpaid leave |
| `paid_leave` | Whether leave is paid |
| `requires_medical_certificate` | Needs medical cert for sick leave |
| `allow_carryover` | Can unused days carry forward |
| `max_carryover_days` | Maximum days to carry over |
| `pro_rata_applicable` | Calculate proportionally for new employees |
| `encashable` | Can be encashed on termination |
| `min_service_months` | Minimum months before entitlement |
| `gender_applicable` | Male/Female/All employees |

### Kenya Gazetted Holidays

Pre-configured for 2024-2026:
- New Year's Day (Jan 1)
- Good Friday
- Easter Monday
- Madaraka Day (Jun 1)
- Mashujaa Day (Oct 20)
- Jamhuri Day (Dec 12)
- Christmas Day (Dec 25)
- Boxing Day (Dec 26)

## Usage

### 1. Initial Setup
1. Go to **Leave Management → Leave Types Setup** (defaults already configured)
2. Go to **Kenya Holidays** to verify/update public holidays
3. Go to **Leave Balances** → Click "Assign Leave to All Employees"

### 2. Leave Request Process
1. Employee goes to **Leave Management → Request for Leave**
2. Select leave type, dates (working days calculated automatically)
3. System checks balance and eligibility
4. Submit for approval

### 3. Approval Process
1. Approver goes to **Leave Management → Leave Approval**
2. Review application details
3. Approve or reject with comments
4. System updates balance automatically

### 4. Year-End Process
1. Go to **Leave Carryover** → Process Carryover
2. System automatically carries over up to max days
3. Excess days are forfeited

## Statutory Compliance Notes

Per **Kenya Employment Act 2007**:

1. **Annual Leave (Section 28)**: At least 21 working days with full pay after every 12 consecutive months of service. Unless an agreement or collective agreement provides otherwise, one part should be at least two uninterrupted working weeks.
2. **Maternity Leave (Section 29)**: Three calendar months with full pay; normally seven days' written notice is required, or a shorter reasonable period. A medical certificate is required only if the employer requests it.
3. **Paternity Leave (Section 29(8))**: Two weeks with full pay; the Employment (General) Rules require sufficient evidence of the child's birth.
4. **Pre-Adoptive Leave (Section 29A)**: One month with full pay, subject to at least 14 days' written notice accompanied by the adoption-society custody agreement and exit certificate. The application records a document reference; HR must verify and retain the actual documents.
5. **Sick Leave (Section 30)**: After two consecutive months of service, seven days with full pay followed by seven days with half pay in each 12 consecutive months of service, subject to a medical certificate.
6. **Compassionate and Study Leave**: Employer-policy leave types; do not present their configurable defaults as statutory minimums.
7. **Annual leave carryover (Section 28(4))**: Eligible untaken annual leave is carried forward for use within 18 months after the end of the leave-earning period. The default annual leave type has no arbitrary seven-day carryover cap.
8. **Leave records and payment**: The application stores the selected leave quantity in the configured unit. Reports display the unit and do not aggregate calendar months with days. Each application also stores the applicable pay percentage (including 50% for statutory half-pay sick leave).

## Files Modified

- `includes/MainMenuLinksArray.php` - Added Leave Management menu
- `ExtFunc/humanresource.inc` - Added new leave functions

## Files Created

- `SQL/leave_management_migration.sql` - Database schema
- `prlleavetypes.php` - Leave type configuration
- `prlkenyaholidays.php` - Holiday management
- `prlleavebalances.php` - Balance management
- `prlleaveapplication.php` - Leave request form
- `prlleaveapproval.php` - Approval workflow
- `prlleavecarrovers.php` - Carryover management
- `prlleaveencashment.php` - Encashment processing
- `prlleavereports.php` - Reports module
- `AjaxLeaveCalculator.php` - AJAX API
- `README_LEAVE_MANAGEMENT.md` - This file

## Support

For issues or enhancements, please contact the development team.

---
**Version**: 1.0  
**Date**: April 2026  
**Compatible with**: SmartNow Payroll / webERP


## Employee leave application links (no payroll login)

The **Send / Replace Leave Link** action in the Edit Employee window sends a direct link to `prlleaveapplication.php`. Employees do not need a payroll username, password, employee portal account, or a pre-existing browser session.

### Install the persistent link table

Run `SQL/employee_leave_link_tokens.sql` once in **each company payroll database**. This additive migration creates only the employee leave-link token table; it does not alter existing leave applications or balances.

### Link behaviour

- Each employee has one active link associated with their PF number in that company's payroll database.
- The link contains a cryptographically random 256-bit token. Only its SHA-256 hash is stored in the database.
- The link has **no automatic expiry**. It remains usable after a year and can be reused for multiple leave applications from different devices and browsers.
- Every page request and AJAX request validates the token against the database. No employee identity or link validity is stored in PHP session variables.
- The legacy payroll bootstrap starts a separate, isolated PHP framework session for page rendering and its form identifier. It does not store the employee identity or determine whether the link is valid; the database token is checked on every request.
- Sending/replacing a link generates a new token and invalidates the previous link for that employee.
- **Revoke Leave Link** invalidates the active link without sending a replacement.
- The employee PF number is taken from the verified token record and cannot be changed in the browser.
- The employee must remain active and not terminated. Inactivation or termination prevents further use even if the link has not been manually revoked.
- The link is a bearer credential. Employees should keep it private; HR should revoke and replace it if it is lost or shared.

## Legacy password-based employee portal

The separate `employeeportal.php` implementation remains available as a distinct password-based portal. It is not the destination used by the **Send Leave Portal Link** action described above. Its account activation and password workflow is independent of the direct leave application link.
