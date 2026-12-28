<?php

namespace App\Providers;

use App\Domain\Access\Role;
use App\Domain\Ai\AiGateway;
use App\Domain\Assessment\AssessmentFinished;
use App\Domain\Avatar\AvatarService;
use App\Domain\Billing\Gateways\PayFastGateway;
use App\Domain\Billing\Gateways\PaystackGateway;
use App\Domain\Billing\Gateways\PayUGateway;
use App\Domain\Billing\Gateways\YocoGateway;
use App\Domain\Billing\Stores\AppStoreClient;
use App\Domain\Billing\Stores\GooglePlayClient;
use App\Domain\Careers\Video\HeyGenPresenter;
use App\Domain\Coach\CoachSessionFinished;
use App\Domain\Discovery\ImageGenerator;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Integrations\ProviderCatalog;
use App\Domain\Integrations\Testers\AzureSpeechTester;
use App\Domain\Integrations\Testers\BackupGatewayTester;
use App\Domain\Integrations\Testers\GoogleSpeechTester;
use App\Domain\Integrations\Testers\LiveKitTester;
use App\Domain\Integrations\Testers\S3Tester;
use App\Domain\Lum\ChunkIndexer;
use App\Domain\Mastery\MasteryService;
use App\Domain\Messaging\MessageRouter;
use App\Domain\Plan\RevisionPlanner;
use App\Domain\Progress\LearningDays;
use App\Models\AssessmentAttempt;
use App\Models\CoachSession;
use App\Models\ContentItem;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ProviderCatalog::class);
        $this->app->singleton(IntegrationManager::class);
        $this->app->scoped(AvatarService::class);
        $this->app->singleton(MessageRouter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        // Sign-in, sign-up and code endpoints: tighter, per IP.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by('auth:'.$request->ip()));

        // Provider webhooks can burst; signatures are checked in the controller.
        // Lum AI (§5.5): 10 messages a minute per learner, and 60 per network address (shared school Wi-Fi).
        RateLimiter::for('lum', function (Request $request): array {
            // The learner may not be bound yet when throttling runs: use the uuid from the path either way.
            $learner = $request->route('learner');
            $key = $learner instanceof LearnerProfile ? $learner->uuid : (is_string($learner) ? $learner : (string) $request->user()?->id);

            return [Limit::perMinute(10)->by('lum:'.$key), Limit::perMinute(60)->by('lum-ip:'.$request->ip())];
        });
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(600)->by('webhook:'.$request->ip()));

        // Passwords: at least 10 characters, no composition rules, not found in known breaches.
        Password::defaults(function (): Password {
            $rule = Password::min(10)->max(128);

            return config('lumora.check_breached_passwords') ? $rule->uncompromised() : $rule;
        });

        // Sprint 4D: mastery follows coaching and tests.
        // Lum AI's passages follow publishing (Sprint 5C).
        ContentItem::saved(function (ContentItem $item): void {
            if ($item->wasChanged(['status', 'published_version_id']) || $item->wasRecentlyCreated) {
                app(ChunkIndexer::class)->index($item);
            }
        });
        Event::listen(CoachSessionFinished::class, function (CoachSessionFinished $e): void {
            $session = CoachSession::query()->with('topic')->find($e->sessionId);
            $learner = $session !== null ? LearnerProfile::query()->find($session->learner_profile_id) : null;
            if ($session === null || $learner === null || ($session->summary['answered'] ?? 0) === 0) {
                return;
            }
            app(LearningDays::class)->completed($learner->id, $session->finished_at);
            $mastery = app(MasteryService::class);
            $mastery->afterCoaching($learner, $session->topic);
            $mastery->badge($learner, 'first_session');
        });
        Event::listen(AssessmentFinished::class, function (AssessmentFinished $e): void {
            $attempt = AssessmentAttempt::query()->find($e->attemptId);
            if ($attempt !== null) {
                app(LearningDays::class)->completed($attempt->learner_profile_id, $attempt->finished_at);
                app(MasteryService::class)->afterAssessment($attempt);
                app(RevisionPlanner::class)->afterResults($attempt->learner_profile_id); // Sprint 18C
            }
        });

        // HQ console areas by role.
        $admin = fn (User $user): bool => $user->hasRole(Role::HqAdmin->value);
        Gate::define('hq.integrations', $admin);
        Gate::define('hq.staff', $admin);
        Gate::define('hq.settings', $admin);
        Gate::define('hq.plans', $admin);
        Gate::define('hq.grants', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::Support->value]));
        Gate::define('hq.payments', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::Support->value]));
        Gate::define('hq.refunds', fn (User $user): bool => $user->hasRole(Role::HqAdmin->value));
        Gate::define('hq.families', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::Support->value]));
        Gate::define('hq.curriculum', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::ContentEditor->value]));
        Gate::define('hq.content', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::ContentEditor->value, Role::ContentReviewer->value]));
        Gate::define('hq.content.edit', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::ContentEditor->value]));
        Gate::define('hq.ai', $admin);
        Gate::define('hq.safety', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::Support->value]));
        Gate::define('hq.insights', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::Support->value]));
        Gate::define('hq.schools', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::Support->value]));
        // Sprint 16B: teacher vetting sees ID and police clearance documents.
        Gate::define('hq.teachers', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::Support->value]));
        Gate::define('hq.partners', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::Support->value])); // Sprint 21A
        Gate::define('hq.languages', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::ContentEditor->value, Role::ContentReviewer->value])); // Sprint 24A
        Gate::define('hq.growth.edit', $admin); // Sprint 24B: campaigns
        Gate::define('hq.sponsors', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::Support->value])); // Sprint 22B
        Gate::define('hq.sponsors.edit', fn (User $user): bool => $user->hasRole(Role::HqAdmin->value));
        Gate::define('hq.audit', fn (User $user): bool => $user->hasAnyRole([Role::HqAdmin->value, Role::Support->value]));

        // Live connection tests for the messaging providers used from Sprint 1.
        $integrations = $this->app->make(IntegrationManager::class);
        foreach (MessageRouter::SENDERS as $provider => $sender) {
            $integrations->registerTester($provider, $sender);
        }

        // Sprint 2: payments, speech and storage.
        $integrations->registerTester('payfast', PayFastGateway::class);
        $integrations->registerTester('paystack', PaystackGateway::class);
        $integrations->registerTester('app_store', AppStoreClient::class);
        $integrations->registerTester('google_play', GooglePlayClient::class);
        foreach (AiGateway::PROVIDERS as $provider => $class) {
            $integrations->registerTester($provider, $class);
        }
        $integrations->registerTester('yoco', YocoGateway::class);
        $integrations->registerTester('payu', PayUGateway::class);
        foreach (['ozow', 'peach'] as $backup) {
            $integrations->registerTester($backup, BackupGatewayTester::class);
        }
        $integrations->registerTester('azure_speech', AzureSpeechTester::class);
        $integrations->registerTester('google_speech', GoogleSpeechTester::class);
        $integrations->registerTester('s3', S3Tester::class);
        $integrations->registerTester('livekit', LiveKitTester::class);
        $integrations->registerTester('openai_images', ImageGenerator::class);
        $integrations->registerTester('gemini_images', ImageGenerator::class);
        $integrations->registerTester('heygen', HeyGenPresenter::class);
        $integrations->registerTester('s3_compatible', S3Tester::class);
    }
}
