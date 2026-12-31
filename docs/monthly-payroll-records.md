# Saved monthly payroll

Apply the new table migration before deploying the updated payroll pages:

```sh
php artisan migrate --path=database/migrations/2026_10_30_000001_create_monthly_payroll_records_table.php
```

The Monthly Payroll page now has Monthly and Yearly views. The yearly view lists
all twelve months and summarizes saved records for the selected branch/year.

Users with `view_monthly_payroll` and `generate_payroll` can choose **Generate Preview**.
Select one or more branches, use **All branches**, or leave the selection empty
for all branches available to the current user. Branch-restricted users can only
preview and save their permitted branch, even if other IDs are submitted directly.
Generation runs for each entire selected branch, regardless of department, search,
or pagination filters. The form exposes attendance, tax, contribution, travel,
and advance-salary options using the existing payroll calculator.

The preview runs the existing payroll calculator in a rollback-only transaction,
then caches a private preview for its creator for 30 minutes. No new payslips or
monthly records remain saved after preview generation. Cancel returns to the
report without saving.

The preview shows all 28 columns and totals with a separate **Save payroll**
button. Saving runs the calculation again in a transaction and verifies the
reviewed employee values and totals still match. Multiple new branch records
save in a single transaction; a failure rolls back all new branch records.
Already-saved branches are included for review and remain unchanged. Branches
with no payroll data are listed separately and do not create empty records.
Changed data rejects the save
and requires a fresh preview. A successful save consumes the preview token.

Existing monthly payslips are preserved in every status. Save creates only
missing payslips, then saves the full branch/month report in one transaction.
Empty months are not marked as saved. There is one saved record per branch/month;
repeating the action returns an error instead of replacing it.

Saved records contain the displayed columns, employee details, monetary values,
commission amounts, generation options, creator, and creation time. Monthly
views and exports use those saved values once the record exists. Subsequent
employee, payslip, and commission edits do not rewrite the saved report.
The displayed headings and column order always use the current 28-column
layout, including when opening older saved records. Missing saved values remain
blank; changing the layout does not recalculate historical amounts.

`ខ្ចីលុយ` shows approved loan money actually released during the calendar month,
using `released_amount` and `amount_granted_date`. It includes loans already
settled, excludes pending/rejected requests, and is separate from the loan
repayment deducted on a payslip. Net salary is not recalculated from this column.
The yearly loan total adds the saved monthly loan amounts. New records freeze
these amounts at generation.

After updating the loan calculation, apply the targeted correction for older
saved records. It changes only their loan figures and loan totals, retaining a
backup for rollback:

```sh
php artisan migrate --path=database/migrations/2026_10_30_000002_correct_monthly_payroll_loan_amounts.php
```

Months that have existing payslips but no saved record remain available in the
monthly view. They appear as **Not saved** in the yearly view until generated
and saved explicitly.

`កាត់` shows the sum of recorded payslip deductions. An expandable section inside the total shows unpaid leave/absence (`absent_deduction`), lateness/undertime
(`undertime`), salary advance repayments (the raw payslip `advance_salary`),
installments, warnings/penalties, and other deductions including tax, SSF and PF.
Salary components are included only when their type is `deductions`; their names
classify the breakdown. Each component is counted once, including generic កាត់
components under other deductions. Warnings without a recorded monetary salary
component do not create a charge. The combined absence/unpaid leave and undertime
amounts are shown as stored rather than estimating a split.

The restored 28-column layout keeps deduction categories inside កាត់ rather
than adding separate columns. CSV, Excel and print use the same deduction total.
Preview and newly saved records retain the breakdown inside the snapshot.
Older records without a breakdown retain their saved total. No historical
payslip or net salary is recalculated by this display.

Payroll headings and deduction detail labels use Khmer. The original មកយឺត,
ចេញមុន and ពិន័យ columns are retained in their original positions.
The loan disbursement column remains distinct from salary advance repayments.

The លើកទឹកចិត្ត cell offers an Add/Edit form for generated or review payslips
before a monthly record is saved. Both `view_monthly_payroll` and `edit_payroll`
are required, with the same branch restriction as the report. The entered amount
replaces the payslip bonus for that employee and month; net pay changes only by
the difference. Tax and deductions retain their recorded amounts, as stated in
the form. A zero amount removes the incentive. Other months are unaffected.
Saved, locked and paid payroll cannot be changed through this action. Changes
are protected against stale forms and concurrent saving; previews generated
before a change must be regenerated before Save. The existing snapshot and yearly
summary flows retain the updated bonus and net pay without extra columns.

