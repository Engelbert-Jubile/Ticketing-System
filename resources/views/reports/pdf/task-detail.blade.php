@extends('reports.pdf.layout')

@section('heading', __('report_pdf.task_detail'))

@section('content')
    @include('reports.pdf.task-record')
@endsection
