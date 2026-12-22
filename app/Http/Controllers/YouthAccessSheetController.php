<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\YouthAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The Zugangsblätter as PDF, admins only: ?kind=<id> one child, ?abteilung=<id>, ?offen=1 only without a login so far */
class YouthAccessSheetController extends Controller
{
    public function __invoke(Request $request, YouthAccess $access): Response
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && $admin->is_admin, 403);

        if ($request->filled('kind')) {
            $child = User::findOrFail($request->integer('kind'));
            abort_unless($access->eligible($child), 404);
            $children = collect([$child]);
        } else {
            $children = $access->children($request->integer('abteilung') ?: null, $request->boolean('offen'));
            abort_if($children->isEmpty(), 404);
        }

        // A sheet takes a moment to draw; a large Jugendfeuerwehr must not run into the limit
        set_time_limit(180);

        return response($access->sheets($children, $admin), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Zugangsblaetter.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
