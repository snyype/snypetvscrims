@extends('layouts.admin')

@section('title', 'Admin · Games')
@section('admin-title', 'Games')
@section('admin-lede', 'The games matches can be hosted in (CS2, Valorant, …). Each one has its own map pool on the Maps page.')

@section('admin')
        <div class="panel" id="titles">
            <h2>Game titles <small>the games matches can be hosted in</small></h2>
            @include('partials.manage.titles')
        </div>

@endsection
