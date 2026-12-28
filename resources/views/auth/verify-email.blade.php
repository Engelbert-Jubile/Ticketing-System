@extends('layouts.app')

@section('title', __('Verify your email'))

@section('content')
    <div class="mx-auto my-10 w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <h1 class="mb-4 text-2xl font-bold">{{ __('Verify your email') }}</h1>
        @include('auth.verification-code-form')
        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <button type="submit" class="text-sm font-medium text-slate-600 hover:underline">{{ __('Logout') }}</button>
        </form>
    </div>
@endsection
