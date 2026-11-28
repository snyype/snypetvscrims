@extends('layouts.admin')

@section('title', 'Admin · Backups')
@section('admin-title', 'Backups')
@section('admin-lede', 'A snapshot of a game is saved every time it is restarted or restored. Restore one from its game page.')

@section('admin')
        <div class="panel" id="backups">
            <h2>♻️ Game backups <small>latest 50</small></h2>
            @include('partials.backup-list', ['backups' => $backups, 'showGame' => true])
        </div>
@endsection
