<?php

namespace App\Http\Resources;


use App\Libraries\AppLibrary;
use Illuminate\Http\Resources\Json\JsonResource;

class StockResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array
     */

    public function toArray($request)
    {
        return [
            'product_id'         => $this['product_id'],
            'item_id'            => $this['item_id'] ?? null,
            'item_type'          => $this['item_type'] ?? null,
            'product_name'       => $this['product_name'],
            'variation_names'    => $this['variation_names'],
            'status'             => $this['status'],
            'stock'              => $this['stock'],
        ];
    }
}
