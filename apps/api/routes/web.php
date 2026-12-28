<?php

use App\Http\Controllers\Api\V1\Family\DataExportController;
use App\Http\Controllers\DesignSystemController;
use App\Http\Controllers\NotificationStopController;
use App\Http\Controllers\Web\CvShareController;
use App\Http\Controllers\Web\Host\HostPortalController;
use App\Http\Controllers\Web\Hq\HqAiController;
use App\Http\Controllers\Web\Hq\HqAuthController;
use App\Http\Controllers\Web\Hq\HqBadgesController;
use App\Http\Controllers\Web\Hq\HqBursariesController;
use App\Http\Controllers\Web\Hq\HqCareersController;
use App\Http\Controllers\Web\Hq\HqCompetitionsController;
use App\Http\Controllers\Web\Hq\HqConsoleController;
use App\Http\Controllers\Web\Hq\HqContentController;
use App\Http\Controllers\Web\Hq\HqCurriculumController;
use App\Http\Controllers\Web\Hq\HqDiscoveryController;
use App\Http\Controllers\Web\Hq\HqExamsController;
use App\Http\Controllers\Web\Hq\HqGrowthController;
use App\Http\Controllers\Web\Hq\HqIntegrationsController;
use App\Http\Controllers\Web\Hq\HqLanguagesController;
use App\Http\Controllers\Web\Hq\HqLessonsController;
use App\Http\Controllers\Web\Hq\HqNotificationsController;
use App\Http\Controllers\Web\Hq\HqPartnersController;
use App\Http\Controllers\Web\Hq\HqPaymentsController;
use App\Http\Controllers\Web\Hq\HqPlansController;
use App\Http\Controllers\Web\Hq\HqSafetyController;
use App\Http\Controllers\Web\Hq\HqSchoolsController;
use App\Http\Controllers\Web\Hq\HqSimulationsController;
use App\Http\Controllers\Web\Hq\HqSkillsController;
use App\Http\Controllers\Web\Hq\HqSponsorsController;
use App\Http\Controllers\Web\Hq\HqStaffController;
use App\Http\Controllers\Web\Hq\HqStrengthsController;
use App\Http\Controllers\Web\Hq\HqTalksController;
use App\Http\Controllers\Web\Hq\HqTeachersController;
use App\Http\Controllers\Web\Hq\HqUniversitiesController;
use App\Http\Controllers\Web\Judge\JudgePortalController;
use App\Http\Controllers\Web\LearnController;
use App\Http\Controllers\Web\ParentPortalController;
use App\Http\Controllers\Web\PeachPaymentController;
use App\Http\Controllers\Web\PortalAuthController;
use App\Http\Controllers\Web\SchoolPortalController;
use App\Http\Controllers\Web\Talks\SpeakerController;
use App\Http\Controllers\Web\TeachPortalController;
use Illuminate\Support\Facades\Route;

// Families can preview the three worlds (Design D: "Families can preview"). Replaced by the public website later.
Route::get('/', DesignSystemController::class)->name('design-system');

/*
| Parent portal (Sprint 1B)
*/
Route::middleware('guest')->group(function (): void {
    Route::get('/sign-in', [PortalAuthController::class, 'signIn'])->name('login');
    Route::get('/forgot-password', [PortalAuthController::class, 'forgotPassword'])->name('password.forgot');
});
Route::get('/sign-up', [PortalAuthController::class, 'signUp'])->name('sign-up');
Route::get('/r/{code}', [PortalAuthController::class, 'referralLink'])->where('code', '[A-Za-z0-9-]{3,24}')->name('referral.link');
Route::get('/join/{token}', [PortalAuthController::class, 'join'])->name('join');
Route::middleware('throttle:auth')->group(function (): void {
    Route::post('/session', [PortalAuthController::class, 'store'])->name('session.store');
    Route::post('/session/register', [PortalAuthController::class, 'register'])->name('session.register');
});
Route::post('/sign-out', [PortalAuthController::class, 'destroy'])->middleware('auth')->name('sign-out');

// Signed, 10-minute data-export links for the app (Sprint 2D).
Route::get('/exports/{export}', [DataExportController::class, 'signed'])->middleware(['signed', 'throttle:auth'])->name('exports.signed');

