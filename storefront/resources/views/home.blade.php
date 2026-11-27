@extends('layouts.storefront')

{{--
    The home page, top to bottom. The sections are the ones that survived the
    cut described in HANDOFF.md — testimonials, feature products, blog and
    instagram came off the page and are not included here.

    Only the offer banner and the footer are still wholly the template's.
--}}

@section('content')
    @include('home.stories')
    @include('home.hero')
    {{-- ترب‌پی's Black Friday codes; draws nothing outside ۱–۱۰ آذر. --}}
    @include('promo.torobpay-codes')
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
