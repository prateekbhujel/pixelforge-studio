<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('pixelforge:poll-stale')
    ->cron(config('services.pixelforge.stale_poll_cron'))
    ->withoutOverlapping();
