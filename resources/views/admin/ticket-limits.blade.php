@extends('layouts.app')
@section('title', 'Ticket purchase limits')
@section('content')
<div class="page-heading">
    <div><p class="eyebrow">ORGANIZER SALES CONTROL</p><h1>Ticket purchase limits</h1><p class="muted">Configure the maximum cumulative quantity each customer account may purchase in a ticket category. Completed purchases count toward the limit.</p></div>
</div>

<section class="section-card">
    <div class="table-wrap">
        <table>
            <thead><tr><th>Event</th><th>Category</th><th>Venue</th><th>Per-account limit</th><th>Update</th></tr></thead>
            <tbody>
            @forelse($categories as $category)
                <tr>
                    <td><strong>{{ $category->event->title }}</strong><small>{{ $category->event->starts_at->format('d M Y, H:i') }}</small></td>
                    <td>{{ $category->name }}</td>
                    <td>{{ $category->event->venue->name }}</td>
                    <td colspan="2">
                        <form class="inline-form" action="{{ route('admin.ticket-limits.update', $category) }}" method="POST">
                            @csrf @method('PUT')
                            <input type="number" name="purchase_limit" min="1" max="20" value="{{ $category->purchase_limit }}" aria-label="Purchase limit for {{ $category->name }}">
                            <button class="button small" type="submit">Save limit</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">No ticket categories are configured.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<div class="explain-strip"><b>Enforced at:</b><span>Catalogue quantity</span><i>→</i><span>Cart update</span><i>→</i><span>Protected checkout</span><i>→</i><span>Previous completed orders</span></div>
@endsection
