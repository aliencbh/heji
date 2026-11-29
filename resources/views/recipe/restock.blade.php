@extends('common.layout')
@section('title', __('messages.nav_restock'))
@section('content')
<h1>{{ __('messages.nav_restock') }}</h1>
<p class="lead">{{ $start->format('m.d') }} — {{ $end->format('m.d') }} · {{ __('messages.scheduled_days') }} {{ $ready }} / 7 {{ __('messages.days') }}</p>
@if($ready <7)
    <p class="notice">{{ __('messages.restock_incomplete') }}
        <a href="/admin/calendar?view=week&amp;date={{ $start->toDateString() }}">{{ __('messages.view_next_week_calendar') }}</a>
    </p>
@endif
<section class="panel">
    <h2>{{ __('messages.need_to_buy') }}</h2>
    @forelse($items->filter(fn($i)=>$i->buy >0) as $i)
        <div class="shoppingline">
            <b>{{ $i->name }}</b>
            <span>{{ $i->buy }} {{ $i->unit }} {{ $i->marinate?' · '.__('messages.need_marinate'):'' }}</span>
        </div>
    @empty
        <p>{{ __('messages.no_restock_needed') }}</p>
    @endforelse
</section>
<h2>{{ __('messages.stocktake_usage') }}</h2>
<div class="scroll">
    <table>
        <thead>
            <tr>
                <th>{{ __('messages.nav_ingredients') }}</th>
                <th>{{ __('messages.next_week_usage') }}</th>
                <th>{{ __('messages.planned_reserve') }}</th>
                <th>{{ __('messages.current_remaining') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $i)
                <tr>
                    <td>{{ $i->name }} · {{ $i->unit }}</td>
                    <td>{{ $i->needed }}</td>
                    <td>{{ $i->storable?$i->reserve:0 }}</td>
                    <td>
                        @can('page','restock.update')
                            <form method="post" class="actions">
                                @csrf
                                <input type="hidden" name="id" value="{{ $i->id }}">
                                <input type="number" min="0" step=".001" required name="remaining" value="{{ $i->remaining }}">
                                <button>{{ __('messages.update') }}</button>
                            </form>
                        @else
                            {{ $i->remaining }}
                        @endcan
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection