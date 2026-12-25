<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Deletes expired refresh tokens (App\Models\RefreshToken::prunable). Needs the scheduler:
// `php artisan schedule:work` locally, or a cron entry running `php artisan schedule:run`.
Schedule::command('model:prune')->daily();
