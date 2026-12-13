<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Models\WhatsAppWebhookEvent;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

test('only admins can open and clear the request logs or refresh Meta health', function (): void {
    $webhook = WhatsAppWebhookEvent::create(['payload_json' => '{}']);
    $payloadUrl = route('logs.webhooks.payload', $webhook);

    $this->get(route('logs.index'))->assertRedirect(route('login'));
    $this->get($payloadUrl)->assertRedirect(route('login'));
    $this->delete(route('logs.destroy'))->assertRedirect(route('login'));

    foreach ([UserRole::Operator, UserRole::Supervisor] as $role) {
        $this->actingAs(User::factory()->withRole($role)->create());
        $this->get(route('logs.index'))->assertForbidden();
        $this->get($payloadUrl)->assertForbidden();
        $this->delete(route('logs.destroy'))->assertForbidden();
        $this->post(route('dashboard.whatsapp-health.refresh'))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('href="'.route('logs.index').'"', false);
    }

    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create())
        ->get(route('dashboard'))->assertOk()->assertSee('href="'.route('logs.index').'"', false);
});

test('admins can inspect existing webhooks and filter processing failures', function (): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    $previous = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => '{"text":"contenido privado del webhook"}',
        'processed_at' => now(),
        'failed_at' => now()->subMinute(),
    ]);
    $failed = WhatsAppWebhookEvent::create([
        'event_type' => 'status',
        'payload_json' => '{}',
        'failed_at' => now(),
        'error_message' => 'datos privados de la excepción',
    ]);

    $this->get(route('logs.index'))->assertOk()
        ->assertSeeInOrder(['#'.$failed->id, '#'.$previous->id])
        ->assertSee('Procesado')
        ->assertSee('Fallido')
        ->assertSee('>Payload</th>', false)
        ->assertSee('Ver payload')
        ->assertSee(route('logs.webhooks.payload', $previous, absolute: false))
        ->assertSee(route('logs.webhooks.payload', $failed, absolute: false))
        ->assertDontSee('contenido privado del webhook')
        ->assertDontSee('datos privados de la excepción');

    $filtered = $this->get(route('logs.index', ['errors' => 1]))->assertOk();
    expect($filtered->viewData('logs')->pluck('id')->all())->toBe([$failed->id]);
});

test('admins can retrieve the formatted payload for the selected webhook', function (): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    WhatsAppWebhookEvent::create(['payload_json' => '{}']);
    $webhook = WhatsAppWebhookEvent::create([
        'payload_json' => '{"entry":[{"text":"Confirmación <mensaje>","metadata":{}}]}',
    ]);

    $response = $this->get(route('logs.webhooks.payload', $webhook));

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertContent(<<<'JSON'
            {
                "entry": [
                    {
                        "text": "Confirmación <mensaje>",
                        "metadata": {}
                    }
                ]
            }
            JSON);
    expect($response->headers->hasCacheControlDirective('no-store'))->toBeTrue();
});

test('the payload viewer returns the original body when it cannot be formatted as JSON', function (): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    $webhook = WhatsAppWebhookEvent::create(['payload_json' => '<contenido original>']);

    $this->get(route('logs.webhooks.payload', $webhook))->assertOk()->assertContent('<contenido original>');
});

test('the payload viewer returns 404 for a webhook that no longer exists', function (): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());

    $this->get(route('logs.webhooks.payload', 1))->assertNotFound();
});

test('Meta requests record successful responses, graph failures and connection failures', function (): void {
    config(['services.whatsapp.phone_number_id' => 'test-number', 'services.whatsapp.access_token' => 'private-token']);
    Http::fake([
        'graph.facebook.com/*' => Http::sequence()
            ->push(['quality_rating' => 'GREEN'])
            ->push(['error' => ['code' => 100, 'error_subcode' => 241, 'fbtrace_id' => 'Trace-123', 'message' => 'private-meta-detail']], 400)
            ->pushFailedConnection(),
        'example.com/*' => Http::response(),
    ]);

    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    $this->post(route('dashboard.whatsapp-health.refresh'))->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('Última consulta')->assertSee('Alta')->assertSee('Error HTTP 400');
    expect(fn () => app(WhatsAppClient::class)->getMediaMetadata('test-media'))->toThrow(ConnectionException::class);
    Http::get('https://example.com/');

    $this->assertDatabaseCount('whatsapp_api_requests', 3);
    $this->assertDatabaseHas('whatsapp_api_requests', ['operation' => 'quality_rating', 'method' => 'GET', 'http_status' => 200]);
    $this->assertDatabaseHas('whatsapp_api_requests', ['operation' => 'media_metadata', 'http_status' => null]);

    $this->get(route('logs.index', ['source' => 'meta', 'errors' => 1]))->assertOk()
        ->assertSee('Error de conexión')
        ->assertSee('HTTP 400')
        ->assertSee('Código 100 · Subcódigo 241')
        ->assertSee('Trace-123')
        ->assertDontSee('HTTP 200')
        ->assertDontSee('>Payload</th>', false)
        ->assertDontSee('Ver payload')
        ->assertDontSee('private-meta-detail')
        ->assertDontSee('private-token');
});

