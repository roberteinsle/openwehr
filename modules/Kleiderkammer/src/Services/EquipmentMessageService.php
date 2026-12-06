<?php

namespace Modules\Kleiderkammer\src\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Kleiderkammer\src\Enums\TreatmentType;
use Modules\Kleiderkammer\src\Models\EquipmentMessage;
use Modules\Kleiderkammer\src\Models\IssuedItem;
use Modules\Kleiderkammer\src\Models\ItemTreatment;
use Modules\Kleiderkammer\src\Notifications\EquipmentMessageNotification;
use Modules\Kleiderkammer\src\Notifications\WashingDoneNotification;
use Modules\Kleiderkammer\src\Notifications\WashingRequestedNotification;
use Modules\Kleiderkammer\src\Notifications\WashOrderGuardianNotification;
use Modules\Kleiderkammer\src\Notifications\WashOrderNotification;
use Throwable;

/** Mängel and Wäsche requests of the members, the Kleiderwart dealing with them, and Wäsche-Aufforderungen to the members */
class EquipmentMessageService
{
    public function send(User $user, IssuedItem $issued, string $body): EquipmentMessage
    {
        $message = EquipmentMessage::create([
            'user_id' => $user->id,
            'issued_item_id' => $issued->id,
            'item_label' => $this->label($issued),
            'body' => $body,
            'kind' => 'defect',
        ]);

        $this->notify($this->recipients(), new EquipmentMessageNotification($message));

        return $message;
    }

