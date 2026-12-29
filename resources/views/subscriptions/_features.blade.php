{{-- Cosa include il piano: funzioni attive in admin e caratteristiche scritte a mano --}}
@if ($planFeatures = \App\Support\PlanAbilities::featuresOf($plan))
    <p class="kx-muted" style="margin:1rem 0 0;font-weight:700;">{{ __('subscription.included') }}</p>
    <ul class="kab-list" style="margin-top:.5rem;">@foreach ($planFeatures as $feature)<li>{{ $feature }}</li>@endforeach</ul>
@endif
