<header class="ed-blog-article__header">
    <nav class="ed-blog-crumb" aria-label="{{ $isEnglish ? 'Breadcrumb' : 'Đường dẫn' }}">
        <a href="/blog">{{ $isEnglish ? 'Knowledge & News' : 'Kiến thức & Tin tức' }}</a>
        <span aria-hidden="true">&gt;</span>
        <span>{{ $post->title }}</span>
    </nav>

    <h1 class="ed-blog-article__title">{{ $post->title }}</h1>

    @php
        $postBadges = $post->allBadges();
    @endphp

    @if(count($postBadges))
        <div class="d-flex flex-wrap align-items-center gap-12 mt-12">
            @foreach($postBadges as $postBadge)
                <div class="d-inline-flex align-items-center gap-4 p-4 pr-8 rounded-32 font-12" style="background-color: {{ $postBadge->background }}; color: {{ $postBadge->color }};">
                    <x-iconsax-bul-note-2 class="icons" width="20px" height="20px"/>
                    <span>{{ $postBadge->title }}</span>
                </div>
            @endforeach
        </div>
    @endif

    @if(!empty($post->subtitle))
        <p class="ed-blog-article__subtitle">{{ $post->subtitle }}</p>
    @endif

    @if(!empty($post->image))
        <img src="{{ $post->image }}" alt="{{ $post->title }}" class="ed-blog-article__cover">
    @endif

    <div class="ed-blog-article__meta">
        <a href="{{ $post->author->getProfileUrl() }}" target="_blank" class="ed-blog-article__meta-item">
            <img src="{{ $post->author->getAvatar(40) }}" alt="">
            <span><small>{{ trans('update.written_by') }}</small><strong>{{ $post->author->full_name }}</strong></span>
        </a>

        <div class="ed-blog-article__meta-item">
            <i><x-iconsax-lin-calendar-2 width="18px" height="18px" aria-hidden="true"/></i>
            <span><small>{{ trans('update.published_on') }}</small><strong>{{ dateTimeFormat($post->created_at, 'j M Y') }}</strong></span>
        </div>

        @if(!empty($post->study_time))
            <div class="ed-blog-article__meta-item">
                <i><x-iconsax-lin-clock-1 width="18px" height="18px" aria-hidden="true"/></i>
                <span><small>{{ trans('public.study_time') }}</small><strong>{{ $post->study_time }} {{ trans('update.mins') }}</strong></span>
            </div>
        @endif

        <div class="ed-blog-article__meta-item">
            <i><x-iconsax-lin-note-2 width="18px" height="18px" aria-hidden="true"/></i>
            <span>
                <small>{{ trans('public.category') }}</small>
                @if(!empty($post->category))
                    <strong><a href="{{ $post->category->getUrl() }}">{{ $post->category->title }}</a></strong>
                @else
                    <strong>{{ trans('public.no_category') }}</strong>
                @endif
            </span>
        </div>
    </div>
</header>
