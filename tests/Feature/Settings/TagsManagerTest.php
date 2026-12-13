<?php

use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\Tag;
use App\Models\User;
use Livewire\Livewire;

test('admin can access tags page', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    $response = $this->actingAs($admin)->get(route('tags.index'));

    $response->assertOk();
});

test('supervisor can access tags page', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();

    $response = $this->actingAs($supervisor)->get(route('tags.index'));

    $response->assertOk();
});

test('operator can access tags page', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    $response = $this->actingAs($operator)->get(route('tags.index'));

    $response->assertOk();
});

test('tags are listed with pagination', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    Tag::factory()->count(20)->create();

    $component = Livewire::actingAs($admin)->test('settings.tags-manager');

    $component->assertSee(Tag::orderBy('name')->first()->name);
});

test('search filters tags by name', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    Tag::factory()->create(['name' => 'VIP']);
    Tag::factory()->create(['name' => 'Regular']);

    $component = Livewire::actingAs($admin)->test('settings.tags-manager');
    $component->set('search', 'VIP');

    $component->assertSee('VIP');
    $component->assertDontSee('Regular');
});

test('a tag can be created with auto-generated slug', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    $component = Livewire::actingAs($admin)->test('settings.tags-manager');
    $component->call('create');
    $component->set('createName', 'Cliente VIP');
    $component->call('store');

    $tag = Tag::where('name', 'Cliente VIP')->first();
    expect($tag)->not->toBeNull();
    expect($tag->slug)->toBe('cliente-vip');
});

test('creating a tag with a duplicate slug fails', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    Tag::factory()->create(['name' => 'VIP', 'slug' => 'vip']);

    $component = Livewire::actingAs($admin)->test('settings.tags-manager');
    $component->call('create');
    $component->set('createName', 'VIP');
    $component->call('store');

    $component->assertHasErrors(['createName']);
    expect(Tag::count())->toBe(1);
});

test('a tag can be edited without changing its slug', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $tag = Tag::factory()->create(['name' => 'VIP', 'slug' => 'vip']);

    $component = Livewire::actingAs($admin)->test('settings.tags-manager');
    $component->call('edit', $tag->id);
    $component->set('editName', 'Clientes VIP');
    $component->set('editColor', '#f5c451');
    $component->call('save')
        ->assertSeeHtml('style="border-color: #f5c451; background-color: transparent;"')
        ->assertDontSeeHtml('background-color: #f5c451;');

    $tag->refresh();
    expect($tag->name)->toBe('Clientes VIP');
    expect($tag->slug)->toBe('vip');
});

test('deleting a tag removes it from contacts and conversations', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $conversation = Conversation::factory()->create();
    $otherTag = Tag::factory()->create(['id' => 1]);
    $tag = Tag::factory()->create(['name' => 'Promo Garraf']);
    $contact = $conversation->contact;
    $contact->tags()->attach($tag->id);
    $conversation->tags()->attach($tag->id);

    Livewire::actingAs($admin)->test('settings.tags-manager')
        ->call('confirmDelete', $tag->id)
        ->assertSet('confirmingDeletion', true)
        ->assertSet('deletingId', $tag->id)
        ->assertSee('Se retirará de todos los contactos y mensajes a los que esté asignada.')
        ->call('delete')
        ->assertHasNoErrors()
        ->assertSet('confirmingDeletion', false);

    $this->assertModelMissing($tag);
    $this->assertModelExists($otherTag);
    $this->assertDatabaseMissing('contact_tag', ['contact_id' => $contact->id, 'tag_id' => $tag->id]);
    $this->assertDatabaseMissing('conversation_tag', ['conversation_id' => $conversation->id, 'tag_id' => $tag->id]);
});

test('dismissing the tag confirmation prevents deletion', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $tag = Tag::factory()->create();

    Livewire::actingAs($admin)->test('settings.tags-manager')
        ->call('confirmDelete', $tag->id)
        ->set('confirmingDeletion', false)
        ->call('delete')
        ->assertHasNoErrors();

    $this->assertModelExists($tag);
});

test('confirming deletion after the tag disappears closes the dialog', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $tag = Tag::factory()->create();
    $component = Livewire::actingAs($admin)->test('settings.tags-manager')
        ->call('confirmDelete', $tag->id);

    $tag->delete();

    $component->call('delete')
        ->assertHasNoErrors()
        ->assertSet('confirmingDeletion', false)
        ->assertSee('La etiqueta ya no está disponible.');
});

test('operator can create tags', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    $component = Livewire::actingAs($operator)->test('settings.tags-manager');
    $component->call('create');
    $component->set('createName', 'Categoría Operador');
    $component->call('store');

    $tag = Tag::where('name', 'Categoría Operador')->first();
    expect($tag)->not->toBeNull();
});
