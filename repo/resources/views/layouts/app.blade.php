<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ?? 'LexRoute' }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="antialiased bg-gray-50 min-h-screen text-gray-900">
        <header class="bg-white border-b border-gray-200">
            <div class="max-w-7xl mx-auto px-4 py-3 flex items-center justify-between">
                <div class="font-semibold">LexRoute</div>
                @auth
                @php
                    $roleNames = auth()->user()->roles()->pluck('name')->all();
                    $isAttorney   = in_array('Attorney', $roleNames);
                    $isCourier    = in_array('Courier', $roleNames);
                    $isOps        = in_array('Operations', $roleNames);
                    $isAdmin      = in_array('Administrator', $roleNames);
                    $isOpsOrAdmin = $isOps || $isAdmin;
                @endphp
                <nav class="text-sm flex gap-4" data-testid="main-nav">
                    @if ($isAttorney || $isOpsOrAdmin)
                        <a href="{{ route('attorney.requests') }}" class="hover:underline">Requests</a>
                    @endif
                    @if ($isCourier || $isOpsOrAdmin)
                        <a href="{{ route('courier.routes') }}" class="hover:underline">My Routes</a>
                    @endif
                    @if ($isOpsOrAdmin)
                        <a href="{{ route('ops.dispatch') }}" class="hover:underline">Dispatch</a>
                        <a href="{{ route('ops.review') }}" class="hover:underline">Review</a>
                        <a href="{{ route('ops.questions') }}" class="hover:underline">Questions</a>
                        <a href="{{ route('ops.allow_block') }}" class="hover:underline">Allow/Block</a>
                        <a href="{{ route('ops.service_tiers') }}" class="hover:underline">Tiers</a>
                    @endif
                    @if ($isAdmin)
                        <a href="{{ route('admin.users') }}" class="hover:underline">Users</a>
                        <a href="{{ route('admin.roles') }}" class="hover:underline">Roles</a>
                        <a href="{{ route('admin.audit') }}" class="hover:underline">Audit</a>
                    @endif
                </nav>
                @endauth
            </div>
        </header>
        <main class="max-w-7xl mx-auto px-4 py-6">
            {{ $slot }}
        </main>
        @livewireScripts
    </body>
</html>
