<?php

namespace App\Http\Controllers;

use App\Models\IssueCategory;
use App\Models\IssueSubcategory;
use App\Exports\IssueMasterExport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\Facades\DataTables;

class IssueMasterController extends Controller
{
    private function model(string $type): string
    {
        abort_unless(in_array($type, ['categories', 'subcategories'], true), 404);

        return $type === 'categories' ? IssueCategory::class : IssueSubcategory::class;
    }

    private function authorizeAction(Request $request, string $type, string $action): void
    {
        $key = $type === 'categories' ? 'issue-categories' : 'issue-subcategories';
        abort_unless($request->user()?->can($key.'.'.$action), 403);
    }

    public function index(Request $request, string $type)
    {
        $model = $this->model($type);
        $this->authorizeAction($request, $type, 'view');
        if ($request->ajax()) {
            $query = $model::query()->when($type === 'subcategories', fn ($q) => $q->with('category'));
            if ($request->filled('status') && in_array((string) $request->input('status'), ['0', '1'], true)) {
                $query->where('is_active', $request->input('status'));
            }

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('checkbox', fn ($row) => '<input type="checkbox" class="row-check" value="'.$row->id.'">')
                ->addColumn('category_name', fn ($row) => $type === 'subcategories' ? ($row->category?->name ?? '-') : '')
                ->addColumn('status', fn ($row) => $row->is_active ? '<span class="status-green">Active</span>' : '<span class="status-red">Inactive</span>')
                ->addColumn('action', fn ($row) => view('issue-master.action', ['row' => $row, 'type' => $type])->render())
                ->rawColumns(['checkbox', 'status', 'action'])->make(true);
        }

        return view('issue-master.index', compact('type'));
    }

    public function create(Request $request, string $type)
    {
        $model = $this->model($type);
        $id = $request->integer('id');
        $this->authorizeAction($request, $type, $id ? 'edit' : 'create');
        $record = $id ? $model::findOrFail($id) : null;
        $generatedCode = $record?->code ?? generate_code($this->prefixModule($type), ((int) $model::max('id')) + 1, 3, $this->fallback($type));
        $categories = $type === 'subcategories' ? IssueCategory::orderBy('name')->get() : collect();

        return response()->json(['html' => view('issue-master.form', compact('type', 'record', 'generatedCode', 'categories'))->render(),
            'title' => ($record ? 'Update ' : 'Add ').($type === 'categories' ? 'Issue Category' : 'Issue Subcategory')]);
    }

    public function store(Request $request, string $type)
    {
        $model = $this->model($type);
        $this->authorizeAction($request, $type, 'create');
        $record = $model::create($this->validated($request, $type));
        $record->update(['code' => generate_code($this->prefixModule($type), $record->id, 3, $this->fallback($type))]);

        return response()->json(['success' => true, 'message' => 'Record created successfully.'], 201);
    }

    public function update(Request $request, string $type, int $record)
    {
        $model = $this->model($type);
        $this->authorizeAction($request, $type, 'edit');
        $item = $model::findOrFail($record);
        $item->update($this->validated($request, $type, $item->id));

        return response()->json(['success' => true, 'message' => 'Record updated successfully.']);
    }

    public function destroy(Request $request, string $type, int $record)
    {
        $model = $this->model($type);
        $this->authorizeAction($request, $type, 'delete');
        $item = $model::findOrFail($record);
        abort_if($type === 'categories' && $item->subcategories()->exists(), 422, 'Deactivate categories with subcategories.');
        $item->delete();

        return response()->json(['success' => true, 'message' => 'Record deleted successfully.']);
    }

    public function status(Request $request, string $type)
    {
        $model = $this->model($type);
        $this->authorizeAction($request, $type, 'status');
        $data = $request->validate(['id' => ['required', 'integer'], 'status' => ['required', 'boolean']]);
        $model::findOrFail($data['id'])->update(['is_active' => $data['status']]);

        return response()->json(['success' => true, 'message' => 'Status updated successfully.']);
    }

    public function export(Request $request, string $type)
    {
        $model = $this->model($type);
        $this->authorizeAction($request, $type, 'export');
        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer', 'distinct']]);
        $query = $model::query()->whereKey($data['ids'])->when($type === 'subcategories', fn ($q) => $q->with('category'));

        return Excel::download(new IssueMasterExport($query, $type), 'issue-'.$type.'.xlsx');
    }

    private function validated(Request $request, string $type, ?int $ignore = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255', $type === 'categories'
                ? Rule::unique('issue_categories', 'name')->ignore($ignore)
                : Rule::unique('issue_subcategories', 'name')->where('issue_category_id', $request->input('issue_category_id'))->ignore($ignore)],
            'is_active' => ['required', 'boolean'],
        ];
        if ($type === 'subcategories') {
            $rules['issue_category_id'] = ['required', 'integer', Rule::exists('issue_categories', 'id')];
        }

        return $request->validate($rules);
    }

    public static function prefixModule(string $type): string
    {
        return $type === 'categories' ? 'Issue Category Module' : 'Issue Subcategory Module';
    }

    public static function fallback(string $type): string
    {
        return $type === 'categories' ? 'ISC' : 'ISS';
    }
}