test('WABA health distinguishes an empty cache from an empty successful response', function (): void {
    config(['services.whatsapp.phone_number_id' => 'test-number', 'services.whatsapp.access_token' => 'test-token']);
    Http::fake(['graph.facebook.com/*' => Http::response([])]);

    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create())
        ->get(route('dashboard'))->assertOk()
        ->assertSee('Pendiente de consulta');
    Http::assertNothingSent();

    $this->post(route('dashboard.whatsapp-health.refresh'))->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('Sin dato de Meta')
        ->assertDontSee('Pendiente de consulta');
});

test('Meta refresh has a separate rate limit from presence reports and shows the retry time', function (): void {
    $this->freezeTime();
    config(['services.whatsapp.phone_number_id' => 'test-number', 'services.whatsapp.access_token' => 'test-token']);
    Http::preventStrayRequests();
    Http::fake(['graph.facebook.com/*' => Http::response(['quality_rating' => 'GREEN'])]);

    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    $presence = ['tab' => Str::uuid()->toString(), 'focused' => true];
    $refreshUrl = route('dashboard.whatsapp-health.refresh');

    $this->postJson(route('operator-presence'), $presence)->assertNoContent();
    $this->postJson(route('operator-presence'), $presence)->assertNoContent();

    $this->post($refreshUrl)->assertRedirect(route('dashboard'));
    $this->post($refreshUrl)->assertRedirect(route('dashboard'));
    $this->post($refreshUrl)->assertRedirect(route('dashboard'))
        ->assertSessionHas('whatsapp_health_retry_after', 60);
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('Alta')
        ->assertSee('Espera 60 s antes de volver a consultar Meta.');
    $this->postJson($refreshUrl)->assertTooManyRequests()->assertHeader('Retry-After', '60');

    $this->travel(61)->seconds();

    $this->post($refreshUrl)->assertRedirect(route('dashboard'))
        ->assertSessionMissing('whatsapp_health_retry_after');
    Http::assertSentCount(6);
});

test('Meta request logs preserve their filters when paging', function (): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    DB::table('whatsapp_api_requests')->insert(array_fill(0, 51, [
        'operation' => 'send_template',
        'method' => 'POST',
        'http_status' => 400,
        'created_at' => now(),
    ]));

    $response = $this->get(route('logs.index', ['source' => 'meta', 'errors' => 1]))->assertOk();
    $logs = $response->viewData('logs');
    expect($logs->count())->toBe(50);
    $this->get($logs->nextPageUrl())->assertOk()->assertSee('Página 2 de 2')
        ->assertViewHas('source', 'meta')->assertViewHas('errorsOnly', true);

    foreach ([10, 25, 50, 100] as $pageSize) {
        $page = $this->get(route('logs.index', ['source' => 'meta', 'errors' => 1, 'per_page' => $pageSize]))
            ->assertOk()->assertSee('Registros por página')->viewData('logs');
        expect($page->perPage())->toBe($pageSize)
            ->and($page->count())->toBe(min($pageSize, 51));
    }

    $smallPage = $this->get(route('logs.index', ['source' => 'meta', 'errors' => 1, 'per_page' => 10]))
        ->assertOk()->assertSee('Ir a la página 2')->viewData('logs');
    $this->get($smallPage->nextPageUrl())->assertOk()->assertSee('Página 2 de 6')
        ->assertViewHas('source', 'meta')->assertViewHas('errorsOnly', true)->assertViewHas('perPage', '10');

    $this->get(route('logs.index', ['per_page' => 999]))->assertOk()->assertViewHas('perPage', '50');
    $this->get(route('logs.index', ['source' => 'meta', 'errors' => 1, 'per_page' => 10, 'page' => 99]))
        ->assertRedirect(route('logs.index', ['source' => 'meta', 'errors' => 1, 'per_page' => 10, 'page' => 6]));
});

test('clearing logs removes all Meta requests and processed webhooks while keeping events waiting for processing', function (): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    $processed = WhatsAppWebhookEvent::create(['payload_json' => '{}', 'processed_at' => now()]);
    $pending = WhatsAppWebhookEvent::create(['payload_json' => '{}']);
    $failed = WhatsAppWebhookEvent::create(['payload_json' => '{}', 'failed_at' => now()]);
    DB::table('whatsapp_api_requests')->insert([
        ['operation' => 'send_template', 'method' => 'POST', 'http_status' => 200, 'created_at' => now()],
        ['operation' => 'send_template', 'method' => 'POST', 'http_status' => 400, 'created_at' => now()],
    ]);

    $filters = ['source' => 'meta', 'errors' => 1, 'per_page' => 10, 'page' => 1];
    $this->get(route('logs.index', $filters))->assertOk()
        ->assertSee('Borrar logs')->assertSee('Confirmar borrado');
    $this->post(route('logs.destroy', $filters), ['_method' => 'DELETE'])
        ->assertRedirect(route('logs.index'))->assertSessionHas('logs_deleted', 3);

    $this->assertDatabaseCount('whatsapp_api_requests', 0);
    $this->assertModelMissing($processed);
    $this->assertModelExists($pending);
    $this->assertModelExists($failed);
    $this->get(route('logs.index'))->assertOk()->assertSee('3 registros borrados.');
});
