<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\Workforce\ReportingHierarchyService;
use App\Services\Workforce\WorkforceAccessService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeController extends Controller
{
    public function __construct(private ReportingHierarchyService $reportingHierarchy, private WorkforceAccessService $access)
    {
    }

    public function index(Request $request)
    {
        $status = (string) $request->string('status');
        $employmentType = (string) $request->string('employment_type');

        $search = mb_substr(trim((string) $request->string('search')), 0, 100);
        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $like = '%' . $escapedSearch . '%';

        $filters = [
            'search' => $search,
            'status' => array_key_exists($status, EmployeeProfile::statusOptions()) ? $status : '',
            'employment_type' => array_key_exists($employmentType, EmployeeProfile::employmentTypeOptions()) ? $employmentType : '',
            'department' => trim((string) $request->string('department')),
            'attendance' => in_array((string) $request->string('attendance'), ['in','out'], true) ? (string) $request->string('attendance') : '',
            'per_page' => max(15, min(100, (int) $request->integer('per_page', 15))),
        ];

        $employees = $this->access->restrictEmployees(EmployeeProfile::query(), $request->user())
            ->with(['user.roles', 'openAttendanceSession'])
            ->when($filters['search'], function ($query) use ($like) {
                $query->where(function ($inner) use ($like) {
                    $inner->where('employee_code', 'like', $like)
                        ->orWhere('job_title', 'like', $like)
                        ->orWhere('department', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhereHas('user', function ($userQuery) use ($like) {
                            $userQuery->where('name', 'like', $like)
                                ->orWhere('email', 'like', $like);
                        });
                });
            })
            ->when($filters['status'], fn ($query, $value) => $query->where('status', $value))
            ->when($filters['employment_type'], fn ($query, $value) => $query->where('employment_type', $value))
            ->when($filters['department'], fn ($query, $value) => $query->where('department', $value))
            ->when($filters['attendance'] === 'in', fn ($query) => $query->whereHas('openAttendanceSession'))
            ->when($filters['attendance'] === 'out', fn ($query) => $query->whereDoesntHave('openAttendanceSession'))
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 WHEN status = 'on_leave' THEN 1 ELSE 2 END")
            ->orderBy('employee_code')
            ->paginate($filters['per_page'])
            ->withQueryString();

        if ($request->header('X-Live-List') === '1') {
            return response()->view('admin.workforce.employees._results', compact('employees', 'filters'));
        }

        $stats = [
            'total' => $this->access->restrictEmployees(EmployeeProfile::query(), $request->user())->count(),
            'active' => $this->access->restrictEmployees(EmployeeProfile::query(), $request->user())->where('status', EmployeeProfile::STATUS_ACTIVE)->count(),
            'on_leave' => $this->access->restrictEmployees(EmployeeProfile::query(), $request->user())->where('status', EmployeeProfile::STATUS_ON_LEAVE)->count(),
            'clocked_in' => $this->access->restrictEmployees(EmployeeProfile::query(), $request->user())->whereHas('openAttendanceSession')->count(),
        ];

        $departments = $this->access->restrictEmployees(EmployeeProfile::query(), $request->user())
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->orderBy('department')
            ->pluck('department');

        return view('admin.workforce.employees.index', compact(
            'employees',
            'filters',
            'stats',
            'departments',
        ));
    }

    public function create()
    {
        $this->access->assertOrgAdmin(request()->user());
        $candidateUsers = User::query()
            ->where('role_as', 1)
            ->whereDoesntHave('employeeProfile')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('admin.workforce.employees.create', [
            'employee' => new EmployeeProfile(),
            'candidateUsers' => $candidateUsers,
            'managerCandidates' => $this->managerCandidates(),
        ]);
    }

    public function store(Request $request)
    {
        $this->access->assertOrgAdmin($request->user());
        $data = $this->validateEmployee($request);

        $managerId = $data['manager_employee_profile_id'] ?? null;
        unset($data['manager_employee_profile_id']);

        $employee = DB::transaction(function () use ($data, $managerId, $request) {
            EmployeeProfile::query()->orderBy('id')->lockForUpdate()->pluck('id');
            $employee = EmployeeProfile::query()->create($data);
            if ($managerId !== null) {
                $this->reportingHierarchy->assignManager($employee, (int) $managerId, $request->user());
            }
            return $employee;
        });

        return redirect()
            ->route('admin.workforce.employees.edit', $employee)
            ->with('success', __('Employee profile created successfully.'));
    }

    public function edit(EmployeeProfile $employeeProfile)
    {
        $this->access->assertManage(request()->user(), $employeeProfile);
        $employeeProfile->load(['user.roles', 'openAttendanceSession', 'reportingManager.user']);

        return view('admin.workforce.employees.edit', [
            'employee' => $employeeProfile,
            'managerCandidates' => $this->managerCandidates($employeeProfile),
        ]);
    }

    public function update(Request $request, EmployeeProfile $employeeProfile)
    {
        $this->access->assertManage($request->user(), $employeeProfile);
        if (!$this->access->isOrganizationAdmin($request->user())) {
            abort_if($request->filled('manager_employee_profile_id') &&
                (int) $request->input('manager_employee_profile_id') !== (int) $employeeProfile->manager_employee_profile_id, 403);
            $request->merge(['manager_employee_profile_id' => $employeeProfile->manager_employee_profile_id]);
        }
        $data = $this->validateEmployee($request, $employeeProfile);
        unset($data['user_id']);
        $managerId = $data['manager_employee_profile_id'] ?? null;
        unset($data['manager_employee_profile_id']);

        DB::transaction(function () use ($employeeProfile, $data, $managerId, $request) {
            $roster = EmployeeProfile::query()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $locked = $roster->get($employeeProfile->id);
            abort_unless($locked, 404);
            $this->access->assertManage($request->user(), $locked);
            if (($data['status'] ?? EmployeeProfile::STATUS_ACTIVE) !== EmployeeProfile::STATUS_ACTIVE
                && $locked->openAttendanceSession()->exists()) {
                throw ValidationException::withMessages([
                    'status' => __('Clock out the employee before changing to a non-active employment status.'),
                ]);
            }
            $locked->update($data);
            // Non-org managers can edit scoped employee data, not the reporting relationship.
            if ($this->access->isOrganizationAdmin($request->user())) {
                $this->reportingHierarchy->assignManager(
                    $locked, $managerId === null ? null : (int) $managerId, $request->user()
                );
            }
        });

        return redirect()
            ->route('admin.workforce.employees.edit', $employeeProfile)
            ->with('success', __('Employee profile updated successfully.'));
    }

    private function managerCandidates(?EmployeeProfile $employee = null)
    {
        return EmployeeProfile::query()
            ->with('user.roles')
            ->where('status', EmployeeProfile::STATUS_ACTIVE)
            ->when($employee, fn ($query) => $query->where('id', '!=', $employee->id))
            ->orderBy('employee_code')
            ->get()
            ->filter(fn (EmployeeProfile $candidate) => $candidate->user?->hasPermission('workforce.manage') === true);
    }

    private function validateEmployee(Request $request, ?EmployeeProfile $employee = null): array
    {
        $request->merge([
            'employee_code' => Str::upper(trim((string) $request->input('employee_code'))),
        ]);

        $rules = [
            'employee_code' => [
                'required',
                'string',
                'max:40',
                Rule::unique('employee_profiles', 'employee_code')->ignore($employee?->id),
            ],
            'job_title' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'manager_employee_profile_id' => ['nullable', 'integer', Rule::exists('employee_profiles', 'id')],
            'employment_type' => ['required', Rule::in(array_keys(EmployeeProfile::employmentTypeOptions()))],
            'status' => ['required', Rule::in(array_keys(EmployeeProfile::statusOptions()))],
            'hire_date' => ['nullable', 'date'],
            'termination_date' => ['nullable', 'date', 'after_or_equal:hire_date'],
            'phone' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];

        if (! $employee) {
            $rules['user_id'] = [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('role_as', 1)),
                Rule::unique('employee_profiles', 'user_id'),
            ];
        }

        $data = $request->validate($rules);

        if (($data['status'] ?? null) === EmployeeProfile::STATUS_TERMINATED) {
            $data['termination_date'] = $data['termination_date'] ?? now()->toDateString();
        } else {
            $data['termination_date'] = null;
        }

        return $data;
    }
}
