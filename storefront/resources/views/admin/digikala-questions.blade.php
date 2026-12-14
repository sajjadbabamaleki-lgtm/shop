@extends('layouts.admin')

@section('title', 'پرسش‌های مشتری در دیجی‌کالا')

@section('content')
<div class="vp-adm-stack">
    @include('admin.digikala-tabs')

    <section class="vp-adm-card">
        <p class="vp-adm-sub">
            پرسش‌هایی که مشتری‌ها زیر کالاهای ما در دیجی‌کالا نوشته‌اند. جوابی که این‌جا بنویسید مستقیم به دیجی‌کالا می‌رود
            و بعد از بررسی خودشان زیر کالا دیده می‌شود. پیام خصوصی مشتری به فروشنده در دیجی‌کالا راهی برای خواندن از بیرون ندارد؛ راه تماس مشتری همین پرسش‌هاست.
        </p>
    </section>

    @if ($problem)
        <section class="vp-adm-card"><p class="vp-adm-empty">دیجی‌کالا جواب نداد: {{ $problem }}</p></section>
    @endif

    @foreach ($questions as $question)
        @php($answer = data_get($question, 'answer'))
        <section class="vp-adm-card">
            <div class="vp-adm-card-head">
                <h2 class="vp-adm-card-title">{{ data_get($question, 'product.title') }}</h2>
                <span class="vp-adm-card-more">{{ data_get($question, 'user') }}، {{ data_get($question, 'date') }}</span>
            </div>
            <p class="vp-adm-said-body">{{ data_get($question, 'body') }}</p>

            @if (data_get($answer, 'body'))
                <p class="vp-adm-sub">جواب ما ({{ data_get($answer, 'status.title') }}): {{ data_get($answer, 'body') }}</p>
            @else
                <form class="vp-adm-form" method="post" action="{{ route('admin.digikala.questions.answer') }}">
                    @csrf
                    <input type="hidden" name="question_id" value="{{ data_get($question, 'id') }}">
                    <label for="q-{{ data_get($question, 'id') }}">جواب</label>
                    <textarea id="q-{{ data_get($question, 'id') }}" name="answer" rows="3" maxlength="1000" required></textarea>
                    <button type="submit" class="vp-adm-apply">فرستادن جواب</button>
                </form>
            @endif
        </section>
    @endforeach

    @if (! $problem && $questions === [])
        <section class="vp-adm-card"><p class="vp-adm-empty">پرسشی نیست.</p></section>
    @endif

    @if ($pages > 1)
        <nav class="vp-adm-range">
            @if ($page > 1)<a class="vp-adm-range-tab" href="{{ route('admin.digikala.questions', ['page' => $page - 1]) }}">صفحهٔ قبل</a>@endif
            @if ($page < $pages)<a class="vp-adm-range-tab" href="{{ route('admin.digikala.questions', ['page' => $page + 1]) }}">صفحهٔ بعد</a>@endif
        </nav>
    @endif
</div>
@endsection