/*
| Learner website (Sprint 2D): parents open a child's world; teens sign in to their own.
*/
Route::middleware(['auth', 'role:parent|learner'])->prefix('learn')->name('learn.')->group(function (): void {
    Route::get('/', [LearnController::class, 'who'])->name('who');
    Route::post('/open/{learner}', [LearnController::class, 'open'])->name('open');
    Route::post('/leave', [LearnController::class, 'leave'])->middleware('throttle:auth')->name('leave');
    Route::get('/home', [LearnController::class, 'home'])->name('home');
    Route::get('/me', [LearnController::class, 'me'])->name('me');
    Route::get('/avatar', [LearnController::class, 'avatar'])->name('avatar');
    Route::get('/portfolio', [LearnController::class, 'portfolio'])->name('portfolio');
    Route::get('/onboarding', [LearnController::class, 'onboarding'])->name('onboarding');
    Route::get('/topics/{topic}', [LearnController::class, 'topic'])->name('topic');
    Route::get('/topics/{topic}/coach', [LearnController::class, 'coach'])->name('coach');
    Route::get('/topics/{topic}/test', [LearnController::class, 'test'])->name('test');
    Route::get('/explore/{activity}', [LearnController::class, 'discover'])->name('discover');
    Route::get('/build/{challenge}', [LearnController::class, 'challenge'])->name('challenge');
    Route::get('/play', [LearnController::class, 'play'])->name('play');
    Route::get('/play/{game}', [LearnController::class, 'game'])->whereIn('game', ['sounds', 'counting', 'shapes', 'songs'])->name('game');
    Route::get('/careers', [LearnController::class, 'careers'])->name('careers');
    Route::get('/careers/{slug}', [LearnController::class, 'career'])->name('career');
    Route::get('/simulations/{key}', [LearnController::class, 'simulation'])->name('simulation');
    Route::get('/aps', [LearnController::class, 'aps'])->name('aps');
    Route::get('/bursaries', [LearnController::class, 'bursaries'])->name('bursaries');
    Route::get('/cv', [LearnController::class, 'cv'])->name('cv');
    Route::get('/teachers', [LearnController::class, 'teachers'])->name('teachers');
    Route::get('/exams', [LearnController::class, 'exams'])->name('exams');
    Route::get('/revision', [LearnController::class, 'revision'])->name('revision');
    Route::get('/competitions', [LearnController::class, 'competitions'])->name('competitions');
    Route::get('/mentors', [LearnController::class, 'mentors'])->name('mentors');
    Route::get('/opportunities', [LearnController::class, 'opportunities'])->name('opportunities');
    Route::get('/talks', [LearnController::class, 'talks'])->name('talks');
    Route::get('/exams/{exam}', [LearnController::class, 'exam'])->whereUuid('exam')->name('exams.show');
    Route::get('/lessons/{lesson}/room', [LearnController::class, 'lessonRoom'])->whereUuid('lesson')->name('lessons.room');
    Route::get('/cv/pdf', [LearnController::class, 'cvPdf'])->middleware('throttle:20,1')->name('cv.pdf');
    Route::get('/subject-guide', [LearnController::class, 'subjectGuide'])->name('subject-guide');
    Route::get('/{door}', [LearnController::class, 'door'])->whereIn('door', ['explore', 'learn', 'build'])->name('door');
});

