@extends('layouts.app')

@section('title', __('जैन तीर्थ क्षेत्र निर्देशिका'))
@section('meta_description', __('सिद्धक्षेत्र, अतिशय क्षेत्र एवं कल्याणक क्षेत्र — राज्य अनुसार जैन तीर्थों की जानकारी, संपर्क एवं रास्ता।'))

@include('frontend.tirth._styles')

@section('content')
    <x-breadcrumbs :items="[['title' => __('तीर्थ क्षेत्र'), 'url' => '']]" />

    <div class="container pb-5">
        <div class="mb-4">
            <div class="tr-eyebrow">{{ __('तीर्थ वंदना') }}</div>
            <h1 class="tr-h1">{{ __('जैन तीर्थ क्षेत्र निर्देशिका') }}</h1>
            <p class="text-muted mb-0">{{ __('राज्य या प्रकार चुनें, या तीर्थ का नाम लिखकर खोजें।') }}</p>
        </div>

        <form method="GET" action="{{ route('tirth.index') }}" class="tr-filters" role="search">
            @if($type)<input type="hidden" name="type" value="{{ $type }}">@endif
            <div class="f" style="flex:2 1 260px">
                <label for="trQ">{{ __('तीर्थ, शहर या तीर्थंकर') }}</label>
                <input id="trQ" type="search" name="q" value="{{ $q }}" class="form-control" placeholder="{{ __('जैसे — शिखरजी, पावापुरी, नेमिनाथ') }}">
            </div>
            <div class="f">
                <label for="trState">{{ __('राज्य') }}</label>
                <select id="trState" name="state" class="form-select" onchange="this.form.submit()">
                    <option value="">{{ __('सभी राज्य') }}</option>
                    @foreach($states as $key => $label)
                        <option value="{{ $key }}" @selected($state === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-spiritual" style="min-height:48px">{{ __('खोजें') }}</button>
        </form>

        <nav class="tr-types" aria-label="{{ __('क्षेत्र का प्रकार') }}">
            <a href="{{ route('tirth.index', array_filter(['state' => $state, 'q' => $q])) }}" class="tr-pill {{ !$type ? 'on' : '' }}" @if(!$type) aria-current="true" @endif>{{ __('सभी') }}</a>
            @foreach($types as $key => $label)
                <a href="{{ route('tirth.index', array_filter(['type' => $key, 'state' => $state, 'q' => $q])) }}" class="tr-pill {{ $type === $key ? 'on' : '' }}" @if($type === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="tr-count">
            {{ __(':shown तीर्थ क्षेत्र दिख रहे हैं (कुल :total)', ['shown' => $tirths->count(), 'total' => $total]) }}
            @if($state || $type || $q !== '')
                · <a href="{{ route('tirth.index') }}">{{ __('फ़िल्टर हटाएँ') }}</a>
            @endif
        </div>

        @if($tirths->isEmpty())
            <div class="tr-empty">{{ __('इस खोज में कोई तीर्थ नहीं मिला।') }} <a href="{{ route('tirth.index') }}">{{ __('सभी तीर्थ देखें') }}</a></div>
        @else
            <div class="tr-grid">
                @foreach($tirths as $t)
                    @include('frontend.tirth._card', ['t' => $t])
                @endforeach
            </div>
        @endif
    </div>
@endsection
