<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\StudentActivityService;
use App\Services\Dashboard\StudentCalendarService;
use App\Services\Dashboard\StudentCourseContext;
use App\Services\Dashboard\StudentNoticeService;
use App\Services\Dashboard\StudentTestHistoryService;
use App\Services\Dashboard\StudentVocabularyService;
use Illuminate\Http\Request;

/**
 * Các thao tác trên Bảng điều khiển học viên + trang Báo cáo học tập, Luyện tập bổ sung.
 * Trang /panel vẫn do DashboardController@index xử lý.
 */
class StudentDashboardController extends Controller
{
    public function selectCourse(Request $request, StudentCourseContext $context)
    {
        $user = $this->student();
        $request->validate(['course' => 'required|string|max:40']);

        abort_unless($context->select($user, $request->input('course')), 403);

        return redirect('/panel');
    }

    public function calendar(Request $request, StudentCalendarService $calendar)
    {
        return response()->json($calendar->month($this->student(), $request->query('month')));
    }

    /** Biểu đồ 12 tháng cho popup Thống kê học tập */
    public function activity(Request $request, StudentActivityService $activity, StudentCourseContext $context)
    {
        $user = $this->student();
        $year = $activity->year($user, $context->current($user), (int)$request->query('year'));
        abort_if(empty($year), 404);

        return response()->json([
            'success' => true,
            'html' => view('design_1.panel.dashboard.student_v2.includes.year_chart', ['year' => $year])->render(),
        ]);
    }

    public function readNotice($id, StudentNoticeService $notices)
    {
        abort_unless($notices->markAsRead($this->student(), (int)$id), 404);

        return response()->json(['success' => true]);
    }

    /** Word List của học viên, kèm từ này đang nằm ở list nào */
    public function wordLists(Request $request, StudentVocabularyService $vocabulary, StudentCourseContext $context)
    {
        $user = $this->student();
        $word = $this->findWord($request, $user, $vocabulary, $context);

        return response()->json(['success' => true, 'lists' => $vocabulary->lists($user, $word)]);
    }

    public function syncWord(Request $request, StudentVocabularyService $vocabulary, StudentCourseContext $context)
    {
        $user = $this->student();
        $request->validate([
            'lists' => 'nullable|array|max:20',
            'lists.*' => 'integer',
        ]);
        $word = $this->findWord($request, $user, $vocabulary, $context);
        $saved = $vocabulary->sync($user, $word, $request->input('lists', []));

        return response()->json([
            'success' => true,
            'saved' => $saved,
            'message' => trans('student_dashboard.' . ($saved ? 'word_saved' : 'word_removed'), ['word' => $word['word']]),
        ]);
    }

    public function learningReport(Request $request, StudentTestHistoryService $history, StudentCourseContext $context, StudentActivityService $activity)
    {
        $user = $this->student();
        $filters = $request->only(['skill', 'type', 'days']);
        $course = $context->current($user);

        return view('design_1.panel.dashboard.student_v2.learning_report', [
            'pageTitle' => trans('student_dashboard.report_title'),
            'hidePanelTitleBar' => true,
            'filters' => $filters,
            'attempts' => $history->paginate($user, $filters),
            'course' => $course,
            'year' => $activity->year($user, $course, (int)$request->query('year')),
        ]);
    }

    public function supplementaryPractice(StudentCourseContext $context)
    {
        return view('design_1.panel.dashboard.student_v2.supplementary_practice', [
            'pageTitle' => trans('student_dashboard.review_title'),
            'hidePanelTitleBar' => true,
            'course' => $context->current($this->student()),
        ]);
    }

    private function student()
    {
        $user = auth()->user();
        abort_unless($user && ($user->isUser() || $user->isStudent()), 403);

        return $user;
    }

    private function findWord(Request $request, $user, StudentVocabularyService $vocabulary, StudentCourseContext $context): array
    {
        $request->validate([
            'source' => 'required|in:bundle,academic',
            'id' => 'required|integer',
        ]);

        $word = $vocabulary->find($user, $context->current($user), $request->input('source'), (int)$request->input('id'));
        abort_if(empty($word), 404);

        return $word;
    }
}
