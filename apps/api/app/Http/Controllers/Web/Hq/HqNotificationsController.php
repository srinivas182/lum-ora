<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Integrations\IntegrationManager;
use App\Domain\Notifications\Notifier;
use App\Domain\Notifications\WebPush;
use App\Http\Controllers\Controller;
use App\Models\IntegrationSetting;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Notifications (Sprint 6C): message types and their default channels,
 * WhatsApp template names with their approval status from Meta, web push
 * keys, and the last 7 days of delivery.
 */
final class HqNotificationsController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('hq.settings');
        $since = now()->subDays(7);

        return Inertia::render('hq/Notifications', [
            'types' => DB::table('notification_types')->orderBy('audience')->orderBy('key')->get()->map(fn (object $t): array => [
                'key' => $t->key, 'audience' => $t->audience, 'label' => $t->label, 'description' => $t->description,
                'channels' => json_decode((string) $t->channels, true), 'defaults' => json_decode((string) $t->defaults, true),
                'urgent' => (bool) $t->urgent, 'can_opt_out' => (bool) $t->can_opt_out, 'active' => (bool) $t->active,
                'templates' => json_decode((string) ($t->templates ?? '{}'), true) ?: (object) [],
            ]),
            'delivery' => DB::table('notifications')->where('created_at', '>=', $since)->selectRaw('channel, status, count(*) as n')->groupBy('channel', 'status')->get(),
            'push' => [
                'expo' => IntegrationSetting::query()->where('provider', 'expo_push')->where('enabled', true)->exists(),
                'web' => IntegrationSetting::query()->where('provider', 'web_push')->where('enabled', true)->exists(),
                'devices' => DB::table('push_tokens')->selectRaw('platform, count(*) as n')->groupBy('platform')->pluck('n', 'platform'),
            ],
            'whatsapp' => IntegrationSetting::query()->where('provider', 'whatsapp_cloud')->where('enabled', true)->exists(),
        ]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        Gate::authorize('hq.settings');
        $type = DB::table('notification_types')->where('key', $key)->first();
        abort_if($type === null, 404);
        $allowed = (array) json_decode((string) $type->channels, true);
        $data = $request->validate([
            'defaults' => ['array'], 'defaults.*' => [Rule::in($allowed)],
            'active' => ['boolean'],
            'templates' => ['array'],
            'templates.*.name' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9_]+$/'],
            'templates.*.code' => ['nullable', 'string', 'max:10'],
        ]);
        $templates = (array) json_decode((string) ($type->templates ?? '{}'), true);
        foreach ((array) ($data['templates'] ?? []) as $language => $t) {
            if (! in_array($language, ['en', 'zu'], true)) {
                continue;
            }
            $name = $t['name'] ?? null;
            $templates[$language] = $name ? ['name' => $name, 'code' => $t['code'] ?? ($language === 'zu' ? 'zu' : 'en'), 'status' => ($templates[$language]['name'] ?? null) === $name ? ($templates[$language]['status'] ?? 'UNKNOWN') : 'UNKNOWN'] : null;
        }
        // Safety alerts always stay on every channel.
        $defaults = $type->can_opt_out ? array_values(array_intersect($allowed, (array) ($data['defaults'] ?? []))) : $allowed;
        DB::table('notification_types')->where('key', $key)->update([
            'defaults' => json_encode($defaults), 'active' => $type->urgent ? true : (bool) ($data['active'] ?? $type->active),
            'templates' => json_encode(array_filter($templates)), 'updated_at' => now(),
        ]);
        activity('notifications')->causedBy($request->user())->event('type_updated')->withProperties(['type' => $key] + $data)->log('Notification type updated');

        return back()->with('success', 'Saved.');
    }

    /** Reads each template's approval status from Meta (needs the WhatsApp business account ID). */
    public function refreshTemplates(IntegrationManager $integrations, HttpFactory $http): RedirectResponse
    {
        Gate::authorize('hq.settings');
        $c = $integrations->credentials('whatsapp_cloud');
        if (empty($c['business_account_id']) || empty($c['access_token'])) {
            return back()->with('error', 'Add the WhatsApp business account ID and token in Integrations first.');
        }
        $response = $http->withToken((string) $c['access_token'])->timeout(20)
            ->get('https://graph.facebook.com/v21.0/'.$c['business_account_id'].'/message_templates', ['fields' => 'name,language,status', 'limit' => 200]);
        if ($response->failed()) {
            return back()->with('error', 'Meta did not answer: '.$response->status());
        }
        $status = collect((array) $response->json('data'))->mapWithKeys(fn ($t): array => [($t['name'] ?? '').'|'.($t['language'] ?? '') => (string) ($t['status'] ?? 'UNKNOWN')]);
        foreach (DB::table('notification_types')->whereNotNull('templates')->get() as $type) {
            $templates = (array) json_decode((string) $type->templates, true);
            foreach ($templates as $language => $t) {
                if (is_array($t)) {
                    $templates[$language]['status'] = $status[$t['name'].'|'.$t['code']] ?? 'NOT FOUND';
                }
            }
            DB::table('notification_types')->where('key', $type->key)->update(['templates' => json_encode($templates), 'updated_at' => now()]);
        }

        return back()->with('success', 'Template status refreshed from Meta.');
    }

    /** Creates a VAPID key pair for website push and saves it in Integrations (switched on). */
    public function generateVapid(Request $request, IntegrationManager $integrations): RedirectResponse
    {
        Gate::authorize('hq.integrations');
        $keys = WebPush::generateVapidKeys();
        $integrations->save('web_push', $keys + ['subject' => 'mailto:'.($request->user()->email ?? 'hq@lumora.co.za')], true, $request->user(), 'live');
        DB::table('push_tokens')->where('platform', 'web')->delete(); // old browser subscriptions can't be used with new keys
        activity('integrations')->causedBy($request->user())->event('vapid_generated')->log('Web push keys generated');

        return back()->with('success', 'Web push keys created. Browsers will ask again to allow notifications.');
    }

    /** Sends a test notification to the signed-in admin's devices and e-mail. */
    public function test(Request $request, Notifier $notifier): RedirectResponse
    {
        Gate::authorize('hq.settings');
        $user = $request->user();
        abort_if($user === null, 401);
        $notifier->send($user, 'payment_reminder', ['title' => 'Lumora test notification', 'body' => 'If you can read this, notifications are working.', 'url' => '/hq/notifications']);

        return back()->with('success', 'Test sent to your devices and e-mail (unless it is quiet hours for you).');
    }
}
