@extends('errors.layout')

@section('title', __('The server could not complete your request'))
@section('code', '500')
@section('message', __('Wait a moment and open the page again. If you were saving something, check whether it was saved before submitting again.'))
@section('helper', __('Server error'))
@section('button_label', __('Kembali ke Dashboard'))
@section('button_url', url('/'.app()->getLocale().'/dashboard'))
@section('extra')
  @if(request()->isMethodSafe())
    <a href="{{ url()->current() }}">{{ __('Reload page') }}</a>
  @endif
  @if($requestId = request()->attributes->get('portal_audit_id'))
    <p>{{ __('If the problem continues, share this request ID with support.') }} <code>{{ $requestId }}</code></p>
  @endif
@endsection
@section('art', 'images/error-abstract-graph.svg')
