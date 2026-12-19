@props(['title', 'lead' => null])
<div class="mx-auto max-w-md">
    <div class="card p-7 sm:p-8">
        <span class="diamond mb-4"></span>
        <h1 class="text-2xl font-extrabold tracking-tight">{{ $title }}</h1>
        @if ($lead)<p class="mt-2 text-sm text-black/60">{{ $lead }}</p>@endif
        <div class="mt-6">{{ $slot }}</div>
    </div>
</div>
