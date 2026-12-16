<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * Re-resolve the token guard before each request, so a test can switch
     * between tokens (parent, child session, teen) like real separate
     * requests, while keeping a web user set with actingAs() or a session.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $auth = $this->app['auth'];
        $webUser = $auth->guard('web')->user();
        $auth->forgetGuards();
        if ($webUser !== null) {
            $auth->guard('web')->setUser($webUser);
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
