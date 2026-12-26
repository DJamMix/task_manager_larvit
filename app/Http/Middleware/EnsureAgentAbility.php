<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AgentTokenAbilities;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureAgentAbility
{
    public function handle(Request $request, Closure $next, string $ability = ''): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json(['message' => 'Требуется Bearer-токен'], 401);
        }

        $token = $user->currentAccessToken();
        if (! $token instanceof PersonalAccessToken || ! AgentTokenAbilities::isAgentToken($token)) {
            return response()->json([
                'message' => 'Для AI/MCP API требуется персональный токен с явными правами (выпустите его в /admin/ai-agents).',
            ], 403);
        }

        if ($ability !== '' && ! AgentTokenAbilities::allows($user, $ability)) {
            return response()->json([
                'message' => "Недостаточно прав для действия: {$ability}",
                'required_ability' => $ability,
                'granted_abilities' => AgentTokenAbilities::effectiveFor($user),
            ], 403);
        }

        return $next($request);
    }
}
