@extends('common.layout')
@section('title', __('messages.nav_shop_products'))
@section('content')
<div class="heading">
    <div>
        <h1>{{ __('messages.shop_heading') }}</h1>
    </div>
    <a class="btn alt" href="/orders">{{ __('messages.nav_my_orders') }}</a>
</div>
<form class="searchbar">
    <input type="search" name="search" aria-label="{{ __('messages.search_products') }}" placeholder="{{ __('messages.search_products_name') }}" value="{{ request('search') }}">
    <button>{{ __('messages.search') }}</button>
</form>
<div class="cards">
    @forelse($items as $p)
        <article class="card">
            @if($p->photo)
                <img loading="lazy" src="/media/{{ $p->photo }}" alt="{{ $p->name }}">
            @endif
            <small>{{ $p->sku }}</small>
            <h2>{{ $p->name }}</h2>
            <p>{{ $p->description }}</p>
            <b>RM {{ $p->price }}</b>
            <small>{{ __('messages.available') }} {{ $p->stock }}</small>
            <form method="post" action="/cart" class="actions">
                @csrf
                <input type="hidden" name="product" value="{{ $p->id }}">
                <input type="number" name="quantity" aria-label="{{ __('messages.cart_qty') }}" min="1" max="{{ min(999,$p->stock) }}" value="{{ $cart[$p->id]??1 }}" required>
                <button @disabled(!$p->stock)>{{ __('messages.add_to_cart') }}</button>
            </form>
        </article>
    @empty
        <p>{{ __('messages.no_products') }}</p>
    @endforelse
</div>
@include('common.pager',['rows'=>$items])
<section id="basket" class="panel">
    <h2>{{ __('messages.cart') }}</h2>
    @forelse($chosen as $p)
        <form method="post" action="/cart" class="actions">
            @csrf
            <input type="hidden" name="product" value="{{ $p->id }}">
            <b>{{ $p->name }}</b>
            <span>RM {{ $p->price }}</span>
            <input aria-label="{{ $p->name }} {{ __('messages.qty_suffix') }}" type="number" min="0" max="999" name="quantity" value="{{ $cart[$p->id] }}" required>
            <button class="alt">{{ __('messages.update') }}</button>
            <button name="quantity" value="0" class="quiet">{{ __('messages.remove') }}</button>
        </form>
    @empty
        <p>{{ __('messages.cart_empty') }}</p>
    @endforelse
    @if($chosen->isNotEmpty())
        <p>{{ __('messages.total') }} <strong>RM {{ number_format($chosen->sum(fn($p)=>$p->price*$cart[$p->id]),2) }}</strong></p>
        @auth
            <form method="post" action="/checkout">
                @csrf
                <input type="hidden" name="nonce" value="{{ $nonce }}">
                <button>{{ __('messages.confirm_order') }}</button>
            </form>
        @else
            <a href="/login">{{ __('messages.login_to_order') }}</a>
        @endauth
    @endif
</section>
<a class="mobile-cart" href="#basket">{{ __('messages.cart') }} · {{ array_sum($cart) }} {{ __('messages.items_unit') }} <strong>{{ __('messages.view_cart') }} ↑</strong></a>
@endsection