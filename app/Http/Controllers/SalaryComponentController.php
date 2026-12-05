<?php

namespace App\Http\Controllers;

use App\Exports\SalaryComponentExport;
use App\Http\Requests\StoreSalaryComponentRequest;
use App\Http\Requests\UpdateSalaryComponentRequest;
use App\Models\SalaryComponent;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Yajra\DataTables\Facades\DataTables;

class SalaryComponentController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            'auth',
            new Middleware(PermissionMiddleware::using('salary-components.view'), ['index', 'show', 'export']),
            new Middleware(PermissionMiddleware::using('salary-components.create'), ['create', 'store']),
            new Middleware(PermissionMiddleware::using('salary-components.edit'), ['edit', 'update']),
            new Middleware(PermissionMiddleware::using('salary-components.delete'), ['destroy']),
        ];
    }

    public function index()
    {
        if (request()->ajax()) {
            $query = SalaryComponent::query()
                ->select(['id', 'code', 'component_name', 'type', 'created_at'])
                ->latest();

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('checkbox', fn ($row) => '<input type="checkbox" class="row-check" value="' . $row->id . '">')
                ->addColumn('type_label', fn ($row) => ucfirst($row->type))
                ->addColumn('action', fn ($row) => view('salary-component.partials.action', compact('row'))->render())
                ->rawColumns(['checkbox', 'action'])
                ->make(true);
        }

        return view('salary-component.index');
    }

    public function create()
    {
        return view('salary-component.form', [
            'generatedCode' => generate_code(SalaryComponent::PREFIX_MODULE, ((int) SalaryComponent::max('id')) + 1, 3, 'SC'),
        ]);
    }

    public function store(StoreSalaryComponentRequest $request)
    {
        DB::transaction(function () use ($request) {
            $component = SalaryComponent::create($this->componentData($request->validated(), true));
            $component->code = generate_code(SalaryComponent::PREFIX_MODULE, $component->id, 3, 'SC');
            $component->save();
        });

        return redirect()
            ->route('salary-components.index')
            ->with('success', 'Salary component created successfully.');
    }

    public function show(SalaryComponent $salaryComponent) {}

    public function edit(SalaryComponent $salaryComponent)
    {
        return view('salary-component.form', [
            'record' => $salaryComponent,
        ]);
    }

    public function update(UpdateSalaryComponentRequest $request, SalaryComponent $salaryComponent)
    {
        DB::transaction(function () use ($request, $salaryComponent) {
            $salaryComponent->update($this->componentData($request->validated()));
        });

        return redirect()
            ->route('salary-components.index')
            ->with('success', 'Salary component updated successfully.');
    }

    public function destroy(SalaryComponent $salaryComponent)
    {
        $salaryComponent->delete();

        return response()->json([
            'success' => true,
            'message' => 'Salary component deleted successfully.',
        ]);
    }

    public function export(Request $request)
    {
        $ids = $request->input('ids', []);
        $query = SalaryComponent::query()
            ->select([
                'id',
                'code',
                'component_name',
                'type',
                'is_applicable',
                'calculation_type',
                'default_value',
                'is_editable_in_payroll',
                'is_mandatory',
                'created_at',
            ]);

        if (! empty($ids)) {
            $query->whereIn('id', $ids);
        }

        return Excel::download(new SalaryComponentExport($query), 'salary-components.xlsx');
    }

    private function componentData(array $data, bool $withDefaults = false): array
    {
        $componentData = $data;

        if (! $withDefaults) {
            return $componentData;
        }

        return $componentData + [
            'is_applicable' => true,
            'calculation_type' => 'fixed',
            'default_value' => 0,
            'is_editable_in_payroll' => true,
            'is_mandatory' => false,
        ];
    }

}
