{{-- Any 5xx status Laravel has no page of its own for. The exception's message is not shown. --}}
@extends('errors::minimal')

@section('title', __('Server Error'))
@section('code', $exception->getStatusCode())
@section('message', __('Server Error'))
