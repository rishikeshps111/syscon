@section('title', 'Notifications')
<x-app-layout>
    <section class="section dashboard section-top-padding">
        <div class="page-title"><h3>Manage Notifications</h3><nav><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li><li class="breadcrumb-item active">Notifications</li></ol></nav></div>
        <div class="main-table-container">
            <div class="row"><div class="col-lg-12 btns-group-container">@can('notifications.create')<button type="button" class="add-btn" id="addNotification">Add Notification</button>@endcan</div></div>
            <div class="table-container mt-3"><div class="table-over-cs"><table id="table" class="table align-middle mb-0 table tble-cstm mt-3" style="width:100%"><thead><tr>
                <th>Sl No</th><th>Title</th><th>Priority</th><th>Recipients</th><th>Status</th><th>Created</th><th>Action</th>
            </tr></thead><tbody></tbody></table></div></div>
        </div>
    </section>
    <div class="modal fade" id="notificationModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="notificationModalTitle">Add Notification</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body" id="notificationModalBody">
            <form id="notificationForm">
                <div class="row">
                    <div class="col-md-8 o-f-inp mb-3"><label for="notificationTitle">Title <span class="text-danger">*</span></label><input id="notificationTitle" name="title" class="form-control" maxlength="255" required></div>
                    <div class="col-md-4 o-f-inp mb-3"><label for="notificationPriority">Priority <span class="text-danger">*</span></label><select id="notificationPriority" name="priority" class="form-select" required><option value="low">Low</option><option value="medium" selected>Medium</option><option value="high">High</option></select></div>
                    <div class="col-12 o-f-inp mb-3"><label for="notificationMessage">Message <span class="text-danger">*</span></label><textarea id="notificationMessage" name="message" class="form-control" rows="4" maxlength="5000" required></textarea></div>
                    <div class="col-md-4 o-f-inp mb-3"><label for="notificationDepots">Depot</label><select id="notificationDepots" name="depot_ids[]" class="form-select" multiple>@foreach($depots as $depot)<option value="{{ $depot->id }}">{{ $depot->name }}</option>@endforeach</select></div>
                    <div class="col-md-4 o-f-inp mb-3"><label for="notificationRoles">Role</label><select id="notificationRoles" name="role_ids[]" class="form-select" multiple>@foreach($roles as $role)<option value="{{ $role->id }}">{{ $role->name }}</option>@endforeach</select></div>
                    <div class="col-md-4 o-f-inp mb-3"><label for="notificationDesignations">Designation</label><select id="notificationDesignations" name="designation_ids[]" class="form-select" multiple>@foreach($designations as $designation)<option value="{{ $designation->id }}">{{ $designation->name }}</option>@endforeach</select></div>
                    <div class="col-12 o-f-inp mb-3"><label for="notificationUsers">Specific Users</label><select id="notificationUsers" name="user_ids[]" class="form-select" multiple></select><small class="text-muted">These users are added to the matching role and designation group.</small></div>
                </div>
                <div class="alert alert-info" id="recipientPreview">Choose a role or specific users, then preview recipients.</div>
                <div id="notificationErrors" class="text-danger mb-2"></div>
                <div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-outline-primary" id="previewRecipients">Preview Recipients</button><button type="submit" class="btn btn-primary">Save Draft</button></div>
            </form>
        </div>
    </div></div></div>
    <div class="modal fade" id="notificationViewModal" tabindex="-1" aria-labelledby="notificationViewTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="notificationViewTitle">View Notification</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body notification-view">
                <div class="notification-view-heading"><div class="d-flex flex-wrap align-items-start justify-content-between gap-2"><div><span class="notification-view-eyebrow">Notification</span><h5 id="viewNotificationTitle" class="mb-0"></h5></div><span id="viewNotificationStatus" class="notification-view-badge"></span></div></div>
                <div class="notification-view-grid">
                    <div class="notification-view-item"><span>Priority</span><strong id="viewNotificationPriority"></strong></div>
                    <div class="notification-view-item"><span>Recipients</span><strong id="viewNotificationRecipients"></strong></div>
                    <div class="notification-view-item notification-view-wide"><span>Message</span><p id="viewNotificationMessage"></p></div>
                    <div class="notification-view-item"><span>Depots</span><strong id="viewNotificationDepots"></strong></div>
                    <div class="notification-view-item"><span>Roles</span><strong id="viewNotificationRoles"></strong></div>
                    <div class="notification-view-item"><span>Designations</span><strong id="viewNotificationDesignations"></strong></div>
                    <div class="notification-view-item"><span>Specific Users</span><strong id="viewNotificationUsers"></strong></div>
                </div>
                <div class="notification-view-section"><h6>Delivery</h6><div class="notification-view-grid notification-view-delivery"><div class="notification-view-item"><span>Pending</span><strong id="viewDeliveryPending"></strong></div><div class="notification-view-item"><span>Sent</span><strong id="viewDeliverySent"></strong></div><div class="notification-view-item"><span>Failed</span><strong id="viewDeliveryFailed"></strong></div></div></div>
                <div class="notification-view-audit"><div><span>Created by</span><strong id="viewNotificationCreator"></strong></div><div><span>Created at</span><strong id="viewNotificationCreatedAt"></strong></div><div><span>Published by</span><strong id="viewNotificationPublisher"></strong></div><div><span>Published at</span><strong id="viewNotificationPublishedAt"></strong></div></div>
            </div>
        </div></div>
    </div>
    @section('styles')
    <style>
        .notification-view { color: #26364a; }
        .notification-view-heading { padding: 18px 20px; margin-bottom: 16px; border-radius: 10px; background: #f3f7fb; border: 1px solid #e2eaf2; }
        .notification-view-heading h5 { margin-top: 5px; font-size: 19px; font-weight: 700; overflow-wrap: anywhere; }
        .notification-view-eyebrow { color: #60758c; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; }
        .notification-view-badge { padding: 6px 11px; border-radius: 20px; background: #e8eef6; color: #405b78; font-size: 12px; font-weight: 700; text-transform: capitalize; }
        .notification-view-badge.is-published { background: #e4f5ea; color: #227346; }
        .notification-view-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .notification-view-item { min-height: 70px; padding: 13px 15px; border: 1px solid #e2eaf2; border-radius: 10px; background: #fff; }
        .notification-view-item span, .notification-view-audit span { display: block; margin-bottom: 6px; color: #66788d; font-size: 12px; font-weight: 600; }
        .notification-view-item strong, .notification-view-audit strong { display: block; font-size: 14px; font-weight: 600; overflow-wrap: anywhere; }
        .notification-view-wide { grid-column: 1 / -1; }
        .notification-view-wide p { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.55; }
        .notification-view-section { margin-top: 18px; }
        .notification-view-section h6 { margin-bottom: 10px; font-weight: 700; }
        .notification-view-delivery { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .notification-view-audit { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; margin-top: 18px; padding: 16px; border-radius: 10px; background: #f8fafc; }
        @media (max-width: 575px) { .notification-view-grid, .notification-view-delivery, .notification-view-audit { grid-template-columns: 1fr; } }
    </style>
    @endsection
    @section('scripts')
    <script>
    $(function () {
        const base = @json(route('notifications.index'));
        const csrf = @json(csrf_token());
        const table = $('#table').DataTable({processing:true, serverSide:true, ajax:base, columns:[
            {data:'DT_RowIndex',orderable:false,searchable:false}, {data:'title'}, {data:'priority'},
            {data:'recipient_count'}, {data:'status'}, {data:'created_at'}, {data:'action',orderable:false,searchable:false}
        ]});
        const modal = $('#notificationModal');
        $('#notificationPriority,#notificationDepots,#notificationRoles,#notificationDesignations').select2({width:'100%',dropdownParent:modal});
        $('#notificationUsers').select2({width:'100%',dropdownParent:modal,ajax:{url:base+'/users',dataType:'json',delay:250,data:p=>({q:p.term}),processResults:r=>({results:r})}});
        $('#addNotification').on('click',()=>{ $('#notificationForm')[0].reset(); $('#notificationUsers').empty(); modal.find('select').trigger('change'); $('#notificationErrors').empty(); $('#recipientPreview').text('Choose a role or specific users, then preview recipients.'); $('#notificationModalTitle').text('Add Notification'); $('#notificationModalBody form').show(); modal.modal('show'); });
        $('#previewRecipients').on('click',()=>{$.post(base+'/preview',$('#notificationForm').serialize()+'&_token='+encodeURIComponent(csrf)).done(r=>$('#recipientPreview').text(r.recipient_count+' recipients selected')).fail(x=>$('#notificationErrors').text(x.responseJSON?.message||'Unable to preview recipients.'));});
        $('#notificationForm').on('submit',function(e){e.preventDefault();const button=$(this).find('[type=submit]').prop('disabled',true).text('Saving...');$('#notificationErrors').empty();$.post(base,$(this).serialize()+'&_token='+encodeURIComponent(csrf)).done(r=>{modal.modal('hide');table.ajax.reload();showToast('success',r.message);}).fail(x=>$('#notificationErrors').text(x.responseJSON?.message||'Unable to save notification.')).always(()=>button.prop('disabled',false).text('Save Draft'));});
        $(document).on('click','.publish-batch',async function(){
            const button=$(this);
            const result=await Swal.fire({
                title:'Publish notification?',
                text:'This notification will be sent to its selected recipients.',
                icon:'warning',
                showCancelButton:true,
                confirmButtonText:'Yes, publish',
                cancelButtonText:'Cancel',
                confirmButtonColor:'#0d6efd',
                cancelButtonColor:'#6c757d'
            });
            if(!result.isConfirmed)return;
            button.prop('disabled',true);
            $.post(base+'/'+button.data('id')+'/publish',{_token:csrf})
                .done(r=>{table.ajax.reload();showToast('success',r.message);})
                .fail(x=>showToast('error',x.responseJSON?.message||'Unable to publish.'))
                .always(()=>button.prop('disabled',false));
        });
        $(document).on('click','.retry-batch',function(){$.post(base+'/'+$(this).data('id')+'/retry',{_token:csrf}).done(r=>showToast('success',r.message)).fail(x=>showToast('error',x.responseJSON?.message||'Unable to retry.'));});
        $(document).on('click','.view-batch',function(){
            $.get(base+'/'+$(this).data('id')).done(r=>{
                const d=r.data, labels=r.targeting_labels||{}, delivery=r.delivery||{};
                const display=list=>Array.isArray(list)&&list.length?list.join(', '):'—';
                $('#viewNotificationTitle').text(d.title);
                $('#viewNotificationStatus').text(d.status).toggleClass('is-published',d.status==='published');
                $('#viewNotificationPriority').text(d.priority?d.priority.charAt(0).toUpperCase()+d.priority.slice(1):'—');
                $('#viewNotificationRecipients').text(d.recipient_count);
                $('#viewNotificationMessage').text(d.message);
                $('#viewNotificationDepots').text(display(labels.depots));
                $('#viewNotificationRoles').text(display(labels.roles));
                $('#viewNotificationDesignations').text(display(labels.designations));
                $('#viewNotificationUsers').text(display(labels.users));
                $('#viewDeliveryPending').text(delivery.pending||0);
                $('#viewDeliverySent').text(delivery.sent||0);
                $('#viewDeliveryFailed').text(delivery.failed||0);
                $('#viewNotificationCreator').text(r.created_by_name||'—');
                $('#viewNotificationCreatedAt').text(r.created_at_display||'—');
                $('#viewNotificationPublisher').text(r.published_by_name||'—');
                $('#viewNotificationPublishedAt').text(r.published_at_display||'—');
                $('#notificationViewModal').modal('show');
            }).fail(()=>showToast('error','Unable to load notification.'));
        });
    });
    </script>
    @endsection
</x-app-layout>
