<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\YouthAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The Zugangsblätter as PDF, admins only. Jugend: ?kind=<id> one child, else all; other Kameraden: ?kamerad=<id>
 * one, ?kameraden=1 all. Both lists take ?abteilung=<id> and ?offen=1 (only without a login so far)
 */
class YouthAccessSheetController extends Controller
{
    public function __invoke(Request $request, YouthAccess $access): Response
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && $admin->is_admin, 403);

        $forMembers = $request->filled('kamerad') || $request->boolean('kameraden');
        if ($request->filled('kamerad')) {
            $member = User::findOrFail($request->integer('kamerad'));
            abort_unless($access->eligibleMember($member), 404);
            $people = collect([$member]);
        } elseif ($forMembers) {
            $people = $access->members($request->integer('abteilung') ?: null, $request->boolean('offen'));
        } elseif ($request->filled('kind')) {
            $child = User::findOrFail($request->integer('kind'));
            abort_unless($access->eligible($child), 404);
            $people = collect([$child]);
        } else {
            $people = $access->children($request->integer('abteilung') ?: null, $request->boolean('offen'));
        }
        abort_if($people->isEmpty(), 404);

        // A sheet takes a moment to draw; a large Wehr must not run into the limit
        set_time_limit(180);
        // 100 Kameraden with a support page are 200 pages, about 250 MB in dompdf
        ini_set('memory_limit', '1G');

        return response($forMembers ? $access->memberSheets($people, $admin) : $access->sheets($people, $admin), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Zugangsblaetter.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
