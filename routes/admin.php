<?php

use App\Http\Controllers\Admin\AiAssistController;
use App\Http\Controllers\Admin\AppointmentController;
use App\Http\Controllers\Admin\AppointmentTypeController;
use App\Http\Controllers\Admin\AppReleaseController;
use App\Http\Controllers\Admin\AvailabilityController;
use App\Http\Controllers\Admin\BillingSettingsController;
use App\Http\Controllers\Admin\CelebrationController;
use App\Http\Controllers\Admin\CertificationController;
use App\Http\Controllers\Admin\CommercialDocumentController;
use App\Http\Controllers\Admin\CongratulationController;
use App\Http\Controllers\Admin\ContactController;
use App\Http\Controllers\Admin\ContentRevisionController;
use App\Http\Controllers\Admin\ContentStatusController;
use App\Http\Controllers\Admin\CvDownloadController;
use App\Http\Controllers\Admin\DistinctionController;
use App\Http\Controllers\Admin\DocumentTemplateController;
use App\Http\Controllers\Admin\DomainController;
use App\Http\Controllers\Admin\EducationController;
use App\Http\Controllers\Admin\EngagementAnalysisController;
use App\Http\Controllers\Admin\EngagementController;
use App\Http\Controllers\Admin\EstimatorConfigurationController;
use App\Http\Controllers\Admin\EstimatorItemController;
use App\Http\Controllers\Admin\EstimatorRateController;
use App\Http\Controllers\Admin\EstimatorSettingsController;
use App\Http\Controllers\Admin\ExperienceController;
use App\Http\Controllers\Admin\GitHubController;
use App\Http\Controllers\Admin\JobApplicationController;
use App\Http\Controllers\Admin\JobApplicationCvController;
use App\Http\Controllers\Admin\JobProfileController;
use App\Http\Controllers\Admin\McpServerController;
use App\Http\Controllers\Admin\McpTokenController;
use App\Http\Controllers\Admin\MusicGenreController;
use App\Http\Controllers\Admin\NowPageController;
use App\Http\Controllers\Admin\PostCommentController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\PostSeriesController;
use App\Http\Controllers\Admin\PostSyndicationController;
use App\Http\Controllers\Admin\PostTagController;
use App\Http\Controllers\Admin\ProfessionalReferenceController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\ProposalController;
use App\Http\Controllers\Admin\ReviewInvitationController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\SiteSettingController;
use App\Http\Controllers\Admin\SkillController;
use App\Http\Controllers\Admin\SocialPublicationController;
use App\Http\Controllers\Admin\SubscriberController;
use App\Http\Controllers\Admin\SyndicationSettingsController;
use App\Http\Controllers\Admin\TechnologyCategoryController;
use App\Http\Controllers\Admin\TechnologyController;
use App\Http\Controllers\Admin\TechnologyIconController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\TrackController;
use App\Http\Controllers\Admin\TrashController;
use App\Http\Controllers\Admin\UsesItemController;
use App\Http\Controllers\Admin\WeeklyReportController;
use App\Models\JobProfile;
use App\Services\ContentStatus;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('console')->name('admin.')->group(function () {
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('profile/music', [ProfileController::class, 'destroyMusic'])->name('profile.music.destroy');
    Route::get('site-settings', [SiteSettingController::class, 'edit'])->name('site-settings.edit');
    Route::patch('site-settings', [SiteSettingController::class, 'update'])->name('site-settings.update');
    Route::get('github', [GitHubController::class, 'edit'])->name('github.edit');
    Route::put('github', [GitHubController::class, 'update'])->name('github.update');
    Route::post('github/sync', [GitHubController::class, 'sync'])->middleware('throttle:6,1')->name('github.sync');
    Route::patch('status/{type}/{id}', ContentStatusController::class)->whereIn('type', ContentStatus::types())->whereNumber('id')->name('content-status.update');
    Route::get('revisions', [ContentRevisionController::class, 'index'])->name('revisions.index');
    Route::get('revisions/{revision}', [ContentRevisionController::class, 'show'])->name('revisions.show');
    Route::post('revisions/{revision}/apply', [ContentRevisionController::class, 'apply'])->name('revisions.apply');
    Route::post('revisions/{revision}/reject', [ContentRevisionController::class, 'reject'])->name('revisions.reject');
    Route::prefix('app-releases')->name('app-releases.')->group(function () {
        Route::get('/', [AppReleaseController::class, 'index'])->name('index');
        Route::get('create', [AppReleaseController::class, 'create'])->name('create');
        Route::post('/', [AppReleaseController::class, 'store'])->name('store');
        Route::post('{app_release}/publish', [AppReleaseController::class, 'publish'])->name('publish');
        Route::get('{app_release}/download', [AppReleaseController::class, 'download'])->name('download');
        Route::delete('{app_release}', [AppReleaseController::class, 'destroy'])->name('destroy');
    });
    Route::prefix('mcp-server')->name('mcp-server.')->group(function () {
        Route::get('/', McpServerController::class)->name('index');
        Route::get('access', [McpTokenController::class, 'index'])->name('access');
        Route::post('tokens', [McpTokenController::class, 'store'])->name('tokens.store');
        Route::delete('tokens/{token}', [McpTokenController::class, 'destroy'])->whereNumber('token')->name('tokens.destroy');
        Route::delete('connectors/{client}', [McpTokenController::class, 'destroyConnector'])->name('connectors.destroy');
    });
    Route::get('weekly-report', [WeeklyReportController::class, 'show'])->name('weekly-report.show');
    Route::get('weekly-report/preview', [WeeklyReportController::class, 'preview'])->name('weekly-report.preview');
    Route::put('weekly-report', [WeeklyReportController::class, 'update'])->name('weekly-report.update');
    Route::post('weekly-report/send', [WeeklyReportController::class, 'send'])->middleware('throttle:5,1')->name('weekly-report.send');
    Route::get('now-page', [NowPageController::class, 'edit'])->name('now-page.edit');
    Route::put('now-page', [NowPageController::class, 'update'])->name('now-page.update');

    Route::prefix('ai')->name('ai.')->middleware('throttle:ai-assist')->group(function () {
        Route::post('translate', [AiAssistController::class, 'translate'])->name('translate');
        Route::post('improve', [AiAssistController::class, 'improve'])->name('improve');
        Route::post('translate-html', [AiAssistController::class, 'translateHtml'])->name('translate-html');
        Route::post('write-post', [AiAssistController::class, 'writePost'])->name('write-post');
        Route::post('describe-technology', [AiAssistController::class, 'describeTechnology'])->name('describe-technology');
        Route::post('draft-project', [AiAssistController::class, 'draftProject'])->name('draft-project');
        Route::post('suggest-estimator-item', [AiAssistController::class, 'suggestEstimatorItem'])->name('suggest-estimator-item');
        Route::post('propose-estimator-grid', [AiAssistController::class, 'proposeEstimatorGrid'])->name('propose-estimator-grid');
        Route::post('draft-service', [AiAssistController::class, 'draftService'])->name('draft-service');
        Route::post('draft-job-application', [AiAssistController::class, 'draftJobApplication'])->name('draft-job-application');
        Route::post('engagements/{engagement}/analyze', [EngagementAnalysisController::class, 'store'])->name('engagements.analyze');
    });

    Route::prefix('trash')->name('trash.')->group(function () {
        Route::get('/', [TrashController::class, 'index'])->name('index');
        Route::patch('{type}/{id}', [TrashController::class, 'restore'])->whereNumber('id')->name('restore');
        Route::delete('{type}/{id}', [TrashController::class, 'forceDelete'])->whereNumber('id')->name('force-delete');
    });

    Route::resource('domains', DomainController::class);
    Route::resource('music-genres', MusicGenreController::class)->except('show');
    Route::resource('uses-items', UsesItemController::class)->except('show');
    Route::resource('services', ServiceController::class)->except('show');
    Route::resource('proposals', ProposalController::class)->except('show');
    Route::resource('job-applications', JobApplicationController::class);
    Route::prefix('job-applications/{job_application}/cv')->name('job-applications.cv.')->group(function () {
        Route::get('/', [JobApplicationCvController::class, 'show'])->name('show');
        Route::post('tailor', [JobApplicationCvController::class, 'tailor'])->middleware('throttle:ai-assist')->name('tailor');
        Route::put('/', [JobApplicationCvController::class, 'update'])->name('update');
        Route::delete('/', [JobApplicationCvController::class, 'destroy'])->name('destroy');
    });
    Route::resource('certifications', CertificationController::class)->except('show');
    Route::resource('distinctions', DistinctionController::class)->except('show');
    Route::delete('certifications/{certification}/badge', [CertificationController::class, 'destroyBadge'])->name('certifications.badge.destroy');
    Route::resource('tracks', TrackController::class)->except('show');
    Route::prefix('technology-icons')->name('technology-icons.')->group(function () {
        Route::get('search', [TechnologyIconController::class, 'search'])->name('search');
        Route::post('/', [TechnologyIconController::class, 'store'])->name('store');
        Route::post('upload', [TechnologyIconController::class, 'upload'])->name('upload');
    });
    Route::resource('technology-categories', TechnologyCategoryController::class);
    Route::resource('celebrations', CelebrationController::class);
    Route::get('congratulations', [CongratulationController::class, 'index'])->name('congratulations.index');
    Route::resource('technologies', TechnologyController::class);
    Route::resource('job-profiles', JobProfileController::class);
    Route::delete('job-profiles/{job_profile}/cv/{locale}', [JobProfileController::class, 'destroyCv'])
        ->whereIn('locale', JobProfile::CV_LOCALES)
        ->name('job-profiles.cv.destroy');
    Route::resource('skills', SkillController::class);
    Route::resource('educations', EducationController::class);
    Route::resource('experiences', ExperienceController::class);
    Route::resource('projects', ProjectController::class);
    Route::post('posts/images', [PostController::class, 'storeImage'])->name('posts.images.store');
    Route::get('posts/mentions', [PostController::class, 'mentions'])->name('posts.mentions');
    Route::resource('posts', PostController::class);
    Route::resource('post-comments', PostCommentController::class)->only(['index', 'update', 'destroy'])->parameters(['post-comments' => 'comment']);
    Route::resource('post-tags', PostTagController::class)->only(['index', 'edit', 'update', 'destroy']);
    Route::resource('post-series', PostSeriesController::class)
        ->only(['index', 'edit', 'update', 'destroy'])
        ->parameters(['post-series' => 'postSeries']);
    Route::delete('posts/{post}/cover', [PostController::class, 'destroyCover'])->name('posts.cover.destroy');
    // Republication (dev.to, Hashnode) et kit de partage (LinkedIn, X, Facebook, WhatsApp).
    Route::post('posts/{post}/syndications/{platform}', [PostSyndicationController::class, 'store'])
        ->whereIn('platform', ['devto', 'hashnode'])
        ->middleware('throttle:10,1')
        ->name('posts.syndications.store');
    Route::post('posts/{post}/social-texts/{locale}', [PostSyndicationController::class, 'generateSocialTexts'])
        ->whereIn('locale', ['fr', 'en'])
        ->middleware('throttle:ai-assist')
        ->name('posts.social-texts.generate');
    Route::put('posts/{post}/social-texts', [PostSyndicationController::class, 'updateSocialTexts'])->name('posts.social-texts.update');
    Route::get('syndication', [SyndicationSettingsController::class, 'edit'])->name('syndication.edit');
    Route::put('syndication', [SyndicationSettingsController::class, 'update'])->name('syndication.update');
    // Réseaux sociaux : comptes connectés et file de publications.
    Route::get('social', [SocialPublicationController::class, 'index'])->name('social.index');
    Route::put('social/settings', [SocialPublicationController::class, 'settings'])->name('social.settings');
    Route::get('social/linkedin/connect', [SocialPublicationController::class, 'connectLinkedin'])->name('social.linkedin.connect');
    Route::get('social/linkedin/callback', [SocialPublicationController::class, 'linkedinCallback'])->name('social.linkedin.callback');
    Route::delete('social/linkedin', [SocialPublicationController::class, 'disconnectLinkedin'])->name('social.linkedin.disconnect');
    Route::post('social/publications', [SocialPublicationController::class, 'store'])->name('social.publications.store');
    Route::put('social/publications/{socialPublication}', [SocialPublicationController::class, 'update'])->name('social.publications.update');
    Route::delete('social/publications/{socialPublication}', [SocialPublicationController::class, 'destroy'])->name('social.publications.destroy');
    Route::delete('projects/{project}/cover', [ProjectController::class, 'destroyCover'])->name('projects.cover.destroy');
    Route::delete('projects/{project}/gallery/{media}', [ProjectController::class, 'destroyGalleryImage'])->name('projects.gallery.destroy');
    Route::resource('professional-references', ProfessionalReferenceController::class);

    Route::resource('testimonials', TestimonialController::class)->only(['index', 'show', 'edit', 'update', 'destroy']);
    Route::resource('review-invitations', ReviewInvitationController::class)->only(['index', 'store', 'destroy']);
    Route::delete('testimonials/{testimonial}/video', [TestimonialController::class, 'destroyVideo'])->name('testimonials.video.destroy');
    Route::resource('contacts', ContactController::class)->only(['index', 'show', 'edit', 'update', 'destroy']);
    Route::resource('engagements', EngagementController::class)->only(['index', 'show', 'update', 'destroy']);
    Route::put('engagements/{engagement}/outcome', [EngagementController::class, 'outcome'])->name('engagements.outcome');
    Route::post('engagements/{engagement}/documents', [CommercialDocumentController::class, 'fromEngagement'])->name('engagements.documents.store');
    Route::resource('commercial-documents', CommercialDocumentController::class);
    Route::get('document-templates/{type}', [DocumentTemplateController::class, 'edit'])->name('document-templates.edit');
    Route::post('document-templates/{type}', [DocumentTemplateController::class, 'update'])->name('document-templates.update');
    Route::post('document-templates/{type}/preview', [DocumentTemplateController::class, 'preview'])->name('document-templates.preview');
    Route::get('billing-settings', [BillingSettingsController::class, 'edit'])->name('billing-settings.edit');
    Route::put('billing-settings', [BillingSettingsController::class, 'update'])->name('billing-settings.update');
    Route::prefix('commercial-documents/{commercial_document}')->name('commercial-documents.')->group(function () {
        Route::get('pdf', [CommercialDocumentController::class, 'pdf'])->name('pdf');
        Route::post('issue', [CommercialDocumentController::class, 'issue'])->name('issue');
        Route::post('suggest-mail', [CommercialDocumentController::class, 'suggestMail'])->name('suggest-mail');
        Route::post('send', [CommercialDocumentController::class, 'send'])->name('send');
        Route::post('remind', [CommercialDocumentController::class, 'remind'])->name('remind');
        Route::delete('reminder', [CommercialDocumentController::class, 'dismissReminder'])->name('dismiss-reminder');
        Route::post('convert', [CommercialDocumentController::class, 'convert'])->name('convert');
        Route::patch('status', [CommercialDocumentController::class, 'status'])->name('status');
    });
    Route::resource('cv-downloads', CvDownloadController::class)->only(['index', 'show', 'destroy']);
    Route::resource('subscribers', SubscriberController::class)->only(['index', 'destroy']);

    Route::resource('appointments', AppointmentController::class)->only(['index', 'show', 'destroy']);
    Route::patch('appointments/{appointment}/confirm', [AppointmentController::class, 'confirm'])->name('appointments.confirm');
    Route::patch('appointments/{appointment}/decline', [AppointmentController::class, 'decline'])->name('appointments.decline');
    Route::resource('appointment-types', AppointmentTypeController::class)->except('show');
    Route::resource('estimator-items', EstimatorItemController::class)->except('show');
    Route::get('estimator-options', [EstimatorItemController::class, 'options'])->name('estimator-options.index');
    Route::resource('estimator-rates', EstimatorRateController::class)->except('show');
    Route::get('estimator-settings', [EstimatorSettingsController::class, 'edit'])->name('estimator-settings.edit');
    Route::put('estimator-settings', [EstimatorSettingsController::class, 'update'])->name('estimator-settings.update');
    Route::post('estimator-configuration', [EstimatorConfigurationController::class, 'store'])->name('estimator-configuration.store');
    Route::prefix('availability')->name('availability.')->group(function () {
        Route::get('/', [AvailabilityController::class, 'index'])->name('index');
        Route::post('rules', [AvailabilityController::class, 'storeRule'])->name('rules.store');
        Route::post('blocked-periods', [AvailabilityController::class, 'storeBlockedPeriod'])->name('blocked-periods.store');
        Route::delete('{schedule}', [AvailabilityController::class, 'destroy'])->name('destroy');
    });
});
