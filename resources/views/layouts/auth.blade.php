<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>{{ config('app.browser_title') }}</title>
  @vite(['resources/css/app.css', 'resources/js/smooth-scroll.js'])
    @include('partials.browser-icons')
</head>
<body class="bg-gray-50 flex items-center justify-center min-h-screen">
  <div class="bg-white p-6 rounded shadow w-full max-w-md">
    @yield('content')
  </div>
</body>
</html>
