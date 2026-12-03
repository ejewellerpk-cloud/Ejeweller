<?php

namespace App\Http\Resources;


use App\Enums\Activity;
use App\Enums\Ask;
use App\Libraries\AppLibrary;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class SimpleProductDetailsResource extends JsonResource
{

    public function toArray($request): array
    {
        $hasVariations = (int) ($this->variations_count ?? 0) > 0;
        $price = $hasVariations ? $this->variation_price : $this->selling_price;
        $discount = (double) $this->discount;
        $isOffer = AppLibrary::isProductOfferActive($discount, $this->offer_start_date, $this->offer_end_date);
        $offerPrice = AppLibrary::productOfferPrice((float) $price, $discount, $this->offer_start_date, $this->offer_end_date);

        return [
            'id'                        => $this->id,
            'use_random_sale'           => (int)$this->use_random_sale,
            'is_show_viewers'           => (int)$this->is_show_viewers,
            'actual_sales'              => (int) abs($this->product_orders_sum_quantity ?? 0),
            'bought_last_24_hours'      => (int) abs($this->product_orders_last_day_sum_quantity ?? 0),
            'in_baskets'                => (int) ($this->cart_trackers_count ?? 0),
            'name'                      => $this->name,
            'slug'                      => $this->slug,
            'price'                     => (double) $offerPrice,
            'currency_price'            => AppLibrary::currencyAmountFormat($offerPrice),
            'discounted_price'          => AppLibrary::currencyAmountFormat($offerPrice),
            'old_price'                 => (double) $price,
            'old_currency_price'        => AppLibrary::currencyAmountFormat($price),
            'discount'                  => (double) $discount,
            'discount_percentage'       => $isOffer ? (float) $discount : 0,
            'flash_sale'                => $this->add_to_flash_sale == Ask::YES,
            'offer_end_date'            => $this->offer_end_date,
            'is_offer'                  => $isOffer,
            'is_last_day_of_sale'       => $isOffer && $this->offer_end_date ? Carbon::parse($this->offer_end_date)->isToday() : false,
            'rating_star'               => $this->rating_star,
            'rating_star_count'         => (int) $this->rating_star_count,
            'image'                     => $this->cover,
            // First gallery frame = cover (smaller WebP) so LCP matches preload; rest stay preview.
            'images'                    => $this->galleryImagesForStorefront(),
            'taxes'                     => SimpleTaxResource::collection($this->taxes),
            'reviews'                   => ProductReviewResource::collection($this->reviews),
            'videos'                    => ProductVideoResource::collection($this->videos),
            'seo'                       => new ProductSeoResource($this->seo),
            'wishlist'                  => (bool)$this->wishlist,
            'details'                   => $this->description,
            'shipping_and_return'       => $this->shipping_and_return,
            'category_slug'             => $this->category?->slug,
            'unit'                      => $this->unit?->name,
            'stock'                     => (int) $this->stock,
            'sku'                       => $this->sku,
            'variation_count'           => (int) ($this->variations_count ?? 0),
            "maximum_purchase_quantity" => $this->maximum_purchase_quantity,
            'shipping'                  => [
                'shipping_type'                => $this->shipping_type,
                'shipping_cost'                => $this->shipping_cost,
                'is_product_quantity_multiply' => $this->is_product_quantity_multiply
            ]
        ];
    }

    /**
     * Prefer cover WebP for the first gallery slide (LCP); keep remaining preview frames.
     *
     * @return list<string>
     */
    private function galleryImagesForStorefront(): array
    {
        $previews = $this->previews;
        if (!is_array($previews) || count($previews) === 0) {
            $cover = (string) ($this->cover ?? '');
            return ($cover !== '' && !str_contains($cover, 'default/product')) ? [$cover] : [];
        }

        $cover = (string) ($this->cover ?? '');
        if ($cover !== '' && !str_contains($cover, 'default/product')) {
            $previews[0] = $cover;
        }

        return array_values($previews);
    }
}
