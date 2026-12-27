<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Webhooks\Signature;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Signature::class, fn () => new Signature(
            (string) config('store.webhook_secret'),
            (int) config('store.webhook_tolerance'),
        ));
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // The panel uses only the session. There are no API tokens, so ignore any that arrives.
        Sanctum::getAccessTokenFromRequestUsing(fn () => null);

        Gate::define('handle-orders', fn (User $user) => $user->role === Role::Operator);

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by($request->string('email')->lower().'|'.$request->ip()),
            Limit::perMinute(30)->by($request->ip()),
        ]);

        // The app cannot accept orders without the database, so /up must fail too.
        Event::listen(DiagnosingHealth::class, fn () => DB::select('select 1'));
    }
}