/*
| School Hub (Sprint 10D): school admins and educators, website only. Progress dashboards arrive in Sprint 11.
*/
Route::get('/school/invite/{token}', [SchoolPortalController::class, 'invitation'])->name('school.invite');
Route::post('/school/invite/{token}', [SchoolPortalController::class, 'acceptInvitation'])->middleware('throttle:auth')->name('school.invite.accept');
Route::middleware(['auth', 'role:school_admin|school_educator', 'idle:parent'])->prefix('school')->name('school.')->group(function (): void {
    Route::get('/', [SchoolPortalController::class, 'index'])->name('home');
    Route::post('/switch/{school}', [SchoolPortalController::class, 'switch'])->name('switch');
    Route::post('/classes', [SchoolPortalController::class, 'saveClass'])->name('classes.store');
    Route::put('/classes/{class}', [SchoolPortalController::class, 'saveClass'])->name('classes.update');
    Route::post('/classes/{class}/code', [SchoolPortalController::class, 'newCode'])->name('classes.code');
    Route::get('/classes/{class}/view', [SchoolPortalController::class, 'classView'])->whereUuid('class')->name('classes.view');
    Route::get('/classes/{class}/export.csv', [SchoolPortalController::class, 'export'])->whereUuid('class')->middleware('throttle:20,1')->name('classes.export');
    Route::get('/classes/{class}/learners/{learner}', [SchoolPortalController::class, 'learnerView'])->whereUuid('class')->whereUuid('learner')->name('classes.learner');
    Route::post('/staff/invitations', [SchoolPortalController::class, 'invite'])->name('staff.invite');
    Route::delete('/staff/invitations/{invitation}', [SchoolPortalController::class, 'revokeInvitation'])->whereNumber('invitation')->name('staff.invitations.revoke');
    Route::delete('/staff/{member}', [SchoolPortalController::class, 'removeStaff'])->whereNumber('member')->name('staff.remove');
});

// Peach Payments card page and return (Sprint 6E).
Route::middleware(['auth', 'role:parent', 'idle:parent', 'child.block'])->group(function (): void {
    Route::get('/pay/peach/{checkout}', [PeachPaymentController::class, 'show'])->name('pay.peach');
    Route::get('/pay/peach/{checkout}/done', [PeachPaymentController::class, 'done'])->name('pay.peach.done');
});

Route::middleware(['auth', 'role:parent', 'idle:parent', 'child.block'])->prefix('parent')->name('parent.')->group(function (): void {
    Route::get('/', [ParentPortalController::class, 'home'])->name('home');
    Route::get('/children/{learner}', [ParentPortalController::class, 'child'])->name('child');
    Route::get('/account', [ParentPortalController::class, 'account'])->name('account');
});

