<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('catalog:sync')->hourly()->withoutOverlapping();
