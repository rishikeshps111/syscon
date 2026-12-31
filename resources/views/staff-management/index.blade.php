@section('title')
    Staff Management
@endsection
<x-app-layout>
    <section class="section dashboard section-top-padding">
        <div class="page-title">
            <h3>Staff Management</h3>
            <nav>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item active">HRMS</li>
                    <li class="breadcrumb-item active">Staff Management</li>
                </ol>
            </nav>
        </div>

        <div class="row">
            <div class="col-lg-12 mb-3">
                <div class="collapse" id="filterCollapse">
                    <div class="main-table-container">
                        <div class="row">
                            <div class="col-lg-3 mb-3">
                                <div class="o-f-inp">
                                    <label for="roleFilter">Filter by Role</label>
                                    <select id="roleFilter" class="form-select shadow-none">
                                        <option value="">---Select---</option>
                                        @foreach($employeeRoles as $role)<option value="{{ $role }}">{{ $role }}</option>@endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-lg-3 mb-3" id="designationFilterWrap">
                                <div class="o-f-inp">
                                    <label for="designationFilter">Filter by Designation</label>
                                    <select id="designationFilter" class="form-select shadow-none select2-filter">
                                        <option value="">---Select---</option>
                                        @foreach ($designations as $designation)
                                            <option value="{{ $designation->id }}" data-role-type="{{ $designation->role_type }}">{{ $designation->name }} ({{ $designation->role_type }})</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-lg-3 mb-3">
                                <div class="o-f-inp">
                                    <label for="depotFilter">Filter by Depot</label>
                                    <select id="depotFilter" class="form-select shadow-none select2-filter">
                                        <option value="">---Select---</option>
                                        @foreach($depots as $depot)<option value="{{ $depot->id }}">{{ $depot->name }}</option>@endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-lg-3 mb-3">
                                <div class="o-f-inp">
                                    <label for="employmentTypeFilter">Filter by Employment Type</label>
                                    <select id="employmentTypeFilter" class="form-select shadow-none">
                                        <option value="">---Select---</option>
                                        @foreach ($employmentTypes as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-lg-3 mb-3">
                                <div class="o-f-inp">
                                    <label for="dateOfJoiningFilter">Date of Joining</label>
                                    <input type="date" id="dateOfJoiningFilter" class="form-control shadow-none">
                                </div>
                            </div>
                            <div class="col-lg-3 mb-3">
                                <div class="o-f-inp">
                                    <label for="statusFilter">Status</label>
                                    <select id="statusFilter" class="form-select shadow-none">
                                        <option value="">--- Select ---</option>
                                        <option value="1">Active</option>
                                        <option value="0">Inactive</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-lg-3">
                                <div class="filter-btns-top pt-4 justify-content-start">
                                    <a href="#!" class="reset-btn" id="resetFilters">Reset</a>
                                    <button type="button" class="search-btn" id="searchFilters">Search</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-12 mb-3">
            <div class="main-table-container">
                <div class="row">
                    <div class="col-lg-12 ms-auto">
                        <div class="btns-group-container">
                            <a class="filter-btnss" data-bs-toggle="collapse" href="#filterCollapse" role="button"
                                aria-expanded="false" aria-controls="filterCollapse">Filters</a>
                            @canany(['staff-management.edit', 'housekeeping-management.edit', 'controller-management.edit', 'supervisor-management.edit'])
                                <a href="{{ route('bulk-update.form', 'staff') }}" class="imp-btn">Bulk Update</a>
                            @endcanany
                            @can('staff-management.create')
                                <a href="{{ route('bulk-import.form', 'staff') }}" class="imp-btn">Import Staff</a>
                                <a href="{{ route('staff-management.create') }}" class="add-btn m-0">Add New Staff</a>
                            @endcan
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-lg-12">
                        <div class="mt-3 table-container">
                            <div class="row justify-content-end">
                                <div class="col-lg-8">
                                    <div class="table-search btns-group-container">
                                        <label for="searchFilter" class="nowrap">Search (Name / Code / Ref Code)</label>
                                        <input type="text" id="searchFilter" class="form-control shadow-none">
                                        @can('staff-management.view')
                                            <button id="exportSelected" class="exp-btn">Export Data</button>
                                        @endcan
                                    </div>
                                </div>
                            </div>
                            <div class="table-over">
                                <table id="table" class="align-middle mb-0 table tble-cstm mt-3" style="width:100%;">
                                    <thead>
                                        <tr>
                                            <th class="text-center nowrap"><input type="checkbox" id="checkAll"></th>
                                            <th class="text-center nowrap">SL NO</th>
                                            <th class="text-center nowrap">Staff Code</th>
                                            <th class="text-center nowrap">Ref Code</th>
                                            <th class="text-center nowrap">Staff Name</th>
                                            <th class="text-center nowrap">Role</th>
                                            <th class="text-center">Designation</th>
                                            <th class="text-center" style="min-width:130px;">DOJ</th>
                                            <th class="text-center">Status</th>
                                            <th class="text-center">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
    @can('staff-management.edit')
        <div class="modal fade" id="staffApiModuleModal" tabindex="-1" aria-labelledby="staffApiModuleTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form id="staffApiModuleForm">
                        <div class="modal-header">
                            <h5 class="modal-title" id="staffApiModuleTitle">Staff App Module</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <label for="staffApiModuleSelect" class="form-label">Staff app module <span class="text-danger">*</span></label>
                            <select id="staffApiModuleSelect" name="staff_api_module" class="form-select" required>
                                <option value="">Select a module</option>
                                @foreach (\App\Models\User::STAFF_API_MODULES as $moduleCode => $moduleLabel)
                                    <option value="{{ $moduleCode }}">{{ $moduleLabel }}</option>
                                @endforeach
                            </select>
                            <div id="staffApiModuleError" class="text-danger small mt-2 d-none" role="alert"></div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" id="staffApiModuleSubmit">Save</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan
    @canany(['staff-management.edit', 'controller-management.edit', 'supervisor-management.edit'])
        <div class="modal fade" id="staffApiConfirmModal" tabindex="-1" aria-labelledby="staffApiConfirmTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="staffApiConfirmTitle">Confirm</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="staffApiConfirmMessage"></div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary" id="staffApiConfirmSubmit">Confirm</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal fade" id="staffApiPasscodeModal" tabindex="-1" aria-labelledby="staffApiPasscodeTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="staffApiPasscodeTitle">Staff App Passcode</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <label for="generatedPasscode" class="form-label">New passcode</label>
                        <input id="generatedPasscode" class="form-control text-center fw-bold" readonly>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-primary" id="copyStaffApiPasscode">Copy Passcode</button>
                    </div>
                </div>
            </div>
        </div>
    @endcanany
    @section('scripts')
        @include('staff-management.partials.js')
    @endsection
</x-app-layout>
