<?php

use App\Enums\ConversationLanguage;
use App\Enums\ConversationLanguageSource;
use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\UserRole;
use App\Livewire\Dashboard\OperatorDashboard;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Tag;
use App\Models\User;
use App\Services\Dashboard\DashboardMetrics;
use App\Services\Dashboard\OperatorPresence;
use App\Services\Dashboard\WhatsAppHealth;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

test('admin and supervisor have the analytics dashboard with real messages and tags', function (UserRole $role): void {
    config(['cache.stores.array.serialize' => true]);
    Cache::purge('array');
    Cache::put('dashboard:analytics:7', [
        'volume' => [['label' => '13/12', 'first' => 0, 'second' => 0]],
        'languages' => collect(),
        'categories' => collect(),
        'categoryTotal' => 0,
    ], 20);

    $user = User::factory()->withRole($role)->create();
    $conversation = Conversation::factory()->for(Contact::factory()->state(['language' => ConversationLanguage::Spanish]), 'contact')
        ->create(['started_at' => now()->subDays(10), 'last_message_at' => now()->subDays(10)]);
    $conversation->tags()->attach(Tag::factory()->create(['name' => 'Reservas', 'color' => '#f5c451']));
    Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $conversation->contact_id,
        'direction' => MessageDirection::Inbound,
        'origin' => MessageOrigin::Customer,
        'created_at' => now()->subDays(10),
    ]);

    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSee('Volumen de mensajes')
        ->assertSee('Presencia del equipo')
        ->assertSee('Sin mensajes en este período.')
        ->assertDontSee('Tu estado manual');

    Livewire::actingAs($user)->test(OperatorDashboard::class)
        ->assertDontSee('Reservas')
        ->call('setRange', 30)
        ->assertSee('Reservas')
        ->assertSeeHtml('border-color: #f5c451;')
        ->assertSee('Español')
        ->assertSee('Entrantes (1)')
        ->call('$refresh')->assertOk()
        ->assertSee('Reservas')
        ->assertSee('Español')
        ->call('setManualStatus', 'busy')->assertForbidden();
})->with([UserRole::Admin, UserRole::Supervisor]);

test('the admin dashboard counts messages using the resolved conversation language', function (): void {
    $this->freezeTime();

    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $languageCases = [
        [null, ConversationLanguage::English, ConversationLanguageSource::Text, null],
        [ConversationLanguage::French, ConversationLanguage::English, ConversationLanguageSource::Text, null],
        [ConversationLanguage::French, ConversationLanguage::English, ConversationLanguageSource::Text, ConversationLanguage::Spanish],
        [ConversationLanguage::French, ConversationLanguage::English, ConversationLanguageSource::PhonePrefix, null],
        [null, ConversationLanguage::Portuguese, ConversationLanguageSource::PhonePrefix, null],
        [null, null, null, null],
    ];

    foreach ($languageCases as [$contactLanguage, $detectedLanguage, $source, $manualLanguage]) {
        $contact = Contact::factory()->create(['language' => $contactLanguage]);
        $conversation = Conversation::factory()->for($contact)->create([
            'manual_language' => $manualLanguage,
            'detected_language' => $detectedLanguage,
            'detected_language_source' => $source,
        ]);
        Message::factory()->inbound()->for($contact)->for($conversation)->create();
    }

    $dashboard = Livewire::actingAs($admin)->test(OperatorDashboard::class)->assertOk();

    expect(array_column($dashboard->viewData('languages'), 'total', 'label'))->toEqual([
        'Inglés' => 2,
        'Español' => 1,
        'Francés' => 1,
        'Portugués' => 1,
        'Sin clasificar' => 1,
    ]);
    $dashboard->assertSee('Inglés');
});

