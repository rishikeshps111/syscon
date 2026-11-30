<script>
$(function () {
    const baseUrl = @json(route('employee-incidents.index', $employee));
    const createUrl = @json(route('employee-incidents.create', $employee));
    const exportUrl = @json(route('employee-incidents.export', $employee));
    const csrf = @json(csrf_token());
    const table = $('#table').DataTable({processing: true, serverSide: true,
        ajax: {url: baseUrl, data: data => {data.issue_category_id = $('#issueFilter').val(); data.trip_related = $('#tripFilter').val();}},
        columns: [
            {data: 'checkbox', orderable: false, searchable: false, className: 'text-center'},
            {data: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center'},
            {data: 'incident_date', name: 'incident_date', className: 'text-center'},
            {data: 'title', name: 'title', className: 'text-center'},
            {data: 'priority', name: 'priority', className: 'text-center'},
            {data: 'issue', orderable: false, searchable: false, className: 'text-center'},
            {data: 'sub_issue', orderable: false, searchable: false, className: 'text-center'},
            {data: 'trip_code', orderable: false, searchable: false, className: 'text-center'},
            {data: 'remarks', name: 'remarks', className: 'text-center'},
            {data: 'creator_name', orderable: false, searchable: false, className: 'text-center'},
            {data: 'action', orderable: false, searchable: false, className: 'text-center'}
        ], order: [[2, 'desc']]
    });
    $('#issueFilter,#tripFilter').select2({width: '100%'}).on('change', () => table.ajax.reload());
    $('#resetFilters').on('click', () => {$('#issueFilter,#tripFilter').val('').trigger('change');});

    let subcategoryRequest = null;
    let subcategoryGeneration = 0;
    function syncIncidentFields(clearSub) {
        const trip = $('#isTripRelated').val() === '1';
        $('#tripField').toggle(trip); $('#tripEntry').prop('required', trip);
        if (!trip) $('#tripEntry').val(null).trigger('change');
        const category = $('#issueCategory').val(), other = category === 'other';
        $('#customIssueField').toggle(other); $('#customIssue').prop('required', other);
        const subIssue = $('#subIssue');
        const savedId = clearSub ? '' : String(subIssue.val() || '');
        const savedName = clearSub ? '' : subIssue.find('option:selected').text();
        const generation = ++subcategoryGeneration;
        if (subcategoryRequest) subcategoryRequest.abort();
        subIssue.empty().append(new Option('--- Select ---', ''));
        if (!category || other) {
            $('#subIssueField').hide();
            subIssue.prop('required', false).prop('disabled', true).trigger('change');
            return;
        }
        $('#subIssueField').show();
        subIssue.prop('required', false).prop('disabled', true).trigger('change');
        subcategoryRequest = $.get(subIssue.data('url'), {issue_category_id: category})
            .done(function (rows) {
                if (generation !== subcategoryGeneration) return;
                rows.forEach(function (row) {subIssue.append(new Option(row.name, row.id));});
                if (savedId && !rows.some(row => String(row.id) === savedId)) {
                    subIssue.append(new Option(savedName, savedId));
                }
                subIssue.val(savedId || '').prop('required', rows.length > 0)
                    .prop('disabled', rows.length === 0 && !savedId).trigger('change');
                $('#subIssueField').toggle(rows.length > 0 || !!savedId);
            }).fail(function (_xhr, status) {
                if (generation !== subcategoryGeneration || status === 'abort') return;
                if (savedId) subIssue.append(new Option(savedName, savedId, true, true));
                subIssue.prop('disabled', !savedId).trigger('change');
                showToast('error', 'Unable to load sub issues.');
            }).always(function () {
                if (generation === subcategoryGeneration) subcategoryRequest = null;
            });
    }
    $(document).on('click', '.incident-form-btn', function () {
        const id = $(this).data('id');
        $.get(id ? baseUrl + '/' + id + '/edit' : createUrl).done(response => {
            $('#modalBody').html(response.html); $('#modalTitle').text(response.title); $('#formModal').modal('show');
            $('#isTripRelated,#issueCategory,#subIssue,#incidentPriority').select2({width: '100%', dropdownParent: $('#formModal')});
            $('#tripEntry').select2({width: '100%', dropdownParent: $('#formModal'), ajax: {
                url: $('#tripEntry').data('url'), dataType: 'json', delay: 250,
                data: params => ({q: params.term || ''}), processResults: rows => ({results: rows})
            }});
            syncIncidentFields(false);
        }).fail(() => showToast('error', 'Failed to load form.'));
    });
    $(document).on('click', '.incident-view-btn', function () {
        $.get(baseUrl + '/' + $(this).data('id')).done(response => {
            $('#modalBody').html(response.html); $('#modalTitle').text(response.title); $('#formModal').modal('show');
        }).fail(() => showToast('error', 'Failed to load record.'));
    });
    $('#checkAll').on('change', function () {$('.row-check').prop('checked', this.checked);});
    table.on('draw', () => $('#checkAll').prop('checked', false));
    $('#exportSelected').on('click', function () {
        const ids = $('.row-check:checked').map(function () {return $(this).val();}).get();
        if (!ids.length) {showToast('warning', 'Please select at least one row to export.'); return;}
        $.ajax({url: exportUrl, type: 'POST', data: {_token: csrf, ids}, xhrFields: {responseType: 'blob'},
            success: data => {const url = URL.createObjectURL(new Blob([data])); const link = $('<a>').attr({href: url, download: 'employee-incidents.xlsx'}).appendTo('body'); link[0].click(); link.remove(); URL.revokeObjectURL(url); showToast('success', 'Export completed successfully.');},
            error: () => showToast('error', 'Export failed.')});
    });
    $(document).on('change', '#isTripRelated', () => syncIncidentFields(false));
    $(document).on('change', '#issueCategory', () => syncIncidentFields(true));
    $(document).on('submit', '#incidentForm', function (event) {
        event.preventDefault();
        const form = $(this), button = form.find('button[type="submit"]'), label = button.html();
        form.find('.error-text').text(''); form.find('.form-control,.form-select').removeClass('is-invalid');
        button.prop('disabled', true).html('Loading...');
        $.ajax({url: form.attr('action'), type: form.find('input[name="_method"]').val() || 'POST', data: form.serialize(),
            success: response => {table.ajax.reload(); $('#formModal').modal('hide'); showToast('success', response.message);},
            error: xhr => {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    $.each(xhr.responseJSON.errors, (field, messages) => {
                        form.find('.' + field + '_error').text(messages[0]); form.find('[name="' + field + '"]').addClass('is-invalid');
                    });
                } else showToast('error', xhr.responseJSON?.message || 'Something went wrong');
            }, complete: () => button.prop('disabled', false).html(label)});
    });
    $(document).on('click', '.incident-delete-btn', function () {
        if (!confirm('Do you really want to delete this record?')) return;
        $.ajax({url: baseUrl + '/' + $(this).data('id'), type: 'DELETE', data: {_token: csrf}})
            .done(response => {table.ajax.reload(); showToast('success', response.message);})
            .fail(xhr => showToast('error', xhr.responseJSON?.message || 'Unable to delete record.'));
    });
});
</script>
