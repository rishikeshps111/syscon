@section('title')
    {{ isset($record) ? 'Edit Driver' : 'Add Driver' }}
@endsection
<x-app-layout>
    @php
        $profile = $record->driverProfile ?? null;
        $countryCodes = [
            '+91' => '+91',
            '+1' => '+1',
            '+44' => '+44',
            '+61' => '+61',
            '+971' => '+971',
            '+65' => '+65',
            '+60' => '+60',
            '+81' => '+81',
            '+49' => '+49',
            '+33' => '+33',
        ];
        $selectedCountryCode = old('country_code', $record->country_code ?? '+91');
        $selectedAlternateCountryCode = old('alternate_country_code', $profile->alternate_country_code ?? '+91');
        $selectedEmergencyCountryCode = old('emergency_country_code', $profile->emergency_country_code ?? '+91');
        $avatarUrl = isset($record) ? $record->avatar_url : asset('assets/img/user.png');
    @endphp
    <section class="section dashboard section-top-padding">
        <div class="page-title">
            <h3>{{ isset($record) ? 'Edit Driver' : 'Add Driver' }}</h3>
            <nav>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item active">HRMS</li>
                    <li class="breadcrumb-item"><a href="{{ route('driver-management.index') }}">Driver Management</a>
                    </li>
                    <li class="breadcrumb-item active">{{ isset($record) ? 'Edit' : 'Add' }}</li>
                </ol>
            </nav>
        </div>
    </section>

    <section class="section dashboard">
        <div class="row">
            <div class="col-xl-12">
                <div class="main-table-container">
                    <form class="js-loading-form" method="POST" enctype="multipart/form-data" novalidate
                        action="{{ isset($record) ? route('driver-management.update', $record->id) : route('driver-management.store') }}">
                        @csrf
                        @if (isset($record))
                            @method('PUT')
                        @endif

                        <ul class="nav nav-tabs-custom" role="tablist">
                            @foreach ([
        'drv1' => 'Basic Information',
        'drv2' => 'Identity Details',
        'drv3' => 'License Details',
        'drv4' => 'Employment Details',
        'drv5' => 'Bank Details',
        'drv6' => 'Emergency & Medical',
        'drv7' => 'Status & Verification',
        'drv8' => 'Salary Structure',
    ] as $target => $label)
                                @continue($target === 'drv8' && ! (auth()->user()?->can('driver-management.view-salary') ?? false))
                                <li class="nav-item {{ $loop->first ? 'ps-0 ms-0' : '' }}" role="presentation">
                                    <button type="button"
                                        class="nav-link {{ $loop->first ? 'ms-0 active' : '' }} wizard-tab-button"
                                        data-bs-toggle="tab" data-bs-target="#{{ $target }}">{{ $label }}</button>
                                </li>
                            @endforeach
                        </ul>

                        <div class="tab-content pt-2">
                            <div class="tab-pane fade show active" id="drv1" role="tabpanel">
                                <div class="row">
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="name">Name <span class="text-danger">*</span></label>
                                        <input type="text" id="name" name="name"
                                            class="form-control shadow-none @error('name') is-invalid @enderror"
                                            value="{{ old('name', $record->name ?? '') }}" required>
                                        @error('name')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="ref_code">Ref Code</label>
                                        <input type="text" id="ref_code" name="ref_code"
                                            class="form-control shadow-none @error('ref_code') is-invalid @enderror"
                                            value="{{ old('ref_code', $record->ref_code ?? '') }}" maxlength="100">
                                        @error('ref_code')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="phone">Phone <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <select name="country_code" id="country_code"
                                                class="form-select shadow-none" style="max-width: 112px;" required>
                                                @foreach ($countryCodes as $code => $label)
                                                    <option value="{{ $code }}" @selected($selectedCountryCode === $code)>
                                                        {{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <input type="text" id="phone" name="phone"
                                                class="form-control shadow-none @error('phone') is-invalid @enderror"
                                                value="{{ old('phone', $record->phone ?? '') }}" required>
                                        </div>
                                        @error('country_code')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                        @error('phone')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="alternate_phone">Alternate Phone</label>
                                        <div class="input-group">
                                            <select name="alternate_country_code" id="alternate_country_code"
                                                class="form-select shadow-none" style="max-width: 112px;">
                                                @foreach ($countryCodes as $code => $label)
                                                    <option value="{{ $code }}" @selected($selectedAlternateCountryCode === $code)>
                                                        {{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <input type="text" id="alternate_phone" name="alternate_phone"
                                                class="form-control shadow-none @error('alternate_phone') is-invalid @enderror"
                                                value="{{ old('alternate_phone', $profile->alternate_phone ?? '') }}">
                                        </div>
                                        @error('alternate_phone')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="email">Email</label>
                                        <input type="email" id="email" name="email"
                                            class="form-control shadow-none @error('email') is-invalid @enderror"
                                            value="{{ old('email', $record->email ?? '') }}">
                                        @error('email')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="passcode">Passcode</label>
                                        <div class="input-group">
                                            <input type="password" id="passcode" name="passcode"
                                                class="form-control shadow-none @error('passcode') is-invalid @enderror"
                                                inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                                                >
                                            <button type="button" class="btn btn-outline-secondary" id="togglePasscode"
                                                title="Show passcode">
                                                <i class="fa-solid fa-eye"></i>
                                            </button>
                                        </div>
                                        @error('passcode')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp file-input mb-3">
                                        <label for="avatar">Driver Image</label>
                                        <div class="d-flex align-items-center gap-3">
                                            <img id="driverAvatarPreview" src="{{ $avatarUrl }}"
                                                alt="Driver image preview" width="70" height="70"
                                                class="rounded object-fit-cover border">
                                            <input type="file"
                                                class="form-control shadow-none @error('avatar') is-invalid @enderror"
                                                id="avatar" name="avatar" accept="image/*">
                                        </div>
                                        @error('avatar')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="tab-pane fade" id="drv2" role="tabpanel">
                                <div class="row">
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="father_name">Father's Name</label>
                                        <input type="text" id="father_name" name="father_name" maxlength="255"
                                            class="form-control shadow-none @error('father_name') is-invalid @enderror"
                                            value="{{ old('father_name', $profile?->father_name) }}">
                                        @error('father_name')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="date_of_birth">Date of Birth <span class="text-danger">*</span></label>
                                        <input type="date" id="date_of_birth" name="date_of_birth"
                                            class="form-control shadow-none @error('date_of_birth') is-invalid @enderror"
                                            value="{{ old('date_of_birth', $profile?->date_of_birth?->format('Y-m-d')) }}" required>
                                        @error('date_of_birth')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="age">Age</label>
                                        <input type="number" id="age" class="form-control shadow-none" disabled>
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="aadhaar_number">Aadhaar Number <span
                                                class="text-danger">*</span></label>
                                        <input type="text" id="aadhaar_number" name="aadhaar_number"
                                            class="form-control shadow-none"
                                            value="{{ old('aadhaar_number', $profile->aadhaar_number ?? '') }}"
                                            required>
                                        @error('aadhaar_number')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="country">Country <span class="text-danger">*</span></label>
                                        <select name="country" id="country" class="form-select shadow-none"
                                            required>
                                            <option value="">---Select---</option>
                                            @foreach ($countries as $country)
                                                <option value="{{ $country }}"
                                                    {{ old('country', $profile->country ?? 'India') === $country ? 'selected' : '' }}>
                                                    {{ $country }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="state_id">State <span class="text-danger">*</span></label>
                                        <select name="state_id" id="state_id"
                                            class="form-select shadow-none select2" required>
                                            <option value="">---Select---</option>
                                            @foreach ($states as $state)
                                                <option value="{{ $state->id }}"
                                                    {{ old('state_id', $profile->state_id ?? $defaultStateId ?? '') == $state->id ? 'selected' : '' }}>
                                                    {{ $state->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('state_id')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="district_id">District <span class="text-danger">*</span></label>
                                        <select name="district_id" id="district_id"
                                            class="form-select shadow-none select2" required>
                                            <option value="">---Select---</option>
                                            @foreach ($districts as $district)
                                                <option value="{{ $district->id }}"
                                                    {{ old('district_id', $profile->district_id ?? $defaultDistrictId ?? '') == $district->id ? 'selected' : '' }}>
                                                    {{ $district->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('district_id')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="location_id">City <span class="text-danger">*</span></label>
                                        <select name="location_id" id="location_id"
                                            class="form-select shadow-none select2" required>
                                            <option value="">---Select---</option>
                                            @foreach ($locations as $location)
                                                <option value="{{ $location->id }}"
                                                    data-pincode="{{ $location->pincode }}"
                                                    {{ old('location_id', $profile->location_id ?? $defaultLocationId ?? '') == $location->id ? 'selected' : '' }}>
                                                    {{ $location->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('location_id')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="pincode">Pincode <span class="text-danger">*</span></label>
                                        <input type="text" id="pincode" name="pincode"
                                            class="form-control shadow-none"
                                            value="{{ old('pincode', $profile->pincode ?? '') }}" required>
                                        @error('pincode')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-12 o-f-inp mb-3">
                                        <label for="address">Address <span class="text-danger">*</span></label>
                                        <textarea id="address" name="address" class="form-control shadow-none" rows="3" required>{{ old('address', $profile->address ?? '') }}</textarea>
                                        @error('address')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="gender">Gender <span class="text-danger">*</span></label>
                                        <select id="gender" name="gender" class="form-select shadow-none" required>
                                            <option value="">--- Select ---</option>
                                            @foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $key => $label)
                                                <option value="{{ $key }}" @selected(old('gender', $profile?->gender) === $key)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        @error('gender') <span class="text-danger">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="marital_status">Marital Status <span class="text-danger">*</span></label>
                                        <select id="marital_status" name="marital_status" class="form-select shadow-none" required>
                                            <option value="">--- Select ---</option>
                                            @foreach (['single' => 'Single', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed'] as $key => $label)
                                                <option value="{{ $key }}" @selected(old('marital_status', $profile?->marital_status) === $key)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        @error('marital_status') <span class="text-danger">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="spouse_name">Spouse Name <span class="text-danger spouse-required">*</span></label>
                                        <input id="spouse_name" name="spouse_name" class="form-control shadow-none" value="{{ old('spouse_name', $profile?->spouse_name) }}">
                                        @error('spouse_name') <span class="text-danger">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="educational_qualification">Educational Qualification</label>
                                        <input id="educational_qualification" name="educational_qualification" class="form-control shadow-none" value="{{ old('educational_qualification', $profile?->educational_qualification) }}">
                                        @error('educational_qualification') <span class="text-danger">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="identification_mark">Identification Mark <span class="text-danger">*</span></label>
                                        <input id="identification_mark" name="identification_mark" class="form-control shadow-none" value="{{ old('identification_mark', $profile?->identification_mark) }}" required>
                                        @error('identification_mark') <span class="text-danger">{{ $message }}</span> @enderror
                                    </div>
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
                                </div>
                            </div>

                            <div class="tab-pane fade" id="drv3" role="tabpanel">
                                <div class="row">
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="license_number">License Number <span
                                                class="text-danger">*</span></label>
                                        <input type="text" id="license_number" name="license_number"
                                            class="form-control shadow-none"
                                            value="{{ old('license_number', $profile->license_number ?? '') }}"
                                            required>
                                        @error('license_number')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="license_type">License Type <span
                                                class="text-danger">*</span></label>
                                        <select name="license_type" id="license_type" class="form-select shadow-none"
                                            required>
                                            <option value="">---Select---</option>
                                            @foreach ($licenseTypes as $value => $label)
                                                <option value="{{ $value }}"
                                                    {{ old('license_type', $profile->license_type ?? '') === $value ? 'selected' : '' }}>
                                                    {{ $label }}</option>
                                            @endforeach
                                        </select>
                                        @error('license_type')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="issue_date">Issue Date <span class="text-danger">*</span></label>
                                        <input type="date" id="issue_date" name="issue_date"
                                            class="form-control shadow-none"
                                            value="{{ old('issue_date', $profile?->issue_date?->format('Y-m-d')) }}"
                                            required>
                                        @error('issue_date')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="expiry_date">Expiry Date <span
                                                class="text-danger">*</span></label>
                                        <input type="date" id="expiry_date" name="expiry_date"
                                            class="form-control shadow-none"
                                            value="{{ old('expiry_date', $profile?->expiry_date?->format('Y-m-d')) }}"
                                            required>
                                        @error('expiry_date')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="badge_number">Badge Number <span class="text-danger">*</span></label>
                                        <input type="text" id="badge_number" name="badge_number"
                                            class="form-control shadow-none"
                                            value="{{ old('badge_number', $profile->badge_number ?? '') }}" required>
                                        @error('badge_number')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="badge_issue_date">Badge Issue Date</label>
                                        <input type="date" id="badge_issue_date" name="badge_issue_date"
                                            class="form-control shadow-none"
                                            value="{{ old('badge_issue_date', $profile?->badge_issue_date?->format('Y-m-d')) }}">
                                        @error('badge_issue_date')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="tab-pane fade" id="drv4" role="tabpanel">
                                <div class="row">
                                    <div class="col-lg-6 o-f-inp mb-3">
                                        <label for="employment_type">Employment Type <span
                                                class="text-danger">*</span></label>
                                        <select name="employment_type" id="employment_type"
                                            class="form-select shadow-none" required>
                                            <option value="">---Select---</option>
                                            @foreach ($employmentTypes as $value => $label)
                                                <option value="{{ $value }}"
                                                    {{ old('employment_type', $profile->employment_type ?? '') === $value ? 'selected' : '' }}>
                                                    {{ $label }}</option>
                                            @endforeach
                                        </select>
                                        @error('employment_type')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-6 o-f-inp mb-3">
                                        <label for="joining_date">Joining Date <span
                                                class="text-danger">*</span></label>
                                        <input type="date" id="joining_date" name="joining_date"
                                            class="form-control shadow-none"
                                            value="{{ old('joining_date', $profile?->joining_date?->format('Y-m-d')) }}"
                                            required>
                                        @error('joining_date')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="batch">Batch</label>
                                        <input type="text" id="batch" name="batch" class="form-control shadow-none"
                                            value="{{ old('batch', $profile->batch ?? '') }}" maxlength="100">
                                        @error('batch')<span class="text-danger">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="uan">UAN</label>
                                        <input type="text" id="uan" name="uan" class="form-control shadow-none"
                                            value="{{ old('uan', $profile->uan ?? '') }}">
                                        @error('uan')<span class="text-danger">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="wc_policy">WC Policy <span class="text-danger">*</span></label>
                                        <input type="text" id="wc_policy" name="wc_policy" class="form-control shadow-none"
                                            value="{{ old('wc_policy', $profile->wc_policy ?? '') }}" required>
                                        @error('wc_policy')<span class="text-danger">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="pan_number">PAN <span class="text-danger">*</span></label>
                                        <input type="text" id="pan_number" name="pan_number" class="form-control shadow-none"
                                            value="{{ old('pan_number', $profile->pan_number ?? '') }}" required>
                                        @error('pan_number')<span class="text-danger">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="designation_id">Designation <span class="text-danger">*</span></label>
                                        <select name="designation_id" id="designation_id" class="form-select shadow-none select2" required>
                                            <option value="">--- Select ---</option>
                                            @foreach($designations as $designation)
                                                <option value="{{ $designation->id }}" @selected(old('designation_id', $profile->designation_id ?? '') == $designation->id)>{{ $designation->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('designation_id')<span class="text-danger">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3"><label for="depot_id">Depot <span class="text-danger">*</span></label>
                                        <select name="depot_id" id="depot_id"
                                            class="form-select shadow-none select2" required>
                                            <option value="">---Select---</option>
                                            @foreach ($depots as $depot)
                                                <option value="{{ $depot->id }}"
                                                    {{ old('depot_id', $profile->depot_id ?? '') == $depot->id ? 'selected' : '' }}>
                                                    {{ $depot->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('depot_id')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="branch_location_id">Branch <span
                                                class="text-danger">*</span></label>
                                        <select name="branch_location_id" id="branch_location_id"
                                            class="form-select shadow-none select2" required>
                                            <option value="">---Select---</option>
                                            @foreach ($branches as $branch)
                                                <option value="{{ $branch->id }}"
                                                    {{ old('branch_location_id', $profile->branch_location_id ?? '') == $branch->id ? 'selected' : '' }}>
                                                    {{ $branch->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('branch_location_id')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="tab-pane fade" id="drv5" role="tabpanel">
                                <div class="row">
                                    <div class="col-lg-6 o-f-inp mb-3">
                                        <label for="account_number">Account Number <span
                                                class="text-danger">*</span></label>
                                        <input type="text" id="account_number" name="account_number"
                                            class="form-control shadow-none"
                                            value="{{ old('account_number', $profile->account_number ?? '') }}"
                                            required>
                                        @error('account_number')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-6 o-f-inp mb-3">
                                        <label for="ifsc_code">IFSC Code <span class="text-danger">*</span></label>
                                        <input type="text" id="ifsc_code" name="ifsc_code"
                                            class="form-control shadow-none"
                                            value="{{ old('ifsc_code', $profile->ifsc_code ?? '') }}" required>
                                        @error('ifsc_code')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-6 o-f-inp mb-3">
                                        <label for="bank_name">Bank Name <span class="text-danger">*</span></label>
                                        <input id="bank_name" name="bank_name" class="form-control shadow-none" value="{{ old('bank_name', $profile?->bank_name) }}" required>
                                        @error('bank_name') <span class="text-danger">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="col-lg-6 o-f-inp mb-3">
                                        <label for="bank_branch">Bank Branch <span class="text-danger">*</span></label>
                                        <input id="bank_branch" name="bank_branch" class="form-control shadow-none" value="{{ old('bank_branch', $profile?->bank_branch) }}" required>
                                        @error('bank_branch') <span class="text-danger">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="tab-pane fade" id="drv6" role="tabpanel">
                                <div class="row">
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="emergency_contact_name">Emergency Contact Name</label>
                                        <input type="text" id="emergency_contact_name"
                                            name="emergency_contact_name" class="form-control shadow-none"
                                            value="{{ old('emergency_contact_name', $profile->emergency_contact_name ?? '') }}">
                                        @error('emergency_contact_name')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="emergency_contact_no">Emergency Contact No</label>
                                        <div class="input-group">
                                            <select name="emergency_country_code" id="emergency_country_code"
                                                class="form-select shadow-none" style="max-width: 112px;">
                                                @foreach ($countryCodes as $code => $label)
                                                    <option value="{{ $code }}" @selected($selectedEmergencyCountryCode === $code)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <input type="text" id="emergency_contact_no" name="emergency_contact_no"
                                                class="form-control shadow-none"
                                                value="{{ old('emergency_contact_no', $profile->emergency_contact_no ?? '') }}">
                                        </div>
                                        @error('emergency_country_code')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                        @error('emergency_contact_no')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="medical_fitness_date">Medical Fitness Date <span class="text-danger">*</span></label>
                                        <input type="date" id="medical_fitness_date" name="medical_fitness_date"
                                            class="form-control shadow-none"
                                            value="{{ old('medical_fitness_date', $profile?->medical_fitness_date?->format('Y-m-d')) }}" required>
                                        @error('medical_fitness_date') <span class="text-danger">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="medical_fitness_expiry">Medical Fitness Expiry <span
                                                class="text-danger">*</span></label>
                                        <input type="date" id="medical_fitness_expiry"
                                            name="medical_fitness_expiry" class="form-control shadow-none" readonly
                                            value="{{ old('medical_fitness_expiry', $profile?->medical_fitness_expiry?->format('Y-m-d')) }}"
                                            required>
                                        @error('medical_fitness_expiry')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="tab-pane fade" id="drv7" role="tabpanel">
                                <div class="row">
                                    {{-- <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="is_active">Status <span class="text-danger">*</span></label>
                                        <select name="is_active" id="is_active"
                                            class="form-select shadow-none @error('is_active') is-invalid @enderror"
                                            required>
                                            <option value="1"
                                                {{ old('is_active', $record->is_active ?? 1) == 1 ? 'selected' : '' }}>
                                                Active</option>
                                            <option value="0"
                                                {{ old('is_active', $record->is_active ?? 1) == 0 ? 'selected' : '' }}>
                                                Inactive</option>
                                        </select>
                                        @error('is_active')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div> --}}
                                    <input type="hidden" name="is_active"
                                        value="{{ old('is_active', isset($record) ? (int) $record->is_active : 0) }}">
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="police_verification_status">Police Verification Status <span
                                                class="text-danger">*</span></label>
                                        <select name="police_verification_status" id="police_verification_status"
                                            class="form-select shadow-none" required>
                                            @foreach ($verificationStatuses as $value => $label)
                                                <option value="{{ $value }}"
                                                    {{ old('police_verification_status', $profile->police_verification_status ?? 'pending') === $value ? 'selected' : '' }}>
                                                    {{ $label }}</option>
                                            @endforeach
                                        </select>
                                        @error('police_verification_status')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-lg-4 o-f-inp mb-3">
                                        <label for="verification_status">Verification Status <span
                                                class="text-danger">*</span></label>
                                        <select name="verification_status" id="verification_status"
                                            class="form-select shadow-none" required>
                                            @foreach ($verificationStatuses as $value => $label)
                                                <option value="{{ $value }}"
                                                    {{ old('verification_status', $profile->verification_status ?? 'pending') === $value ? 'selected' : '' }}>
                                                    {{ $label }}</option>
                                            @endforeach
                                        </select>
                                        @error('verification_status')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            @can('driver-management.view-salary')
                            <div class="tab-pane fade" id="drv8" role="tabpanel">
                                <div id="salaryStructureContainer">@include('components.dynamic-salary-structure')</div>
                            </div>
                            @endcan
                        </div>

                        <div class="col-lg-12 mt-3">
                            <div class="btn-flex-cs">
                                <a href="{{ route('driver-management.index') }}"
                                    class="btn-cancel-cs">Cancel</a>
                                <button type="button" class="btn-prev-cs"
                                    id="wizardPrev">Previous</button>
                                <button type="button" class="btn-next-cs" id="wizardNext">Next</button>
                                <button type="submit" class="btn-submit-cs js-loading-submit" id="wizardSubmit"
                                    data-loading-text="Loading...">{{ isset($record) ? 'Update' : 'Submit' }}</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    @section('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const maritalStatus = document.getElementById('marital_status');
                const spouseName = document.getElementById('spouse_name');
                const spouseRequired = document.querySelector('.spouse-required');
                function updateSpouseRequirement() {
                    const married = maritalStatus.value === 'married';
                    spouseName.required = married;
                    spouseRequired.hidden = !married;
                    if (!married) spouseName.value = '';
                }
                maritalStatus.addEventListener('change', updateSpouseRequirement);
                updateSpouseRequirement();
                const birth = document.getElementById('date_of_birth');
                const ageField = document.getElementById('age');
                const fitness = document.getElementById('medical_fitness_date');
                const expiry = document.getElementById('medical_fitness_expiry');
                function calculateAge() {
                    const dob = /^\d{4}-\d{2}-\d{2}$/.test(birth.value) ? new Date(birth.value + 'T00:00:00') : null;
                    const today = new Date();
                    if (!dob || Number.isNaN(dob.getTime()) || dob > today) { ageField.value = ''; return; }
                    let age = today.getFullYear() - dob.getFullYear();
                    if (today.getMonth() < dob.getMonth() ||
                        (today.getMonth() === dob.getMonth() && today.getDate() < dob.getDate())) age--;
                    ageField.value = age;
                }
                function calculateExpiry() {
                    if (!birth.value || !fitness.value) { expiry.value = ''; return; }
                    const dob = new Date(birth.value + 'T00:00:00');
                    const exam = new Date(fitness.value + 'T00:00:00');
                    if (exam < dob) { expiry.value = ''; return; }
                    let age = exam.getFullYear() - dob.getFullYear();
                    if (exam.getMonth() < dob.getMonth() || (exam.getMonth() === dob.getMonth() && exam.getDate() < dob.getDate())) age--;
                    const year = exam.getFullYear() + (age < 45 ? 3 : 1);
                    const month = String(exam.getMonth() + 1).padStart(2, '0');
                    const day = String(Math.min(exam.getDate(), new Date(year, exam.getMonth() + 1, 0).getDate())).padStart(2, '0');
                    expiry.value = `${year}-${month}-${day}`;
                }
                birth.addEventListener('change', calculateExpiry);
                birth.addEventListener('change', calculateAge);
                birth.addEventListener('input', calculateAge);
                fitness.addEventListener('change', calculateExpiry);
                calculateAge();
                calculateExpiry();
            });
        </script>
        <script>
            $('.select2').select2({
                placeholder: '---Select---',
                allowClear: true,
                width: '100%'
            });

            var wizardTabs = Array.from(document.querySelectorAll('[data-bs-toggle="tab"][data-bs-target^="#drv"]'));
            var prevButton = document.getElementById('wizardPrev');
            var nextButton = document.getElementById('wizardNext');
            var submitButton = document.getElementById('wizardSubmit');

            function activeWizardIndex() {
                return wizardTabs.findIndex(function(tab) {
                    return tab.classList.contains('active');
                });
            }

            function updateWizardButtons() {
                var index = activeWizardIndex();
                prevButton.classList.toggle('d-none', index <= 0);
                nextButton.classList.toggle('d-none', index >= wizardTabs.length - 1);
                submitButton.classList.toggle('d-none', index < wizardTabs.length - 1);
            }

            nextButton.addEventListener('click', function() {
                var index = activeWizardIndex();
                if (index < wizardTabs.length - 1) {
                    bootstrap.Tab.getOrCreateInstance(wizardTabs[index + 1]).show();
                }
            });

            prevButton.addEventListener('click', function() {
                var index = activeWizardIndex();
                if (index > 0) {
                    bootstrap.Tab.getOrCreateInstance(wizardTabs[index - 1]).show();
                }
            });

            wizardTabs.forEach(function(tab) {
                tab.addEventListener('shown.bs.tab', updateWizardButtons);
            });
            updateWizardButtons();

            document.getElementById('togglePasscode').addEventListener('click', function() {
                var passcodeInput = document.getElementById('passcode');
                var icon = this.querySelector('i');
                var isHidden = passcodeInput.type === 'password';

                passcodeInput.type = isHidden ? 'text' : 'password';
                icon.classList.toggle('fa-eye', !isHidden);
                icon.classList.toggle('fa-eye-slash', isHidden);
                this.title = isHidden ? 'Hide passcode' : 'Show passcode';
            });

            var avatarInput = document.getElementById('avatar');
            var avatarPreview = document.getElementById('driverAvatarPreview');

            if (avatarInput && avatarPreview) {
                avatarInput.addEventListener('change', function() {
                    var file = this.files && this.files[0] ? this.files[0] : null;

                    if (!file) {
                        return;
                    }

                    avatarPreview.src = URL.createObjectURL(file);
                    avatarPreview.onload = function() {
                        URL.revokeObjectURL(avatarPreview.src);
                    };
                });
            }

            $('#state_id').on('change', function() {
                var stateId = $(this).val();
                resetSelect('#district_id', 'Loading...');
                resetSelect('#location_id', '---Select---');
                $('#pincode').val('');

                if (!stateId) {
                    resetSelect('#district_id', '---Select---');
                    return;
                }

                $.ajax({
                    url: "{{ route('driver-management.districts-by-state') }}",
                    type: 'GET',
                    data: {
                        state_id: stateId
                    },
                    success: function(districts) {
                        var options = '<option value="">---Select---</option>';
                        districts.forEach(function(district) {
                            options += `<option value="${district.id}">${district.name}</option>`;
                        });
                        $('#district_id').html(options).prop('disabled', false).val('').trigger(
                            'change.select2');
                    },
                    error: function() {
                        resetSelect('#district_id', '---Select---');
                        showToast('error', 'Unable to load districts.');
                    }
                });
            });

            $('#district_id').on('change', function() {
                var stateId = $('#state_id').val();
                var districtId = $(this).val();
                resetSelect('#location_id', 'Loading...');
                $('#pincode').val('');

                if (!stateId || !districtId) {
                    resetSelect('#location_id', '---Select---');
                    return;
                }

                $.ajax({
                    url: "{{ route('driver-management.locations-by-district') }}",
                    type: 'GET',
                    data: {
                        state_id: stateId,
                        district_id: districtId
                    },
                    success: function(locations) {
                        var options = '<option value="">---Select---</option>';
                        locations.forEach(function(location) {
                            options +=
                                `<option value="${location.id}" data-pincode="${location.pincode || ''}">${location.name}</option>`;
                        });
                        $('#location_id').html(options).prop('disabled', false).val('').trigger(
                            'change.select2');
                    },
                    error: function() {
                        resetSelect('#location_id', '---Select---');
                        showToast('error', 'Unable to load cities.');
                    }
                });
            });

            $('#location_id').on('change', function() {
                var pincode = $(this).find(':selected').data('pincode') || '';
                $('#pincode').val(pincode);
            });

            @can('driver-management.view-salary')
            $('#designation_id').on('change', function() {
                var designationId = $(this).val();
                if (!designationId) {
                    $('#salaryStructureContainer').html('<div class="alert alert-info mb-0">Select both role and designation to load salary components.</div>');
                    return;
                }

                $('#salaryStructureContainer').html('<div class="text-muted">Loading salary components...</div>');
                $.get(@json(route('driver-management.salary-structure')), { designation_id: designationId })
                    .done(function (html) { $('#salaryStructureContainer').html(html); calculateDynamicSalary(); })
                    .fail(function () { $('#salaryStructureContainer').html('<div class="alert alert-danger mb-0">Unable to load salary components.</div>'); });
            });

            @endcan

            if ($('#location_id').val()) {
                $('#location_id').trigger('change');
            }

            function resetSelect(selector, label) {
                $(selector)
                    .html(`<option value="">${label}</option>`)
                    .prop('disabled', label === 'Loading...')
                    .val('')
                    .trigger('change.select2');
            }

            function calculateDynamicSalary() {
                var total = 0;
                document.querySelectorAll('.js-dynamic-salary-field').forEach(function(input) {
                    var value = parseFloat(input.value);
                    if (!Number.isFinite(value)) {
                        value = 0;
                    }
                    total += input.dataset.type === 'deduction' ? -value : value;
                });
                var preview = document.getElementById('gross_salary_preview');
                if (preview) {
                    preview.value = total.toFixed(2);
                }
            }

            document.querySelectorAll('.js-dynamic-salary-field').forEach(function(input) {
                input.addEventListener('input', calculateDynamicSalary);
            });
            calculateDynamicSalary();

            document.querySelectorAll('.js-loading-form').forEach(function(form) {
                form.addEventListener('submit', function() {
                    var loadingButton = form.querySelector('.js-loading-submit');
                    if (!loadingButton || loadingButton.disabled) {
                        return;
                    }
                    loadingButton.disabled = true;
                    loadingButton.innerHTML = loadingButton.dataset.loadingText || 'Loading...';
                });
            });
        </script>
    @endsection
</x-app-layout>
