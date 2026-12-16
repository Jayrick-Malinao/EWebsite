@php
    $toastMessages = $toastMessagesOverride ?? [];
    if (! isset($toastMessagesOverride)) {
        foreach (['success', 'error', 'warning', 'info'] as $toastType) {
            $message = session($toastType);
            if (is_string($message) && trim($message) !== '') {
                $displayType = $toastType === 'success' && session('toast_delete') ? 'delete' : $toastType;
                $toastMessages[$displayType] = $message;
            }
        }

        if (isset($errors) && collect($errors->getBags())->contains(fn ($bag) => $bag->any()) && ! isset($toastMessages['error'])) {
            $toastMessages['error'] = 'Please review and correct the form errors.';
        }

        $searchResults = match (true) {
            request()->routeIs('residents.index') => $residents ?? null,
            request()->routeIs('households.index') => $households ?? null,
            request()->routeIs('health-records.index') => $healthRecords ?? null,
            request()->routeIs('health-visits.index') => $healthVisits ?? null,
            request()->routeIs('immunizations.index') => $immunizations ?? null,
            request()->routeIs('maternal-care.index') => $maternalCares ?? null,
            request()->routeIs('child-health.index') => $childHealths ?? null,
            request()->routeIs('senior-citizens.index') => $seniorCitizens ?? null,
            request()->routeIs('users.index') => $users ?? null,
            request()->routeIs('audit-logs.index') => $auditLogs ?? null,
            default => null,
        };

        if (
            $toastMessages === []
            && request()->filled('search')
            && $searchResults instanceof \Illuminate\Pagination\LengthAwarePaginator
            && $searchResults->total() === 0
        ) {
            $toastMessages['info'] = 'No records matched your search.';
        }
    }
@endphp

<div class="toast-viewport" data-toast-viewport aria-live="polite" aria-relevant="additions">
    @foreach ($toastMessages as $toastType => $message)
        <div class="toast toast--{{ $toastType }}" data-toast data-toast-type="{{ $toastType }}" role="{{ $toastType === 'error' ? 'alert' : 'status' }}">
            <span class="toast__icon" aria-hidden="true">
                @if ($toastType === 'delete')
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m3 0-1 12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2L6 7m4 4v6m4-6v6" />
                    </svg>
                @elseif (in_array($toastType, ['success', 'info'], true))
                    ✓
                @else
                    !
                @endif
            </span>
            <p class="toast__message">{{ $message }}</p>
            <button type="button" class="toast__close" data-toast-close aria-label="Dismiss notification">&times;</button>
        </div>
    @endforeach
</div>

<template data-toast-template="error">
    <div class="toast toast--error" data-toast data-toast-type="error" data-toast-validation role="alert">
        <span class="toast__icon" aria-hidden="true">!</span>
        <p class="toast__message">Please review and correct the form errors.</p>
        <button type="button" class="toast__close" data-toast-close aria-label="Dismiss notification">&times;</button>
    </div>
</template>

<template data-toast-template="delete">
    <div class="toast toast--delete" data-toast data-toast-type="delete" role="status">
        <span class="toast__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m3 0-1 12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2L6 7m4 4v6m4-6v6" />
            </svg>
        </span>
        <p class="toast__message"></p>
        <button type="button" class="toast__close" data-toast-close aria-label="Dismiss notification">&times;</button>
    </div>
</template>
