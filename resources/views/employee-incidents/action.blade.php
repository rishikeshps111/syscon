@canany(['employee-incidents.view', 'employee-incidents.edit', 'employee-incidents.delete'])
    <div class="action-btns">
        @can('employee-incidents.view')<button type="button" class="btn-edit incident-view-btn" data-id="{{ $incident->id }}" title="View"><i class="fa-solid fa-eye"></i></button>@endcan
        @can('employee-incidents.edit')<button type="button" class="btn-edit incident-form-btn" data-id="{{ $incident->id }}" title="Edit"><i class="fa-solid fa-pen-to-square"></i></button>@endcan
        @can('employee-incidents.delete')<button type="button" class="btn-delete incident-delete-btn" data-id="{{ $incident->id }}" title="Delete"><i class="fa-solid fa-trash"></i></button>@endcan
    </div>
@else<span class="text-muted">No Access</span>@endcanany
