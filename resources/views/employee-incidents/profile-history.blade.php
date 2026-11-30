@can('employee-incidents.view')
    <div class="col-lg-12 mb-3">
        <div class="v-preview-widget s-preview-address">
            <h6>Remarks / Incidents</h6>
            <a href="{{ route('employee-incidents.index', $record) }}">View all records</a>
            <ul>
                @forelse(\App\Models\EmployeeIncident::where('user_id', $record->id)->with('creator')->orderByDesc('incident_date')->orderByDesc('id')->limit(5)->get() as $incident)
                    <li><strong>{{ $incident->incident_date?->format('d M Y') }} — {{ $incident->title }}</strong>
                        <span>{{ $incident->custom_issue ?: $incident->issue_label }}{{ $incident->sub_issue_label ? ' / ' . $incident->sub_issue_label : '' }}:
                            {{ $incident->remarks }} ({{ $incident->creator?->name ?: '-' }})</span>
                    </li>
                @empty<li>No remarks or incidents recorded.</li>@endforelse
            </ul>
        </div>
    </div>
@endcan
