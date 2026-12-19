<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\Testers\SettingsCompleteTester;
use App\Models\IntegrationSetting;
use App\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Reads, saves and tests provider settings. Feature code asks this class for
 * the primary provider of a category instead of reading config or .env.
 */
final class IntegrationManager
{
    /** @var array<string, class-string<ConnectionTester>> */
    private array $testers = [];

    public function __construct(private readonly ProviderCatalog $catalog, private readonly Container $container) {}

    /** Register a live connection tester for a provider (done in each feature sprint). */
    public function registerTester(string $provider, string $testerClass): void
    {
        $this->catalog->get($provider);
        $this->testers[$provider] = $testerClass;
    }

    /**
     * Save settings. Empty secret values keep the stored secret, so HQ never
     * has to re-type a secret to change another field.
     *
     * @param  array<string, mixed>  $values
     */
    public function save(string $provider, array $values, bool $enabled, ?User $by = null, string $mode = 'test'): IntegrationSetting
    {
        $definition = $this->catalog->get($provider);
        $allowed = array_map(fn (ProviderField $f): string => $f->key, $definition->fields);

        $setting = IntegrationSetting::firstOrNew(['provider' => $provider]);
        $current = $setting->credentials ?? [];

        foreach ($values as $key => $value) {
            if (! in_array($key, $allowed, true)) {
                continue;
            }
            $isSecret = in_array($key, $definition->secretKeys(), true);
            if ($isSecret && ($value === null || $value === '')) {
                continue;
            }
            $current[$key] = is_string($value) ? trim($value) : $value;
        }

        $setting->fill([
            'category' => $definition->category,
            'credentials' => $current,
            'enabled' => $enabled,
            'mode' => $mode === 'live' ? 'live' : 'test',
            'updated_by' => $by?->id,
        ])->save();
        Cache::forget('app_config'); // public push settings (Sprint 6C)

        return $setting;
    }

    public function makePrimary(string $provider): void
    {
        $definition = $this->catalog->get($provider);

        DB::transaction(function () use ($definition): void {
            IntegrationSetting::query()->where('category', $definition->category->value)->update(['is_primary' => false]);
            IntegrationSetting::query()->where('provider', $definition->key)->update(['is_primary' => true]);
        });
    }

    public function test(string $provider): ConnectionTestResult
    {
        $definition = $this->catalog->get($provider);
        $setting = IntegrationSetting::query()->where('provider', $provider)->first();

        /** @var ConnectionTester $tester */
        $tester = $this->container->make($this->testers[$provider] ?? SettingsCompleteTester::class);
        $result = $tester->test($definition, $setting->credentials ?? []);

        if ($setting !== null) {
            $setting->forceFill([
                'last_tested_at' => now(),
                'last_test_ok' => $result->ok,
                'last_test_message' => mb_substr($result->message, 0, 500),
            ])->save();
        }

        return $result;
    }

    /** The enabled primary provider for a category, or the first enabled one. */
    public function primary(IntegrationCategory $category): ?IntegrationSetting
    {
        return IntegrationSetting::query()
            ->where('category', $category->value)
            ->where('enabled', true)
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->first();
    }

    /** @return array<string, mixed> */
    public function credentials(string $provider): array
    {
        return IntegrationSetting::query()->where('provider', $provider)->first()->credentials ?? [];
    }
}
