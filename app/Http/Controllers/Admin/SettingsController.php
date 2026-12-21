<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Http\Requests\Admin\UploadFaviconRequest;
use App\Http\Requests\Admin\UploadLogoRequest;
use App\Http\Resources\SettingsResource;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;

class SettingsController extends Controller
{
    public function index(): SettingsResource
    {
        return new SettingsResource(Setting::allAsArray());
    }

    public function update(UpdateSettingsRequest $request): SettingsResource
    {
        foreach ($request->validated() as $key => $value) {
            Setting::set($key, $value ?? '');
        }

        return new SettingsResource(Setting::allAsArray());
    }

    public function uploadLogo(UploadLogoRequest $request): JsonResponse
    {
        return response()->json(['logo_url' => $this->storePublicImage($request->file('logo'), 'logo_url')]);
    }

    public function uploadFavicon(UploadFaviconRequest $request): JsonResponse
    {
        return response()->json(['favicon_url' => $this->storePublicImage($request->file('favicon'), 'favicon_url')]);
    }

    /**
     * Stores the image on the public disk and saves its URL under $settingKey.
     */
    private function storePublicImage(UploadedFile $file, string $settingKey): string
    {
        $url = url('storage/'.$file->store('settings', 'public'));
        Setting::set($settingKey, $url);

        return $url;
    }
}
