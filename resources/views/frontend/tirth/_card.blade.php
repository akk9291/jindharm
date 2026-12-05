{{-- One tirth card. Needs $t (from App\Support\Tirth). --}}
<article class="tr-card">
    <a href="{{ $t['url'] }}" class="tr-card-img" tabindex="-1" aria-hidden="true">
        <img src="{{ asset($t['image']) }}" alt="" loading="lazy">
        @if($t['type_label'])<span class="tr-badge">{{ $t['type_label'] }}</span>@endif
    </a>
    <div class="tr-card-body">
        <div class="tr-loc">{{ $t['state_line'] }}</div>
        <h3><a href="{{ $t['url'] }}">{{ $t['name'] }}</a></h3>
        @if($t['tirthankara'])<div class="tr-line"><i class="fa-solid fa-om" aria-hidden="true"></i><span>{{ $t['tirthankara'] }}</span></div>@endif
        <p class="tr-desc">{{ $t['description'] }}</p>
        <div class="tr-actions">
            <a href="{{ $t['url'] }}" class="tr-btn-primary">{{ __('पूरी जानकारी') }}</a>
            <a href="{{ $t['map_url'] }}" target="_blank" rel="noopener" class="tr-btn-ghost"><i class="fa-solid fa-diamond-turn-right" aria-hidden="true"></i> {{ __('रास्ता') }}</a>
        </div>
    </div>
</article>
