<?php

use App\Services\ReferralService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('referrals:check-overdue', function (ReferralService $referralService) {
    $overdue = $referralService->dueForFollowUp();
    $this->info("Found {$overdue->count()} referral(s) due or overdue for follow-up.");
})->purpose('Check and log open referrals due for staff follow-up');

Schedule::command('app:purge-audio')->daily();
Schedule::command('referrals:check-overdue')->daily();
