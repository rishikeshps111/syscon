@foreach (['gender' => ['male' => 'Male', 'female' => 'Female', 'other' => 'Other'], 'marital_status' => ['single' => 'Single', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed']] as $field => $options)
    <div class="col-lg-4 o-f-inp mb-3">
        <label for="{{ $field }}">{{ ucwords(str_replace('_', ' ', $field)) }} <span class="text-danger">*</span></label>
        <select id="{{ $field }}" name="{{ $field }}" class="form-select shadow-none" required>
            <option value="">--- Select ---</option>
            @foreach ($options as $value => $label)
                <option value="{{ $value }}" @selected(old($field, $profile?->$field) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error($field) <span class="text-danger">{{ $message }}</span> @enderror
    </div>
@endforeach
<div class="col-lg-4 o-f-inp mb-3">
    <label for="spouse_name">Spouse Name <span class="text-danger spouse-required">*</span></label>
    <input id="spouse_name" name="spouse_name" class="form-control shadow-none" value="{{ old('spouse_name', $profile?->spouse_name) }}">
    @error('spouse_name') <span class="text-danger">{{ $message }}</span> @enderror
</div>
@foreach (['educational_qualification' => ['Educational Qualification', false], 'identification_mark' => ['Identification Mark', true]] as $field => [$label, $required])
    <div class="col-lg-4 o-f-inp mb-3">
        <label for="{{ $field }}">{{ $label }} @if($required)<span class="text-danger">*</span>@endif</label>
        <input id="{{ $field }}" name="{{ $field }}" class="form-control shadow-none" value="{{ old($field, $profile?->$field) }}" @if($required) required @endif>
        @error($field) <span class="text-danger">{{ $message }}</span> @enderror
    </div>
@endforeach
<div class="col-lg-4 o-f-inp mb-3">
    <label for="blood_group">Blood Group</label>
    <select id="blood_group" name="blood_group" class="form-select shadow-none">
        <option value="">--- Select ---</option>
        @foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $group)
            <option value="{{ $group }}" @selected(old('blood_group', $profile?->blood_group) === $group)>{{ $group }}</option>
        @endforeach
    </select>
    @error('blood_group') <span class="text-danger">{{ $message }}</span> @enderror
</div>
<div class="col-lg-4 o-f-inp mb-3">
    <label for="exit_date">Exit Date</label>
    <input type="date" id="exit_date" name="exit_date" class="form-control shadow-none" value="{{ old('exit_date', $profile?->exit_date?->format('Y-m-d')) }}">
    @error('exit_date') <span class="text-danger">{{ $message }}</span> @enderror
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const status = document.getElementById('marital_status');
    const spouse = document.getElementById('spouse_name');
    const marker = document.querySelector('.spouse-required');
    function updateSpouse() {
        const married = status.value === 'married';
        spouse.required = married;
        marker.hidden = !married;
        if (!married) spouse.value = '';
    }
    status.addEventListener('change', updateSpouse);
    updateSpouse();
});
</script>
