<?php

namespace App\Http\Resources;


use App\Libraries\AppLibrary;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function toArray($request): array
    {
        $reviewProducts = [];
        if ($this->relationLoaded('orderProducts')) {
            $seen = [];
            foreach ($this->orderProducts as $orderProduct) {
                $product = $orderProduct->product;
                if (! $product || isset($seen[$product->id])) {
                    continue;
                }
                $seen[$product->id] = true;
                $review = $product->relationLoaded('userReview') ? $product->userReview : null;
                $reviewProducts[] = [
                    'product_id' => (int) $product->id,
                    'product_name' => (string) $product->name,
                    'product_slug' => (string) $product->slug,
                    'product_user_review' => (bool) $review,
                    'product_user_review_id' => $review?->id,
                ];
            }
        }

        return [
            'id'                   => $this->id,
            'order_serial_no'      => $this->order_serial_no,
            'postex_tracking_number' => $this->postex_tracking_number,
            'user_id'              => $this->user_id,
            "total_amount_price"   => AppLibrary::flatAmountFormat($this->total),
            "total_currency_price" => AppLibrary::currencyAmountFormat($this->total),
            'payment_status'       => $this->payment_status,
            'status'               => $this->status,
            'status_name'          => trans('orderStatus.' . $this->status),
            'order_items'          => optional($this->orderProducts)->count(),
            'order_datetime'       => AppLibrary::datetime($this->order_datetime),
            'review_products'      => $reviewProducts,
            'user'                 => [
                'name' => $this->shippingAddress ? $this->shippingAddress->full_name : ($this->user ? $this->user->name : ''),
                'image' => $this->user ? $this->user->image : ''
            ],
        ];
    }
}
