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
    @if(session('success'))
      <div role="status" class="flash-success" data-toast>{{ session('success') }}</div>
    @endif
    @yield('content')
  </main>

  <x-site-footer />
  <script>document.querySelectorAll('[data-toast]').forEach(el=>{setTimeout(()=>{el.style.opacity='0';el.style.transition='opacity .3s';setTimeout(()=>el.remove(),300);},3000);});</script>
  @stack('scripts')
</x-hall-background>

</html>