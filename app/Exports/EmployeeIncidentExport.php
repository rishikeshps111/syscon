<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class EmployeeIncidentExport implements FromCollection, WithHeadings
{
    public function __construct(private $query) {}

    public function collection()
    {
        return $this->query->get()->map(fn ($item) => [
            $item->incident_date?->format('d M Y'), $item->title, ucfirst($item->priority),
            $item->is_trip_related ? 'Yes' : 'No', $item->tripEntry?->code ?: '-',
            $item->custom_issue ?: $item->issue_label, $item->sub_issue_label ?: '-',
            $item->remarks, $item->creator?->name ?: '-',
        ]);
    }

    public function headings(): array
    {
        return ['Date', 'Title', 'Priority', 'Trip Related', 'Trip Entry Code', 'Issue', 'Sub Issue', 'Remarks', 'Created By'];
    }
}