ប្រាក់ shows the unpaid-leave portion of the recorded absence deduction,
using the saved monthly salary divided by 30 and multiplied by unpaid leave
days, limited to the recorded absence deduction. It is zero when attendance
deductions were disabled and blank if that setting was not recorded. It does
not use a named salary component or the current employee salary. It is already
included in កាត់ and is not subtracted again. Newly generated salaried monthly
payroll uses the fixed 30-day divisor for unpaid leave; the existing absence
and hourly rules stay as configured. Existing payslips and saved records are
not regenerated or rewritten by opening the report.

During Generate Preview / Save, មិនឈប់ is reconciled for editable monthly
payslips: បុគ្គលិក/default staff $20, ប្រធាន or a department containing ជាង $30,
and ថ្នាក់ដឹកនាំ $50 (management takes precedence). The month must have ended,
the employee must have joined by its first day, and every scheduled workday must
have approved attendance with check-in and check-out. Company weekends, active
company holidays and approved Day Off requests are allowed. Other pending,
review or approved leave/Time Leave requests on a workday, missing attendance,
or incomplete attendance make the award $0. Lateness alone does not remove this
full-attendance award; it remains subject to the existing lateness deductions.

The award is stored once as an earning component and adjusts net pay by the
difference from any previously recorded attendance award, independently of the
manual លើកទឹកចិត្ត bonus. Preview rolls these changes back; Save freezes the
reviewed amount. Paid/locked payslips and existing saved monthly records retain
their recorded amounts. The live report displays recorded amounts until a new
preview is generated; viewing a report never changes salary.

## Import into a preview

Users who also have `edit_payroll` can correct a generated preview from Excel or
CSV before saving: **Generate Preview → Download Excel → edit → Import → review →
Save payroll**. Rows match by `username` and/or លេខ; headings may be the Khmer
report labels or the column keys.

- A blank cell keeps the generated value. Changed earnings and deductions move
  gross and net by the difference.
- Filled ប្រាក់សរុប, ប្រាក់ត្រូវបើក and កាត់ cells are used exactly. They are blank
  in the downloaded file so that they recalculate.
- កាត់ is the cut only: ប្រាក់ (unpaid leave) and ខ្ចីលុយ are deducted beside it, as on
  the pay sheet. The salary advance on the payslip never changes.
- A blank លក់, អ៊ុង or សម្ភារ cell counts as 0 when the row has ប្រាក់សរុប or
  ប្រាក់ត្រូវបើក. A file without the column keeps the generated value.
- ខ្ចីលុយ is never imported; it comes from released loans. The downloaded file shows
  it for reference, and a changed amount is reported as an unused column.
- A verified, active employee of a previewed branch who was left out (for example
  without attendance) is added when ប្រាក់ខែគោល or ប្រាក់ត្រូវបើក is given.
- Saved, locked and paid payroll is skipped. Any invalid row rejects the file.
- A later file replaces only the employees it contains. Amounts imported earlier
  stay when the later file has no column for them, except totals. A new preview
  starts without imports.
- The downloaded file has only username, ឈ្មោះខ្មែរ, ប្រាក់ខែគោល, តម្លើង and the columns from សម្រាក to
  ប្រាក់ត្រូវបើក; ជួសជុល is headed `fix` there. Other report columns can still
  be added by hand. ប្រាក់ខែគោល is blank when it cannot be split from gross. An
  unchanged តម្លើង is not imported, so it adds no salary history.
- The direct import (without Generate) uses ប្រាក់ខែគោល and តម្លើង as typed when the
  system has no basic salary or the employee has an increase this month. Otherwise
  only a basic salary above the system's is used, and the difference is the increase.

Save writes the imported amounts to the payslip (`queue_payroll_adjustments`,
gross, net and bonus) and to the monthly record, whose options list
`imported_employee_ids` and `import_created_employee_ids`.

## Monthly rest days

`Payroll > Payroll Policy Panel` (`manage_monthly_rest_days`) sets how many days an employee may rest in a month.
Run `php artisan migrate` first. The rule is created switched off, and payroll keeps the earlier calculation until it is enabled.

- Allowance: employee exception for the month, then employee exception for every month, then month rule, then the default (2).
  It is prorated for the part of the month the employee was employed.
