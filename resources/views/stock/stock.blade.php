@extends('common.layout')
@section('title', __('messages.nav_purchase_workspace'))
@section('content')
<h1>{{ __('messages.nav_purchase_workspace') }}</h1>
<section class="panel">
    <h2>{{ __('messages.submit_purchase') }}</h2>
    <form method="post" action="/purchase" class="formgrid">
        @csrf
        <input type="hidden" name="client_ref" value="{{ \Illuminate\Support\Str::uuid() }}">
        <label>{{ __('messages.item') }}
            <select required name="product_id">
                @foreach($products as $p)
                    <option value="{{ $p->id }}">{{ $p->name }} · {{ __('messages.nav_stock') }} {{ $p->stock }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('messages.purchase_qty') }}
            <input required type="number" name="quantity" min="1" max="1000000">
        </label>
        <label class="wide">{{ __('messages.note') }}
            <input name="note" maxlength="500">
        </label>
        <div>
            <button>{{ __('messages.submit_purchase_order') }}</button>
        </div>
    </form>
</section>
<h2>{{ __('messages.my_purchases') }}</h2>
<div class="scroll">
    <table>
        <thead>
            <tr>
                <th>{{ __('messages.order_no') }}</th>
                <th>{{ __('messages.item') }}</th>
                <th>{{ __('messages.quantity') }}</th>
                <th>{{ __('messages.status') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($mine as $row)
                <tr>
                    <td>#{{ $row->id }}</td>
                    <td>{{ $products->firstWhere('id',$row->product_id)?->name??'#'.$row->product_id }}</td>
                    <td>{{ $row->quantity }}</td>
                    <td>{{ $row->status }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4">{{ __('messages.no_purchases') }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@include('common.pager',['rows'=>$mine])
@endsection