{{-- Fixed "Loading listing…" pill shown while a showDetails() round-trip to
     the hub is in flight. A cold fetch takes seconds and the page otherwise
     gives no sign the click registered. wire:target with no arguments matches
     every parameterised call of the method; .delay keeps warm-cache opens
     (600 s details cache) from flashing it. --}}
<div wire:loading.delay wire:target="showDetails" class="fixed inset-x-0 bottom-6 z-50 flex justify-center pointer-events-none">
    <div class="inline-flex items-center gap-2.5 rounded-full bg-gray-900/90 px-4 py-2 text-xs font-semibold text-white shadow-lg ring-1 ring-white/10 dark:bg-white/10 dark:backdrop-blur">
        <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
        Loading listing&hellip;
    </div>
</div>
