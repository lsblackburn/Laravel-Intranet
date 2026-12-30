<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Services\AuditLogReader;
use App\Models\Leave;
use App\Models\User;
use App\Models\LeaveSetting;
use App\Models\UserDepartment;
use App\Models\WorkDay;
use App\Models\NonWorkDay;
use App\Models\ProjectType;
use App\Services\LeaveAllowanceService;
use Carbon\Carbon;

class AdminRoutesController extends Controller
{

    public function leaveRequests()
    {
        $leaveRequests = Leave::select('leaves.*', 'users.name as user_name')
            ->join('users', 'leaves.user_id', '=', 'users.id')
            ->where('leaves.status', 'pending')
            ->paginate(30);
        // This query retrieves all pending leave requests along with the name of the user who made each request

        return view('admin.leave-requests', compact('leaveRequests'));
    }

    public function users()
    {
        $users = User::orderBy('role', 'asc')->orderBy('name', 'asc')->paginate(30);
        // Order users by role first, then by name alphabetically

        return view('admin.users', compact('users'));
    }


    public function editUser(User $user)
    {
        if ($user->id === auth()->id()) {
            return redirect()->route('admin.users')->with('error', 'You cannot edit yourself in the Admin panel.');
        }

        $user = User::findOrFail($user->id);

        $departments = UserDepartment::orderBy('department', 'asc')->get();

        return view('admin.edit-user', compact('user', 'departments'));
    }

    public function registerUser()
    {
        $departments = UserDepartment::orderBy('department', 'asc')->get();

        return view('auth.register', [
            'suggestedColour' => User::generateUniqueColour(),
            'departments' => $departments,
        ]);
    }

    public function viewConfig()
    {
        return view('admin.app-config');
    }

    public function viewLeaveRules(LeaveAllowanceService $allowanceService) {
        $settings = LeaveSetting::first();
        $oldestVisibleNonWorkDay = $allowanceService->allowanceYearStart($settings, Carbon::today())
            ?? Carbon::today();

        $nonWorkDay = NonWorkDay::query()
            ->whereDate('date', '>=', $oldestVisibleNonWorkDay->toDateString())
            ->orderBy('date', 'asc')
            ->get();

        $workDay = WorkDay::query()
            ->orderByRaw("CASE day
                WHEN 'Monday' THEN 1
                WHEN 'Tuesday' THEN 2
                WHEN 'Wednesday' THEN 3
                WHEN 'Thursday' THEN 4
                WHEN 'Friday' THEN 5
                WHEN 'Saturday' THEN 6
                WHEN 'Sunday' THEN 7
                ELSE 8
            END")
            ->get();
        $selectedWorkDayIds = $workDay
            ->where('active', true)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        return view('admin.config.leave-rules', compact('settings', 'workDay', 'selectedWorkDayIds', 'nonWorkDay'));
    }

    public function viewCompanyDepartments() {
        $departments = UserDepartment::orderBy('department', 'asc')->paginate(30);

        return view('admin.config.company-departments', compact('departments'));
    }

    public function viewProjectTypes() {
        $types = ProjectType::orderBy('name', 'asc')->paginate(30);

        return view('admin.config.project-types', compact('types'));
    }

    public function viewAuditLogs(Request $request, AuditLogReader $auditLogs) {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'to' => ['nullable', 'date_format:Y-m-d\TH:i', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        $from = empty($validated['from']) ? null : Carbon::createFromFormat('Y-m-d\TH:i', $validated['from'])->startOfMinute()->format('Y-m-d H:i:s');
        $to = empty($validated['to']) ? null : Carbon::createFromFormat('Y-m-d\TH:i', $validated['to'])->endOfMinute()->format('Y-m-d H:i:s');
        $logs = $auditLogs->paginate(30, trim($validated['search'] ?? ''), $from, $to);

        return view($request->ajax() ? 'admin.partials.audit-log-results' : 'admin.audit-logs', compact('logs'));
    }

    public function documentation() {
        return view('admin.documentation');
    }

}
