<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('partials.engagement-styles')
    <div class="km-shell kx-page" style="max-width:820px;">
        <div class="kx-head"><h1>{{ __('planet_admin.announcements_page', ['planet' => $chapter->name]) }}</h1></div>
        <section class="kx-card">@include('planet-admin._announcement_list', ['canDelete' => false])</section>
    </div>
</x-app-layout>
