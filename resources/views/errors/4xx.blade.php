{{-- Any 4xx status Laravel has no page of its own for. The exception's message is not shown. --}}
@extends('errors::minimal')

@section('title', __('Request Error'))
@section('code', $exception->getStatusCode())
@section('message', __('Request Error'))
