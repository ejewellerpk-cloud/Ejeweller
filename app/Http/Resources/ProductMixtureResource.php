<?php

namespace App\Http\Resources;

use App\Libraries\AppLibrary;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductMixtureResource extends JsonResource
{
    public function toArray($request): array
    {
        $items = $this->items ?? collect();
        $sum   = 0.0;
        $itemPayload = [];

        foreach ($items as $item) {
            $product = $item->product;
            $unit    = $product ? (float) $product->selling_price : 0.0;
            $qty     = max(1, (int) $item->quantity);
            $lineSum = $unit * $qty;
            $sum    += $lineSum;

            $taxes = [];
            if ($product) {
                foreach ($product->taxes()->with('tax')->get() as $taxRow) {
                    $tax = $taxRow->tax;
                    if (!$tax) {
                        continue;
                    }
                    $taxes[] = [
                        'id'       => $tax->id,
                        'name'     => $tax->name,
                        'code'     => $tax->code,
                        'tax_rate' => (float) $tax->tax_rate,
                    ];
                }
            }

            $itemPayload[] = [
                'id'                 => $item->id,
                'product_id'         => $item->product_id,
                'quantity'           => $qty,
                'sort_order'         => (int) $item->sort_order,
                'name'               => $product?->name,
                'cover'              => $product?->cover,
                'sku'                => $product?->sku,
                'selling_price'      => $unit,
                'flat_selling_price' => $product ? AppLibrary::flatAmountFormat($unit) : null,
                'stock'              => $product ? (int) $product->stock : 0,
                'status'             => $product ? (int) $product->status : null,
                'maximum_purchase_quantity' => $product ? (int) $product->maximum_purchase_quantity : 0,
                'taxes'              => $taxes,
                'shipping'           => $product ? [
                    'shipping_type'                => (int) $product->shipping_type,
                    'shipping_cost'                => (float) $product->shipping_cost,
                    'is_product_quantity_multiply' => (int) $product->is_product_quantity_multiply,
                ] : null,
            ];
        }

        $fixed   = (float) $this->fixed_price;
        $savings = max(0, $sum - $fixed);
        $percent = $sum > 0 ? round(($savings / $sum) * 100, 1) : 0;

        return [
            'id'                   => $this->id,
            'name'                 => $this->name,
            'slug'                 => $this->slug,
            'sku'                  => $this->sku,
            'description'          => $this->description ?? '',
            'fixed_price'          => $fixed,
            'flat_fixed_price'     => AppLibrary::flatAmountFormat($fixed),
            'currency_fixed_price' => AppLibrary::currencyAmountFormat($fixed),
            'items_sum'            => $sum,
            'flat_items_sum'       => AppLibrary::flatAmountFormat($sum),
            'currency_items_sum'   => AppLibrary::currencyAmountFormat($sum),
            'savings_amount'       => $savings,
            'flat_savings_amount'  => AppLibrary::flatAmountFormat($savings),
            'currency_savings_amount' => AppLibrary::currencyAmountFormat($savings),
            'savings_percent'      => $percent,
            'start_at'             => $this->start_at,
            'end_at'               => $this->end_at,
            'status'               => (int) $this->status,
            'items'                => $itemPayload,
            'items_count'          => count($itemPayload),
            'is_live'              => $this->isCurrentlyLive(),
        ];
    }
}