/*
| HQ console (Sprint 1C): staff only, password + mandatory two-factor.
*/
Route::prefix('hq')->name('hq.')->group(function (): void {
    Route::middleware('throttle:auth')->group(function (): void {
        Route::get('/sign-in', [HqAuthController::class, 'signIn'])->name('sign-in');
        Route::post('/sign-in', [HqAuthController::class, 'store'])->name('sign-in.store');
        Route::get('/two-factor', [HqAuthController::class, 'challenge'])->name('two-factor');
        Route::post('/two-factor', [HqAuthController::class, 'verify'])->name('two-factor.verify');
        Route::get('/two-factor/setup', [HqAuthController::class, 'setup'])->name('two-factor.setup');
        Route::post('/two-factor/setup', [HqAuthController::class, 'confirmSetup'])->name('two-factor.confirm');
        Route::get('/invite/{token}', [HqAuthController::class, 'invitation'])->name('invite');
        Route::post('/invite/{token}', [HqAuthController::class, 'acceptInvitation'])->name('invite.accept');
    });

    Route::middleware(['hq', 'idle:staff'])->group(function (): void {
        Route::post('/sign-out', [HqAuthController::class, 'destroy'])->name('sign-out');
        Route::get('/', [HqConsoleController::class, 'dashboard'])->name('dashboard');
        Route::get('/families', [HqConsoleController::class, 'families'])->name('families');
        Route::get('/audit', [HqConsoleController::class, 'audit'])->name('audit');
        Route::get('/settings', [HqConsoleController::class, 'settings'])->name('settings');
        Route::put('/settings', [HqConsoleController::class, 'updateSettings'])->name('settings.update');
        Route::put('/settings/badges', [HqConsoleController::class, 'updateBadges'])->name('settings.badges');
        Route::put('/settings/voices', [HqConsoleController::class, 'updateVoices'])->name('settings.voices');

        Route::get('/staff', [HqStaffController::class, 'index'])->name('staff');
        Route::post('/staff/invitations', [HqStaffController::class, 'invite'])->name('staff.invite');
        Route::delete('/staff/invitations/{invitation}', [HqStaffController::class, 'revokeInvitation'])->name('staff.invitations.revoke');
        Route::patch('/staff/{staff}', [HqStaffController::class, 'update'])->whereNumber('staff')->name('staff.update');

        Route::get('/curriculum', [HqCurriculumController::class, 'index'])->name('curriculum');
        Route::put('/curriculum/calendar', [HqCurriculumController::class, 'calendar'])->name('curriculum.calendar');
        Route::post('/curriculum/upload', [HqCurriculumController::class, 'upload'])->name('curriculum.upload');
        Route::post('/curriculum/versions/{version}/activate', [HqCurriculumController::class, 'activate'])->name('curriculum.activate');
        Route::put('/curriculum/topics/{topic}', [HqCurriculumController::class, 'updateTopic'])->name('curriculum.topics.update');
        Route::get('/curriculum/topics/{topic}/search', [HqCurriculumController::class, 'search'])->name('curriculum.topics.search');
        Route::post('/curriculum/topics/{topic}/prerequisites', [HqCurriculumController::class, 'addPrerequisite'])->name('curriculum.prerequisites.store');
        Route::delete('/curriculum/topics/{topic}/prerequisites/{requires}', [HqCurriculumController::class, 'removePrerequisite'])->name('curriculum.prerequisites.destroy');

        Route::get('/content', [HqContentController::class, 'index'])->name('content');
        Route::put('/content/blueprints', [HqContentController::class, 'saveBlueprint'])->name('content.blueprints.save');
        Route::delete('/content/blueprints/{blueprint}', [HqContentController::class, 'deleteBlueprint'])->whereNumber('blueprint')->name('content.blueprints.delete');
        Route::post('/content/fill-subject', [HqContentController::class, 'fillSubject'])->name('content.fill-subject');
        Route::post('/content/glossary', [HqContentController::class, 'glossary'])->name('content.glossary');
        Route::post('/content/glossary/{term}/withdraw', [HqContentController::class, 'withdrawTerm'])->whereNumber('term')->name('content.glossary.withdraw');
        Route::post('/content/topics/{topic}/fill', [HqContentController::class, 'fill'])->name('content.fill');
        Route::put('/content/items/{item:uuid}', [HqContentController::class, 'update'])->name('content.items.update');
        Route::post('/content/items/{item:uuid}/withdraw', [HqContentController::class, 'withdraw'])->name('content.items.withdraw');
        Route::post('/content/items/{item:uuid}/retry', [HqContentController::class, 'retry'])->name('content.items.retry');
        Route::post('/content/items/{item:uuid}/rollback/{version}', [HqContentController::class, 'rollback'])->withoutScopedBindings()->name('content.items.rollback');

        Route::get('/notifications', [HqNotificationsController::class, 'index'])->name('notifications');
        Route::put('/notifications/types/{key}', [HqNotificationsController::class, 'update'])->name('notifications.update');
        Route::post('/notifications/templates/refresh', [HqNotificationsController::class, 'refreshTemplates'])->name('notifications.templates');
        Route::post('/notifications/vapid', [HqNotificationsController::class, 'generateVapid'])->name('notifications.vapid');
        Route::post('/notifications/test', [HqNotificationsController::class, 'test'])->name('notifications.test');
        Route::get('/strengths', [HqStrengthsController::class, 'index'])->name('strengths');
        Route::put('/strengths/areas/{area}', [HqStrengthsController::class, 'updateArea'])->whereNumber('area')->name('strengths.areas');
        Route::put('/strengths/subjects/{subject}', [HqStrengthsController::class, 'updateSubject'])->name('strengths.subjects');
        Route::post('/strengths/spark-cards', [HqStrengthsController::class, 'saveCard'])->name('strengths.cards.store');
        Route::put('/strengths/spark-cards/{card:uuid}', [HqStrengthsController::class, 'saveCard'])->name('strengths.cards.update');
        Route::post('/strengths/spark-cards/generate', [HqStrengthsController::class, 'generateCards'])->name('strengths.cards.generate');
        Route::get('/skills', [HqSkillsController::class, 'index'])->name('skills');
        Route::post('/skills', [HqSkillsController::class, 'saveSkill'])->name('skills.store');
        Route::put('/skills/{skill}', [HqSkillsController::class, 'saveSkill'])->whereNumber('skill')->name('skills.update');
        Route::post('/skills/{skill}/levels', [HqSkillsController::class, 'saveLevel'])->whereNumber('skill')->name('skills.levels');
        Route::post('/skills/challenges', [HqSkillsController::class, 'saveChallenge'])->name('skills.challenges.store');
        Route::put('/skills/challenges/{challenge:uuid}', [HqSkillsController::class, 'saveChallenge'])->name('skills.challenges.update');
        Route::post('/skills/models', [HqSkillsController::class, 'uploadModel'])->middleware('throttle:20,1')->name('skills.models.store');
        Route::post('/skills/models/{model:uuid}/status', [HqSkillsController::class, 'modelStatus'])->name('skills.models.status');
        Route::get('/safety', [HqSafetyController::class, 'index'])->name('safety');
        Route::put('/safety/{case}', [HqSafetyController::class, 'update'])->whereUuid('case')->name('safety.update');
        Route::get('/insights', [HqSafetyController::class, 'insights'])->name('insights');
        Route::get('/insights/{table}.csv', [HqSafetyController::class, 'insightsCsv'])->where('table', '[a-z]+')->name('insights.csv');
        Route::get('/growth', [HqGrowthController::class, 'index'])->name('growth');
        Route::post('/growth/campaigns', [HqGrowthController::class, 'save'])->name('growth.campaigns.store');
        Route::put('/growth/campaigns/{campaign}', [HqGrowthController::class, 'save'])->name('growth.campaigns.update');
        Route::get('/schools', [HqSchoolsController::class, 'index'])->name('schools');
        Route::post('/schools', [HqSchoolsController::class, 'store'])->name('schools.store');
        Route::put('/schools/{school}', [HqSchoolsController::class, 'update'])->name('schools.update');
        Route::post('/schools/{school}/invite', [HqSchoolsController::class, 'invite'])->name('schools.invite');
        Route::get('/badges', [HqBadgesController::class, 'index'])->name('badges');
        Route::post('/badges', [HqBadgesController::class, 'save'])->name('badges.store');
        Route::put('/badges/{badge}', [HqBadgesController::class, 'save'])->whereNumber('badge')->name('badges.update');
        Route::get('/lessons', [HqLessonsController::class, 'index'])->name('lessons');
        Route::put('/lessons/{lesson:uuid}/resolve', [HqLessonsController::class, 'resolve'])->name('lessons.resolve');
        Route::post('/payouts/build', [HqLessonsController::class, 'build'])->name('payouts.build');
        Route::get('/payouts/{month}.csv', [HqLessonsController::class, 'export'])->name('payouts.export');
        Route::put('/payouts/{payout}/paid', [HqLessonsController::class, 'paid'])->whereNumber('payout')->name('payouts.paid');
        Route::post('/wallet/credit', [HqLessonsController::class, 'credit'])->name('wallet.credit');
        Route::put('/reviews/{review}', [HqLessonsController::class, 'review'])->whereNumber('review')->name('reviews.decide');
        Route::get('/teachers', [HqTeachersController::class, 'index'])->name('teachers');
        Route::get('/teachers/documents/{document}', [HqTeachersController::class, 'document'])->whereNumber('document')->name('teachers.document');
        Route::put('/teachers/documents/{document}', [HqTeachersController::class, 'reviewDocument'])->whereNumber('document')->name('teachers.document.review');
        Route::put('/teachers/{teacher}/demo', [HqTeachersController::class, 'demo'])->whereNumber('teacher')->name('teachers.demo');
        Route::put('/teachers/{teacher}/decision', [HqTeachersController::class, 'decide'])->whereNumber('teacher')->name('teachers.decide');
        Route::get('/exams', [HqExamsController::class, 'index'])->name('exams');
        Route::post('/exams', [HqExamsController::class, 'save'])->name('exams.store');
        Route::put('/exams/{paper}', [HqExamsController::class, 'save'])->whereNumber('paper')->name('exams.update');
        Route::get('/sponsors', [HqSponsorsController::class, 'index'])->name('sponsors');
        Route::post('/sponsors', [HqSponsorsController::class, 'save'])->name('sponsors.store');
        Route::post('/sponsors/{sponsor:uuid}', [HqSponsorsController::class, 'save'])->name('sponsors.update');
        Route::post('/sponsors/{sponsor:uuid}/sponsorships', [HqSponsorsController::class, 'sponsor'])->name('sponsors.sponsorships');
        Route::put('/sponsorships/{sponsorship:uuid}', [HqSponsorsController::class, 'action'])->name('sponsorships.action');
        Route::get('/sponsorships/{sponsorship:uuid}/invoice', [HqSponsorsController::class, 'invoice'])->name('sponsorships.invoice');
        Route::get('/sponsorships/{sponsorship:uuid}/report', [HqSponsorsController::class, 'report'])->name('sponsorships.report');
        // Sprint 24A: voice languages.
        Route::get('/languages', [HqLanguagesController::class, 'index'])->name('languages');
        Route::put('/languages/{code}/stage', [HqLanguagesController::class, 'stage'])->where('code', '[a-z]{2,3}')->name('languages.stage');
        Route::put('/languages/{code}/check', [HqLanguagesController::class, 'check'])->where('code', '[a-z]{2,3}')->name('languages.check');
        Route::post('/languages/{code}/testers', [HqLanguagesController::class, 'testers'])->where('code', '[a-z]{2,3}')->name('languages.testers');
        Route::get('/languages/{code}/sample', [HqLanguagesController::class, 'sample'])->where('code', '[a-z]{2,3}')->name('languages.sample');
        Route::post('/languages/{code}/listen', [HqLanguagesController::class, 'listen'])->where('code', '[a-z]{2,3}')->middleware('throttle:20,1')->name('languages.listen');
        Route::post('/languages/{code}/reply', [HqLanguagesController::class, 'reply'])->where('code', '[a-z]{2,3}')->middleware('throttle:20,1')->name('languages.reply');
        Route::post('/languages/flags', [HqLanguagesController::class, 'flag'])->name('languages.flags');
        Route::put('/languages/flags/{uuid}', [HqLanguagesController::class, 'resolve'])->name('languages.flags.resolve');
        Route::get('/talks', [HqTalksController::class, 'index'])->name('talks');
        Route::post('/talks', [HqTalksController::class, 'save'])->name('talks.store');
        Route::put('/talks/{talk:uuid}', [HqTalksController::class, 'save'])->name('talks.update');
        Route::post('/talks/{talk:uuid}/link', [HqTalksController::class, 'link'])->name('talks.link');
        Route::post('/talks/{talk:uuid}/cancel', [HqTalksController::class, 'cancel'])->name('talks.cancel');
        Route::put('/talks/{talk:uuid}/recording', [HqTalksController::class, 'recording'])->name('talks.recording');
        Route::get('/talks/{talk:uuid}/live', [HqTalksController::class, 'live'])->name('talks.live');
        Route::post('/talks/{talk:uuid}/join', [HqTalksController::class, 'join'])->name('talks.join');
        Route::get('/talks/{talk:uuid}/questions', [HqTalksController::class, 'questions'])->name('talks.questions');
        Route::put('/talks/questions/{question}', [HqTalksController::class, 'moderate'])->whereNumber('question')->name('talks.moderate');
        Route::get('/partners', [HqPartnersController::class, 'index'])->name('partners');
        Route::get('/partners/documents/{document}', [HqPartnersController::class, 'document'])->whereNumber('document')->name('partners.document');
        Route::put('/partners/documents/{document}', [HqPartnersController::class, 'reviewDocument'])->whereNumber('document')->name('partners.document.review');
        Route::put('/partners/supervisors/{supervisor}', [HqPartnersController::class, 'reviewSupervisor'])->whereNumber('supervisor')->name('partners.supervisor');
        Route::put('/partners/{partner:uuid}/decision', [HqPartnersController::class, 'decide'])->name('partners.decide');
        Route::put('/partners/listings/{listing:uuid}', [HqPartnersController::class, 'reviewListing'])->name('partners.listing');
        Route::get('/competitions', [HqCompetitionsController::class, 'index'])->name('competitions');
        Route::post('/competitions', [HqCompetitionsController::class, 'save'])->name('competitions.store');
        Route::put('/competitions/{competition:uuid}', [HqCompetitionsController::class, 'save'])->name('competitions.update');
        Route::post('/competitions/{competition:uuid}/judges', [HqCompetitionsController::class, 'judge'])->name('competitions.judges');
        Route::post('/competitions/{competition:uuid}/publish', [HqCompetitionsController::class, 'publish'])->name('competitions.publish');
        Route::get('/bursaries', [HqBursariesController::class, 'index'])->name('bursaries');
        Route::post('/bursaries', [HqBursariesController::class, 'save'])->name('bursaries.store');
        Route::post('/bursaries/import', [HqBursariesController::class, 'import'])->name('bursaries.import');
        Route::put('/bursaries/{bursary:id}', [HqBursariesController::class, 'save'])->whereNumber('bursary')->name('bursaries.update');
        Route::put('/bursaries/{bursary:id}/verify', [HqBursariesController::class, 'verify'])->whereNumber('bursary')->name('bursaries.verify');
        Route::get('/simulations', [HqSimulationsController::class, 'index'])->name('simulations');
        Route::put('/simulations/{simulation:key}', [HqSimulationsController::class, 'update'])->name('simulations.update');
        Route::get('/universities', [HqUniversitiesController::class, 'index'])->name('universities');
        Route::put('/universities/{institution:slug}', [HqUniversitiesController::class, 'institution'])->name('universities.update');
        Route::post('/programmes', [HqUniversitiesController::class, 'save'])->name('programmes.store');
        Route::post('/programmes/import', [HqUniversitiesController::class, 'import'])->name('programmes.import');
        Route::put('/programmes/{programme}', [HqUniversitiesController::class, 'save'])->whereNumber('programme')->name('programmes.update');
        Route::put('/programmes/{programme}/verify', [HqUniversitiesController::class, 'verify'])->whereNumber('programme')->name('programmes.verify');
        Route::get('/careers', [HqCareersController::class, 'index'])->name('careers');
        Route::put('/careers/{career:slug}', [HqCareersController::class, 'update'])->name('careers.update');
        Route::post('/careers/{career:slug}/status', [HqCareersController::class, 'status'])->name('careers.status');
        Route::post('/careers/{career:slug}/write', [HqCareersController::class, 'write'])->name('careers.write');
        Route::post('/careers/{career:slug}/videos/{world}/script', [HqCareersController::class, 'videoScript'])->whereIn('world', ['rising', 'future'])->name('careers.videos.script');
        Route::post('/careers/{career:slug}/videos/{world}/render', [HqCareersController::class, 'videoRender'])->whereIn('world', ['rising', 'future'])->name('careers.videos.render');
        Route::get('/discovery', [HqDiscoveryController::class, 'index'])->name('discovery');
        Route::post('/discovery', [HqDiscoveryController::class, 'store'])->name('discovery.store');
        Route::post('/discovery/generate', [HqDiscoveryController::class, 'generate'])->name('discovery.generate');
        Route::put('/discovery/{activity:uuid}', [HqDiscoveryController::class, 'update'])->name('discovery.update');
        Route::post('/discovery/{activity:uuid}/status', [HqDiscoveryController::class, 'status'])->name('discovery.status');
        Route::post('/discovery/{activity:uuid}/rollback/{number}', [HqDiscoveryController::class, 'rollback'])->whereNumber('number')->name('discovery.rollback');
        Route::post('/discovery/images/{image:uuid}/withdraw', [HqDiscoveryController::class, 'withdrawImage'])->name('discovery.images.withdraw');
        Route::get('/ai', [HqAiController::class, 'index'])->name('ai');
        Route::put('/ai/routes', [HqAiController::class, 'updateRoutes'])->name('ai.routes');
        Route::post('/ai/flagged/{conversation:uuid}/reviewed', [HqAiController::class, 'reviewed'])->name('ai.reviewed');

        Route::get('/plans', [HqPlansController::class, 'index'])->name('plans');
        Route::put('/plans/{plan}', [HqPlansController::class, 'update'])->name('plans.update');
        Route::post('/learners/{learner}/grants', [HqPlansController::class, 'grant'])->name('grants.store');
        Route::delete('/grants/{subscription}', [HqPlansController::class, 'revoke'])->name('grants.revoke');
        Route::post('/learners/{learner}/avatar-items', [HqPlansController::class, 'awardItem'])->name('avatar-items.award');

        Route::get('/payments', [HqPaymentsController::class, 'index'])->name('payments');
        Route::post('/payments/{payment}/refund', [HqPaymentsController::class, 'refund'])->name('payments.refund');
        Route::get('/payments/{payment}/receipt', [HqPaymentsController::class, 'receipt'])->name('payments.receipt');

        Route::get('/integrations', [HqIntegrationsController::class, 'index'])->name('integrations');
        Route::put('/integrations/{provider}', [HqIntegrationsController::class, 'update'])->name('integrations.update');
        Route::post('/integrations/{provider}/test', [HqIntegrationsController::class, 'test'])->name('integrations.test');
        Route::post('/integrations/{provider}/primary', [HqIntegrationsController::class, 'primary'])->name('integrations.primary');
        Route::post('/integrations/{provider}/send-test', [HqIntegrationsController::class, 'sendTest'])->middleware('throttle:auth')->name('integrations.send-test');
        Route::get('/integrations/messages/{log}', [HqIntegrationsController::class, 'messageStatus'])->name('integrations.message');
    });
});

