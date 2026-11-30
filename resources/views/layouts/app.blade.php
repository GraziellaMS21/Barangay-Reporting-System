<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Barangay Calarian Reports')</title>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  @stack('head')
</head>

<x-hall-background class="public-site-background">
  <x-site-header />

  @yield('hero')

  <main class="page-wrap @yield('page-wrap-class')">
    @yield('content')
  </main>

  <x-site-footer />
  <x-ui.toast />
  @stack('scripts')
</x-hall-background>

</html>