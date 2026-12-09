<?php

namespace App\Exports;

use App\Http\Controllers\DorReportController;
use App\Models\TripSheetEntryDor;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class DorReportExport implements FromCollection, WithHeadings, WithColumnFormatting, WithEvents
{
    public function __construct(private $query, private array $columns)
    {
    }

    public function collection(): Collection
    {
        $controller = app(DorReportController::class);

        return $this->query->get()
            ->values()
            ->map(fn (TripSheetEntryDor $dor, int $index) => array_values($controller->rowData($dor, $index, $this->columns)));
    }

    public function headings(): array
    {
        return array_values($this->columns);
    }

    public function columnFormats(): array
    {
        $formats = [];
        foreach (range(1, count($this->columns)) as $index) {
            $formats[Coordinate::stringFromColumnIndex($index)] = NumberFormat::FORMAT_TEXT;
        }

        return $formats;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = Coordinate::stringFromColumnIndex(count($this->columns));
                $lastRow = max(1, $sheet->getHighestDataRow());
                $range = "A1:{$lastColumn}{$lastRow}";

                $sheet->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
                $sheet->freezePane(Coordinate::stringFromColumnIndex(min(8, count($this->columns) + 1)).'2');
                $sheet->setAutoFilter($range);
                $sheet->getRowDimension(1)->setRowHeight(43.5);
                $sheet->getStyle($range)->getAlignment()
                    ->setVertical(Alignment::VERTICAL_CENTER)
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setWrapText(true);
                $sheet->getStyle($range)->getBorders()->getAllBorders()
                    ->setBorderStyle(Border::BORDER_THIN)
                    ->getColor()->setARGB('FF000000');
                $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setName('Calibri')->setBold(true);
                $sheet->getStyle("A1:{$lastColumn}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFFFF66');

                foreach (array_keys($this->columns) as $index => $key) {
                    if (in_array($key, ['route_completion_time', 'schedule_km', 'route_km_loss', 'actual_route_km', 'schedule_trip', 'actual_trip', 'miss_trip', 'difference', 'dor_kwh_per_km_odo', 'dcr_kwh_per_km_odo'], true)) {
                        $column = Coordinate::stringFromColumnIndex($index + 1);
                        $sheet->getStyle("{$column}1")->getFill()->getStartColor()->setARGB('FFE46C0A');
                        $sheet->getStyle("{$column}1")->getFont()->getColor()->setARGB('FFFFFFFF');
                    }
                }

                for ($row = 2; $row <= $lastRow; $row++) {
                    $sheet->getRowDimension($row)->setRowHeight(15);
                }
                $sheet->setSelectedCell('A1');
            },
        ];
    }
}
