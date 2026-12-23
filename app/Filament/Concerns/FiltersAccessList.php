<?php

namespace App\Filament\Concerns;

use App\Livewire\Search\Results;
use App\Models\AccessRequest;
use App\Models\Group;
use App\Models\Guardian;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** Search and Abteilung filter above the lists of "Zugang Kameraden" and "Zugang Jugend" (partial access-list-filter) */
trait FiltersAccessList
{
    #[Url(as: 'suche', except: '')]
    public string $search = '';

    /** Id of an Abteilung, a string because it is bound to a select; '' = all */
    #[Url(as: 'abteilung', except: '')]
    public string $group = '';

    public function resetFilters(): void
    {
        $this->reset('search', 'group');
    }

    private function isFiltered(): bool
    {
        return trim($this->search) !== '' || $this->group !== '';
    }

    /**
     * Every word has to be in the name, the address, a parent (where the list shows them) or an address still to be confirmed.
     *
     * @param  Collection<int, User>  $people
     * @param  Collection<array-key, \Illuminate\Database\Eloquent\Collection<int, AccessRequest>>  $requests  YouthAccess::openRequests()
     * @return Collection<int, User>
     */
    private function filterPeople(Collection $people, Collection $requests): Collection
    {
        $words = preg_split('/\s+/', Results::fold($this->search), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $requestsOf = $requests->flatten(1)->groupBy('user_id');

        return $people
            ->when($this->group !== '', fn (Collection $all) => $all->filter(fn (User $person) => $person->groups->contains('id', (int) $this->group)))
            ->when($words !== [], fn (Collection $all) => $all->filter(function (User $person) use ($words, $requestsOf) {
                $contacts = collect([$person])->concat($person->relationLoaded('guardians') ? $person->guardians : [])->concat($requestsOf->get($person->id) ?? []);
                $text = Results::fold($contacts->map(fn (User|Guardian|AccessRequest $c) => $c->name.' '.$c->email)->implode(' '));

                return collect($words)->every(fn (string $word) => str_contains($text, $word));
            }))->values();
    }

    /**
     * @param  Collection<int, User>  $people
     * @return Collection<int, string> id => name of the Abteilungen to choose from
     */
    private function groupOptions(Collection $people, bool $youthOnly = false): Collection
    {
        return $people->flatMap(fn (User $person) => $person->groups)->unique('id')
            ->when($youthOnly, fn (Collection $groups) => $groups->filter(fn (Group $group) => $group->is_youth))
            ->sortBy('sort_order')->pluck('name', 'id');
    }
}