test('top categories include old conversations with activity in the selected range', function (): void {
    $this->freezeTime();

    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $recentConversation = Conversation::factory()->create([
        'started_at' => now()->subDays(100),
        'last_message_at' => now()->subHour(),
    ]);
    $recentConversation->tags()->attach(Tag::factory()->create(['name' => 'Visitas recientes']));
    $olderConversation = Conversation::factory()->create([
        'started_at' => now()->subDays(120),
        'last_message_at' => now()->subDays(10),
    ]);
    $olderConversation->tags()->attach(Tag::factory()->create(['name' => 'Consultas anteriores']));
    Conversation::factory()->create(['started_at' => now()->subDay(), 'last_message_at' => null]);

    Livewire::actingAs($admin)->test(OperatorDashboard::class)
        ->assertOk()
        ->assertSee('Visitas recientes')
        ->assertSee('50% · 1')
        ->assertDontSee('Consultas anteriores')
        ->call('setRange', 30)
        ->assertOk()
        ->assertSee('Visitas recientes')
        ->assertSee('Consultas anteriores')
        ->assertSee('33% · 1');
});

test('operator sees actionable chats and only their own expiring WhatsApp windows', function (): void {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $colleague = User::factory()->withRole(UserRole::Operator)->create();
    $own = Conversation::factory()->for(Contact::factory()->state(['display_name' => 'Mi contacto WABA', 'language' => ConversationLanguage::Spanish]), 'contact')
        ->create(['assigned_operator_id' => $operator->id, 'status' => ConversationStatus::Assigned]);
    $other = Conversation::factory()->for(Contact::factory()->state(['display_name' => 'Contacto privado']), 'contact')
        ->create(['assigned_operator_id' => $colleague->id, 'status' => ConversationStatus::Assigned]);

    foreach ([$own, $other] as $conversation) {
        Message::factory()->create([
            'conversation_id' => $conversation->id,
            'contact_id' => $conversation->contact_id,
            'direction' => MessageDirection::Inbound,
            'origin' => MessageOrigin::Customer,
            'received_at' => now()->subHours(21),
            'created_at' => now()->subHour(),
            'whatsapp_message_id' => Str::uuid()->toString(),
        ]);
    }

    $this->actingAs($operator)->get(route('dashboard'))->assertOk()
        ->assertSee('Mis chats pendientes (1)')
        ->assertSee('Salud WABA')
        ->assertSee('1 por caducar')
        ->assertSee('Mi contacto WABA')
        ->assertDontSee('Contacto privado')
        ->assertDontSee('Meta del día')
        ->assertDontSee('Volumen de mensajes');

    $metrics = app(DashboardMetrics::class);
    expect($metrics->recent($operator, 'es')->pluck('conversation_id')->all())->toBe([$own->id])
        ->and($metrics->recent($operator, 'de'))->toBeEmpty();

    Livewire::actingAs($operator)->test(OperatorDashboard::class)
        ->call('setManualStatus', 'busy')->assertOk()->call('$refresh')->assertOk();
    expect($operator->operatorStatus()->first()->status->value)->toBe('busy');

    Livewire::actingAs($operator)->test(OperatorDashboard::class)
        ->call('setRange', 30)->assertForbidden();
});

test('outgoing activity and pending replies exclude automatic and failed sends', function (): void {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $colleague = User::factory()->withRole(UserRole::Operator)->create();
    User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create(['assigned_operator_id' => $operator->id, 'status' => ConversationStatus::Assigned]);
    $attributes = ['conversation_id' => $conversation->id, 'contact_id' => $conversation->contact_id];

    Message::factory()->create($attributes + [
        'direction' => MessageDirection::Inbound,
        'origin' => MessageOrigin::Customer,
        'created_at' => now()->subHour(),
    ]);

    foreach ([[MessageOrigin::System, MessageStatus::Sent], [MessageOrigin::Operator, MessageStatus::Failed]] as [$origin, $status]) {
        Message::factory()->create($attributes + [
            'direction' => MessageDirection::Outbound,
            'origin' => $origin,
            'status' => $status,
            'operator_id' => $colleague->id,
            'sent_at' => now(),
        ]);
    }

    $metrics = app(DashboardMetrics::class);
    expect($metrics->myUnanswered($operator)->count())->toBe(1)
        ->and(collect($metrics->personalActivity($operator))->sum('second'))->toEqual(0);

    Message::factory()->create($attributes + [
        'direction' => MessageDirection::Outbound,
        'origin' => MessageOrigin::Operator,
        'status' => MessageStatus::Delivered,
        'operator_id' => $colleague->id,
        'sent_at' => now(),
    ]);

    expect($metrics->myUnanswered($operator)->count())->toBe(0)
        ->and(collect($metrics->personalActivity($operator))->sum('second'))->toEqual(0.5);
});

