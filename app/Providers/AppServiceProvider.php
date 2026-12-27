<?php

namespace App\Providers;

use App\Webhooks\Signature;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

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

        // The app cannot accept orders without the database, so /up must fail too.
        Event::listen(DiagnosingHealth::class, fn () => DB::select('select 1'));
    }
}
