{{-- Sự kiện giáo viên đã gửi duyệt: trạng thái, lý do từ chối, sửa / xóa khi chưa duyệt --}}
@php
    $statusStyles = [
        'pending' => 'background:#FFF4E6;color:#8A4B12;',
        'approved' => 'background:#EAF8EF;color:#15803D;',
        'rejected' => 'background:#FEF1F1;color:#A51F2A;',
    ];
@endphp

<div class="bg-white p-16 rounded-24 mt-20 mb-40">
    <h3 class="font-14 font-weight-bold text-dark">{{ trans('event_approval.my_events') }}</h3>

    @forelse($myEvents as $myEvent)
        <div class="d-flex align-items-start justify-content-between flex-wrap gap-12 py-16 {{ $loop->last ? '' : 'border-bottom-gray-100' }}">
            <div class="flex-1" style="min-width:220px;">
                <div class="font-14 font-weight-bold text-dark" style="overflow-wrap:anywhere;">{{ $myEvent->title }}</div>
                <div class="font-12 text-gray-500 mt-4">
                    {{ trans('event_approval.type_' . $myEvent->event_type) }} · {{ dateTimeFormat($myEvent->date, 'd/m/Y H:i', false) }}
                    @if(!empty($myEvent->bundle)) · {{ $myEvent->bundle->title }} @endif
                </div>
                @if($myEvent->approval_status === 'rejected' and !empty($myEvent->reject_reason))
                    <div class="font-12 mt-8" style="color:#A51F2A;white-space:pre-line;overflow-wrap:anywhere;"><b>{{ trans('event_approval.reason') }}:</b> {{ $myEvent->reject_reason }}</div>
                @endif
            </div>

            <div class="d-flex align-items-center gap-8">
                <span class="font-12 font-weight-bold px-12 py-4 rounded-8" style="{{ $statusStyles[$myEvent->approval_status] ?? '' }}">{{ trans('event_approval.status_' . $myEvent->approval_status) }}</span>

                @if($myEvent->approval_status !== 'approved')
                    @php
                        $eventData = [
                            'id' => $myEvent->id,
                            'event_type' => $myEvent->event_type,
                            'session_api' => $myEvent->session_api,
                            'language' => $myEvent->language,
                            'api_secret' => $myEvent->api_secret,
                            'title' => $myEvent->title,
                            'start_date' => dateTimeFormat($myEvent->date, 'Y-m-d H:i', false),
                            'duration' => $myEvent->duration,
                            'link' => $myEvent->session_api === 'local' ? $myEvent->link : '',
                            'description' => $myEvent->description,
                            'extra_time_to_join' => $myEvent->extra_time_to_join,
                            'active' => $myEvent->status === 'active',
                            'student_ids' => $myEvent->students->pluck('id')->map('strval')->all(),
                            'bundle_id' => $myEvent->bundle_id,
                        ];
                    @endphp
                    <button type="button" class="btn btn-sm js-lc-edit" data-event="{{ json_encode($eventData) }}">{{ trans('event_approval.edit') }}</button>
                    <form method="post" action="/panel/events/live-course/{{ $myEvent->id }}/delete" class="mb-0" onsubmit="return confirm(@js(trans('event_approval.delete_confirm')));">
                        @csrf
                        <button type="submit" class="btn btn-sm">{{ trans('event_approval.delete') }}</button>
                    </form>
                @endif
            </div>
        </div>
    @empty
        <p class="font-12 text-gray-500 mt-12 mb-0">{{ trans('event_approval.my_events_empty') }}</p>
    @endforelse
</div>
