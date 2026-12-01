<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\Store;
use Illuminate\Session\TokenMismatchException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SanctumRequestForgeryTest extends TestCase
{
    #[Test]
    public function sanctum_uses_laravels_request_forgery_middleware(): void
    {
        $this->assertSame(
            PreventRequestForgery::class,
            config('sanctum.middleware.validate_csrf_token')
        );
    }

    #[Test]
    public function same_origin_unsafe_requests_reach_the_handler(): void
    {
        $request = Request::create('/unsafe', 'POST', [], [], [], [
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
        ]);
        $request->setLaravelSession($this->startedSession());
        $handlerCalled = false;

        $response = $this->middleware()->handle($request, function () use (&$handlerCalled) {
            $handlerCalled = true;

            return new Response('ok');
        });

        $this->assertTrue($handlerCalled);
        $this->assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function cross_site_unsafe_requests_without_a_token_are_rejected(): void
    {
        $request = Request::create('/unsafe', 'POST', [], [], [], [
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
        ]);
        $request->setLaravelSession($this->startedSession());

        $this->expectException(TokenMismatchException::class);

        $this->middleware()->handle($request, fn () => new Response('ok'));
    }

    private function middleware(): PreventRequestForgery
    {
        return new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        };
    }

    private function startedSession(): Store
    {
        $session = $this->app['session']->driver();
        $session->start();

        return $session;
    }
}
