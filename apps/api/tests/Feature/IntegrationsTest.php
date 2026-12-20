<?php

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Integrations\ProviderCatalog;
use App\Domain\Integrations\ProviderDefinition;
use App\Models\IntegrationSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

it('lists providers for every category, including the main South African gateways', function () {
    $catalog = app(ProviderCatalog::class);
    foreach (IntegrationCategory::cases() as $category) {
        expect($catalog->inCategory($category))->not->toBeEmpty("No provider for {$category->value}");
    }
    expect(array_keys($catalog->inCategory(IntegrationCategory::Payments)))
        ->toContain('payfast', 'paystack', 'yoco', 'ozow', 'peach');
    expect(array_keys($catalog->inCategory(IntegrationCategory::Sms)))
        ->toContain('clickatell', 'bulksms', 'smsportal');
});

it('gives every provider setup steps, a docs link and at least one secret', function () {
    foreach (app(ProviderCatalog::class)->all() as $provider) {
        expect($provider->setupSteps)->not->toBeEmpty()
            ->and($provider->docsUrl)->toStartWith('https://')
            ->and($provider->secretKeys())->not->toBeEmpty("{$provider->key} has no secret field");
    }
});

it('encrypts credentials at rest and hides them from serialisation', function () {
    app(IntegrationManager::class)->save('paystack', ['public_key' => 'pk_test_1', 'secret_key' => 'sk_test_SECRET'], true);

    $raw = DB::table('integration_settings')->where('provider', 'paystack')->value('credentials');
    expect($raw)->not->toContain('sk_test_SECRET');

    $setting = IntegrationSetting::where('provider', 'paystack')->first();
    expect($setting->credentials['secret_key'])->toBe('sk_test_SECRET')
        ->and($setting->toArray())->not->toHaveKey('credentials');
});

it('keeps a stored secret when the field is left blank and ignores unknown fields', function () {
    $manager = app(IntegrationManager::class);
    $manager->save('paystack', ['public_key' => 'pk_1', 'secret_key' => 'sk_1'], true);
    $manager->save('paystack', ['public_key' => 'pk_2', 'secret_key' => '', 'evil' => 'x'], true);

    expect($manager->credentials('paystack'))->toBe(['public_key' => 'pk_2', 'secret_key' => 'sk_1']);
});

it('reports missing settings and stores the test result', function () {
    $manager = app(IntegrationManager::class);
    $manager->save('payfast', ['merchant_id' => '10000100'], false);

    $result = $manager->test('payfast');
    expect($result->ok)->toBeFalse()->and($result->message)->toContain('merchant_key');

    Http::fake(['payments.yoco.com/api/webhooks' => Http::response(['webhooks' => []])]);
    $manager->save('yoco', ['public_key' => 'pk', 'secret_key' => 'sk', 'webhook_secret' => 'whsec_eA=='], true);
    expect($manager->test('yoco')->message)->toContain('Connected to Yoco');
    expect(IntegrationSetting::where('provider', 'yoco')->first()->last_test_ok)->toBeTrue();
});

it('uses a registered live tester when one exists', function () {
    $tester = new class implements ConnectionTester
    {
        public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
        {
            return ConnectionTestResult::ok('Live check passed for '.$provider->name);
        }
    };
    app()->instance($tester::class, $tester);

    $manager = app(IntegrationManager::class);
    $manager->registerTester('brevo', $tester::class);
    $manager->save('brevo', ['api_key' => 'x', 'from_address' => 'a@b.co', 'from_name' => 'Lumora'], true);

    expect($manager->test('brevo')->message)->toBe('Live check passed for Brevo');
});

it('picks one primary provider per category', function () {
    $manager = app(IntegrationManager::class);
    $manager->save('payfast', ['merchant_id' => '1', 'merchant_key' => 'k', 'passphrase' => 'p'], true);
    $manager->save('paystack', ['public_key' => 'p', 'secret_key' => 's'], true);

    $manager->makePrimary('paystack');
    expect($manager->primary(IntegrationCategory::Payments)?->provider)->toBe('paystack');

    $manager->makePrimary('payfast');
    expect($manager->primary(IntegrationCategory::Payments)?->provider)->toBe('payfast')
        ->and(IntegrationSetting::where('is_primary', true)->count())->toBe(1);
});

it('rejects unknown providers', function () {
    app(IntegrationManager::class)->save('acme_pay', [], true);
})->throws(InvalidArgumentException::class);
