{{-- A section's clickable heading: icon, title, what the section is for, and an optional count. Folds the section. --}}
<button type="button" class="dash-head" aria-expanded="true">
    <span class="dash-head__icon dash-head__icon--{{ $tone ?? 'blue' }}"><i class="bi bi-{{ $icon }}"></i></span>
    <span class="dash-head__text">
        <span class="dash-head__title">{{ $title }}</span>
        <span class="dash-head__hint">{{ $hint }}</span>
    </span>
    @if (! empty($badge))
        <span class="badge-soft badge-{{ $badgeTone ?? 'grey' }} dash-head__badge">{{ $badge }}</span>
    @endif
    <i class="bi bi-chevron-up dash-head__chevron"></i>
</button>
