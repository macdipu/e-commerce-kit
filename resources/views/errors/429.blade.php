@extends('errors.layout')
@section('code', '429')
@section('title', __('Too many tries'))
@section('message', __('Please wait a minute, then try again.'))
@section('actions')
    <button type="button" class="main" onclick="location.reload()">{{ __('Try again') }}</button>
    <a class="ghost" href="{{ url('/') }}">{{ __('Go to the home page') }}</a>
@endsection
