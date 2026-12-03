<?php

namespace App\Http\Resources;


use Illuminate\Http\Resources\Json\JsonResource;

class SalesReportOverviewResource extends JsonResource
{
    public $info;

    public function __construct($info)
    {
        parent::__construct($info);
        $this->info = $info;
    }

    public function toArray($request)
    {
        return [
            "total_orders"           => $this->info['total_orders'],
            "total_earnings"         => $this->info['total_earnings'],
            "total_discounts"        => $this->info['total_discounts'],
            "total_shipping_charges" => $this->info['total_shipping_charges'],
            "estimated_cogs"         => $this->info['estimated_cogs'] ?? null,
            "estimated_profit"       => $this->info['estimated_profit'] ?? null,
            "estimated_margin_pct"   => $this->info['estimated_margin_pct'] ?? null,
            "profit_note"            => $this->info['profit_note'] ?? null,
        ];
    }
}
