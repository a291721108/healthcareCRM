<?php
// Add require __DIR__.'/health_sms_schedule.php'; to existing routes/console.php exactly once.
use Illuminate\Support\Facades\Schedule;
Schedule::command('health:sms:run')->everyFiveMinutes()->withoutOverlapping(30);
Schedule::command('health:sms:reports')->everyFiveMinutes()->withoutOverlapping(30);
Schedule::command('health:imports:purge')->hourly()->withoutOverlapping(30);
