<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Http\Middleware\SetLocaleMiddleware;
use App\Services\LocaleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The application starts in English (United States): default and fallback
 * locale, unsupported preferences and anonymous visitors without a saved
 * choice. Saved session/cookie/user preferences keep winning.
 */
final class LocaleDefaultTest extends TestCase
{
    #[Test]
    public function application_default_and_fallback_are_en_us(): void
    {
        $this->assertSame('en-US', config('app.locale'));
        $this->assertSame('en-US', config('app.fallback_locale'));
        $this->assertSame('en-US', config('locales.default'));
        $this->assertSame('en-US', SetLocaleMiddleware::DEFAULT_LOCALE);
        $this->assertSame('en-US', LocaleService::default());
    }

    #[Test]
    public function guest_without_preferences_receives_en_us(): void
    {
        $this->resolve(Request::create('/', 'GET'), function (): void {
            $this->assertSame('en-US', App::getLocale());
        });
    }

    #[Test]
    public function invalid_locale_preference_falls_back_to_en_us(): void
    {
        $request = Request::create('/', 'GET');
        $request->setLaravelSession(app('session')->driver());
        session(['locale' => 'zz-ZZ']);

        $this->resolve($request, function (): void {
            $this->assertSame('en-US', App::getLocale());
        });
    }

    #[Test]
    public function saved_preference_overrides_the_default(): void
    {
        $request = Request::create('/', 'GET');
        $request->setLaravelSession(app('session')->driver());
        session(['locale' => 'pt-PT']);

        $this->resolve($request, function (): void {
            $this->assertSame('pt-PT', App::getLocale());
        });
    }

    #[Test]
    public function cookie_preference_is_kept_when_no_session_exists(): void
    {
        $request = Request::create('/', 'GET');
        $request->cookies->set('locale', 'fr-FR');

        $this->resolve($request, function (): void {
            $this->assertSame('fr-FR', App::getLocale());
        });
    }

    private function resolve(Request $request, callable $assert): void
    {
        (new SetLocaleMiddleware)->handle($request, function () use ($assert) {
            $assert();

            return response('OK');
        });
    }
}
