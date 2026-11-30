<div class="incident-detail">
    <div class="incident-detail-heading">
        <span class="incident-detail-date"><i class="fa-regular fa-calendar me-2" aria-hidden="true"></i>{{ $incident->incident_date?->format('d M Y') }}</span>
        <h6>{{ $incident->title }}</h6>
    </div>

    <div class="incident-detail-grid">
        <div class="incident-detail-item"><span>Priority</span><strong>{{ ucfirst($incident->priority) }}</strong></div>
        <div class="incident-detail-item"><span>Trip Related</span><strong>{{ $incident->is_trip_related ? 'Yes' : 'No' }}</strong></div>
        <div class="incident-detail-item"><span>Trip Sheet Entry Code</span><strong>{{ $incident->tripEntry?->code ?: '-' }}</strong></div>
        <div class="incident-detail-item"><span>Issue</span><strong>{{ $incident->custom_issue ?: $incident->issue_label }}</strong></div>
        <div class="incident-detail-item"><span>Sub Issue</span><strong>{{ $incident->sub_issue_label ?: '-' }}</strong></div>
        <div class="incident-detail-item incident-detail-wide"><span>Remarks</span><p>{{ $incident->remarks }}</p></div>
    </div>

    <div class="incident-detail-audit">
        <div><span>Created By</span><strong>{{ $incident->creator?->name ?: '-' }}</strong></div>
        <div><span>Created At</span><strong>{{ $incident->created_at?->format('d M Y h:i A') }}</strong></div>
        @if($incident->updated_by)
            <div><span>Last Updated By</span><strong>{{ $incident->updater?->name ?: '-' }}</strong></div>
            <div><span>Last Updated At</span><strong>{{ $incident->updated_at?->format('d M Y h:i A') }}</strong></div>
        @endif
    </div>
    <div class="modal-btns-last mt-3"><button type="button" class="modal-btn-1" data-bs-dismiss="modal">Close</button></div>
</div>
