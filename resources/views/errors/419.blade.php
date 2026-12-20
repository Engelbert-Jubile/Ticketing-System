@extends('errors.layout')

@section('title', '419 - Halaman Kedaluwarsa')
@section('code', '419')
@section('message', __('The form or session has expired. Reopen the form by navigating from the home page, then sign in again if prompted.'))
@section('button_label', __('Back to home'))
@section('button_url', url('/'))
@section('art', 'images/error-abstract-graph.svg')
