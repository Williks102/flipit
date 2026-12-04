<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $params = $request->validate([
            'q' => ['sometimes', 'string', 'max:100'],
            'blocked' => ['sometimes', 'boolean'],
        ]);

        $users = User::query()
            ->withCount('items')
            ->when($params['q'] ?? null, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
                $q->where(fn ($w) => $w->where('full_name', 'ilike', $like)->orWhere('email', 'ilike', $like)->orWhere('phone', 'ilike', $like));
            })
            ->when($request->has('blocked'), fn ($q) => $request->boolean('blocked') ? $q->whereNotNull('blocked_at') : $q->whereNull('blocked_at'))
            ->latest('created_at')
            ->paginate(20);

        return response()->json([
            'data' => $users->getCollection()->map(fn (User $u) => $this->present($u))->all(),
            'meta' => ['current_page' => $users->currentPage(), 'last_page' => $users->lastPage(), 'total' => $users->total()],
        ]);
    }

    /** Suspend un compte : plus de connexion, et ses jetons sont révoqués immédiatement. */
    public function block(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], [
            'reason.required' => 'Indiquez la raison de la suspension.',
        ]);

        if ($user->is_admin) {
            return response()->json(['message' => 'Un administrateur ne peut pas être suspendu.'], 422);
        }

        $user->forceFill(['blocked_at' => now()])->save();
        $user->tokens()->delete();

        AdminAuditLog::record($request->user(), 'user.block', 'user', $user->id, ['reason' => $data['reason']]);

        return response()->json(['data' => $this->present($user->fresh()->loadCount('items'))]);
    }

    public function unblock(Request $request, User $user): JsonResponse
    {
        $user->forceFill(['blocked_at' => null])->save();

        AdminAuditLog::record($request->user(), 'user.unblock', 'user', $user->id);

        return response()->json(['data' => $this->present($user->fresh()->loadCount('items'))]);
    }

    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'phone' => $user->phone,
            'city' => $user->city,
            'commune' => $user->commune,
            'rating' => $user->rating,
            'wallet_balance' => $user->wallet_balance,
            'is_admin' => $user->is_admin,
            'verification_status' => $user->verification_status,
            'blocked_at' => $user->blocked_at,
            'items_count' => $user->items_count ?? null,
            'created_at' => $user->created_at,
        ];
    }
}