- Days not worked: every employed day without attendance, whatever the leave type. Company weekends and public holidays do not count.
- Fewer days than allowed: (basic + increases) / 30 x unused days x multiplier, stored as the `ប្រាក់ថ្ងៃថែម` earning.
  It is used only when that policy is chosen, instead of the `មិនឈប់` bonus. Nothing is paid until the month has ended.
- Day Off and paid leave (leave type with `leave_allocated` above 0) are never deducted, even above the allowance. They do reduce the extra days.
- Unpaid leave and absence: (basic + increases) / 30 x days left after the allowance not used by Day Off, stored in `absent_deduction`. It replaces the earlier absence and unpaid leave deductions.
- That deduction is listed by type: unpaid leave, absence without leave, and days outside employment. If the amount is later edited or imported, only the total is shown.
- Hourly and weekly payroll do not use the rule.
- The figures used are saved in `employee_payslips.rest_day_details`. Existing payslips are not recalculated by a monthly run.

## Payroll conditions

The same page holds the other conditions of the monthly payroll, stored as JSON in `monthly_rest_day_settings.rules` and read through `PayrollRuleService`. Anything not changed uses `PayrollRuleService::defaults()`, so the numbers in this document are the defaults. Editing needs `manage_monthly_rest_days` and access to every branch.

- Reward, one of two: the fixed `មិនឈប់` bonus (default), or unused rest days x daily rate x multiplier. Months before the rest day start month always use the bonus.
- Bonus: standard amount, amounts by position (exact) or department (contains), whether check-out is needed, whether time leave cancels it, days without a full scan, maximum Day Off days.
- Rest day calculation: salary divisor (0 = days in the month), pay deducted per unpaid leave, absence and extra Day Off day, rounding of each deduction type and of the extra pay. Days outside employment always use the days in the month.
- Loans: released in the month (default), or also older unsettled loans that no other payslip of the employee deducts, optionally from a given month.
- Increases imported without a date, minutes before a check-in is late, and employees without a joining date.

Conditions apply when payroll is generated. Saved records and payslips are not recalculated; a preview opened before a change has to be generated again.

## Row order, salary parts and warnings

Rows are ordered by department name (departments repeat per branch, so the name is used, not the id), then employee. Employees without a department come last. Screen, preview, print, CSV and Excel share this order.

Basic salary and increase are the amounts in force at the end of the month. They are shown only when they add up to the gross on the payslip; otherwise the cells stay blank. Records saved before this change stay blank.

Basic salary (ប្រាក់ខែគោល) includes every increase of earlier months. An increase whose start date is in the month is shown apart as តម្លើងថ្មី and is not part of the basic salary shown. Screen, print, CSV, Excel and the import use these two amounts. Increases imported without a date have `salary_revise_histories.date_automatic` set and count as earlier ones, except a row that is new in a later full list or in a list of new increases.

Employees who attended in the month but have no salary are added with zero amounts and no full-month bonus. After their salary is entered, delete and generate the list again, or import the amount into the preview.

The list warns about negative net pay, zero gross, and active employees who attended in the month but have no row (no salary, or no joining date, which the generator requires).

Approved loans that are not settled are deducted from the salary of the month they were released in. Older unsettled loans are not carried into later months. Increases imported without a start date count from the previous month until the employee's payslip for that month is approved or paid, then from the current month.

A saved list also warns when the salary set for an employee no longer matches the list, as long as the payslip is still `generated`.

## Delete and generate again

A saved record can be recalculated with its own settings (requires `generate_payroll` and `delete_payroll`). The button opens a preview; the old record and its payslips are deleted only in the transaction that saves the new one. It is refused when any payslip is in review, approved or paid.

Generating a month that is already saved does the same for users with `delete_payroll`, when one branch is chosen or the salaries of that branch changed after it was saved. Lists with approved or paid payslips are shown as saved.

## Pay sheet

The screen and the printed page/PDF use `sheetColumns()` and `sheetRow()` in `MonthlyPayrollReportService`. CSV and Excel keep the 28 detail columns, and so do saved records and the import.

Each row adds up to net pay. An amount without its own column is printed as "ផ្សេងៗ" in the last cell. The loan cell is the amount deducted, not the amount released. Scan counts come from `MonthlyAttendanceCountService`: early is before opening, late is more than 15 minutes after opening, early out is before closing and late scan is after closing. They are saved with the record; older records read them from attendance.

`?view=list` shows one row per saved record (month and branch) with totals, payment progress read from the payslips, and links to the full list, print and Excel.
