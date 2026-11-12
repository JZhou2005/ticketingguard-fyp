@extends('layouts.app')
@section('title', $item->name)
@section('body-class', 'ticketing-theme allocation-page')
@section('content')
@php($maxSelectable = min($item->stock, $item->remaining_purchase_allowance))
<nav class="breadcrumb dark-breadcrumb"><a href="{{ route('items.index') }}">World tours</a><span>/</span><span>{{ $item->name }}</span></nav>
<section class="item-detail">
    <div class="item-detail-art"><span class="item-detail-code">TG</span><span class="availability available">Available now</span><div><small>Protected inventory</small><strong>{{ $item->stock }}</strong><span>units remaining</span></div></div>
    <div class="item-detail-content">
        <p class="eyebrow">ITEM INFORMATION</p>
        <h1>{{ $item->name }}</h1>
        <p class="detail-lead">{{ $item->description }}</p>
        <div class="detail-price"><strong>RM {{ number_format($item->price, 2) }}</strong><span>per unit</span></div>
        <div class="limit-callout dark-limit-callout"><strong>Purchase limit: {{ $item->purchase_limit }} per customer account</strong><span>You may currently purchase {{ $item->remaining_purchase_allowance }} more.</span></div>
        <form action="{{ route('cart.store', $item) }}" method="POST" class="detail-purchase-form">
            @csrf
            <label>Quantity<input type="number" name="quantity" min="1" max="{{ max(1, $maxSelectable) }}" value="1"></label>
            <button class="button accent" type="submit">Add to cart and review</button>
        </form>
    </div>
</section>
<section class="detail-information-grid">
    <article class="section-card"><p class="eyebrow">FULL INFORMATION</p><h2>Product details</h2><p>{{ $item->details ?: $item->description }}</p></article>
    <article class="section-card"><p class="eyebrow">PURCHASE NOTES</p><h2>Before checkout</h2><p>{{ $item->purchase_notes ?: 'Availability is confirmed again during protected checkout.' }}</p></article>
</section>
@endsection
