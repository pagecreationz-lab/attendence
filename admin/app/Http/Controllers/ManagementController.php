<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManagementController extends Controller
{
    private const TIMEZONE = 'Asia/Kolkata';
    private const STATUSES = ['Present', 'Late', 'On leave'];
    private const PERMISSIONS = ['overview', 'attendance', 'shifts', 'reports', 'employees'];
    private const EMPLOYEE_FIELDS = ['code', 'name', 'department', 'shift_id', 'joined_on', 'company_name', 'verification_id_type'];
    private const VERIFICATION_TYPES = ['pan' => 'PAN', 'aadhaar' => 'Aadhaar', 'driving_license' => 'Driving License'];
    private const VERIFICATION_PATTERNS = [
        'pan' => '/\A[A-Z]{5}[0-9]{4}[A-Z]\z/',
        'aadhaar' => '/\A[0-9]{4}\z/',
        'driving_license' => '/\A[A-Z0-9]{10,32}\z/',
    ];
    private const SHIFT_FIELDS = ['name', 'starts_at', 'ends_at', 'grace_minutes'];
    private const MANAGER_FIELDS = ['name', 'username', 'permissions'];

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
                ->orderBy('e.name')->select('e.id', 'e.code', 'e.name', 'e.department', 'e.shift_id', 'e.joined_on',
                    'e.company_name', 'e.verification_id_type', 'e.verification_id_last_four', 's.name as shift_name')->paginate(20),
            'shifts' => DB::table('shifts')->orderBy('starts_at')->orderBy('name')->get(),
            'verificationTypes' => self::VERIFICATION_TYPES,
        ]);
    }

    public function addEmployee(Request $request)
    {
        $this->permission('employees');
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $this->employeeVerificationData($this->employeeFormData($request));
        DB::transaction(function () use ($data) {
            $id = DB::table('employees')->insertGetId($data);
            ActivityLog::record('Employee created', ActivityLog::employeeLabel((object) ($data + ['id' => $id])), [
                'after' => Arr::only($data, self::EMPLOYEE_FIELDS),
            ]);
        });
        return back()->with('success', 'Employee added.');
    }

    public function updateEmployee(Request $request, int $employee)
    {
        $this->permission('employees');
        abort_unless(DB::table('employees')->where('id', $employee)->exists(), 404);
        $data = $this->employeeFormData($request, $employee);
        DB::transaction(function () use ($employee, $data) {
            $query = DB::table('employees')->where('id', $employee);
            $previous = $query->lockForUpdate()->first();
            abort_unless($previous, 404);
            $data = $this->employeeVerificationData($data, $previous);
            $query->update($data);
            ActivityLog::record('Employee updated', ActivityLog::employeeLabel($previous), [
                'before' => Arr::only((array) $previous, self::EMPLOYEE_FIELDS),
                'after' => Arr::only($data + (array) $previous, self::EMPLOYEE_FIELDS),
            ]);
        });
        return back()->with('success', 'Employee updated.');
    }

    public function deleteEmployee(int $employee)
    {
        $this->permission('employees');
        DB::transaction(function () use ($employee) {
            $previous = DB::table('employees')->where('id', $employee)->lockForUpdate()->first();
            abort_unless($previous, 404);
            $subject = ActivityLog::employeeLabel($previous);
            $attendance = DB::table('attendance')->where('employee_id', $employee);
            $attendance->chunkById(500, function ($records) use ($subject) {
                ActivityLog::recordBatch($records->map(fn ($record) => [
                    'action' => 'Attendance deleted with employee',
                    'subject' => $subject,
                    'details' => ['work_date' => $record->work_date, 'before' => ActivityLog::attendanceSnapshot($record)],
                ])->all());
            });
            $removed = $attendance->delete();
            DB::table('employees')->where('id', $employee)->delete();
            ActivityLog::record('Employee deleted', $subject, [
                'attendance_records_removed' => $removed,
                'before' => Arr::only((array) $previous, self::EMPLOYEE_FIELDS),
            ]);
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
            else $rows[] = $validator->validated();
        }
        fclose($handle);
        if ($errors) return back()->withErrors(['file' => implode(' ', array_slice($errors, 0, 8))]);
        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 500) as $batch) {
                DB::table('employees')->insert($batch);
                $employees = DB::table('employees')->whereIn('code', array_column($batch, 'code'))->orderBy('id')->get();
                ActivityLog::recordBatch($employees->map(fn ($employee) => [
                    'action' => 'Employee imported',
                    'subject' => ActivityLog::employeeLabel($employee),
                    'details' => ['after' => Arr::only((array) $employee, self::EMPLOYEE_FIELDS)],
                ])->all());
            }
        });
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

    private function employeeFormData(Request $request, ?int $employee = null): array
    {
        $reference = $request->input('verification_id_number');
        if (is_string($reference)) {
            $request->merge(['verification_id_number' => strtoupper(trim($reference))]);
        }

        $rules = $this->employeeRules();
        if ($employee !== null) {
            $rules['code'] = ['required', 'alpha_dash:ascii', 'max:24', Rule::unique('employees')->ignore($employee)];
        }

        return $request->validate($rules + [
            'company_name' => ['nullable', 'string', 'max:120'],
            'verification_id_type' => ['nullable', 'required_with:verification_id_number', Rule::in(array_keys(self::VERIFICATION_TYPES))],
            'verification_id_number' => ['nullable', 'string', 'max:32'],
        ]);
    }

    private function employeeVerificationData(array $data, ?object $previous = null): array
    {
        $number = Arr::pull($data, 'verification_id_number');
        if (!array_key_exists('verification_id_type', $data)) {
            return $data;
        }

        $type = $data['verification_id_type'];
        if ($type === null) {
            return $data + ['verification_id_last_four' => null, 'verification_id_encrypted' => null];
        }
        if ($number === null && $previous?->verification_id_type === $type && $previous->verification_id_last_four !== null) {
            return $data;
        }
        if ($type === 'driving_license' && $number !== null) {
            $number = str_replace([' ', '-'], '', $number);
        }
        if ($number === null || !preg_match(self::VERIFICATION_PATTERNS[$type], $number)) {
            $message = match ($type) {
                'aadhaar' => 'Enter the last four digits shown on the masked Aadhaar.',
                'pan' => 'Enter the complete 10-character PAN.',
                'driving_license' => 'Enter the complete Driving License number using letters, digits, spaces or hyphens.',
            };
            throw ValidationException::withMessages(['verification_id_number' => $message]);
        }

        return $data + [
            'verification_id_last_four' => substr($number, -4),
            'verification_id_encrypted' => $type === 'aadhaar' ? null : Crypt::encryptString($number),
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
        $data = $request->validate($this->shiftRules());
        DB::transaction(function () use ($data) {
            $id = DB::table('shifts')->insertGetId($data);
            ActivityLog::record('Shift created', $data['name'].' (#'.$id.')', ['after' => $data]);
        });
        return back()->with('success', 'Shift added.');
    }

    public function updateShift(Request $request, int $shift)
    {
        $this->permission('shifts');
        $rules = $this->shiftRules();
        $rules['name'] = ['required', 'string', 'max:80', Rule::unique('shifts')->ignore($shift)];
        $data = $request->validate($rules);
        DB::transaction(function () use ($shift, $data) {
            $query = DB::table('shifts')->where('id', $shift);
            $previous = $query->lockForUpdate()->first();
            abort_unless($previous, 404);
            $query->update($data);
            ActivityLog::record('Shift updated', "$previous->name (#$shift)", [
                'before' => Arr::only((array) $previous, self::SHIFT_FIELDS), 'after' => $data,
            ]);
        });
        return back()->with('success', 'Shift updated.');
    }

    public function deleteShift(int $shift)
    {
        $this->permission('shifts');
        $deleted = DB::transaction(function () use ($shift) {
            $query = DB::table('shifts')->where('id', $shift);
            $previous = $query->lockForUpdate()->first();
            abort_unless($previous, 404);
            if (DB::table('employees')->where('shift_id', $shift)->exists()) {
                return false;
            }
            $query->delete();
            ActivityLog::record('Shift deleted', "$previous->name (#$shift)", ['before' => Arr::only((array) $previous, self::SHIFT_FIELDS)]);

            return true;
        });
        if (!$deleted) return back()->withErrors(['shift' => 'Reassign employees before deleting this shift.']);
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

    public function logs()
    {
        $this->superAdmin();

        return view('logs', ['logs' => ActivityLog::query()->orderByDesc('id')->paginate(30)]);
    }

    public function addManager(Request $request)
    {
        $this->superAdmin();
        $data = $request->validate(['name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'alpha_dash:ascii', 'min:3', 'max:50', 'unique:users,username'],
            'password' => ['required', 'string', 'min:10', 'regex:/\A[^\x00]{1,72}\z/'],
            'permissions' => ['required', 'array', 'min:1'], 'permissions.*' => [Rule::in(self::PERMISSIONS)]]);
        DB::transaction(function () use ($data) {
            $manager = User::create($data + ['email' => strtolower($data['username']).'@manager.local', 'role' => 'manager']);
            ActivityLog::record('Manager account created', $this->managerLabel($manager), ['after' => $manager->only(self::MANAGER_FIELDS)]);
        });
        return back()->with('success', 'Manager account created.');
    }

    public function updateManager(Request $request, int $user)
    {
        $this->superAdmin();
        $manager = User::query()->whereKey($user)->where('role', 'manager')->firstOrFail();
        $data = $request->validate(['name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'alpha_dash:ascii', 'min:3', 'max:50', Rule::unique('users')->ignore($manager->id)],
            'permissions' => ['required', 'array', 'min:1'], 'permissions.*' => [Rule::in(self::PERMISSIONS)]]);
        DB::transaction(function () use ($user, $data) {
            $manager = User::query()->whereKey($user)->where('role', 'manager')->lockForUpdate()->firstOrFail();
            $previous = $manager->only(self::MANAGER_FIELDS);
            $subject = $this->managerLabel($manager);
            $manager->update($data + ['email' => strtolower($data['username']).'@manager.local']);
            ActivityLog::record('Manager account updated', $subject, ['before' => $previous, 'after' => $manager->only(self::MANAGER_FIELDS)]);
        });
        return back()->with('success', 'Manager access updated.');
    }

    public function updateManagerPassword(Request $request, int $user)
    {
        $this->superAdmin();
        $data = $request->validate(['password' => ['required', 'string', 'min:10', 'confirmed', 'regex:/\A[^\x00]{1,72}\z/']]);
        DB::transaction(function () use ($user, $data) {
            $manager = User::query()->whereKey($user)->where('role', 'manager')->lockForUpdate()->firstOrFail();
            $manager->update(['password' => $data['password']]);
            ActivityLog::record('Manager password reset', $this->managerLabel($manager));
        });
        return back()->with('success', 'Manager password updated.');
    }

    public function deleteManager(int $user)
    {
        $this->superAdmin();
        abort_if($user === auth()->id(), 422, 'You cannot delete your own account.');
        DB::transaction(function () use ($user) {
            $manager = User::query()->whereKey($user)->where('role', 'manager')->lockForUpdate()->firstOrFail();
            $manager->delete();
            ActivityLog::record('Manager account deleted', $this->managerLabel($manager), ['before' => $manager->only(self::MANAGER_FIELDS)]);
        });
        return back()->with('success', 'Manager account deleted.');
    }

    private function managerLabel(User $manager): string
    {
        return "$manager->name (@$manager->username, #$manager->id)";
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
