@section('title', 'Remarks / Incidents')
<x-app-layout>
    <section class="section dashboard section-top-padding">
        <div class="page-title"><h3>Manage Remarks / Incidents — {{ $employee->name }}</h3>
            <nav><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li><li class="breadcrumb-item active">Employee Management</li><li class="breadcrumb-item active">Remarks / Incidents</li></ol></nav>
        </div>
        <div class="main-table-container"><div class="row">
            <div class="col-lg-3"><div class="o-f-inp"><label for="issueFilter">Filter by Issue</label><select id="issueFilter" class="form-select shadow-none"><option value="">--- Select ---</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach<option value="other">Other</option></select></div></div>
            <div class="col-lg-3"><div class="o-f-inp"><label for="tripFilter">Trip Related</label><select id="tripFilter" class="form-select shadow-none"><option value="">--- Select ---</option><option value="1">Yes</option><option value="0">No</option></select></div></div>
            <div class="col-lg-2 d-flex align-items-end"><button type="button" id="resetFilters" class="btn btn-secondary mb-1">Reset</button></div>
            <div class="col-lg-4 ms-auto btns-group-container">@can('employee-incidents.create')<button type="button" class="add-btn incident-form-btn">Add Record</button>@endcan @can('employee-incidents.export')<button type="button" id="exportSelected" class="exp-btn ms-1">Export</button>@endcan</div>
        </div>
        <div class="table-container mt-3"><div class="table-over-cs"><table id="table" class="table align-middle mb-0 table tble-cstm mt-3" style="width:100%"><thead><tr>
            <th class="text-center"><input type="checkbox" id="checkAll"></th><th class="text-center">Sl No</th><th class="text-center">Date</th><th class="text-center">Title</th><th class="text-center">Priority</th><th class="text-center">Issue</th><th class="text-center">Sub Issue</th><th class="text-center">Trip Entry</th><th class="text-center">Remarks</th><th class="text-center">Created By</th><th class="text-center">Action</th>
        </tr></thead><tbody></tbody></table></div></div></div>
    </section>
    @section('scripts') @include('employee-incidents.js') @endsection
    @section('styles')
        <style>
            .incident-detail { color: #26364a; }
            .incident-detail-heading { padding: 16px 18px; margin-bottom: 16px; border-radius: 10px; background: #f3f7fb; border: 1px solid #e2eaf2; }
            .incident-detail-heading h6 { margin: 8px 0 0; font-size: 18px; font-weight: 700; overflow-wrap: anywhere; }
            .incident-detail-date { color: #526b86; font-size: 13px; font-weight: 600; }
            .incident-detail-grid, .incident-detail-audit { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
            .incident-detail-item { min-height: 72px; padding: 13px 15px; border: 1px solid #e2eaf2; border-radius: 10px; background: #fff; }
            .incident-detail-item span, .incident-detail-audit span { display: block; margin-bottom: 6px; color: #66788d; font-size: 12px; font-weight: 600; }
            .incident-detail-item strong, .incident-detail-audit strong { display: block; font-size: 14px; font-weight: 600; overflow-wrap: anywhere; }
            .incident-detail-wide { grid-column: 1 / -1; }
            .incident-detail-wide p { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.55; }
            .incident-detail-audit { margin-top: 16px; padding: 14px 16px; border-radius: 10px; background: #f8fafc; }
            @media (max-width: 575px) { .incident-detail-grid, .incident-detail-audit { grid-template-columns: 1fr; } }
        </style>
    @endsection
</x-app-layout>
