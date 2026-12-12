<?php

namespace App\Http\Middleware;

use App\Models\EmailAccount;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMailboxSetup
{
    /**
     * Keep invited colleagues on the mailbox setup screen until they connect
     * their own sender identity. Administrators and existing accounts are
     * unaffected because the flag is only set during invitation acceptance.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->mailbox_setup_required) {
            return $next($request);
        }

        if (! $user->can('create', EmailAccount::class)) {
            return $next($request);
        }

        if ($user->emailAccounts()->where('is_active', true)->exists()) {
            $user->forceFill(['mailbox_setup_required' => false])->save();

            return $next($request);
        }

        $allowed = $request->routeIs('email-accounts.*')
            || $request->routeIs('profile.*')
            || $request->routeIs('logout')
            || $request->is('livewire/*');

        if ($allowed) {
            return $next($request);
        }

        return redirect()
            ->route('email-accounts.index', ['onboarding' => 1])
            ->with('warning', 'Connect your mailbox so campaigns send from your address and replies return to you.');
    }
}
