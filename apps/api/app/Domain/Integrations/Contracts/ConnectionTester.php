<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\ProviderDefinition;

/** Checks that stored credentials actually work against the provider. */
interface ConnectionTester
{
    /** @param  array<string, mixed>  $credentials */
    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult;
}
