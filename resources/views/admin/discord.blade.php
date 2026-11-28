@extends('layouts.admin')

@section('title', 'Admin · Discord')
@section('admin-title', 'Discord')
@section('admin-lede', 'The bot moves each team into its own voice channel. Webhooks post announcements: game scheduled, check-in open and results.')

@section('admin')
        <div class="panel" id="discord-bot">
            <h2>🤖 Discord bot <small>moves players into team voice channels</small></h2>
            @include('partials.discord-bot')
            @if (! \App\Services\Discord::inviteUrl())
                @include('partials.contact-dev')
            @endif
        </div>

        <div class="panel" id="announcements">
            <h2>📣 Announcements <small>posted to a channel through a webhook</small></h2>
            <div class="setup-list">
                @foreach ($webhooks as $label => $set)
                    <div @class(['setup-item', 'ok' => $set])>
                        <span class="dot" aria-hidden="true"></span>
                        <b>{{ $label }}</b>
                        <span class="hint">{{ $set ? 'Webhook set' : 'Not set' }}</span>
                    </div>
                @endforeach
            </div>
            <p class="hint" style="margin-top:12px">
                Webhook URLs are secrets, so they live in the server's <code>.env</code>, not here:
                <code>DISCORD_ANNOUNCE_WEBHOOK</code> for every game, or <code>DISCORD_WEBHOOK_SNYPETV</code> / <code>DISCORD_WEBHOOK_ZENO</code> per server.
                Get one from Channel settings → Integrations → Webhooks → New Webhook → Copy Webhook URL.
            </p>
        </div>
@endsection
