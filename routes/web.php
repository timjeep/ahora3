<?php

use App\Http\Controllers\AdminAiLogController;
use App\Http\Controllers\AdminApiLogController;
use App\Http\Controllers\AdminClientController;
use App\Http\Controllers\AdminContractorController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminCurrencyController;
use App\Http\Controllers\AdminMediaController;
use App\Http\Controllers\AdminSelectController;
use App\Http\Controllers\AdminSettingController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AntennaController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ContractorClientController;
use App\Http\Controllers\ContractorController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\FieldJobController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\FwaController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MicrowaveController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PortController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\RadioController;
use App\Http\Controllers\RauController;
use App\Http\Controllers\ReportFormatController;
use App\Http\Controllers\ReportMediaController;
use App\Http\Controllers\SelectController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\TaskTemplateController;
use App\Http\Controllers\UiModeController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::inertia('/', 'Welcome', [
    'canRegister' => Features::enabled(Features::registration()),
])->name('home');

Route::get('policies/cookies', function () {
    return Inertia::render('policies/Cookies');
})->name('policies.cookies');

Route::get('policies/data-deletion', function () {
    return Inertia::render('policies/DataDeletion');
})->name('policies.data-deletion');

Route::get('policies/privacy', function () {
    return Inertia::render('policies/Privacy');
})->name('policies.privacy');

Route::get('policies/terms', function () {
    return Inertia::render('policies/Terms');
})->name('policies.terms');

Route::get('policies/contact', [FeedbackController::class, 'show'])->name('policies.contact');
Route::post('policies/contact', [FeedbackController::class, 'send'])
    ->middleware('throttle:6,1')
    ->name('policies.contact.save');

Route::get('/branding/{owner}/{id}/{file}', [BrandingController::class, 'show'])
    ->where('owner', 'contractors|clients')
    ->whereUuid('id')
    ->where('file', '(logo|icon)\.(png|jpe?g|webp)')
    ->name('branding.show');

Route::get('/media/{media}/original', [ReportMediaController::class, 'original'])->name('media.original');
Route::get('/media/{media}/file/{scale?}', [ReportMediaController::class, 'file'])
    ->where(['scale' => 'thumb|report|full'])
    ->middleware('signed')
    ->name('media.file');

