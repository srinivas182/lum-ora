<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Identity\OtpService;
use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Integrations\ProviderCatalog;
use App\Domain\Integrations\ProviderDefinition;
use App\Domain\Integrations\ProviderField;
use App\Domain\Messaging\MessageRouter;
use App\Domain\Messaging\MessageStatus;
use App\Domain\Messaging\OutboundMessage;
use App\Http\Controllers\Controller;
use App\Models\IntegrationSetting;
use App\Models\MessageLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Integrations: every provider is configured, enabled, made primary and
 * tested here, never in server .env files. Secrets are never sent to the
 * browser; a blank secret field keeps the stored value.
 */
final class HqIntegrationsController extends Controller
{
    public function __construct(private readonly ProviderCatalog $catalog, private readonly IntegrationManager $integrations) {}

    public function index(): Response
    {
        Gate::authorize('hq.integrations');
        $settings = IntegrationSetting::query()->get()->keyBy('provider');
        $health = MessageLog::query()->where('created_at', '>=', now()->subDay())
            ->selectRaw("provider_key, count(*) as total, sum(case when status = 'failed' then 1 else 0 end) as failed")
            ->groupBy('provider_key')->get()->keyBy('provider_key');

        $categories = array_map(fn (IntegrationCategory $category): array => [
            'key' => $category->value,
            'label' => $category->label(),
            'providers' => array_values(array_map(function (ProviderDefinition $p) use ($settings, $health): array {
                /** @var IntegrationSetting|null $s */
                $s = $settings->get($p->key);
                $credentials = $s->credentials ?? [];
                $h = $health->get($p->key);

                return [
                    'key' => $p->key,
                    'name' => $p->name,
                    'south_african' => $p->southAfrican,
                    'docs_url' => $p->docsUrl,
                    'setup_steps' => $p->setupSteps,
                    'live_test_sprint' => $p->liveTestSprint,
                    'can_send_test' => isset(MessageRouter::SENDERS[$p->key]),
                    'fields' => array_map(fn (ProviderField $f): array => [
                        'key' => $f->key,
                        'label' => $f->label,
                        'secret' => $f->secret,
                        'required' => $f->required,
                        'help' => $f->help,
                        // Secrets never leave the server: only whether one is stored.
                        'value' => $f->secret ? null : ($credentials[$f->key] ?? ''),
                        'is_set' => trim((string) ($credentials[$f->key] ?? '')) !== '',
                    ], $p->fields),
                    'status' => match (true) {
                        $s === null => 'not_set_up',
                        $s->is_primary && $s->enabled => 'primary',
                        $s->enabled => 'enabled',
                        default => 'configured',
                    },
                    'mode' => $s->mode ?? 'test',
                    'last_test' => $s?->last_tested_at !== null ? ['ok' => $s->last_test_ok, 'message' => $s->last_test_message, 'at' => $s->last_tested_at->toIso8601String()] : null,
                    'health' => $h !== null && (int) $h->getAttribute('total') > 0 ? [
                        'total' => (int) $h->getAttribute('total'),
                        'rate' => round(100 * ((int) $h->getAttribute('total') - (int) $h->getAttribute('failed')) / (int) $h->getAttribute('total'), 1),
                    ] : null,
                ];
            }, $this->catalog->inCategory($category))),
        ], IntegrationCategory::cases());

        return Inertia::render('hq/Integrations', ['categories' => $categories]);
    }

    public function update(Request $request, string $provider): RedirectResponse
    {
        Gate::authorize('hq.integrations');
        $definition = $this->definition($provider);
        $rules = ['enabled' => ['required', 'boolean'], 'mode' => ['required', 'in:test,live']];
        foreach ($definition->fields as $field) {
            $rules["values.{$field->key}"] = ['nullable', 'string', 'max:20000'];
        }
        $data = $request->validate($rules);

        $this->integrations->save($provider, (array) ($data['values'] ?? []), (bool) $data['enabled'], $this->user($request), $data['mode']);
        $this->audit($request, $provider, 'saved', ['enabled' => (bool) $data['enabled'], 'mode' => $data['mode'], 'fields' => array_keys(array_filter((array) ($data['values'] ?? []), fn ($v) => $v !== null && $v !== ''))]);

        return back()->with('status', "{$definition->name} settings saved.");
    }

    public function test(Request $request, string $provider): RedirectResponse
    {
        Gate::authorize('hq.integrations');
        $definition = $this->definition($provider);
        $result = $this->integrations->test($provider);
        $this->audit($request, $provider, 'tested', ['ok' => $result->ok]);

        return back()->with($result->ok ? 'status' : 'error', "{$definition->name}: {$result->message}");
    }

    public function primary(Request $request, string $provider): RedirectResponse
    {
        Gate::authorize('hq.integrations');
        $definition = $this->definition($provider);
        $setting = IntegrationSetting::query()->where('provider', $provider)->first();

        if ($setting === null || ! $setting->enabled || $setting->last_test_ok !== true) {
            throw ValidationException::withMessages(['provider' => "Enable {$definition->name} and pass Test connection before making it primary."]);
        }

        $this->integrations->makePrimary($provider);
        $this->audit($request, $provider, 'made_primary', ['category' => $definition->category->value]);

        return back()->with('status', "{$definition->name} is now the primary {$definition->category->label()} provider.");
    }

    /** Sends a real test message to a number or address the admin enters. */
    public function sendTest(Request $request, string $provider, MessageRouter $router): JsonResponse
    {
        Gate::authorize('hq.integrations');
        $definition = $this->definition($provider);
        abort_unless(isset(MessageRouter::SENDERS[$provider]), 422, "{$definition->name} has no test message yet.");
        $data = $request->validate(['to' => ['required', 'string', 'max:191']]);

        $to = OtpService::normaliseDestination($data['to']);
        $isEmail = $definition->category === IntegrationCategory::Email;
        if ($to === null || str_contains($to, '@') !== $isEmail) {
            throw ValidationException::withMessages(['to' => $isEmail ? 'Enter an email address.' : 'Enter a mobile number.']);
        }

        $log = $router->send(new OutboundMessage(
            channel: $definition->category,
            to: $to,
            text: 'This is a test message from Lumora HQ. If you received it, '.$definition->name.' is working.',
            purpose: 'test',
            subject: 'Lumora HQ test message',
        ), $provider);
        $this->audit($request, $provider, 'test_message_sent', ['to' => $log->destination_masked]);

        return response()->json($this->presentLog($log->refresh()));
    }

    public function messageStatus(MessageLog $log): JsonResponse
    {
        Gate::authorize('hq.integrations');

        return response()->json($this->presentLog($log));
    }

    /** @return array<string, mixed> */
    private function presentLog(MessageLog $log): array
    {
        return [
            'id' => $log->id,
            'status' => $log->status->value,
            'reached' => $log->status->reached(),
            'final' => $log->status->reached() || $log->status === MessageStatus::Failed,
            'error' => $log->error,
            'to' => $log->destination_masked,
        ];
    }

    private function definition(string $provider): ProviderDefinition
    {
        abort_unless($this->catalog->has($provider), 404);

        return $this->catalog->get($provider);
    }

    /** @param  array<string, mixed>  $properties */
    private function audit(Request $request, string $provider, string $event, array $properties): void
    {
        activity('integrations')->causedBy($this->user($request))->withProperties(['provider' => $provider] + $properties)->event($event)->log("Integration {$event}: {$provider}");
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
