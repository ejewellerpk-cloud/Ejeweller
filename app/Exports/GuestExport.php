<?php

namespace App\Exports;

use App\Services\GuestService;
use App\Http\Requests\PaginateRequest;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\FromCollection;

class GuestExport implements FromCollection, WithHeadings
{
    public GuestService $guestService;
    public PaginateRequest $request;

    public function __construct(GuestService $guestService, $request)
    {
        $this->guestService = $guestService;
        $this->request      = $request;
    }

    public function collection(): \Illuminate\Support\Collection
    {
        $guestArray = [];
        $guests     = $this->guestService->list($this->request);

        foreach ($guests as $guest) {
            $guestArray[] = [
                $guest->name,
                $guest->email,
                $guest->country_code . '' . $guest->phone,
                trans('statuse.' . $guest->status),
            ];
        }

        return collect($guestArray);
    }

    public function headings(): array
    {
        return [
            trans('all.label.name'),
            trans('all.label.email'),
            trans('all.label.phone'),
            trans('all.label.status'),
        ];
    }
}
