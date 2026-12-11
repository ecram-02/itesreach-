<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('automation:dispatch-follow-ups')
    ->everyMinute()
    ->withoutOverlapping(10);

Schedule::command('automation:sync-mailboxes')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

Schedule::command('reports:run-scheduled')
    ->everyMinute()
    ->withoutOverlapping(10);
