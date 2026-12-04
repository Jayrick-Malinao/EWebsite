@php
    $sidebarId = match (auth()->user()->role) {
        'System Administrator' => 'adminSidebar',
        'Health Worker' => 'healthworkerSidebar',
        'Official' => 'officialSidebar',
    };
@endphp

<button
    type="button"
    id="sidebarOpen"
    class="{{ $buttonClass }} inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl lg:hidden"
    aria-label="Open navigation menu"
    aria-controls="{{ $sidebarId }}"
    aria-expanded="false"
>
    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
    </svg>
</button>
