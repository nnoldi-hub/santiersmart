<?php

namespace App\Shared\Push;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PushController
{
    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        /** @var User $user */
        $user = $request->user();

        PushSubscription::query()->withoutGlobalScopes()->updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'device' => Str::limit((string) $request->userAgent(), 115, ''),
            ],
        );

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $endpoint = (string) $request->input('endpoint');
        PushSubscription::query()->withoutGlobalScopes()
            ->where('user_id', $request->user()->id)
            ->when($endpoint !== '', fn ($q) => $q->where('endpoint_hash', hash('sha256', $endpoint)))
            ->delete();

        return response()->json(['ok' => true]);
    }

    public function test(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->notify(new TestPush);

        return response()->json(['ok' => true]);
    }
}
