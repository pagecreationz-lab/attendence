<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class ActivityLog extends Model
{
    private const ATTENDANCE_FIELDS = [
        'status', 'checked_in', 'break_started', 'break_ended', 'permission_started',
        'permission_ended', 'checked_out', 'note',
    ];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public static function record(string $action, string $subject, array $details = []): void
    {
        self::recordBatch([['action' => $action, 'subject' => $subject, 'details' => $details]]);
    }

    public static function recordBatch(array $entries): void
    {
        $actor = auth()->user();
        $actorSnapshot = [
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'actor_username' => $actor->username,
            'created_at' => now(),
        ];

        self::query()->insert(array_map(function (array $entry) use ($actorSnapshot) {
            $entry['details'] = json_encode($entry['details'], JSON_THROW_ON_ERROR);

            return $entry + $actorSnapshot;
        }, $entries));
    }

    public static function employeeLabel(object $employee): string
    {
        return "$employee->name ($employee->code, #$employee->id)";
    }

    public static function attendanceSnapshot(?object $record): array
    {
        return Arr::only((array) $record, self::ATTENDANCE_FIELDS);
    }
}
