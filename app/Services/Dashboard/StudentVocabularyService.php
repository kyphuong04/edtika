<?php

namespace App\Services\Dashboard;

use App\Models\AcademicWordListWord;
use App\Models\BundleVocabularySet;
use App\Models\BundleVocabularyWord;
use App\Models\BundleWebinar;
use App\Models\Flashcard;
use App\Models\WebinarChapter;
use App\Models\WordList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Từ vựng hôm nay" và lưu/bỏ lưu từ vào Word List của học viên.
 */
class StudentVocabularyService
{
    /** Cùng quy ước với DictionaryController: "user" = My Word List mặc định, "folder" = tự tạo */
    const LIST_CATEGORIES = ['user', 'folder'];

    /**
     * Bộ từ cố định trong ngày cho từng học viên + khóa; sang ngày mới thì đổi.
     */
    public function today($user, ?array $course, int $limit): array
    {
        $seed = date('Y-m-d', time() + $this->timezoneOffset()) . '|' . $user->id . '|' . ($course['key'] ?? '');

        $ids = $this->courseWordIds($course);
        $source = 'bundle';

        if (empty($ids)) {
            // Khóa chưa có bộ từ: dùng Academic Word List đang có sẵn trong Từ điển
            $source = 'academic';
            $ids = AcademicWordListWord::query()
                ->whereHas('academicWordList', function ($query) {
                    $query->where('is_active', true);
                })
                ->pluck('id')
                ->all();
        }

        if (empty($ids)) {
            return [];
        }

        usort($ids, function ($a, $b) use ($seed) {
            return strcmp(md5($seed . $a), md5($seed . $b));
        });
        $ids = array_slice($ids, 0, $limit);

        $class = $source === 'bundle' ? BundleVocabularyWord::class : AcademicWordListWord::class;
        $words = $class::query()->whereIn('id', $ids)->get()->keyBy('id');

        $result = [];
        foreach ($ids as $id) {
            if (!empty($words[$id])) {
                $result[] = $this->format($source, $words[$id]);
            }
        }

        $savedKeys = $this->savedKeys($user, array_column($result, 'word'));
        foreach ($result as &$word) {
            $word['saved'] = in_array($this->wordKey($word['word'], $word['pos']), $savedKeys, true);
        }

        return $result;
    }

    /**
     * Tìm lại từ theo id ở server - không tin nội dung từ do trình duyệt gửi lên.
     */
    public function find($user, ?array $course, string $source, int $id): ?array
    {
        if ($source === 'bundle') {
            if (!in_array($id, $this->courseWordIds($course), true)) {
                return null;
            }
            $word = BundleVocabularyWord::query()->find($id);
        } else {
            $word = AcademicWordListWord::query()->find($id);
        }

        return empty($word) ? null : $this->format($source, $word);
    }

