<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Narrows what an AI agent's API token may do.
 *
 * Agent tokens are issued by `nilo:agent-token` with the single ability
 * `agent`, for back-office software such as the Resonantt Engine that drafts
 * documents for a person to approve. Such a token may read clients and
 * documents, add and edit clients, write drafts, issue a draft once a person
 * has approved it, and email an issued invoice. Everything else — payments,
 * deletions, billing, account and company changes — is refused, so a bug or a
 * manipulated agent upstream cannot reach it.
 *
 * Ordinary tokens carry `*` and pass straight through, so the mobile app is
 * unaffected.
 */
class RestrictAgentTokens
{
    public const ABILITY = 'agent';

    /**
     * Route names an agent token may call.
     *
     * @var list<string>
     */
    public const ALLOWED_ROUTES = [
        'api.v1.version',
        'api.v1.ping',
        'api.v1.me',
        'api.v1.companies.index',
        'api.v1.currencies.index',
        'api.v1.clients.index',
        'api.v1.clients.show',
        'api.v1.clients.store',
        'api.v1.clients.update',
        'api.v1.document-templates.index',
        'api.v1.document-prerequisites',
        'api.v1.invoices.index',
        'api.v1.invoices.show',
        'api.v1.invoices.store',
        'api.v1.invoices.status',
        'api.v1.invoices.pdf',
        'api.v1.invoices.send',
        'api.v1.quotations.index',
        'api.v1.quotations.show',
        'api.v1.quotations.store',
        'api.v1.quotations.pdf',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::isAgentToken($request)) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();

        if (! in_array($routeName, self::ALLOWED_ROUTES, true)) {
            return $this->refuse('Agent tokens cannot use this endpoint.');
        }

        if (in_array($routeName, ['api.v1.invoices.store', 'api.v1.quotations.store'], true)) {
            if ($request->input('status') !== 'draft') {
                return $this->refuse('Agent tokens may only create drafts.');
            }

            if ($request->boolean('send_to_client')) {
                return $this->refuse('Agent tokens cannot email a document while creating it.');
            }
        }

        if ($routeName === 'api.v1.invoices.status' && $request->input('status') !== 'pending') {
            return $this->refuse('Agent tokens may only issue an approved draft.');
        }

        return $next($request);
    }

    /**
     * Whether the request carries a token limited to agent abilities.
     */
    public static function isAgentToken(Request $request): bool
    {
        $token = $request->user('sanctum')?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return false;
        }

        $abilities = $token->abilities ?? [];

        return in_array(self::ABILITY, $abilities, true) && ! in_array('*', $abilities, true);
    }

    private function refuse(string $message): Response
    {
        return response()->json(['message' => $message, 'error' => 'agent_forbidden'], 403);
    }
}
