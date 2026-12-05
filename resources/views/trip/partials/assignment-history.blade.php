<div class="main-table-container mt-3">
    <h4>Driver and bus assignment history</h4>
    <div class="table-responsive">
        <table class="table table-striped align-middle">
            <thead><tr><th>Trip code</th><th>Changed by</th><th>Date and time</th><th>Driver</th><th>Bus</th><th>Source</th></tr></thead>
            <tbody>
                @forelse($assignmentHistory as $change)
                    <tr>
                        <td>{{ $change->trip_code ?? $change->entry?->code ?? '#'.$change->trip_sheet_entry_id }}</td>
                        <td>{{ $change->actor?->name ?? 'Deleted user' }}</td>
                        <td>{{ $change->changed_at?->timezone(config('app.timezone'))->format('d-m-Y h:i A') }}</td>
                        <td>{{ $change->oldDriver?->user?->name ?? 'None' }} → {{ $change->newDriver?->user?->name ?? 'None' }}</td>
                        <td>{{ $change->oldVehicle?->vehicle_no ?? 'None' }} → {{ $change->newVehicle?->vehicle_no ?? 'None' }}</td>
                        <td>{{ in_array($change->source, ['driver_api', 'vehicle_api'], true) ? 'Application' : ucfirst(str_replace('_', ' ', $change->source)) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">No assignment changes recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($assignmentHistory instanceof \Illuminate\Contracts\Pagination\Paginator)
        {{ $assignmentHistory->links('pagination::bootstrap-5') }}
    @endif
</div>
