@extends('reports.pdf.layout')

@section('heading', __('report_pdf.project_detail'))

@section('content')
    @include('reports.pdf.project-record')
@endsection
