{{-- Trạng thái trống dùng chung: icon, title, text?, url?, action? --}}
<div class="sd-empty">
    <span class="sd-empty-icon"><svg class="sd-ico"><use href="#sd-i-{{ $icon }}"></use></svg></span>
    <b>{{ $title }}</b>
    @if(!empty($text))
        <p>{{ $text }}</p>
    @endif
    @if(!empty($url))
        <a href="{{ $url }}" class="sd-btn">{{ $action }}</a>
    @endif
</div>
