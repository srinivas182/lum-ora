<?php

use App\Http\Controllers\Api\V1\AppConfigController;
use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Billing\BillingController;
use App\Http\Controllers\Api\V1\Billing\PaymentWebhookController;
use App\Http\Controllers\Api\V1\Billing\StoreController;
use App\Http\Controllers\Api\V1\Billing\StoreWebhookController;
use App\Http\Controllers\Api\V1\CurriculumController;
use App\Http\Controllers\Api\V1\Family\AccountController;
use App\Http\Controllers\Api\V1\Family\ConsentController;
use App\Http\Controllers\Api\V1\Family\DataExportController;
use App\Http\Controllers\Api\V1\Family\LearnerController;
use App\Http\Controllers\Api\V1\Family\OwnLoginController;
use App\Http\Controllers\Api\V1\Learning\ApsController;
use App\Http\Controllers\Api\V1\Learning\AskTeacherController;
use App\Http\Controllers\Api\V1\Learning\AssessmentController;
use App\Http\Controllers\Api\V1\Learning\AvatarController;
use App\Http\Controllers\Api\V1\Learning\BursariesController;
use App\Http\Controllers\Api\V1\Learning\CalendarController;
use App\Http\Controllers\Api\V1\Learning\CareersController;
use App\Http\Controllers\Api\V1\Learning\CoachController;
use App\Http\Controllers\Api\V1\Learning\CompetitionController;
use App\Http\Controllers\Api\V1\Learning\CvController;
use App\Http\Controllers\Api\V1\Learning\DiscoveryController;
use App\Http\Controllers\Api\V1\Learning\ExamController;
use App\Http\Controllers\Api\V1\Learning\GamesController;
use App\Http\Controllers\Api\V1\Learning\HelpNowController;
use App\Http\Controllers\Api\V1\Learning\HomeController;
use App\Http\Controllers\Api\V1\Learning\LearningPlanController;
use App\Http\Controllers\Api\V1\Learning\LessonController;
use App\Http\Controllers\Api\V1\Learning\LumController;
use App\Http\Controllers\Api\V1\Learning\MasteryController;
use App\Http\Controllers\Api\V1\Learning\MentorController;
use App\Http\Controllers\Api\V1\Learning\OnboardingController;
use App\Http\Controllers\Api\V1\Learning\OpportunityController;
use App\Http\Controllers\Api\V1\Learning\PlacementController;
use App\Http\Controllers\Api\V1\Learning\PortfolioController;
use App\Http\Controllers\Api\V1\Learning\RevisionController;
use App\Http\Controllers\Api\V1\Learning\SimulationsController;
use App\Http\Controllers\Api\V1\Learning\SparkCardsController;
use App\Http\Controllers\Api\V1\Learning\SpeechController;
use App\Http\Controllers\Api\V1\Learning\StrengthMapController;
use App\Http\Controllers\Api\V1\Learning\SubjectGuideController;
use App\Http\Controllers\Api\V1\Learning\SubjectsController;
use App\Http\Controllers\Api\V1\Learning\WorkbenchController;
use App\Http\Controllers\Api\V1\LiveKitWebhookController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\NotificationsController;
use App\Http\Controllers\Api\V1\ParentController;
use App\Http\Controllers\Api\V1\PlanController;
use App\Http\Controllers\Api\V1\PublicController;
use App\Http\Controllers\Api\V1\SchoolLinkController;
use App\Http\Controllers\Api\V1\TeacherController;
use App\Http\Controllers\Api\V1\WalletController;
use App\Http\Controllers\Api\V1\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::middleware('throttle:api')->group(function (): void {
        Route::get('meta', MetaController::class)->name('meta');
        Route::get('app-config', AppConfigController::class)->name('app-config');
        Route::get('curriculum/phases', [CurriculumController::class, 'phases'])->name('curriculum.phases');
        Route::get('curriculum/grades/{grade:code}/subjects', [CurriculumController::class, 'subjects'])->name('curriculum.subjects');
        Route::get('parent-invitations/{token}', [PublicController::class, 'invitation'])->name('parent-invitations.show');
        Route::get('consent-texts', [PublicController::class, 'consentTexts'])->name('consent-texts');
        Route::get('plans', [PlanController::class, 'index'])->name('plans');
    });

    // Sign-up, sign-in and public forms (Sprint 1A/1B): tighter per-IP limit.
    Route::middleware('throttle:auth')->group(function (): void {
        Route::prefix('auth')->name('auth.')->group(function (): void {
            Route::post('otp/request', [OtpController::class, 'store'])->name('otp.request');
            Route::post('otp/resend', [OtpController::class, 'resend'])->name('otp.resend');
            Route::post('otp/verify', [OtpController::class, 'verify'])->name('otp.verify');
            Route::post('register', [SessionController::class, 'register'])->name('register');
            Route::post('login', [SessionController::class, 'login'])->name('login');
            Route::post('password/reset', [SessionController::class, 'resetPassword'])->name('password.reset');
        });
        Route::post('waitlist', [PublicController::class, 'waitlist'])->name('waitlist');
        Route::post('parent-invitations', [PublicController::class, 'invite'])->name('parent-invitations.store');
    });

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
        Route::get('auth/me', [SessionController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [SessionController::class, 'logout'])->name('auth.logout');

        // Parent PIN and devices.
        Route::post('me/pin', [AccountController::class, 'setPin'])->name('me.pin');
        Route::post('me/pin/verify', [AccountController::class, 'verifyPin'])->name('me.pin.verify');
        Route::post('me/pin/forgot', [AccountController::class, 'forgotPin'])->middleware('throttle:auth')->name('me.pin.forgot');
        Route::get('me/devices', [AccountController::class, 'devices'])->name('me.devices');
        Route::get('parent/dashboard', [ParentController::class, 'family'])->name('parent.dashboard');
        Route::post('approvals/{approval}', [ParentController::class, 'decide'])->whereUuid('approval')->name('approvals.decide');
        Route::get('learners/{learner}/dashboard', [ParentController::class, 'child'])->name('learners.dashboard');
        Route::put('learners/{learner}/controls', [ParentController::class, 'controls'])->name('learners.controls');
        Route::post('learners/{learner}/approvals', [ParentController::class, 'request'])->name('learners.approvals.store');
        Route::get('me/notification-preferences', [NotificationsController::class, 'preferences'])->name('me.notifications.preferences');
        Route::put('me/notification-preferences', [NotificationsController::class, 'updatePreferences'])->name('me.notifications.preferences.update');
        Route::post('me/push-tokens', [NotificationsController::class, 'registerDevice'])->name('me.push-tokens.store');
        Route::delete('me/push-tokens', [NotificationsController::class, 'forgetDevice'])->name('me.push-tokens.destroy');
        Route::get('me/notifications', [NotificationsController::class, 'index'])->name('me.notifications');
        Route::post('me/notifications/read', [NotificationsController::class, 'markRead'])->name('me.notifications.read');
        Route::delete('me/devices/{device}', [AccountController::class, 'revokeDevice'])->whereNumber('device')->name('me.devices.destroy');

        // Children (Sprint 1B).
        Route::get('learners', [LearnerController::class, 'index'])->name('learners.index');
        Route::post('learners', [LearnerController::class, 'store'])->name('learners.store');
        Route::get('learners/{learner}', [LearnerController::class, 'show'])->name('learners.show');
        Route::patch('learners/{learner}', [LearnerController::class, 'update'])->name('learners.update');
        Route::delete('learners/{learner}', [LearnerController::class, 'destroy'])->name('learners.destroy');
        Route::post('learners/{learner}/restore', [LearnerController::class, 'restore'])->withTrashed()->name('learners.restore');
        Route::post('learners/{learner}/session', [LearnerController::class, 'session'])->name('learners.session');

        Route::post('learners/{learner}/login', [OwnLoginController::class, 'store'])->name('learners.login.store');
        Route::post('learners/{learner}/login/confirm', [OwnLoginController::class, 'confirm'])->name('learners.login.confirm');
        Route::delete('learners/{learner}/login', [OwnLoginController::class, 'destroy'])->name('learners.login.destroy');

        Route::get('learners/{learner}/consents', [ConsentController::class, 'index'])->name('learners.consents.index');
        Route::post('learners/{learner}/consents', [ConsentController::class, 'store'])->name('learners.consents.store');
        Route::get('learners/{learner}/consents/history', [ConsentController::class, 'history'])->name('learners.consents.history');

        Route::get('learners/{learner}/data-exports', [DataExportController::class, 'index'])->name('learners.exports.index');
        Route::post('learners/{learner}/data-exports', [DataExportController::class, 'store'])->name('learners.exports.store');
        Route::get('learners/{learner}/data-exports/{export}/download', [DataExportController::class, 'download'])->name('learners.exports.download');
        Route::post('learners/{learner}/data-exports/{export}/link', [DataExportController::class, 'link'])->name('learners.exports.link');

        // Avatar (Sprint 2): the parent, the child's own session or a teen's own login.
        Route::get('learners/{learner}/subjects', [SubjectsController::class, 'index'])->name('learners.subjects.index');
        Route::put('learners/{learner}/subjects', [SubjectsController::class, 'update'])->name('learners.subjects.update');
        Route::get('learners/{learner}/subjects/{subject}/topics', [SubjectsController::class, 'topics'])->name('learners.subjects.topics');
        Route::get('learners/{learner}/topics/{topic:uuid}', [SubjectsController::class, 'topic'])->withoutScopedBindings()->name('learners.topics.show');

        Route::get('learners/{learner}/topics/{topic:uuid}/lesson', [LessonController::class, 'show'])->withoutScopedBindings()->name('learners.topics.lesson');
        Route::post('learners/{learner}/content/{item:uuid}/report', [LessonController::class, 'report'])->withoutScopedBindings()->middleware('throttle:30,1')->name('learners.content.report');

        Route::get('learners/{learner}/speech', [SpeechController::class, 'show'])->middleware('throttle:120,1')->name('learners.speech');
        Route::get('learners/{learner}/mastery', [MasteryController::class, 'show'])->name('learners.mastery');
        Route::post('learners/{learner}/badges/seen', [MasteryController::class, 'badgesSeen'])->name('learners.badges.seen');
        Route::get('learners/{learner}/portfolio', [PortfolioController::class, 'show'])->name('learners.portfolio');
        Route::get('learners/{learner}/games', [GamesController::class, 'index'])->name('learners.games');
        Route::post('learners/{learner}/games/{game}/plays', [GamesController::class, 'play'])->whereIn('game', ['sounds', 'counting', 'shapes', 'songs'])->middleware(['throttle:60,1', 'learning.time'])->name('learners.games.play');
        Route::get('learners/{learner}/school', [SchoolLinkController::class, 'show'])->name('learners.school');
        Route::post('learners/{learner}/school/lookup', [SchoolLinkController::class, 'lookup'])->middleware('throttle:10,1')->name('learners.school.lookup');
        Route::post('learners/{learner}/school', [SchoolLinkController::class, 'link'])->middleware('throttle:10,1')->name('learners.school.link');
        Route::delete('learners/{learner}/school', [SchoolLinkController::class, 'leave'])->name('learners.school.leave');
        Route::get('learners/{learner}/celebrations', [PortfolioController::class, 'celebrations'])->name('learners.celebrations');
        Route::get('learners/{learner}/plan', [LearningPlanController::class, 'show'])->name('learners.plan.show');
        Route::get('learners/{learner}/home', [HomeController::class, 'show'])->name('learners.home.show');
        Route::put('learners/{learner}/home', [HomeController::class, 'update'])->name('learners.home.update');
        Route::get('learners/{learner}/calendar', [CalendarController::class, 'show'])->name('learners.calendar.show');
        Route::get('learners/{learner}/strength-map', [StrengthMapController::class, 'show'])->name('learners.strengths.show');
        Route::delete('learners/{learner}/strength-map', [StrengthMapController::class, 'destroy'])->name('learners.strengths.reset');
        Route::get('learners/{learner}/discovery', [DiscoveryController::class, 'index'])->name('learners.discovery.index');
        Route::get('learners/{learner}/skills', [WorkbenchController::class, 'skills'])->name('learners.skills.index');
        Route::get('learners/{learner}/challenges/{challenge:uuid}', [WorkbenchController::class, 'show'])->withoutScopedBindings()->name('learners.challenges.show');
        Route::post('learners/{learner}/challenges/{challenge:uuid}/attempts', [WorkbenchController::class, 'start'])->withoutScopedBindings()->middleware('learning.time')->name('learners.challenges.start');
        Route::put('learners/{learner}/challenge-attempts/{attempt:uuid}', [WorkbenchController::class, 'save'])->withoutScopedBindings()->middleware(['throttle:120,1', 'learning.time'])->name('learners.challenges.save');
        Route::post('learners/{learner}/challenge-attempts/{attempt:uuid}/test', [WorkbenchController::class, 'test'])->withoutScopedBindings()->middleware(['throttle:60,1', 'learning.time'])->name('learners.challenges.test');
        Route::post('learners/{learner}/challenge-attempts/{attempt:uuid}/hint', [WorkbenchController::class, 'hint'])->withoutScopedBindings()->name('learners.challenges.hint');
        Route::post('learners/{learner}/challenge-attempts/{attempt:uuid}/evidence', [WorkbenchController::class, 'upload'])->withoutScopedBindings()->middleware(['throttle:20,1', 'learning.time'])->name('learners.challenges.evidence.store');
        Route::get('learners/{learner}/challenge-attempts/{attempt:uuid}/evidence', [WorkbenchController::class, 'evidence'])->withoutScopedBindings()->name('learners.challenges.evidence.index');
        Route::delete('learners/{learner}/evidence/{evidence:uuid}', [WorkbenchController::class, 'removeEvidence'])->withoutScopedBindings()->name('learners.evidence.destroy');
        Route::get('learners/{learner}/evidence/{evidence:uuid}', [WorkbenchController::class, 'file'])->withoutScopedBindings()->name('learners.evidence.show');
        Route::get('learners/{learner}/careers', [CareersController::class, 'index'])->name('learners.careers.index');
        Route::get('learners/{learner}/careers/{career:slug}', [CareersController::class, 'show'])->withoutScopedBindings()->name('learners.careers.show');
        Route::get('learners/{learner}/aps', [ApsController::class, 'show'])->name('learners.aps');
        // Sprint 16B: a teacher's own application.
        Route::get('teacher/profile', [TeacherController::class, 'show'])->name('teacher.profile');
        Route::put('teacher/profile', [TeacherController::class, 'save'])->middleware('throttle:30,1')->name('teacher.profile.save');
        Route::post('teacher/documents/{kind}', [TeacherController::class, 'upload'])->where('kind', '[a-z_]+')->middleware('throttle:20,1')->name('teacher.documents');
        Route::post('teacher/submit', [TeacherController::class, 'submit'])->name('teacher.submit');
        // Sprint 17A: Ask a Teacher.
        Route::match(['get', 'put'], 'teacher/availability', [TeacherController::class, 'availability'])->name('teacher.availability');
        Route::get('teacher/lessons', [TeacherController::class, 'lessons'])->name('teacher.lessons');
        Route::post('teacher/lessons/{lesson:uuid}/cancel', [TeacherController::class, 'cancelLesson'])->name('teacher.lessons.cancel');
        Route::post('teacher/lessons/{lesson:uuid}/join', [TeacherController::class, 'join'])->middleware('throttle:30,1')->name('teacher.lessons.join');
        Route::get('teacher/lessons/{lesson:uuid}/recording', [TeacherController::class, 'recording'])->name('teacher.lessons.recording');
        Route::match(['get', 'put'], 'teacher/duty', [TeacherController::class, 'duty'])->name('teacher.duty');
        Route::post('teacher/help-requests/{helpRequest:uuid}/accept', [TeacherController::class, 'acceptHelp'])->middleware('throttle:30,1')->name('teacher.help.accept');
        Route::get('teacher/reviews', [TeacherController::class, 'reviews'])->name('teacher.reviews');
        Route::post('teacher/reviews/{review}/reply', [TeacherController::class, 'reply'])->whereNumber('review')->name('teacher.reviews.reply');
        Route::get('learners/{learner}/teachers', [AskTeacherController::class, 'index'])->name('learners.teachers');
        Route::get('learners/{learner}/teachers/{teacher}', [AskTeacherController::class, 'show'])->withoutScopedBindings()->whereNumber('teacher')->name('learners.teachers.show');
        Route::post('learners/{learner}/lessons', [AskTeacherController::class, 'book'])->middleware('throttle:20,1')->name('learners.lessons.book');
        Route::post('learners/{learner}/lessons/{lesson:uuid}/cancel', [AskTeacherController::class, 'cancel'])->withoutScopedBindings()->name('learners.lessons.cancel');
        Route::get('me/wallet', [WalletController::class, 'show'])->name('me.wallet');
        Route::post('me/wallet/topups', [WalletController::class, 'topUp'])->middleware('throttle:10,1')->name('me.wallet.topup');
        Route::post('learners/{learner}/lessons/{lesson:uuid}/dispute', [AskTeacherController::class, 'dispute'])->withoutScopedBindings()->name('learners.lessons.dispute');
        Route::post('learners/{learner}/lessons/{lesson:uuid}/join', [AskTeacherController::class, 'join'])->withoutScopedBindings()->middleware('throttle:30,1')->name('learners.lessons.join');
        Route::get('learners/{learner}/lessons/{lesson:uuid}/recording', [AskTeacherController::class, 'recording'])->withoutScopedBindings()->name('learners.lessons.recording');
        Route::post('learners/{learner}/lum/conversations/{conversation:uuid}/ask-teacher', [AskTeacherController::class, 'handoff'])->withoutScopedBindings()->middleware('throttle:10,1')->name('learners.lum.handoff');
        Route::get('learners/{learner}/help-now', [HelpNowController::class, 'show'])->name('learners.help');
        Route::post('learners/{learner}/help-now', [HelpNowController::class, 'ask'])->middleware('throttle:6,1')->name('learners.help.ask');
        Route::put('learners/{learner}/help-now/setting', [HelpNowController::class, 'setting'])->name('learners.help.setting');
        Route::get('learners/{learner}/help-now/{helpRequest:uuid}', [HelpNowController::class, 'poll'])->withoutScopedBindings()->name('learners.help.poll');
        Route::post('learners/{learner}/help-now/{helpRequest:uuid}/cancel', [HelpNowController::class, 'cancel'])->withoutScopedBindings()->name('learners.help.cancel');
        Route::post('learners/{learner}/lessons/{lesson:uuid}/review', [HelpNowController::class, 'review'])->withoutScopedBindings()->middleware('throttle:10,1')->name('learners.lessons.review');
        Route::get('teacher/earnings', [TeacherController::class, 'earnings'])->name('teacher.earnings');
        Route::put('teacher/bank', [TeacherController::class, 'bank'])->middleware('throttle:10,1')->name('teacher.bank');
        Route::get('learners/{learner}/bursaries', [BursariesController::class, 'index'])->name('learners.bursaries');
        Route::get('learners/{learner}/cv', [CvController::class, 'show'])->name('learners.cv');
        Route::put('learners/{learner}/cv', [CvController::class, 'save'])->middleware('throttle:30,1')->name('learners.cv.save');
        Route::get('learners/{learner}/cv/pdf', [CvController::class, 'pdf'])->middleware('throttle:20,1')->name('learners.cv.pdf');
        Route::post('learners/{learner}/cv/links', [CvController::class, 'createLink'])->middleware('throttle:10,1')->name('learners.cv.links.store');
        Route::delete('learners/{learner}/cv/links/{link}', [CvController::class, 'revokeLink'])->whereNumber('link')->name('learners.cv.links.destroy');
        Route::match(['post', 'delete'], 'learners/{learner}/bursaries/{bursary:slug}/save', [BursariesController::class, 'save'])->withoutScopedBindings()->name('learners.bursaries.save');
        Route::get('learners/{learner}/subject-guide', [SubjectGuideController::class, 'show'])->name('learners.subject-guide');
        Route::post('learners/{learner}/subject-guide/compare', [SubjectGuideController::class, 'compare'])->middleware('throttle:60,1')->name('learners.subject-guide.compare');
        Route::put('learners/{learner}/aps/marks', [ApsController::class, 'save'])->middleware('throttle:30,1')->name('learners.aps.marks');
        Route::get('learners/{learner}/simulations', [SimulationsController::class, 'index'])->name('learners.simulations.index');
        Route::get('learners/{learner}/simulations/{simulation:key}', [SimulationsController::class, 'show'])->withoutScopedBindings()->name('learners.simulations.show');
        Route::post('learners/{learner}/simulations/{simulation:key}/runs', [SimulationsController::class, 'start'])->withoutScopedBindings()->middleware(['learning.time'])->name('learners.simulations.start');
        Route::put('learners/{learner}/simulation-runs/{run:uuid}/scene', [SimulationsController::class, 'scene'])->withoutScopedBindings()->name('learners.simulations.scene');
        Route::post('learners/{learner}/simulation-runs/{run:uuid}/choices', [SimulationsController::class, 'choose'])->withoutScopedBindings()->middleware(['learning.time'])->name('learners.simulations.choose');
        Route::post('learners/{learner}/simulation-runs/{run:uuid}/say', [SimulationsController::class, 'say'])->withoutScopedBindings()->middleware(['throttle:lum', 'learning.time'])->name('learners.simulations.say');
        Route::post('learners/{learner}/simulation-runs/{run:uuid}/finish', [SimulationsController::class, 'finish'])->withoutScopedBindings()->name('learners.simulations.finish');
        Route::match(['post', 'delete'], 'learners/{learner}/careers/{career:slug}/save', [CareersController::class, 'save'])->withoutScopedBindings()->name('learners.careers.save');
        Route::get('learners/{learner}/helpers', [CareersController::class, 'helpers'])->name('learners.careers.helpers');
        Route::get('learners/{learner}/spark-cards', [SparkCardsController::class, 'index'])->name('learners.sparks.index');
        Route::post('learners/{learner}/spark-cards/{answer}', [SparkCardsController::class, 'answer'])->whereUuid('answer')->name('learners.sparks.answer');
        Route::post('learners/{learner}/discovery/{activity:uuid}/attempts', [DiscoveryController::class, 'start'])->withoutScopedBindings()->middleware('learning.time')->name('learners.discovery.start');
        Route::post('learners/{learner}/discovery/attempts/{attempt:uuid}/responses', [DiscoveryController::class, 'answer'])->withoutScopedBindings()->middleware(['throttle:120,1', 'learning.time'])->name('learners.discovery.answer');
        Route::post('learners/{learner}/discovery/attempts/{attempt:uuid}/finish', [DiscoveryController::class, 'finish'])->withoutScopedBindings()->name('learners.discovery.finish');
        Route::get('learners/{learner}/lum', [LumController::class, 'status'])->name('learners.lum.status');
        Route::post('learners/{learner}/lum/messages', [LumController::class, 'ask'])->middleware(['throttle:lum', 'learning.time'])->name('learners.lum.ask');
        Route::post('learners/{learner}/lum/transcribe', [LumController::class, 'transcribe'])->middleware(['throttle:lum', 'learning.time'])->name('learners.lum.transcribe');
        Route::get('learners/{learner}/lum/conversations', [LumController::class, 'index'])->name('learners.lum.index');
        Route::get('learners/{learner}/lum/conversations/{conversation:uuid}', [LumController::class, 'show'])->withoutScopedBindings()->name('learners.lum.show');
        Route::post('learners/{learner}/lum/explain', [LumController::class, 'explain'])->middleware(['throttle:lum', 'learning.time'])->name('learners.lum.explain');
        Route::post('learners/{learner}/lum/messages/{message:uuid}/report', [LumController::class, 'report'])->withoutScopedBindings()->name('learners.lum.report');
        Route::post('learners/{learner}/lum/messages/{message:uuid}/feedback', [LumController::class, 'feedback'])->withoutScopedBindings()->name('learners.lum.feedback');
        Route::post('learners/{learner}/lum/conversations/{conversation:uuid}/save', [LumController::class, 'save'])->withoutScopedBindings()->name('learners.lum.save');
        Route::put('learners/{learner}/weekly-goal', [CalendarController::class, 'update'])->name('learners.weekly-goal.update');
        Route::post('learners/{learner}/topics/{topic:uuid}/coach', [CoachController::class, 'start'])->withoutScopedBindings()->middleware('learning.time')->name('learners.coach.start');
        Route::get('learners/{learner}/topics/{topic:uuid}/assessment', [AssessmentController::class, 'options'])->withoutScopedBindings()->name('learners.assessments.options');
        Route::post('learners/{learner}/topics/{topic:uuid}/assessments', [AssessmentController::class, 'start'])->withoutScopedBindings()->middleware('learning.time')->name('learners.assessments.start');
        Route::get('learners/{learner}/assessments', [AssessmentController::class, 'index'])->name('learners.assessments.index');
        Route::get('learners/{learner}/assessments/{attempt:uuid}', [AssessmentController::class, 'show'])->withoutScopedBindings()->name('learners.assessments.show');
        Route::post('learners/{learner}/assessments/{attempt:uuid}/responses', [AssessmentController::class, 'respond'])->withoutScopedBindings()->middleware('throttle:120,1')->name('learners.assessments.respond');
        Route::get('learners/{learner}/exams', [ExamController::class, 'index'])->name('learners.exams');
        Route::get('learners/{learner}/exams/topics', [ExamController::class, 'topics'])->name('learners.exams.topics');
        Route::post('learners/{learner}/exams', [ExamController::class, 'start'])->middleware(['throttle:10,1', 'learning.time'])->name('learners.exams.start');
        Route::get('learners/{learner}/exams/{exam:uuid}', [ExamController::class, 'show'])->withoutScopedBindings()->name('learners.exams.show');
        Route::post('learners/{learner}/exams/{exam:uuid}/responses', [ExamController::class, 'respond'])->withoutScopedBindings()->middleware('throttle:120,1')->name('learners.exams.respond');
        Route::post('learners/{learner}/exams/{exam:uuid}/pause', [ExamController::class, 'pause'])->withoutScopedBindings()->name('learners.exams.pause');
        Route::post('learners/{learner}/exams/{exam:uuid}/resume', [ExamController::class, 'resume'])->withoutScopedBindings()->name('learners.exams.resume');
        Route::post('learners/{learner}/exams/{exam:uuid}/finish', [ExamController::class, 'finish'])->withoutScopedBindings()->name('learners.exams.finish');
        Route::get('learners/{learner}/opportunities', [OpportunityController::class, 'index'])->name('learners.opportunities');
        Route::post('learners/{learner}/opportunities/{opportunity:uuid}/apply', [OpportunityController::class, 'apply'])->withoutScopedBindings()->middleware('throttle:20,1')->name('learners.opportunities.apply');
        Route::post('learners/{learner}/applications/{application:uuid}/withdraw', [OpportunityController::class, 'withdraw'])->withoutScopedBindings()->name('learners.applications.withdraw');
        Route::post('learners/{learner}/applications/{application:uuid}/offer', [OpportunityController::class, 'offer'])->withoutScopedBindings()->name('learners.applications.offer');
        Route::get('learners/{learner}/mentors', [MentorController::class, 'index'])->name('learners.mentors');
        Route::get('learners/{learner}/mentors/{mentor}', [MentorController::class, 'show'])->withoutScopedBindings()->whereNumber('mentor')->name('learners.mentors.show');
        Route::post('learners/{learner}/mentoring', [MentorController::class, 'book'])->middleware('throttle:20,1')->name('learners.mentoring.book');
        Route::put('teacher/lessons/{lesson:uuid}/notes', [TeacherController::class, 'notes'])->middleware('throttle:30,1')->name('teacher.lessons.notes');
        Route::get('learners/{learner}/competitions', [CompetitionController::class, 'index'])->name('learners.competitions');
        Route::post('learners/{learner}/competitions/{competition:uuid}/enter', [CompetitionController::class, 'enter'])->withoutScopedBindings()->middleware('throttle:20,1')->name('learners.competitions.enter');
        Route::post('learners/{learner}/competitions/{competition:uuid}/withdraw', [CompetitionController::class, 'withdraw'])->withoutScopedBindings()->middleware('throttle:20,1')->name('learners.competitions.withdraw');
        Route::get('learners/{learner}/revision', [RevisionController::class, 'show'])->name('learners.revision');
        Route::put('learners/{learner}/revision/exams', [RevisionController::class, 'exams'])->middleware('throttle:20,1')->name('learners.revision.exams');
        Route::post('learners/{learner}/revision/suggested', [RevisionController::class, 'suggested'])->middleware('throttle:20,1')->name('learners.revision.suggested');
        Route::put('learners/{learner}/revision/sessions/{session}', [RevisionController::class, 'session'])->whereUuid('session')->name('learners.revision.session');
        Route::post('learners/{learner}/assessments/{attempt:uuid}/finish', [AssessmentController::class, 'finish'])->withoutScopedBindings()->name('learners.assessments.finish');
        Route::get('learners/{learner}/coach/offline-pack', [CoachController::class, 'offlinePack'])->name('learners.coach.offline-pack');
        Route::post('learners/{learner}/coach/offline-sync', [CoachController::class, 'offlineSync'])->middleware('throttle:30,1')->name('learners.coach.offline-sync');
        Route::get('learners/{learner}/coach/{session:uuid}', [CoachController::class, 'show'])->withoutScopedBindings()->name('learners.coach.show');
        Route::post('learners/{learner}/coach/{session:uuid}/answers', [CoachController::class, 'answer'])->withoutScopedBindings()->middleware(['throttle:120,1', 'learning.time'])->name('learners.coach.answer');
        Route::post('learners/{learner}/coach/{session:uuid}/explanation-seen', [CoachController::class, 'explanationSeen'])->withoutScopedBindings()->name('learners.coach.explanation');
        Route::post('learners/{learner}/coach/{session:uuid}/finish', [CoachController::class, 'finish'])->withoutScopedBindings()->name('learners.coach.finish');
        Route::get('learners/{learner}/onboarding', [OnboardingController::class, 'show'])->name('learners.onboarding.show');
        Route::post('learners/{learner}/onboarding/finish', [OnboardingController::class, 'finish'])->name('learners.onboarding.finish');
        Route::put('learners/{learner}/onboarding/{step}', [OnboardingController::class, 'update'])->name('learners.onboarding.update');

        Route::get('learners/{learner}/placements', [PlacementController::class, 'index'])->name('learners.placements.index');
        Route::post('learners/{learner}/placements', [PlacementController::class, 'store'])->name('learners.placements.store');
        Route::get('learners/{learner}/placements/results', [PlacementController::class, 'results'])->name('learners.placements.results');
        Route::get('learners/{learner}/placements/{placement}', [PlacementController::class, 'show'])->withoutScopedBindings()->name('learners.placements.show');
        Route::post('learners/{learner}/placements/{placement}/answers', [PlacementController::class, 'answer'])->withoutScopedBindings()->middleware('throttle:120,1')->name('learners.placements.answer');
        Route::post('learners/{learner}/placements/{placement}/finish', [PlacementController::class, 'finish'])->withoutScopedBindings()->name('learners.placements.finish');

        Route::get('learners/{learner}/avatar', [AvatarController::class, 'show'])->name('learners.avatar.show');
        Route::put('learners/{learner}/avatar', [AvatarController::class, 'update'])->name('learners.avatar.update');
        Route::post('learners/{learner}/avatar/seen', [AvatarController::class, 'seen'])->name('learners.avatar.seen');

        // Billing (Sprint 2): read on web and app; buy, change and refund on the website.
        Route::get('learners/{learner}/billing', [BillingController::class, 'show'])->name('learners.billing.show');
        Route::post('learners/{learner}/store/intent', [StoreController::class, 'intent'])->middleware('throttle:auth')->name('learners.store.intent');
        Route::post('store/apple/verify', [StoreController::class, 'verifyApple'])->middleware('throttle:auth')->name('store.apple.verify');
        Route::post('store/google/verify', [StoreController::class, 'verifyGoogle'])->middleware('throttle:auth')->name('store.google.verify');
        Route::post('learners/{learner}/billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:auth')->name('learners.billing.checkout');
        Route::post('learners/{learner}/billing/change', [BillingController::class, 'change'])->name('learners.billing.change');
        Route::post('learners/{learner}/billing/cancel', [BillingController::class, 'cancel'])->name('learners.billing.cancel');
        Route::post('learners/{learner}/billing/card', [BillingController::class, 'card'])->name('learners.billing.card');
        Route::post('learners/{learner}/billing/payments/{payment}/refund', [BillingController::class, 'refund'])->name('learners.billing.refund');
        Route::get('learners/{learner}/billing/payments/{payment}/receipt', [BillingController::class, 'receipt'])->name('learners.billing.receipt');
    });

    Route::middleware('throttle:webhooks')->group(function (): void {
        Route::get('webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
        Route::post('webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->name('webhooks.whatsapp');
        Route::get('speech/{hash}.mp3', [SpeechController::class, 'clip'])->middleware('signed')->name('speech.clip');
        Route::post('webhooks/apple', [StoreWebhookController::class, 'apple'])->name('webhooks.apple');
        Route::post('webhooks/google', [StoreWebhookController::class, 'google'])->name('webhooks.google');
        Route::post('webhooks/{gateway}', PaymentWebhookController::class)->whereIn('gateway', ['payfast', 'paystack', 'yoco', 'ozow', 'payu'])->name('webhooks.payments');
        Route::post('webhooks/livekit', LiveKitWebhookController::class)->name('webhooks.livekit');
    });
});
