<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SocialUserBlock;
use App\Models\User;
use App\Services\Community\FeedResponseCache;
use Illuminate\Http\Request;

/**
 * Lets any employee block another employee across chat and the company feed
 * (App Store Guideline 1.2, Google Play User Generated Content policy).
 * Blocking does not need a feed or chat permission.
 */
class UserBlockApiController extends Controller
{
    public function index(Request $request)
    {
        $blocks = SocialUserBlock::where('user_id', $request->user()->id)
            ->with('blockedUser:id,name,username,avatar,deleted_at')
            ->latest('id')
            ->get();

        return response()->json(['data' => $blocks->map(fn (SocialUserBlock $block) => [
            'id' => (int) $block->blocked_user_id,
            'name' => $block->blockedUser?->name ?? 'Former employee',
            'username' => $block->blockedUser?->username,
            'avatar' => $block->blockedUser?->avatar_url,
            'blocked_at' => $block->created_at?->toIso8601String(),
        ])->values()]);
    }

    public function store(Request $request, User $user)
    {
        $companyId = (int) $request->user()->company_id;
        abort_if($companyId === 0, 403, 'Your employee account has no company assigned.');
        abort_unless((int) $user->company_id === $companyId, 404);
        abort_if((int) $user->id === (int) $request->user()->id, 422, 'You cannot block yourself.');

        $block = SocialUserBlock::createOrFirst(
            ['user_id' => $request->user()->id, 'blocked_user_id' => $user->id],
            ['company_id' => $companyId],
        );
        FeedResponseCache::bump($companyId);

        return response()->json([
            'blocked' => true,
            'blocked_at' => $block->created_at?->toIso8601String(),
            'message' => 'User blocked.',
        ]);
    }

    /** Chat screens opened from a notification only know the username. */
    public function storeFromBody(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required_without:username', 'nullable', 'integer', 'min:1'],
            'username' => ['required_without:user_id', 'nullable', 'string', 'max:191'],
        ]);
        $companyId = (int) $request->user()->company_id;
        abort_unless($companyId, 404);
        // Usernames may repeat across companies: look only in the caller's.
        $user = User::query()
            ->where('company_id', $companyId)
            ->when(
                isset($data['user_id']),
                fn ($query) => $query->whereKey($data['user_id']),
                fn ($query) => $query->where('username', trim((string) $data['username'])),
            )
            ->first();
        abort_unless($user, 404);

        return $this->store($request, $user);
    }

    /** Takes a raw id so people who have since left can still be unblocked. */
    public function destroy(Request $request, int $user)
    {
        SocialUserBlock::where('user_id', $request->user()->id)->where('blocked_user_id', $user)->delete();
        if ($request->user()->company_id) FeedResponseCache::bump((int) $request->user()->company_id);

        return response()->json(['blocked' => false, 'message' => 'User unblocked.']);
    }
}
