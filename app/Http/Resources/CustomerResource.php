<?php

namespace App\Http\Resources;


use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function toArray($request): array
    {


        $activeFcm = (int) ($this->active_fcm_tokens_count ?? 0);
        $legacyOn  = !blank($this->web_token) || !blank($this->device_token);

        return [
            "id"                        => $this->id,
            "name"                      => $this->name,
            "username"                  => $this->username,
            "email"                     => $this->email,
            "phone"                     => $this->phone === null ? '' : $this->phone,
            "status"                    => $this->status,
            "image"                     => $this->image,
            "country_code"              => $this->cleanDialCode($this->country_code),
            "is_guest"                  => (int) $this->is_guest,
            "push_notifications"        => $activeFcm > 0 || $legacyOn,
            "active_fcm_tokens_count"   => $activeFcm,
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
