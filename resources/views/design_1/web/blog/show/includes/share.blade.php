{{-- Chia sẻ bài viết (thay cho phần bình luận) --}}
@php
    $shareUrl = url($post->getUrl());
@endphp

<section class="ed-blog-share js-blog-share" data-url="{{ $shareUrl }}"
         data-copied="{{ $isEnglish ? 'Link copied.' : 'Đã sao chép liên kết bài viết.' }}"
         data-zalo="{{ $isEnglish ? 'Link copied. Paste it into a Zalo chat to share.' : 'Đã sao chép liên kết. Dán vào cuộc trò chuyện Zalo để chia sẻ.' }}"
         data-failed="{{ $isEnglish ? 'Copy this link:' : 'Sao chép liên kết này:' }}">
    <h2 class="ed-blog-share__title">{{ $isEnglish ? 'Share this post' : 'Chia sẻ bài viết' }}</h2>
    <p class="ed-blog-share__text">{{ $isEnglish ? 'Share this useful post with your friends.' : 'Chia sẻ bài viết hữu ích với bạn bè.' }}</p>

    <div class="ed-blog-share__actions">
        <a class="ed-blog-share__btn" href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($shareUrl) }}" target="_blank" rel="noopener noreferrer"><b aria-hidden="true">f</b> Facebook</a>
        <a class="ed-blog-share__btn js-blog-share-zalo" href="https://chat.zalo.me/" target="_blank" rel="noopener noreferrer"><b aria-hidden="true">Z</b> Zalo</a>
        <a class="ed-blog-share__btn" href="https://www.linkedin.com/sharing/share-offsite/?url={{ rawurlencode($shareUrl) }}" target="_blank" rel="noopener noreferrer"><b aria-hidden="true">in</b> LinkedIn</a>
        <button type="button" class="ed-blog-share__btn js-blog-share-copy">
            <x-iconsax-lin-link-2 width="16px" height="16px" aria-hidden="true"/>
            {{ $isEnglish ? 'Copy link' : 'Sao chép link' }}
        </button>
    </div>

    <p class="ed-blog-share__status js-blog-share-status" role="status"></p>
</section>
