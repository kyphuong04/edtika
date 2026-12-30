{{-- Thẻ bài viết của trang Kiến thức & Tin tức. Biến: $post --}}
@php
    $cardIsEnglish = app()->getLocale() === 'en';
@endphp

<article class="ed-blog-card">
    <a href="{{ $post->getUrl() }}" class="ed-blog-card__thumb" tabindex="-1" aria-hidden="true">
        <img src="{{ $post->image }}" alt="" loading="lazy">

        @if($post->isNew())
            <span class="ed-blog-ribbon">{{ $cardIsEnglish ? 'NEW' : 'MỚI' }}</span>
        @endif
    </a>

    <h3 class="ed-blog-card__title">
        <a href="{{ $post->getUrl() }}">{{ $post->title }}</a>
    </h3>

    <div class="ed-blog-card__author">
        <img src="{{ !empty($post->author) ? $post->author->getAvatar(32) : asset('store/icons/users.png') }}" alt="">
        <span>{{ !empty($post->author) ? $post->author->full_name : ($cardIsEnglish ? 'Author' : 'Tác giả') }}</span>
    </div>

    <div class="ed-blog-card__meta">
        <span>
            <x-iconsax-lin-calendar-2 width="14px" height="14px" aria-hidden="true"/>
            {{ dateTimeFormat($post->created_at, 'j M Y') }}
        </span>

        @if(!empty($post->study_time))
            <span>
                <x-iconsax-lin-clock-1 width="14px" height="14px" aria-hidden="true"/>
                {{ $post->study_time }} {{ $cardIsEnglish ? 'min' : 'phút' }}
            </span>
        @endif
    </div>
</article>
