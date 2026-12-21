<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The settings key/value map. The known keys are always present (as strings);
 * the retired carousel_images key is never returned.
 */
class SettingsResource extends JsonResource
{
    public const KEYS = [
        'store_name',
        'contact_email',
        'phone',
        'address',
        'delivery_note',
        'logo_url',
        'favicon_url',
    ];

    /**
     * @param  array<string, mixed>  $resource
     */
    public function __construct(array $resource)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $settings = $this->resource;
        unset($settings['carousel_images']);

        foreach (self::KEYS as $key) {
            $settings[$key] = isset($settings[$key]) ? (string) $settings[$key] : '';
        }

        return $settings;
    }
}
