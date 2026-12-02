<?php

namespace App\Http\Controllers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ManagementController extends Controller
{
    private const TIMEZONE = 'Asia/Kolkata';
    private const STATUSES = ['Present', 'Late', 'On leave'];
    private const PERMISSIONS = ['overview', 'attendance', 'shifts', 'reports', 'employees'];

    private function superAdmin(): void
    {
        abort_unless(auth()->user()?->role === 'super_admin', 403);
    }

    private function permission(string $permission): void
    {
        abort_unless(auth()->user()?->canAccess($permission), 403);
    }

    public function employees()
    {
        $this->permission('employees');
        return view('employees', [
            'employees' => DB::table('employees as e')->leftJoin('shifts as s', 's.id', '=', 'e.shift_id')
                ->orderBy('e.name')->select('e.*', 's.name as shift_name')->paginate(20),
            'shifts' => DB::table('shifts')->orderBy('starts_at')->orderBy('name')->get(),
        ]);
    }

    public function addEmployee(Request $request)
    {
        $this->permission('employees');
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate($this->employeeRules());
        DB::table('employees')->insert($data);
        return back()->with('success', 'Employee added.');
    }

    public function updateEmployee(Request $request, int $employee)
    {
        $this->permission('employees');
        abort_unless(DB::table('employees')->where('id', $employee)->exists(), 404);
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'alpha_dash:ascii', 'max:24', Rule::unique('employees')->ignore($employee)],
            'name' => ['required', 'string', 'max:100'], 'department' => ['required', 'string', 'max:80'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'joined_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
        ]);
        DB::table('employees')->where('id', $employee)->update($data);
        return back()->with('success', 'Employee updated.');
    }

    public function deleteEmployee(int $employee)
    {
        $this->permission('employees');
        DB::transaction(function () use ($employee) {
            abort_unless(DB::table('employees')->where('id', $employee)->lockForUpdate()->exists(), 404);
            DB::table('attendance')->where('employee_id', $employee)->delete();
            DB::table('employees')->where('id', $employee)->delete();
        });
        return back()->with('success', 'Employee and attendance history deleted.');
    }

    public function importEmployees(Request $request)
    {
        $this->permission('employees');
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $headers = array_map(fn ($value) => strtolower(trim((string) $value)), fgetcsv($handle) ?: []);
        $required = ['code', 'name', 'department', 'shift', 'joined_on'];
        if (array_diff($required, $headers)) {
            fclose($handle);
            return back()->withErrors(['file' => 'CSV headers must be: code, name, department, shift, joined_on.']);
        }
        $shifts = DB::table('shifts')->pluck('id', 'name');
        $rows = []; $errors = []; $line = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $line++;
            if (count($values) !== count($headers) || !array_filter($values, fn ($v) => trim((string) $v) !== '')) continue;
            $row = array_combine($headers, array_map('trim', $values));
            $row['code'] = strtoupper($row['code']);
            $row['shift_id'] = $shifts[$row['shift']] ?? null;
            $validator = Validator::make($row, $this->employeeRules());
            if ($validator->fails()) $errors[] = 'Row '.$line.': '.$validator->errors()->first();
            else { unset($row['shift']); $rows[] = $row; }
        }
        fclose($handle);
        if ($errors) return back()->withErrors(['file' => implode(' ', array_slice($errors, 0, 8))]);
        DB::table('employees')->insert($rows);
        return back()->with('success', count($rows).' employees imported.');
    }

    private function employeeRules(): array
    {
        return [
            'code' => ['required', 'alpha_dash:ascii', 'max:24', 'unique:employees,code'],
            'name' => ['required', 'string', 'max:100'], 'department' => ['required', 'string', 'max:80'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'joined_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
        ];
    }

    public function shifts()
    {
        $this->permission('shifts');
        return view('shifts', ['shifts' => DB::table('shifts as s')->leftJoin('employees as e', 'e.shift_id', '=', 's.id')
            ->select('s.*')->selectRaw('COUNT(e.id) as employee_count')->groupBy('s.id', 's.name', 's.starts_at', 's.ends_at', 's.grace_minutes')
            ->orderBy('s.starts_at')->get()]);
    }

    public function addShift(Request $request)
    {
        $this->permission('shifts');
        DB::table('shifts')->insert($request->validate($this->shiftRules()));
        return back()->with('success', 'Shift added.');
    }

    public function updateShift(Request $request, int $shift)
    {
        $this->permission('shifts');
        $rules = $this->shiftRules();
        $rules['name'] = ['required', 'string', 'max:80', Rule::unique('shifts')->ignore($shift)];
        abort_unless(DB::table('shifts')->where('id', $shift)->update($request->validate($rules)) !== false, 404);
        return back()->with('success', 'Shift updated.');
    }

    public function deleteShift(int $shift)
    {
        $this->permission('shifts');
        if (DB::table('employees')->where('shift_id', $shift)->exists()) return back()->withErrors(['shift' => 'Reassign employees before deleting this shift.']);
        abort_unless(DB::table('shifts')->where('id', $shift)->delete(), 404);
        return back()->with('success', 'Shift deleted.');
    }

    private function shiftRules(): array
    {
        return ['name' => ['required', 'string', 'max:80', 'unique:shifts,name'], 'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'], 'grace_minutes' => ['required', 'integer', 'min:0', 'max:180']];
    }

    public function users()
    {
        $this->superAdmin();
        return view('users', ['users' => User::query()->orderBy('name')->get()]);
    }

    public function addManager(Request $request)
    {
        $this->superAdmin();
        $data = $request->validate(['name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'alpha_dash:ascii', 'min:3', 'max:50', 'unique:users,username'],
            'password' => ['required', 'string', 'min:10', 'regex:/\A[^\x00]{1,72}\z/'],
            'permissions' => ['required', 'array', 'min:1'], 'permissions.*' => [Rule::in(self::PERMISSIONS)]]);
        User::create($data + ['email' => strtolower($data['username']).'@manager.local', 'role' => 'manager']);
        return back()->with('success', 'Manager account created.');
    }

    public function updateManager(Request $request, int $user)
    {
        $this->superAdmin();
        $manager = User::query()->whereKey($user)->where('role', 'manager')->firstOrFail();
        $data = $request->validate(['name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'alpha_dash:ascii', 'min:3', 'max:50', Rule::unique('users')->ignore($manager->id)],
            'permissions' => ['required', 'array', 'min:1'], 'permissions.*' => [Rule::in(self::PERMISSIONS)]]);
        $data['email'] = strtolower($data['username']).'@manager.local';
        $manager->update($data);
        return back()->with('success', 'Manager access updated.');
    }

    public function updateManagerPassword(Request $request, int $user)
    {
        $this->superAdmin();
        $manager = User::query()->whereKey($user)->where('role', 'manager')->firstOrFail();
        $data = $request->validate(['password' => ['required', 'string', 'min:10', 'confirmed', 'regex:/\A[^\x00]{1,72}\z/']]);
        $manager->update(['password' => $data['password']]);
        return back()->with('success', 'Manager password updated.');
    }

    public function deleteManager(int $user)
    {
        $this->superAdmin();
        abort_if($user === auth()->id(), 422, 'You cannot delete your own account.');
        abort_unless(User::query()->whereKey($user)->where('role', 'manager')->delete(), 404);
        return back()->with('success', 'Manager account deleted.');
    }

    private function reportFilters(Request $request): array
    {
        $today = CarbonImmutable::today(self::TIMEZONE);
        return $request->validate(['from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
            'status' => ['nullable', Rule::in(self::STATUSES)], 'employee_id' => ['nullable', 'integer', 'exists:employees,id']])
            + ['from' => $today->startOfMonth()->toDateString(), 'to' => $today->toDateString(), 'status' => '', 'employee_id' => ''];
    }

    private function reportQuery(array $filters)
    {
        $query = DB::table('attendance as a')->join('employees as e', 'e.id', '=', 'a.employee_id')->leftJoin('shifts as s', 's.id', '=', 'e.shift_id')
            ->whereBetween('a.work_date', [$filters['from'], $filters['to']]);
        if ($filters['status']) $query->where('a.status', $filters['status']);
        if ($filters['employee_id']) $query->where('e.id', $filters['employee_id']);
        return $query->select('a.*', 'e.code', 'e.name', 'e.department', 's.name as shift_name')->orderByDesc('a.work_date')->orderBy('e.name');
    }

    public function reports(Request $request)
    {
        $this->permission('reports');
        $filters = $this->reportFilters($request);
        $base = $this->reportQuery($filters);
        $summary = (clone $base)->reorder()->select('a.status')->selectRaw('COUNT(*) total')->groupBy('a.status')->pluck('total', 'a.status');
        return view('reports', ['filters' => $filters, 'summary' => $summary, 'statuses' => self::STATUSES,
            'employees' => DB::table('employees')->orderBy('name')->get(['id', 'name', 'code']), 'rows' => $base->paginate(25)->withQueryString()]);
    }

    public function exportReport(Request $request)
    {
        $this->permission('reports');
        $filters = $this->reportFilters($request);
        return response()->streamDownload(function () use ($filters) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date','Code','Employee','Department','Shift','Status','Punch-in','Break start','Break end','Permission start','Permission end','Punch-out','Note'], ',', '"', '');
            foreach ($this->reportQuery($filters)->cursor() as $row) {
                $cells = [$row->work_date,$row->code,$row->name,$row->department,$row->shift_name,$row->status,$row->checked_in,$row->break_started,$row->break_ended,$row->permission_started,$row->permission_ended,$row->checked_out,$row->note];
                fputcsv($out, array_map(fn ($v) => preg_match('/^\s*[=+@-]|^[\t\r\n]/', (string) $v) ? "'".$v : $v, $cells), ',', '"', '');
            }
            fclose($out);
        }, 'attendance-report-'.$filters['from'].'-'.$filters['to'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
