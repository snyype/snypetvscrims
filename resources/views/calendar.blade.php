@extends('layouts.app')

@section('title', 'Calendar')
@section('description', 'Upcoming games on '.\App\Support\Site::get('layout.brand_name').': dates, matchups and sign-ups.')

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">Upcoming</span><span class="block">Calendar</span></h1>
        <p>Every game coming up. Say you're in, add it to your calendar, or subscribe once and stay up to date.</p>
    </div>

    <div class="stack">
        <div class="panel subscribe">
            <div>
                <h2>📅 Subscribe</h2>
                <p class="hint">Add this link to Google Calendar (Other calendars → From URL), Apple Calendar or Outlook and new games show up by themselves.</p>
            </div>
            @include('partials.copy-link', ['url' => route('calendar.feed'), 'label' => 'Calendar feed URL'])
        </div>

        @forelse ($scheduled as $day => $games)
            <section class="panel cal-day">
                <h2>{{ \Illuminate\Support\Carbon::parse($day)->isToday() ? 'Today' : (\Illuminate\Support\Carbon::parse($day)->isTomorrow() ? 'Tomorrow' : \Illuminate\Support\Carbon::parse($day)->format('l, F j')) }}
                    <small>{{ $games->count() }} {{ Str::plural('game', $games->count()) }}</small></h2>
                @foreach ($games as $g)
                    @include('partials.calendar-row', ['g' => $g])
                @endforeach
            </section>
        @empty
            @if ($unscheduled->isEmpty())
                <div class="panel"><p class="hint">No games coming up yet. Check back soon.</p></div>
            @endif
        @endforelse

        @if ($unscheduled->isNotEmpty())
            <section class="panel cal-day">
                <h2>Date to be announced <small>{{ $unscheduled->count() }}</small></h2>
                @foreach ($unscheduled as $g)
                    @include('partials.calendar-row', ['g' => $g])
                @endforeach
            </section>
        @endif
    </div>
</div>
@include('partials.local-time-script')
@endsection
