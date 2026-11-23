<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate(['status' => ['nullable', 'in:processing,completed,rolled_back']]);
        return view('admin.transactions', [
                'orders' => Order::with(['user', 'items'])
                ->when($validated['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->latest()->paginate(20)->withQueryString(),
        ]);
    }
}
