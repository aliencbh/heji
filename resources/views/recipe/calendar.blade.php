@extends('common.layout')
@section('title', __('messages.nav_calendar'))
@push('styles')
<link rel="stylesheet" href="/assets/calendar.css">
@endpush
@section('content')
@php($month=$mode==='month')
@php($weekdays=['', __('messages.week_mon'), __('messages.week_tue'), __('messages.week_wed'), __('messages.week_thu'), __('messages.week_fri'), __('messages.week_sat'), __('messages.week_sun')])
@php($canEdit=auth()->user()->can('page','calendar.edit'))
<div class="heading">
    <div>
        <h1>{{ __('messages.nav_calendar') }}</h1>
        <p class="lead">{{ $month ? $start->format(__('messages.year_month')) : $start->format('Y.m.d').' — '.$end->format('Y.m.d') }}</p>
    </div>
    <nav class="cal-switch" aria-label="{{ __('messages.calendar_view') }}">
        @foreach(['month'=>__('messages.month_view'),'week'=>__('messages.week_view')] as $value=>$label)
            <a href="?view={{ $value }}&amp;date={{ $focus->toDateString() }}" @if($mode===$value) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
</div>
<div class="toolbar cal-tools">
    <nav aria-label="{{ __('messages.date_nav') }}">
        <a class="btn alt" rel="prev" href="?view={{ $mode }}&amp;date={{ $previous->toDateString() }}">{{ $month?__('messages.prev_month'):__('messages.prev_week') }}</a>
        <a class="btn alt" href="?view={{ $mode }}">{{ $month?__('messages.this_month'):__('messages.this_week') }}</a>
        <a class="btn alt" rel="next" href="?view={{ $mode }}&amp;date={{ $next->toDateString() }}">{{ $month?__('messages.next_month'):__('messages.next_week') }}</a>
    </nav>
    @if($canEdit && $generateFrom->lessThanOrEqualTo($end))
        <form method="post" action="/admin/calendar/generate" data-confirm="{{ __('messages.rearrange') }} {{ $generateFrom->toDateString() }} {{ __('messages.to') }} {{ $end->toDateString() }} {{ __('messages.dishes') }}?">
            @csrf
            <input type="hidden" name="view" value="{{ $mode }}">
            <input type="hidden" name="day" value="{{ $generateFrom->toDateString() }}">
            <input type="hidden" name="length" value="{{ (int)$generateFrom->diffInDays($end)+1 }}">
            <button>{{ __('messages.rearrange') }}</button>
        </form>
    @endif
    @if($canEdit)
        <details>
            <summary>{{ __('messages.continuous_schedule') }}</summary>
            <form method="post" class="