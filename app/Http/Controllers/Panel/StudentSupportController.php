<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\StudentCourseContext;
use App\Services\Dashboard\StudentSupportService;
use Illuminate\Http\Request;

/**
 * API cho popup Hỗ trợ và khung Chat Mentor trên dashboard học viên.
 */
class StudentSupportController extends Controller
{
    private $support;
    private $context;

    public function __construct(StudentSupportService $support, StudentCourseContext $context)
    {
        $this->support = $support;
        $this->context = $context;
    }

    public function unread()
    {
        $user = $this->student();

        return response()->json(['success' => true] + $this->support->unread($user, $this->context->current($user)));
    }

    /* ---------------- Yêu cầu hỗ trợ ---------------- */

    public function index()
    {
        $user = $this->student();

        return response()->json([
            'success' => true,
            'targets' => $this->support->targets($this->context->current($user)),
            'tickets' => $this->support->tickets($user),
        ]);
    }

    public function store(Request $request)
    {
        $user = $this->student('panel_support_create');
        $data = $request->validate([
            'target' => 'required|string|max:40',
            'title' => 'required|string|min:2|max:190',
            'message' => 'required|string|min:2|max:5000',
        ], $this->validationMessages());

        $ticket = $this->support->createTicket($user, $this->context->current($user), $data['target'], $data['title'], $data['message']);

        if (empty($ticket)) {
            return $this->fail(trans('student_dashboard.support_target_invalid'));
        }

        return response()->json([
            'success' => true,
            'message' => trans('student_dashboard.support_sent', ['code' => $this->support->formatTicket($ticket)['code']]),
            'tickets' => $this->support->tickets($user),
        ]);
    }

    public function show($id)
    {
        $user = $this->student();
        $ticket = $this->support->ticket($user, (int)$id);
        abort_if(empty($ticket), 404);

        $messages = $this->support->messages($user, $ticket);
        $this->seen($ticket, $messages);

        return response()->json([
            'success' => true,
            'ticket' => $this->support->formatTicket($ticket),
            'messages' => $messages,
            'unread' => $this->support->unread($user, $this->context->current($user)),
        ]);
    }

    public function reply(Request $request, $id)
    {
        $user = $this->student('panel_support_create');
        $data = $request->validate(['message' => 'required|string|min:1|max:5000'], $this->validationMessages());
        $ticket = $this->support->ticket($user, (int)$id);
        abort_if(empty($ticket), 404);

        $conversation = $this->support->reply($user, $ticket, $data['message']);

        return response()->json(['success' => true, 'item' => $this->support->formatMessage($user, $conversation)]);
    }

    /* ---------------- Chat Mentor ---------------- */

    public function chat(Request $request)
    {
        $user = $this->student();
        $course = $this->context->current($user);
        $thread = $this->support->chatThread($user, $course);
        $messages = empty($thread) ? [] : $this->support->messages($user, $thread, (int)$request->query('after'), $this->support->chatSince());

        if (!empty($thread)) {
            $this->seen($thread, $messages);
        }

        return response()->json([
            'success' => true,
            'messages' => $messages,
            'can_send' => !empty($thread) || !empty($this->support->mentorWebinar($course)),
        ]);
    }

    public function sendChat(Request $request)
    {
        $user = $this->student('panel_support_create');
        $data = $request->validate(['message' => 'required|string|min:1|max:5000'], $this->validationMessages());
        $course = $this->context->current($user);
        $conversation = empty($course) ? null : $this->support->sendChat($user, $course, $data['message']);

        if (empty($conversation)) {
            return $this->fail(trans('student_dashboard.chat_no_mentor'));
        }

        return response()->json(['success' => true, 'item' => $this->support->formatMessage($user, $conversation)]);
    }

    /* ---------------- Tiện ích ---------------- */

    private function student(string $ability = 'panel_support')
    {
        $user = auth()->user();
        abort_unless($user && ($user->isUser() || $user->isStudent()), 403);
        abort_unless(StudentSupportService::ready(), 503);
        $this->authorize($ability);

        return $user;
    }

    /** Chỉ đánh dấu tới tin đã thực sự gửi xuống trình duyệt */
    private function seen($support, array $messages): void
    {
        if (!empty($messages)) {
            $this->support->markSeen($support, end($messages)['id']);
        }
    }

    private function fail(string $message)
    {
        return response()->json(['success' => false, 'message' => $message], 422);
    }

    private function validationMessages(): array
    {
        return [
            'title.*' => trans('student_dashboard.support_title_required'),
            'message.max' => trans('student_dashboard.message_too_long'),
            'message.*' => trans('student_dashboard.message_required'),
        ];
    }
}
