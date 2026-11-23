<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\Concerns\RespondsToAdminRequests;
use App\Models\TicketCategory;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TicketLimitController extends Controller
{
    use RespondsToAdminRequests;

    public function index(): View
    {
        return view('admin.ticket-limits', [
            'categories' => TicketCategory::query()->with('event.venue')->orderBy('event_id')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, TicketCategory $ticketCategory): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'purchase_limit' => ['required', 'integer', 'min:1', 'max:20'],
        ]);
        $oldLimit = $ticketCategory->purchase_limit;
        $ticketCategory->update($validated);

        AuditLogger::record('ticket_limit_updated', 'low', 'An administrator changed a ticket-category purchase limit.', [
            'ticket_category_id' => $ticketCategory->id,
            'category' => $ticketCategory->name,
            'old_limit' => $oldLimit,
            'new_limit' => $ticketCategory->purchase_limit,
        ], $request);

        return $this->adminSaved($request, "{$ticketCategory->name} is now limited to {$ticketCategory->purchase_limit} per customer account.", [
            'category_id' => $ticketCategory->id,
            'purchase_limit' => $ticketCategory->purchase_limit,
        ]);
    }
}
