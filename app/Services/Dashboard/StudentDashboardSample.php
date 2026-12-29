<?php

namespace App\Services\Dashboard;

/**
 * Dữ liệu mẫu để duyệt giao diện các khối chưa có chức năng: /panel?preview=1
 * Chỉ chạy khi config('student_dashboard.allow_preview') bật; trang luôn hiện nhãn "Dữ liệu mẫu".
 */
class StudentDashboardSample
{
    public static function apply(array $dashboard): array
    {
        $task = function ($code, $tone, $title, $meta, $done) {
            return [
                'type' => 'sample', 'id' => 0, 'code' => $code, 'tone' => $tone, 'title' => $title, 'kind' => '',
                'meta' => $meta, 'url' => '#', 'locked' => false, 'resume' => false, 'done' => $done,
            ];
        };

        $dashboard['isPreview'] = true;
        $dashboard['plan'] = [
            'is_fixed' => true,
            'done' => 2,
            'total' => 4,
            'date' => $dashboard['plan']['date'],
            'items' => [
                $task('WL', 'violet', 'Environment & Society', 'Wordlist · Module 01', true),
                $task('VL', 'orange', 'Developing main ideas', 'Video Learning · Module 01', false),
                $task('RD', 'blue', 'Paraphrase Recognition', 'Practice · Module 01', true),
                $task('GR', 'violet', 'Word Formation', 'Practice · Module 01', false),
            ],
        ];
        $dashboard['review'] = [
            'done' => 0,
            'total' => 3,
            'items' => [
                ['code' => 'WR', 'tone' => 'orange', 'title' => 'Task Response', 'desc' => 'Phát triển và giải thích luận điểm', 'times' => 4, 'priority' => true, 'url' => '#'],
                ['code' => 'RD', 'tone' => 'blue', 'title' => 'Paraphrase Recognition', 'desc' => 'Nhận diện cách diễn đạt tương đương', 'times' => 3, 'priority' => true, 'url' => '#'],
                ['code' => 'LS', 'tone' => 'violet', 'title' => 'Distractor Recognition', 'desc' => 'Nhận diện thông tin gây nhiễu', 'times' => 2, 'priority' => false, 'url' => '#'],
            ],
        ];
        $dashboard['stats'] = [
            'range' => '21/12 – 27/12',
            'last' => '25/12/2026',
            'days' => array_map(function ($value, $day) {
                return ['label' => $day . '/12', 'value' => $value, 'wordlist' => min(1, $value), 'video' => min(1, max(0, $value - 1)), 'practice' => max(0, $value - 2)];
            }, [3, 0, 0, 6, 2, 0, 0], range(21, 27)),
        ];
        $dashboard['radar'] = ['reading' => 6, 'writing' => 5, 'speaking' => 4, 'listening' => 8, 'vocabulary' => 9, 'grammar' => 7];
        $dashboard['ranking'] = [
            'rows' => [
                ['rank' => 1, 'name' => 'Học viên A', 'score' => '72'],
                ['rank' => 2, 'name' => 'Học viên B', 'score' => '65'],
                ['rank' => 3, 'name' => 'Học viên C', 'score' => '59'],
                ['rank' => 4, 'name' => 'Học viên D', 'score' => '53'],
            ],
            'me' => ['rank' => 5, 'name' => $dashboard['profile']['name'], 'score' => '52,53'],
        ];

        return $dashboard;
    }
}
