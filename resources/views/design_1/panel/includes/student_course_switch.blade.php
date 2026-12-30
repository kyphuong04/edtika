{{--
    Ô chuyển khóa của học viên, giao diện giống switch_courses.blade.php.
    Khác bản đó: có cả khóa học (bundle), và khóa được chọn quyết định dữ liệu trên dashboard.
--}}
@php
    $courseContext = app(\App\Services\Dashboard\StudentCourseContext::class);
    $studentCourses = $courseContext->courses($authUser);
    $currentCourse = $courseContext->current($authUser);
@endphp

{{-- Kiểu nút chung của panel, giữ như switch_courses.blade.php --}}
<style>
.btn {
    border-radius: 12px;
    background: #fff;
    color: #511D99;
    border: 1.5px solid #511D99;
    transition: background .15s, color .15s, border-color .15s;
}

.btn:hover {
    background: #511D99;
    color: #fff;
    border-color: #511D99;
}
</style>

<div class="panel-sidebar__switch-courses px-16 pb-12">
    <div class="dropdown w-100">
        <button class="btn btn-sm rounded-pill w-100 d-flex align-items-center justify-content-between"
                type="button" data-toggle="dropdown" data-display="static" aria-haspopup="true" aria-expanded="false" aria-label="{{ trans('student_dashboard.choose_course') }}">
            <span class="text-ellipsis" style="min-width:0;overflow:hidden;white-space:nowrap;">{{ $currentCourse['title'] ?? trans('student_dashboard.no_course') }}</span>
            <i class="fa fa-angle-down ml-2" aria-hidden="true"></i>
        </button>

        <div class="dropdown-menu st-courses shadow rounded-12 border-0">
            @if($studentCourses->isNotEmpty())
                <form method="post" action="/panel/student-dashboard/select-course">
                    @csrf
                    @foreach($studentCourses as $studentCourse)
                        @php $isCurrent = $studentCourse['key'] === $currentCourse['key']; @endphp
                        <button type="submit" name="course" value="{{ $studentCourse['key'] }}" class="st-course dropdown-item" @if($isCurrent) aria-current="true" @endif>
                            <span class="font-12 text-dark {{ $isCurrent ? 'font-weight-bold' : '' }}">{{ $studentCourse['title'] }}</span>
                        </button>
                    @endforeach
                </form>
                <div class="dropdown-divider"></div>
            @endif
            <a class="dropdown-item font-12 text-primary" href="{{ $studentCourses->isEmpty() ? '/classes' : '/panel/courses/purchases' }}">{{ trans('student_dashboard.' . ($studentCourses->isEmpty() ? 'explore_courses' : 'all_courses')) }}</a>
        </div>
    </div>
</div>
 