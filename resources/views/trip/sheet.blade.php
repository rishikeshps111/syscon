@section('title')
    Trip Sheet
@endsection
<x-app-layout>
    <section class="section dashboard section-top-padding">
        <div class="page-title">
            <h3>Trip Sheet</h3>
            <nav>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('trips.index') }}">Trip Management</a></li>
                    <li class="breadcrumb-item active">Trip Sheet</li>
                </ol>
            </nav>
        </div>

        <div class="main-table-container mb-3">
            <div class="row">
                <div class="col-lg-4 o-f-inp mb-3">
                    <label>Trip No</label>
                    <input type="text" class="form-control shadow-none" value="{{ $record->code }}" disabled>
                </div>
                <div class="col-lg-4 o-f-inp mb-3">
                    <label>Trip</label>
                    <input type="text" class="form-control shadow-none" value="{{ $record->trip_title }}" disabled>
                </div>
                {{-- <div class="col-lg-3 o-f-inp mb-3">
                    <label>Trip Side</label>
                    <input type="text" class="form-control shadow-none"
                        value="{{ \App\Models\Trip::TRIP_SIDES[$record->trip_side] ?? '-' }}" disabled>
                </div> --}}
                @if($record->trip_side === 'both')
                    <div class="col-lg-4 o-f-inp mb-3">
                        <label>Depot</label>
                        <input type="text" class="form-control shadow-none" value="{{ $record->depot?->name ?? '-' }}"
                            disabled>
                    </div>
                @else
                    <div class="col-lg-4 o-f-inp mb-3">
                        <label>From Depot</label>
                        <input type="text" class="form-control shadow-none" value="{{ $record->fromDepot?->name ?? '-' }}"
                            disabled>
                    </div>
                    <div class="col-lg-4 o-f-inp mb-3">
                        <label>To Depot</label>
                        <input type="text" class="form-control shadow-none" value="{{ $record->toDepot?->name ?? '-' }}"
                            disabled>
                    </div>
                @endif
                <div class="col-lg-4 o-f-inp mb-3">
                    <label>Date Range</label>
                    <input type="text" class="form-control shadow-none"
                        value="{{ $record->from_date?->format('d M Y') }} - {{ $record->to_date?->format('d M Y') }}"
                        disabled>
                </div>
                <div class="col-lg-4 o-f-inp mb-3">
                    <label>NAT</label>
                    <input type="text" class="form-control shadow-none" value="{{ $record->tripNature->title ?? '-' }}"
                        disabled>
                </div>
                <div class="col-lg-4 o-f-inp mb-3">
                    <label>KMS</label>
                    <input type="text" class="form-control shadow-none" value="{{ $record->schedule_km ?? '-' }}"
                        disabled>
                </div>
                <div class="col-lg-12 o-f-inp">
                    <label>Route Stops</label>
                    <div class="route-stops-horizontal mt-2">
                        @php
                            $routePoints = collect();
                            if ($record->route?->startPoint) {
                                $routePoints->push([
                                    'name' => $record->route->startPoint->name,
                                    'short_name' => $record->route->startPoint->short_name,
                                    'label' => 'Starting Depot',
                                ]);
                            }
                            foreach ($record->route?->stops ?? [] as $stop) {
                                $routePoints->push([
                                    'name' => $stop->location?->name ?? $stop->name,
                                    'short_name' => $stop->location?->short_name,
                                    'label' => 'Stop',
                                ]);
                            }
                            if ($record->route?->endPoint) {
                                $routePoints->push([
                                    'name' => $record->route->endPoint->name,
                                    'short_name' => $record->route->endPoint->short_name,
                                    'label' => 'Ending Depot',
                                ]);
                            }
                        @endphp

                        @forelse($routePoints as $point)
                            @if(!$loop->first)
                                <span class="route-stop-arrow"><i class="fa-solid fa-arrow-right"></i></span>
                            @endif
                            <div class="route-stop-item">
                                <div class="fw-semibold">
                                    {{ $point['name'] }}{{ $point['short_name'] ? ' (' . $point['short_name'] . ')' : '' }}
                                </div>
                                <small class="text-muted">{{ $point['label'] }}</small>
                            </div>
                        @empty
                            <span class="text-muted">No route stops available.</span>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="main-table-container">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 column-rvse">
                <h5 class="mb-0">Trip Sheet Entries</h5>
                <div class="btns-group-container">
                    <a href="{{ route('trips.sheet.import.form', $record->id) }}" class="imp-btn"> Import Trip Sheet
                    </a>
                    {{-- <a href="{{ route('trips.sheet.entries.create', $record->id) }}" class="btn btn-primary"
                        title="Add Entry">
                        <i class="fa-solid fa-plus me-1"></i> Add Entry
                    </a> --}}
                    <a href="{{ route('trips.sheet.view', ['trip' => $record->id, 'export' => 'csv']) }}"
                        class="exp-btn">Export</a>
                    <a href="{{ route('trips.index') }}" class="bk-btn" title="Back"> Back
                    </a>
                </div>
            </div>

            <div class="row align-items-end mb-3 g-2" id="sheetEntryFilters">
                <div class="col-md-4 col-lg-2 o-f-inp">
                    <label for="entryDateFilter" class="form-label m-0">Date</label>
                    <input type="date" id="entryDateFilter" class="form-control shadow-none"
                        min="{{ $record->from_date?->format('Y-m-d') }}" max="{{ $record->to_date?->format('Y-m-d') }}">
                </div>
                <div class="col-md-4 col-lg-2 o-f-inp">
                    <label for="serSearchFilter" class="form-label m-0">SER Code</label>
                    <input type="text" id="serSearchFilter" class="form-control shadow-none"
                        placeholder="Search SER code">
                </div>
                <div class="col-md-4 col-lg-2 o-f-inp">
                    <label for="entryStatusFilter" class="form-label m-0">Status</label>
                    <select id="entryStatusFilter" class="form-select shadow-none sheet-entry-select">
                        <option value="">All Statuses</option>
                        @foreach($statuses as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 col-lg-2 o-f-inp">
                    <label for="driverFilter" class="form-label m-0">Driver</label>
                    <select id="driverFilter" class="form-select shadow-none sheet-entry-select">
                        <option value="">All Drivers</option>
                        @foreach($drivers as $driver)
                            <option value="{{ $driver->id }}">{{ $driver->user?->name ?: '-' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 col-lg-2 o-f-inp">
                    <label for="vehicleFilter" class="form-label m-0">Vehicle</label>
                    <select id="vehicleFilter" class="form-select shadow-none sheet-entry-select">
                        <option value="">All Vehicles</option>
                        @foreach($vehicles as $vehicle)
                            <option value="{{ $vehicle->id }}">{{ $vehicle->vehicle_no ?: $vehicle->vehicle_code }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 col-lg-2 d-flex gap-2">
                    <button type="button" id="resetSheetEntryFilters" class="fil-btn mb-1">
                        <i class="fa-solid fa-rotate-left me-1"></i> Reset
                    </button>
                </div>
                <div class="col-12 pt-2">
                    <div class="assignment-filter-group">
                        <span class="assignment-filter-title">Assignment</span>
                        <label class="assignment-filter-option">
                            <input class="form-check-input assignment-filter" type="checkbox" value="all" checked>
                            <span>All</span>
                        </label>
                        <label class="assignment-filter-option">
                            <input class="form-check-input assignment-filter" type="checkbox" value="unassigned">
                            <span>UnAssigned</span>
                        </label>
                        <label class="assignment-filter-option">
                            <input class="form-check-input assignment-filter" type="checkbox" value="assigned">
                            <span>Assigned</span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="table-over">
                <table class="align-middle mb-0 table table-striped tble-cstm bg-transparent" id="sheetEntryTable">
                    <thead>
                        <tr>
                            <th class="text-center">SL No</th>
                            <th class="text-center nowrap">Code</th>
                            <th class="text-center nowrap">Status</th>
                            <th class="text-center nowrap" style="min-width: 130px;">Date</th>
                            <th class="text-center nowrap">SER</th>
                            {{-- <th class="text-center nowrap">Round</th> --}}
                            {{-- <th class="text-center nowrap">NAT</th>
                            <th class="text-center nowrap">KMS</th> --}}
                            <th class="text-center nowrap">Departure</th>
                            <th class="text-center nowrap">Arrival</th>
                            <th class="text-center nowrap">Driver</th>
                            <th class="text-center nowrap">Vehicle</th>
                            {{-- <th class="text-center nowrap">Trip Order Sequence No</th> --}}
                            {{-- <th class="text-center nowrap">Actual Start</th>
                            <th class="text-center nowrap">Actual Reach</th>
                            <th class="text-center nowrap">Starting Km</th>
                            <th class="text-center nowrap">Ending Km</th>
                            <th class="text-center nowrap">Starting Charge</th>
                            <th class="text-center nowrap">Ending Charge</th> --}}
                            <th class="text-center">Vehicle Verified</th>
                            <th class="text-center">Driver Verified</th>
                            <th class="text-center nowrap">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div class="modal fade" id="assignmentHistoryModal" tabindex="-1" aria-labelledby="assignmentHistoryTitle" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content assignment-history-modal">
                <div class="modal-header assignment-history-header">
                    <div>
                        <div class="assignment-history-eyebrow">TRIP SHEET</div>
                        <h5 class="modal-title" id="assignmentHistoryTitle">Assignment History</h5>
                        <p class="mb-0" id="assignmentHistorySubtitle">Driver and bus assignment changes</p>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body assignment-history-body">
                    <div class="assignment-history-summary" id="assignmentHistorySummary"></div>
                    <div class="table-responsive assignment-history-table-wrap">
                        <table class="table align-middle assignment-history-table">
                            <thead><tr><th>Changed by</th><th>Date and time</th><th>Driver</th><th>Bus</th><th>Source</th></tr></thead>
                            <tbody id="assignmentHistoryRows" aria-live="polite"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
         .route-stops-horizontal {
    display: flex !important;
    align-items: center !important;
    gap: 10px !important;

    width: 100% !important;

    /*padding: 16px !important;*/

    /*background: #f8fafc !important;*/

    /*border: 1px solid #e2e8f0 !important;*/
    /*border-radius: 12px !important;*/

    overflow-x: auto !important;
    overflow-y: hidden !important;

    scrollbar-width: thin !important;
}



.route-stop-item {
    position: relative !important;

    flex: 0 0 auto !important;

    min-width: 170px !important;

    padding: 13px 16px !important;

    background: #ffffff !important;

    border: 1px solid #e2e8f0 !important;
    border-radius: 10px !important;

    box-shadow: 0 2px 7px rgba(15, 23, 42, 0.04) !important;

    transition: all 0.2s ease !important;
}


/* Hover */

.route-stop-item:hover {
    transform: translateY(-2px) !important;

    border-color: #cbd5e1 !important;

    box-shadow: 0 6px 14px rgba(15, 23, 42, 0.08) !important;
}

.route-stop-item .fw-semibold {
    display: block !important;

    margin-bottom: 4px !important;

    color: #1e293b !important;

    font-size: 13px !important;
    font-weight: 700 !important;

    line-height: 1.4 !important;

    white-space: nowrap !important;
}


.route-stop-item small {
    display: block !important;

    color: #64748b !important;

    font-size: 10px !important;
    font-weight: 500 !important;

    line-height: 1.3 !important;
}



.route-stop-arrow {
    flex: 0 0 auto !important;

    width: 32px !important;
    height: 32px !important;

    display: flex !important;
    align-items: center !important;
    justify-content: center !important;

    color: #64748b !important;

    background: #ffffff !important;

    border: 1px solid #e2e8f0 !important;

    border-radius: 50% !important;

    font-size: 12px !important;

    box-shadow: 0 2px 5px rgba(15, 23, 42, 0.04) !important;
}



/* First Stop */

.route-stops-horizontal .route-stop-item:first-child {
    background: #eff6ff !important;

    border-color: #eff6ff !important;
}

.route-stops-horizontal .route-stop-item:first-child .fw-semibold {
    color: #1d4ed8 !important;
}

.route-stops-horizontal .route-stop-item:first-child small {
    color: #2563eb !important;
}


/* Last Stop */

.route-stops-horizontal .route-stop-item:last-child {
   background: #fae9ea !important;
    border-color: #fae9ea !important;
}

.route-stops-horizontal .route-stop-item:last-child .fw-semibold {
    color: #dc3545  !important;
}

.route-stops-horizontal .route-stop-item:last-child small {
    color: #dc3545  !important;
}



.route-stop-item:not(:first-child):not(:last-child) {
    background: #f8fafc !important;

    border-color: #e2e8f0 !important;
}




.route-stops-horizontal + * {
    margin-top: 0 !important;
}



.route-stops-horizontal::-webkit-scrollbar {
    height: 5px !important;
}

.route-stops-horizontal::-webkit-scrollbar-track {
    background: #f1f5f9 !important;

    border-radius: 10px !important;
}

.route-stops-horizontal::-webkit-scrollbar-thumb {
    background: #cbd5e1 !important;

    border-radius: 10px !important;
}

        .assignment-filter-group {
            align-items: center;
            background: #f8fafc;
            border: 1px solid #d8e0eb;
            border-radius: 10px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            padding: 12px 14px;
        }

        .assignment-filter-title {
            color: #344054;
            font-size: 14px;
            font-weight: 700;
            margin-right: 4px;
        }

        .assignment-filter-option {
            align-items: center;
            background: #fff;
            border:1px solid #cbd5e1;
            border-radius: 8px;
            color: #344054;
            cursor: pointer;
            display: inline-flex;
            font-weight: 600;
            gap: 8px;
            margin: 0;
            min-width: 125px;
            padding: 9px 14px;
            transition: border-color .2s ease, background-color .2s ease, box-shadow .2s ease;
        }

        .assignment-filter-option:hover {
            border-color: #86a8e7;
        }

        .assignment-filter-option:has(.assignment-filter:checked) {
               background: #ddf5e6;
    border-color: #16a34a;
    /* box-shadow: 0 0 0 3px rgba(13, 110, 253, .12); */
    color: #16a34a;
        }

        .assignment-filter-option .form-check-input {
            flex: 0 0 auto;
            height: 18px;
            margin: 0;
            width: 18px;
        }
        #assignmentHistoryModal .assignment-history-modal { border: 0; border-radius: 16px; overflow: hidden; box-shadow: 0 24px 60px rgba(8, 35, 65, .25); }
        #assignmentHistoryModal .assignment-history-header { align-items: flex-start; background: linear-gradient(125deg, #0b2b50, #164b7b); border: 0; color: #fff; padding: 24px 28px; }
        #assignmentHistoryModal .assignment-history-eyebrow { color: #a9d5f5; font-size: 11px; font-weight: 700; letter-spacing: .14em; margin-bottom: 7px; }
        #assignmentHistoryModal .modal-title { color: #fff; font-size: 22px; font-weight: 700; line-height: 1.3; overflow-wrap: anywhere; }
        #assignmentHistoryModal .assignment-history-header p { color: #d9eafa; font-size: 13px; margin-top: 5px; }
        #assignmentHistoryModal .assignment-history-body { background: #f5f8fc; padding: 24px 28px 28px; }
        #assignmentHistoryModal .assignment-history-summary { color: #475569; font-size: 13px; font-weight: 600; margin-bottom: 16px; }
        #assignmentHistoryModal .assignment-history-table-wrap { background: #fff; border: 1px solid #dce6f0; border-radius: 12px; box-shadow: 0 3px 12px rgba(20, 57, 93, .06); }
        #assignmentHistoryModal .assignment-history-table { margin: 0; min-width: 900px; table-layout: fixed; width: 100%; }
        #assignmentHistoryModal .assignment-history-table th { background: #eaf2fa; border-bottom: 1px solid #d8e5f1; color: #24445f; font-size: 12px; font-weight: 700; padding: 14px 18px; text-transform: uppercase; }
        #assignmentHistoryModal .assignment-history-table td { border-color: #e8eef5; color: #24364a; font-size: 14px; overflow-wrap: anywhere; padding: 16px 18px; vertical-align: middle; }
        #assignmentHistoryModal .assignment-history-table tbody tr:nth-child(even) { background: #f8fbfe; }
        #assignmentHistoryModal .assignment-history-table th:nth-child(1) { width: 16%; }
        #assignmentHistoryModal .assignment-history-table th:nth-child(2) { width: 19%; }
        #assignmentHistoryModal .assignment-history-table th:nth-child(3), #assignmentHistoryModal .assignment-history-table th:nth-child(4) { width: 26%; }
        #assignmentHistoryModal .assignment-history-table th:nth-child(5) { width: 13%; }
        #assignmentHistoryModal .assignment-history-old { color: #64748b; }
        #assignmentHistoryModal .assignment-history-arrow { color: #2380c2; font-weight: 800; padding: 0 5px; }
        #assignmentHistoryModal .assignment-history-source { background: #e8f3fb; border-radius: 999px; color: #145b8b; display: inline-block; font-size: 12px; font-weight: 700; padding: 5px 10px; }
        #assignmentHistoryModal .assignment-history-empty { color: #64748b; padding: 30px 18px; text-align: center; }
        @media (max-width: 575px) { #assignmentHistoryModal .assignment-history-header, #assignmentHistoryModal .assignment-history-body { padding: 20px; } }
    </style>

    @section('scripts')
        <script>
            $(function () {
                var sheetEntryTable = $('#sheetEntryTable').DataTable({
                    processing: true,
                    serverSide: true,
                    searching: false,
                    pageLength: 10,
                    ordering: true,
                    responsive: true,
                    ajax: {
                        url: "{{ route('trips.sheet', $record->id) }}",
                        data: function (data) {
                            data.entry_date = $('#entryDateFilter').val();
                            data.ser_search = $('#serSearchFilter').val();
                            data.entry_status = $('#entryStatusFilter').val();
                            data.driver_profile_id = $('#driverFilter').val();
                            data.vehicle_id = $('#vehicleFilter').val();
                            data.assignment_status = $('.assignment-filter:checked').val() || 'all';
                        }
                    },
                    columns: [
                        { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center' },
                        { data: 'code', name: 'trip_sheet_entries.code', className: 'text-center' },
                        { data: 'status', name: 'trip_sheet_entries.status', className: 'text-center' },
                        { data: 'trip_date', name: 'trip_sheets.date', className: 'text-center nowrap', width: '130px' },
                        { data: 'service_code', name: 'service_code', className: 'text-center' },
                        // { data: 'round_no', name: 'round_no', className: 'text-center' },
                        //{ data: 'trip_nature', name: 'trip_nature', className: 'text-center' },
                        //{ data: 'schedule_km', name: 'schedule_km', className: 'text-center' },
                        { data: 'departure_time', name: 'departure_time', className: 'text-center' },
                        { data: 'arrival_time', name: 'arrival_time', className: 'text-center' },
                        { data: 'driver_name', name: 'driverProfile.user.name', orderable: false, searchable: false, className: 'text-center' },
                        { data: 'vehicle_no', name: 'vehicle.vehicle_no', orderable: false, searchable: false, className: 'text-center' },
                        //{ data: 'trip_order_sequence_no', name: 'trip_order_sequence_no', className: 'text-center' },
                        // { data: 'actual_start_time', name: 'actual_start_time', className: 'text-center' },
                        // { data: 'actual_reach_time', name: 'actual_reach_time', className: 'text-center' },
                        // { data: 'starting_km', name: 'starting_km', className: 'text-center' },
                        // { data: 'ending_km', name: 'ending_km', className: 'text-center' },
                        // { data: 'starting_electric_charge', name: 'starting_electric_charge', className: 'text-center' },
                        // { data: 'ending_electric_charge', name: 'ending_electric_charge', className: 'text-center' },
                        { data: 'is_vehicle_verified', name: 'is_vehicle_verified', className: 'text-center' },
                        { data: 'is_driver_verified', name: 'is_driver_verified', className: 'text-center' },
                        { data: 'action', name: 'action', orderable: false, searchable: false, className: 'text-center' }
                    ],
                    language: {
                        emptyTable: 'No trip sheet entries found.'
                    },
                    order: []
                });

                var serSearchTimer;
                $('#serSearchFilter').on('input', function () {
                    clearTimeout(serSearchTimer);
                    serSearchTimer = setTimeout(function () {
                        sheetEntryTable.ajax.reload();
                    }, 300);
                });

                $('#entryDateFilter').on('change', function () {
                    sheetEntryTable.ajax.reload();
                });

                $('.sheet-entry-select').select2({ width: '100%' });
                $('.sheet-entry-select').on('change', function () {
                    sheetEntryTable.ajax.reload();
                });

                $('.assignment-filter').on('change', function () {
                    $('.assignment-filter').not(this).prop('checked', false);
                    if (!this.checked) {
                        $('.assignment-filter[value="all"]').prop('checked', true);
                    }
                    sheetEntryTable.ajax.reload();
                });

                $('#resetSheetEntryFilters').on('click', function () {
                    $('#entryDateFilter, #serSearchFilter, #entryStatusFilter, #driverFilter, #vehicleFilter').val('');
                    $('.sheet-entry-select').trigger('change.select2');
                    $('.assignment-filter').prop('checked', false);
                    $('.assignment-filter[value="all"]').prop('checked', true);
                    sheetEntryTable.ajax.reload();
                });

                $(document).on('click', '.view-assignment-history', function () {
                    const rows = $('#assignmentHistoryRows').empty();
                    $('#assignmentHistoryTitle').text('Assignment History');
                    $('#assignmentHistorySummary').text('Loading changes...');
                    $('<tr><td colspan="5" class="assignment-history-empty">Loading assignment history...</td></tr>').appendTo(rows);
                    $('#assignmentHistoryModal').modal('show');
                    $.getJSON($(this).data('url')).done(function (response) {
                        $('#assignmentHistoryTitle').text(response.trip_code);
                        $('#assignmentHistorySummary').text(response.history.length + (response.history.length === 1 ? ' recorded change' : ' recorded changes') + ' · Newest first');
                        rows.empty();
                        if (!response.history.length) {
                            $('<tr><td colspan="5" class="assignment-history-empty">No assignment changes recorded for this trip yet.</td></tr>').appendTo(rows);
                            return;
                        }
                        response.history.forEach(function (change) {
                            const row = $('<tr>');
                            $('<td>').text(change.changed_by).appendTo(row);
                            $('<td>').text(change.changed_at).appendTo(row);
                            [[change.old_driver, change.new_driver], [change.old_vehicle, change.new_vehicle]].forEach(function (pair) {
                                const cell = $('<td>').appendTo(row);
                                $('<span class="assignment-history-old">').text(pair[0]).appendTo(cell);
                                $('<span class="assignment-history-arrow" aria-hidden="true">').text('→').appendTo(cell);
                                $('<span>').text(pair[1]).appendTo(cell);
                            });
                            $('<td>').append($('<span class="assignment-history-source">').text(change.source)).appendTo(row);
                            rows.append(row);
                        });
                    }).fail(function () {
                        $('#assignmentHistorySummary').text('');
                        rows.empty();
                        $('<tr><td colspan="5" class="assignment-history-empty text-danger">Unable to load assignment history. Please try again.</td></tr>').appendTo(rows);
                    });
                });

                $(document).on('submit', '.delete-sheet-entry', function (event) {
                    event.preventDefault();

                    var form = this;

                    Swal.fire({
                        title: 'Delete entry?',
                        text: 'This trip sheet entry will be permanently deleted.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: 'Yes, delete',
                        cancelButtonText: 'Cancel'
                    }).then(function (result) {
                        if (result.isConfirmed) {
                            var deleteForm = $(form);
                            var deleteButton = deleteForm.find('button[type="submit"]');
                            deleteButton.prop('disabled', true);

                            $.ajax({
                                url: deleteForm.attr('action'),
                                type: 'POST',
                                data: deleteForm.serialize(),
                                headers: { 'Accept': 'application/json' },
                                success: function (response) {
                                    sheetEntryTable.ajax.reload(null, false);
                                    Swal.fire({
                                        icon: 'success',
                                        title: 'Deleted',
                                        text: response.message,
                                        timer: 1800,
                                        showConfirmButton: false
                                    });
                                },
                                error: function (xhr) {
                                    deleteButton.prop('disabled', false);
                                    Swal.fire({
                                        icon: 'error',
                                        title: 'Delete failed',
                                        text: xhr.responseJSON?.message || 'Unable to delete the trip sheet entry.'
                                    });
                                }
                            });
                        }
                    });
                });
            });
        </script>
    @endsection
</x-app-layout>
