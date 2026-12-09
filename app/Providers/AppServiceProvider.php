<?php

namespace App\Providers;

use App\Models\BookIssue;
use App\Models\FeeCollection;
use App\Models\Notice;
use App\Models\Result;
use App\Models\StudentAttendance;
use App\Observers\MobileNotificationObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        StudentAttendance::observe(MobileNotificationObserver::class);
        FeeCollection::observe(MobileNotificationObserver::class);
        Result::observe(MobileNotificationObserver::class);
        Notice::observe(MobileNotificationObserver::class);
        BookIssue::observe(MobileNotificationObserver::class);
    }
}
