<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AttendanceConsolidateImport;
use App\Services\AttendanceConsolidateWorkbook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceConsolidateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeStaffToken($request);

        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'between:1900,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'depot_id' => ['nullable', 'integer', 'exists:depots,id'],
            'search_text' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = AttendanceConsolidateImport::query();
        foreach (['year', 'month', 'depot_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (filled($filters['search_text'] ?? null)) {
            $search = trim($filters['search_text']);
            $query->where(fn (Builder $imports) => $imports
                ->where('depot_name', 'like', "%{$search}%")
                ->orWhere('original_filename', 'like', "%{$search}%")
                ->orWhere('imported_by_name', 'like', "%{$search}%"));
        }

        $page = $query->orderByDesc('imported_at')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 10);
        $page->through(fn (AttendanceConsolidateImport $import) => [
            'id' => $import->id,
            'year' => $import->year,
            'month' => $import->month,
            'month_name' => date('F', mktime(0, 0, 0, $import->month, 1, 2026)),
            'depot_id' => $import->depot_id,
            'depot_name' => $import->depot_name,
            'employee_count' => $import->employee_count,
            'original_filename' => $import->original_filename,
            'imported_by_name' => $import->imported_by_name,
            'imported_at' => $import->imported_at?->format('j M Y h:i A'),
        ]);

        return response()->json(['success' => true, 'data' => $page]);
    }

    public function download(Request $request, AttendanceConsolidateImport $import, AttendanceConsolidateWorkbook $workbook)
    {
        $this->authorizeStaffToken($request);
        $import = AttendanceConsolidateImport::query()->findOrFail($import->id);
        $month = date('F', mktime(0, 0, 0, $import->month, 1, 2026));

        return $workbook->download($import->rows()->orderBy('source_row')->cursor(),
            $import->depot_name.' ATTENDANCE - '.$month.' '.$import->year,
            'attendance-consolidate-'.$import->id.'.xlsx');
    }

    private function authorizeStaffToken(Request $request): void
    {
        abort_unless($request->user()->hasRole('Staff')
            && $request->user()->currentAccessToken()?->can('type:staff')
            && $request->user()->is_active
            && $request->user()->staff_api_enabled, 403);
    }
}
