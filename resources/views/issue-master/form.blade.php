<form id="commonForm" class="row" method="POST" action="{{ $record ? route('issue-masters.update', [$type, $record]) : route('issue-masters.store', $type) }}">
    @csrf @if($record) @method('PUT') @endif
    <div class="col-lg-6 o-f-inp mb-2"><label for="code" class="form-label m-0">Code</label><input id="code" class="form-control shadow-none" value="{{ $generatedCode }}" disabled></div>
    @if($type === 'subcategories')
        <div class="col-lg-6 o-f-inp mb-2"><label for="issue_category_id" class="form-label m-0">Issue Category <span class="text-danger">*</span></label>
            <select id="issue_category_id" name="issue_category_id" class="form-select shadow-none" required><option value="">--- Select ---</option>
                @foreach($categories as $category) @if($category->is_active || $category->id === $record?->issue_category_id)<option value="{{ $category->id }}" @selected(old('issue_category_id', $record?->issue_category_id) == $category->id)>{{ $category->name }}</option>@endif @endforeach
            </select><span class="text-danger error-text issue_category_id_error"></span>
        </div>
    @endif
    <div class="col-lg-6 o-f-inp mb-2"><label for="name" class="form-label m-0">Name <span class="text-danger">*</span></label><input id="name" name="name" class="form-control shadow-none" value="{{ old('name', $record?->name) }}" required><span class="text-danger error-text name_error"></span></div>
    <div class="col-lg-6 o-f-inp mb-2"><label for="is_active" class="form-label m-0">Status <span class="text-danger">*</span></label><select id="is_active" name="is_active" class="form-select shadow-none"><option value="1" @selected(old('is_active', $record?->is_active ?? 1) == 1)>Active</option><option value="0" @selected(old('is_active', $record?->is_active ?? 1) == 0)>Inactive</option></select><span class="text-danger error-text is_active_error"></span></div>
    <div class="col-lg-12 mt-3 modal-btns-last"><button type="button" class="modal-btn-1" data-bs-dismiss="modal">Close</button><button type="submit" class="modal-btn-2">{{ $record ? 'Update' : 'Add' }}</button></div>
</form>
