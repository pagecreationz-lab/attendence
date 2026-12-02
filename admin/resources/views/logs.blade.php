@extends('layout')
@section('title', 'Logs')
@section('content')
<div class="page-heading"><h1>Activity logs</h1></div>
<section class="card">
    <div class="table-wrap">
        <table class="activity-log">
            <thead><tr><th>Time (IST)</th><th>Performed by</th><th>Activity</th><th>Record</th><th>Details</th></tr></thead>
            <tbody>
            @forelse($logs as $log)
                <tr>
                    <td><time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->setTimezone('Asia/Kolkata')->format('d M Y, H:i:s') }}</time></td>
                    <td>{{ $log->actor_name }} @if($log->actor_username)<small class="table-subtitle">{{ '@'.$log->actor_username }}</small>@endif</td>
                    <td><strong>{{ $log->action }}</strong></td>
                    <td>{{ $log->subject }}</td>
                    <td>
                        @if($log->details)
                            <details>
                                <summary>View details</summary>
                                @foreach($log->details as $label => $value)
                                    @if(is_array($value))
                                        @if($value)
                                            <strong>{{ str($label)->headline() }}</strong>
                                            <dl>
                                                @foreach($value as $field => $fieldValue)
                                                    <dt>{{ str($field)->headline() }}</dt>
                                                    <dd>{{ is_array($fieldValue) ? (implode(', ', $fieldValue) ?: '—') : ($fieldValue ?? '—') }}</dd>
                                                @endforeach
                                            </dl>
                                        @endif
                                    @else
                                        <p><strong>{{ str($label)->headline() }}</strong> {{ $value ?? '—' }}</p>
                                    @endif
                                @endforeach
                            </details>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td class="empty" colspan="5">No activity has been recorded yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('pagination', ['items' => $logs])
</section>
@endsection
