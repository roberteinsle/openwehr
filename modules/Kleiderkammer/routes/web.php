<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Modules\Kleiderkammer\src\Models\IssuedItem;
use Modules\Kleiderkammer\src\Services\EquipmentMessageService;

Route::prefix('kleiderkammer')->name('kleiderkammer.')
    ->middleware(['auth', 'active', 'module:kleiderkammer'])
    ->group(function () {
        Route::get('/', function () {
            /** @var User $user */
            $user = auth()->user();
            $items = IssuedItem::openOf($user)
                ->with(['item.itemType', 'item.size', 'item.group', 'itemType', 'size', 'group', 'messages'])
                ->orderByDesc('issued_at')
                ->get();

            return view('kleiderkammer::pages.my-equipment', compact('items'));
        })->name('index');

        // Wäsche-Aufforderung: Betreuer, Jugendwart and Kleiderwart ask members to wash their items at home
        Route::get('/waesche', function (EquipmentMessageService $service) {
            /** @var User $user */
            $user = auth()->user();
            abort_unless($service->mayOrderWashing($user), 403);

            return view('kleiderkammer::pages.wash-orders');
        })->name('wash-orders');
    });
