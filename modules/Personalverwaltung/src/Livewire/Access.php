<?php

namespace Modules\Personalverwaltung\src\Livewire;

use App\Models\Group;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Modules\Personalverwaltung\src\Services\PersonnelService;

/** Admins: which Abteilungen each Personalverwalter and each Kamerad with Personaleinsicht may see (none ticked = all) */
class Access extends Component
{
    /** @var array<int, list<string>> */
    public array $scopes = [];

    public ?string $flash = null;

    /** Every request, also Livewire updates (which don't run the route's can: middleware again) */
    public function boot(): void
    {
        abort_unless(auth()->user()->is_admin, 403);
    }

    public function mount(): void
    {
        foreach ($this->managers() as $manager) {
            $this->scopes[$manager->id] = array_map('strval', PersonnelService::scopeOf($manager));
        }
    }

    private function managers()
    {
        return User::active()->where('is_admin', false)
            ->whereHas('moduleAccess', fn ($q) => $q->where('module', PersonnelService::MODULE)->whereIn('role', ['personalverwalter', 'personaleinsicht']))
            ->orderBy('name')->get();
    }

    public function save(int $userId, PersonnelService $personnel): void
    {
        $this->resetErrorBag();
        try {
            $personnel->setScope(auth()->user(), User::findOrFail($userId), $this->scopes[$userId] ?? []);
        } catch (ValidationException $e) {
            $this->addError('scope', collect($e->errors())->flatten()->first());

            return;
        }
        $this->flash = 'Zugriff gespeichert.';
    }

    public function render()
    {
        return view('personalverwaltung::livewire.access', [
            'managers' => $this->managers(),
            'groups' => Group::orderBy('sort_order')->orderBy('name')->pluck('name', 'id'),
        ]);
    }
}
