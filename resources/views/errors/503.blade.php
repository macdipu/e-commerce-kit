@extends('errors.layout')
@section('code', '503')
@section('title', __('Back in a minute'))
@section('message', $exception->getMessage() !== '' ? __($exception->getMessage()) : __('The shop is being updated. Please try again in a minute.'))
@section('actions')
    <button type="button" class="main" onclick="location.reload()">{{ __('Try again') }}</button>
    <a class="ghost" href="{{ url('/') }}">{{ __('Go to the home page') }}</a>
@endsection