    /**
     * Các Word List của học viên và từ này đang nằm ở list nào.
     */
    public function lists($user, array $word): array
    {
        $this->defaultList($user);

        $flashcard = $this->flashcard($user, $word);
        $inLists = empty($flashcard) ? [] : DB::table('flashcard_word_list')
            ->where('flashcard_id', $flashcard->id)
            ->pluck('word_list_id')
            ->all();

        return $this->listQuery($user)
            ->orderByRaw("CASE WHEN category = 'user' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get()
            ->map(function (WordList $list) use ($inLists) {
                return [
                    'id' => $list->id,
                    'name' => $list->name,
                    'word_count' => (int)$list->word_count,
                    'checked' => in_array($list->id, $inLists),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Đặt từ vào đúng các list được chọn, bỏ khỏi các list còn lại (chỉ trong list cá nhân của học viên).
     *
     * @return bool từ có còn được lưu ở list nào không
     */
    public function sync($user, array $word, array $listIds): bool
    {
        $lists = $this->listQuery($user)->get();
        $listIds = $lists->pluck('id')->intersect(array_map('intval', $listIds))->values()->all();

        DB::transaction(function () use ($user, $word, $lists, $listIds) {
            $flashcard = $this->flashcard($user, $word);

            if (empty($flashcard) && !empty($listIds)) {
                $flashcard = Flashcard::query()->create([
                    'user_id' => $user->id,
                    'source' => Flashcard::SOURCE_USER,
                    'word' => $word['word'],
                    'part_of_speech' => $word['pos'] ?: null,
                    'pronunciation' => $word['phonetic'],
                    'definition' => $word['definition'] ?: ($word['meaning'] ?: $word['word']),
                    'translation' => $word['meaning'],
                    'example' => $word['example'],
                ] + $this->optionalColumns([
                    'collocation' => $word['collocation'],
                    'audio_url' => $word['audio'],
                ]));
            }

            if (empty($flashcard)) {
                return;
            }

            foreach ($lists as $list) {
                $exists = $list->flashcards()->where('user_flashcards.id', $flashcard->id)->exists();
                $wanted = in_array($list->id, $listIds);

                if ($wanted && !$exists) {
                    $order = (int)DB::table('flashcard_word_list')->where('word_list_id', $list->id)->max('order');
                    $list->flashcards()->attach($flashcard->id, ['order' => $order + 1]);
                } elseif (!$wanted && $exists) {
                    // Chỉ gỡ khỏi list; giữ flashcard để không mất tiến độ ôn tập
                    $list->flashcards()->detach($flashcard->id);
                } else {
                    continue;
                }

                $list->updateWordCount();
            }
        });

        return !empty($listIds);
    }

    /* ---------------- Nội bộ ---------------- */

    private function courseWordIds(?array $course): array
    {
        if (empty($course)) {
            return [];
        }

        $webinarIds = $course['type'] === 'bundle'
            ? BundleWebinar::query()->where('bundle_id', $course['id'])->pluck('webinar_id')->all()
            : [$course['id']];

        $setIds = WebinarChapter::query()
            ->whereIn('webinar_id', $webinarIds)
            ->whereNotNull('pre_vocabulary_set_id')
            ->pluck('pre_vocabulary_set_id')
            ->all();

        $setIds = BundleVocabularySet::query()
            ->approved()
            ->where(function ($query) use ($course, $setIds) {
                $query->whereIn('id', $setIds);
                if ($course['type'] === 'bundle') {
                    $query->orWhere('bundle_id', $course['id']);
                }
            })
            ->pluck('id')
            ->all();

        return empty($setIds) ? [] : BundleVocabularyWord::query()
            ->whereIn('vocabulary_set_id', $setIds)
            ->pluck('id')
            ->map(function ($id) {
                return (int)$id;
            })
            ->all();
    }

    private function format(string $source, $word): array
    {
        $isBundle = $source === 'bundle';
        $phonetic = trim((string)$word->pronunciation, " /\t\n");

        return [
            'source' => $source,
            'id' => (int)$word->id,
            'word' => $word->word,
            'pos' => $isBundle ? (string)$word->part_of_speech : '',
            'phonetic' => $phonetic !== '' ? '/' . $phonetic . '/' : '',
            'meaning' => (string)($isBundle ? $word->translation_vi : $word->translation),
            'definition' => (string)$word->definition,
            'collocation' => $isBundle ? (string)$word->collocation : '',
            'example' => (string)$word->example,
            'image' => $isBundle ? (string)$word->image_url : '',
            'audio' => $isBundle ? (string)$word->audio_url : '',
            'saved' => false,
        ];
    }

    private function listQuery($user)
    {
        return WordList::query()
            ->where('user_id', $user->id)
            ->whereIn('category', self::LIST_CATEGORIES);
    }

    private function defaultList($user): WordList
    {
        return WordList::query()->firstOrCreate(
            ['user_id' => $user->id, 'category' => 'user'],
            ['name' => 'My Word List', 'description' => 'My personal vocabulary collection', 'is_public' => false, 'word_count' => 0]
        );
    }

    private function flashcard($user, array $word): ?Flashcard
    {
        return Flashcard::query()
            ->where('user_id', $user->id)
            ->where('source', Flashcard::SOURCE_USER)
            ->where('word', $word['word'])
            ->where('part_of_speech', $word['pos'] ?: null)
            ->first();
    }

    /** Hai cột thêm ở migration 2026_11_05: bỏ qua nếu môi trường chưa chạy migration */
    private function optionalColumns(array $values): array
    {
        return array_filter($values, function ($column) {
            return Schema::hasColumn('user_flashcards', $column);
        }, ARRAY_FILTER_USE_KEY);
    }

    private function savedKeys($user, array $words): array
    {
        if (empty($words)) {
            return [];
        }

        return Flashcard::query()
            ->where('user_id', $user->id)
            ->where('source', Flashcard::SOURCE_USER)
            ->whereIn('word', $words)
            ->whereHas('wordLists', function ($query) {
                $query->whereIn('category', self::LIST_CATEGORIES);
            })
            ->get(['id', 'word', 'part_of_speech'])
            ->map(function ($flashcard) {
                return $this->wordKey($flashcard->word, $flashcard->part_of_speech);
            })
            ->all();
    }

    private function wordKey($word, $pos): string
    {
        return mb_strtolower($word . '|' . $pos);
    }

    private function timezoneOffset(): int
    {
        return (new \DateTime('now', new \DateTimeZone(getTimezone() ?: 'UTC')))->getOffset() - (int)date('Z');
    }
}