// Public invitation acceptance routes
Route::get('/invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
Route::post('/invitation/{token}/accept', [InvitationController::class, 'accept'])->name('invitation.accept');

Route::middleware(['auth', 'verified'])->group(function () {

    // Feedback Route
    Route::post('/feedback', [FeedbackController::class, 'store'])->name('feedback.store');

    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::get('report-builder/prototype', function () {
        return redirect()->route('form.list');
    })->name('report-builder.prototype');

    Route::get('/forms', [FormController::class, 'formList'])->name('form.list');
    Route::get('/forms/data', [FormController::class, 'formData'])->name('form.data');
    Route::post('/forms', [FormController::class, 'formCreate'])->name('form.create');
    Route::get('/forms/{form}', [FormController::class, 'formEdit'])->name('form.edit');
    Route::put('/forms/{form}', [FormController::class, 'formUpdate'])->name('form.update');
    Route::post('/forms/{form}/publish', [FormController::class, 'formPublish'])->name('form.publish');
    Route::post('/forms/{form}/unpublish', [FormController::class, 'formUnpublish'])->name('form.unpublish');
    Route::post('/forms/{form}/duplicate', [FormController::class, 'formDuplicate'])->name('form.duplicate');
    Route::delete('/forms/{form}', [FormController::class, 'formDelete'])->name('form.delete');

    Route::get('/report-formats', [ReportFormatController::class, 'formatList'])->name('report-format.list');
    Route::get('/report-formats/data', [ReportFormatController::class, 'formatData'])->name('report-format.data');
    Route::post('/report-formats', [ReportFormatController::class, 'formatCreate'])->name('report-format.create');
    Route::get('/report-formats/{format}', [ReportFormatController::class, 'formatEdit'])->name('report-format.edit');
    Route::put('/report-formats/{format}', [ReportFormatController::class, 'formatUpdate'])->name('report-format.update');
    Route::delete('/report-formats/{format}', [ReportFormatController::class, 'formatDelete'])->name('report-format.delete');

    Route::get('/tasks', [TaskTemplateController::class, 'taskList'])->name('task.list');
    Route::get('/task/data', [TaskTemplateController::class, 'taskData'])->name('task.data');
    Route::get('/task/new', [TaskTemplateController::class, 'taskNew'])->name('task.new');
    Route::post('/task/start', [TaskTemplateController::class, 'taskStart'])->name('task.start');
    Route::post('/task', [TaskTemplateController::class, 'taskCreate'])->name('task.create');
    Route::get('/task/{task}', [TaskTemplateController::class, 'taskEdit'])->name('task.edit');
    Route::put('/task/{task}/builder', [TaskTemplateController::class, 'taskBuilder'])->name('task.builder');
    Route::post('/task/{task}/builder/publish', [TaskTemplateController::class, 'taskBuilderPublish'])->name('task.builder.publish');
    Route::post('/task/{task}/builder/unpublish', [TaskTemplateController::class, 'taskBuilderUnpublish'])->name('task.builder.unpublish');
    Route::put('/task/{task}', [TaskTemplateController::class, 'taskUpdate'])->name('task.update');
    Route::delete('/task/{task}', [TaskTemplateController::class, 'taskDelete'])->name('task.delete');

    Route::get('/jobs', [FieldJobController::class, 'jobList'])->name('job.list');
    Route::get('/jobs/mine', [FieldJobController::class, 'jobMine'])->name('job.mine');
    Route::get('/job/data', [FieldJobController::class, 'jobData'])->name('job.data');
    Route::get('/job/new', [FieldJobController::class, 'jobNew'])->name('job.new');
    Route::post('/job', [FieldJobController::class, 'jobCreate'])->name('job.create');
    Route::get('/job/{job}', [FieldJobController::class, 'jobEdit'])->name('job.edit');
    Route::put('/job/{job}', [FieldJobController::class, 'jobUpdate'])->name('job.update');
    Route::delete('/job/{job}', [FieldJobController::class, 'jobDelete'])->name('job.delete');
    Route::post('/job/{job}/status', [FieldJobController::class, 'jobStatus'])->name('job.status');
    Route::get('/job/{job}/work', [FieldJobController::class, 'jobWork'])->name('job.work');
    Route::get('/job/{job}/fill', [FieldJobController::class, 'jobFill'])->name('job.fill');
    Route::put('/job/{job}/answers', [FieldJobController::class, 'jobAnswers'])->name('job.answers');
    Route::put('/job/{job}/answer', [FieldJobController::class, 'jobAnswer'])->name('job.answer');
    Route::post('/job/{job}/photo-upload', [FieldJobController::class, 'jobPhotoUpload'])->name('job.photo-upload');
    Route::get('/job/{job}/photo/{media}', [FieldJobController::class, 'jobPhotoFile'])->name('job.photo-file');
    Route::post('/job/{job}/photo-version', [FieldJobController::class, 'jobPhotoVersionStart'])->name('job.photo-version.start');
    Route::put('/job/{job}/photo-version', [FieldJobController::class, 'jobPhotoVersionSave'])->name('job.photo-version.save');
    Route::put('/job/{job}/photo-revert', [FieldJobController::class, 'jobPhotoVersionRevert'])->name('job.photo-revert');
    Route::post('/job/{job}/complete', [FieldJobController::class, 'jobComplete'])->name('job.complete');
    Route::get('/job/{job}/report', [FieldJobController::class, 'jobReport'])->name('job.report');
    Route::get('/job/{job}/report/pdf', [FieldJobController::class, 'jobReportPdf'])->name('job.report-pdf');
    Route::post('/job/{job}/report', [FieldJobController::class, 'jobGenerate'])->name('job.generate');
    Route::post('/job/{job}/approve', [FieldJobController::class, 'jobApprove'])->name('job.approve');
    Route::post('/job/{job}/refuse', [FieldJobController::class, 'jobRefuse'])->name('job.refuse');

    Route::get('/quotes', [QuoteController::class, 'quoteList'])->name('quote.list');
    Route::get('/quote/new', [QuoteController::class, 'quoteNew'])->name('quote.new');
    Route::post('/quote', [QuoteController::class, 'quoteCreate'])->name('quote.create');
    Route::get('/quote/{quote}', [QuoteController::class, 'quoteEdit'])->name('quote.edit');
    Route::put('/quote/{quote}', [QuoteController::class, 'quoteUpdate'])->name('quote.update');
    Route::delete('/quote/{quote}', [QuoteController::class, 'quoteDelete'])->name('quote.delete');

    Route::get('/invoices', [InvoiceController::class, 'invoiceList'])->name('invoice.list');
    Route::get('/invoice/data', [InvoiceController::class, 'invoiceData'])->name('invoice.data');
    Route::get('/invoice/{invoice}', [InvoiceController::class, 'invoiceEdit'])->name('invoice.edit');
    Route::put('/invoice/{invoice}', [InvoiceController::class, 'invoiceUpdate'])->name('invoice.update');
    Route::delete('/invoice/{invoice}', [InvoiceController::class, 'invoiceDelete'])->name('invoice.delete');

    Route::post('/media', [MediaController::class, 'store'])->name('media.store');

    Route::get('/notifications', [NotificationController::class, 'notifications'])->name('notifications.index');
    Route::get('/notifications/data', [NotificationController::class, 'notificationData'])->name('notifications.data');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.mark-read');
    Route::post('/notifications/{id}/unread', [NotificationController::class, 'markAsUnread'])->name('notifications.mark-unread');
    Route::post('/notifications/{id}/dismiss', [NotificationController::class, 'dismiss'])->name('notifications.dismiss');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
    Route::redirect('/notifications/preferences', '/settings/notifications')->name('notifications.preferences');
    Route::post('/notifications/preferences', [NotificationController::class, 'updatePreferences'])->name('notifications.update-preferences');
    Route::get('/notifications/stats', [NotificationController::class, 'getStats'])->name('notifications.stats');
    Route::post('/notifications/test', [NotificationController::class, 'createTest'])->name('notifications.test');
    Route::post('/notifications/cleanup', [NotificationController::class, 'cleanup'])->name('notifications.cleanup');

    Route::post('/ui/mode', [UiModeController::class, 'setUiMode'])->name('ui.mode');
    Route::get('/dashboard', [UiModeController::class, 'setDashboard'])->name('dashboard');

    Route::get('/select/country', [SelectController::class, 'countrySelect'])->name('select.country');
    Route::get('/select/user', [SelectController::class, 'userSelect'])->name('select.user');
    Route::get('/select/user-by-permission', [SelectController::class, 'userByPermission'])->name('select.userByPermission');
    Route::get('/select/contractor', [SelectController::class, 'contractorSelect'])->name('select.contractor');
    Route::get('/select/site/{parentable_type?}/{parentable_id?}', [SelectController::class, 'siteSelect'])->name('select.site');
    Route::get('/select/client', [SelectController::class, 'clientSelect'])->name('select.client');

    Route::get('/users', [UserController::class, 'userList'])->name('user.list');
    Route::get('/user/data', [UserController::class, 'userData'])->name('user.data');
    Route::get('/user/invite', [InvitationController::class, 'invitationNew'])->name('user.invite');
    Route::post('/user/invite', [InvitationController::class, 'invitationCreate'])->name('user.invite.create');
    Route::get('/user/new', [UserController::class, 'userNew'])->name('user.new');
    Route::get('/user/{user}', [UserController::class, 'userEdit'])->name('user.edit');
    Route::post('/user', [UserController::class, 'userCreate'])->name('user.create');
    Route::put('/user/{user}', [UserController::class, 'userUpdate'])->name('user.update');
    Route::delete('/user/{user}', [UserController::class, 'userDelete'])->name('user.delete');
    Route::post('/user/{user}/send-reset-password', [UserController::class, 'sendResetPasswordEmail'])->name('user.sendResetPassword');

    Route::get('/sites', [SiteController::class, 'siteList'])->name('site.list');
    Route::get('/site/data', [SiteController::class, 'siteData'])->name('site.data');
    Route::get('/site/clients', [SiteController::class, 'siteClientOptions'])->name('site.clients');
    Route::get('/site/new', [SiteController::class, 'siteNew'])->name('site.new');
    Route::get('/site/{site}', [SiteController::class, 'siteView'])->name('site.view');
    Route::get('/site/{site}/edit', [SiteController::class, 'siteEdit'])->name('site.edit');
    Route::post('/site', [SiteController::class, 'siteCreate'])->name('site.create');
    Route::put('/site/{site}', [SiteController::class, 'siteUpdate'])->name('site.update');
    Route::delete('/site/{site}', [SiteController::class, 'siteDelete'])->name('site.delete');

    Route::get('/site/{site}/antenna/data', [AntennaController::class, 'antennaData'])->name('antenna.data');
    Route::get('/site/{site}/antenna/new', [AntennaController::class, 'antennaNew'])->name('antenna.new');
    Route::post('/site/{site}/antenna', [AntennaController::class, 'antennaCreate'])->name('antenna.create');
    Route::get('/site/{site}/antenna/{antenna}', [AntennaController::class, 'antennaView'])->name('antenna.view');
    Route::get('/site/{site}/antenna/{antenna}/edit', [AntennaController::class, 'antennaEdit'])->name('antenna.edit');
    Route::put('/site/{site}/antenna/{antenna}', [AntennaController::class, 'antennaUpdate'])->name('antenna.update');
    Route::delete('/site/{site}/antenna/{antenna}', [AntennaController::class, 'antennaDelete'])->name('antenna.delete');
    Route::post('/site/{site}/antenna/{antenna}/reorder', [AntennaController::class, 'antennaReorder'])->name('antenna.reorder');

    Route::get('/site/{site}/antenna/{antenna}/port/data', [PortController::class, 'portData'])->name('port.data');
    Route::get('/site/{site}/antenna/{antenna}/port/new', [PortController::class, 'portNew'])->name('port.new');
    Route::post('/site/{site}/antenna/{antenna}/port', [PortController::class, 'portCreate'])->name('port.create');
    Route::get('/site/{site}/antenna/{antenna}/port/{port}', [PortController::class, 'portView'])->name('port.view');
    Route::get('/site/{site}/antenna/{antenna}/port/{port}/edit', [PortController::class, 'portEdit'])->name('port.edit');
    Route::put('/site/{site}/antenna/{antenna}/port/{port}', [PortController::class, 'portUpdate'])->name('port.update');
    Route::delete('/site/{site}/antenna/{antenna}/port/{port}', [PortController::class, 'portDelete'])->name('port.delete');

    Route::get('/site/{site}/antenna/{antenna}/radio/data', [RadioController::class, 'radioData'])->name('radio.data');
    Route::get('/site/{site}/antenna/{antenna}/radio/new', [RadioController::class, 'radioNew'])->name('radio.new');
    Route::post('/site/{site}/antenna/{antenna}/radio', [RadioController::class, 'radioCreate'])->name('radio.create');
    Route::get('/site/{site}/antenna/{antenna}/radio/{radio}', [RadioController::class, 'radioView'])->name('radio.view');
    Route::get('/site/{site}/antenna/{antenna}/radio/{radio}/edit', [RadioController::class, 'radioEdit'])->name('radio.edit');
    Route::put('/site/{site}/antenna/{antenna}/radio/{radio}', [RadioController::class, 'radioUpdate'])->name('radio.update');
    Route::delete('/site/{site}/antenna/{antenna}/radio/{radio}', [RadioController::class, 'radioDelete'])->name('radio.delete');

    Route::get('/site/{site}/microwave/data', [MicrowaveController::class, 'microwaveData'])->name('microwave.data');
    Route::get('/site/{site}/microwave/new', [MicrowaveController::class, 'microwaveNew'])->name('microwave.new');
    Route::post('/site/{site}/microwave', [MicrowaveController::class, 'microwaveCreate'])->name('microwave.create');
    Route::get('/site/{site}/microwave/{microwave}', [MicrowaveController::class, 'microwaveView'])->name('microwave.view');
    Route::get('/site/{site}/microwave/{microwave}/edit', [MicrowaveController::class, 'microwaveEdit'])->name('microwave.edit');
    Route::put('/site/{site}/microwave/{microwave}', [MicrowaveController::class, 'microwaveUpdate'])->name('microwave.update');
    Route::delete('/site/{site}/microwave/{microwave}', [MicrowaveController::class, 'microwaveDelete'])->name('microwave.delete');
    Route::post('/site/{site}/microwave/{microwave}/reorder', [MicrowaveController::class, 'microwaveReorder'])->name('microwave.reorder');

    Route::get('/site/{site}/microwave/{microwave}/rau/data', [RauController::class, 'rauData'])->name('rau.data');
    Route::get('/site/{site}/microwave/{microwave}/rau/new', [RauController::class, 'rauNew'])->name('rau.new');
    Route::post('/site/{site}/microwave/{microwave}/rau', [RauController::class, 'rauCreate'])->name('rau.create');
    Route::get('/site/{site}/microwave/{microwave}/rau/{rau}', [RauController::class, 'rauView'])->name('rau.view');
    Route::get('/site/{site}/microwave/{microwave}/rau/{rau}/edit', [RauController::class, 'rauEdit'])->name('rau.edit');
    Route::put('/site/{site}/microwave/{microwave}/rau/{rau}', [RauController::class, 'rauUpdate'])->name('rau.update');
    Route::delete('/site/{site}/microwave/{microwave}/rau/{rau}', [RauController::class, 'rauDelete'])->name('rau.delete');

    Route::get('/site/{site}/fwa/data', [FwaController::class, 'fwaData'])->name('fwa.data');
    Route::get('/site/{site}/fwa/new', [FwaController::class, 'fwaNew'])->name('fwa.new');
    Route::post('/site/{site}/fwa', [FwaController::class, 'fwaCreate'])->name('fwa.create');
    Route::get('/site/{site}/fwa/{fwa}', [FwaController::class, 'fwaView'])->name('fwa.view');
    Route::get('/site/{site}/fwa/{fwa}/edit', [FwaController::class, 'fwaEdit'])->name('fwa.edit');
    Route::put('/site/{site}/fwa/{fwa}', [FwaController::class, 'fwaUpdate'])->name('fwa.update');
    Route::delete('/site/{site}/fwa/{fwa}', [FwaController::class, 'fwaDelete'])->name('fwa.delete');
    Route::post('/site/{site}/fwa/{fwa}/reorder', [FwaController::class, 'fwaReorder'])->name('fwa.reorder');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');

        Route::get('/invite', [InvitationController::class, 'adminInvitationNew'])->name('invitation.new');
        Route::post('/invite', [InvitationController::class, 'adminInvitationCreate'])->name('invitation.create');

        Route::get('/select/role', [AdminSelectController::class, 'roleSelect'])->name('select.role');
        Route::get('/select/country', [AdminSelectController::class, 'countrySelect'])->name('select.country');
        Route::get('/select/user', [AdminSelectController::class, 'userSelect'])->name('select.user');
        Route::get('/select/client', [AdminSelectController::class, 'clientSelect'])->name('select.client');
        Route::get('/select/contractor', [AdminSelectController::class, 'contractorSelect'])->name('select.contractor');
        Route::get('/select/site', [AdminSelectController::class, 'siteSelect'])->name('select.site');

        Route::get('/settings', [AdminSettingController::class, 'settingList'])->name('setting.list');
        Route::get('/setting/data', [AdminSettingController::class, 'settingData'])->name('setting.data');
        Route::get('/setting/options', [AdminSettingController::class, 'settingOptions'])->name('setting.options');
        Route::get('/setting/new', [AdminSettingController::class, 'settingNew'])->name('setting.new');
        Route::get('/setting/{setting}', [AdminSettingController::class, 'settingEdit'])->name('setting.edit');
        Route::post('/setting', [AdminSettingController::class, 'settingCreate'])->name('setting.create');
        Route::put('/setting/{setting}', [AdminSettingController::class, 'settingUpdate'])->name('setting.update');
        Route::delete('/setting/{setting}', [AdminSettingController::class, 'settingDelete'])->name('setting.delete');

        Route::get('/currencies', [AdminCurrencyController::class, 'currencyList'])->name('currency.list');
        Route::get('/currency/data', [AdminCurrencyController::class, 'currencyData'])->name('currency.data');
        Route::get('/currency/new', [AdminCurrencyController::class, 'currencyNew'])->name('currency.new');
        Route::post('/currency', [AdminCurrencyController::class, 'currencyCreate'])->name('currency.create');
        Route::get('/currency/{currency}', [AdminCurrencyController::class, 'currencyEdit'])->name('currency.edit');
        Route::put('/currency/{currency}', [AdminCurrencyController::class, 'currencyUpdate'])->name('currency.update');
        Route::delete('/currency/{currency}', [AdminCurrencyController::class, 'currencyDelete'])->name('currency.delete');

        Route::get('/media', [AdminMediaController::class, 'mediaList'])->name('media.list');
        Route::get('/media/data', [AdminMediaController::class, 'mediaData'])->name('media.data');
        Route::get('/media/{media}', [AdminMediaController::class, 'mediaShow'])->name('media.show');

        Route::get('/api-logs', [AdminApiLogController::class, 'list'])->name('api-log.list');
        Route::get('/api-log/data', [AdminApiLogController::class, 'data'])->name('api-log.data');
        Route::get('/api-log/{apiLog}', [AdminApiLogController::class, 'view'])->name('api-log.view');
        Route::put('/api-log/settings', [AdminApiLogController::class, 'updateSettings'])->name('api-log.settings.update');
        Route::delete('/api-log/clear', [AdminApiLogController::class, 'clear'])->name('api-log.clear');

        Route::get('/ai-logs', [AdminAiLogController::class, 'list'])->name('ai-log.list');
        Route::get('/ai-log/data', [AdminAiLogController::class, 'data'])->name('ai-log.data');
        Route::get('/ai-log/{aiLog}', [AdminAiLogController::class, 'view'])->name('ai-log.view');
        Route::put('/ai-log/settings', [AdminAiLogController::class, 'updateSettings'])->name('ai-log.settings.update');
        Route::delete('/ai-log/clear', [AdminAiLogController::class, 'clear'])->name('ai-log.clear');

        Route::get('/users', [AdminUserController::class, 'userList'])->name('user.list');
        Route::get('/user/data', [AdminUserController::class, 'userData'])->name('user.data');
        Route::get('/user/new', [AdminUserController::class, 'userNew'])->name('user.new');
        Route::get('/user/{user}', [AdminUserController::class, 'userEdit'])->name('user.edit');
        Route::post('/user', [AdminUserController::class, 'userCreate'])->name('user.create');
        Route::put('/user/{user}', [AdminUserController::class, 'userUpdate'])->name('user.update');
        Route::delete('/user/{user}', [AdminUserController::class, 'userDelete'])->name('user.delete');
        Route::delete('/user/{user}/force-delete', [AdminUserController::class, 'userForceDelete'])->name('user.force-delete');
        Route::post('/user/{user}/restore', [AdminUserController::class, 'userRestore'])->name('user.restore');
        Route::post('/user/{user}/erase-personal-information', [AdminUserController::class, 'userErasePersonalInformation'])->name('user.erase-personal-information');
        Route::post('/user/{user}/send-reset-password', [AdminUserController::class, 'sendResetPasswordEmail'])->name('user.sendResetPassword');

        Route::get('/roles', [AdminUserController::class, 'roleList'])->name('role.list');
        Route::get('/role/data', [AdminUserController::class, 'roleData'])->name('role.data');
        Route::get('/role/new', [AdminUserController::class, 'roleNew'])->name('role.new');
        Route::get('/role/{role}', [AdminUserController::class, 'roleEdit'])->name('role.edit');
        Route::post('/role', [AdminUserController::class, 'roleCreate'])->name('role.create');
        Route::put('/role/{role}', [AdminUserController::class, 'roleUpdate'])->name('role.update');
        Route::delete('/role/{role}', [AdminUserController::class, 'roleDelete'])->name('role.delete');

        Route::get('/contractors', [AdminContractorController::class, 'contractorList'])->name('contractor.list');
        Route::get('/contractor/data', [AdminContractorController::class, 'contractorData'])->name('contractor.data');
        Route::get('/contractor/new', [AdminContractorController::class, 'contractorNew'])->name('contractor.new');
        Route::get('/contractor/edit/{contractor}', [AdminContractorController::class, 'contractorEdit'])->name('contractor.edit');
        Route::post('/contractor/create', [AdminContractorController::class, 'contractorCreate'])->name('contractor.create');
        Route::put('/contractor/{contractor}', [AdminContractorController::class, 'contractorUpdate'])->name('contractor.update');
        Route::delete('/contractor/{contractor}', [AdminContractorController::class, 'contractorDelete'])->name('contractor.delete');
        Route::get('/contractor/goto/{contractor}', [AdminContractorController::class, 'contractorGoto'])->name('contractor.goto');

        Route::get('/clients', [AdminClientController::class, 'clientList'])->name('client.list');
        Route::get('/client/data', [AdminClientController::class, 'clientData'])->name('client.data');
        Route::get('/client/new', [AdminClientController::class, 'clientNew'])->name('client.new');
        Route::get('/client/edit/{client}', [AdminClientController::class, 'clientEdit'])->name('client.edit');
        Route::post('/client/create', [AdminClientController::class, 'clientCreate'])->name('client.create');
        Route::put('/client/{client}', [AdminClientController::class, 'clientUpdate'])->name('client.update');
        Route::delete('/client/{client}', [AdminClientController::class, 'clientDelete'])->name('client.delete');
        Route::get('/client/goto/{client}', [AdminClientController::class, 'clientGoto'])->name('client.goto');
    });

    Route::prefix('contractor')->name('contractor.')->group(function () {
        Route::get('/dashboard', [ContractorController::class, 'dashboard'])->name('dashboard');

        Route::get('/', [ContractorController::class, 'show'])->name('show');
        Route::get('/edit', [ContractorController::class, 'contractorEdit'])->name('edit');
        Route::put('/edit', [ContractorController::class, 'contractorUpdate'])->name('update');

        Route::get('/clients', [ContractorClientController::class, 'clientList'])->name('client.list');
        Route::get('/client/data', [ContractorClientController::class, 'clientData'])->name('client.data');
        Route::get('/client/new', [ContractorClientController::class, 'clientNew'])->name('client.new');
        Route::get('/client/sites', [ContractorClientController::class, 'clientSiteSearch'])->name('client.sites');
        Route::post('/client', [ContractorClientController::class, 'clientCreate'])->name('client.create');
        Route::get('/client/{client}', [ContractorClientController::class, 'clientEdit'])->name('client.edit');
        Route::put('/client/{client}', [ContractorClientController::class, 'clientUpdate'])->name('client.update');
        Route::delete('/client/{client}', [ContractorClientController::class, 'clientDelete'])->name('client.delete');
        Route::post('/client/{client}/site', [ContractorClientController::class, 'clientAssignSite'])->name('client.assign-site');

    });

    Route::prefix('client')->name('client.')->group(function () {
        Route::get('/dashboard', [ClientController::class, 'dashboard'])->name('dashboard');

        Route::get('/', [ClientController::class, 'show'])->name('show');
        Route::get('/edit', [ClientController::class, 'clientEdit'])->name('edit');
        Route::put('/edit', [ClientController::class, 'clientUpdate'])->name('update');
    });

});

require __DIR__.'/settings.php';
