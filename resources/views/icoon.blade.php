{{-- Kleine lijnicoontjes voor het menu. Gebruik: @include('icoon', ['naam' => '/posts']) --}}
<svg class="icoon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
@switch($naam)
  @case('/')
    <rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>
    @break
  @case('/werk')
    <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
    @break
  @case('/ideeen')
    <path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-3.6 10.8c.6.5 1 1.2 1 2V16h5.2v-.2c0-.8.4-1.5 1-2A6 6 0 0 0 12 3z"/>
    @break
  @case('/posts')
    <rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 10v7M8 7v.01M12 17v-4a2 2 0 0 1 4 0v4M12 10v7"/>
    @break
  @case('/resultaten')
    <path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>
    @break
  @case('/meta')
    <rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5v.01"/>
    @break
  @case('/instellingen')
    <path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/>
    @break
  @default
    <circle cx="12" cy="12" r="3"/>
@endswitch
</svg>
