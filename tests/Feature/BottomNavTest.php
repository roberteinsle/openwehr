<?php

use App\Models\Module;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Module::whereIn('key', ['kalender', 'mitteilungen', 'lehrgaenge'])->update(['is_active' => true]);
    Cache::forget('modules_active_keys');
    $this->hanna = User::factory()->create(['name' => 'Hanna Hydrant']);
    foreach (['kalender', 'mitteilungen', 'lehrgaenge'] as $module) {
        $this->hanna->moduleAccess()->create(['module' => $module]);
    }
});

/** The labels of the tabs marked as the current place in the tab bar for phones. */
function activeTabs(string $html): array
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $active = (new DOMXPath($dom))->query('//nav[@data-bottom-nav]//*[@aria-current]/text()[normalize-space()]');

    return array_map(fn (DOMNode $node) => trim((string) $node->textContent), iterator_to_array($active));
}

test('the tab bar marks exactly the place the Kamerad is at', function (string $route, array $expected) {
    $html = (string) $this->actingAs($this->hanna)->get(route($route))->assertOk()->getContent();

    expect(activeTabs($html))->toBe($expected);
})->with([
    'start page' => ['home', ['Start']],
    'Kalender has its own tab' => ['kalender.index', ['Termine']],
    'Mitteilungen has its own tab' => ['mitteilungen.index', ['Mitteilungen']],
    'any other module' => ['lehrgaenge.index', ['Module']],
    'a page only the launcher leads to' => ['contacts', ['Module']],
    'Personalakte' => ['profile', ['Profil']],
    'page of a module in the Personalakte' => ['lehrgaenge.personnel-file', ['Profil']],
    'search belongs to no tab' => ['search', []],
]);

test('fields have at least 16 px on phones, so Safari does not zoom', function () {
    $css = (string) file_get_contents(resource_path('css/app.css'));

    expect($css)->toMatch('/@media \(max-width: 639px\), \(pointer: coarse\) \{\s*:is\(input:not\([^{]*select, textarea\)[^{]*\{\s*font-size: 1rem;/');
});

test('the admin panel brings the same rule for its fields', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin')->assertOk()
        ->assertSee('.fi-sidebar-item.fi-active', false)->assertSee('(pointer: coarse)', false);
});
