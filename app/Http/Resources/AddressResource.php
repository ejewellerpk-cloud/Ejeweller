<?php

namespace App\Http\Resources;


use Illuminate\Http\Resources\Json\JsonResource;

class AddressResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function toArray($request): array
    {
        return [
            "id"           => $this->id,
            "user_id"      => $this->user_id,
            "address_type" => (int) ($this->address_type ?? 0),
            "full_name"    => $this->full_name,
            "email"        => $this->email === null ? '' : $this->email,
            "country_code" => $this->cleanDialCode($this->country_code),
            "phone"        => $this->phone === null ? '' : $this->phone,
            "address"      => $this->address,
            "country"      => $this->country,
            "state"        => $this->state === null ? '' : $this->state,
            "city"         => $this->city === null ? '' : $this->city,
            "zip_code"     => $this->zip_code === null ? '' : $this->zip_code,
            "latitude"     => $this->latitude,
            "longitude"    => $this->longitude,
        ];
    }

    private function cleanDialCode(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        $text = trim((string) $value);
        if ($text === '' || strcasecmp($text, 'null') === 0 || strcasecmp($text, 'undefined') === 0) {
            return '';
        }

        return $text;
    }
}
