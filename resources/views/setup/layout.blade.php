<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'System Setup') | Barangay Calarian</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<x-hall-background class="public-site-background antialiased">
    <!-- Header -->
    <header class="py-5 px-4 sm:px-6 bg-white/95 backdrop-blur-md border-b border-white/20 shadow-sm sticky top-0 z-20">
        <div class="max-w-4xl mx-auto flex items-center justify-between">
            <div class="flex items-center gap-3">
                <x-brand-seal />
                <div>
                    <h1 class="text-lg font-bold text-slate-900 tracking-tight leading-tight">Barangay Calarian</h1>
                    <p class="text-xs text-slate-500 font-medium">System Onboarding & Initial Configuration</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200 shadow-sm">
                    <i class="fa-solid fa-wand-magic-sparkles text-[10px]"></i>
                    Setup Wizard
                </span>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="flex-1 py-10 px-4 sm:px-6 page-wrap">
        <div class="max-w-4xl mx-auto">
            @if(session('success'))
                <div class="mb-6 p-4 rounded-xl bg-emerald-500/15 backdrop-blur-sm border border-emerald-400/40 text-emerald-100 text-sm flex items-center gap-3 shadow-lg">
                    <i class="fa-solid fa-circle-check text-emerald-300 text-base"></i>
                    <span class="font-medium text-white">{{ session('success') }}</span>
                </div>
            @endif

            @if($errors->any())
                <div class="mb-6 p-4 rounded-xl bg-rose-500/15 backdrop-blur-sm border border-rose-400/40 text-rose-100 text-sm shadow-lg">
                    <div class="flex items-center gap-2 font-semibold mb-1 text-white">
                        <i class="fa-solid fa-triangle-exclamation text-rose-300"></i>
                        <span>Please correct the errors below:</span>
                    </div>
                    <ul class="list-disc list-inside space-y-0.5 text-xs text-rose-200">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Stepper Container Card -->
            <div class="bg-white/95 backdrop-blur-md rounded-2xl shadow-lg border border-white/20 p-4 sm:p-6 mb-6">
                <x-ui.stepper :steps="$steps ?? []" :current="$currentStep ?? 1" />
            </div>

            <!-- Wizard Card Container -->
            <div class="bg-white rounded-2xl shadow-2xl border border-slate-100 overflow-hidden">
                <div class="p-6 sm:p-10">
                    @yield('step-content')
                </div>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="py-5 text-center text-xs text-slate-300 border-t border-white/10 bg-slate-900/60 backdrop-blur-md">
        Barangay Calarian Executive Management & Reporting Platform &copy; {{ date('Y') }}
    </footer>
</x-hall-background>
</html>
