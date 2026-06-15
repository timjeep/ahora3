<?php

use App\Http\Controllers\AdminAiLogController;
use App\Http\Controllers\AdminApiLogController;
use App\Http\Controllers\AdminClientController;
use App\Http\Controllers\AdminContractorController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminSelectController;
use App\Http\Controllers\AdminSettingController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AntennaController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ContractorController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\FwaController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MicrowaveController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\RauController;
use App\Http\Controllers\SelectController;
use App\Http\Controllers\SiteController;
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

Route::get('policies/contact', [FeedbackController::class, 'contact'])->name('policies.contact');
Route::post('/policies/contact', [FeedbackController::class, 'contact'])->name('policies.contact.save');

// Public invitation acceptance routes
Route::get('/invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
Route::post('/invitation/{token}/accept', [InvitationController::class, 'accept'])->name('invitation.accept');

Route::middleware(['auth', 'verified'])->group(function () {

    // Feedback Route
    Route::post('/feedback', [FeedbackController::class, 'store'])->name('feedback.store');

    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::inertia('report-builder/prototype', 'ReportBuilderPrototype')->name(
        'report-builder.prototype',
    );

    Route::get('/notifications', [NotificationController::class, 'notifications'])->name('notifications.index');
    Route::get('/notifications/data', [NotificationController::class, 'notificationData'])->name('notifications.data');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.mark-read');
    Route::post('/notifications/{id}/unread', [NotificationController::class, 'markAsUnread'])->name('notifications.mark-unread');
    Route::post('/notifications/{id}/dismiss', [NotificationController::class, 'dismiss'])->name('notifications.dismiss');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
    Route::get('/notifications/preferences', [NotificationController::class, 'getPreferences'])->name('notifications.preferences');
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
    Route::get('/user/new', [UserController::class, 'userNew'])->name('user.new');
    Route::get('/user/{user}', [UserController::class, 'userEdit'])->name('user.edit');
    Route::post('/user', [UserController::class, 'userCreate'])->name('user.create');
    Route::put('/user/{user}', [UserController::class, 'userUpdate'])->name('user.update');
    Route::delete('/user/{user}', [UserController::class, 'userDelete'])->name('user.delete');
    Route::post('/user/{user}/send-reset-password', [UserController::class, 'sendResetPasswordEmail'])->name('user.sendResetPassword');

    Route::get('/sites', [SiteController::class, 'siteList'])->name('site.list');
    Route::get('/site/data', [SiteController::class, 'siteData'])->name('site.data');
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
        Route::get('/setting/new', [AdminSettingController::class, 'settingNew'])->name('setting.new');
        Route::get('/setting/{setting}', [AdminSettingController::class, 'settingEdit'])->name('setting.edit');
        Route::post('/setting', [AdminSettingController::class, 'settingCreate'])->name('setting.create');
        Route::put('/setting/{setting}', [AdminSettingController::class, 'settingUpdate'])->name('setting.update');
        Route::delete('/setting/{setting}', [AdminSettingController::class, 'settingDelete'])->name('setting.delete');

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

        Route::get('/edit', [ContractorController::class, 'contractorEdit'])->name('edit');
        Route::put('/edit', [ContractorController::class, 'contractorUpdate'])->name('update');

    });

    Route::prefix('client')->name('client.')->group(function () {
        Route::get('/dashboard', [ClientController::class, 'dashboard'])->name('dashboard');

        Route::get('/edit', [ClientController::class, 'clientEdit'])->name('edit');
        Route::put('/edit', [ClientController::class, 'clientUpdate'])->name('update');
    });

});

require __DIR__.'/settings.php';
