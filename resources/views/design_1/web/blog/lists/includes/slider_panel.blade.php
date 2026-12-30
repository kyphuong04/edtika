{{--
    Một khối bài viết ở trang /blog: tiêu đề, số bài, mô tả và slider.
    Biến: $panelTitle, $panelUrl, $panelCount, $panelSubtitle, $panelPosts, $panelIsNew
--}}
@php
    $panelIsEnglish = app()->getLocale() === 'en';
@endphp

<section class="ed-blog-panel js-blog-slider" aria-label="{{ $panelTitle }}">
    @if(!empty($panelIsNew))
        <span class="ed-blog-ribbon ed-blog-ribbon--panel" aria-hidden="true">{{ $panelIsEnglish ? 'NEW' : 'MỚI' }}</span>
    @endif

    <header class="ed-blog-panel__head">
        <h2 class="ed-blog-panel__title">
            <a href="{{ $panelUrl }}">{{ $panelTitle }}</a>
            <span class="ed-blog-panel__count">{{ $panelCount }} {{ $panelIsEnglish ? ($panelCount == 1 ? 'post' : 'posts') : 'bài viết' }}</span>
        </h2>

        @if(!empty($panelSubtitle))
            <p class="ed-blog-panel__subtitle">{{ $panelSubtitle }}</p>
        @endif
    </header>

    @if(count($panelPosts))
        <div class="ed-blog-panel__lane">
            <button type="button" class="ed-blog-arrow js-blog-slider-prev" aria-label="{{ $panelIsEnglish ? 'Previous posts' : 'Bài viết trước' }}" hidden>
                <x-iconsax-lin-arrow-left width="18px" height="18px" aria-hidden="true"/>
            </button>

            <div class="ed-blog-track js-blog-slider-track">
                @foreach($panelPosts as $panelPost)
                    @include('design_1.web.blog.components.cards.edtika_card', ['post' => $panelPost])
                @endforeach
            </div>

            <button type="button" class="ed-blog-arrow js-blog-slider-next" aria-label="{{ $panelIsEnglish ? 'Next posts' : 'Bài viết tiếp theo' }}" hidden>
                <x-iconsax-lin-arrow-right width="18px" height="18px" aria-hidden="true"/>
            </button>
        </div>

        <div class="ed-blog-dots js-blog-slider-dots" data-label="{{ $panelIsEnglish ? 'Group' : 'Nhóm bài' }}" hidden></div>
    @else
        <p class="ed-blog-empty">{{ $panelIsEnglish ? 'No new posts in the last ' . \App\Models\Blog::NEW_DAYS . ' days.' : 'Chưa có bài viết mới trong ' . \App\Models\Blog::NEW_DAYS . ' ngày qua.' }}</p>
    @endif
</section>
