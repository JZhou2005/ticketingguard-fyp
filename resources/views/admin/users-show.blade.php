@extends('layouts.app')
@section('title', 'User account details')
@section('content')
<nav class="breadcrumb"><a href="{{ route('admin.users.index') }}">Users</a><span aria-hidden="true">/</span><span>{{ $account->name }}</span></nav>
<div class="page-heading"><div><p class="eyebrow">ACCOUNT DETAILS</p><h1>{{ $account->name }}</h1><p class="muted">Registered account information and recent account-linked activity.</p></div></div>
<section class="admin-account-facts">
    <article><span>Email</span><strong>{{ $account->email }}</strong></article>
    <article><span>Role / status</span><strong>{{ ucfirst($account->role) }} · {{ $account->is_active ? 'Active' : 'Inactive' }}</strong></article>
    <article><span>Joined</span><strong>{{ $account->created_at->format('d M Y, H:i') }}</strong></article>
    <article><span>Last successful login</span><strong>{{ $lastLogin?->created_at?->format('d M Y, H:i') ?? 'Not recorded' }}</strong></article>
    <article><span>Last account-linked request</span><strong>{{ $lastRequest?->created_at?->format('d M Y, H:i') ?? 'Not recorded' }}</strong></article>
    <article><span>Orders / tickets / cart items</span><strong>{{ $account->orders_count }} / {{ $account->tickets_count }} / {{ $account->cart_items_count }}</strong></article>
</section>
<p class="admin-privacy-note">IP addresses can be shared. An attempted email on a failed login does not prove this account made that attempt. Passwords, password hashes and session tokens are not shown.</p>
<div class="two-columns">
    <section class="section-card"><div class="section-title"><h2>Recent orders</h2><a href="{{ route('admin.transactions') }}">All transactions</a></div><div class="event-list">@forelse($recentOrders as $order)<article><span class="status {{ $order->status }}">{{ $order->status }}</span><div><strong>RM {{ number_format($order->total, 2) }}</strong><p>{{ $order->reference }}</p><small>{{ $order->created_at->format('d M Y, H:i') }}</small></div></article>@empty<p>No orders recorded.</p>@endforelse</div></section>
    <section class="section-card"><div class="section-title"><h2>Account-linked security activity</h2><a href="{{ route('admin.audit-logs') }}">Audit log</a></div><div class="event-list">@forelse($recentActivity as $event)<article><span class="severity {{ $event->severity }}">{{ $event->severity }}</span><div><strong>{{ str_replace('_', ' ', $event->event_type) }}</strong><p>{{ $event->description }}</p><small>{{ $event->created_at->format('d M Y, H:i') }}</small></div></article>@empty<p>No linked activity recorded.</p>@endforelse</div></section>
</div>
@endsection
