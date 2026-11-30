@php($permission = $type === 'categories' ? 'issue-categories' : 'issue-subcategories')
@canany([$permission.'.edit', $permission.'.delete', $permission.'.status'])
    <div class="action-btns">
        @can($permission.'.status')<input type="checkbox" class="toggle-btn toggleStatus" data-id="{{ $row->id }}" data-status="{{ $row->is_active ? 1 : 0 }}" {{ $row->is_active ? 'checked' : '' }}>@endcan
        @can($permission.'.edit')<button type="button" class="btn-edit form-btn" data-id="{{ $row->id }}" title="Edit"><i class="fa-solid fa-pen-to-square"></i></button>@endcan
        @can($permission.'.delete')<button type="button" class="btn-delete" onclick="deleteRow('{{ $row->id }}')" title="Delete"><i class="fa-solid fa-trash"></i></button>@endcan
    </div>
@else<span class="text-muted">No Access</span>@endcanany
