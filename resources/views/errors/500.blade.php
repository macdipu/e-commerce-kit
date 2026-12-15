@extends('errors.layout')
@section('code', '500')
@section('title', __('Something went wrong'))
@section('message', __('We could not open this page right now. Please try again in a moment. The problem has been noted.'))
@section('actions')
    <button type="button" class="main" onclick="location.reload()">{{ __('Try again') }}</button>
    <a class="ghost" href="{{ url('/') }}">{{ __('Go to the home page') }}</a>
@endsection
