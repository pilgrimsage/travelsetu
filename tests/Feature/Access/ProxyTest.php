<?php

namespace Tests\Feature\Access;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** With a load balancer in front, the address and the https of a visitor come in headers. */
class ProxyTest extends TestCase
{
    public function test_the_headers_of_a_proxy_count_only_when_it_is_named(): void
    {
        Route::get('/who', fn (Request $request) => [$request->ip(), $request->getScheme()]);
        $this->withHeaders(['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https']);

        $this->get('/who')->assertExactJson(['127.0.0.1', 'http']);

        config(['trustedproxy.proxies' => '10.0.0.0/8']);
        $this->get('/who')->assertExactJson(['127.0.0.1', 'http']);

        config(['trustedproxy.proxies' => '127.0.0.1']);
        $this->get('/who')->assertExactJson(['203.0.113.9', 'https']);
    }
}
