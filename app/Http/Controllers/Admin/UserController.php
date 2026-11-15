<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RequestLog;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? '';
        return view('admin.users-index', [
            'users' => User::query()->withCount(['orders', 'tickets'])
                ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                }))
                ->latest()->paginate(20)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function show(User $user): View
    {
        $user->loadCount(['orders', 'tickets', 'cartItems']);
        return view('admin.users-show', [
            'account' => $user,
            'lastLogin' => SecurityEvent::query()->where('user_id', $user->id)
                ->where('event_type', 'login_success')->latest()->first(),
            'lastRequest' => RequestLog::query()->where('user_id', $user->id)->latest()->first(),
            'recentOrders' => $user->orders()->latest()->limit(8)->get(),
            'recentActivity' => SecurityEvent::query()->where('user_id', $user->id)->latest()->limit(8)->get(),
        ]);
    }
}