// One-tap opt-out from a message (Sprint 6D): signed links in summaries.
Route::get('/notifications/stop/{user}/{type}', NotificationStopController::class)->middleware('throttle:30,1')->name('notifications.stop');

// Sprint 16A: public CV share links (expiring, revocable, not indexed).
Route::middleware('throttle:60,1')->group(function (): void {
    Route::get('/cv/{token}', [CvShareController::class, 'show'])->where('token', '[A-Za-z0-9]{32}')->name('cv.share');
    Route::get('/cv/{token}/pdf', [CvShareController::class, 'pdf'])->where('token', '[A-Za-z0-9]{32}')->name('cv.share.pdf');
});

// Sprint 16B: the teacher portal.
Route::middleware('auth')->get('/teach', [TeachPortalController::class, 'index'])->name('teach');
Route::middleware('auth')->get('/teach/lessons/{lesson}/room', [TeachPortalController::class, 'room'])->whereUuid('lesson')->name('teach.room');

// Sprint 19C: the judging portal (website only).
Route::middleware(['auth', 'role:judge'])->prefix('judge')->name('judge.')->group(function (): void {
    Route::get('/', [JudgePortalController::class, 'index'])->name('home');
    Route::put('/entries/{entry:uuid}', [JudgePortalController::class, 'score'])->middleware('throttle:60,1')->name('score');
});

