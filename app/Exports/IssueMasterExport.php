<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class IssueMasterExport implements FromCollection, WithHeadings
{
    public function __construct(private $query, private string $type) {}

    public function collection()
    {
        return $this->query->get()->map(fn ($record) => $this->type === 'categories'
            ? [$record->code, $record->name, $record->is_active ? 'Active' : 'Inactive', $record->created_at?->format('d M Y')]
            : [$record->code, $record->category?->name ?? '-', $record->name,
                $record->is_active ? 'Active' : 'Inactive', $record->created_at?->format('d M Y')]);
    }

    public function headings(): array
    {
        return $this->type === 'categories'
            ? ['Code', 'Name', 'Status', 'Created At']
            : ['Code', 'Issue Category', 'Name', 'Status', 'Created At'];
    }
}