test('presence expires independently of login and logout removes the current session', function (): void {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $tab = Str::uuid()->toString();

    $this->postJson(route('operator-presence'), ['tab' => $tab, 'focused' => true])->assertUnauthorized();
    $this->actingAs($operator)->postJson(route('operator-presence'), ['tab' => $tab, 'focused' => true])->assertNoContent();

    $presence = app(OperatorPresence::class);
    expect($presence->forUsers([$operator->id])[$operator->id])->toBe(['connected' => true, 'active' => true]);

    $this->travel(61)->seconds();
    expect($presence->forUsers([$operator->id])[$operator->id])->toBe(['connected' => true, 'active' => false]);

    $this->withCookie(config('session.cookie'), session()->getId())->post(route('logout'))->assertRedirect();
    expect($presence->forUsers([$operator->id])[$operator->id])->toBe(['connected' => false, 'active' => false]);
});

test('presence keeps a user active while another tab has focus', function (): void {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $presence = app(OperatorPresence::class);

    $presence->report($operator->id, 'first-session', 'first-tab', true);
    $this->travel(30)->seconds();
    $presence->report($operator->id, 'second-session', 'second-tab', true);
    $presence->report($operator->id, 'first-session', 'first-tab', false);
    $this->travel(20)->seconds();
    $presence->report($operator->id, 'second-session', 'second-tab', true);
    $this->travel(41)->seconds();

    expect($presence->forUsers([$operator->id])[$operator->id])->toBe(['connected' => true, 'active' => true]);
    $presence->disconnect($operator->id, 'second-session');
    expect($presence->forUsers([$operator->id])[$operator->id])->toBe(['connected' => true, 'active' => false]);
});

test('daily queue captures are refreshed and become history the next day', function (): void {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $metrics = app(DashboardMetrics::class);
    $metrics->captureQueue();
    Conversation::factory()->create(['assigned_operator_id' => $admin->id, 'status' => ConversationStatus::Assigned]);
    $metrics->captureQueue();

    expect($metrics->queueHistory($admin, 7))->toBe([]);
    $this->travel(1)->days();
    $history = $metrics->queueHistory($admin, 7);
    expect($history)->toHaveCount(1)
        ->and($history[0]['mine'])->toBe(1)
        ->and($history[0]['active'])->toBe(1);
});

test('WhatsApp quality can be shown if Meta does not return the portfolio limit', function (): void {
    config(['services.whatsapp.phone_number_id' => 'test-number', 'services.whatsapp.access_token' => 'test-token']);
    Http::fake(fn (Request $request) => str_contains($request->url(), 'quality_rating')
        ? Http::response(['quality_rating' => 'GREEN'])
        : Http::response([], 400));

    $health = app(WhatsAppHealth::class);
    $health->refreshMeta(app(WhatsAppClient::class));
    $user = User::factory()->withRole(UserRole::Admin)->create();

    expect($health->summary($user, true)['meta'])->toMatchArray([
        'quality' => 'Alta',
        'limit' => null,
        'quality_status' => 200,
        'limit_status' => 400,
    ]);
    Http::assertSentCount(2);
});
