<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
\nSchedule::command('sms:process-order-status --limit=20')
    ->everyMinute()
    ->withoutOverlapping();
