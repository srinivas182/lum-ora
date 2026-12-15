<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Testers;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\ProviderDefinition;

/**
 * Default tester until a provider's live test ships: confirms every required
 * setting is filled in, and says which sprint adds the live check.
 */
final class SettingsCompleteTester implements ConnectionTester
{
    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        $missing = array_values(array_filter(
            $provider->requiredKeys(),
            fn (string $key): bool => ! isset($credentials[$key]) || trim((string) $credentials[$key]) === '',
        ));

        if ($missing !== []) {
            return ConnectionTestResult::fail('Missing: '.implode(', ', $missing).'.');
        }

        $when = $provider->liveTestSprint !== null ? " The live connection test is added in Sprint {$provider->liveTestSprint}." : '';

        return ConnectionTestResult::ok("All required settings are filled in.{$when}");
    }
}
