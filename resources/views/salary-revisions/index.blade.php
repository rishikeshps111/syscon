@section('title', 'Salary Revisions')
<x-app-layout>
<section class="section dashboard section-top-padding">
    <div class="page-title"><h3>Manage Salary Revisions</h3><nav><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li><li class="breadcrumb-item active">Salary Revisions</li></ol></nav></div>
    <div class="main-table-container"><div class="row"><div class="col-12 btns-group-container">@can('salary-revisions.create')<button class="add-btn" id="addRevision">Add Salary Revision</button>@endcan</div></div>
        <div class="table-container mt-3"><div class="table-over-cs"><table id="table" class="table align-middle mb-0 table tble-cstm mt-3" style="width:100%"><thead><tr><th>Sl No</th><th>Type</th><th>Effective Month</th><th>Percentage</th><th>People</th><th>Status</th><th>Action</th></tr></thead><tbody></tbody></table></div></div>
    </div>
</section>
<div class="modal fade" id="revisionModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="revisionModalTitle">Add Salary Revision</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body" id="revisionModalBody">
    <form id="revisionForm"><div class="row">
        <div class="col-md-6 o-f-inp mb-3"><label for="revisionType">Type *</label><select id="revisionType" name="type" class="form-select"><option value="individual">Individual Driver or Staff</option><option value="depot_staff">Depot Staff Team</option></select></div>
        <div class="col-md-6 o-f-inp mb-3"><label for="effectiveMonth">Effective Month *</label><input id="effectiveMonth" type="date" name="effective_month" class="form-control" required value="{{ now()->startOfMonth()->format('Y-m-d') }}"><small class="text-muted">Choose the first day of a month.</small></div>
        <div class="col-md-6 o-f-inp mb-3 team-field d-none"><label for="revisionDepot">Depot *</label><select id="revisionDepot" name="depot_id" class="form-select"><option value="">Select depot</option>@foreach($depots as $depot)<option value="{{ $depot->id }}">{{ $depot->name }}</option>@endforeach</select></div>
        <div class="col-md-6 o-f-inp mb-3 team-field d-none"><label for="revisionPercentage">Increase Basic by % *</label><input id="revisionPercentage" name="percentage" type="number" min="0.001" max="1000" step="0.001" class="form-control"></div>
        <div class="col-md-6 o-f-inp mb-3 individual-field"><label for="revisionAmount">New Basic Amount *</label><input id="revisionAmount" name="new_basic_amount" type="number" min="0.01" step="0.01" class="form-control"></div>
        <div class="col-12 o-f-inp mb-3"><label for="revisionUsers">People *</label><select id="revisionUsers" name="user_ids[]" multiple class="form-select" required></select><small class="text-muted">Search by name or code. Team selection is limited to Staff in the chosen depot.</small></div>
    </div><div id="revisionErrors" class="text-danger mb-2"></div><div class="d-flex justify-content-end"><button type="submit" class="btn btn-primary">Save Draft</button></div></form>
</div></div></div></div>
@section('scripts')
<script>
$(function(){
 const base=@json(route('salary-revisions.index')),csrf=@json(csrf_token()),modal=$('#revisionModal');
 const table=$('#table').DataTable({processing:true,serverSide:true,ajax:base,columns:[{data:'DT_RowIndex',orderable:false,searchable:false},{data:'type'},{data:'effective_month'},{data:'percentage'},{data:'items_count'},{data:'status'},{data:'action',orderable:false,searchable:false}]});
 $('#revisionType,#revisionDepot').select2({width:'100%',dropdownParent:modal});
 $('#revisionUsers').select2({width:'100%',dropdownParent:modal,ajax:{url:base+'/users',dataType:'json',delay:250,data:p=>({q:p.term,type:$('#revisionType').val(),depot_id:$('#revisionDepot').val()}),processResults:r=>({results:r})}});
 $('#revisionType').on('change',function(){const team=this.value==='depot_staff';$('.team-field').toggleClass('d-none',!team);$('.individual-field').toggleClass('d-none',team);$('#revisionUsers').empty().trigger('change');});
 $('#revisionDepot').on('change',()=>$('#revisionUsers').empty().trigger('change'));
 $('#addRevision').on('click',()=>{modal.modal('show');});
 $('#revisionForm').on('submit',function(e){e.preventDefault();$('#revisionErrors').empty();const button=$(this).find('[type=submit]').prop('disabled',true).text('Saving...');$.post(base,$(this).serialize()+'&_token='+encodeURIComponent(csrf)).done(r=>{modal.modal('hide');table.ajax.reload();showToast('success',r.message);}).fail(x=>$('#revisionErrors').text(x.responseJSON?.message||'Unable to save revision.')).always(()=>button.prop('disabled',false).text('Save Draft'));});
 $(document).on('click','.publish-revision',function(){if(!confirm('Publish this salary revision and notify the selected people?'))return;$.post(base+'/'+$(this).data('id')+'/publish',{_token:csrf}).done(r=>{table.ajax.reload();showToast('success',r.message);}).fail(x=>showToast('error',x.responseJSON?.message||'Unable to publish revision.'));});
 $(document).on('click','.view-revision',function(){$.get(base+'/'+$(this).data('id')).done(r=>{const d=r.data;$('#revisionModalTitle').text('View Salary Revision');$('#revisionModalBody').empty().append($('<div class="p-2">').append($('<h5>').text(d.type+' — '+d.status),$('<p>').text('Effective month: '+d.effective_month+' | Percentage: '+(d.percentage||'-')),$('<table class="table table-sm">').append('<thead><tr><th>Person</th><th>Old Basic</th><th>New Basic</th></tr></thead>').append($('<tbody>').append(r.items.map(i=>$('<tr>').append($('<td>').text(i.user_name),$('<td>').text(i.old_amount),$('<td>').text(i.new_amount))))));modal.modal('show');});});
 modal.on('hidden.bs.modal',()=>location.reload());
});
</script>
@endsection
</x-app-layout>