    /**
     * The member asks for one or more of their items to be washed, with a reason (e.g. after a Brandeinsatz).
     * Items that already wait for the Wäsche are skipped; the Kleiderwarte get one notification.
     *
     * @param  list<int>  $issuedIds
     * @return Collection<int, EquipmentMessage> the new requests
     */
    public function requestWashing(User $user, array $issuedIds, string $reason): Collection
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'Bitte begründe, warum die Wäsche nötig ist.']);
        }
        $items = IssuedItem::where('user_id', $user->id)->whereNull('returned_at')->whereIn('id', array_map('intval', $issuedIds))
            ->with(['item.itemType', 'item.size', 'itemType', 'size'])->get();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Bitte mindestens ein Teil wählen.']);
        }

        $waiting = EquipmentMessage::where('kind', 'washing')->whereNull('handled_at')->whereIn('issued_item_id', $items->pluck('id'))->pluck('issued_item_id');
        $requests = $items->reject(fn (IssuedItem $i) => $waiting->contains($i->id))->map(fn (IssuedItem $issued) => EquipmentMessage::create([
            'user_id' => $user->id, 'issued_item_id' => $issued->id, 'item_label' => $this->label($issued),
            'body' => mb_substr($reason, 0, 2000), 'kind' => 'washing',
        ]))->values();
        if ($requests->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Für die gewählten Teile ist die Wäsche schon angefordert.']);
        }

        $this->notify($this->recipients(), new WashingRequestedNotification($user, $requests));

        return $requests;
    }

    /** Kleiderwart: washed – a tracked item gets the Wäsche in its history, the member is told */
    public function markWashed(EquipmentMessage $message, User $by): void
    {
        if (! $message->isWashing() || $message->isHandled()) {
            return;
        }
        DB::transaction(function () use ($message, $by) {
            $message->update(['handled_at' => now(), 'handled_by' => $by->id]);
            if ($itemId = $message->issuedItem?->getAttribute('item_id')) {
                ItemTreatment::create(['item_id' => $itemId, 'type' => TreatmentType::Washing, 'treated_at' => now('Europe/Berlin')->toDateString(),
                    'notes' => 'Angefordert von '.$message->user->getAttribute('name').': '.$message->body]);
            }
        });
        $this->notify(collect([$message->user]), new WashingDoneNotification($message));
    }

    /** Whether $by may call for Wäsche at all: admins, Kleiderwarte, Betreuer and Jugendwarte */
    public function mayOrderWashing(User $by): bool
    {
        return $by->is_active && ($by->is_admin || $by->canManageKleiderkammer() || $by->isBetreuer() || $by->isJugendwart());
    }

    /**
     * The active members with issued items whose Wäsche $by may call for: admins and Kleiderwarte everyone,
     * Betreuer and Jugendwarte the members of their own Abteilungen.
     *
     * @return Builder<User>
     */
    public function washOrderMembers(User $by): Builder
    {
        $query = User::active()->whereIn('id', IssuedItem::whereNull('returned_at')->select('user_id'))->orderBy('name');
        if (! $this->mayOrderWashing($by)) {
            return $query->whereRaw('false');
        }
        if ($by->is_admin || $by->canManageKleiderkammer()) {
            return $query;
        }

        $groupIds = $by->groups()->pluck('groups.id');

        return $query->whereHas('groups', fn ($q) => $q->whereIn('groups.id', $groupIds));
    }

    /**
     * Betreuer, Jugendwart or Kleiderwart ask members to wash their issued items at home – all of them, or only
     * those of the given Artikel. Items that already wait for it are skipped. Each member gets bell, push and mail,
     * their Erziehungsberechtigte a mail leading to the Eltern-Bereich.
     *
     * @param  list<int>  $memberIds
     * @param  ?list<int>  $typeIds  null = every issued item
     * @return int how many members were asked
     */
    public function orderWashing(User $by, array $memberIds, ?array $typeIds, string $note): int
    {
        $note = trim($note);
        if (mb_strlen($note) > 2000) {
            throw ValidationException::withMessages(['note' => 'Der Hinweis ist zu lang.']);
        }
        $members = $this->washOrderMembers($by)->whereIn('id', array_map('intval', $memberIds))->with('guardians')->get();
        if ($members->isEmpty()) {
            throw ValidationException::withMessages(['members' => 'Bitte mindestens ein Mitglied wählen.']);
        }
        if ($typeIds === []) {
            throw ValidationException::withMessages(['types' => 'Bitte mindestens einen Artikel wählen.']);
        }

        $asked = 0;
        foreach ($members as $member) {
            $items = IssuedItem::where('user_id', $member->id)->whereNull('returned_at')
                ->with(['item.itemType', 'item.size', 'itemType', 'size'])->get()
                ->filter(fn (IssuedItem $i) => $typeIds === null || in_array((int) ($i->item->item_type_id ?? $i->item_type_id), array_map('intval', $typeIds), true));
            $waiting = EquipmentMessage::where('kind', 'wash_order')->whereNull('handled_at')->whereIn('issued_item_id', $items->pluck('id'))->pluck('issued_item_id');
            $orders = $items->reject(fn (IssuedItem $i) => $waiting->contains($i->id))->map(fn (IssuedItem $issued) => EquipmentMessage::create([
                'user_id' => $member->id, 'issued_item_id' => $issued->id, 'item_label' => $this->label($issued),
                'body' => $note, 'kind' => 'wash_order', 'requested_by' => $by->id,
            ]))->values();
            if ($orders->isEmpty()) {
                continue;
            }
            $asked++;
            $this->notify(collect([$member]), new WashOrderNotification($by, $orders, $note));
            foreach ($member->guardians as $guardian) {
                try {
                    $guardian->notify(new WashOrderGuardianNotification($member, $by, $orders, $note));
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }
        if ($asked === 0) {
            throw ValidationException::withMessages(['members' => 'Für die gewählten Teile ist die Wäsche schon angefordert.']);
        }

        return $asked;
    }

    /**
     * The member or a parent reports Wäsche-Aufforderungen as done – the given ones or all open ones. Items with a
     * code get the Wäsche in their history.
     *
     * @param  ?list<int>  $orderIds  null = all open ones of the member
     * @return int how many were marked
     */
    public function confirmWashed(User $member, ?array $orderIds, string $byName, ?User $byUser = null): int
    {
        $orders = EquipmentMessage::where('user_id', $member->id)->where('kind', 'wash_order')->whereNull('handled_at')
            ->when($orderIds !== null, fn ($q) => $q->whereIn('id', array_map('intval', $orderIds)))
            ->with(['issuedItem', 'requester'])->get();

        DB::transaction(function () use ($orders, $byName, $byUser) {
            foreach ($orders as $order) {
                $order->update(['handled_at' => now(), 'handled_by' => $byUser?->id, 'handled_by_name' => mb_substr($byName, 0, 255)]);
                if ($itemId = $order->issuedItem?->getAttribute('item_id')) {
                    ItemTreatment::create(['item_id' => $itemId, 'type' => TreatmentType::Washing, 'treated_at' => now('Europe/Berlin')->toDateString(),
                        'notes' => mb_substr('Zuhause gewaschen, gemeldet von '.$byName.' (Aufforderung von '.($order->requester->name ?? 'der Wehr').')', 0, 1000)]);
                }
            }
        });

        return $orders->count();
    }

    /** @return Collection<int, EquipmentMessage> the open Wäsche-Aufforderungen of a member, oldest first */
    public function openWashOrders(User $member): Collection
    {
        return EquipmentMessage::where('user_id', $member->id)->where('kind', 'wash_order')->whereNull('handled_at')
            ->with('requester')->oldest()->get();
    }

    private function label(IssuedItem $issued): string
    {
        $type = $issued->item?->itemType ?? $issued->itemType;
        $size = $issued->item?->size ?? $issued->size;

        return collect([
            $type?->name ?? 'Artikel',
            $size ? 'Größe '.$size->name : null,
            $issued->item?->code,
        ])->filter()->implode(' · ');
    }

    private function notify(Collection $users, Notification $notification): void
    {
        $users->filter()->each(function (User $recipient) use ($notification) {
            // The message is stored either way; a mail server problem ends up in the log
            try {
                $recipient->notify($notification);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /** Kleiderwarte of the module; the admins if nobody holds the role */
    private function recipients(): Collection
    {
        $wardens = User::active()
            ->whereHas('moduleAccess', fn ($q) => $q->where('module', 'kleiderkammer')->where('role', 'kleiderwart'))
            ->get();

        return $wardens->isNotEmpty() ? $wardens : User::active()->where('is_admin', true)->get();
    }
}