// Sprint 21A: Host on Lumora, the partner portal (website only).
Route::middleware(['auth', 'role:host'])->prefix('host')->name('host.')->group(function (): void {
    Route::get('/', [HostPortalController::class, 'index'])->name('home');
    Route::put('/profile', [HostPortalController::class, 'profile'])->name('profile');
    Route::post('/supervisors', [HostPortalController::class, 'addSupervisor'])->name('supervisors.store');
    Route::delete('/supervisors/{supervisor}', [HostPortalController::class, 'removeSupervisor'])->whereNumber('supervisor')->name('supervisors.destroy');
    Route::post('/documents/{kind}', [HostPortalController::class, 'upload'])->middleware('throttle:30,1')->name('documents');
    Route::post('/submit', [HostPortalController::class, 'submit'])->name('submit');
    Route::post('/people', [HostPortalController::class, 'addColleague'])->middleware('throttle:10,1')->name('people');
    Route::post('/listings', [HostPortalController::class, 'saveListing'])->name('listings.store');
    Route::put('/listings/{listing:uuid}', [HostPortalController::class, 'saveListing'])->name('listings.update');
    Route::post('/listings/{listing:uuid}/close', [HostPortalController::class, 'closeListing'])->name('listings.close');
    Route::put('/applications/{application:uuid}', [HostPortalController::class, 'decide'])->name('applications.decide');
});

// Sprint 22A: the Career Talk speaker page, reached with the private speaker link (website only, no account).
Route::middleware('throttle:60,1')->prefix('talks/speak/{token}')->name('talks.speak.')->group(function (): void {
    Route::get('/', [SpeakerController::class, 'show'])->name('show');
    Route::post('/join', [SpeakerController::class, 'join'])->name('join');
    Route::get('/questions', [SpeakerController::class, 'questions'])->name('questions');
    Route::post('/questions/{question}/answered', [SpeakerController::class, 'answered'])->whereNumber('question')->name('answered');
});

// Sprint 22B: sponsor logos (public, shown next to "Brought to you by").
Route::get('/sponsors/{sponsor:uuid}/logo', [HqSponsorsController::class, 'logo'])->middleware('throttle:120,1')->name('sponsors.logo');
