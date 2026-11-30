<?php

namespace App\Http\Controllers;

use App\Exports\EmployeeIncidentExport;
use App\Models\EmployeeIncident;
use App\Models\IssueCategory;
use App\Models\IssueSubcategory;
use App\Models\TripSheetEntry;
use App\Models\User;
use App\Services\EmployeeIncidentInput;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\Facades\DataTables;

class EmployeeIncidentController extends Controller
{
    private function employee(Request $request, User $employee, string $action): void
    {
        $role = collect(['Driver', 'Staff', 'Housekeeping', 'Controller', 'Supervisor'])
            ->first(fn ($name) => $employee->hasRole($name));
        abort_unless($role, 404);
        abort_unless($request->user()?->can('employee-incidents.'.$action)
            && $request->user()?->can(strtolower($role).'-management.view'), 403);
    }

    private function owned(User $employee, EmployeeIncident $incident): void
    {
        abort_unless($incident->user_id === $employee->id, 404);
    }

    public function index(Request $request, User $employee)
    {
        $this->employee($request, $employee, 'view');
        if ($request->ajax()) {
            $query = EmployeeIncident::where('user_id', $employee->id)->with(['creator', 'tripEntry'])
                ->when($request->filled('issue_category_id'), fn ($q) => $request->input('issue_category_id') === 'other'
                    ? $q->where('issue_label', 'Other')
                    : $q->where('issue_category_id', $request->input('issue_category_id')))
                ->when($request->filled('trip_related'), fn ($q) => $q->where('is_trip_related', $request->input('trip_related')))
                ->orderByDesc('incident_date')->orderByDesc('id');

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('checkbox', fn ($row) => '<input type="checkbox" class="row-check" value="'.$row->id.'">')
                ->editColumn('incident_date', fn ($row) => $row->incident_date?->format('d M Y'))
                ->editColumn('priority', fn ($row) => ucfirst($row->priority))
                ->addColumn('issue', fn ($row) => $row->custom_issue ?: $row->issue_label)
                ->addColumn('sub_issue', fn ($row) => $row->sub_issue_label ?: '-')
                ->addColumn('trip_code', fn ($row) => $row->tripEntry?->code ?: '-')
                ->addColumn('creator_name', fn ($row) => $row->creator?->name ?: '-')
                ->addColumn('action', fn ($row) => view('employee-incidents.action', ['employee' => $employee, 'incident' => $row])->render())
                ->rawColumns(['checkbox', 'action'])->make(true);
        }
        $categories = IssueCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return view('employee-incidents.index', compact('employee', 'categories'));
    }

    public function create(Request $request, User $employee)
    {
        $this->employee($request, $employee, 'create');

        return response()->json(['html' => $this->form($employee), 'title' => 'Add Remark / Incident']);
    }

    public function edit(Request $request, User $employee, EmployeeIncident $incident)
    {
        $this->employee($request, $employee, 'edit');
        $this->owned($employee, $incident);

        return response()->json(['html' => $this->form($employee, $incident), 'title' => 'Edit Remark / Incident']);
    }

    public function show(Request $request, User $employee, EmployeeIncident $incident)
    {
        $this->employee($request, $employee, 'view');
        $this->owned($employee, $incident);
        $incident->load(['tripEntry', 'creator', 'updater']);

        return response()->json(['html' => view('employee-incidents.view', compact('incident'))->render(),
            'title' => 'View Remark / Incident']);
    }

    public function export(Request $request, User $employee)
    {
        $this->employee($request, $employee, 'export');
        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer', 'distinct']]);
        $query = EmployeeIncident::where('user_id', $employee->id)->whereKey($data['ids'])
            ->with(['tripEntry', 'creator'])->orderByDesc('incident_date')->orderByDesc('id');

        return Excel::download(new EmployeeIncidentExport($query), 'employee-incidents.xlsx');
    }

    private function form(User $employee, ?EmployeeIncident $incident = null)
    {
        $categories = IssueCategory::orderBy('name')->get();
        $selectedSubcategory = $incident?->issueSubcategory;
        $selectedTrip = $incident?->tripEntry;
        $canLinkTrip = $employee->hasRole('Driver') || auth()->user()?->can('trips.view');

        return view('employee-incidents.form', compact('employee', 'incident', 'categories', 'selectedSubcategory', 'selectedTrip', 'canLinkTrip'))->render();
    }

    public function store(Request $request, User $employee)
    {
        $this->employee($request, $employee, 'create');
        EmployeeIncident::create(app(EmployeeIncidentInput::class)->validate($request, $request->boolean('is_trip_related')
            ? $this->tripQuery($request, $employee) : TripSheetEntry::whereRaw('1 = 0')) + [
            'user_id' => $employee->id, 'created_by' => $request->user()->id,
        ]);

        return response()->json(['success' => true, 'message' => 'Incident added successfully.'], 201);
    }

    public function update(Request $request, User $employee, EmployeeIncident $incident)
    {
        $this->employee($request, $employee, 'edit');
        $this->owned($employee, $incident);
        $incident->update(app(EmployeeIncidentInput::class)->validate($request, $request->boolean('is_trip_related')
            ? $this->tripQuery($request, $employee) : TripSheetEntry::whereRaw('1 = 0'), $incident) + ['updated_by' => $request->user()->id]);

        return response()->json(['success' => true, 'message' => 'Incident updated successfully.']);
    }

    public function destroy(Request $request, User $employee, EmployeeIncident $incident)
    {
        $this->employee($request, $employee, 'delete');
        $this->owned($employee, $incident);
        $incident->update(['deleted_by' => $request->user()->id]);
        $incident->delete();

        return response()->json(['success' => true, 'message' => 'Incident deleted successfully.']);
    }

    public function tripSearch(Request $request, User $employee)
    {
        $this->employee($request, $employee, $request->user()->can('employee-incidents.create') ? 'create' : 'edit');
        $search = trim((string) $request->input('q', ''));
        $query = $this->tripQuery($request, $employee)->whereNotNull('code');
        if ($search !== '') {
            $query->where('code', 'like', '%'.$search.'%');
        }

        return response()->json($query->orderByDesc('id')->limit(20)->get(['id', 'code'])
            ->map(fn ($entry) => ['id' => $entry->id, 'text' => $entry->code]));
    }

    public function subcategories(Request $request, User $employee)
    {
        $this->employee($request, $employee, $request->user()->can('employee-incidents.create') ? 'create' : 'edit');
        $data = $request->validate(['issue_category_id' => ['required', 'integer', 'exists:issue_categories,id']]);

        return response()->json(IssueSubcategory::where('issue_category_id', $data['issue_category_id'])
            ->where('is_active', true)->orderBy('name')->get(['id', 'name']));
    }

    private function tripQuery(Request $request, User $employee)
    {
        if ($employee->hasRole('Driver')) {
            return TripSheetEntry::where('driver_profile_id', $employee->driverProfile?->id ?? 0);
        }
        abort_unless($request->user()?->can('trips.view'), 403);

        return TripSheetEntry::query();
    }

}
