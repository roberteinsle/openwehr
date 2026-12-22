<?php

namespace Modules\Kalender\src\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ModuleRegistry;
use Modules\Kalender\src\Models\Event;
use Modules\Kalender\src\Services\FeedService;
use Modules\Kalender\src\Services\IcsExporter;

/**
 * Subscription link for phone calendars: no login, the secret token identifies the Kamerad – or a parent
 * (Eltern-Bereich), whose link has the Termine of all their children, each titled with the child's name.
 * Declined Termine are left out (Zugesagt, Vielleicht, no answer yet and Termine without Rückmeldung stay),
 * so a calendar app drops them at its next refresh. The Kürzel of the Abteilung stands before each title ("JF · …").
 */
class FeedController extends Controller
{
    public function __invoke(string $token, FeedService $feeds, IcsExporter $exporter)
    {
        abort_unless(app(ModuleRegistry::class)->isActive('kalender'), 404);

        $user = $feeds->userFor($token);
        if ($user) {
            abort_unless($user->is_active && $user->canUseModule('kalender'), 404);
            $events = $this->eventsFor($user);
            $body = $exporter->render($events, withAudience: true);
        } else {
            $children = $feeds->childrenFor($token);
            abort_if($children === null || $children->isEmpty(), 404);
            $parentHash = (string) $feeds->parentHashFor($token);
            // Each child's Termine; a Termin for two siblings appears once, with both names
            $events = $children->flatMap(fn (User $child) => $this->eventsFor($child)->each(fn (Event $e) => $e->setAttribute('for_child', $child->name)))
                ->groupBy('id')->map(function ($same) use ($children) {
                    $event = $same->first();
                    if ($children->count() > 1) {
                        $event->title = $same->pluck('for_child')->unique()->implode(', ').': '.$event->title;
                    }

                    return $event;
                })
                // Termine for the parents themselves (e.g. Elternabend), once even with several children
                ->concat($children->flatMap(fn (User $child) => Event::forParentsOf($child)->notDeclinedByParent($parentHash)->where('ends_at', '>', now()->subDays(90))->where('starts_at', '<', now()->addYear())->get()))
                ->unique('id')->sortBy('starts_at')->values();
            // Parents can't open the Termin pages of the app: no links in the entries
            $body = $exporter->render($events, withLinks: false, withAudience: true);
        }

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="kalender.ics"',
            'Cache-Control' => 'private, max-age=900',
        ]);
    }

    private function eventsFor(User $user)
    {
        return Event::visibleTo($user)->notDeclinedBy($user)->where('ends_at', '>', now()->subDays(90))->where('starts_at', '<', now()->addYear())
            ->orderBy('starts_at')->get();
    }
}
