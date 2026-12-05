<div class="action-btns justify-content-center">
    <div class="dropdown">
        <button type="button" class="dropdown-toggle tgle-cs-btns" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notification actions">
            <i class="fa-solid fa-ellipsis-vertical"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end dromenu-cs">
            <li><button type="button" class="dropdown-item d-flex align-items-center gap-2 view-batch" data-id="{{ $row->id }}"><svg width="17" height="17" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M1 8c1.8-2.8 4.1-4.2 7-4.2s5.2 1.4 7 4.2c-1.8 2.8-4.1 4.2-7 4.2S2.8 10.8 1 8Z"/><circle cx="8" cy="8" r="2.2"/></svg><span>View</span></button></li>
            @can('notifications.publish')
                @if($row->status === 'draft')
                    <li><button type="button" class="dropdown-item d-flex align-items-center gap-2 publish-batch" data-id="{{ $row->id }}"><svg width="17" height="17" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 1.5 1.5 7l5 2.2 2.2 5 5.8-12.7Z"/><path d="m6.5 9.2 8-7.7"/></svg><span>Publish</span></button></li>
                @else
                    <li><button type="button" class="dropdown-item d-flex align-items-center gap-2 retry-batch" data-id="{{ $row->id }}"><svg width="17" height="17" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13.5 6.5A5.7 5.7 0 1 0 14 9"/><path d="M13.5 2.5v4h-4"/></svg><span>Retry Failed</span></button></li>
                @endif
            @endcan
        </ul>
    </div>
</div>
