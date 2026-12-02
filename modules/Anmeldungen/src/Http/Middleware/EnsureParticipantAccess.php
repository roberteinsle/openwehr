<?php

namespace Modules\Anmeldungen\src\Http\Middleware;

use App\Http\Middleware\EnsureModuleAccess;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Modules\Anmeldungen\src\Services\RegistrationService;
use Symfony\Component\HttpFoundation\Response;

/**
 * The list and the form pages: like module:anmeldungen, but a child whose Erziehungsberechtigte register it
 * also gets in without module access of its own, to see its Anmeldungen and their state.
 */
class EnsureParticipantAccess
{
    public function __construct(private readonly EnsureModuleAccess $moduleAccess, private readonly RegistrationService $service) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && ! $user->canUseModule(RegistrationService::MODULE) && $this->service->mayOpen($user)) {
            return $next($request);
        }

        return $this->moduleAccess->handle($request, $next, RegistrationService::MODULE);
    }
}
