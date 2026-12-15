@extends('errors.layout')
@section('code', '419')
@section('title', __('Page expired'))
@section('message', __('The page was open too long. Go back, refresh the page and try again.'))
@section('actions')
    <button type="button" class="main" onclick="location.reload()">{{ __('Refresh the page') }}</button>
    <a class="ghost" href="{{ url('/') }}">{{ __('Go to the home page') }}</a>
@endsection
