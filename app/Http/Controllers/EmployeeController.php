<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\FinancialAccount;
use App\Services\AuditLogger;
use App\Services\EmployeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function __construct(
        protected EmployeeService $employeeService
    ) {}

    /**
     * Employee Directory: Master list of all staff members.
     */
    public function index(Request $request): Response
    {
        $status = $request->query('status', 'active');
        $department = $request->query('department');
        $search = $request->query('search');
        $date = $request->query('date', now()->toDateString());
        $month = substr($date, 0, 7);

        $query = Employee::with([
            'attendances' => fn ($q) => $q->where('attendance_date', $date),
            'salaryPayments' => fn ($q) => $q->where('month_year', $month),
            'advances' => fn ($q) => $q->where('remaining_balance', '>', 0),
        ]);

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($department && $department !== 'all') {
            $query->where('department', $department);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('employee_id', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('role', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%");
            });
        }

        $employees = $query->orderBy('name')->get();
        $accounts = FinancialAccount::where('is_active', true)->orderBy('name')->get();

        $activeStaffCount = Employee::where('status', 'active')->count();
        $unmarkedStaffCount = Employee::where('status', 'active')
            ->whereDoesntHave('attendances', fn ($q) => $q->where('attendance_date', $date))
            ->count();

        $missingAlerts = $this->employeeService->getMissingAttendanceAlerts($date);

        $stats = [
            'total_staff' => Employee::count(),
            'active_staff' => $activeStaffCount,
            'unmarked_today' => count($missingAlerts),
            'on_leave' => Employee::where('status', 'on_leave')->count(),
            'total_advances' => Employee::withSum('advances as total_adv', 'remaining_balance')->get()->sum('total_adv'),
        ];

        $nextEmployeeId = $this->employeeService->generateNextEmployeeId();
        $payrollSummary = $this->employeeService->getMonthlyPayrollReport($month);

        return Inertia::render('Employees/Index', [
            'employees' => $employees,
            'accounts' => $accounts,
            'stats' => $stats,
            'missingAlerts' => $missingAlerts,
            'payrollSummary' => $payrollSummary,
            'selectedDate' => $date,
            'selectedMonth' => $month,
            'nextEmployeeId' => $nextEmployeeId,
            'filters' => [
                'status' => $status,
                'department' => $department ?? 'all',
                'search' => $search ?? '',
            ],
        ]);
    }

    /**
     * Monthly Staff Payroll & Attendance Report.
     */
    public function payrollReport(Request $request): Response
    {
        $month = $request->query('month', now()->format('Y-m'));
        $payroll = $this->employeeService->getMonthlyPayrollReport($month);
        $accounts = FinancialAccount::where('is_active', true)->orderBy('name')->get();

        return Inertia::render('Employees/Payroll', [
            'payroll' => $payroll,
            'accounts' => $accounts,
            'selectedMonth' => $month,
        ]);
    }

    /**
     * Individual Employee Profile (Personal, Attendance, Salary, Advances, Deductions).
     */
    public function profile(Request $request, Employee $employee): Response
    {
        $monthYear = $request->query('month', now()->format('Y-m'));
        $profileData = $this->employeeService->getEmployeeProfile($employee->id, $monthYear);
        $accounts = FinancialAccount::where('is_active', true)->orderBy('name')->get();

        return Inertia::render('Employees/Profile', [
            'profile' => $profileData,
            'accounts' => $accounts,
            'month' => $monthYear,
        ]);
    }

    /**
     * Bulk Attendance Entry View for team.
     */
    public function bulkAttendanceView(Request $request): Response
    {
        $date = $request->query('date', now()->toDateString());
        $employees = Employee::where('status', 'active')
            ->with(['attendances' => fn ($q) => $q->where('attendance_date', $date)])
            ->orderBy('name')
            ->get();
        $missingAlerts = $this->employeeService->getMissingAttendanceAlerts($date);

        return Inertia::render('Employees/BulkAttendance', [
            'employees' => $employees,
            'missingAlerts' => $missingAlerts,
            'date' => $date,
        ]);
    }

    /**
     * Store bulk attendance entries.
     */
    public function storeBulkAttendance(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'records' => 'required|array',
            'records.*.employee_id' => 'required|exists:employees,id',
            'records.*.status' => 'required|in:present,absent,half_day,leave',
            'records.*.shift' => 'nullable|string|max:50',
            'records.*.wage_amount' => 'nullable|numeric|min:0',
            'records.*.notes' => 'nullable|string',
        ]);

        $this->employeeService->recordBulkAttendance($validated['date'], $validated['records']);

        return redirect()->route('employees.index')->with('success', 'Bulk attendance recorded successfully.');
    }

    /**
     * Create new employee profile with photos and shift assignment.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => 'nullable|string|max:50|unique:employees,employee_id',
            'name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:50',
            'alternative_phone' => 'nullable|string|max:50',
            'nid_number' => 'nullable|string|max:50',
            'emergency_contact' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:500',
            'role' => 'required|string|max:100',
            'department' => 'nullable|string|max:80',
            'tags' => 'nullable',
            'joining_date' => 'required|date',
            'salary_type' => 'required|in:monthly,daily,hourly',
            'agreed_salary' => 'required|numeric|min:0',
            'assigned_shift' => 'nullable|string|max:50',
            'held_salary_days' => 'nullable|integer|min:0|max:30',
            'held_salary_amount' => 'nullable|numeric|min:0',
            'hourly_rate' => 'nullable|numeric|min:0',
            'initial_advance' => 'nullable|numeric|min:0',
            'payment_account_id' => 'nullable|exists:financial_accounts,id',
            'status' => 'required|in:active,inactive,on_leave,archived',
            'notes' => 'nullable|string',
            'photo' => 'nullable',
            'nid_photo' => 'nullable',
        ]);

        $employee = $this->employeeService->createEmployee($validated);

        return redirect()->back()->with('success', "Staff member {$employee->name} ({$employee->employee_id}) registered successfully.");
    }

    /**
     * Update employee profile.
     */
    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:50',
            'alternative_phone' => 'nullable|string|max:50',
            'nid_number' => 'nullable|string|max:50',
            'emergency_contact' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:500',
            'role' => 'required|string|max:100',
            'department' => 'nullable|string|max:80',
            'tags' => 'nullable',
            'joining_date' => 'required|date',
            'salary_type' => 'required|in:monthly,daily,hourly',
            'agreed_salary' => 'required|numeric|min:0',
            'assigned_shift' => 'nullable|string|max:50',
            'held_salary_days' => 'nullable|integer|min:0|max:30',
            'held_salary_amount' => 'nullable|numeric|min:0',
            'hourly_rate' => 'nullable|numeric|min:0',
            'status' => 'required|in:active,inactive,on_leave,archived',
            'notes' => 'nullable|string',
            'photo' => 'nullable',
            'nid_photo' => 'nullable',
        ]);

        $this->employeeService->updateEmployee($employee, $validated);

        return redirect()->back()->with('success', 'Staff profile updated.');
    }

    /**
     * Mark single employee attendance.
     */
    public function markAttendance(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'attendance_date' => 'required|date',
            'status' => 'required|in:present,absent,half_day,leave',
            'shift' => 'nullable|string|max:50',
            'wage_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $wageAmount = array_key_exists('wage_amount', $validated) && $validated['wage_amount'] !== null && $validated['wage_amount'] !== ''
            ? round((float) $validated['wage_amount'], 2)
            : null;

        $this->employeeService->markAttendance(
            $validated['employee_id'],
            $validated['attendance_date'],
            $validated['status'],
            $validated['notes'] ?? null,
            $validated['shift'] ?? null,
            $wageAmount
        );

        return redirect()->back()->with('success', 'Attendance marked.');
    }

    /**
     * Issue an advance to an employee.
     */
    public function issueAdvance(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'advance_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'payment_account_id' => 'required|exists:financial_accounts,id',
            'payment_method' => 'required|string|in:cash,bank,mfs,other',
            'reason' => 'nullable|string|max:255',
        ]);

        $userId = auth()->id() ?? 1;

        $advance = $this->employeeService->issueAdvance(
            employeeId: (int) $validated['employee_id'],
            amount: (float) $validated['amount'],
            advanceDate: $validated['advance_date'],
            paymentAccountId: (int) $validated['payment_account_id'],
            paymentMethod: $validated['payment_method'],
            reason: $validated['reason'] ?? null,
            userId: $userId
        );

        return redirect()->back()->with('success', "Staff advance voucher #{$advance->voucher_no} recorded.");
    }

    /**
     * Disburse salary with optional advance recovery.
     */
    public function paySalary(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'payment_date' => 'required|date',
            'payment_type' => 'required|in:salary_payment,salary_advance',
            'amount' => 'required|numeric|min:0.01',
            'advance_deduction' => 'nullable|numeric|min:0',
            'payment_account_id' => 'required|exists:financial_accounts,id',
            'month_year' => 'required|string',
            'notes' => 'nullable|string',
        ]);

        $userId = auth()->id() ?? 1;

        $payment = $this->employeeService->disburseSalary(
            employeeId: (int) $validated['employee_id'],
            grossAmount: (float) $validated['amount'],
            paymentDate: $validated['payment_date'],
            paymentAccountId: (int) $validated['payment_account_id'],
            paymentType: $validated['payment_type'],
            monthYear: $validated['month_year'],
            advanceDeduction: (float) ($validated['advance_deduction'] ?? 0),
            notes: $validated['notes'] ?? null,
            userId: $userId
        );

        return redirect()->back()->with('success', 'Salary payout recorded successfully.');
    }

    /**
     * Soft delete an employee to Recycle Bin.
     */
    public function destroy(Employee $employee): RedirectResponse
    {
        $name = $employee->name;
        $employee->delete();

        AuditLogger::log(
            action: 'deleted',
            description: "Soft deleted staff member '{$name}' to Recycle Bin",
            entity: $employee,
            module: 'recycle_bin'
        );

        return redirect()->back()->with('success', "Staff member '{$name}' moved to Recycle Bin.");
    }
}
