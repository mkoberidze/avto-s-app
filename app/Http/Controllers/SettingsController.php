<?php

namespace App\Http\Controllers;

use App\Http\Resources\SettingsResource;
use App\Models\Setting;

class SettingsController extends Controller
{
    public function index(): SettingsResource
    {
        return new SettingsResource(Setting::allAsArray());
    }
}
