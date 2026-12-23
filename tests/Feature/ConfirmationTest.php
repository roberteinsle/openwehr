<?php

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;

test('confirmations in the panel name the action on the button', function () {
    $action = Action::make('archive')->label('Archivieren')->requiresConfirmation();
    expect($action->getModalSubmitActionLabel())->toBe('Archivieren')
        ->and($action->getModalDescription())->not->toContain('sicher');

    // Forms in a window keep Filament's button, own texts win
    expect(Action::make('form')->label('Eintragen')->getModalSubmitActionLabel())->toBe('Absenden')
        ->and(Action::make('own')->requiresConfirmation()->modalSubmitActionLabel('Sperren')->getModalSubmitActionLabel())->toBe('Sperren');
});

test('deleting in the panel says that it is final unless the action says otherwise', function () {
    expect(DeleteAction::make()->getModalDescription())->toBe('Das lässt sich nicht rückgängig machen.')
        ->and(DeleteAction::make()->getModalSubmitActionLabel())->toBe('Löschen')
        ->and(DeleteAction::make()->modalDescription('Die Geräte bleiben erhalten.')->getModalDescription())->toBe('Die Geräte bleiben erhalten.');
});

test('the panel loads the confirmation window for its own pages', function () {
    $this->withVite();
    $manifest = public_path('build/manifest.json');
    if (! is_file($manifest)) {
        $this->markTestSkipped('Assets are not built.');
    }

    $this->actingAs(User::factory()->create(['is_admin' => true, 'is_active' => true]))
        ->get('/admin')->assertOk()->assertSee(json_decode((string) file_get_contents($manifest), true)['resources/js/confirm.js']['file'], false);
});
