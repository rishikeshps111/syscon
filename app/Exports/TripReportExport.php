<?php

namespace App\Exports;

use App\Http\Controllers\TripController;
use App\Models\TripSheetEntry;
use App\Support\DorReportValues;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class TripReportExport extends DefaultValueBinder implements FromCollection, WithColumnFormatting, WithCustomValueBinder, WithEvents, WithHeadings, WithTitle
{
    private const COLUMNS = [
        'serial' => 'S No.', 'depot_name' => 'Depot Name', 'sheet_date' => "Date\n(dd-mm-yyyy)",
        'bus_no' => 'Bus No. (With full registration)', 'route' => 'Route', 'duty' => 'Duty',
        'shift' => 'Shift', 'driver_id' => 'Driver ID',
        'schedule_start_time' => "Schedule Start Time\n(hh:mm)",
        'schedule_end_time' => "Schedule End Time\n(hh:mm)",
        'actual_start_time' => "Actual Start Time\n(hh:mm)",
        'actual_end_time' => "Actual End Time\n(hh:mm)",
        'start_punc' => 'Start Punc.', 'route_completion_time' => "Route Completion Time\n(hh:mm)",
        'schedule_km' => 'Schedule Km', 'route_km_loss' => 'Route Km Loss',
        'actual_route_km' => 'Act. Route Km ', 'schedule_trip' => 'Schedule Trip',
        'actual_trip' => 'Actual Trip', 'miss_trip' => 'Miss Trip',
        'odometer_start_reading' => 'Odometer Start Reading (A)',
        'odometer_end_reading' => 'Odometer End Reading (B)',
        'odometer_diff_km' => "Odometer  Diff. Km\n(B-A)", 'difference' => 'Diffrence',
        'account_responsible' => 'Account Responsible',
        'reason_for_kilometer_loss' => 'Reason For Kilometer Loss',
        'after_sales_reason' => 'After Sales Reason', 'penalty_infraction' => 'Penalty Infraction',
        'remarks' => 'Remarks', 'route_start_soc_percent' => "Route Start SOC %\n(C)",
        'route_end_soc_percent' => "Route End SOC %\n(D)",
        'soc_consumption_on_route_percent' => "SOC Consumption On Route %\n(C-D)",
        'soc_per_km' => "SOC \nPer KM", 'run_kilometer_per_soc' => "Run Kilometer \nPer \nSOC",
        'dor_kwh_per_km_odo' => "DOR\nKWh/km (odo)", 'dor_kwh_per_km_act' => 'DOR KWH/KM (ACT)',
        'dcr_kwh_per_km_odo' => 'DCR KWh/km (odo)', 'dcr_kwh_per_km_act' => 'DCR KWH/KM (ACT)',
        'dor_kwh' => 'DOR KWH', 'dcr_kwh' => 'DCR KWH', 'dcr_charged_soc' => 'DCR Charged SOC',
        'energy_absorption' => 'Energy Absorption', 'battery_size_kwh' => 'Battery size In KWH',
        'vp1' => 'VP1', 'vp2' => 'VP2', 'dp' => 'DP', 'penalty' => 'Penalty',
        'model_9m_12m' => 'Model 9M/12M',
    ];

    private array $columns;

    public function __construct(private $query, ?array $columns = null)
    {
        $keys = $columns ?? array_keys(self::COLUMNS);
        $this->columns = [];
        foreach ($keys as $key) {
            if (is_string($key) && isset(self::COLUMNS[$key]) && ! isset($this->columns[$key])) {
                $this->columns[$key] = self::COLUMNS[$key];
            }
        }
    }

    public static function availableColumns(): array { return self::COLUMNS; }

    public function collection(): Collection
    {
        return $this->query->get()->values()->map(function (TripSheetEntry $entry, int $index) {
            return $this->row($entry, $index + 1);
        });
    }

    public function headings(): array
    {
        return array_values($this->columns);
    }

    public function title(): string
    {
        return 'DOR';
    }

    public function bindValue(Cell $cell, $value)
    {
        if ($cell->getColumn() === Coordinate::stringFromColumnIndex(array_search('driver_id', array_keys($this->columns), true) + 1)
            && in_array('driver_id', array_keys($this->columns), true) && $cell->getRow() > 1) {
            $cell->setValueExplicit((string) ($value ?? ''), DataType::TYPE_STRING);
            return true;
        }
        return parent::bindValue($cell, $value);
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
                $highestRow = max(1, $sheet->getHighestDataRow());
                $highestColumn = Coordinate::stringFromColumnIndex(count($this->headings()));
                $range = "A1:{$highestColumn}{$highestRow}";

                $sheet->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
                $sheet->freezePane(Coordinate::stringFromColumnIndex(min(8, count($this->columns) + 1)).'2');
                $sheet->setAutoFilter("A1:{$highestColumn}{$highestRow}");
                $sheet->getRowDimension(1)->setRowHeight(43.5);
                $sheet->getStyle($range)->getAlignment()
                    ->setVertical(Alignment::VERTICAL_CENTER)
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setWrapText(true);
                $sheet->getStyle($range)->getBorders()->getAllBorders()
                    ->setBorderStyle(Border::BORDER_THIN)
                    ->getColor()->setARGB('FF000000');
                $sheet->getStyle('A1:'.$highestColumn.'1')->getFont()->setName('Calibri')->setBold(true);

                foreach ($this->headerStyleMap() as $column => $style) {
                    $cell = "{$column}1";
                    $sheet->getStyle($cell)->getFont()
                        ->setSize($style['font_size'])
                        ->getColor()->setARGB($style['font_color']);
                    $sheet->getStyle($cell)->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setARGB($style['fill']);
                }

                if ($highestRow > 1) {
                    foreach (range(2, $highestRow) as $row) {
                        $sheet->getRowDimension($row)->setRowHeight(15);
                    }
                }

                $sheet->setSelectedCell('A1');
            },
        ];
    }

    private function row(TripSheetEntry $entry, int $serial): array
    {
        $dor = $entry->dor;
        $trip = $entry->sheet?->trip;
        $route = $trip?->route;
        $assignment = TripController::assignmentForCompletedEntry($entry);
        $vehicle = $entry->vehicle ?: ($entry->roster?->vehicle ?: $assignment?->vehicle);
        $driver = $entry->driverProfile ?: ($entry->roster?->driverProfile ?: $assignment?->driverProfile);

        $row = [
            $serial,
            $this->cell($dor?->depot_name ?: $trip?->depot?->name),
            $this->cell($entry->sheet?->date?->format('d-m-Y') ?: $dor?->dor_date?->format('d-m-Y')),
            $this->cell($dor?->bus_no ?: $vehicle?->vehicle_no),
            $this->cell($dor?->duty ?: $trip?->trip_title),
            $this->cell($entry->service_code),
            $this->cell($dor?->shift ?: ucfirst((string) $entry->side)),
            $this->cell($driver?->user?->ref_code),
            $this->cell($dor?->schedule_start_time ?: $this->time($entry->departure_time)),
            $this->cell($dor?->schedule_end_time ?: $this->time($entry->arrival_time)),
            $this->cell($dor?->actual_start_time ?: $this->time($entry->actual_start_time)),
            $this->cell($dor?->actual_end_time ?: $this->time($entry->actual_reach_time)),
            $this->cell($dor?->start_punc ?: $this->startDelay($entry->departure_time, $entry->actual_start_time)),
            $this->cell($dor?->route_completion_time ?: $this->time($entry->actual_reach_time ?: $entry->arrival_time)),
            $this->cell($dor?->schedule_km ?: $trip?->schedule_km ?: $route?->distance),
            $this->cell($dor?->route_km_loss ? $dor->route_km_loss : $trip?->schedule_km - $dor?->odometer_diff_km),
            $this->cell($dor?->actual_route_km ? $entry->actual_route_km : $dor?->odometer_diff_km),
            $this->cell($dor?->schedule_trip ?: 1),
            $this->cell($dor?->actual_trip ?: $entry->total_trips ?: 1),
            $this->cell($dor?->miss_trip ?? max(0, ($dor?->schedule_trip ?: 1) - ($dor?->actual_trip ?: $entry->total_trips ?: 1))),
            $this->cell($dor?->odometer_start_reading),
            $this->cell($dor?->odometer_end_reading),
            $this->cell($dor?->odometer_diff_km),
            $this->cell($dor?->difference),
            $this->cell($dor?->account_responsible ?? 'N/A'),
            $this->cell($dor?->reason_for_kilometer_loss ?? 'N/A'),
            $this->cell($dor?->after_sales_reason),
            $this->cell($dor?->penalty_infraction),
            $this->cell($dor?->remarks ?: $entry->notes),
            $this->cell($dor?->route_start_soc_percent ?: $entry->starting_electric_charge),
            $this->cell($dor?->route_end_soc_percent),
            $this->cell($dor?->soc_consumption_on_route_percent),
            $this->cell($dor?->soc_per_km),
            $this->cell($dor?->run_kilometer_per_soc),
            $this->cell($dor?->dor_kwh_per_km_odo),
            $this->cell($dor?->dor_kwh_per_km_act),
            $this->cell($dor?->dcr_kwh_per_km_odo),
            $this->cell($dor?->dcr_kwh_per_km_act),
            $this->cell($dor?->dor_kwh),
            $this->cell($dor?->dcr_kwh),
            $this->cell($dor?->dcr_charged_soc),
            $this->cell($dor?->energy_absorption),
            $this->cell($dor?->battery_size_kwh ?: $vehicle?->battery_capacity),
            $this->cell($dor?->vp1),
            $this->cell($dor?->vp2),
            $this->cell($dor?->dp),
            $this->cell($dor?->penalty),
            $this->cell($dor?->model_9m_12m ?: $vehicle?->model),
        ];
        $values = array_combine(array_keys(self::COLUMNS), $row);
        if ($dor) {
            foreach (DorReportValues::for($dor, $entry) as $key => $value) {
                $values[$key] = $this->cell($value);
            }
        }

        return array_map(fn (string $key) => $values[$key], array_keys($this->columns));
    }

    private function headerStyleMap(): array
    {
        $styles = [];
        $orange = ['route_completion_time', 'schedule_km', 'route_km_loss', 'actual_route_km',
            'schedule_trip', 'actual_trip', 'miss_trip', 'odometer_diff_km', 'difference',
            'dor_kwh_per_km_odo', 'dor_kwh_per_km_act', 'dcr_kwh_per_km_odo'];
        $darkOrange = ['route_completion_time', 'route_km_loss', 'actual_route_km',
            'actual_trip', 'odometer_diff_km', 'difference', 'dor_kwh_per_km_odo',
            'dor_kwh_per_km_act', 'dcr_kwh_per_km_odo'];
        $gold = ['dor_kwh_per_km_act', 'dcr_kwh_per_km_odo'];
        $yellow = ['dor_kwh_per_km_odo', 'dcr_kwh_per_km_act', 'dor_kwh', 'dcr_kwh',
            'dcr_charged_soc', 'energy_absorption', 'battery_size_kwh', 'vp1', 'vp2', 'dp',
            'penalty', 'model_9m_12m'];

        foreach (array_keys($this->columns) as $index => $key) {
            $styles[Coordinate::stringFromColumnIndex($index + 1)] = [
                'fill' => 'FFFFFF66',
                'font_color' => 'FF000000',
                'font_size' => in_array($key, ['schedule_trip', 'actual_trip', 'miss_trip'], true) ? 8 : 10,
            ];
            $column = Coordinate::stringFromColumnIndex($index + 1);
            if (in_array($key, $orange, true)) $styles[$column]['fill'] = 'FFE46C0A';
            if (in_array($key, $darkOrange, true)) $styles[$column]['font_color'] = 'FFFFFFFF';
            if (in_array($key, $gold, true)) $styles[$column]['fill'] = 'FFFFCC66';
            if (in_array($key, $yellow, true)) $styles[$column]['fill'] = 'FFFFFF00';
        }

        return $styles;
    }

    private function cell(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return (string) $value;
    }

    private function time(?string $time): string
    {
        return $time ? substr($time, 0, 5) : '';
    }

    private function startDelay(?string $startTime, ?string $actualStartTime): string
    {
        if (! $startTime || ! $actualStartTime) {
            return '';
        }

        try {
            $start = Carbon::createFromFormat('H:i:s', strlen($startTime) === 5 ? $startTime.':00' : $startTime);
            $actual = Carbon::createFromFormat('H:i:s', strlen($actualStartTime) === 5 ? $actualStartTime.':00' : $actualStartTime);
        } catch (\Throwable) {
            return '';
        }

        if ($actual->lt($start)) {
            $actual->addDay();
        }

        return (string) $start->diffInMinutes($actual);
    }
}
