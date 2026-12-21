<?php

namespace Modules\Kalender\src\Livewire;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Modules\Kalender\src\Models\ScheduleImport;
use Modules\Kalender\src\Services\ScheduleImportService;

/** Dienstplan import, step 1: upload an Excel/Word/CSV plan and see the earlier imports */
class ScheduleImports extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $file = null;

    public function boot(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && ScheduleImportService::mayImport($user), 403);
    }

    public function importPlan(ScheduleImportService $imports): void
    {
        $this->resetErrorBag();
        $this->validate(['file' => ['required', 'file', 'max:2048']],
            ['file.required' => 'Bitte eine Datei wählen.', 'file.*' => 'Bitte eine Excel-Datei (.xlsx), Word-Datei (.docx) oder CSV-Datei bis 2 MB.']);
        /** @var User $user */
        $user = auth()->user();
        try {
            $import = $imports->upload($user, $this->file);
        } catch (ValidationException $e) {
            $this->addError('file', collect($e->errors())->flatten()->first());
            $this->file = null;

            return;
        }
        $this->file = null;
        $this->redirectRoute('kalender.import.show', ['import' => $import->id]);
    }

    public function render()
    {
        return view('kalender::livewire.schedule-imports', [
            'imports' => ScheduleImport::with('creator:id,name')->withCount([
                'rows', 'rows as created_count' => fn ($q) => $q->where('status', 'created'),
            ])->latest('id')->limit(30)->get(),
        ]);
    }
}
