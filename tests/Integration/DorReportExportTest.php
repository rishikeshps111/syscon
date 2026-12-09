<?php

namespace Tests\Integration;

use App\Exports\DorReportExport;
use App\Http\Controllers\DorReportController;
use App\Models\TripSheetEntryDor;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class DorReportExportTest extends TestCase
{
    public function test_selected_columns_keep_preview_values_and_trip_report_workbook_format(): void
    {
        $columns = ['sl_no' => 'SL No', 'sheet_date' => 'Date', 'route_km_loss' => 'Route Km Loss'];
        $dor = new TripSheetEntryDor();
        $query = \Mockery::mock();
        $query->shouldReceive('get')->once()->andReturn(collect([$dor]));
        $controller = \Mockery::mock(DorReportController::class)->makePartial();
        $controller->shouldReceive('rowData')->once()->with($dor, 0, $columns)
            ->andReturn(['sl_no' => 1, 'sheet_date' => '08-09-2026', 'route_km_loss' => '12']);
        $this->app->instance(DorReportController::class, $controller);

        $path = tempnam(sys_get_temp_dir(), 'dor-report-');
        try {
            file_put_contents($path, Excel::raw(new DorReportExport($query, $columns), \Maatwebsite\Excel\Excel::XLSX));
            $book = IOFactory::load($path);
            try {
                $sheet = $book->getActiveSheet();
                $this->assertSame(['SL No', 'Date', 'Route Km Loss'], [$sheet->getCell('A1')->getValue(), $sheet->getCell('B1')->getValue(), $sheet->getCell('C1')->getValue()]);
                $this->assertSame('08-09-2026', $sheet->getCell('B2')->getValue());
                $this->assertSame('12', (string) $sheet->getCell('C2')->getValue());
                $this->assertSame('A1:C2', $sheet->getAutoFilter()->getRange());
                $this->assertSame('D2', $sheet->getFreezePane());
                $this->assertSame('FFE46C0A', $sheet->getStyle('C1')->getFill()->getStartColor()->getARGB());
            } finally {
                $book->disconnectWorksheets();
            }
        } finally {
            unlink($path);
        }
    }
}
