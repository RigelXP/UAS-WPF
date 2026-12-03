<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;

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
        View::composer('academy.layout', function ($view): void {
            $user = session('user');
            $unreadNotificationCount = 0;

            if ($user && Schema::hasTable('app_notifications')) {
                $unreadNotificationCount = DB::table('app_notifications')
                    ->where('recipient_email', strtolower((string) ($user['email'] ?? '')))
                    ->whereNull('read_at')
                    ->count();
            }

            $view->with('unreadNotificationCount', $unreadNotificationCount);
        });
    }
}
