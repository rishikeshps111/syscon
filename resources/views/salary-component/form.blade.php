@section('title', isset($record) ? 'Edit Salary Component' : 'Add Salary Component')
<x-app-layout>
    <section class="section dashboard section-top-padding">
        <div class="page-title">
            <h3>{{ isset($record) ? 'Edit Salary Component' : 'Add Salary Component' }}</h3>
            <nav><ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('salary-components.index') }}">Salary Components</a></li>
                <li class="breadcrumb-item active">{{ isset($record) ? 'Edit' : 'Add' }}</li>
            </ol></nav>
        </div>
        <div class="main-table-container">
            <form method="POST" action="{{ isset($record) ? route('salary-components.update', $record) : route('salary-components.store') }}">
                @csrf
                @isset($record) @method('PUT') @endisset
                <div class="row">
                    <div class="col-lg-4 o-f-inp mb-3">
                        <label for="code">Component Code</label>
                        <input id="code" class="form-control shadow-none" value="{{ $record->code ?? $generatedCode ?? '' }}" disabled>
                    </div>
                    <div class="col-lg-4 o-f-inp mb-3">
                        <label for="component_name">Component Name <span class="text-danger">*</span></label>
                        <input id="component_name" name="component_name" class="form-control shadow-none" value="{{ old('component_name', $record->component_name ?? '') }}" required>
                        @error('component_name') <span class="text-danger">{{ $message }}</span> @enderror
                    </div>
                    <div class="col-lg-4 o-f-inp mb-3">
                        <label for="type">Type <span class="text-danger">*</span></label>
                        <select id="type" name="type" class="form-select shadow-none" required>
                            <option value="">--- Select ---</option>
                            <option value="earning" @selected(old('type', $record->type ?? '') === 'earning')>Earning</option>
                            <option value="deduction" @selected(old('type', $record->type ?? '') === 'deduction')>Deduction</option>
                        </select>
                        @error('type') <span class="text-danger">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="modal-btns-last mt-3">
                    <a href="{{ route('salary-components.index') }}" class="modal-btn-1">Cancel</a>
                    <button type="submit" class="modal-btn-2">{{ isset($record) ? 'Update' : 'Submit' }}</button>
                </div>
            </form>
        </div>
    </section>
</x-app-layout>
