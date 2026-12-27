<?php

namespace Modules\Ausruestung\src\Livewire;

use App\Support\ScanCode;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Ausruestung\src\Models\Equipment;
use Modules\Ausruestung\src\Models\Location;
use Modules\Ausruestung\src\Models\Stocktake;
use Modules\Ausruestung\src\Services\StocktakeService;

/**
 * Inventur for the Gerätewarte: pick a room or vehicle, then scan (camera or NFC of the
 * phone, barcode or RFID reader, or typing) or tick what is there. Missing, found elsewhere and unknown codes show
 * up live; "Inventur abschließen" saves it.
 */
class StocktakeForm extends Component
{
    #[Url(as: 'ort')]
    public string $locationId = '';

    public string $code = '';

    /** @var list<int> */
    public array $found = [];

    /** @var list<string> */
    public array $unknown = [];

    public bool $moveHere = true;

    public string $notes = '';

    public ?string $last = null;

    public ?int $savedId = null;

    /** Every request, also Livewire updates (which don't run the route's can: middleware again) */
    public function boot(): void
    {
        abort_unless(auth()->user()->canManageAusruestung(), 403);
    }

    public function updatedLocationId(): void
    {
        $this->reset('found', 'unknown', 'last', 'savedId', 'notes');
    }

    /**
     * The field (typed, barcode or RFID reader, NFC) or a code from the camera, which stays on and
     * shows the answer in its frame.
     *
     * @return 'found'|'again'|'unknown'|null
     */
    public function scan(?string $code = null): ?string
    {
        $code = ScanCode::fromLabel($code ?? $this->code);
        $this->code = '';
        if ($code === '' || $this->locationId === '') {
            return null;
        }
        $item = Equipment::findByScan($code) ?? ScanCode::find(Equipment::query(), $code, loose: true);
        if (! $item) {
            if (! in_array($code, $this->unknown, true)) {
                $this->unknown[] = $code;
            }
            $this->last = '„'.$code.'“ ist unbekannt.';

            return 'unknown';
        }
        $again = in_array($item->id, $this->found, true);
        $this->last = $again ? $item->name.' war schon erfasst.' : '✓ '.$item->name.' ('.$item->code.')';
        $this->found = array_values(array_unique([...$this->found, $item->id]));

        return $again ? 'again' : 'found';
    }

    public function toggle(int $id): void
    {
        $this->found = in_array($id, $this->found, true) ? array_values(array_diff($this->found, [$id])) : [...$this->found, $id];
    }

    public function finish(StocktakeService $service): void
    {
        $location = Location::findOrFail((int) $this->locationId);
        try {
            $stocktake = $service->finish(auth()->user(), $location, $this->found, $this->unknown, $this->moveHere, $this->notes);
        } catch (ValidationException $e) {
            $this->addError('stocktake', collect($e->errors())->flatten()->first());

            return;
        }
        $this->reset('found', 'unknown', 'last', 'notes');
        $this->savedId = $stocktake->id;
    }

    public function render(StocktakeService $service)
    {
        $location = $this->locationId !== '' ? Location::find((int) $this->locationId) : null;
        $expected = $location ? $service->expected($location) : collect();
        $foreign = Equipment::with(['location', 'compartment.location'])->whereIn('id', $this->found)->get()
            ->reject(fn (Equipment $e) => $location && $e->location_id === $location->id);

        return view('ausruestung::livewire.stocktake-form', [
            'locations' => Location::orderBy('kind')->orderBy('sort_order')->orderBy('name')->get(),
            'location' => $location,
            'expected' => $expected,
            'foundCount' => $expected->whereIn('id', $this->found)->count(),
            'foreign' => $foreign,
            'saved' => $this->savedId ? Stocktake::find($this->savedId) : null,
            'history' => Stocktake::with('user')->latest('finished_at')->limit(10)->get(),
        ]);
    }
}
