<?php

namespace App\Providers;

use App\Services\Dashboard\OperatorPresence;
use App\Services\WhatsApp\WhatsAppRequestLog;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        $this->configureDefaults();

        RateLimiter::for('whatsapp-health', fn (Request $request): Limit => Limit::perMinute(2)
            ->by($request->user()->getAuthIdentifier())
            ->response(function (Request $request, array $headers): RedirectResponse {
                abort_if($request->expectsJson(), 429, 'Too Many Attempts.', $headers);

                return redirect()->route('dashboard')
                    ->with('whatsapp_health_retry_after', (int) $headers['Retry-After']);
            }));

        Event::listen([ResponseReceived::class, ConnectionFailed::class], [WhatsAppRequestLog::class, 'record']);

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user && request()->hasSession()) {
                rescue(fn () => app(OperatorPresence::class)->disconnect($event->user->getAuthIdentifier(), request()->session()->getId()));
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
