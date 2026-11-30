<script>
$(function () {
    const listUrl = @json(route('issue-masters.index', $type));
    const formUrl = @json(route('issue-masters.create', $type));
    const statusUrl = @json(route('issue-masters.status', $type));
    const exportUrl = @json(route('issue-masters.export', $type));
    const columns = [
        {data: 'checkbox', orderable: false, searchable: false, className: 'text-center'},
        {data: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center'},
        {data: 'code', name: 'code', className: 'text-center'}
    ];
    if (@json($type) === 'subcategories') columns.push({data: 'category_name', name: 'category.name', orderable: false, className: 'text-center'});
    columns.push(
        {data: 'name', name: 'name', className: 'text-center'},
        {data: 'status', orderable: false, searchable: false, className: 'text-center'},
        {data: 'action', orderable: false, searchable: false, className: 'text-center'}
    );
    const table = $('#table').DataTable({processing: true, serverSide: true,
        ajax: {url: listUrl, data: data => {data.status = $('#statusFilter').val();}}, columns});
    $('#statusFilter').select2({width: '100%'}).on('change', () => {$('#checkAll').prop('checked', false); table.ajax.reload();});
    $('#resetFilters').on('click', () => {$('#statusFilter').val('').trigger('change'); $('#checkAll').prop('checked', false);});
    $(document).on('click', '.form-btn', function () {
        $.get(formUrl, {id: $(this).data('id')}).done(response => {
            $('#modalBody').html(response.html); $('#modalTitle').text(response.title); $('#formModal').modal('show');
            $('#commonForm select').select2({width: '100%', dropdownParent: $('#formModal')});
        }).fail(() => showToast('error', 'Failed to load form.'));
    });
    $(document).on('submit', '#commonForm', function (event) {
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
    $(document).on('click', '.toggleStatus', function () {
        const input = $(this), status = input.data('status') == 1 ? 0 : 1;
        $.post(statusUrl, {_token: @json(csrf_token()), id: input.data('id'), status})
            .done(response => {table.ajax.reload(); showToast('success', response.message);})
            .fail(() => {table.ajax.reload(); showToast('error', 'Unable to update status.');});
    });
    $('#checkAll').on('change', function () {$('.row-check').prop('checked', this.checked);});
    $('#exportSelected').on('click', function () {
        const ids = $('.row-check:checked').map(function () {return $(this).val();}).get();
        if (!ids.length) {showToast('warning', 'Please select at least one row to export.'); return;}
        $.ajax({url: exportUrl, type: 'POST', data: {_token: @json(csrf_token()), ids}, xhrFields: {responseType: 'blob'},
            success: data => {const url = URL.createObjectURL(new Blob([data])); const link = $('<a>').attr({href: url, download: @json('issue-'.$type.'.xlsx')}).appendTo('body'); link[0].click(); link.remove(); URL.revokeObjectURL(url); showToast('success', 'Export completed successfully.');},
            error: () => showToast('error', 'Export failed.')});
    });
});
function deleteRow(id) {deleteRecord(@json(url('/issue-masters/'.$type)).replace(/\/$/, '') + '/' + id, 'table', 'Do you really want to delete this record?');}
</script>
