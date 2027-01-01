<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

// Reset failed/pending notifications to pending for retry
$reset = \App\Models\BoardMeetingEmailNotification::whereIn('status', ['failed', 'pending'])->update(['status' => 'pending', 'last_error' => null, 'attempts' => 0]);
echo "Reset $reset notifications to pending" . PHP_EOL;

// Show pending notifications
$pending = \App\Models\BoardMeetingEmailNotification::where('status', 'pending')->count();
echo "Pending notifications: $pending" . PHP_EOL;
