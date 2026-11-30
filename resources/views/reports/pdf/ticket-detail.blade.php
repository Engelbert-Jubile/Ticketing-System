@extends('reports.pdf.layout')

@section('heading', __('ticket_report.title'))

@section('content')
    @include('reports.pdf.ticket-record')
@endsection
