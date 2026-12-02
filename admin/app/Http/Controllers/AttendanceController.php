<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AttendanceController extends Controller
{
    private const STATUSES = ['Present', 'Late', 'On leave'];
    private const TIMEZONE = 'Asia/Kolkata';

    private function permission(string $permission): void
    {
        abort_unless(auth()->user()?->canAccess($permission), 403);
    }

    private function filters(Request $request): array
    {
        $today = CarbonImmutable::today(self::TIMEZONE)->toDateString();
        return $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$today],
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...self::STATUSES, 'Unmarked'])],
        ]) + ['date' => $today, 'q' => '', 'status' => ''];
    }

    private function roster(string $date)
    {
        return DB::table('employees as e')
            ->leftJoin('shifts as s', 's.id', '=', 'e.shift_id')
            ->leftJoin('attendance as a', function (JoinClause $join) use ($date) {
                $join->on('a.employee_id', '=', 'e.id')->where('a.work_date', $date);
            })
            ->where('e.joined_on', '<=', $date);
    }

    private function filteredRoster(array $filters)
    {
        $query = $this->roster($filters['date']);
        if (!empty($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($search) => $search->whereLike('e.name', $term)
                ->orWhereLike('e.code', $term)->orWhereLike('e.department', $term));
        }
        if ($filters['status'] === 'Unmarked') {
            $query->whereNull('a.status');
        } elseif (!empty($filters['status'])) {
            $query->where('a.status', $filters['status']);
        }
        return $query->orderBy('e.name')->orderBy('e.id')
            ->select('e.id', 'e.code', 'e.name', 'e.department', 's.name as shift_name', 's.starts_at as shift_starts_at',
                's.ends_at as shift_ends_at', 's.grace_minutes', 'a.status', 'a.checked_in', 'a.break_started',
                'a.break_ended', 'a.permission_started', 'a.permission_ended', 'a.checked_out', 'a.note');
    }

    public function index(Request $request)
    {
        $this->permission($request->routeIs('dashboard') ? 'overview' : 'attendance');
        $filters = $this->filters($request);
        $filters['date'] ??= CarbonImmutable::today(self::TIMEZONE)->toDateString();
        $date = CarbonImmutable::parse($filters['date'], self::TIMEZONE);
        $counts = $this->roster($filters['date'])
            ->selectRaw("COALESCE(a.status, 'Unmarked') AS label, COUNT(*) AS total")
            ->groupBy('a.status')->pluck('total', 'label');
        $trend = DB::table('attendance')
            ->whereBetween('work_date', [$date->subDays(6)->toDateString(), $filters['date']])
            ->whereIn('status', ['Present', 'Late'])
            ->selectRaw('work_date, COUNT(*) AS total')
            ->groupBy('work_date')->pluck('total', 'work_date');
        $days = collect(range(6, 0))->map(fn ($offset) => $date->subDays($offset));

        return view('dashboard', [
            'filters' => $filters, 'date' => $date, 'counts' => $counts,
            'trend' => $trend, 'days' => $days, 'statuses' => self::STATUSES,
            'rows' => $this->filteredRoster($filters)->paginate(10)->withQueryString(),
        ]);
    }

    public function employees()
    {
        return view('employees', [
            'employees' => DB::table('employees as e')->leftJoin('shifts as s', 's.id', '=', 'e.shift_id')
                ->orderBy('e.name')->select('e.*', 's.name as shift_name')->paginate(20),
            'shifts' => DB::table('shifts')->orderBy('starts_at')->orderBy('name')->get(),
        ]);
    }

    public function addShift(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:shifts,name'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:180'],
        ]);
        DB::table('shifts')->insert($data);
        return back()->with('success', 'Shift added.');
    }

    public function addEmployee(Request $request)
    {
        $request->merge(['code' => is_string($code = $request->input('code')) ? strtoupper(trim($code)) : $code]);
        $data = $request->validate([
            'code' => ['required', 'alpha_dash:ascii', 'max:24', 'unique:employees'],
            'name' => ['required', 'string', 'max:100'],
            'department' => ['required', 'string', 'max:80'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'password' => ['required', 'string', 'min:10', 'regex:/\A[^\x00]{1,72}\z/'],
            'joined_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
        ]);
        $data['password'] = Hash::make($data['password']);
        DB::table('employees')->insert($data);
        return back()->with('success', 'Employee added.');
    }

    public function assignShift(Request $request, int $employee)
    {
        $data = $request->validate(['shift_id' => ['required', 'integer', 'exists:shifts,id']]);
        abort_unless(DB::table('employees')->where('id', $employee)->update($data), 404);
        return back()->with('success', 'Employee shift updated.');
    }

    public function resetPassword(Request $request, int $employee)
    {
        $data = $request->validate(['password' => ['required', 'string', 'min:10', 'regex:/\A[^\x00]{1,72}\z/']]);
        abort_unless(DB::table('employees')->where('id', $employee)->update([
            'password' => Hash::make($data['password']),
        ]), 404);
        return back()->with('success', 'Employee password updated.');
    }

    private function lockEmployeeForAttendance(int $employeeId): object
    {
        $lock = DB::getDriverName() === 'pgsql' ? 'for update of e' : true;
        $employee = DB::table('employees as e')->leftJoin('shifts as s', 's.id', '=', 'e.shift_id')
            ->where('e.id', $employeeId)->lock($lock)
            ->select('e.id', 'e.code', 'e.name', 'e.joined_on', 's.starts_at as shift_starts_at', 's.grace_minutes')->first();

        abort_unless($employee, 404);

        return $employee;
    }

    public function save(Request $request)
    {
        $this->permission('attendance');
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'work_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.CarbonImmutable::today(self::TIMEZONE)->toDateString()],
            'status' => ['required', Rule::in(self::STATUSES)],
            'checked_in' => ['nullable', 'required_if:status,Present,Late', 'date_format:H:i'],
            'break_started' => ['nullable', 'date_format:H:i', 'after_or_equal:checked_in'],
            'break_ended' => ['nullable', 'required_with:break_started', 'date_format:H:i', 'after_or_equal:break_started'],
            'permission_started' => ['nullable', 'date_format:H:i', 'after_or_equal:checked_in'],
            'permission_ended' => ['nullable', 'required_with:permission_started', 'date_format:H:i', 'after_or_equal:permission_started'],
            'checked_out' => ['nullable', 'date_format:H:i', 'after_or_equal:checked_in'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($data) {
            $employee = $this->lockEmployeeForAttendance($data['employee_id']);
            if ($data['work_date'] < $employee->joined_on) {
                throw \Illuminate\Validation\ValidationException::withMessages(['work_date' => 'Choose a date on or after the employee start date.']);
            }
            $worked = in_array($data['status'], ['Present', 'Late'], true);
            if ($worked && $employee->shift_starts_at) {
                $lateAfter = CarbonImmutable::createFromFormat('H:i:s', $employee->shift_starts_at, self::TIMEZONE)
                    ->addMinutes((int) $employee->grace_minutes)->format('H:i');
                $data['status'] = $data['checked_in'] > $lateAfter ? 'Late' : 'Present';
            }
            $key = ['employee_id' => $data['employee_id'], 'work_date' => $data['work_date']];
            $previous = DB::table('attendance')->where($key)->first();
            $values = [
                'status' => $data['status'], 'note' => $data['note'] ?? null,
                'checked_in' => $worked ? $data['checked_in'] : null,
                'break_started' => $worked ? ($data['break_started'] ?? null) : null,
                'break_ended' => $worked ? ($data['break_ended'] ?? null) : null,
                'permission_started' => $worked ? ($data['permission_started'] ?? null) : null,
                'permission_ended' => $worked ? ($data['permission_ended'] ?? null) : null,
                'checked_out' => $worked ? ($data['checked_out'] ?? null) : null,
            ];
            DB::table('attendance')->upsert([$key + $values], ['employee_id', 'work_date'], array_keys($values));
            $this->recordAttendanceActivity($previous ? 'Attendance edited' : 'Attendance recorded', $employee, $data['work_date'], $previous, $values);
        });

        return back()->with('success', 'Attendance saved.');
    }

    public function quickAction(Request $request)
    {
        $this->permission('attendance');
        $today = CarbonImmutable::today(self::TIMEZONE)->toDateString();
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'work_date' => ['required', 'date_format:Y-m-d', Rule::in([$today])],
            'action' => ['required', Rule::in(['punch_in', 'break_start', 'break_end', 'permission_start', 'permission_end', 'punch_out', 'leave'])],
        ], ['work_date.in' => 'Quick actions are available for today only. Use Edit for earlier dates.']);

        $message = DB::transaction(function () use ($data, $today) {
            $employee = $this->lockEmployeeForAttendance($data['employee_id']);
            if ($today < $employee->joined_on) {
                throw \Illuminate\Validation\ValidationException::withMessages(['employee_id' => 'This employee has not reached their start date.']);
            }

            $record = DB::table('attendance')->where('employee_id', $employee->id)->where('work_date', $today)->lockForUpdate()->first();
            $time = CarbonImmutable::now(self::TIMEZONE)->format('H:i:s');
            $fail = fn (string $text) => throw \Illuminate\Validation\ValidationException::withMessages(['action' => $text]);
            $action = match ($data['action']) {
                'punch_in' => 'Punched in', 'punch_out' => 'Punched out', 'break_start' => 'Break started',
                'break_end' => 'Break ended', 'permission_start' => 'Permission started',
                'permission_end' => 'Permission ended', 'leave' => 'Marked on leave',
            };
            $update = function (array $values) use ($action, $employee, $today, $record) {
                DB::table('attendance')->where('employee_id', $employee->id)->where('work_date', $today)->update($values);
                $this->recordAttendanceActivity($action, $employee, $today, $record, $values);
            };

            if ($data['action'] === 'leave') {
                $status = 'On leave';
                $values = [
                    'status' => $status,
                    'checked_in' => null, 'break_started' => null, 'break_ended' => null,
                    'permission_started' => null, 'permission_ended' => null, 'checked_out' => null,
                ];
                DB::table('attendance')->upsert([['employee_id' => $employee->id, 'work_date' => $today] + $values],
                    ['employee_id', 'work_date'], array_keys($values));
                $this->recordAttendanceActivity($action, $employee, $today, $record, $values);
                return $status.' marked.';
            }

            if ($data['action'] === 'punch_in') {
                if ($record) {
                    $fail('Attendance is already marked for this employee today.');
                }
                $status = 'Present';
                if ($employee->shift_starts_at) {
                    $lateAfter = CarbonImmutable::createFromFormat('H:i:s', $employee->shift_starts_at, self::TIMEZONE)
                        ->addMinutes((int) $employee->grace_minutes)->format('H:i:s');
                    $status = $time > $lateAfter ? 'Late' : 'Present';
                }
                DB::table('attendance')->insert(['employee_id' => $employee->id, 'work_date' => $today,
                    'status' => $status, 'checked_in' => $time]);
                $this->recordAttendanceActivity($action, $employee, $today, null, ['status' => $status, 'checked_in' => $time]);
                return 'Punch-in recorded'.($status === 'Late' ? ' as late.' : '.');
            }

            if (!$record || !in_array($record->status, ['Present', 'Late'], true) || !$record->checked_in) {
                $fail('Punch in the employee before recording this action.');
            }
            if ($record->checked_out) {
                $fail('This employee has already punched out.');
            }

            return match ($data['action']) {
                'break_start' => $record->break_started ? $fail('Break has already been started.') :
                    tap('Break started.', fn () => $update(['break_started' => $time])),
                'break_end' => !$record->break_started ? $fail('Start the break first.') : ($record->break_ended ?
                    $fail('Break has already ended.') : tap('Break ended.', fn () => $update(['break_ended' => $time]))),
                'permission_start' => $record->permission_started ? $fail('Permission time has already started.') :
                    tap('Permission time started.', fn () => $update(['permission_started' => $time])),
                'permission_end' => !$record->permission_started ? $fail('Start permission time first.') : ($record->permission_ended ?
                    $fail('Permission time has already ended.') : tap('Permission time ended.', fn () => $update(['permission_ended' => $time]))),
                'punch_out' => ($record->break_started && !$record->break_ended) ? $fail('End the open break before punch-out.') :
                    (($record->permission_started && !$record->permission_ended) ? $fail('End permission time before punch-out.') :
                        tap('Punch-out recorded.', fn () => $update(['checked_out' => $time]))),
            };
        });

        return back()->with('success', $message);
    }

    private function recordAttendanceActivity(string $action, object $employee, string $date, ?object $previous, array $values): void
    {
        $before = ActivityLog::attendanceSnapshot($previous);
        ActivityLog::record($action, ActivityLog::employeeLabel($employee), [
            'work_date' => $date, 'before' => $before, 'after' => $values + $before,
        ]);
    }

    public function export(Request $request)
    {
        $this->permission('reports');
        $filters = $this->filters($request);
        $filters['date'] ??= CarbonImmutable::today(self::TIMEZONE)->toDateString();
        return response()->streamDownload(function () use ($filters) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Date', 'Code', 'Employee', 'Department', 'Shift', 'Status', 'Punch-in', 'Break start',
                'Break end', 'Permission start', 'Permission end', 'Punch-out', 'Note'], ',', '"', '');
            foreach ($this->filteredRoster($filters)->cursor() as $row) {
                $cells = [$filters['date'], $row->code, $row->name, $row->department, $row->shift_name, $row->status ?? 'Unmarked',
                    $row->checked_in, $row->break_started, $row->break_ended, $row->permission_started,
                    $row->permission_ended, $row->checked_out, $row->note];
                $cells = array_map(fn ($value) => preg_match('/^\\s*[=+@-]|^[\\t\\r\\n]/', (string) $value) ? "'".$value : $value, $cells);
                fputcsv($output, $cells, ',', '"', '');
            }
            fclose($output);
        }, 'attendance-'.$filters['date'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

