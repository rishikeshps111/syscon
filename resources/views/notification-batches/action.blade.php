<div class="action-btns justify-content-center">
    <div class="dropdown">
        <button type="button" class="dropdown-toggle tgle-cs-btns" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notification actions">
            <i class="fa-solid fa-ellipsis-vertical"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end dromenu-cs">
            <li><button type="button" class="dropdown-item view-batch" data-id="{{ $row->id }}"><i class="fa-solid fa-eye me-2"></i>View</button></li>
            @can('notifications.publish')
                @if($row->status === 'draft')
                    <li><button type="button" class="dropdown-item publish-batch" data-id="{{ $row->id }}"><i class="fa-solid fa-paper-plane me-2"></i>Publish</button></li>
                @else
                    <li><button type="button" class="dropdown-item retry-batch" data-id="{{ $row->id }}"><i class="fa-solid fa-rotate-right me-2"></i>Retry Failed</button></li>
                @endif
            @endcan
        </ul>
    </div>
</div>
