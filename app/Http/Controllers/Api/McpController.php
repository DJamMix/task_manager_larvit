<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\McpServerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class McpController extends Controller
{
    public function __construct(
        private readonly McpServerService $mcp,
    ) {}

    public function handle(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $payload = json_decode((string) $request->getContent(), true);
        if (! is_array($payload)) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => ['code' => -32700, 'message' => 'Parse error'],
            ], 400);
        }

        // Поддержка JSON-RPC batch (массив запросов)
        if (array_is_list($payload)) {
            $responses = [];
            foreach ($payload as $item) {
                if (! is_array($item)) {
                    $responses[] = [
                        'jsonrpc' => '2.0',
                        'id' => null,
                        'error' => ['code' => -32600, 'message' => 'Invalid Request'],
                    ];

                    continue;
                }
                $res = $this->mcp->handleMessage($user, $item);
                if ($res !== null) {
                    $responses[] = $res;
                }
            }

            return $responses === []
                ? response()->noContent(202)
                : response()->json($responses);
        }

        $result = $this->mcp->handleMessage($user, $payload);

        if ($result === null) {
            return response()->noContent(202);
        }

        return response()->json($result);
    }

    public function info(): JsonResponse
    {
        return response()->json([
            'name' => strtolower((string) config('app.name', 'crewdev')).'-tasks-mcp',
            'transport' => 'streamable-http',
            'endpoint' => url('/api/mcp'),
            'openapi' => url('/api/v1/openapi.json'),
            'auth' => 'Bearer <personal-access-token>',
            'note' => 'Отправляйте JSON-RPC 2.0 POST-запросы на /api/mcp. Токен выпускается в /admin/ai-agents.',
        ]);
    }

    public function destroy(): Response
    {
        return response()->noContent(204);
    }
}
