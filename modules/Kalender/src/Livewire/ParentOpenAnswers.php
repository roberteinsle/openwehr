<?php

namespace Modules\Kalender\src\Livewire;

use Livewire\Component;
use Modules\Kalender\src\Livewire\Concerns\AnswersAsParent;
use Modules\Kalender\src\Support\ParentAgenda;

/** Eltern-Bereich, "Zu erledigen": the next Termine without an answer, answered right there; the rest is on the page "Termine" */
class ParentOpenAnswers extends Component
{
    use AnswersAsParent;

    /** Shown at once; the next ones follow as soon as these are answered */
    public const LIMIT = 3;

    public function render()
    {
        $child = $this->child();
        $open = ParentAgenda::open($child);

        return view('kalender::livewire.parent-open-answers', [
            'child' => $child,
            'rows' => $open->take(self::LIMIT),
            'more' => max(0, $open->count() - self::LIMIT),
        ]);
    }
}
