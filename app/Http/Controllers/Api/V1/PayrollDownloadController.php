<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\SalaryReportExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\GeneratePaySlipController;
use App\Http\Controllers\SalaryReportController;
use App\Models\Attendance;
use App\Models\SalaryProcessing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use ZipArchive;

class PayrollDownloadController extends Controller
{
    public function salaryReport(Request $request, SalaryReportController $reports)
    {
        $depotId = $this->staffDepotId($request);
        $filters = $this->period($request, true);
        $report = $reports->reportData($filters + ['depot_id' => $depotId]);
        abort_unless($report['processing'] && $report['items']->isNotEmpty(), 404,
            'No approved salary processing found for the selected filters.');

        return Excel::download(new SalaryReportExport($report), $reports->fileName($report, 'xlsx'));
    }

    public function users(Request $request): JsonResponse
    {
        $depotId = $this->staffDepotId($request);
        $filters = $this->period($request);
        $processing = $this->processing($depotId, $filters);
        $users = $processing?->items()->with('user:id,code,name')->get()
            ->filter(fn ($item) => $item->user)
            ->map(fn ($item) => [
                'id' => $item->user->id,
                'code' => $item->user->code,
                'name' => $item->user->name,
                'text' => trim(($item->user->code ? $item->user->code.' - ' : '').$item->user->name),
            ])->sortBy('name')->values()->all() ?? [];

        return response()->json(['success' => true, 'data' => $users]);
    }

    public function pdf(Request $request, GeneratePaySlipController $slips)
    {
        $depotId = $this->staffDepotId($request);
        $filters = $this->period($request);
        $validated = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $processing = $this->processing($depotId, $filters);
        abort_unless($processing, 404, 'No approved salary processing found for the selected period.');
        $item = $processing->items()->with($this->slipRelations())
            ->where('user_id', $validated['user_id'])->firstOrFail();
        $processing->load(['depot', 'approver']);

        return response($slips->buildPdf($processing, $item), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$slips->fileName($processing, $item).'"',
        ]);
    }

    public function zip(Request $request, GeneratePaySlipController $slips)
    {
        $depotId = $this->staffDepotId($request);
        $filters = $this->period($request);
        $processing = $this->processing($depotId, $filters);
        abort_unless($processing, 404, 'No approved salary processing found for the selected period.');
        $processing->load(['depot', 'approver']);
        $items = $processing->items()->with($this->slipRelations())->orderBy('user_id')->get()
            ->filter(fn ($item) => $item->user);
        abort_if($items->isEmpty(), 404, 'No employee payslips are available for the selected payroll.');

        $path = tempnam(storage_path('app'), 'payslips-');
        abort_if($path === false, 500, 'Unable to create payslip archive.');
        $archive = new ZipArchive;
        $opened = false;
        try {
            if ($archive->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Unable to open payslip archive.');
            }
            $opened = true;
            foreach ($items as $item) {
                // Each payslip is rendered synchronously; allow a full render window per employee.
                set_time_limit(120);
                $name = pathinfo($slips->fileName($processing, $item), PATHINFO_FILENAME)
                    .'-employee-'.$item->user_id.'.pdf';
                if (! $archive->addFromString($name, $slips->buildPdf($processing, $item))) {
                    throw new \RuntimeException('Unable to add payslip to archive.');
                }
            }
            $closed = $archive->close();
            $opened = false;
            if (! $closed) {
                throw new \RuntimeException('Unable to finalize payslip archive.');
            }

            return response()->download($path, sprintf('payslips-depot-%d-%d-%02d.zip',
                $depotId, $filters['year'], $filters['month']), ['Content-Type' => 'application/zip'])
                ->deleteFileAfterSend(true);
        } catch (\Throwable $exception) {
            if ($opened) $archive->close();
            if (is_file($path)) unlink($path);
            report($exception);
            abort(500, 'Unable to generate payslip ZIP. Please try again.');
        }
    }

    private function staffDepotId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user->hasRole('Staff') && $user->currentAccessToken()?->can('type:staff')
            && $user->is_active && $user->staff_api_enabled, 403);
        $depotId = $user->staffProfile?->depot_id;
        abort_unless($depotId, 403, 'Staff account has no depot.');

        return (int) $depotId;
    }

    private function period(Request $request, bool $withRole = false): array
    {
        $rules = [
            'year' => ['required', 'integer', 'between:2000,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
        ];
        if ($withRole) {
            $rules['role'] = ['nullable', Rule::in(['all', ...array_keys(Attendance::ROLES)])];
            $rules['role_id'] = ['prohibited'];
        }
        $validated = $request->validate($rules);

        return ['year' => (int) $validated['year'], 'month' => (int) $validated['month']]
            + ($withRole ? ['role_id' => isset($validated['role']) && $validated['role'] !== 'all'
                ? Role::query()->where('name', $validated['role'])->where('guard_name', 'web')->firstOrFail()->id
                : 'all'] : []);
    }

    private function processing(int $depotId, array $filters): ?SalaryProcessing
    {
        return SalaryProcessing::query()->where('depot_id', $depotId)
            ->where('year', $filters['year'])->where('month', $filters['month'])
            ->whereRaw('LOWER(status) = ?', ['approved'])->first();
    }

    private function slipRelations(): array
    {
        return ['user.roles', 'user.driverProfile', 'user.housekeepingProfile',
            'user.staffProfile', 'user.controllerProfile', 'user.supervisorProfile'];
    }
}
