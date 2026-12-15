<?php

use Inertia\Testing\AssertableInertia as Assert;

it('renders the design system with the API age bands', function () {
    $this->withoutVite();
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('DesignSystem', false)
            ->has('worldBands', 3)
            ->where('worldBands.1.name', 'Sunrise Trail'));
});

it('sends basic security headers', function () {
    $this->withoutVite();
    $this->get('/')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('has a health check', function () {
    $this->get('/up')->assertOk();
});
