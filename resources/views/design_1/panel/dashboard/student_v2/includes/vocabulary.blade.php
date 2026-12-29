@php $words = $dashboard['vocabulary']; @endphp

<div class="sd-head">
    <h2><a href="/panel/dictionary">{{ trans('student_dashboard.vocab_title') }}</a></h2>
    @if(!empty($words))
        <button type="button" class="sd-save js-sd-word-save" aria-label="{{ trans('student_dashboard.save_word') }}" title="{{ trans('student_dashboard.save_word') }}"><svg class="sd-ico"><use href="#sd-i-bookmark"></use></svg></button>
    @endif
    <p>{{ trans('student_dashboard.vocab_desc') }}</p>
</div>

@if(!empty($words))
    {{-- Nội dung từ do edtika-student-dashboard.js đổ vào và đổi từ mỗi 10 giây --}}
    <div class="sd-word" id="sdWord">
        <div class="sd-word-top">
            <div class="sd-word-art js-sd-word-art"></div>
            <div class="sd-word-text">
                <strong class="js-sd-word-word" lang="en"></strong>
                <span class="sd-word-phon"><span class="js-sd-word-phon"></span>
                    <button type="button" class="sd-audio js-sd-word-audio" aria-label="{{ trans('student_dashboard.listen') }}" title="{{ trans('student_dashboard.listen') }}"><svg class="sd-ico"><use href="#sd-i-volume"></use></svg></button>
                </span>
                <span class="sd-word-mean"><em class="js-sd-word-pos"></em><b class="js-sd-word-mean"></b></span>
            </div>
        </div>
        <div class="sd-word-field js-sd-word-colloc-wrap"><h3>{{ trans('student_dashboard.collocation') }}</h3><p lang="en"><span class="js-sd-word-colloc"></span></p></div>
        <div class="sd-word-field js-sd-word-example-wrap"><h3>{{ trans('student_dashboard.example') }}</h3><p lang="en"><span class="js-sd-word-example"></span></p></div>
    </div>
    @if(count($words) > 1)
        <div class="sd-word-dots">
            @foreach($words as $index => $word)
                <button type="button" class="js-sd-word-dot" data-index="{{ $index }}" aria-label="{{ trans('student_dashboard.word_no', ['no' => $index + 1]) }}"></button>
            @endforeach
        </div>
    @endif
@else
    @include('design_1.panel.dashboard.student_v2.includes.empty', [
        'icon' => 'book',
        'title' => trans('student_dashboard.vocab_empty'),
        'text' => trans('student_dashboard.vocab_empty_hint'),
        'url' => '/panel/dictionary',
        'action' => trans('student_dashboard.open_dictionary'),
    ])
@endif
