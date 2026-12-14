@extends('layouts.admin')

@section('title', 'تیکت دیجی‌کالا')

@section('content')
<div class="vp-adm-stack">
    @include('admin.digikala-tabs')

    @if ($problem)
        <section class="vp-adm-card"><p class="vp-adm-empty">دیجی‌کالا جواب نداد: {{ $problem }}</p></section>
    @endif

    <section class="vp-adm-card">
        <div class="vp-adm-card-head">
            <h2 class="vp-adm-card-title">{{ data_get($meta, 'title', 'تیکت') }}</h2>
            <span class="vp-adm-card-more"><bdi dir="ltr">{{ data_get($meta, 'request_id') }}</bdi></span>
        </div>
        <ol class="vp-adm-thread">
            @foreach ($messages as $message)
                <li @class(['vp-adm-said', 'is-us' => data_get($message, 'type') === 'seller'])>
                    <p class="vp-adm-said-who">
                        {{ data_get($message, 'type') === 'seller' ? 'ما' : 'دیجی‌کالا' }}
                        <span class="vp-adm-said-when">{{ \Illuminate\Support\Str::limit((string) data_get($message, 'created_at'), 16, '') }}</span>
                    </p>
                    <p class="vp-adm-said-body">{{ trim(html_entity_decode(strip_tags((string) data_get($message, 'body')))) }}</p>
                    @foreach ((array) data_get($message, 'attachments', []) as $file)
                        <a class="vp-adm-link" href="{{ data_get($file, 'link') }}" target="_blank" rel="noopener">{{ data_get($file, 'title', 'پیوست') }}</a>
                    @endforeach
                </li>
            @endforeach
        </ol>

        @if (data_get($meta, 'is_reply_active', true))
            <form class="vp-adm-form" method="post" action="{{ route('admin.digikala.ticket.reply', $ticket) }}">
                @csrf
                <label for="reply">جواب</label>
                <textarea id="reply" name="body" rows="4" maxlength="4000" required>{{ old('body') }}</textarea>
                <button type="submit" class="vp-adm-apply">فرستادن</button>
            </form>
        @else
            <p class="vp-adm-sub">این تیکت دیگر جواب نمی‌پذیرد.</p>
        @endif
    </section>
</div>
@endsection
