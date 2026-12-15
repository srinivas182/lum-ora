<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

/** Static description of a supported third-party provider. */
final readonly class ProviderDefinition
{
    /**
     * @param  list<ProviderField>  $fields
     * @param  list<string>  $setupSteps
     */
    public function __construct(
        public string $key,
        public string $name,
        public IntegrationCategory $category,
        public array $fields,
        public string $docsUrl,
        public array $setupSteps = [],
        public bool $southAfrican = false,
        public ?int $liveTestSprint = null,
    ) {}

    /** @return list<string> */
    public function requiredKeys(): array
    {
        return array_values(array_map(
            fn (ProviderField $f): string => $f->key,
            array_filter($this->fields, fn (ProviderField $f): bool => $f->required),
        ));
    }

    /** @return list<string> */
    public function secretKeys(): array
    {
        return array_values(array_map(
            fn (ProviderField $f): string => $f->key,
            array_filter($this->fields, fn (ProviderField $f): bool => $f->secret),
        ));
    }
}
