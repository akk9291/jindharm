@extends('layouts.app')

@php
    $share = 'https://api.whatsapp.com/send?text=' . urlencode('🙏 ' . $tirth['name'] . ' — ' . $tirth['state_line'] . "\n" . $tirth['url']);
    $mapEmbed = 'https://maps.google.com/maps?q=' . urlencode($tirth['map_query'] ?? $tirth['name']) . '&z=13&output=embed';
@endphp

@section('title', $tirth['name'] . ' — ' . $tirth['state_line'])
@section('meta_description', \Illuminate\Support\Str::limit($tirth['description'], 155))
@section('og_image', asset($tirth['image']))

@push('schema')
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'PlaceOfWorship',
    'name' => $tirth['name'],
    'description' => $tirth['description'],
    'image' => asset($tirth['image']),
    'telephone' => $tirth['phone'],
    'address' => ['@type' => 'PostalAddress', 'addressLocality' => $tirth['place'], 'addressRegion' => $tirth['state'], 'addressCountry' => 'IN'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
</script>
@endpush

@include('frontend.tirth._styles')

@section('content')
    <x-breadcrumbs :items="[
        ['title' => __('तीर्थ क्षेत्र'), 'url' => route('tirth.index')],
        ['title' => $tirth['name'], 'url' => '']
    ]" />

    <div class="container pb-5">
        <section class="tr-hero">
            <div class="tr-hero-text">
                <div style="display:flex;flex-wrap:wrap;gap:8px">
                    @if($tirth['type_label'])<span class="tr-badge">{{ $tirth['type_label'] }}</span>@endif
                    <span class="tr-badge" style="background:#F5F5F4;color:#44403C">{{ $tirth['state_line'] }}</span>
                </div>
                <h1 class="tr-h1" style="margin:0">{{ $tirth['name'] }}</h1>
                @if($tirth['tirthankara'])
                    <div class="tr-line" style="font-size:17px"><i class="fa-solid fa-om" aria-hidden="true"></i><strong>{{ $tirth['tirthankara'] }}</strong></div>
                @endif
                <p class="tr-lead">{{ $tirth['description'] }}</p>
                <div class="tr-hero-actions">
                    @if($tirth['tel'])
                        <a href="tel:{{ $tirth['tel'] }}" class="tr-btn-primary"><i class="fa-solid fa-phone" aria-hidden="true"></i> {{ __('कॉल करें') }}</a>
                    @endif
                    <a href="{{ $tirth['map_url'] }}" target="_blank" rel="noopener" class="tr-btn-ghost"><i class="fa-solid fa-diamond-turn-right" aria-hidden="true"></i> {{ __('रास्ता देखें') }}</a>
                    <a href="{{ $share }}" target="_blank" rel="noopener" class="tr-btn-green"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i> {{ __('शेयर करें') }}</a>
                </div>
            </div>
            <div class="tr-hero-media">
                <img src="{{ asset($tirth['image']) }}" alt="{{ $tirth['name'] }}">
            </div>
        </section>

        <section class="tr-section" aria-labelledby="trFacts">
            <h2 id="trFacts">{{ __('क्षेत्र की जानकारी') }}</h2>
            <dl class="tr-facts">
                @if($tirth['type_label'])<div><dt>{{ __('क्षेत्र का प्रकार') }}</dt><dd>{{ $tirth['type_label'] }}</dd></div>@endif
                @if($tirth['tirthankara'])<div><dt>{{ __('मूलनायक / संबंध') }}</dt><dd>{{ $tirth['tirthankara'] }}</dd></div>@endif
                <div><dt>{{ __('स्थान') }}</dt><dd>{{ implode(', ', array_filter([$tirth['place'], $tirth['district'], $tirth['state']])) }}</dd></div>
                @if($tirth['railway'])<div><dt>{{ __('नज़दीकी रेलवे स्टेशन') }}</dt><dd>{{ $tirth['railway'] }}</dd></div>@endif
                @if($tirth['manager'])<div><dt>{{ __('प्रबंधन / कार्यालय') }}</dt><dd>{{ $tirth['manager'] }}</dd></div>@endif
                @if($tirth['tel'])<div><dt>{{ __('संपर्क नंबर') }}</dt><dd><a href="tel:{{ $tirth['tel'] }}">{{ $tirth['phone'] }}</a></dd></div>@endif
            </dl>
        </section>

        <section class="tr-section" aria-labelledby="trMap">
            <h2 id="trMap">{{ __('नक्शा') }}</h2>
            <div class="tr-map">
                <iframe src="{{ $mapEmbed }}" title="{{ __('नक्शा') }}: {{ $tirth['name'] }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
            </div>
        </section>

        <div class="tr-help tr-section">
            <span>{{ __('धर्मशाला, भोजनशाला या संपर्क की जानकारी बदली है? हमें बताएँ, हम इसे अपडेट करेंगे।') }}</span>
            <a href="{{ route('contact') }}" class="btn btn-spiritual-outline btn-sm">{{ __('जानकारी भेजें') }}</a>
        </div>

        @if($related->isNotEmpty())
            <section class="tr-section" aria-labelledby="trMore">
                <div style="display:flex;flex-wrap:wrap;gap:8px 16px;justify-content:space-between;align-items:flex-end;margin-bottom:16px">
                    <h2 id="trMore" style="margin:0">{{ __('अन्य तीर्थ क्षेत्र') }}</h2>
                    <a href="{{ route('tirth.index') }}" style="font-weight:600">{{ __('सभी तीर्थ') }} →</a>
                </div>
                <div class="tr-grid">
                    @foreach($related as $t)
                        @include('frontend.tirth._card', ['t' => $t])
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
