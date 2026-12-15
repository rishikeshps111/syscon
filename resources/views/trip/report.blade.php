@section('title')
    Trip Report
@endsection
<x-app-layout>
    <section class="section dashboard section-top-padding">
        <div class="page-title">
            <h3>Trip Report</h3>
            <nav>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item active">Trip Report</li>
                </ol>
            </nav>
        </div>

        <div class="row">
            <div class="col-lg-12">
                <div class="main-table-container">
                    <form id="tripReportForm" action="{{ route('trips.report.download') }}" method="GET">
                        <input type="hidden" name="columns_present" value="1">
                        <div id="selectedTripReportColumns"></div>
                        <div class="row align-items-end">
                            <div class="col-lg-4 mb-3">
                                <div class="o-f-inp">
                                    <label for="date_from">From Date</label>
                                    <input type="date" id="date_from" name="date_from" class="form-control shadow-none"
                                        value="{{ old('date_from', $filters['date_from'] ?? '') }}">
                                    @error('date_from')
                                        <span class="text-danger">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-lg-4 mb-3">
                                <div class="o-f-inp">
                                    <label for="date_to">To Date</label>
                                    <input type="date" id="date_to" name="date_to" class="form-control shadow-none"
                                        value="{{ old('date_to', $filters['date_to'] ?? '') }}">
                                    @error('date_to')
                                        <span class="text-danger">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-lg-4 mb-3">
                                <div class="o-f-inp">
                                    <label for="depot_id">Depot</label>
                                    <select id="depot_id" name="depot_id" class="form-select shadow-none select2">
                                        <option value="">---Select---</option>
                                        @foreach ($depots as $depot)
                                            <option value="{{ $depot->id }}" @selected((string) old('depot_id', $filters['depot_id'] ?? '') === (string) $depot->id)>
                                                {{ $depot->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('depot_id')
                                        <span class="text-danger">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-lg-12 mb-3">
                                <label>Report Columns</label>
                                <div class="d-flex align-items-center gap-3">
                                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal"
                                        data-bs-target="#tripReportColumnModal">Choose and Rearrange Columns</button>
                                    <span id="tripReportColumnCount">{{ count($selectedColumns) }} columns selected</span>
                                </div>
                                <div id="tripReportColumnPreview" class="report-column-preview"></div>
                            </div>
                            <div class="col-lg-12 mb-3">
                                <div class="btns-group-container">
                                    <button type="button" class="fil-btn" id="resetTripReport">Reset</button>
                                    <button type="submit" class="exp-btn m-0" >Download
                                        Report</button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="modal fade" id="tripReportColumnModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header"><h5 class="modal-title">Choose Trip Report Columns</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    <div class="modal-body">
                        <p class="report-column-help">Select columns, then drag the handle or use its arrow keys to change the order.</p>
                        <div class="d-flex gap-2 mb-3">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="checkAllTripReportColumns">Check All</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="uncheckAllTripReportColumns">Uncheck All</button>
                        </div>
                        <div id="tripReportColumnGrid" class="report-column-grid">
                            @foreach($reportColumns as $key => $label)
                                <label class="report-column-option" data-key="{{ $key }}">
                                    <input type="checkbox" class="trip-report-column-check" value="{{ $key }}"
                                        @checked(in_array($key, $selectedColumns, true))>
                                    <span>{{ str_replace("\n", ' ', $label) }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal">Apply Columns</button></div>
                </div>
            </div>
        </div>
    </section>

    @section('scripts')
        <script src="{{ asset('assets/js/report-column-order.js') }}"></script>
        <script>
            $(function () {
                const grid = document.getElementById('tripReportColumnGrid');
                function syncColumns() {
                    const selected = Array.from(grid.querySelectorAll('.trip-report-column-check:checked')).map(item => item.value);
                    $('#selectedTripReportColumns').empty();
                    selected.forEach(key => $('<input>', { type: 'hidden', name: 'columns[]', value: key }).appendTo('#selectedTripReportColumns'));
                    $('#tripReportColumnCount').text(selected.length + ' columns selected');
                    const labels = Array.from(grid.querySelectorAll('.trip-report-column-check:checked')).map(item => item.closest('label').querySelector('span:last-child').textContent.trim());
                    $('#tripReportColumnPreview').text(labels.length ? labels.slice(0, 8).join(', ') + (labels.length > 8 ? ' +' + (labels.length - 8) + ' more' : '') : 'No columns selected');
                }
                window.initReportColumnOrder(grid, syncColumns);
                $(grid).on('change', '.trip-report-column-check', syncColumns);
                $('#checkAllTripReportColumns').on('click', function () { $('.trip-report-column-check').prop('checked', true); syncColumns(); });
                $('#uncheckAllTripReportColumns').on('click', function () { $('.trip-report-column-check').prop('checked', false); syncColumns(); });
                $('#tripReportForm').on('submit', function (event) {
                    if (!grid.querySelector('.trip-report-column-check:checked')) {
                        event.preventDefault();
                        showToast('warning', 'Choose at least one report column.');
                    }
                });
                syncColumns();
                $('#depot_id').select2({
                    placeholder: '---Select---',
                    allowClear: true,
                    width: '100%'
                });

                $('#resetTripReport').on('click', function () {
                    $('#date_from, #date_to').val('');
                    $('#depot_id').val('').trigger('change');
                    $('.trip-report-column-check').prop('checked', true);
                    syncColumns();
                });
            });
        </script>
    @endsection
    @section('styles')
        <link rel="stylesheet" href="{{ asset('assets/css/report-column-order.css') }}">
    @endsection
</x-app-layout>
