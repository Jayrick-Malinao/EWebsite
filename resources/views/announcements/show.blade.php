<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $announcement->title }} | Announcements</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-[#EEF5F1] text-[#164238]">
    <div
        id="sidebar-overlay"
        class="fixed inset-0 z-40 hidden bg-[#164238]/40 backdrop-blur-sm lg:hidden"
        aria-hidden="true"
    ></div>

    @include('dashboard.sidebar')

    <main class="min-h-screen lg:pl-72">
        <header class="sticky top-0 z-30 border-b border-white/80 bg-[#F8FCFA]/95 shadow-sm backdrop-blur">
            <div class="flex h-20 items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <div class="flex min-w-0 items-center gap-4">
                    <button
                        type="button"
                        id="mobileMenuButton"
                        class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-[#D2E1DA] bg-white text-[#0F6F5A] lg:hidden"
                        aria-label="Open navigation menu"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#168B70]">Communication</p>
                        <h1 class="mt-1 truncate text-lg font-bold text-[#164238]">Announcement details</h1>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-3">
                    @include('partials.notification-bell')
                    <div class="hidden text-right sm:block">
                        <p class="max-w-40 truncate text-sm font-bold text-[#164238]">{{ auth()->user()->name }}</p>
                        <p class="text-xs font-medium text-[#6D817A]">{{ auth()->user()->role ?? 'Staff' }}</p>
                    </div>
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl border border-white bg-[#E6F4EE] text-sm font-bold text-[#0F6F5A]">
                        {{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 1)) }}
                    </div>
                </div>
            </div>
        </header>

        <div class="mx-auto max-w-[1600px] space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
    <div class="space-y-6">
        <nav class="flex justify-end" aria-label="Breadcrumb">
            <a href="{{ route('announcements.index') }}"
                class="inline-flex items-center gap-2 rounded-xl border border-white bg-[#F8FCFA] px-4 py-2.5 text-sm font-bold text-[#0F6F5A] shadow-sm transition hover:bg-[#E4F3EC] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#168B70]">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7-7-7 7 7 7" />
                </svg>
                Back to announcements
            </a>
        </nav>

        @foreach (['success', 'error', 'warning', 'info'] as $type)
            @if (session($type))
                <div
                    data-toast-fallback="{{ $type }}"
                    class="rounded-xl border px-4 py-3 text-sm font-medium {{ $type === 'error' || $type === 'warning' ? 'border-red-200 bg-red-50 text-red-800' : 'border-green-200 bg-green-50 text-green-800' }}"
                    role="status"
                >
                    {{ session($type) }}
                </div>
            @endif
        @endforeach

        @php
            $targetLabels = [
                'specific' => 'Specific resident',
                'senior' => 'Senior citizens',
                'children' => 'Children',
                'pregnant' => 'Pregnant residents',
                'postnatal' => 'Postnatal residents',
                'maternal_care' => 'Maternal Care',
                'immunization' => 'Immunization',
                'general' => 'All active residents',
                'age_bracket' => 'Age bracket',
            ];
            $targetLabel = $targetLabels[$announcement->target_type]
                ?? ucwords(str_replace('_', ' ', $announcement->target_type));
            $smsDeliveries = $announcement->smsDeliveries;
        @endphp

        <section class="overflow-hidden rounded-3xl border border-white bg-gradient-to-br from-[#F8FCFA] to-[#EAF2EE] p-6 shadow-[0_8px_24px_rgba(107,134,124,0.12)] sm:p-8">
            <p class="mb-4 text-xs font-bold uppercase tracking-[0.16em] text-[#168B70]">Announcement details</p>
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full bg-[#E4F3EC] px-3 py-1 text-xs font-bold text-[#0F6F5A]">
                    {{ $announcement->status }}
                </span>
                <span class="rounded-full bg-[#EDF5F0] px-3 py-1 text-xs font-bold text-[#385C52]">
                    {{ $announcement->priority }} priority
                </span>
            </div>

            <h2 class="mt-5 text-2xl font-bold leading-tight text-[#164238] sm:text-3xl">
                {{ $announcement->title }}
            </h2>

            <div class="mt-6 rounded-2xl border border-white/80 bg-white/60 p-5 sm:p-6">
                <p class="text-xs font-bold uppercase tracking-wide text-[#6D817A]">Message</p>
                <p class="mt-3 whitespace-pre-line break-words text-base leading-7 text-[#385C52]">{{ $announcement->message }}</p>
            </div>

            <dl class="mt-8 grid gap-4 border-t border-[#D2E1DA] pt-6 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-xs font-bold uppercase tracking-wide text-[#6D817A]">Audience</dt>
                    <dd class="mt-1 text-sm font-semibold">{{ $targetLabel }}</dd>
                    @if (in_array($announcement->target_type, ['children', 'age_bracket'], true) && ! is_null($announcement->min_age) && ! is_null($announcement->max_age))
                        <dd class="mt-1 text-xs text-[#6D817A]">Ages {{ $announcement->min_age }}–{{ $announcement->max_age }}</dd>
                    @endif
                </div>
                <div>
                    <dt class="text-xs font-bold uppercase tracking-wide text-[#6D817A]">Recipients</dt>
                    <dd class="mt-1 text-sm font-semibold">{{ $announcement->recipients->count() }} residents &middot; {{ $smsDeliveries->count() }} SMS recipients</dd>
                </div>
                <div>
                    <dt class="text-xs font-bold uppercase tracking-wide text-[#6D817A]">Published</dt>
                    <dd class="mt-1 text-sm font-semibold">{{ $announcement->published_at?->format('M d, Y h:i A') ?? 'Not published' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-bold uppercase tracking-wide text-[#6D817A]">Created by</dt>
                    <dd class="mt-1 text-sm font-semibold">{{ $announcement->creator?->name ?? 'Unavailable' }}</dd>
                </div>
            </dl>
            @if ($smsDeliveries->isNotEmpty())
                <div class="mt-6 border-t border-[#D2E1DA] pt-5">
                    <p class="text-xs font-bold uppercase tracking-wide text-[#6D817A]">SMS status</p>
                    <p class="mt-1 text-sm font-semibold">{{ $announcement->smsStatus() }}</p>
                </div>
            @endif
            @if ($announcement->target_type === 'specific')
                <div class="mt-6 border-t border-[#D2E1DA] pt-5">
                    <h3 class="text-xs font-bold uppercase tracking-wide text-[#6D817A]">Selected residents</h3>
                    <ul class="mt-3 flex flex-wrap gap-2">
                        @foreach ($announcement->recipients as $recipient)
                            <li class="rounded-full bg-white px-3 py-1 text-sm font-semibold text-[#385C52]">
                                {{ $recipient->resident?->full_name ?? 'Resident unavailable' }}
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>

    </div>
        </div>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const menuButton = document.getElementById('mobileMenuButton');
            const overlay = document.getElementById('sidebar-overlay');
            const sidebar = document.querySelector('[data-sidebar]');

            if (menuButton && overlay && sidebar) {
                menuButton.addEventListener('click', () => {
                    sidebar.classList.remove('-translate-x-full');
                    overlay.classList.remove('hidden');
                });
                overlay.addEventListener('click', () => {
                    sidebar.classList.add('-translate-x-full');
                    overlay.classList.add('hidden');
                });
            }
        });
    </script>
</body>

</html>
