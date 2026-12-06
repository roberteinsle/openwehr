<?php

use App\Filament\InitialsAvatarProvider;
use App\Models\User;
use App\Services\AvatarService;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

test('the admin panel draws the initials itself instead of asking ui-avatars.com', function () {
    $admin = User::factory()->admin()->create(['name' => 'Hanna Hydrant']);

    $html = $this->actingAs($admin)->get('/admin/kameraden')->assertOk()->getContent();

    expect($html)->not->toContain('ui-avatars.com')
        ->and($html)->toContain('data:image/svg+xml;base64,');
    expect(base64_decode(substr(app(InitialsAvatarProvider::class)->get($admin), strlen('data:image/svg+xml;base64,'))))
        ->toContain('>HH</text>');
});

test('the initials are escaped and at most two letters', function () {
    $user = User::factory()->make(['name' => '<b> & "Bernd" Blaulicht Junior']);

    $svg = base64_decode(substr(app(InitialsAvatarProvider::class)->get($user), strlen('data:image/svg+xml;base64,')));

    expect($svg)->toContain('>BB</text>')->not->toContain('<b>');
});

test('an admin with a profile picture sees it in the panel', function () {
    $admin = User::factory()->admin()->create();
    app(AvatarService::class)->store($admin, UploadedFile::fake()->image('a.png', 300, 300));

    $this->actingAs($admin)->get('/admin/kameraden')->assertOk()
        ->assertSee($admin->fresh()->avatarUrl(), false);
});
