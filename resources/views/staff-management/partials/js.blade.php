<script>
    $(function () {
        const staffApiModuleModal = document.getElementById('staffApiModuleModal');
        const staffApiConfirmModal = document.getElementById('staffApiConfirmModal');
        const staffApiPasscodeModal = document.getElementById('staffApiPasscodeModal');
        let staffApiAction = null;
        let staffApiConfirmation = null;
        $('#designationFilter, #depotFilter').select2({
            placeholder: '---Select---',
            allowClear: true,
            width: '100%'
        });
        const allDesignationOptions = $('#designationFilter option').clone();

        var table = $('#table').DataTable({
            processing: true,
            serverSide: true,
            searching: false,
            pageLength: 10,
            lengthMenu: [
                [10, 25, 50, 100, -1],
                [10, 25, 50, 100, "All"]
            ],
            ajax: {
                url: "{{ route('staff-management.index') }}",
                data: filters
            },
            columns: [
                {
                    data: 'checkbox',
                    name: 'checkbox',
                    orderable: false,
                    searchable: false,
                    render: function (data, type, row) {
                        return `<input type="checkbox" class="row-check" value="${row.id}">`;
                    },
                    className: 'text-center'
                },
                { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center' },
                { data: 'code', name: 'code', className: 'text-center' },
                { data: 'ref_code', name: 'ref_code', defaultContent: '-', className: 'text-center' },
                { data: 'name', name: 'name', className: 'text-center' },
                { data: 'role', name: 'role', orderable: false, searchable: false, className: 'text-center' },
                { data: 'designation', name: 'designation', orderable: false, searchable: false, className: 'text-center' },
                { data: 'date_of_joining', name: 'date_of_joining', orderable: false, searchable: false, className: 'text-center' },
                { data: 'status', name: 'status', orderable: false, searchable: false, className: 'text-center' },
                { data: 'action', name: 'action', orderable: false, searchable: false, className: 'text-center' }
            ],
            order: [[3, 'asc']]
        });

        let searchTimer;
        $('#searchFilter').on('keyup', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(reloadTable, 300);
        });

        $('#searchFilters').on('click', reloadTable);

        let isResettingFilters = false;

        $('#roleFilter').on('change', function () {
            const role = $(this).val();
            const current = $('#designationFilter').val();
            const matching = allDesignationOptions.filter(function () {
                return !$(this).val() || !role || $(this).data('role-type') === role;
            });
            $('#designationFilter').empty().append(matching).val(
                matching.filter('[value="' + current + '"]').length ? current : ''
            ).trigger('change.select2');
            $('#designationFilterWrap').show();
            reloadTable();
        });

        $('#resetFilters').on('click', function () {
            isResettingFilters = true;
            $('#roleFilter, #designationFilter, #depotFilter, #employmentTypeFilter, #statusFilter').val('');
            $('#designationFilter, #depotFilter').trigger('change.select2');
            $('#designationFilterWrap').show();
            $('#dateOfJoiningFilter').val('');
            $('#searchFilter').val('');
            $('#checkAll').prop('checked', false);
            $('.row-check').prop('checked', false);
            isResettingFilters = false;
            reloadTable();
        });

        $(document).on('click', '.toggleStatus', function () {
            let id = $(this).data('id');
            let currentStatus = $(this).data('status');
            let newStatus = currentStatus == 1 ? 0 : 1;

            $.ajax({
                url: "{{ route('staff-management.status') }}",
                type: "POST",
                data: {
                    _token: "{{ csrf_token() }}",
                    id: id,
                    status: newStatus
                },
                success: function (res) {
                    table.ajax.reload();
                    showToast('success', res.message);
                },
                error: function (xhr) {
                    table.ajax.reload();
                    if (xhr.status === 422 && Array.isArray(xhr.responseJSON?.missing_documents)) {
                        const documents = xhr.responseJSON.missing_documents;
                        Swal.fire({
                            icon: 'warning',
                            title: 'Mandatory Documents Required',
                            html: '<p>Please add and verify the following mandatory documents to make this user active:</p>' +
                                '<ul class="text-start mb-0">' + documents.map(document => '<li>' + $('<div>').text(document).html() + '</li>').join('') + '</ul>',
                            confirmButtonText: 'OK'
                        });
                        return;
                    }
                    let message = xhr.responseJSON?.message || 'An error occurred. Please try again.';
                    if (xhr.status === 422 && xhr.responseJSON?.errors) {
                        message = Object.values(xhr.responseJSON.errors).flat().join('<br>');
                    }
                    showToast('error', message);
                }
            });
        });

        function showStaffApiPasscode(passcode, title) {
            $('#staffApiPasscodeTitle').text(title);
            $('#generatedPasscode').val(passcode);
            bootstrap.Modal.getOrCreateInstance(staffApiPasscodeModal).show();
        }

        $('#copyStaffApiPasscode').on('click', function () {
            copyGeneratedPasscode($('#generatedPasscode').val());
        });

        $(document).on('click', '.staff-api-enable, .staff-api-edit-module', function (event) {
            event.preventDefault();
            const enabling = $(this).hasClass('staff-api-enable');
            staffApiAction = { url: $(this).data('url'), enabling: enabling };
            $('#staffApiModuleTitle').text(enabling ? 'Enable Application Login' : 'Edit Staff App Module');
            $('#staffApiModuleSubmit').text(enabling ? 'Enable' : 'Save');
            $('#staffApiModuleSelect').val($(this).data('module') || '').removeClass('is-invalid');
            $('#staffApiModuleError').text('').addClass('d-none');
            bootstrap.Modal.getOrCreateInstance(staffApiModuleModal).show();
        });

        $('#staffApiModuleForm').on('submit', function (event) {
            event.preventDefault();
            if (!this.reportValidity() || !staffApiAction) return;
            const action = staffApiAction;
            const submit = $('#staffApiModuleSubmit').prop('disabled', true);
            $(staffApiModuleModal).find('[data-bs-dismiss="modal"]').prop('disabled', true);
            $('#staffApiModuleError').text('').addClass('d-none');
            $.ajax({
                url: action.url,
                type: action.enabling ? 'POST' : 'PATCH',
                data: { _token: "{{ csrf_token() }}", staff_api_module: $('#staffApiModuleSelect').val() }
            }).done(function (res) {
                table.ajax.reload(null, false);
                if (action.enabling) {
                    $(staffApiModuleModal).one('hidden.bs.modal', function () {
                        showStaffApiPasscode(res.passcode, 'Application Status Enabled');
                    });
                } else {
                    showToast('success', res.message);
                }
                bootstrap.Modal.getOrCreateInstance(staffApiModuleModal).hide();
            }).fail(function (xhr) {
                $('#staffApiModuleSelect').addClass('is-invalid');
                $('#staffApiModuleError').text(xhr.responseJSON?.errors?.staff_api_module?.[0]
                    || xhr.responseJSON?.message || 'Unable to update Staff app module.').removeClass('d-none');
            }).always(function () {
                submit.prop('disabled', false);
                $(staffApiModuleModal).find('[data-bs-dismiss="modal"]').prop('disabled', false);
            });
        });

        function confirmStaffApiAction(url, title, message, buttonText, regenerating) {
            staffApiConfirmation = { url: url, regenerating: regenerating };
            $('#staffApiConfirmTitle').text(title);
            $('#staffApiConfirmMessage').text(message);
            $('#staffApiConfirmSubmit').text(buttonText);
            bootstrap.Modal.getOrCreateInstance(staffApiConfirmModal).show();
        }

        $(document).on('click', '.regenerate-passcode', function (event) {
            event.preventDefault();
            confirmStaffApiAction($(this).data('url'), 'Regenerate Passcode',
                'Generate a new passcode for this user?', 'Regenerate', true);
        });

        $(document).on('click', '.staff-api-disable', function (event) {
            event.preventDefault();
            confirmStaffApiAction($(this).data('url'), 'Disable Application Status',
                'Disable application login for this Staff user?', 'Disable', false);
        });

        $('#staffApiConfirmSubmit').on('click', function () {
            if (!staffApiConfirmation) return;
            const action = staffApiConfirmation;
            const submit = $(this).prop('disabled', true);
            $(staffApiConfirmModal).find('[data-bs-dismiss="modal"]').prop('disabled', true);
            $.post(action.url, { _token: "{{ csrf_token() }}" }).done(function (res) {
                table.ajax.reload(null, false);
                if (action.regenerating) {
                    $(staffApiConfirmModal).one('hidden.bs.modal', function () {
                        showStaffApiPasscode(res.passcode, 'Passcode Regenerated');
                    });
                } else {
                    showToast('success', res.message);
                }
                bootstrap.Modal.getOrCreateInstance(staffApiConfirmModal).hide();
            }).fail(function (xhr) {
                showToast('error', xhr.responseJSON?.message || 'Unable to update application status.');
            }).always(function () {
                submit.prop('disabled', false);
                $(staffApiConfirmModal).find('[data-bs-dismiss="modal"]').prop('disabled', false);
            });
        });

        function copyGeneratedPasscode(passcode) {
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(String(passcode)).then(function () {
                    showToast('success', 'Passcode copied to clipboard.');
                }).catch(function () {
                    fallbackCopyPasscode(passcode);
                });
                return;
            }

            fallbackCopyPasscode(passcode);
        }

        function fallbackCopyPasscode(passcode) {
            var input = document.createElement('textarea');
            input.value = String(passcode);
            input.style.position = 'fixed';
            input.style.opacity = '0';
            document.body.appendChild(input);
            input.select();
            document.execCommand('copy');
            document.body.removeChild(input);
            showToast('success', 'Passcode copied to clipboard.');
        }

        $('#checkAll').on('change', function () {
            $('.row-check').prop('checked', this.checked);
        });

        $(document).on('click', '#exportSelected', function () {
            let selectedIds = [];
            $('.row-check:checked').each(function () {
                selectedIds.push($(this).val());
            });
            if (selectedIds.length === 0) {
                showToast('warning', 'Please select at least one row to export.');
                return;
            }
            $.ajax({
                url: "{{ route('staff-management.export') }}",
                type: 'POST',
                data: { _token: "{{ csrf_token() }}", ids: selectedIds },
                xhrFields: {
                    responseType: 'blob'
                },
                success: function (data) {
                    let blob = new Blob([data], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
                    let url = window.URL.createObjectURL(blob);
                    let a = document.createElement('a');
                    a.href = url;
                    a.download = 'staff-management.xlsx';
                    document.body.appendChild(a);
                    a.click();
                    window.URL.revokeObjectURL(url);
                    document.body.removeChild(a);
                    $('.row-check').prop('checked', false);
                    $('#checkAll').prop('checked', false);
                    showToast('success', 'Export completed successfully.');
                },
                error: function () {
                    showToast('error', 'Export failed.');
                }
            });
        });

        function filters(data) {
            data.search_text = $('#searchFilter').val();
            data.role = $('#roleFilter').val();
            data.designation_id = $('#designationFilter').val();
            data.depot_id = $('#depotFilter').val();
            data.employment_type = $('#employmentTypeFilter').val();
            data.status = $('#statusFilter').val();
            data.date_of_joining = $('#dateOfJoiningFilter').val();
        }

        function reloadTable() {
            $('#checkAll').prop('checked', false);
            table.ajax.reload();
        }

    });

    function deleteRow(id) {
        deleteRecord('/staff-management/' + id, 'table', 'Do you really want to delete this staff?');
    }
</script>
