<?php

use App\Http\Controllers\Conversations\AttachmentController;
use App\Http\Controllers\Conversations\DesktopNotificationController;
use App\Http\Controllers\Dashboard\DataDeletionController;
use App\Http\Controllers\Dashboard\LogsController;
use App\Http\Controllers\Dashboard\OperatorPresenceController;
use App\Http\Controllers\Dashboard\RefreshWhatsAppHealthController;
use App\Http\Controllers\WhatsApp\WhatsAppWebhookController;
use App\Http\Middleware\EnsureTeamMembership;
use App\Livewire\Contacts\ContactInbox;
use App\Livewire\Conversations\ConversationInbox;
use App\Livewire\Conversations\StartConversation;
use App\Livewire\Dashboard\OperatorDashboard;
use App\Livewire\Settings\ConversationReopeningTemplatesManager;
use App\Livewire\Settings\ConversationStarterTemplatesManager;
use App\Livewire\Settings\SettingsPage;
use App\Livewire\Settings\TagsManager;
use App\Livewire\Settings\UsersManager;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::view('/privacy-policy', 'legal.privacy-policy')->name('legal.privacy-policy');
Route::view('/data-deletion', 'legal.data-deletion')->name('legal.data-deletion');
Route::view('/terms', 'legal.terms')->name('legal.terms');

Route::middleware(['auth'])->group(function () {
    Route::livewire('invitations/{invitation}/accept', 'pages::teams.accept-invitation')->name('invitations.accept');
    Route::get('/dashboard', OperatorDashboard::class)->middleware('role:admin,supervisor,operator')->name('dashboard');
    Route::post('/operator-presence', OperatorPresenceController::class)
        ->middleware(['role:admin,supervisor,operator', 'throttle:120,1'])
        ->name('operator-presence');
    Route::get('/conversations', ConversationInbox::class)->name('conversations.index');
    Route::get('/conversations/desktop-notifications', DesktopNotificationController::class)->name('conversations.desktop-notifications');
    Route::get('/conversations/{conversation}', ConversationInbox::class)->name('conversations.show');
    Route::get('/contacts', ContactInbox::class)->name('contacts.index');
    Route::livewire('/contacts/{contact}/chat', StartConversation::class)->name('contacts.chat');
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])
        ->name('attachments.show');
});

Route::middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/logs', LogsController::class)->name('logs.index');
    Route::get('/logs/webhooks/{webhook}/payload', [LogsController::class, 'showPayload'])
        ->whereNumber('webhook')
        ->name('logs.webhooks.payload');
    Route::delete('/logs', [LogsController::class, 'destroy'])->name('logs.destroy');
    Route::post('/dashboard/whatsapp-health', RefreshWhatsAppHealthController::class)
        ->middleware('throttle:whatsapp-health')
        ->name('dashboard.whatsapp-health.refresh');
});

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::view('dashboard', 'dashboard')->name('team.dashboard');
    });

Route::middleware(['auth', 'role:admin,supervisor'])->group(function () {
    Route::get('/settings', SettingsPage::class)->name('settings.index');
    Route::prefix('settings/data-deletion')->name('data-deletion.')->controller(DataDeletionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/validate', 'preview')->middleware('throttle:30,1')->name('preview');
        Route::delete('/', 'destroy')->middleware('throttle:10,1')->name('destroy');
    });
    Route::livewire('/settings/conversation-starter-templates', ConversationStarterTemplatesManager::class)
        ->name('settings.conversation-starter-templates');
    Route::livewire('/settings/conversation-reopening-templates', ConversationReopeningTemplatesManager::class)
        ->name('settings.conversation-reopening-templates');
});

Route::middleware(['auth', 'role:admin,supervisor'])->group(function () {
    Route::get('/settings/users', UsersManager::class)->name('users.index');
});

Route::middleware(['auth', 'role:admin,supervisor,operator'])->group(function () {
    Route::get('/settings/tags', TagsManager::class)->name('tags.index');
});

Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify']);
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive']);

require __DIR__.'/settings.php';
