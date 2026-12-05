@foreach (['bank_name' => 'Bank Name', 'bank_branch' => 'Bank Branch'] as $field => $label)
    <div class="col-lg-6 o-f-inp mb-3">
        <label for="{{ $field }}">{{ $label }} <span class="text-danger">*</span></label>
        <input id="{{ $field }}" name="{{ $field }}" class="form-control shadow-none" value="{{ old($field, $profile?->$field) }}" required>
        @error($field) <span class="text-danger">{{ $message }}</span> @enderror
    </div>
@endforeach
