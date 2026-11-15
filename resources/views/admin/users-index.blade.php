@extends('layouts.app')
@section('title', 'User accounts')
@section('content')
<div class="page-heading"><div><p class="eyebrow">ACCOUNT DIRECTORY</p><h1>Users</h1><p class="muted">Review registered accounts, ticket purchases and account-linked activity. Passwords are never displayed.</p></div></div>
<form class="admin-user-search" method="GET" action="{{ route('admin.users.index') }}"><label for="user-search">Search name or email</label><input id="user-search" name="search" value="{{ $search }}" maxlength="100" placeholder="Find a user"><button class="button" type="submit">Search</button>@if($search !== '')<a href="{{ route('admin.users.index') }}">Clear</a>@endif</form>
<section class="section-card flush"><div class="table-wrap"><table><thead><tr><th>Account</th><th>Role</th><th>Status</th><th>Orders</th><th>Tickets</th><th>Joined</th><th></th></tr></thead><tbody>
@forelse($users as $account)
    <tr><td><strong>{{ $account->name }}</strong><small>{{ $account->email }}</small></td><td>{{ ucfirst($account->role) }}</td><td><span class="status {{ $account->is_active ? 'completed' : 'rolled_back' }}">{{ $account->is_active ? 'Active' : 'Inactive' }}</span></td><td>{{ $account->orders_count }}</td><td>{{ $account->tickets_count }}</td><td>{{ $account->created_at->format('d M Y') }}</td><td><a href="{{ route('admin.users.show', $account) }}">View details</a></td></tr>
@empty
    <tr><td colspan="7">No accounts match this search.</td></tr>
@endforelse
</tbody></table></div><div class="pagination">{{ $users->links() }}</div></section>
@endsection
