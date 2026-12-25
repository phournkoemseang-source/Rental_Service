<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ShopContext;
use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\NotificationRecord;
use App\Models\Shop;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use App\Support\TableColumns;
use Illuminate\Validation\ValidationException;

class NotificationController extends Controller
{
    use ShopContext;

    public function index(Request $request)
    {
        if (!TableColumns::of('notifications')) {
            return response()->json([]);
        }

        $user = $request->user();
        $shopId = null;
        if ($this->isShopContextRequired($user)) {
            $shopId = $this->requireShopId($request);
            if (!$shopId) {
                return response()->json([]);
            }
        }

        $query = NotificationRecord::with([
            'user:id,name,email,profile_picture,img_url',
            'related' => fn (MorphTo $relation) => $relation->morphWith([
                Message::class => ['sender:id,name,email,profile_picture,img_url']
            ])
        ])
            ->orderByDesc('created_at');

        $includeAllForAdmin = filter_var($request->query('include_all'), FILTER_VALIDATE_BOOLEAN);
        if (!$includeAllForAdmin || strtolower((string) ($user->role ?? '')) !== 'admin') {
            $query->where(function ($builder) use ($user) {
                $builder->where('user_id', $user->id);
                if ($user->role) {
                    $builder->orWhere('role', $user->role);
                }
            });
        }

        if ($shopId && TableColumns::has('notifications', 'shop_id')) {
            $userShopIds = $this->getShopIdsFromUser($request);
            if (!empty($userShopIds) && !in_array($shopId, $userShopIds)) {
                return response()->json([]);
            }
            $query->where('shop_id', $shopId);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($builder) use ($search) {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%")
                    ->orWhere('type', 'like', "%{$search}%");
            });
        }

        $notifications = $query->get();
        return response()->json($notifications);
    }

    public function update(Request $request, NotificationRecord $notification)
    {
        $this->authorizeOwnership($request->user(), $notification);
        $data = $request->validate(['is_read' => 'required|boolean']);
        $notification->update($data);
        // Same relations as index(), so the row keeps its name/avatar after being read.
        return response()->json($notification->refresh()->load([
            'user:id,name,email,profile_picture,img_url',
            'related' => fn (MorphTo $relation) => $relation->morphWith([
                Message::class => ['sender:id,name,email,profile_picture,img_url']
            ])
        ]));
    }

    public function markAllAsRead(Request $request)
    {
        if (!TableColumns::of('notifications')) {
            return response()->json(['updated' => 0]);
        }

        $user = $request->user();
        $shopId = null;
        if ($this->isShopContextRequired($user)) {
            $shopId = $this->requireShopId($request);
            if (!$shopId) {
                return response()->json(['updated' => 0]);
            }
        }

        $query = NotificationRecord::where(function ($builder) use ($user) {
            $builder->where('user_id', $user->id);
            if ($user->role) {
                $builder->orWhere('role', $user->role);
            }
        });
        if (TableColumns::has('notifications', 'shop_id')) {
            if ($shopId) {
                $query->where('shop_id', $shopId);
            }
        }
        $updated = $query->update(['is_read' => true]);
        return response()->json(['updated' => $updated]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (!$this->isAdmin($user)) {
            abort(403);
        }

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'message' => 'required|string',
            'target' => 'required|in:user,shop_owner',
            'user_id' => 'required_if:target,user|nullable|integer',
            'shop_id' => 'required_if:target,shop_owner|nullable|integer',
        ]);

        if ($data['target'] === 'user') {
            $recipient = User::find($data['user_id']);
            if (!$recipient) {
                throw ValidationException::withMessages(['user_id' => ['User not found']]);
            }

            $notification = NotificationService::sendToUser(
                $recipient,
                $data['title'],
                $data['message'],
                [
                    'type' => 'message',
                    'attributes' => [
                        'role' => 'user',
                        'sent_by' => 'admin',
                    ],
                ]
            );
        } else {
            $shop = Shop::with('owner')->find($data['shop_id']);
            if (!$shop || !$shop->owner) {
                throw ValidationException::withMessages(['shop_id' => ['Shop owner not found']]);
            }

            $notification = NotificationService::sendToUser(
                $shop->owner,
                $data['title'],
                $data['message'],
                [
                    'type' => 'message',
                    'attributes' => [
                        'role' => 'shop_owner',
                        'shop_id' => $shop->id,
                        'sent_by' => 'admin',
                    ],
                ]
            );
        }

        return response()->json($notification, 201);
    }

    protected function authorizeOwnership($user, NotificationRecord $notification)
    {
        if ($notification->user_id === $user->id) {
            return true;
        }
        if ($notification->role && $notification->role === $user->role) {
            return true;
        }
        abort(403);
    }

    protected function isShopContextRequired(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        $role = strtolower((string) ($user->role ?? ''));
        return in_array($role, ['shop_owner'], true);
    }

    protected function isAdmin($user): bool
    {
        if (!$user) {
            return false;
        }
        if ($user->is_admin === true) {
            return true;
        }
        $role = strtolower((string) ($user->role ?? ''));
        return $role === 'admin';
    }
}
