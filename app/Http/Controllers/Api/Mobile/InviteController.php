<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserInvite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class InviteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$user->hasAccess('platform.systems.users')) {
            abort(403, 'Нет прав на управление приглашениями');
        }

        $invites = UserInvite::query()
            ->with(['creator', 'usedByUser'])
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (UserInvite $inv) => $this->present($inv))
            ->values();

        return response()->json(['invites' => $invites]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$user->hasAccess('platform.systems.users')) {
            abort(403, 'Нет прав на создание приглашений');
        }

        $invite = UserInvite::query()->create([
            'token' => Str::random(40),
            'created_by' => $user->id,
            'expires_at' => now()->addMinutes(30),
        ]);

        return response()->json([
            'invite' => $this->present($invite->load(['creator', 'usedByUser'])),
        ], 201);
    }

    private function present(UserInvite $inv): array
    {
        $status = $inv->isUsed() ? 'used' : ($inv->isExpired() ? 'expired' : 'active');

        return [
            'id' => (int) $inv->id,
            'token' => (string) $inv->token,
            'url' => url('/invite/' . $inv->token),
            'status' => $status,
            'expires_at' => $inv->expires_at?->toIso8601String(),
            'expires_label' => $inv->expires_at?->format('d.m.Y H:i'),
            'used_at' => $inv->used_at?->toIso8601String(),
            'used_by_name' => $inv->usedByUser?->displayName(),
            'creator_name' => $inv->creator?->displayName(),
        ];
    }
}
