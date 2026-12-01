@extends('layouts.storefront')

{{--
    The home page, top to bottom. The sections are the ones that survived the
    cut described in HANDOFF.md — testimonials, feature products, blog and
    instagram came off the page and are not included here.

    Only the offer banner and the footer are still wholly the template's.
--}}

@section('description', config('storefront.seo.home_description'))

@section('meta')
@foreach (\App\Support\Seo\PageFacts::site() as $block)
<script type="application/ld+json">
{!! json_encode($block, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
</script>
@endforeach
@endsection

@section('content')
    @include('home.stories')
    @include('home.hero')
    @include('home.categories')
    @include('home.dice')
    {{-- «بالای بخش حراج پله ای» — above 992. On a phone it is drawn under
         the category tiles instead; see home/shop-window. --}}
    @include('home.shop-window', ['place' => 'wide'])
    @include('home.ladder')
    @include('home.best-sellers')
    @include('home.offer-banner')
    @include('home.daily-deal')
    {{-- «نظرات باید قبل از برندها باشه» --}}
    @include('home.reviews')
    @include('home.brands')
    {{-- «مقالات آخرین بخش قبل از سوالات متداول باشه» --}}
    @include('home.articles')
    @include('home.faq')
@endsection
