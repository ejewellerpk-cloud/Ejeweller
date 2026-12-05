<?php

namespace App\Http\Resources;


use App\Libraries\AppLibrary;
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
        $dial = AppLibrary::cleanDialCode($this->country_code);

        return [
            "id"           => $this->id,
            "user_id"      => $this->user_id,
            "address_type" => (int) ($this->address_type ?? 0),
            "full_name"    => $this->full_name,
            "email"        => $this->email === null ? '' : $this->email,
            "country_code" => $dial,
            "phone"        => AppLibrary::nationalPhone($this->phone === null ? '' : $this->phone, $dial),
            "address"      => $this->address,
            "country"      => $this->country,
            "state"        => $this->state === null ? '' : $this->state,
            "city"         => $this->city === null ? '' : $this->city,
            "zip_code"     => $this->zip_code === null ? '' : $this->zip_code,
            "latitude"     => $this->latitude,
            "longitude"    => $this->longitude,
        ];
    }
}
