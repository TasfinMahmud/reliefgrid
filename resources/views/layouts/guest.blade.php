<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'ReliefGrid') }}</title>

        @vite('resources/js/app.js')
    </head>
    <body>
        <div class="auth-wrapper d-flex flex-column align-items-center justify-content-center p-3">
            <a href="/" class="auth-brand mb-4 text-center">
                <span class="rg-brand-mark"><x-icon name="logo" :size="24" /></span>
                <span>
                    <span class="d-block fs-2 fw-bold lh-1">ReliefGrid</span>
                    <span class="d-block small opacity-75 mt-1">Humanitarian Aid Distribution &amp; Settlement Resilience</span>
                </span>
            </a>

            <div class="card auth-card border-0">
                <div class="card-body p-4 p-sm-5">
                    {{ $slot }}
                </div>
            </div>
        </div>
    </body>
</html>
