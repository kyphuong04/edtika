<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Models\Flashcard;
use App\Models\WordList;
use App\Models\UserWordProgress;
use App\Models\AcademicWordList;
use App\Models\AcademicWordListWord;
use App\Models\Bundle;
use App\Models\BundleVocabularySet;
use App\Models\BundleVocabularyWord;
use App\Models\VocabularyWordReport;
use App\Models\VocabularyFolder;
use App\Models\DictionarySearchHistory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use App\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Stichoza\GoogleTranslate\GoogleTranslate;

class DictionaryController extends Controller
{
    // Using Free Dictionary API - free, no key required, has UK + US pronunciation audio
    private $freeDictBaseUrl = 'https://api.dictionaryapi.dev/api/v2/entries/en';
    private int $lastSkippedDuplicates = 0;

    /** Số folder từ vựng tối đa mỗi học viên (tính cả folder mặc định "My Word List"). */
    private const WORD_FOLDER_LIMIT = 5;

    /** word_lists.category của folder học viên: 'user' = folder mặc định, 'folder' = folder tự tạo. */
    private const WORD_FOLDER_CATEGORIES = ['user', 'folder'];

    /**
     * Trang công khai /dictionary: Dictionary Hub + WORD LIST PACK.
     * Mỗi pack = 1 folder (VocabularyFolder) gồm các bộ từ đang bán (publishedForDictionary);
     * bộ chưa xếp folder gom vào pack "Gói từ vựng khác". Khách và học viên đều xem được.
     */
    public function publicIndex()
    {
        $sets = BundleVocabularySet::query()
            ->with(['bundle:id,slug,status', 'folder'])
            ->publishedForDictionary()
            ->where('words_count', '>', 0)
            ->orderByDesc('approved_at')
            ->orderByDesc('id')
            ->get();

        // Bộ từ người dùng đã mở khóa (mua khóa học / combo) → modal chi tiết đổi nút cho đúng
        $user = Auth::user();
        $ownedSetIds = $user ? $this->getApprovedBundleVocabularySetsForUser($user)->pluck('id')->all() : [];

        return view('design_1.web.dictionary.index', [
            'wordListPacks' => $this->buildPublicWordListPacks($sets, $ownedSetIds),
        ]);
    }

    /** Gom bộ từ đang bán theo folder → dữ liệu thẻ WORD LIST PACK. */
    private function buildPublicWordListPacks($sets, array $ownedSetIds = [])
    {
        $packs = [];

        foreach ($sets as $set) {
            $folder = $set->folder;
            $key = $folder ? 'f' . $folder->id : 'other';

            if (!isset($packs[$key])) {
                $packs[$key] = [
                    'key'         => $key,
                    'name'        => $folder ? $folder->name : 'Gói từ vựng khác',
                    'description' => $folder ? (string) $folder->description : 'Các bộ từ vựng IELTS chọn lọc từ giáo viên Edtika.',
                    'level'       => ($folder && $folder->level) ? $folder->level : 'Mọi trình độ',
                    'skill'       => ($folder && $folder->skill) ? $folder->skill : 'IELTS Vocabulary',
                    'icon'        => VocabularyFolder::iconKey($folder ? $folder->icon : 'book'),
                    'label'       => 'EDTIKA · IELTS',
                    'sort'        => $folder ? [0, (int) $folder->sort_order, (int) $folder->id] : [1, 0, 0],
                    'sets'        => [],
                ];
            }

            $currency = in_array($set->currency_code, BundleVocabularySet::$currencies, true)
                ? $set->currency_code
                : BundleVocabularySet::CURRENCY_VND;
            $original = (float) $set->original_price;
            $sale = (float) $set->sale_price;

            // Bộ từ được mở khi mua khóa học chứa nó; chỉ dẫn tới khóa học đang mở bán
            $bundle = ($set->bundle && $set->bundle->slug && $set->bundle->status === Bundle::$active) ? $set->bundle : null;

            $packs[$key]['sets'][] = [
                'id'             => $set->id,
                'name'           => $set->name,
                'description'    => (string) $set->description,
                'word_count'     => (int) $set->words_count,
                'currency'       => $currency,
                'original_price' => $original,
                'sale_price'     => $sale,
                'original_label' => $this->publicPriceLabel($original, $currency),
                'sale_label'     => $this->publicPriceLabel($sale, $currency),
                'discount'       => $this->publicDiscountPercent($original, $sale),
                'owned'          => in_array($set->id, $ownedSetIds),
                'bundle_url'     => $bundle ? $bundle->getUrl() : null,
                'bundle_title'   => $bundle ? (string) $bundle->title : null,
            ];
        }

        return collect($packs)
            ->map(function ($pack) {
                $sets = collect($pack['sets']);
                $currencies = $sets->pluck('currency')->unique();

                // Giá pack = tổng giá các bộ (chỉ khi cùng 1 loại tiền)
                $pack['word_count'] = (int) $sets->sum('word_count');
                $pack['topic_count'] = $sets->count();
                $pack['price'] = null;
                if ($currencies->count() === 1) {
                    $currency = $currencies->first();
                    $original = (float) $sets->sum('original_price');
                    $sale = (float) $sets->sum('sale_price');
                    $pack['price'] = [
                        'sale_label'     => $this->publicPriceLabel($sale, $currency),
                        'original_label' => $this->publicPriceLabel($original, $currency),
                        'discount'       => $this->publicDiscountPercent($original, $sale),
                    ];
                }

                $pack['search'] = mb_strtolower(implode(' ', array_merge(
                    [$pack['name'], $pack['description'], $pack['level'], $pack['skill']],
                    $sets->pluck('name')->all(),
                    $sets->pluck('description')->all()
                )));

                return $pack;
            })
            ->sort(function ($a, $b) {
                return $a['sort'] <=> $b['sort'];
            })
            ->values();
    }

    /** 90000, VND → "90.000đ"; tiền khác → "19.99 USD". */
    private function publicPriceLabel(float $amount, string $currency): string
    {
        if ($currency === BundleVocabularySet::CURRENCY_VND) {
            return number_format($amount, 0, ',', '.') . 'đ';
        }

        $decimals = floor($amount) == $amount ? 0 : 2;

        return number_format($amount, $decimals, '.', ',') . ' ' . $currency;
    }

    private function publicDiscountPercent(float $original, float $sale): int
    {
        return ($original > 0 && $sale < $original) ? (int) round((($original - $sale) / $original) * 100) : 0;
    }

    public function publicPreviewBundleVocabularySet($id)
    {
        $set = BundleVocabularySet::query()
            ->publishedForDictionary()
            ->find($id);

        if (!$set) {
            return response()->json([
                'success' => false,
                'message' => 'Word List package not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $set->id,
                'name' => $set->name,
                'word_count' => (int) $set->words_count,
                'description' => $set->description,
                'intro_content' => $set->intro_content,
                'feature_content' => $set->feature_content,
            ],
        ]);
    }

    public function index()
    {
        $user = Auth::user();
        /** @var User $user */

        // Get Academic Word Lists (Band-based) that user has access to
        $academicWordLists = AcademicWordList::with(['words', 'accessUsers'])
            ->where('is_active', true)
            ->get()
            ->map(function($list) use ($user) {
                $hasAccess = $list->hasAccess($user->id);
                return [
                    'id' => 'academic_' . $list->id,
                    'source_id' => $list->id,
                    'source_type' => 'academic',
                    'name' => $list->name,
                    'description' => $list->description,
                    'band_level' => $list->band_level,
                    'word_count' => $list->word_count,
                    'has_access' => $hasAccess,
                    'is_locked' => !$hasAccess,
                    'folder_key' => 'system',
                ];
            });

        $approvedSets = $this->getApprovedBundleVocabularySetsForUser($user);
        try {
            $approvedSets->load(['folder.creator:id,full_name']);
        } catch (\Throwable $e) {
            // Chưa chạy migration folder → mọi bộ từ vào "Chưa phân loại"
        }

        $bundleAcademicWordLists = $approvedSets
            ->map(function (BundleVocabularySet $set) {
                $bundleTitle = !empty($set->bundle) ? ($set->bundle->title ?: $set->bundle->slug) : ('Bundle #' . $set->bundle_id);

                return [
                    'id' => 'bundle_' . $set->id,
                    'source_id' => $set->id,
                    'source_type' => 'bundle',
                    'name' => $set->name,
                    'description' => $bundleTitle . ' - ' . ($set->description ?: 'Bundle vocabulary set'),
                    'band_level' => 'Bundle',
                    'word_count' => (int) $set->words_count,
                    'has_access' => true,
                    'is_locked' => false,
                    'folder_key' => ($set->relationLoaded('folder') && $set->folder) ? 'f' . $set->folder->id : 'uncategorized',
                ];
            });

        $academicWordLists = $academicWordLists->concat($bundleAcademicWordLists)->values();

        // Tab Academic: gom bộ từ theo folder (folder teacher tạo + folder hệ thống Edtika Academic + Chưa phân loại)
        $academicFolders = $this->buildAcademicFolders($academicWordLists, $approvedSets);

        // My Word List: các folder từ vựng học viên tự tạo (folder mặc định "My Word List" + tối đa 4 folder khác)
        $myWordList = $this->getOrCreatePersonalWordList($user);
        $wordFolders = $this->userFolderQuery($user)
            ->orderByRaw("CASE WHEN category = 'user' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get()
            ->map(function (WordList $folder) {
                return $this->formatWordFolder($folder);
            })
            ->values();

        // Get user stats
        $userStats = [
            'streak' => $this->getUserStreak($user->id),
            'ranking' => 0, // TODO: Implement ranking logic
            'band_estimate' => $user->band_estimate ?? 5.0,
        ];

        $canManageBundleVocabulary = $user->canManageBundleVocabulary();
        $bundleVocabularyPendingCount = 0;

        if ($user->canApproveBundleVocabulary()) {
            $bundleVocabularyPendingCount = BundleVocabularySet::query()
                ->where('status', BundleVocabularySet::STATUS_PENDING)
                ->count();
        }

        $data = [
            'pageTitle' => trans('panel.dictionary_and_flashcard'),
            'hasApiKey' => true, // Free Dictionary API – no key required
            'academicWordLists' => $academicWordLists,
            'academicFolders' => $academicFolders,
            'myWordList' => $myWordList,
            'wordFolders' => $wordFolders,
            'wordFolderLimit' => self::WORD_FOLDER_LIMIT,
            'userStats' => $userStats,
            'authUser' => $user,
            'canManageBundleVocabulary' => $canManageBundleVocabulary,
            'bundleVocabularyPendingCount' => $bundleVocabularyPendingCount,
        ];

        return view('design_1.panel.dictionary.index_new', $data);
    }

    /**
     * Thẻ folder ở tab Academic Word List. Chỉ giữ folder có ít nhất 1 bộ từ học viên
     * được học; Số từ / Số topic tính trên các bộ đó.
     *
     * @param \Illuminate\Support\Collection $lists danh sách bộ từ (đã có folder_key)
     * @param \Illuminate\Support\Collection $approvedSets BundleVocabularySet đã load folder.creator
     */
    private function buildAcademicFolders($lists, $approvedSets): array
    {
        $meta = [];

        foreach ($approvedSets as $set) {
            $folder = $set->relationLoaded('folder') ? $set->folder : null;
            if (!$folder || isset($meta['f' . $folder->id])) {
                continue;
            }

            $teacherName = optional($folder->creator)->full_name;

            $meta['f' . $folder->id] = [
                'key' => 'f' . $folder->id,
                'name' => $folder->name,
                'description' => $folder->description,
                'level' => $folder->level ?: 'Mọi trình độ',
                'skill' => $folder->skill ?: 'IELTS Vocabulary',
                'icon' => VocabularyFolder::iconKey($folder->icon),
                'label' => $teacherName ? mb_strtoupper($teacherName) : 'EDTIKA',
                'sort' => [0, (int) $folder->sort_order, (int) $folder->id],
            ];
        }

        $meta['system'] = [
            'key' => 'system',
            'name' => 'Edtika Academic',
            'description' => 'Bộ từ vựng học thuật theo band điểm IELTS do Edtika biên soạn.',
            'level' => 'Theo band',
            'skill' => 'IELTS Academic',
            'icon' => 'book',
            'label' => 'EDTIKA · IELTS',
            'sort' => [1, 0, 0],
        ];

        $meta['uncategorized'] = [
            'key' => 'uncategorized',
            'name' => 'Chưa phân loại',
            'description' => 'Các bộ từ giáo viên chưa xếp vào folder.',
            'level' => 'Mọi trình độ',
            'skill' => 'IELTS Vocabulary',
            'icon' => 'folder',
            'label' => 'EDTIKA',
            'sort' => [2, 0, 0],
        ];

        $folders = [];

        foreach ($lists->groupBy('folder_key') as $key => $items) {
            if (!isset($meta[$key])) {
                continue;
            }

            $accessible = $items->where('has_access', true);
            if ($accessible->isEmpty()) {
                continue;
            }

            $folders[] = array_merge($meta[$key], [
                'word_count' => (int) $accessible->sum('word_count'),
                'topic_count' => $accessible->count(),
                'set_names' => $items->pluck('name')->implode(' '),
            ]);
        }

        usort($folders, function ($a, $b) {
            return $a['sort'] <=> $b['sort'];
        });

        return $folders;
    }

    private function getUserStreak($userId)
    {
        // Calculate consecutive days of practice
        $recentPractices = UserWordProgress::where('user_id', $userId)
            ->whereNotNull('last_practiced_at')
            ->orderBy('last_practiced_at', 'desc')
            ->get()
            ->groupBy(function($item) {
                return $item->last_practiced_at->format('Y-m-d');
            });

        $streak = 0;
        $currentDate = now()->startOfDay();
        
        foreach ($recentPractices as $date => $practices) {
            $practiceDate = \Carbon\Carbon::parse($date);
            $daysDiff = $currentDate->diffInDays($practiceDate, false);
            
            if ($daysDiff == $streak) {
                $streak++;
            } else {
                break;
            }
        }

        return $streak;
    }

    /**
     * Get available dictionaries
     * (Cambridge removed – returns a static list)
     */
    public function getDictionaries()
    {
        return response()->json([
            'success' => true,
            'data' => [
                ['code' => 'english', 'name' => 'English (Free Dictionary API)']
            ]
        ]);
    }

    /**
     * Search for words
     */
    public function search(Request $request)
    {
        $dictionaryCode = $request->get('dictionary', 'english-vietnamese');
        $query = $request->get('q', '');
        $page = $request->get('page', 1);
        $pageSize = $request->get('pageSize', 10);

        if (empty($query)) {
            return response()->json([
                'success' => false,
                'message' => 'Query is required'
            ], 400);
        }

        // Delegate to searchFirst which uses Free Dictionary API
        return $this->searchFirst(new Request(['query' => $query]));
    }

    /**
     * Get best matching entry using Free Dictionary API
     * Free, unlimited, supports UK + US pronunciation audio
     * Source: https://api.dictionaryapi.dev
     */
    public function searchFirst(Request $request)
    {
        // Accept both 'query', 'word', and 'q' parameters
        $query = mb_strtolower(trim((string) $request->input('query', $request->input('word', $request->get('q', '')))));

        if ($query === '') {
            return response()->json([
                'success' => false,
                'message' => 'Query is required'
            ], 400);
        }

        $user = Auth::user();

        // 1. Bộ từ nội bộ học viên có quyền (bundle đã mua + Academic Word List được mở):
        //    có nghĩa tiếng Việt, collocation, ví dụ do giáo viên soạn → ưu tiên hiển thị.
        $internalEntries = [];
        try {
            $internalEntries = $user ? $this->lookupInternalVocabulary($user, $query) : [];
        } catch (\Throwable $e) {
            Log::warning('Internal vocabulary lookup failed', ['query' => $query, 'message' => $e->getMessage()]);
        }

        // 2. Free Dictionary API: phiên âm, audio, các nghĩa tiếng Anh.
        $transformedData = null;
        $apiError = null;

        try {
            $url = $this->freeDictBaseUrl . '/' . urlencode($query);

            $response = Http::timeout(10)->get($url);

            Log::info('Free Dictionary API Request', [
                'url'   => $url,
                'query' => $query,
                'status' => $response->status(),
            ]);

            if ($response->successful()) {
                $apiData = $response->json();

                if (!empty($apiData) && is_array($apiData) && isset($apiData[0])) {
                    // Merge all entries for the same word (different parts of speech come as separate items)
                    $transformedData = $this->transformDictionaryData($apiData[0], $apiData);
                }
            } elseif ($response->status() !== 404) {
                $apiError = 'Dictionary API request failed (HTTP ' . $response->status() . ')';
            }
        } catch (\Exception $e) {
            Log::error('Dictionary API error', [
                'query'   => $query,
                'message' => $e->getMessage(),
            ]);
            $apiError = 'Error: ' . $e->getMessage();
        }

        if (!$transformedData && empty($internalEntries)) {
            if ($apiError) {
                return response()->json([
                    'success' => false,
                    'message' => $apiError,
                ], 500);
            }

            return response()->json([
                'success' => false,
                'message' => 'No definition found for "' . $query . '"',
                'data'    => null
            ]);
        }

        $data = $transformedData ?: $this->buildDictionaryDataFromEntries($query, $internalEntries);
        $data['entries'] = $this->buildDictionaryEntries($data, $internalEntries);
        $data['source'] = empty($internalEntries) ? 'api' : ($transformedData ? 'mixed' : 'internal');

        // Lịch sử tra từ: chỉ ghi khi học viên tra ở ô tìm kiếm (history=1), không ghi khi mở chi tiết từ.
        if ($user && $request->boolean('history')) {
            try {
                DictionarySearchHistory::record((int) $user->id, $data['headword'] ?: $query);
            } catch (\Throwable $e) {
                // Chưa chạy migration → bỏ qua lịch sử.
            }
        }

        return response()->json([
            'success' => true,
            'data'    => $data
        ]);
    }

    /* =================================================================
     * Dictionary Hub: thẻ kết quả theo từ loại
     * ================================================================= */

    /** Gom tên từ loại về 1 khoá chung (n / noun / danh từ → noun ...). */
    private function canonicalPartOfSpeech($pos): string
    {
        $key = mb_strtolower(trim((string) $pos));
        $key = trim($key, " .()");

        $map = [
            'n' => 'noun', 'noun' => 'noun', 'danh từ' => 'noun',
            'v' => 'verb', 'verb' => 'verb', 'động từ' => 'verb',
            'adj' => 'adjective', 'adjective' => 'adjective', 'tính từ' => 'adjective',
            'adv' => 'adverb', 'adverb' => 'adverb', 'trạng từ' => 'adverb',
            'prep' => 'preposition', 'preposition' => 'preposition', 'giới từ' => 'preposition',
            'conj' => 'conjunction', 'conjunction' => 'conjunction', 'liên từ' => 'conjunction',
            'pron' => 'pronoun', 'pronoun' => 'pronoun', 'đại từ' => 'pronoun',
            'interj' => 'interjection', 'interjection' => 'interjection', 'thán từ' => 'interjection',
            'phrasal verb' => 'phrasal verb', 'cụm động từ' => 'phrasal verb',
        ];

        return $map[$key] ?? $key;
    }

    /** Tách chuỗi nhiều dòng / ngăn bằng "|" thành danh sách. */
    private function splitVocabularyLines($text, string $pattern = '/\r?\n|\|/'): array
    {
        $text = trim((string) $text);
        if ($text === '') {
            return [];
        }

        return collect(preg_split($pattern, $text))
            ->map(function ($line) { return trim(preg_replace('/^\s*(?:[-•*]|\d+[.)])\s+/u', '', (string) $line)); })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Tra từ trong các bộ từ nội bộ mà học viên được học:
     * bộ từ khoá học (đã duyệt + đã mua) và Academic Word List đang mở.
     */
    /**
     * Gợi ý từ khi gõ ở Dictionary Hub (GET /panel/dictionary/suggest?q=hi).
     * Thứ tự ưu tiên: Word List của học viên → bộ từ khóa học được mở → Academic Word List
     * (có nghĩa tiếng Việt), thiếu thì bổ sung từ Datamuse (chỉ có từ, cache 7 ngày).
     */
    public function suggestWords(Request $request)
    {
        $limit = 8;
        $query = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $request->get('q', ''))));

        // Chỉ gợi ý cho chữ cái tiếng Anh (cho phép khoảng trắng, gạch nối, nháy đơn)
        if ($query === '' || mb_strlen($query) > 40 || !preg_match("/^[a-z][a-z '\-]*$/", $query)) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $user = Auth::user();   // khách (trang /dictionary) → chỉ có gợi ý từ Datamuse
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $query) . '%';
        $items = [];

        $add = function ($word, $meaning, string $source) use (&$items) {
            $word = trim(preg_replace('/\s+/u', ' ', (string) $word));
            $key = mb_strtolower($word);
            if ($word === '' || isset($items[$key])) {
                return;
            }
            $items[$key] = [
                'word'    => $word,
                'meaning' => $this->practiceMeaning($meaning) ?: null,
                'source'  => $source,
            ];
        };

        $shortestFirst = function ($rows) {
            return $rows->sortBy(function ($row) {
                return sprintf('%04d%s', mb_strlen($row->word), mb_strtolower($row->word));
            });
        };

        // Khách chưa đăng nhập không có dữ liệu nội bộ → bỏ qua, chỉ dùng Datamuse
        if ($user) {
            try {
                // 1. Từ học viên đã lưu
                $shortestFirst(Flashcard::query()
                    ->where('user_id', $user->id)
                    ->whereRaw('LOWER(word) LIKE ?', [$like])
                    ->limit(30)
                    ->get(['word', 'translation']))
                    ->each(function ($f) use ($add) {
                        $add($f->word, $f->translation, 'my');
                    });

                // 2. Bộ từ khóa học học viên được mở (gồm cả bộ tặng kèm combo)
                $setIds = $this->getApprovedBundleVocabularySetsForUser($user)->pluck('id')->all();
                if (!empty($setIds)) {
                    $shortestFirst(BundleVocabularyWord::query()
                        ->whereIn('vocabulary_set_id', $setIds)
                        ->whereRaw('LOWER(word) LIKE ?', [$like])
                        ->limit(30)
                        ->get(['word', 'translation_vi']))
                        ->each(function ($w) use ($add) {
                            $add($w->word, $w->translation_vi, 'course');
                        });
                }

                // 3. Academic Word List học viên được mở
                $shortestFirst(AcademicWordListWord::query()
                    ->with('academicWordList')
                    ->whereRaw('LOWER(word) LIKE ?', [$like])
                    ->limit(30)
                    ->get()
                    ->filter(function ($w) use ($user) {
                        $list = $w->academicWordList;
                        return $list && $list->is_active && $list->hasAccess($user->id);
                    }))
                    ->each(function ($w) use ($add) {
                        $add($w->word, $w->translation, 'academic');
                    });
            } catch (\Throwable $e) {
                Log::warning('Word suggest (internal) failed', ['query' => $query, 'message' => $e->getMessage()]);
            }
        }

        // Từ có trong dữ liệu nội bộ: khớp nguyên từ lên đầu, rồi từ ngắn trước
        $internal = collect($items)->sortBy(function ($item) use ($query) {
            $key = mb_strtolower($item['word']);
            return ($key === $query ? '0' : '1') . sprintf('%04d', mb_strlen($key)) . $key;
        })->take($limit)->values();

        // 4. Datamuse bổ sung cho đủ (từ 2 ký tự trở lên)
        if ($internal->count() < $limit && mb_strlen($query) >= 2) {
            $taken = $internal->pluck('word')->map(function ($w) {
                return mb_strtolower($w);
            })->all();

            foreach ($this->externalWordSuggestions($query) as $word) {
                if ($internal->count() >= $limit) {
                    break;
                }
                if (!in_array($word, $taken, true)) {
                    $taken[] = $word;
                    $internal->push(['word' => $word, 'meaning' => null, 'source' => 'dictionary']);
                }
            }
        }

        return response()->json(['success' => true, 'data' => $internal->values()]);
    }

    /** Gợi ý từ Datamuse (miễn phí, không cần key). Chỉ cache khi gọi thành công. */
    private function externalWordSuggestions(string $query): array
    {
        $cacheKey = 'dictionary_suggest:' . md5($query);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = Http::timeout(3)->get('https://api.datamuse.com/sug', ['s' => $query, 'max' => 12]);
            if (!$response->ok()) {
                return [];
            }

            $words = collect($response->json() ?: [])
                ->pluck('word')
                ->map(function ($w) {
                    return mb_strtolower(trim((string) $w));
                })
                ->filter(function ($w) {
                    return $w !== '' && preg_match("/^[a-z][a-z '\-]*$/", $w);
                })
                ->unique()
                ->values()
                ->all();

            Cache::put($cacheKey, $words, now()->addDays(7));

            return $words;
        } catch (\Throwable $e) {
            Log::info('Datamuse suggest unavailable', ['query' => $query, 'message' => $e->getMessage()]);
            return [];
        }
    }

    private function lookupInternalVocabulary($user, string $query): array
    {
        $groups = [];

        $push = function (array $row) use (&$groups) {
            $key = $this->canonicalPartOfSpeech($row['part_of_speech']);

            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'part_of_speech' => $row['part_of_speech'] ?: null,
                    'pos_key'        => $key,
                    'translation'    => null,
                    'definition'     => null,
                    'collocation'    => null,
                    'examples'       => [],
                    'pronunciation'  => null,
                    'audio_url'      => null,
                    'level'          => null,
                    'source'         => $row['source'],
                ];
            }

            foreach (['translation', 'definition', 'collocation', 'pronunciation', 'audio_url', 'level'] as $field) {
                if (empty($groups[$key][$field]) && !empty($row[$field])) {
                    $groups[$key][$field] = $row[$field];
                }
            }

            $groups[$key]['examples'] = array_values(array_unique(array_merge(
                $groups[$key]['examples'],
                $this->splitVocabularyLines($row['example'])
            )));
        };

        $setIds = $this->getApprovedBundleVocabularySetsForUser($user)->pluck('id')->all();

        if (!empty($setIds)) {
            BundleVocabularyWord::query()
                ->whereIn('vocabulary_set_id', $setIds)
                ->whereRaw('LOWER(word) = ?', [$query])
                ->orderBy('vocabulary_set_id')
                ->orderBy('sort_order')
                ->limit(20)
                ->get()
                ->each(function ($w) use ($push) {
                    $push([
                        'source'         => 'bundle',
                        'part_of_speech' => $w->part_of_speech,
                        'translation'    => $w->translation_vi,
                        'definition'     => $w->definition,
                        'collocation'    => $w->collocation,
                        'example'        => $w->example,
                        'pronunciation'  => $w->pronunciation,
                        'audio_url'      => $this->sanitizeExternalUrl($w->audio_url),
                        'level'          => $w->cefr_level ?? null,
                    ]);
                });
        }

        AcademicWordListWord::query()
            ->with('academicWordList')
            ->whereRaw('LOWER(word) = ?', [$query])
            ->limit(20)
            ->get()
            ->filter(function ($w) use ($user) {
                $list = $w->academicWordList;
                return $list && $list->is_active && $list->hasAccess($user->id);
            })
            ->each(function ($w) use ($push) {
                $push([
                    'source'         => 'academic',
                    'part_of_speech' => $w->part_of_speech ?? null,
                    'translation'    => $w->translation,
                    'definition'     => $w->definition,
                    'collocation'    => $w->collocation ?? null,
                    'example'        => $w->example,
                    'pronunciation'  => $w->pronunciation,
                    'audio_url'      => null,
                    'level'          => $w->cefr_level ?? null,
                ]);
            });

        // Bỏ nghĩa tiếng Việt trùng định nghĩa (bộ từ không có cột riêng)
        foreach ($groups as &$group) {
            if ($group['translation'] && $group['definition']
                && mb_strtolower($group['translation']) === mb_strtolower($group['definition'])) {
                $group['definition'] = null;
            }
            $group['examples'] = array_slice($group['examples'], 0, 5);
        }
        unset($group);

        return array_values($groups);
    }

    /** API không có từ này nhưng bộ từ nội bộ có → dựng dữ liệu cùng cấu trúc với API. */
    private function buildDictionaryDataFromEntries(string $query, array $entries): array
    {
        $pron = collect($entries)->pluck('pronunciation')->filter()->first();
        $audio = collect($entries)->pluck('audio_url')->filter()->first();

        $data = [
            'headword'       => $query,
            'pronunciations' => ($pron || $audio) ? [['label' => '', 'ipa' => $pron ?: '', 'audio' => $audio ?: '']] : [],
            'meanings'       => [],
            'synonyms'       => [],
            'antonyms'       => [],
        ];

        foreach ($entries as $entry) {
            $data['meanings'][] = [
                'partOfSpeech' => $entry['part_of_speech'] ?: '',
                'definitions'  => [[
                    'definition' => $entry['definition'] ?: ($entry['translation'] ?: ''),
                    'example'    => $entry['examples'][0] ?? '',
                    'synonyms'   => [],
                    'antonyms'   => [],
                ]],
                'synonyms' => [],
                'antonyms' => [],
            ];
        }

        $data['htmlContent'] = $this->generateHtmlContent($data);

        return $data;
    }

    /**
     * Danh sách thẻ hiển thị ở Dictionary Hub, mỗi từ loại 1 thẻ.
     * Từ loại có trong bộ từ nội bộ dùng dữ liệu nội bộ; từ loại chỉ API có thì
     * lấy định nghĩa + ví dụ từ API và dịch nghĩa sang tiếng Việt.
     */
    private function buildDictionaryEntries(array $data, array $internalEntries): array
    {
        $word = (string) ($data['headword'] ?? '');
        $firstPron = $data['pronunciations'][0] ?? [];
        $defaultIpa = trim((string) ($firstPron['ipa'] ?? ''));
        $defaultAudio = (string) collect($data['pronunciations'] ?? [])->pluck('audio')->filter()->first();

        $entries = [];
        $usedKeys = [];

        foreach ($internalEntries as $entry) {
            $usedKeys[$entry['pos_key']] = true;

            $entries[] = [
                'part_of_speech' => $entry['part_of_speech'],
                'translation'    => $entry['translation'],
                'definition'     => $entry['definition'],
                'collocation'    => $entry['collocation'],
                'examples'       => $entry['examples'],
                'pronunciation'  => $entry['pronunciation'] ?: $defaultIpa,
                'audio_url'      => $entry['audio_url'] ?: $defaultAudio,
                'level'          => $entry['level'],
                'source'         => $entry['source'],
            ];
        }

        $apiGroups = [];
        foreach ($data['meanings'] ?? [] as $meaning) {
            $key = $this->canonicalPartOfSpeech($meaning['partOfSpeech'] ?? '');
            if (isset($usedKeys[$key])) {
                continue;
            }

            if (!isset($apiGroups[$key])) {
                $apiGroups[$key] = [
                    'part_of_speech' => $meaning['partOfSpeech'] ?? null,
                    'definitions'    => [],
                    'examples'       => [],
                    'synonyms'       => [],
                ];
            }

            foreach ($meaning['definitions'] ?? [] as $def) {
                if (!empty($def['definition'])) {
                    $apiGroups[$key]['definitions'][] = $def['definition'];
                }
                if (!empty($def['example'])) {
                    $apiGroups[$key]['examples'][] = $def['example'];
                }
            }

            $apiGroups[$key]['synonyms'] = array_merge($apiGroups[$key]['synonyms'], $meaning['synonyms'] ?? []);
        }

        if (!empty($apiGroups)) {
            $translation = $this->translateHeadwordToVietnamese($word);

            foreach ($apiGroups as $group) {
                $definitions = array_values(array_unique($group['definitions']));

                $entries[] = [
                    'part_of_speech' => $group['part_of_speech'],
                    'translation'    => $translation,
                    'definition'     => $definitions[0] ?? null,
                    'definitions'    => array_slice($definitions, 0, 3),
                    'collocation'    => null,
                    'examples'       => array_slice(array_values(array_unique($group['examples'])), 0, 3),
                    'synonyms'       => array_slice(array_values(array_unique($group['synonyms'])), 0, 6),
                    'pronunciation'  => $defaultIpa,
                    'audio_url'      => $defaultAudio,
                    'level'          => null,
                    'source'         => 'api',
                ];
            }
        }

        return $entries;
    }

    /** Nghĩa tiếng Việt ngắn cho từ tra từ API (Google Translate), cache 30 ngày. */
    private function translateHeadwordToVietnamese(string $word): ?string
    {
        $word = trim($word);
        if ($word === '') {
            return null;
        }

        try {
            return Cache::remember('dict_hub_vi:' . md5(mb_strtolower($word)), now()->addDays(30), function () use ($word) {
                if (!class_exists(GoogleTranslate::class)) {
                    return '';
                }

                $translator = new GoogleTranslate('vi', 'en', ['timeout' => 5, 'connect_timeout' => 3]);
                $result = trim((string) $translator->translate($word));

                return mb_strtolower($result) === mb_strtolower($word) ? '' : $result;
            }) ?: null;
        } catch (\Throwable $e) {
            Log::warning('Dictionary hub translation failed', ['word' => $word, 'message' => $e->getMessage()]);
            return null;
        }
    }

    /** 10 từ tra gần nhất của học viên. */
    public function searchHistory()
    {
        $items = [];

        try {
            $items = DictionarySearchHistory::where('user_id', Auth::id())
                ->orderByDesc('searched_at')
                ->orderByDesc('id')
                ->limit(DictionarySearchHistory::SHOW_LIMIT)
                ->get(['id', 'query', 'searched_at'])
                ->map(function ($h) {
                    return ['id' => $h->id, 'query' => $h->query, 'searched_at' => (int) $h->searched_at];
                })
                ->values();
        } catch (\Throwable $e) {
            // Chưa chạy migration → trả rỗng.
        }

        return response()->json(['success' => true, 'data' => $items]);
    }

    /** Xoá 1 mục (id) hoặc toàn bộ lịch sử (all=1). */
    public function deleteSearchHistory(Request $request)
    {
        $request->validate([
            'id'  => 'nullable|integer',
            'all' => 'nullable|boolean',
        ]);

        $query = DictionarySearchHistory::where('user_id', Auth::id());

        if ($request->boolean('all')) {
            $query->delete();
        } elseif ($request->filled('id')) {
            $query->where('id', (int) $request->id)->delete();
        } else {
            return response()->json(['success' => false, 'message' => 'Missing history item'], 422);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Transform Cambridge Dictionary API data to our format
     */
    private function transformCambridgeData($data)
    {
        // Extract the first entry if available
        $entry = $data['entryContent'] ?? $data;
        
        $transformed = [
            'word' => $entry['headword'] ?? ($data['headword'] ?? ''),
            'phonetics' => [],
            'meanings' => []
        ];

        // Transform pronunciations from Cambridge API
        if (isset($entry['pronunciations'])) {
            foreach ($entry['pronunciations'] as $pron) {
                $phoneticEntry = [
                    'text' => $pron['ipa'] ?? '',
                    'audio' => ''
                ];
                
                // Check for audio files
                if (isset($pron['audio']) && is_array($pron['audio'])) {
                    foreach ($pron['audio'] as $audioItem) {
                        if (isset($audioItem['url'])) {
                            $phoneticEntry['audio'] = $audioItem['url'];
                            break;
                        }
                    }
                } elseif (isset($pron['audioUrl'])) {
                    $phoneticEntry['audio'] = $pron['audioUrl'];
                }
                
                // Add region label if available
                if (isset($pron['region'])) {
                    $phoneticEntry['text'] = '/' . $phoneticEntry['text'] . '/ ' . $pron['region'];
                }
                
                $transformed['phonetics'][] = $phoneticEntry;
            }
        }

        // Transform senses (definitions) from Cambridge API
        if (isset($entry['senses'])) {
            $meaningsByPos = [];
            
            foreach ($entry['senses'] as $sense) {
                $pos = $sense['partOfSpeech'] ?? $sense['pos'] ?? 'other';
                
                if (!isset($meaningsByPos[$pos])) {
                    $meaningsByPos[$pos] = [
                        'partOfSpeech' => $pos,
                        'definitions' => []
                    ];
                }
                
                $definition = [
                    'definition' => $sense['definition'] ?? ($sense['guideWord'] ?? ''),
                ];
                
                // Add examples
                if (isset($sense['examples']) && is_array($sense['examples'])) {
                    $definition['example'] = $sense['examples'][0]['text'] ?? '';
                } elseif (isset($sense['example'])) {
                    $definition['example'] = $sense['example'];
                }
                
                $meaningsByPos[$pos]['definitions'][] = $definition;
            }
            
            $transformed['meanings'] = array_values($meaningsByPos);
        }

        return $transformed;
    }

    /**
     * Transform Free Dictionary API data to our format.
     * $data = first entry, $allEntries = full array for merging pronunciations across entries.
     */
    private function transformDictionaryData($data, array $allEntries = [])
    {
        $transformed = [
            'headword'      => $data['word'] ?? '',
            'pronunciations' => [],
            'meanings'      => [],
            'synonyms'      => [],
            'antonyms'      => [],
        ];

        // Collect phonetics from ALL returned entries to maximise UK + US coverage
        $phoneticsPool = [];
        foreach ($allEntries as $entry) {
            if (!empty($entry['phonetics']) && is_array($entry['phonetics'])) {
                foreach ($entry['phonetics'] as $ph) {
                    $phoneticsPool[] = $ph;
                }
            }
        }
        // If no allEntries supplied, fall back to first entry
        if (empty($phoneticsPool) && isset($data['phonetics'])) {
            $phoneticsPool = $data['phonetics'];
        }

        // Build UK / US pronunciation objects
        $ukPron  = null;
        $usPron  = null;
        $genPron = null;

        foreach ($phoneticsPool as $phonetic) {
            $audioUrl = $phonetic['audio'] ?? '';
            $ipaText  = $phonetic['text']  ?? '';

            if (empty($audioUrl) && empty($ipaText)) {
                continue;
            }

            // Fix protocol-relative URLs returned by dictionaryapi.dev  (e.g. //api.dictionaryapi.dev/...)
            if (!empty($audioUrl) && str_starts_with($audioUrl, '//')) {
                $audioUrl = 'https:' . $audioUrl;
            }

            $lowerAudio = strtolower($audioUrl);

            if (strpos($lowerAudio, '-uk') !== false || strpos($lowerAudio, '-gb') !== false) {
                if (!$ukPron || (empty($ukPron['audio']) && !empty($audioUrl))) {
                    $ukPron = ['label' => 'UK', 'ipa' => $ipaText, 'audio' => $audioUrl];
                }
            } elseif (strpos($lowerAudio, '-us') !== false || strpos($lowerAudio, '-au') !== false) {
                if (!$usPron || (empty($usPron['audio']) && !empty($audioUrl))) {
                    $usPron = ['label' => 'US', 'ipa' => $ipaText, 'audio' => $audioUrl];
                }
            } else {
                // Generic (no region in URL) – keep as fallback
                if (!$genPron && !empty($ipaText)) {
                    $genPron = ['label' => '', 'ipa' => $ipaText, 'audio' => $audioUrl];
                }
            }
        }

        // Add UK first, then US; if neither found use generic
        if ($ukPron)  { $transformed['pronunciations'][] = $ukPron;  }
        if ($usPron)  { $transformed['pronunciations'][] = $usPron;  }
        if (!$ukPron && !$usPron && $genPron) {
            $transformed['pronunciations'][] = $genPron;
        }

        // Merge meanings from ALL entries
        $entriesToMerge = !empty($allEntries) ? $allEntries : [$data];
        foreach ($entriesToMerge as $entry) {
            if (!isset($entry['meanings']) || !is_array($entry['meanings'])) {
                continue;
            }
            foreach ($entry['meanings'] as $meaning) {
                $partOfSpeech = $meaning['partOfSpeech'] ?? '';

                $definitions = [];
                if (isset($meaning['definitions']) && is_array($meaning['definitions'])) {
                    foreach ($meaning['definitions'] as $def) {
                        $defSynonyms = array_slice($def['synonyms'] ?? [], 0, 5);
                        $defAntonyms = array_slice($def['antonyms'] ?? [], 0, 5);
                        $definitions[] = [
                            'definition' => $def['definition'] ?? '',
                            'example'    => $def['example']    ?? '',
                            'synonyms'   => $defSynonyms,
                            'antonyms'   => $defAntonyms,
                        ];
                    }
                }

                $meaningSynonyms = array_slice($meaning['synonyms'] ?? [], 0, 8);
                $meaningAntonyms = array_slice($meaning['antonyms'] ?? [], 0, 8);

                // Merge into top-level synonym/antonym pools
                $transformed['synonyms'] = array_unique(array_merge($transformed['synonyms'], $meaningSynonyms));
                $transformed['antonyms'] = array_unique(array_merge($transformed['antonyms'], $meaningAntonyms));

                $transformed['meanings'][] = [
                    'partOfSpeech' => $partOfSpeech,
                    'definitions'  => $definitions,
                    'synonyms'     => $meaningSynonyms,
                    'antonyms'     => $meaningAntonyms,
                ];
            }
        }

        $transformed['synonyms'] = array_values(array_slice($transformed['synonyms'], 0, 10));
        $transformed['antonyms'] = array_values(array_slice($transformed['antonyms'], 0, 10));

        // Generate HTML fallback
        $transformed['htmlContent'] = $this->generateHtmlContent($transformed);

        return $transformed;
    }

    /**
     * Generate HTML content from transformed data
     */
    private function generateHtmlContent($data)
    {
        $html = '';

        // Meanings
        if (!empty($data['meanings'])) {
            foreach ($data['meanings'] as $meaning) {
                $html .= '<div class="definition-section">';
                $html .= '<h3 class="definition-title">' . htmlspecialchars($meaning['partOfSpeech']) . '</h3>';
                
                if (!empty($meaning['definitions'])) {
                    $index = 1;
                    foreach ($meaning['definitions'] as $def) {
                        $html .= '<div class="definition-item">';
                        $html .= '<div class="definition-text"><strong>' . $index . '.</strong> ' . htmlspecialchars($def['definition']) . '</div>';
                        
                        if (!empty($def['example'])) {
                            $html .= '<div class="example-text">"' . htmlspecialchars($def['example']) . '"</div>';
                        }
                        
                        if (!empty($def['synonyms'])) {
                            $html .= '<div class="mt-2 text-sm text-gray-600"><strong>Synonyms:</strong> ' . implode(', ', array_map('htmlspecialchars', $def['synonyms'])) . '</div>';
                        }
                        
                        $html .= '</div>';
                        $index++;
                    }
                }
                
                $html .= '</div>';
            }
        }
        
        return $html;
    }

    /**
     * Get spell checking suggestions (Did you mean?)
     */
    public function didYouMean(Request $request)
    {
        $query = $request->get('q', '');
        $maxResults = $request->get('max', 5);

        if (empty($query)) {
            return response()->json([
                'success' => false,
                'message' => 'Query is required'
            ], 400);
        }

        try {
            // Generate simple suggestions based on common English words
            // You could enhance this with a proper spell checker library
            $suggestions = $this->generateSuggestions($query, $maxResults);
            
            return response()->json([
                'success' => true,
                'data' => $suggestions
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate spelling suggestions for a word
     */
    private function generateSuggestions($word, $max = 5)
    {
        // Common misspellings and corrections
        $commonCorrections = [
            'helo' => 'hello',
            'wrold' => 'world',
            'teh' => 'the',
            'recieve' => 'receive',
            'beleive' => 'believe',
            'occured' => 'occurred',
            'seperate' => 'separate',
            'definately' => 'definitely',
            'wich' => 'which',
            'thier' => 'their',
        ];

        $suggestions = [];
        
        // Check if there's a direct correction
        $lowerWord = strtolower($word);
        if (isset($commonCorrections[$lowerWord])) {
            $suggestions[] = $commonCorrections[$lowerWord];
        }

        // Add some basic variations if we don't have enough suggestions
        if (count($suggestions) < $max) {
            // Try the word with different cases
            if (strlen($word) > 1) {
                $suggestions[] = strtolower($word);
                $suggestions[] = ucfirst(strtolower($word));
            }
        }

        // Remove duplicates and limit results
        $suggestions = array_unique($suggestions);
        $suggestions = array_slice($suggestions, 0, $max);
        
        return array_values($suggestions);
    }

    /**
     * Get nearby entries
     */
    public function getNearbyEntries(Request $request)
    {
        $dictionaryCode = $request->get('dictionary', 'english-vietnamese');
        $entryId = $request->get('entryId', '');
        $max = $request->get('max', 5);

        if (empty($entryId)) {
            return response()->json([
                'success' => false,
                'message' => 'Entry ID is required'
            ], 400);
        }

        // Nearby entries not supported by Free Dictionary API
        return response()->json(['success' => true, 'data' => []]);
    }

    /**
     * Get entry by ID
     */
    public function getEntry(Request $request)
    {
        $dictionaryCode = $request->get('dictionary', 'english-vietnamese');
        $entryId = $request->get('entryId', '');
        $format = $request->get('format', 'html');

        if (empty($entryId)) {
            return response()->json([
                'success' => false,
                'message' => 'Entry ID is required'
            ], 400);
        }

        // Delegate to searchFirst which queries Free Dictionary API
        return $this->searchFirst(new Request(['query' => $entryId]));
    }

    /**
     * Get flashcards preview for dashboard
     */
    public function flashcardsPreview()
    {
        $user = Auth::user();

        $preferredWordList = $this->resolvePreferredWordListForStudent($user);

        if (($preferredWordList['source'] ?? 'my') === 'bundle') {
            $setIds = $preferredWordList['bundleSetIds'] ?? [];

            $bundleWords = BundleVocabularyWord::query()
                ->whereIn('vocabulary_set_id', $setIds)
                ->orderBy('vocabulary_set_id')
                ->orderBy('sort_order')
                ->get();

            if ($bundleWords->isNotEmpty()) {
                $flashcards = $bundleWords->map(function ($word) use ($user) {
                    $flashcard = Flashcard::query()->updateOrCreate(
                        [
                            'user_id'                   => $user->id,
                            'source'                    => 'bundle',
                            'bundle_vocabulary_word_id' => $word->id,
                        ],
                        [
                            'vocabulary_set_id' => $word->vocabulary_set_id,
                            'word'              => $word->word,
                            'part_of_speech'    => $word->part_of_speech,
                            'pronunciation'     => $word->pronunciation,
                            'definition'        => $word->definition ?: ($word->translation_vi ?: $word->word),
                            'example'           => $word->example,
                            'translation'       => $word->translation_vi,
                        ],
                        [
                            'pronunciation' => $word->pronunciation,
                            'definition' => $word->definition ?: ($word->translation_vi ?: $word->word),
                            'example' => $word->example,
                            'translation' => $word->translation_vi,
                        ]
                    );

                    return [
                        'id' => $flashcard->id,
                        'word' => $flashcard->word,
                        'part_of_speech' => $flashcard->part_of_speech,
                        'pronunciation' => $flashcard->pronunciation,
                        'definition' => $flashcard->definition,
                        'translation' => $flashcard->translation,
                        'audio_url' => $word->audio_url,
                        'collocation' => $word->collocation,
                        'example' => $flashcard->example,
                        'image_url' => $word->image_url,
                        'source' => 'bundle',
                    ];
                })->values();

                return response()->json([
                    'success' => true,
                    'source' => 'bundle',
                    'data' => $flashcards,
                ]);
            }
        }

        $myWordList = $this->getOrCreatePersonalWordList($user);
        $flashcards = $myWordList
            ->flashcards()
            ->orderBy('flashcard_word_list.order')
            ->get()
            ->map(function ($flashcard) {
                return [
                    'id' => $flashcard->id,
                    'word' => $flashcard->word,
                    'part_of_speech' => $flashcard->part_of_speech,
                    'pronunciation' => $flashcard->pronunciation,
                    'definition' => $flashcard->definition,
                    'translation' => $flashcard->translation,
                    'example' => $flashcard->example,
                    'image_url' => null,
                    'source' => 'my',
                ];
            })->values();

        return response()->json([
            'success' => true,
            'source' => 'my',
            'data' => $flashcards,
        ]);
    }

    /**
     * Flashcard Management
     */
    public function flashcards()
    {
        $user = Auth::user();
        $flashcards = Flashcard::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        $data = [
            'pageTitle' => trans('panel.my_flashcards'),
            'flashcards' => $flashcards
        ];

        return view('design_1.panel.dictionary.flashcards', $data);
    }

    /**
     * Save word to flashcard
     */
    public function saveFlashcard(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'word' => 'required|string|max:255',
            'definition' => 'required|string',
            'part_of_speech' => 'nullable|string|max:50',
        ]);

        // For same word with different part of speech, create separate flashcard
        $flashcard = Flashcard::updateOrCreate(
            [
                'user_id' => $user->id,
                'source'         => 'user',
                'word' => $request->word,
                'part_of_speech' => $request->part_of_speech
            ],
            [
                'definition' => $request->definition,
                'pronunciation' => $request->pronunciation,
                'example' => $request->example,
                'translation' => $request->translation,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => trans('panel.flashcard_saved_successfully'),
            'data' => $flashcard
        ]);
    }

    /**
     * Delete flashcard
     */
    public function deleteFlashcard($id)
    {
        $user = Auth::user();

        $flashcard = Flashcard::where('user_id', $user->id)
            ->where('id', $id)
            ->first();

        if (!$flashcard) {
            return response()->json([
                'success' => false,
                'message' => trans('panel.flashcard_not_found')
            ], 404);
        }

        $flashcard->delete();

        return response()->json([
            'success' => true,
            'message' => trans('panel.flashcard_deleted_successfully')
        ]);
    }

    /**
     * Bulk delete flashcards from My Word List
     */
    public function bulkDeleteFromMyWordList(Request $request)
    {
        $request->validate([
            'folder_id'       => 'nullable|integer',
            'flashcard_ids'   => 'required|array|min:1',
            'flashcard_ids.*' => 'exists:user_flashcards,id',
        ]);

        $user = Auth::user();
        $folder = $this->resolveUserFolder($user, $request->input('folder_id'));

        // Chỉ bỏ từ khỏi folder đang xem; từ còn ở folder khác thì giữ nguyên.
        $ids = Flashcard::where('user_id', $user->id)
            ->whereIn('id', $request->flashcard_ids)
            ->pluck('id');

        $deleted = 0;

        DB::transaction(function () use ($user, $folder, $ids, &$deleted) {
            $deleted = $folder->flashcards()->detach($ids->all());
            $folder->updateWordCount();
            $this->deleteOrphanUserFlashcards($user, $ids);
        });

        return response()->json([
            'success' => true,
            'deleted' => $deleted,
            'message' => 'Đã xoá ' . $deleted . ' từ khỏi "' . $folder->name . '".',
        ]);
    }

    /**
     * Word Lists Management
     */
    public function wordLists()
    {
        $user = Auth::user();

        // Get user's custom word lists
        $userWordLists = WordList::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get();

        // Get predefined IELTS word lists (public lists)
        $ieltsWordLists = WordList::whereNull('user_id')
            ->where('is_public', true)
            ->where('category', 'ielts')
            ->orderBy('level')
            ->get();

        $data = [
            'pageTitle' => trans('panel.word_lists'),
            'userWordLists' => $userWordLists,
            'ieltsWordLists' => $ieltsWordLists,
        ];

        return view('design_1.panel.dictionary.word-lists', $data);
    }

    /**
     * Create new word list
     */
    public function createWordList(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'level' => 'nullable|string|max:50',
        ]);

        $wordList = WordList::create([
            'user_id' => $user->id,
            'name' => $request->name,
            'description' => $request->description,
            'category' => $request->category ?? 'custom',
            'level' => $request->level,
            'is_public' => false,
            'word_count' => 0,
        ]);

        return response()->json([
            'success' => true,
            'message' => trans('panel.word_list_created_successfully'),
            'data' => $wordList
        ]);
    }

    /**
     * View word list details
     */
    public function viewWordList($id)
    {
        $user = Auth::user();

        $wordList = WordList::where(function($query) use ($user) {
            $query->where('user_id', $user->id)
                ->orWhere('is_public', true);
        })
        ->with(['flashcards' => function($query) {
            $query->orderBy('flashcard_word_list.order');
        }])
        ->findOrFail($id);

        $data = [
            'pageTitle' => $wordList->name,
            'wordList' => $wordList,
        ];

        return view('design_1.panel.dictionary.word-list-detail', $data);
    }

    /**
     * Add a word directly to the user's "My Word List" in one step.
     * Creates a flashcard entry behind the scenes – user never sees it.
     */
    public function addWordToMyList(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'folder_id'      => 'nullable|integer',
            'word'           => 'required|string|max:255',
            'definition'     => 'nullable|string',
            'translation'    => 'nullable|string',
            'part_of_speech' => 'nullable|string|max:50',
            'pronunciation'  => 'nullable|string|max:255',
            'example'        => 'nullable|string',
            'collocation'    => 'nullable|string',
            'audio_url'      => 'nullable|string|max:2000',
        ]);

        $word = trim($request->word);
        $definition = trim((string) $request->definition);
        $translation = trim((string) $request->translation);

        if ($definition === '' && $translation === '') {
            return response()->json([
                'success' => false,
                'message' => trans('panel.word_definition_not_found'),
            ], 422);
        }

        $folder = $this->resolveUserFolder($user, $request->input('folder_id'));
        $partOfSpeech = $request->part_of_speech !== null && trim($request->part_of_speech) !== ''
            ? trim($request->part_of_speech)
            : null;

        $flashcard = Flashcard::query()
            ->where('user_id', $user->id)
            ->where('source', Flashcard::SOURCE_USER)
            ->where('word', $word)
            ->where('part_of_speech', $partOfSpeech)
            ->first();

        // Đã có trong folder này → báo trùng, KHÔNG ghi đè nội dung đã lưu.
        if ($flashcard && $folder->flashcards()->where('user_flashcards.id', $flashcard->id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Từ "' . $word . '" đã có trong "' . $folder->name . '".',
            ], 400);
        }

        $fields = [
            'definition'    => $definition !== '' ? $definition : $translation,
            'translation'   => $translation !== '' ? $translation : null,
            'pronunciation' => $request->pronunciation,
            'example'       => $request->example,
        ];

        if ($this->flashcardHasColumn('collocation')) {
            $fields['collocation'] = $request->collocation;
        }
        if ($this->flashcardHasColumn('audio_url')) {
            $fields['audio_url'] = $request->audio_url;
        }

        DB::transaction(function () use ($user, $folder, $word, $partOfSpeech, $fields, &$flashcard) {
            if ($flashcard) {
                // Từ đã nằm ở folder khác: chỉ bổ sung các trường còn trống.
                foreach ($fields as $key => $value) {
                    if (($flashcard->{$key} === null || $flashcard->{$key} === '') && $value !== null && $value !== '') {
                        $flashcard->{$key} = $value;
                    }
                }
                $flashcard->save();
            } else {
                $flashcard = Flashcard::create(array_merge($fields, [
                    'user_id'        => $user->id,
                    'source'         => Flashcard::SOURCE_USER,
                    'word'           => $word,
                    'part_of_speech' => $partOfSpeech,
                ]));
            }

            $maxOrder = $folder->flashcards()->max('flashcard_word_list.order') ?? 0;
            $folder->flashcards()->attach($flashcard->id, ['order' => $maxOrder + 1]);
            $folder->updateWordCount();
        });

        return response()->json([
            'success' => true,
            'message' => 'Đã lưu "' . $word . '" vào "' . $folder->name . '".',
            'data'    => [
                'folder'     => $this->formatWordFolder($folder->fresh()),
                'word_count' => $folder->word_count,
            ],
        ]);
    }

    /**
     * Add word to list
     */
    public function addWordToList(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'word_list_id' => 'required|exists:word_lists,id',
            'flashcard_id' => 'required|exists:flashcards,id',
        ]);

        $wordList = WordList::where('user_id', $user->id)
            ->findOrFail($request->word_list_id);

        // Check if word already exists in list
        if ($wordList->flashcards()->where('flashcard_id', $request->flashcard_id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => trans('panel.word_already_in_list')
            ], 400);
        }

        // Get next order number
        $maxOrder = $wordList->flashcards()->max('flashcard_word_list.order') ?? 0;

        // Add flashcard to word list
        $wordList->flashcards()->attach($request->flashcard_id, [
            'order' => $maxOrder + 1
        ]);

        // Update word count
        $wordList->updateWordCount();

        return response()->json([
            'success' => true,
            'message' => trans('panel.word_added_to_list_successfully')
        ]);
    }

    /**
     * Remove word from list
     */
    public function removeWordFromList(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'word_list_id' => 'required|exists:word_lists,id',
            'flashcard_id' => 'required|exists:flashcards,id',
        ]);

        $wordList = WordList::where('user_id', $user->id)
            ->findOrFail($request->word_list_id);

        $wordList->flashcards()->detach($request->flashcard_id);

        // Update word count
        $wordList->updateWordCount();

        return response()->json([
            'success' => true,
            'message' => trans('panel.word_removed_from_list_successfully')
        ]);
    }

    /**
     * Update word list
     */
    public function updateWordList(Request $request, $id)
    {
        $user = Auth::user();

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $wordList = WordList::where('user_id', $user->id)
            ->findOrFail($id);

        $wordList->update([
            'name' => $request->name,
            'description' => $request->description,
        ]);

        return response()->json([
            'success' => true,
            'message' => trans('panel.word_list_updated_successfully'),
            'data' => $wordList
        ]);
    }

    /**
     * Delete word list
     */
    public function deleteWordList($id)
    {
        $user = Auth::user();

        $wordList = WordList::where('user_id', $user->id)
            ->findOrFail($id);

        $wordList->flashcards()->detach();
        $wordList->delete();

        return response()->json([
            'success' => true,
            'message' => trans('panel.word_list_deleted_successfully')
        ]);
    }

    /**
     * Get user's word lists for dropdown
     */
    public function getUserWordLists()
    {
        $user = Auth::user();

        $wordLists = WordList::where('user_id', $user->id)
            ->select('id', 'name', 'word_count')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $wordLists
        ]);
    }

    /**
     * Get word list details with flashcards and progress
     */
    public function getWordListDetails($id)
    {
        $user = Auth::user();
        $wordList = WordList::with(['flashcards'])->findOrFail($id);

        // Check if user has access to this word list
        if ($wordList->type === 'user' && $wordList->user_id != $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied'
            ], 403);
        }

        // Get flashcards with user progress
        $flashcards = $wordList->flashcards->map(function($flashcard) use ($user, $id) {
            $progress = UserWordProgress::where('user_id', $user->id)
                ->where('flashcard_id', $flashcard->id)
                ->where('word_list_id', $id)
                ->first();

            return [
                'id' => $flashcard->id,
                'word' => $flashcard->word,
                'pronunciation' => $flashcard->pronunciation,
                'definition' => $flashcard->definition,
                'example' => $flashcard->example,
                'translation' => $flashcard->translation,
                'is_learned' => $progress ? $progress->is_learned : false,
                'correct_count' => $progress ? $progress->correct_count : 0,
                'incorrect_count' => $progress ? $progress->incorrect_count : 0,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'word_list' => $wordList,
                'flashcards' => $flashcards,
            ]
        ]);
    }





    /**
     * Mark word as learned
     */
    public function markAsLearned(Request $request)
    {
        $request->validate([
            'word_list_id' => 'required|exists:word_lists,id',
            'flashcard_id' => 'required|exists:flashcards,id',
        ]);

        $user = Auth::user();

        UserWordProgress::markAsLearned(
            $user->id,
            $request->flashcard_id,
            $request->word_list_id
        );

        return response()->json([
            'success' => true,
            'message' => 'Word marked as learned'
        ]);
    }

    /**
     * Add word to My Word List from dictionary search
     */
    public function addToMyWordList(Request $request)
    {
        $request->validate([
            'word' => 'required|string',
            'pronunciation' => 'nullable|string',
            'definition' => 'required|string',
            'example' => 'nullable|string',
            'translation' => 'nullable|string',
        ]);

        $user = Auth::user();

        // Get or create My Word List
        $myWordList = WordList::firstOrCreate(
            [
                'user_id' => $user->id,
                'category' => 'user',
                'name' => 'My Word List'
            ],
            [
                'description' => 'My personal vocabulary collection',
                'is_public' => false,
                'word_count' => 0
            ]
        );

        // Check if word already exists in flashcards
        $flashcard = Flashcard::firstOrCreate(
            [
                'user_id' => $user->id,
                'word' => $request->word,
            ],
            [
                'pronunciation' => $request->pronunciation,
                'definition' => $request->definition,
                'example' => $request->example,
                'translation' => $request->translation,
            ]
        );

        // Add to word list if not already there
        if (!$myWordList->flashcards()->where('flashcard_id', $flashcard->id)->exists()) {
            $maxOrder = $myWordList->flashcards()->max('order') ?? 0;
            $myWordList->flashcards()->attach($flashcard->id, ['order' => $maxOrder + 1]);
            $myWordList->updateWordCount();
        }

        return response()->json([
            'success' => true,
            'message' => 'Word added to My Word List',
            'flashcard_id' => $flashcard->id,
        ]);
    }

    /**
     * Remove word from word list (My Word List only)
     */
    public function removeFromWordList(Request $request)
    {
        $request->validate([
            'word_list_id' => 'required|exists:word_lists,id',
            'flashcard_id' => 'required|exists:flashcards,id',
        ]);

        $user = Auth::user();
        $wordList = WordList::findOrFail($request->word_list_id);

        // Only allow removing from own word lists
        if ($wordList->user_id != $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied'
            ], 403);
        }

        $wordList->flashcards()->detach($request->flashcard_id);
        $wordList->updateWordCount();

        return response()->json([
            'success' => true,
            'message' => 'Word removed from word list'
        ]);
    }

    /**
     * Get academic word list details with words
     */
    public function getAcademicWordList($id)
    {
        $user = Auth::user();
        $wordList = AcademicWordList::with('words')->findOrFail($id);

        // Check access
        if (!$wordList->hasAccess($user->id)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this word list'
            ], 403);
        }

        // Báo lỗi từ vựng: chỉ bộ từ do giáo viên tạo mới nhận báo cáo
        $canReport = VocabularyWordReport::recipientFor($wordList->creator, $user) !== null;

        // Get user progress for each word
        $words = $wordList->words->map(function($word) use ($user, $canReport) {
            $progress = UserWordProgress::where('user_id', $user->id)
                ->where('academic_word_list_word_id', $word->id)
                ->first();

            return [
                'id' => $word->id,
                'word' => $word->word,
                'pronunciation' => $word->pronunciation,
                'definition' => $word->definition,
                'example' => $word->example,
                'translation' => $word->translation,
                'is_learned' => $progress ? $progress->is_learned : false,
                'needs_review' => $progress ? (bool) $progress->needs_review : false,
                'is_starred'   => $progress ? (bool) $progress->is_starred : false,
                'practice_count' => $progress ? $progress->practice_count : 0,
                'correct_count' => $progress ? $progress->correct_count : 0,
                'word_source' => 'academic',
                'can_report' => $canReport,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $wordList->id,
                'name' => $wordList->name,
                'description' => $wordList->description,
                'band_level' => $wordList->band_level,
                'word_count' => $wordList->word_count,
                'words' => $words,
            ]
        ]);
    }

    /**
     * Get bundle vocabulary set details (rendered under Academic Word List section).
     */
    public function getBundleWordList($id)
    {
        $user = Auth::user();

        $set = $this->getApprovedBundleVocabularySetForUser($user, (int) $id);

        if (!$set) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this bundle vocabulary set',
            ], 403);
        }

        $mappedWords = $this->buildBundleVocabularyFlashcardsForSet($user, $set->id);

        $bundleTitle = $set->bundle ? ($set->bundle->title ?: $set->bundle->slug) : ('Bundle #' . $set->bundle_id);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $set->id,
                'name' => $set->name,
                'description' => $bundleTitle . ' - ' . ($set->description ?: ''),
                'band_level' => 'Bundle',
                'word_count' => $mappedWords->count(),
                'words' => $mappedWords,
                'source_type' => 'bundle',
            ]
        ]);
    }

    /**
     * Mark word as learned
     */
    public function markWordAsLearned(Request $request)
    {
        $request->validate([
            'word_id' => 'required|exists:academic_word_list_words,id',
        ]);

        $user = Auth::user();
        $word = AcademicWordListWord::findOrFail($request->word_id);

        // Check access to the word list
        if (!$word->academicWordList->hasAccess($user->id)) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied'
            ], 403);
        }

        $progress = UserWordProgress::updateOrCreate(
            [
                'user_id' => $user->id,
                'academic_word_list_word_id' => $word->id,
            ],
            [
                'word' => $word->word,
                'is_learned' => true,
                'learned_at' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Word marked as learned'
        ]);
    }

    /**
     * Start practice session for academic word list
     */
    public function startPractice(Request $request)
    {
        $request->validate([
            'word_list_id' => 'required|exists:academic_word_lists,id',
            'word_ids' => 'nullable|array|max:50',
            'word_ids.*' => 'exists:academic_word_list_words,id',
        ], [
            'word_ids.max' => 'Mỗi lượt luyện tập tối đa 50 từ.',
            'flashcard_ids.max' => 'Mỗi lượt luyện tập tối đa 50 từ.',
        ]);

        $user = Auth::user();
        $wordList = AcademicWordList::with('words')->findOrFail($request->word_list_id);

        // Check access
        if (!$wordList->hasAccess($user->id)) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied'
            ], 403);
        }

        // Get words to practice (selected words or all words)
        if ($request->word_ids && count($request->word_ids) > 0) {
            $practiceWords = $wordList->words->whereIn('id', $request->word_ids);
        } else {
            $practiceWords = $wordList->words->take(50); // tối đa 50 từ mỗi lượt
        }

        if ($practiceWords->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No words to practice'
            ], 400);
        }

        // Generate practice questions (Quiz: đề là nghĩa tiếng Việt, đáp án là từ)
        $pool = $wordList->words->map(function ($w) {
            return [
                'id' => $w->id,
                'word' => $w->word,
                'pronunciation' => $w->pronunciation ?? '',
                'meaning' => $this->practiceMeaning($w->translation),
            ];
        });

        $questions = [];
        foreach ($practiceWords as $word) {
            $questions[] = [
                'word_id' => $word->id,
                'question' => $this->buildQuizPrompt($word->translation, $word->definition, $word->word),
                'definition' => $word->definition,
                'translation' => $word->translation,
                'example' => $word->example,
                'audio_url' => null, // Academic chưa có file audio → client dùng giọng đọc của trình duyệt
                'correct_answer' => $word->word,
                'answers' => $this->buildQuizOptions(
                    ['word' => $word->word, 'pronunciation' => $word->pronunciation ?? ''],
                    $word->id,
                    $pool
                ),
            ] + $this->bilingualPracticeFields($word->id, $word->pronunciation ?? '', $word->translation, $pool);
        }

        // Shuffle questions
        shuffle($questions);

        return response()->json([
            'success' => true,
            'data' => [
                'word_list_id' => $wordList->id,
                'word_list_name' => $wordList->name,
                'total_questions' => count($questions),
                'questions' => $questions,
            ]
        ]);
    }

    /**
     * Start practice session for My Word List
     */
    public function startMyWordListPractice(Request $request)
    {
        $request->validate([
            'folder_id' => 'nullable|integer',
            'flashcard_ids' => 'nullable|array|max:50',
            'flashcard_ids.*' => 'exists:user_flashcards,id',
        ], [
            'word_ids.max' => 'Mỗi lượt luyện tập tối đa 50 từ.',
            'flashcard_ids.max' => 'Mỗi lượt luyện tập tối đa 50 từ.',
        ]);

        $user = Auth::user();

        $myWordList = $this->resolveUserFolder($user, $request->input('folder_id'));

        if ($myWordList->flashcards()->count() < 1) {
            return response()->json([
                'success' => false,
                'message' => 'Word List này chưa có từ nào.'
            ], 404);
        }

        $myWordList->load('flashcards.bundleWord');

        // Get flashcards to practice
        if ($request->flashcard_ids && count($request->flashcard_ids) > 0) {
            $practiceFlashcards = $myWordList->flashcards->whereIn('id', $request->flashcard_ids);
        } else {
            $practiceFlashcards = $myWordList->flashcards->take(50); // tối đa 50 từ mỗi lượt
        }

        if ($practiceFlashcards->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No words to practice'
            ], 400);
        }

        // Generate practice questions (Quiz: đề là nghĩa tiếng Việt, đáp án là từ)
        $pool = $myWordList->flashcards->map(function ($f) {
            return [
                'id' => $f->id,
                'word' => $f->word,
                'pronunciation' => $f->pronunciation ?? '',
                'meaning' => $this->practiceMeaning(optional($f->bundleWord)->translation_vi ?: $f->translation),
            ];
        });

        $questions = [];
        foreach ($practiceFlashcards as $flashcard) {
            $questions[] = [
                'flashcard_id' => $flashcard->id,
                'question' => $this->buildQuizPrompt($flashcard->translation, $flashcard->definition, $flashcard->word),
                'definition' => $flashcard->definition,
                'translation' => $flashcard->translation,
                'example' => $flashcard->example,
                'audio_url' => optional($flashcard->bundleWord)->audio_url,
                'correct_answer' => $flashcard->word,
                'answers' => $this->buildQuizOptions(
                    ['word' => $flashcard->word, 'pronunciation' => $flashcard->pronunciation ?? ''],
                    $flashcard->id,
                    $pool
                ),
            ] + $this->bilingualPracticeFields(
                $flashcard->id,
                optional($flashcard->bundleWord)->pronunciation ?: ($flashcard->pronunciation ?? ''),
                optional($flashcard->bundleWord)->translation_vi ?: $flashcard->translation,
                $pool
            );
        }

        // Shuffle questions
        shuffle($questions);

        return response()->json([
            'success' => true,
            'data' => [
                'word_list_id' => $myWordList->id,
                'word_list_name' => $myWordList->name,
                'source' => 'my',
                'total_questions' => count($questions),
                'questions' => $questions,
            ]
        ]);
    }

    /**
     * Start practice session for bundle vocabulary list shown under Academic section.
     */
    public function startBundleWordListPractice(Request $request)
    {
        $request->validate([
            'vocabulary_set_id' => 'required|integer',
            'flashcard_ids' => 'nullable|array|max:50',
            'flashcard_ids.*' => 'exists:user_flashcards,id',
        ], [
            'word_ids.max' => 'Mỗi lượt luyện tập tối đa 50 từ.',
            'flashcard_ids.max' => 'Mỗi lượt luyện tập tối đa 50 từ.',
        ]);

        $user = Auth::user();
        $set = $this->getApprovedBundleVocabularySetForUser($user, (int) $request->vocabulary_set_id);

        if (!$set) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this bundle vocabulary set',
            ], 403);
        }

        $allFlashcards = $this->buildBundleVocabularyFlashcardsForSet($user, $set->id);

        if ($allFlashcards->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No words found in this bundle vocabulary set',
            ], 404);
        }

        if ($request->flashcard_ids && count($request->flashcard_ids) > 0) {
            $practiceFlashcards = $allFlashcards->whereIn('id', $request->flashcard_ids);
        } else {
            $practiceFlashcards = $allFlashcards->take(50); // tối đa 50 từ mỗi lượt
        }

        if ($practiceFlashcards->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No words to practice'
            ], 400);
        }

        $meaningPool = $allFlashcards->map(function ($f) {
            return ['id' => $f['id'], 'meaning' => $this->practiceMeaning($f['translation'] ?? null)];
        });

        $questions = [];
        foreach ($practiceFlashcards as $flashcard) {
            $questions[] = [
                'flashcard_id' => $flashcard['id'],
                'question' => $this->buildQuizPrompt($flashcard['translation'] ?? null, $flashcard['definition'] ?? null, $flashcard['word']),
                'definition' => $flashcard['definition'] ?? '',
                'translation' => $flashcard['translation'] ?? '',
                'example' => $flashcard['example'] ?? '',
                'audio_url' => $flashcard['audio_url'] ?? null,
                'correct_answer' => $flashcard['word'],
                'answers' => $this->buildQuizOptions(
                    ['word' => $flashcard['word'], 'pronunciation' => $flashcard['pronunciation'] ?? ''],
                    $flashcard['id'],
                    $allFlashcards
                ),
            ] + $this->bilingualPracticeFields(
                $flashcard['id'],
                $flashcard['pronunciation'] ?? '',
                $flashcard['translation'] ?? null,
                $meaningPool
            );
        }

        shuffle($questions);

        return response()->json([
            'success' => true,
            'data' => [
                'word_list_id' => $set->id,
                'word_list_name' => $set->name,
                'source' => 'bundle',
                'total_questions' => count($questions),
                'questions' => $questions,
            ]
        ]);
    }

    /**
     * Submit practice answer
     */
    public function submitPracticeAnswer(Request $request)
    {
        $request->validate([
            'word_id' => 'nullable|integer|exists:academic_word_list_words,id',
            'flashcard_id' => 'nullable|integer|exists:user_flashcards,id',
            'selected_answer' => 'nullable|string',
            'skipped' => 'nullable|boolean',
            // Luyện nhiều dạng: chỉ câu "quyết định" (câu sai đầu tiên, hoặc câu đúng cuối cùng
            // khi mọi dạng đều đúng) mới đổi trạng thái đã học / cần ôn. Mặc định 1 = như cũ.
            'update_status' => 'nullable|boolean',
            // Chiều câu hỏi: vi_en (mặc định, đáp án là từ tiếng Anh) | en_vi (đáp án là nghĩa tiếng Việt)
            'direction' => 'nullable|in:vi_en,en_vi',
        ]);

        if (!$request->word_id && !$request->flashcard_id) {
            return response()->json(['success' => false, 'message' => 'Missing word reference'], 400);
        }

        $user = Auth::user();

        // Lấy đáp án đúng từ DB, không tin giá trị client gửi lên
        if ($request->word_id) {
            $word = AcademicWordListWord::with('academicWordList')->find($request->word_id);

            if (!$word || !$word->academicWordList || !$word->academicWordList->hasAccess($user->id)) {
                return response()->json(['success' => false, 'message' => 'Access denied'], 403);
            }

            $correctAnswer = $word->word;
            $meaning = $this->practiceMeaning($word->translation);
            $progressKey = ['user_id' => $user->id, 'academic_word_list_word_id' => $word->id];
        } else {
            $flashcard = Flashcard::with('bundleWord')->where('user_id', $user->id)->find($request->flashcard_id);

            if (!$flashcard) {
                return response()->json(['success' => false, 'message' => 'Access denied'], 403);
            }

            $correctAnswer = $flashcard->word;
            $meaning = $this->practiceMeaning(optional($flashcard->bundleWord)->translation_vi ?: $flashcard->translation);
            $progressKey = ['user_id' => $user->id, 'flashcard_id' => $flashcard->id];
        }

        // Bỏ qua (hoặc bấm Tiếp theo khi chưa chọn) được tính là sai
        $isSkipped = $request->boolean('skipped') || $request->selected_answer === null || trim($request->selected_answer) === '';
        // Anh → Việt chỉ áp dụng khi từ có nghĩa tiếng Việt; không có thì chấm như Việt → Anh
        $isEnVi = $request->input('direction') === 'en_vi' && $meaning !== '';

        if ($isSkipped) {
            $isCorrect = false;
        } elseif ($isEnVi) {
            $isCorrect = $this->matchesPracticeMeaning($request->selected_answer, $meaning);
        } else {
            $isCorrect = $this->normalizePracticeAnswer($request->selected_answer) === $this->normalizePracticeAnswer($correctAnswer);
        }

        $progress = UserWordProgress::updateOrCreate(
            $progressKey,
            [
                'word' => $correctAnswer,
                'last_practiced_at' => now(),
            ]
        );

        $progress->increment('practice_count');

        if ($isCorrect) {
            $progress->increment('correct_count');
        }

        // Áp dụng giống nhau cho từ Academic, Bundle và My Word List:
        // đúng -> đã học, sai/bỏ qua -> cần học lại
        $updateStatus = $request->has('update_status') ? $request->boolean('update_status') : true;

        if (!$updateStatus) {
            // Chưa đủ kết quả các dạng → giữ nguyên trạng thái từ
        } elseif ($isCorrect) {
            $progress->update([
                'is_learned'      => true,
                'learned_at'      => $progress->learned_at ?: now(),
                'needs_review'    => false,
                'needs_review_at' => null,
            ]);
        } else {
            $progress->update([
                'is_learned'      => false,
                'needs_review'    => true,
                'needs_review_at' => now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'is_correct' => $isCorrect,
            'is_skipped' => $isSkipped,
            'correct_answer' => $isEnVi ? $meaning : $correctAnswer,
            'message' => $isCorrect ? 'Correct!' : 'Incorrect',
        ]);
    }

    /**
     * Get My Word List details
     */
    public function getMyWordList(Request $request)
    {
        $user = Auth::user();
        $myWordList = $this->resolveUserFolder($user, $request->input('folder_id'));

        if (!$myWordList) {
            return response()->json(['success' => false, 'message' => 'My Word List not found'], 404);
        }

        $myWordList->load(['flashcards.bundleWord']);

        $progressByFlashcard = UserWordProgress::where('user_id', $user->id)
            ->whereIn('flashcard_id', $myWordList->flashcards->pluck('id'))
            ->get()
            ->keyBy('flashcard_id');

        // Báo lỗi từ vựng: bộ từ (bundle) nào có giáo viên nhận báo cáo
        $reportableSetIds = $this->reportableBundleSetIds(
            $user,
            $myWordList->flashcards->map(function ($f) {
                return optional($f->bundleWord)->vocabulary_set_id;
            })->filter()->unique()->values()->all()
        );

        $flashcards = $myWordList->flashcards->map(function ($flashcard) use ($progressByFlashcard, $reportableSetIds) {
            $progress = $progressByFlashcard->get($flashcard->id);
            $bw       = $flashcard->bundleWord;   // null nếu là từ tự lưu

            return [
                'id'                => $flashcard->id,
                'word_source'       => $flashcard->source ?: 'user',
                'bundle_word_id'    => $flashcard->bundle_vocabulary_word_id,
                'vocabulary_set_id' => $flashcard->vocabulary_set_id,
                'word'              => $flashcard->word,
                'part_of_speech'    => $flashcard->part_of_speech,
                'pronunciation'     => $bw->pronunciation ?? $flashcard->pronunciation,
                'definition'        => $bw->definition    ?? $flashcard->definition,
                'translation'       => $bw->translation_vi ?? $flashcard->translation,
                'example'           => $bw->example       ?? $flashcard->example,
                'audio_url'         => $bw->audio_url     ?? $flashcard->audio_url,
                'collocation'       => $bw->collocation   ?? $flashcard->collocation,
                'image_url'         => $bw->image_url     ?? null,
                'is_learned'        => $progress ? (bool) $progress->is_learned : false,
                'needs_review'      => $progress ? (bool) $progress->needs_review : false,
                'is_starred'        => $progress ? (bool) $progress->is_starred : false,
                'practice_count'    => $progress ? $progress->practice_count : 0,
                'correct_count'     => $progress ? $progress->correct_count : 0,
                'can_report'        => $bw && in_array((int) $bw->vocabulary_set_id, $reportableSetIds, true),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'id'          => $myWordList->id,
                'name'        => $myWordList->name,
                'description' => $myWordList->description,
                'word_count'  => $myWordList->word_count,
                'is_default'  => $myWordList->category === 'user',
                'source'      => 'my',
                'flashcards'  => $flashcards,
            ],
        ]);
    }

    /**
     * Bật/tắt "cần ôn tập" hoặc "gắn sao" cho một từ.
     */
    public function toggleWordStatus(Request $request)
    {
        $request->validate([
            'word_id'      => 'nullable|integer|exists:academic_word_list_words,id',
            'flashcard_id' => 'nullable|integer|exists:user_flashcards,id',
            'field'        => 'required|in:needs_review,is_starred',
            'value'        => 'required|boolean',
        ]);

        if (!$request->word_id && !$request->flashcard_id) {
            return response()->json(['success' => false, 'message' => 'Missing word reference'], 400);
        }

        $user  = Auth::user();
        $field = $request->field;
        $value = (bool) $request->value;

        $key = $request->word_id
            ? ['user_id' => $user->id, 'academic_word_list_word_id' => $request->word_id]
            : ['user_id' => $user->id, 'flashcard_id' => $request->flashcard_id];

        $progress = UserWordProgress::firstOrNew($key);

        if ($field === 'needs_review') {
            $progress->needs_review    = $value;
            $progress->needs_review_at = $value ? now() : null;

            if ($value) {
                $progress->is_learned = false;
            }
        } else {
            $progress->is_starred = $value;
            $progress->starred_at = $value ? now() : null;
        }

        if (empty($progress->word)) {
            $progress->word = $request->word_id
                ? optional(AcademicWordListWord::find($request->word_id))->word
                : optional(Flashcard::find($request->flashcard_id))->word;
        }

        $progress->save();

        return response()->json([
            'success'      => true,
            'is_learned'   => (bool) $progress->is_learned,
            'needs_review' => (bool) $progress->needs_review,
            'is_starred'   => (bool) $progress->is_starred,
        ]);
    }

    public function getFlashcardDetail($id)
    {
        $user = Auth::user();

        $flashcard = Flashcard::with('bundleWord')
            ->where('user_id', $user->id)
            ->find($id);

        if (!$flashcard) {
            return response()->json(['success' => false, 'message' => 'Word not found'], 404);
        }

        // Từ do teacher upload → trả nội dung gốc, không đụng tới API từ điển
        if ($flashcard->isTeacherWord() && $flashcard->bundleWord) {
            $bw = $flashcard->bundleWord;

            return response()->json([
                'success' => true,
                'data' => [
                    'word_source'    => 'bundle',
                    'id'             => $flashcard->id,
                    'word'           => $bw->word,
                    'part_of_speech' => $bw->part_of_speech,
                    'pronunciation'  => $bw->pronunciation,
                    'definition'     => $bw->definition,
                    'translation_vi' => $bw->translation_vi,
                    'example'        => $bw->example,
                    'collocation'    => $bw->collocation,
                    'audio_url'      => $bw->audio_url,
                    'image_url'      => $bw->image_url,
                ],
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'word_source'    => 'user',
                'id'             => $flashcard->id,
                'word'           => $flashcard->word,
                'part_of_speech' => $flashcard->part_of_speech,
                'pronunciation'  => $flashcard->pronunciation,
                'definition'     => $flashcard->definition,
                'translation_vi' => $flashcard->translation,
                'example'        => $flashcard->example,
            ],
        ]);
    }

    /**
     * Chuẩn hóa đáp án để so sánh (Quiz chọn sẵn, Điền từ / Nghe viết gõ tay):
     * không phân biệt hoa thường, gộp khoảng trắng, bỏ dấu câu ở hai đầu.
     */
    private function normalizePracticeAnswer($value): string
    {
        $value = mb_strtolower((string) $value);
        $value = str_replace(['’', '‘', '`'], "'", $value);
        $value = preg_replace('/\s+/u', ' ', $value);

        return trim($value, " \t\n\r\0\x0B.,!?;:\"'()");
    }

    /**
     * Nghĩa tiếng Việt dùng cho luyện tập song ngữ: bỏ thẻ HTML, gộp khoảng trắng.
     */
    private function practiceMeaning($translation): string
    {
        $text = html_entity_decode(strip_tags((string) $translation), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Trường thêm cho câu hỏi song ngữ (Anh → Việt): nghĩa tiếng Việt, phiên âm và
     * 4 lựa chọn nghĩa cho Trắc nghiệm. Từ không có nghĩa Việt → client tự dùng chiều Việt → Anh.
     *
     * @param \Illuminate\Support\Collection $pool mỗi phần tử có id, meaning
     */
    private function bilingualPracticeFields($id, $pronunciation, $translation, $pool): array
    {
        $meaning = $this->practiceMeaning($translation);

        return [
            'pronunciation'   => (string) $pronunciation,
            'meaning'         => $meaning,
            'meaning_answers' => $meaning === '' ? [] : $this->buildMeaningOptions($meaning, $id, $pool),
        ];
    }

    /**
     * 1 nghĩa đúng + tối đa 3 nghĩa nhiễu lấy từ các từ khác trong cùng bộ.
     */
    private function buildMeaningOptions(string $meaning, $correctId, $pool): array
    {
        $correctKey = mb_strtolower($meaning);

        $distractors = collect($pool)
            ->filter(function ($item) use ($correctId, $correctKey) {
                $m = (string) ($item['meaning'] ?? '');
                return $item['id'] != $correctId && $m !== '' && mb_strtolower($m) !== $correctKey;
            })
            ->unique(function ($item) {
                return mb_strtolower($item['meaning']);
            })
            ->shuffle()
            ->take(3)
            ->pluck('meaning')
            ->values()
            ->all();

        $options = array_merge([$meaning], $distractors);
        shuffle($options);

        return $options;
    }

    /**
     * Chấm câu Anh → Việt. Đúng khi khớp cả ô nghĩa hoặc 1 trong các nghĩa tách bởi , ; /
     * (bỏ phần trong ngoặc như "(n)"). Học viên gõ không dấu → so khớp không dấu.
     * Giống pqMatchMeaning() phía client.
     */
    private function matchesPracticeMeaning($answer, string $meaning): bool
    {
        $typed = $this->normalizePracticeAnswer($answer);
        if ($typed === '') {
            return false;
        }

        $candidates = [$meaning];
        foreach (preg_split('/[,;\/]+/u', $meaning) as $part) {
            $candidates[] = $part;
        }

        $typedAscii = Str::ascii($typed);
        $noDiacritics = $typedAscii === $typed;

        foreach ($candidates as $candidate) {
            $candidate = $this->normalizePracticeAnswer(preg_replace('/\([^)]*\)/u', ' ', $candidate));
            if ($candidate === '') {
                continue;
            }
            if ($candidate === $typed || ($noDiacritics && Str::ascii($candidate) === $typedAscii)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Đề câu Quiz: ưu tiên nghĩa tiếng Việt, thiếu thì dùng definition tiếng Anh.
     */
    private function buildQuizPrompt($translation, $definition, $word = null): string
    {
        $translation = trim((string) $translation);
        if ($translation !== '') {
            return $translation;
        }

        $definition = trim((string) $definition);
        if ($definition !== '' && mb_strtolower($definition) !== mb_strtolower(trim((string) $word))) {
            return $definition;
        }

        return '(Chưa có nghĩa cho từ này)';
    }

    /**
     * 4 lựa chọn cho câu Quiz: 1 đáp án đúng + tối đa 3 đáp án nhiễu lấy ngẫu nhiên
     * từ toàn bộ bộ từ. Bỏ các từ trùng chữ với đáp án đúng hoặc trùng nhau.
     *
     * @param array $correct ['word' => ..., 'pronunciation' => ...]
     * @param mixed $correctId id của từ đúng
     * @param \Illuminate\Support\Collection $pool mỗi phần tử có id, word, pronunciation
     */
    private function buildQuizOptions(array $correct, $correctId, $pool): array
    {
        $correctKey = mb_strtolower(trim((string) $correct['word']));

        $distractors = collect($pool)
            ->filter(function ($item) use ($correctId, $correctKey) {
                return $item['id'] != $correctId
                    && trim((string) $item['word']) !== ''
                    && mb_strtolower(trim((string) $item['word'])) !== $correctKey;
            })
            ->unique(function ($item) {
                return mb_strtolower(trim((string) $item['word']));
            })
            ->shuffle()
            ->take(3)
            ->map(function ($item) {
                return ['word' => $item['word'], 'pronunciation' => $item['pronunciation'] ?? ''];
            })
            ->values()
            ->all();

        $options = array_merge([$correct], $distractors);
        shuffle($options);

        return $options;
    }

    private function getOrCreatePersonalWordList($user): WordList
    {
        // Tìm theo category (không theo tên) vì học viên được đổi tên folder mặc định.
        $existing = WordList::with('flashcards')
            ->where('user_id', $user->id)
            ->where('category', 'user')
            ->orderBy('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        return WordList::create([
            'user_id' => $user->id,
            'category' => 'user',
            'name' => 'My Word List',
            'description' => 'My personal vocabulary collection',
            'is_public' => false,
            'word_count' => 0,
        ])->load('flashcards');
    }

    /* =================================================================
     * Folder từ vựng của học viên (tab My Word List)
     * ================================================================= */

    private function userFolderQuery($user)
    {
        return WordList::query()
            ->where('user_id', $user->id)
            ->whereIn('category', self::WORD_FOLDER_CATEGORIES);
    }

    /** Folder theo id (phải là của học viên). Không truyền id → folder mặc định. */
    private function resolveUserFolder($user, $folderId = null): WordList
    {
        if (empty($folderId)) {
            return $this->getOrCreatePersonalWordList($user);
        }

        return $this->userFolderQuery($user)->findOrFail((int) $folderId);
    }

    private function formatWordFolder(WordList $folder): array
    {
        return [
            'id' => $folder->id,
            'name' => $folder->name,
            'description' => $folder->description,
            'word_count' => (int) $folder->word_count,
            'is_default' => $folder->category === 'user',
        ];
    }

    /** Cột mới của user_flashcards có thể chưa có nếu chưa chạy migrate. */
    private function flashcardHasColumn(string $column): bool
    {
        static $cache = [];

        if (!array_key_exists($column, $cache)) {
            try {
                $cache[$column] = Schema::hasColumn('user_flashcards', $column);
            } catch (\Throwable $e) {
                $cache[$column] = false;
            }
        }

        return $cache[$column];
    }

    /** Xoá flashcard tự lưu không còn nằm trong folder nào (dọn rác sau khi bỏ khỏi folder). */
    private function deleteOrphanUserFlashcards($user, $flashcardIds): void
    {
        $ids = collect($flashcardIds)->map(function ($id) { return (int) $id; })->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return;
        }

        $stillUsed = DB::table('flashcard_word_list')
            ->whereIn('flashcard_id', $ids)
            ->pluck('flashcard_id')
            ->map(function ($id) { return (int) $id; })
            ->unique();

        $orphanIds = $ids->diff($stillUsed)->values();

        if ($orphanIds->isEmpty()) {
            return;
        }

        Flashcard::query()
            ->where('user_id', $user->id)
            ->where(function ($q) {
                $q->where('source', Flashcard::SOURCE_USER)->orWhereNull('source');
            })
            ->whereIn('id', $orphanIds)
            ->delete();
    }

    /** Danh sách folder của học viên. */
    public function wordFolders()
    {
        $user = Auth::user();
        $this->getOrCreatePersonalWordList($user);

        $folders = $this->userFolderQuery($user)
            ->orderByRaw("CASE WHEN category = 'user' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get()
            ->map(function (WordList $folder) {
                return $this->formatWordFolder($folder);
            })
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'limit' => self::WORD_FOLDER_LIMIT,
                'folders' => $folders,
            ],
        ]);
    }

    public function createWordFolder(Request $request)
    {
        $user = Auth::user();

        $data = $request->validate([
            'name' => 'required|string|max:60',
            'description' => 'nullable|string|max:255',
        ], [
            'name.required' => 'Hãy nhập tên Word List.',
            'name.max' => 'Tên Word List tối đa 60 ký tự.',
            'description.max' => 'Mô tả tối đa 255 ký tự.',
        ]);

        $name = trim($data['name']);
        if ($name === '') {
            return response()->json(['success' => false, 'message' => 'Hãy nhập tên Word List.'], 422);
        }

        $this->getOrCreatePersonalWordList($user);

        if ($this->userFolderQuery($user)->count() >= self::WORD_FOLDER_LIMIT) {
            return response()->json([
                'success' => false,
                'message' => 'Bạn chỉ có thể tạo tối đa ' . self::WORD_FOLDER_LIMIT . ' Word List.',
            ], 422);
        }

        if ($this->userFolderQuery($user)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            return response()->json(['success' => false, 'message' => 'Bạn đã có Word List tên "' . $name . '".'], 422);
        }

        $folder = WordList::create([
            'user_id' => $user->id,
            'category' => 'folder',
            'name' => $name,
            'description' => isset($data['description']) ? trim($data['description']) : null,
            'is_public' => false,
            'word_count' => 0,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Đã tạo Word List "' . $name . '".',
            'data' => $this->formatWordFolder($folder),
        ]);
    }

    public function updateWordFolder(Request $request, $id)
    {
        $user = Auth::user();
        $folder = $this->resolveUserFolder($user, $id);

        $data = $request->validate([
            'name' => 'required|string|max:60',
            'description' => 'nullable|string|max:255',
        ], [
            'name.required' => 'Hãy nhập tên Word List.',
            'name.max' => 'Tên Word List tối đa 60 ký tự.',
            'description.max' => 'Mô tả tối đa 255 ký tự.',
        ]);

        $name = trim($data['name']);
        if ($name === '') {
            return response()->json(['success' => false, 'message' => 'Hãy nhập tên Word List.'], 422);
        }

        $duplicated = $this->userFolderQuery($user)
            ->where('id', '!=', $folder->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($duplicated) {
            return response()->json(['success' => false, 'message' => 'Bạn đã có Word List tên "' . $name . '".'], 422);
        }

        $folder->name = $name;
        $folder->description = isset($data['description']) ? trim($data['description']) : null;
        $folder->save();

        return response()->json([
            'success' => true,
            'message' => 'Đã lưu Word List.',
            'data' => $this->formatWordFolder($folder),
        ]);
    }

    public function deleteWordFolder($id)
    {
        $user = Auth::user();
        $folder = $this->resolveUserFolder($user, $id);

        if ($folder->category === 'user') {
            return response()->json([
                'success' => false,
                'message' => 'Không thể xoá Word List mặc định.',
            ], 422);
        }

        DB::transaction(function () use ($user, $folder) {
            $flashcardIds = $folder->flashcards()->pluck('user_flashcards.id');
            $folder->flashcards()->detach();
            $folder->delete();
            $this->deleteOrphanUserFlashcards($user, $flashcardIds);
        });

        return response()->json([
            'success' => true,
            'message' => 'Đã xoá Word List "' . $folder->name . '".',
        ]);
    }

    private function getApprovedBundleVocabularySetForUser($user, int $setId): ?BundleVocabularySet
    {
        $allowedSetIds = $this->getApprovedBundleVocabularySetsForUser($user)->pluck('id')->toArray();

        if (!in_array($setId, $allowedSetIds, true)) {
            return null;
        }

        return BundleVocabularySet::query()
            ->with(['bundle:id,slug'])
            ->approved()
            ->find($setId);
    }

    private function buildBundleVocabularyFlashcardsForSet($user, int $setId)
    {
        $words = BundleVocabularyWord::query()
            ->where('vocabulary_set_id', $setId)
            ->orderBy('sort_order')
            ->get();

        $progressByFlashcard = collect();

        $flashcards = $words->map(function ($word) use ($user) {
            return Flashcard::query()->updateOrCreate(
                [
                    'user_id'                   => $user->id,
                    'source'                    => 'bundle',
                    'bundle_vocabulary_word_id' => $word->id,
                ],
                [
                    'vocabulary_set_id' => $word->vocabulary_set_id,
                    'word'              => $word->word,
                    'part_of_speech'    => $word->part_of_speech,
                    'pronunciation'     => $word->pronunciation,
                    'definition'        => $word->definition ?: ($word->translation_vi ?: $word->word),
                    'example'           => $word->example,
                    'translation'       => $word->translation_vi,
                ]
            );
        });

        // Lấy progress 1 lần thay vì query trong vòng lặp
        $progressByFlashcard = UserWordProgress::where('user_id', $user->id)
            ->whereIn('flashcard_id', $flashcards->pluck('id'))
            ->get()
            ->keyBy('flashcard_id');

        $canReport = in_array($setId, $this->reportableBundleSetIds($user, [$setId]), true);

        return $words->map(function ($word, $i) use ($flashcards, $progressByFlashcard, $canReport) {
            $flashcard = $flashcards[$i];
            $progress  = $progressByFlashcard->get($flashcard->id);

            return [
                'id'                => $flashcard->id,
                'bundle_word_id'    => $word->id,
                'vocabulary_set_id' => $word->vocabulary_set_id,
                'word_source'       => 'bundle',
                'word'              => $flashcard->word,
                'part_of_speech'    => $flashcard->part_of_speech,
                'pronunciation'     => $flashcard->pronunciation,
                'definition'        => $flashcard->definition,
                'translation'       => $flashcard->translation,
                'example'           => $flashcard->example,
                'audio_url'         => $word->audio_url,
                'collocation'       => $word->collocation,
                'image_url'         => $word->image_url,
                'is_learned'        => $progress ? (bool) $progress->is_learned : false,
                'needs_review'      => $progress ? (bool) $progress->needs_review : false,
                'is_starred'        => $progress ? (bool) $progress->is_starred : false,
                'practice_count'    => $progress ? $progress->practice_count : 0,
                'correct_count'     => $progress ? $progress->correct_count : 0,
                'can_report'        => $canReport,
            ];
        })->values();
    }

    /**
     * Trong các bộ từ (bundle) cho trước, bộ nào có giáo viên nhận báo lỗi từ vựng.
     *
     * @return int[]
     */
    private function reportableBundleSetIds($user, array $setIds): array
    {
        if (empty($setIds)) {
            return [];
        }

        return BundleVocabularySet::query()
            ->with('creator')
            ->whereIn('id', $setIds)
            ->get()
            ->filter(function ($set) use ($user) {
                return VocabularyWordReport::recipientFor($set->creator, $user) !== null;
            })
            ->pluck('id')
            ->map(function ($id) { return (int) $id; })
            ->values()
            ->all();
    }

    /**
     * Học viên báo lỗi nội dung 1 từ vựng từ cửa sổ chi tiết từ.
     * Báo cáo gửi tới giáo viên tạo bộ từ, xem tại
     * Panel > Bảng thông báo > Thông báo từ vựng lỗi (Panel\VocabularyWordReportController).
     *
     * source = bundle   → id là user_flashcards.id (thẻ của học viên ứng với từ giáo viên upload)
     * source = academic → id là academic_word_list_words.id
     */
    public function reportWord(Request $request)
    {
        $data = $request->validate([
            'source'  => 'required|in:' . VocabularyWordReport::SOURCE_BUNDLE . ',' . VocabularyWordReport::SOURCE_ACADEMIC,
            'id'      => 'required|integer',
            'message' => 'required|string|max:' . VocabularyWordReport::MESSAGE_MAX,
        ], [
            'message.required' => 'Hãy mô tả lỗi bạn phát hiện.',
            'message.max'      => 'Mô tả tối đa ' . VocabularyWordReport::MESSAGE_MAX . ' ký tự.',
        ]);

        $user    = Auth::user();
        $message = trim($data['message']);

        if ($message === '') {
            return response()->json(['status' => 'error', 'message' => 'Hãy mô tả lỗi bạn phát hiện.'], 422);
        }

        $flashcardId = null;

        if ($data['source'] === VocabularyWordReport::SOURCE_BUNDLE) {
            $flashcard = Flashcard::with('bundleWord.vocabularySet.creator')
                ->where('user_id', $user->id)
                ->find((int) $data['id']);

            $wordModel = $flashcard ? $flashcard->bundleWord : null;
            $set       = $wordModel ? $wordModel->vocabularySet : null;

            if (!$wordModel || !$set) {
                return response()->json(['status' => 'error', 'message' => 'Không tìm thấy từ vựng.'], 404);
            }

            $flashcardId = $flashcard->id;
            $creator     = $set->creator;
            $snapshot    = [
                'set_id'          => $set->id,
                'set_name'        => $set->name,
                'word_id'         => $wordModel->id,
                'word'            => $wordModel->word,
                'part_of_speech'  => $wordModel->part_of_speech,
                'current_meaning' => $wordModel->translation_vi ?: $wordModel->definition,
            ];
        } else {
            $wordModel = AcademicWordListWord::with('academicWordList.creator')->find((int) $data['id']);
            $list      = $wordModel ? $wordModel->academicWordList : null;

            if (!$wordModel || !$list) {
                return response()->json(['status' => 'error', 'message' => 'Không tìm thấy từ vựng.'], 404);
            }

            if (!$list->hasAccess($user->id)) {
                return response()->json(['status' => 'error', 'message' => 'Bạn không có quyền truy cập bộ từ này.'], 403);
            }

            $creator  = $list->creator;
            $snapshot = [
                'set_id'          => $list->id,
                'set_name'        => $list->name,
                'word_id'         => $wordModel->id,
                'word'            => $wordModel->word,
                'part_of_speech'  => $wordModel->part_of_speech ?? null,
                'current_meaning' => $wordModel->translation ?: $wordModel->definition,
            ];
        }

        $teacher = VocabularyWordReport::recipientFor($creator, $user);
        if (!$teacher) {
            return response()->json(['status' => 'error', 'message' => 'Bộ từ này không nhận báo lỗi.'], 403);
        }

        // Chống gửi trùng: cùng người, cùng từ, báo cáo trước chưa xử lý xong.
        $pending = VocabularyWordReport::where('user_id', $user->id)
            ->where('source', $data['source'])
            ->where('word_id', $snapshot['word_id'])
            ->where('status', VocabularyWordReport::STATUS_NEW)
            ->exists();

        if ($pending) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Bạn đã báo lỗi từ này rồi, chúng tôi đang kiểm tra.',
            ], 429);
        }

        $recent = VocabularyWordReport::where('user_id', $user->id)
            ->where('created_at', '>=', time() - 3600)
            ->count();

        if ($recent >= 20) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Bạn đã gửi quá nhiều báo cáo, hãy thử lại sau.',
            ], 429);
        }

        VocabularyWordReport::create(array_merge($snapshot, [
            'user_id'      => $user->id,
            'teacher_id'   => $teacher->id,
            'source'       => $data['source'],
            'flashcard_id' => $flashcardId,
            'word'         => mb_substr((string) $snapshot['word'], 0, 255),
            'set_name'     => $snapshot['set_name'] !== null ? mb_substr((string) $snapshot['set_name'], 0, 255) : null,
            'message'      => $message,
            'status'       => VocabularyWordReport::STATUS_NEW,
        ]));

        return response()->json([
            'status'  => 'ok',
            'message' => 'Cảm ơn bạn! Báo cáo đã được gửi, chúng tôi sẽ kiểm tra sớm.',
        ]);
    }

    /**
     * Bundle Vocabulary Management page for teacher/admin/manager/ceo.
     */
    public function bundleVocabularyManage(Request $request)
    {
        $user = Auth::user();
        /** @var User $user */

        if (!$user->canManageBundleVocabulary()) {
            abort(403);
        }

        $status = $request->get('status');

        $setsQuery = BundleVocabularySet::query()
            ->with(['bundle:id,slug,creator_id,teacher_id', 'creator:id,full_name', 'approver:id,full_name', 'folder:id,name'])
            ->withCount('words');

        if ($user->canApproveBundleVocabulary()) {
            if (in_array($status, BundleVocabularySet::$statuses)) {
                $setsQuery->where('status', $status);
            }
        } else {
            $setsQuery->where('created_by', $user->id);
        }

        $sets = $setsQuery->orderByDesc('id')->paginate(20);

        $data = [
            'pageTitle' => trans('panel.bundle_vocabulary_library'),
            'sets' => $sets,
            'status' => $status,
            'availableBundles' => $this->getAvailableBundlesForVocabulary($user),
            'canApprove' => $user->canApproveBundleVocabulary(),
            'vocabularyFolders' => $this->vocabularyFoldersOf($user->id),
            'folderLevels' => VocabularyFolder::LEVELS,
            'folderIcons' => VocabularyFolder::ICONS,
        ];

        return view('design_1.panel.dictionary.bundle_vocabulary_manage', $data);
    }

    public function storeBundleVocabularySet(Request $request)
    {
        $user = Auth::user();
        /** @var User $user */

        if (!$user->canManageBundleVocabulary()) {
            abort(403);
        }

        $request->validate([
            'bundle_id' => 'required|integer|exists:bundles,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'intro_content' => 'nullable|string',
            'feature_content' => 'nullable|string',
            'folder_id' => 'required|integer',
            'source_file' => 'required|file|mimes:csv,txt,xlsx,xls|max:20480',
        ], [
            'folder_id.required' => 'Hãy chọn folder cho bộ từ vựng (tạo folder ở mục "Folder bộ từ vựng" nếu chưa có).',
        ]);

        $bundle = Bundle::query()->findOrFail((int)$request->bundle_id);
        $this->assertUserCanUploadToBundle($user, $bundle->id);

        $folder = $this->findOwnedVocabularyFolder((int) $user->id, (int) $request->folder_id);
        if (!$folder) {
            return back()->withErrors(['folder_id' => 'Folder không hợp lệ.'])->withInput();
        }

        $parsedWords = $this->parseUploadedVocabularyFile($request->file('source_file'));

        if (empty($parsedWords)) {
            return back()->withErrors([
                'source_file' => trans('panel.bundle_vocabulary_no_valid_words'),
            ])->withInput();
        }

        DB::beginTransaction();

        try {
            $set = BundleVocabularySet::query()->create([
                'bundle_id' => $bundle->id,
                'folder_id' => $folder->id,
                'created_by' => $user->id,
                'name' => $request->name,
                'description' => $request->description,
                'intro_content' => $request->intro_content,
                'feature_content' => $request->feature_content,
                'status' => BundleVocabularySet::STATUS_DRAFT,
                'words_count' => 0,
            ]);

            if ($request->hasFile('source_file')) {
                $diskPath = $request->file('source_file')->store('bundle-vocabulary', 'public');
                $set->source_file_path = $diskPath;
                $set->save();
            }

            $this->replaceVocabularySetWords($set, $parsedWords);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Bundle vocabulary upload failed', [
                'user_id' => $user->id,
                'bundle_id' => $bundle->id,
                'message' => $e->getMessage(),
            ]);

            return back()->withErrors([
                'source_file' => app()->environment('local')
                    ? $e->getMessage()
                    : trans('panel.bundle_vocabulary_upload_failed'),
            ])->withInput();
        }

        return redirect('/panel/dictionary/bundle-vocabulary/manage')
            ->with('success', $this->appendSkippedDuplicatesNote(
                trans('panel.bundle_vocabulary_draft_created')
            ));
    }

    public function showBundleVocabularySet($id)
    {
        $user = Auth::user();
        /** @var User $user */

        if (!$user->canManageBundleVocabulary()) {
            abort(403);
        }

        $set = BundleVocabularySet::query()
            ->with(['bundle:id,slug,creator_id,teacher_id', 'creator:id,full_name', 'approver:id,full_name', 'folder'])
            ->findOrFail($id);

        if (!$user->canApproveBundleVocabulary() && $set->created_by !== $user->id) {
            abort(403);
        }

        $words = BundleVocabularyWord::query()
            ->where('vocabulary_set_id', $set->id)
            ->orderBy('sort_order')
            ->paginate(100);

        $data = [
            'pageTitle' => trans('panel.bundle_vocabulary_set_detail'),
            'set' => $set,
            'words' => $words,
            'canApprove' => $user->canApproveBundleVocabulary(),
            'availableBundles' => $this->getAvailableBundlesForVocabulary($user),
            // Folder chọn được = folder của người tạo bộ từ
            'vocabularyFolders' => $this->vocabularyFoldersOf((int) $set->created_by),
        ];

        return view('design_1.panel.dictionary.bundle_vocabulary_show', $data);
    }

    public function updateBundleVocabularySet(Request $request, $id)
    {
        $user = Auth::user();
        /** @var User $user */

        if (!$user->canManageBundleVocabulary()) {
            abort(403);
        }

        $set = BundleVocabularySet::query()->findOrFail($id);

        if (!$user->canApproveBundleVocabulary() && $set->created_by !== $user->id) {
            abort(403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'intro_content' => 'nullable|string',
            'feature_content' => 'nullable|string',
            'folder_id' => 'required|integer',
            'source_file' => 'nullable|file|mimes:csv,txt,xlsx,xls|max:20480',
        ], [
            'folder_id.required' => 'Hãy chọn folder cho bộ từ vựng.',
        ]);

        // Folder phải thuộc người tạo bộ từ. Đổi folder không làm bộ từ phải duyệt lại.
        $folder = $this->findOwnedVocabularyFolder((int) $set->created_by, (int) $request->folder_id);
        if (!$folder) {
            return back()->withErrors(['folder_id' => 'Folder không hợp lệ.'])->withInput();
        }

        DB::beginTransaction();

        try {
            $set->name = $request->name;
            $set->description = $request->description;
            $set->intro_content = $request->intro_content;
            $set->feature_content = $request->feature_content;
            $set->folder_id = $folder->id;

            if ($request->hasFile('source_file')) {
                $parsedWords = $this->parseUploadedVocabularyFile($request->file('source_file'));

                if (empty($parsedWords)) {
                    return back()->withErrors([
                        'source_file' => trans('panel.bundle_vocabulary_no_valid_words'),
                    ])->withInput();
                }

                if (!empty($set->source_file_path)) {
                    Storage::disk('public')->delete($set->source_file_path);
                }

                $set->source_file_path = $request->file('source_file')->store('bundle-vocabulary', 'public');
                $set->status = BundleVocabularySet::STATUS_DRAFT;
                $set->submitted_at = null;
                $set->approved_at = null;
                $set->approved_by = null;
                $set->rejected_at = null;
                $set->rejection_note = null;
                $set->save();

                $this->replaceVocabularySetWords($set, $parsedWords);
            } else {
                $set->save();
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Bundle vocabulary set update failed', [
                'set_id' => $id,
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            return back()->withErrors([
                'source_file' => app()->environment('local')
                    ? $e->getMessage()
                    : trans('panel.bundle_vocabulary_update_failed'),
            ])->withInput();
        }

        return back()->with('success', $this->appendSkippedDuplicatesNote(
            trans('panel.bundle_vocabulary_updated')
        ));
    }

    public function submitBundleVocabularySet($id)
    {
        $user = Auth::user();
        /** @var User $user */

        if (!$user->canManageBundleVocabulary()) {
            abort(403);
        }

        $set = BundleVocabularySet::query()->findOrFail($id);

        if ($set->created_by !== $user->id && !$user->canApproveBundleVocabulary()) {
            abort(403);
        }

        if ((int)$set->words_count < 1) {
            return back()->withErrors([
                'submit' => trans('panel.bundle_vocabulary_submit_requires_words'),
            ]);
        }

        $set->status = BundleVocabularySet::STATUS_PENDING;
        $set->submitted_at = now();
        $set->approved_at = null;
        $set->rejected_at = null;
        $set->rejection_note = null;
        $set->approved_by = null;
        $set->save();

        return back()->with('success', trans('panel.bundle_vocabulary_submitted'));
    }

    public function approveBundleVocabularySet($id)
    {
        $user = Auth::user();
        /** @var User $user */

        if (!$user->canApproveBundleVocabulary()) {
            abort(403);
        }

        $set = BundleVocabularySet::query()->findOrFail($id);

        if ((int)$set->words_count < 1) {
            return back()->withErrors([
                'approve' => trans('panel.bundle_vocabulary_submit_requires_words'),
            ]);
        }

        $set->status = BundleVocabularySet::STATUS_APPROVED;
        $set->approved_by = $user->id;
        $set->approved_at = now();
        $set->rejected_at = null;
        $set->rejection_note = null;
        $set->save();

        return back()->with('success', trans('panel.bundle_vocabulary_approved'));
    }

    public function rejectBundleVocabularySet(Request $request, $id)
    {
        $user = Auth::user();
        /** @var User $user */

        if (!$user->canApproveBundleVocabulary()) {
            abort(403);
        }

        $request->validate([
            'rejection_note' => 'required|string|min:3|max:2000',
        ]);

        $set = BundleVocabularySet::query()->findOrFail($id);

        $set->status = BundleVocabularySet::STATUS_REJECTED;
        $set->approved_by = $user->id;
        $set->approved_at = null;
        $set->rejected_at = now();
        $set->rejection_note = $request->rejection_note;
        $set->save();

        return back()->with('success', trans('panel.bundle_vocabulary_rejected'));
    }



    /* =================================================================
     * Folder bộ từ vựng (teacher tự tạo, hiển thị ở tab Academic Word List)
     * ================================================================= */

    /** Folder của 1 người tạo, kèm số bộ từ đang nằm trong folder. */
    private function vocabularyFoldersOf(int $userId)
    {
        try {
            return VocabularyFolder::query()
                ->where('created_by', $userId)
                ->withCount('sets')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
        } catch (\Throwable $e) {
            // Chưa chạy migration
            return collect();
        }
    }

    private function findOwnedVocabularyFolder(int $ownerId, int $folderId): ?VocabularyFolder
    {
        if ($folderId < 1) {
            return null;
        }

        return VocabularyFolder::query()
            ->where('created_by', $ownerId)
            ->find($folderId);
    }

    private function validateVocabularyFolderRequest(Request $request): array
    {
        $data = $request->validate([
            'folder_name' => 'required|string|max:120',
            'folder_description' => 'nullable|string|max:500',
            'folder_level' => 'nullable|in:' . implode(',', VocabularyFolder::LEVELS),
            'folder_skill' => 'nullable|string|max:100',
            'folder_icon' => 'nullable|in:' . implode(',', array_keys(VocabularyFolder::ICONS)),
            'folder_sort_order' => 'nullable|integer|min:0|max:9999',
        ], [
            'folder_name.required' => 'Hãy nhập tên folder.',
            'folder_name.max' => 'Tên folder tối đa 120 ký tự.',
        ]);

        return [
            'name' => trim($data['folder_name']),
            'description' => isset($data['folder_description']) ? trim($data['folder_description']) : null,
            'level' => $data['folder_level'] ?? null,
            'skill' => isset($data['folder_skill']) ? trim($data['folder_skill']) : null,
            'icon' => VocabularyFolder::iconKey($data['folder_icon'] ?? null),
            'sort_order' => (int) ($data['folder_sort_order'] ?? 0),
        ];
    }

    public function storeVocabularyFolder(Request $request)
    {
        $user = Auth::user();

        if (!$user->canManageBundleVocabulary()) {
            abort(403);
        }

        $payload = $this->validateVocabularyFolderRequest($request);

        $duplicated = VocabularyFolder::query()
            ->where('created_by', $user->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($payload['name'])])
            ->exists();

        if ($duplicated) {
            return back()->withErrors(['folder_name' => 'Bạn đã có folder tên "' . $payload['name'] . '".'])->withInput();
        }

        VocabularyFolder::query()->create(array_merge($payload, ['created_by' => $user->id]));

        return back()->with('success', 'Đã tạo folder "' . $payload['name'] . '".');
    }

    public function updateVocabularyFolder(Request $request, $id)
    {
        $user = Auth::user();

        if (!$user->canManageBundleVocabulary()) {
            abort(403);
        }

        $folder = VocabularyFolder::query()->where('created_by', $user->id)->findOrFail($id);
        $payload = $this->validateVocabularyFolderRequest($request);

        $duplicated = VocabularyFolder::query()
            ->where('created_by', $user->id)
            ->where('id', '!=', $folder->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($payload['name'])])
            ->exists();

        if ($duplicated) {
            return back()->withErrors(['folder_name' => 'Bạn đã có folder tên "' . $payload['name'] . '".'])->withInput();
        }

        $folder->fill($payload)->save();

        return back()->with('success', 'Đã lưu folder "' . $folder->name . '".');
    }

    public function deleteVocabularyFolder($id)
    {
        $user = Auth::user();

        if (!$user->canManageBundleVocabulary()) {
            abort(403);
        }

        $folder = VocabularyFolder::query()->where('created_by', $user->id)->withCount('sets')->findOrFail($id);

        if ($folder->sets_count > 0) {
            return back()->withErrors([
                'folder_delete' => 'Folder "' . $folder->name . '" còn ' . $folder->sets_count . ' bộ từ. Hãy chuyển các bộ từ sang folder khác trước khi xoá.',
            ]);
        }

        $folder->delete();

        return back()->with('success', 'Đã xoá folder "' . $folder->name . '".');
    }

    private function getAvailableBundlesForVocabulary($user)
    {
        $query = Bundle::query()->select('id', 'slug', 'creator_id', 'teacher_id');

        if (!$user->canApproveBundleVocabulary()) {
            $organizationTeacherIds = [];
            if ($user->isOrganization()) {
                $organizationTeacherIds = $user->getOrganizationTeachers()->pluck('id')->toArray();
            }

            $query->where(function ($subQuery) use ($user, $organizationTeacherIds) {
                $subQuery->where('creator_id', $user->id)
                    ->orWhere('teacher_id', $user->id);

                if (!empty($organizationTeacherIds)) {
                    $subQuery->orWhereIn('teacher_id', $organizationTeacherIds);
                }
            });
        }

        return $query->orderByDesc('id')->get();
    }

    private function assertUserCanUploadToBundle($user, int $bundleId): void
    {
        if ($user->canApproveBundleVocabulary()) {
            return;
        }

        $allowedBundleIds = $this->getAvailableBundlesForVocabulary($user)->pluck('id')->toArray();

        if (!in_array($bundleId, $allowedBundleIds)) {
            abort(403);
        }
    }

    private function parseUploadedVocabularyFile(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $rows = [];

        if (in_array($extension, ['csv', 'txt'])) {
            $handle = fopen($file->getRealPath(), 'r');

            if ($handle !== false) {
                while (($row = fgetcsv($handle)) !== false) {
                    $rows[] = $row;
                }

                fclose($handle);
            }
        } else {
            $rows = $this->extractSpreadsheetRows($file);
        }

        if (empty($rows)) {
            return [];
        }

        [$columnMap, $startIndex] = $this->resolveVocabularyColumnMap($rows);

        $parsed = [];
        $sortOrder = 1;
        $seen = [];
        $this->lastSkippedDuplicates = 0;

        for ($i = $startIndex; $i < count($rows); $i++) {
            $row = $rows[$i];

            if (!is_array($row)) {
                continue;
            }

            $word = $this->cleanCellValue($row[$columnMap['word']] ?? null);

            if (empty($word)) {
                continue;
            }

            $partOfSpeech = $this->cleanCellValue($row[$columnMap['part_of_speech']] ?? null);
            $dedupeKey = $this->buildVocabularyDedupeKey($word, $partOfSpeech);

            if (isset($seen[$dedupeKey])) {
                $this->lastSkippedDuplicates++;
                continue;
            }

            $seen[$dedupeKey] = true;


            $definition = $this->cleanCellValue($row[$columnMap['definition']] ?? null);
            $translation = $this->cleanCellValue($row[$columnMap['translation']] ?? null);

            if (empty($definition)) {
                $definition = $translation;
            }

            if (empty($translation)) {
                $translation = $definition;
            }

            if (empty($translation)) {
                $translation = $this->translateToVietnamese($word);
            }

            $imageUrl = $this->sanitizeExternalUrl($row[$columnMap['image_url']] ?? null);
            $imageUrl = $imageUrl ? $this->convertGoogleDriveUrl($imageUrl, 'view') : null;
            if (empty($imageUrl)) {
                $imageUrl = $this->buildVocabularyIllustrationUrl($word);
            }

            $audioUrl = $this->sanitizeExternalUrl($row[$columnMap['audio_url']] ?? null);
            $audioUrl = $audioUrl ? $this->convertGoogleDriveUrl($audioUrl, 'audio') : null;

            $parsed[] = [
                'word' => $word,
                'part_of_speech' => $partOfSpeech,
                'pronunciation' => $this->cleanCellValue($row[$columnMap['pronunciation']] ?? null),
                'definition' => $definition,
                'translation_vi' => $translation,
                'audio_url' => $audioUrl,
                'collocation' => $this->cleanCellValue($row[$columnMap['collocation']] ?? null),
                'example' => $this->cleanCellValue($row[$columnMap['example']] ?? null),
                'image_url' => $imageUrl,
                'sort_order' => $sortOrder,
            ];

            $sortOrder++;
        }

        return $parsed;
    }

    private function buildVocabularyDedupeKey(string $word, ?string $partOfSpeech): string
    {
        $normalize = function (?string $value): string {
            $value = trim((string) $value);
            $value = preg_replace('/\s+/u', ' ', $value);
            return mb_strtolower($value);
        };

        return $normalize($word) . '|' . $normalize($partOfSpeech);
    }

    private function resolveVocabularyColumnMap(array $rows): array
    {
        $legacyDefaultMap = [
            'word' => 0,
            'definition' => 1,
            'translation' => 2,
            'example' => 3,
            'part_of_speech' => 4,
            'pronunciation' => 5,
            'image_url' => 6,
            'audio_url' => 7,
            'collocation' => 8,
        ];

        $newDefaultMap = [
            'word' => 0,
            'part_of_speech' => 1,
            'image_url' => 2,
            'translation' => 3,
            'pronunciation' => 4,
            'audio_url' => 5,
            'collocation' => 6,
            'example' => 7,
            'definition' => 3,
        ];

        $header = $rows[0] ?? [];
        if (!is_array($header)) {
            return [$legacyDefaultMap, 0];
        }

        $normalizedHeader = array_map([$this, 'normalizeVocabularyHeader'], $header);

        $aliases = [
            'word' => ['word', 'term', 'vocabulary', 'tu'],
            'part_of_speech' => ['part_of_speech', 'part_of_speech_pos', 'part_of_speech_word_type', 'part_of_speech_type', 'pos', 'word_type', 'type', 'loai_tu'],
            'image_url' => ['image', 'image_url', 'image_link', 'illustration', 'hinh_anh', 'hinh'],
            'translation' => ['translation', 'translation_vi', 'vietnamese', 'vi', 'nghia', 'meaning'],
            'definition' => ['definition', 'explanation', 'dinh_nghia'],
            'pronunciation' => ['pronunciation', 'ipa', 'phonetic', 'phien_am'],
            'audio_url' => ['audio', 'audio_url', 'audio_link', 'audio_hyperlink', 'sound', 'phat_am'],
            'collocation' => ['collocation', 'collocations', 'cum_tu'],
            'example' => ['example', 'sample', 'example_sentence', 'vi_du'],
        ];

        $columnCount = count($header);
        $resolvedMap = $columnCount >= 8 ? $newDefaultMap : $legacyDefaultMap;
        $hasHeader = false;
        $matchedHeaderColumns = 0;

        foreach ($aliases as $key => $possibleNames) {
            foreach ($possibleNames as $name) {
                $index = array_search($name, $normalizedHeader, true);
                if ($index !== false) {
                    $resolvedMap[$key] = $index;
                    $matchedHeaderColumns++;
                    break;
                }
            }
        }

        if ($matchedHeaderColumns >= 2) {
            $hasHeader = true;
        }

        return [$resolvedMap, $hasHeader ? 1 : 0];
    }

    private function normalizeVocabularyHeader($value): string
    {
        $normalized = trim((string) $value);
        $normalized = preg_replace('/^[\x{FEFF}\x{200B}\x{2060}]+/u', '', $normalized);
        $normalized = mb_strtolower($normalized);
        $normalized = Str::ascii($normalized);
        $normalized = $this->replaceVietnameseAccents($normalized);
        $normalized = preg_replace('/[^a-z0-9]+/', '_', $normalized);

        return trim((string) $normalized, '_');
    }

    private function replaceVietnameseAccents(string $value): string
    {
        return strtr($value, [
            'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a',
            'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a',
            'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
            'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e',
            'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
            'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o',
            'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o',
            'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u',
            'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
            'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
            'đ' => 'd',
        ]);
    }

    private function extractSpreadsheetRows(UploadedFile $file): array
    {
        try {
            // $spreadsheet = IOFactory::load($file->getRealPath());
            // $sheet = $spreadsheet->getSheet(0);
            $spreadsheet = IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getSheet(0);
            $xmlHyperlinks = $this->extractAllHyperlinksFromXml($file->getRealPath(), 0);
            \Log::info('XML Hyperlinks extracted', ['count' => count($xmlHyperlinks), 'sample' => array_slice($xmlHyperlinks, 0, 5, true)]);

            $highestRow = (int) $sheet->getHighestDataRow();
            $highestColumnIndex = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

            $rows = [];

            for ($rowIndex = 1; $rowIndex <= $highestRow; $rowIndex++) {
                $rowValues = [];
                $hasValue = false;

                for ($columnIndex = 1; $columnIndex <= $highestColumnIndex; $columnIndex++) {
                    $coordinate = Coordinate::stringFromColumnIndex($columnIndex) . $rowIndex;
                    $cell = $sheet->getCell($coordinate);

                    $value = $cell->getFormattedValue();
                    if (in_array(Coordinate::stringFromColumnIndex($columnIndex), ['C', 'F'])) {
                        \Log::info('Cell debug', [
                            'coordinate' => Coordinate::stringFromColumnIndex($columnIndex) . $rowIndex,
                            'formatted_value' => $cell->getFormattedValue(),
                            'raw_value' => $cell->getValue(),
                            'raw_value_type' => gettype($cell->getValue()),
                            'is_richtext' => ($cell->getValue() instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText),
                        ]);
                    }
                    $hyperlink = $this->extractSpreadsheetCellHyperlink($cell, $xmlHyperlinks);

                    if (!empty($hyperlink)) {
                        $value = $hyperlink;
                    } else {
                        // Try to extract URL from =HYPERLINK() formula directly
                        $rawValue = $cell->getValue();
                        if (is_string($rawValue) && stripos($rawValue, '=HYPERLINK(') === 0) {
                            if (preg_match('/=HYPERLINK\s*\(\s*["\']([^"\']+)["\']/i', $rawValue, $m)) {
                                $value = trim($m[1]);
                            }
                        }
                    }

                    if (!empty($hyperlink)) {
                        $value = $hyperlink;
                    }

                    if (!$hasValue && trim((string) $value) !== '') {
                        $hasValue = true;
                    }

                    $rowValues[] = $value;
                }

                if ($hasValue) {
                    $rows[] = $rowValues;
                }
            }

            return $rows;
        } catch (\Throwable $e) {
            Log::warning('Spreadsheet hyperlink parsing failed, fallback to toArray', [
                'file' => $file->getClientOriginalName(),
                'message' => $e->getMessage(),
            ]);

            $sheets = Excel::toArray([], $file);

            return $sheets[0] ?? [];
        }
    }

    private function extractSpreadsheetCellHyperlink($cell, array $xmlHyperlinks = []): ?string
    {
        // First: try XML hyperlinks map (most reliable for Google Sheets exports)
        $coordinate = $cell->getCoordinate();
        \Log::info('Hyperlink lookup', [
            'coordinate' => $coordinate,
            'found_in_xml' => isset($xmlHyperlinks[$coordinate]),
            'xml_value' => $xmlHyperlinks[$coordinate] ?? 'NOT_FOUND',
        ]);
        if (!empty($xmlHyperlinks[$coordinate])) {
            return trim((string) $xmlHyperlinks[$coordinate]);
        }

        // Fallback: PhpSpreadsheet native cell hyperlink
        try {
            $hyperlink = $cell->getHyperlink();
            if (!empty($hyperlink) && !empty($hyperlink->getUrl())) {
                return trim((string) $hyperlink->getUrl());
            }
        } catch (\Throwable $e) {
            // Ignore and continue with formula parsing.
        }

        $rawValue = $cell->getValue();
        if (!is_string($rawValue)) {
            return null;
        }

        $formula = trim($rawValue);
        if (!str_starts_with(strtoupper($formula), '=HYPERLINK(')) {
            return null;
        }

        if (preg_match('/^=HYPERLINK\(\s*"([^"]+)"\s*[;,]/i', $formula, $matches)) {
            return trim((string) $matches[1]);
        }

        if (preg_match('/^=HYPERLINK\(\s*\'([^\']+)\'\s*[;,]/i', $formula, $matches)) {
            return trim((string) $matches[1]);
        }

        return null;
    }

    private function extractAllHyperlinksFromXml(string $filePath, int $sheetIndex = 0): array
    {
        $hyperlinks = [];

        try {
            $zip = new \ZipArchive();
            if ($zip->open($filePath) !== true) {
                return $hyperlinks;
            }

            // Find the sheet XML file
            $sheetFile = "xl/worksheets/sheet" . ($sheetIndex + 1) . ".xml";
            $relsFile  = "xl/worksheets/_rels/sheet" . ($sheetIndex + 1) . ".xml.rels";

            $sheetXml = $zip->getFromName($sheetFile);
            $relsXml  = $zip->getFromName($relsFile);
            $zip->close();

            if (!$sheetXml || !$relsXml) {
                return $hyperlinks;
            }

            // Parse relationships: map rId => URL
            $relsDoc = new \DOMDocument();
            @$relsDoc->loadXML($relsXml);
            $relationships = [];
            foreach ($relsDoc->getElementsByTagName('Relationship') as $rel) {
                $id     = $rel->getAttribute('Id');
                $target = $rel->getAttribute('Target');
                $type   = $rel->getAttribute('Type');
                if (str_contains($type, 'hyperlink')) {
                    $relationships[$id] = $target;
                }
            }

            if (empty($relationships)) {
                return $hyperlinks;
            }

            // Parse sheet XML: find <hyperlink> elements and map cell ref => URL
            $sheetDoc = new \DOMDocument();
            @$sheetDoc->loadXML($sheetXml);
            $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            $rNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

            foreach ($sheetDoc->getElementsByTagNameNS($ns, 'hyperlink') as $hl) {
                $ref = $hl->getAttribute('ref');
                $rId = $hl->getAttributeNS($rNs, 'id');

                if ($ref && $rId && isset($relationships[$rId])) {
                    // ref có thể là range vd "F2:F2", lấy ô đầu tiên
                    $cell = explode(':', $ref)[0];
                    $hyperlinks[$cell] = $relationships[$rId];
                }
            }

        } catch (\Throwable $e) {
            // Silently fail, return empty array
        }

        return $hyperlinks;
    }

    private function sanitizeExternalUrl($value): ?string
    {
        $cleaned = $this->cleanCellValue($value);
        if (empty($cleaned)) {
            return null;
        }

        $cleaned = trim($cleaned, " \t\n\r\0\x0B\"'");

        if (preg_match('/^=HYPERLINK\("([^\"]+)"/i', $cleaned, $matches)) {
            $cleaned = trim($matches[1]);
        }

        if (preg_match('/^=HYPERLINK\(\s*\'([^\']+)\'\s*[;,]/i', $cleaned, $matches)) {
            $cleaned = trim($matches[1]);
        }

        if (str_starts_with($cleaned, '//')) {
            $cleaned = 'https:' . $cleaned;
        }

        $cleaned = str_replace(' ', '%20', $cleaned);

        if (!preg_match('/^https?:\/\//i', $cleaned)) {
            return null;
        }

        return filter_var($cleaned, FILTER_VALIDATE_URL) ? $cleaned : null;
    }

    private function cleanCellValue($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $cleaned = trim(strip_tags((string)$value));

        return $cleaned === '' ? null : $cleaned;
    }

    private function translateToVietnamese(string $text): string
    {
        static $translator = null;
        static $cache = [];

        $cacheKey = mb_strtolower(trim($text));
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        $translated = $text;

        try {
            if ($translator === null) {
                $translator = new GoogleTranslate();
                $translator->setSource('en');
                $translator->setTarget('vi');
            }

            $result = trim((string)$translator->translate($text));
            if (!empty($result)) {
                $translated = $result;
            }
        } catch (\Throwable $e) {
            Log::warning('Vocabulary translation fallback used', [
                'text' => $text,
                'message' => $e->getMessage(),
            ]);
        }

        $cache[$cacheKey] = $translated;

        return $translated;
    }

    private function buildVocabularyIllustrationUrl(string $word): string
    {
        $safeWord = urlencode(mb_strtolower(trim($word)));

        return "https://loremflickr.com/640/420/{$safeWord}?lock=" . abs(crc32($word));
    }

    private function replaceVocabularySetWords(BundleVocabularySet $set, array $parsedWords): void
    {
        BundleVocabularyWord::query()->where('vocabulary_set_id', $set->id)->delete();

        $now = now();
        $rows = [];

        foreach ($parsedWords as $word) {
            $rows[] = [
                'vocabulary_set_id' => $set->id,
                'word' => $word['word'],
                'part_of_speech' => $word['part_of_speech'] ?? null,
                'pronunciation' => $word['pronunciation'] ?? null,
                'definition' => $word['definition'] ?? null,
                'translation_vi' => $word['translation_vi'] ?? null,
                'audio_url' => $word['audio_url'] ?? null,
                'collocation' => $word['collocation'] ?? null,
                'example' => $word['example'] ?? null,
                'image_url' => $word['image_url'] ?? null,
                'sort_order' => $word['sort_order'] ?? 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            BundleVocabularyWord::query()->insert($chunk);
        }

        $set->words_count = count($rows);
        $set->save();
    }
    private function convertGoogleDriveUrl(string $url, string $type = 'view'): string
    {
        // Match Google Drive file URL patterns
        if (preg_match('/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/', $url, $matches)) {
            $fileId = $matches[1];
            if ($type === 'audio') {
                return "https://drive.google.com/uc?export=download&id={$fileId}";
            }
            return "https://drive.google.com/uc?export=view&id={$fileId}";
        }
        return $url;
    }

    private function resolvePreferredWordListForStudent($user): array
    {
        $approvedSets = $this->getApprovedBundleVocabularySetsForUser($user);

        if ($approvedSets->isNotEmpty()) {
            $bundleWordList = $this->syncBundleVocabularyFlashcardsForUser($user, $approvedSets);

            if (!empty($bundleWordList)) {
                return [
                    'source' => 'bundle',
                    'wordList' => $bundleWordList,
                    'bundleSetIds' => $approvedSets->pluck('id')->toArray(),
                ];
            }
        }

        $myWordList = $this->getOrCreatePersonalWordList($user);

        return [
            'source' => 'my',
            'wordList' => $myWordList,
            'bundleSetIds' => [],
        ];
    }

    private function getApprovedBundleVocabularySetsForUser($user)
    {
        $bundleIds = $user->getPurchasedBundlesIds();

        if (empty($bundleIds)) {
            return collect();
        }

        // Bộ từ vựng nằm trong combo khóa học học viên đã mua (Manager chọn, có thể thuộc khóa khác)
        $comboSetIds = app(\App\Services\Bundle\ComboService::class)->vocabularySetIdsForUser($user, $bundleIds);

        return BundleVocabularySet::query()
            ->approved()
            ->where(function ($query) use ($bundleIds, $comboSetIds) {
                $query->whereIn('bundle_id', $bundleIds);

                if (!empty($comboSetIds)) {
                    $query->orWhereIn('id', $comboSetIds);
                }
            })
            ->orderByDesc('approved_at')
            ->orderByDesc('id')
            ->get();
    }

    private function syncBundleVocabularyFlashcardsForUser($user, $approvedSets)
    {
        $setIds = $approvedSets->pluck('id')->toArray();
        if (empty($setIds)) {
            return null;
        }

        $words = BundleVocabularyWord::query()
            ->whereIn('vocabulary_set_id', $setIds)
            ->orderBy('vocabulary_set_id')
            ->orderBy('sort_order')
            ->get();

        if ($words->isEmpty()) {
            return null;
        }

        $bundleWordList = WordList::query()->firstOrCreate(
            [
                'user_id' => $user->id,
                'category' => 'bundle_auto',
                'name' => 'Bundle Vocabulary',
            ],
            [
                'description' => 'Vocabulary synced from approved bundles',
                'is_public' => false,
                'word_count' => 0,
            ]
        );

        $bundleTitleById = [];
        $bundles = Bundle::query()
            ->whereIn('id', $approvedSets->pluck('bundle_id')->toArray())
            ->get(['id', 'slug']);

        foreach ($bundles as $bundle) {
            $bundleTitleById[$bundle->id] = $bundle->title ?: $bundle->slug;
        }

        $bundleTitles = [];
        foreach ($approvedSets as $set) {
            if (!empty($bundleTitleById[$set->bundle_id])) {
                $bundleTitles[] = $bundleTitleById[$set->bundle_id];
            }
        }
        $bundleTitles = array_unique($bundleTitles);

        if (!empty($bundleTitles)) {
            $bundleWordList->description = trans('panel.bundle_vocabulary_auto_description', [
                'bundles' => implode(', ', $bundleTitles),
            ]);
        }

        $syncData = [];
        $order = 1;

        foreach ($words as $word) {
            $flashcard = Flashcard::query()->updateOrCreate(
                [
                    'user_id'                   => $user->id,
                    'source'                    => 'bundle',
                    'bundle_vocabulary_word_id' => $word->id,
                ],
                [
                    'vocabulary_set_id' => $word->vocabulary_set_id,
                    'word'              => $word->word,
                    'part_of_speech'    => $word->part_of_speech,
                    'pronunciation'     => $word->pronunciation,
                    'definition'        => $word->definition ?: ($word->translation_vi ?: $word->word),
                    'example'           => $word->example,
                    'translation'       => $word->translation_vi,
                ],
                [
                    'pronunciation' => $word->pronunciation,
                    'definition' => $word->definition ?: ($word->translation_vi ?: $word->word),
                    'example' => $word->example,
                    'translation' => $word->translation_vi,
                ]
            );

            $syncData[$flashcard->id] = ['order' => $order];
            $order++;
        }

        $bundleWordList->flashcards()->sync($syncData);
        $bundleWordList->updateWordCount();
        $bundleWordList->save();

        return $bundleWordList->load('flashcards');
    }

    private function appendSkippedDuplicatesNote(string $message): string
    {
        if ($this->lastSkippedDuplicates < 1) {
            return $message;
        }

        return $message . ' (Đã bỏ qua ' . $this->lastSkippedDuplicates . ' dòng trùng lặp.)';
    }

    private const BUNDLE_WORDS_PER_PAGE = 100;
 
    /**
     * Thêm 1 từ mới vào bộ từ vựng (AJAX).
     * Không thay đổi trạng thái duyệt của bộ.
     */
    public function storeBundleVocabularyWord(Request $request, $id)
    {
        $user = Auth::user();
        $set  = $this->findEditableBundleVocabularySet($user, $id);
 
        $payload = $this->buildBundleVocabularyWordPayload($request);
        $this->assertBundleWordNotDuplicated($set, $payload);
 
        $word = DB::transaction(function () use ($set, $payload) {
            $maxOrder = (int) BundleVocabularyWord::query()
                ->where('vocabulary_set_id', $set->id)
                ->max('sort_order');
 
            $word = new BundleVocabularyWord();
            $word->forceFill(array_merge($payload, [
                'vocabulary_set_id' => $set->id,
                'sort_order'        => $maxOrder + 1,
            ]))->save();
 
            return $word;
        });
 
        $wordsCount = $this->refreshBundleVocabularySetWordCount($set);
 
        // Flashcard của học viên cho từ mới sẽ tự được tạo khi học viên mở bộ
        // (buildBundleVocabularyFlashcardsForSet / syncBundleVocabularyFlashcardsForUser).
 
        return response()->json([
            'success'     => true,
            'message'     => 'Đã thêm từ "' . $word->word . '".',
            'data'        => $this->formatBundleVocabularyWord($word),
            'words_count' => $wordsCount,
            'last_page'   => max(1, (int) ceil($wordsCount / self::BUNDLE_WORDS_PER_PAGE)),
        ]);
    }
 
    /**
     * Sửa nội dung 1 từ trong bộ (AJAX).
     * Cập nhật tại chỗ (giữ nguyên ID) nên tiến độ học của học viên được giữ lại.
     */
    public function updateBundleVocabularyWord(Request $request, $id, $wordId)
    {
        $user = Auth::user();
        $set  = $this->findEditableBundleVocabularySet($user, $id);
        $word = $this->findBundleVocabularyWordInSet($set, $wordId);
 
        $payload = $this->buildBundleVocabularyWordPayload($request);
        $this->assertBundleWordNotDuplicated($set, $payload, $word->id);
 
        DB::transaction(function () use ($word, $payload) {
            $word->forceFill($payload)->save();
            $this->syncStudentFlashcardsForBundleWord($word);
        });
 
        return response()->json([
            'success' => true,
            'message' => 'Đã lưu thay đổi cho từ "' . $word->word . '".',
            'data'    => $this->formatBundleVocabularyWord($word->fresh()),
        ]);
    }
 
    /**
     * Xoá 1 từ khỏi bộ (AJAX).
     * Đồng thời dọn flashcard + tiến độ học của học viên gắn với từ đó.
     */
    public function deleteBundleVocabularyWord($id, $wordId)
    {
        $user = Auth::user();
        $set  = $this->findEditableBundleVocabularySet($user, $id);
        $word = $this->findBundleVocabularyWordInSet($set, $wordId);
 
        $currentCount = BundleVocabularyWord::query()
            ->where('vocabulary_set_id', $set->id)
            ->count();
 
        if ($currentCount <= 1) {
            return response()->json([
                'success' => false,
                'message' => 'Bộ từ vựng phải còn ít nhất 1 từ. Hãy thêm từ khác trước khi xoá từ này.',
            ], 422);
        }
 
        $deletedWord = $word->word;
 
        DB::transaction(function () use ($word) {
            $flashcardIds = Flashcard::query()
                ->where('source', 'bundle')
                ->where('bundle_vocabulary_word_id', $word->id)
                ->pluck('id');
 
            if ($flashcardIds->isNotEmpty()) {
                $affectedWordListIds = DB::table('flashcard_word_list')
                    ->whereIn('flashcard_id', $flashcardIds)
                    ->pluck('word_list_id')
                    ->unique()
                    ->values();
 
                DB::table('flashcard_word_list')->whereIn('flashcard_id', $flashcardIds)->delete();
                UserWordProgress::query()->whereIn('flashcard_id', $flashcardIds)->delete();
                Flashcard::query()->whereIn('id', $flashcardIds)->delete();
 
                if ($affectedWordListIds->isNotEmpty()) {
                    WordList::query()->whereIn('id', $affectedWordListIds)->get()->each->updateWordCount();
                }
            }
 
            $word->delete();
        });
 
        $wordsCount = $this->refreshBundleVocabularySetWordCount($set);
 
        return response()->json([
            'success'     => true,
            'message'     => 'Đã xoá từ "' . $deletedWord . '".',
            'words_count' => $wordsCount,
        ]);
    }
 
    /* ─────────────────────────── Helpers ─────────────────────────── */
 
    /**
     * Bộ từ vựng mà user được phép sửa: người tạo bộ, hoặc người có quyền duyệt.
     */
    private function findEditableBundleVocabularySet($user, $setId): BundleVocabularySet
    {
        if (!$user->canManageBundleVocabulary()) {
            abort(403);
        }
 
        $set = BundleVocabularySet::query()->findOrFail($setId);
 
        if (!$user->canApproveBundleVocabulary() && (int) $set->created_by !== (int) $user->id) {
            abort(403);
        }
 
        return $set;
    }
 
    private function findBundleVocabularyWordInSet(BundleVocabularySet $set, $wordId): BundleVocabularyWord
    {
        return BundleVocabularyWord::query()
            ->where('vocabulary_set_id', $set->id)
            ->findOrFail($wordId);
    }
 
    /**
     * Validate + chuẩn hoá dữ liệu 1 từ, dùng chung quy tắc với lúc upload file.
     */
    private function buildBundleVocabularyWordPayload(Request $request): array
    {
        $data = $request->validate([
            'word'           => 'required|string|max:255',
            'part_of_speech' => 'nullable|string|max:50',
            'pronunciation'  => 'nullable|string|max:255',
            'definition'     => 'nullable|string|max:5000',
            'translation_vi' => 'nullable|string|max:5000',
            'collocation'    => 'nullable|string|max:5000',
            'example'        => 'nullable|string|max:5000',
            'audio_url'      => 'nullable|url|max:2048',
            'image_url'      => 'nullable|url|max:2048',
        ], [], [
            'word'           => 'Từ vựng',
            'part_of_speech' => 'Loại từ',
            'pronunciation'  => 'Phiên âm',
            'definition'     => 'Định nghĩa',
            'translation_vi' => 'Nghĩa tiếng Việt',
            'collocation'    => 'Collocation',
            'example'        => 'Ví dụ',
            'audio_url'      => 'Link audio',
            'image_url'      => 'Link hình ảnh',
        ]);
 
        $word = $this->cleanCellValue($data['word']);
 
        if (empty($word)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'word' => 'Từ vựng không hợp lệ.',
            ]);
        }
 
        $definition  = $this->cleanCellValue($data['definition'] ?? null);
        $translation = $this->cleanCellValue($data['translation_vi'] ?? null);
 
        // Giống logic upload: thiếu cái nào thì lấy cái còn lại, thiếu cả hai thì tự dịch
        if (empty($definition)) {
            $definition = $translation;
        }
        if (empty($translation)) {
            $translation = $definition;
        }
        if (empty($translation)) {
            $translation = $this->translateToVietnamese($word);
        }
 
        $urlErrors = [];
        $audioUrl  = $this->normalizeBundleWordUrl($data['audio_url'] ?? null, 'audio', 'audio_url', $urlErrors);
        $imageUrl  = $this->normalizeBundleWordUrl($data['image_url'] ?? null, 'view', 'image_url', $urlErrors);
 
        if (!empty($urlErrors)) {
            throw \Illuminate\Validation\ValidationException::withMessages($urlErrors);
        }
 
        return [
            'word'           => $word,
            'part_of_speech' => $this->cleanCellValue($data['part_of_speech'] ?? null),
            'pronunciation'  => $this->cleanCellValue($data['pronunciation'] ?? null),
            'definition'     => $definition,
            'translation_vi' => $translation,
            'collocation'    => $this->cleanCellValue($data['collocation'] ?? null),
            'example'        => $this->cleanCellValue($data['example'] ?? null),
            'audio_url'      => $audioUrl,
            'image_url'      => $imageUrl,
        ];
    }
 
    private function normalizeBundleWordUrl(?string $raw, string $driveType, string $field, array &$errors): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }
 
        $url = $this->sanitizeExternalUrl($raw);
 
        if (empty($url)) {
            $errors[$field] = 'Link phải bắt đầu bằng http:// hoặc https://';
            return null;
        }
 
        return $this->convertGoogleDriveUrl($url, $driveType);
    }
 
    /**
     * Không cho trùng cặp (word + part_of_speech) trong cùng một bộ,
     * dùng cùng key chuẩn hoá với lúc upload file.
     */
    private function assertBundleWordNotDuplicated(BundleVocabularySet $set, array $payload, ?int $ignoreWordId = null): void
    {
        $key = $this->buildVocabularyDedupeKey($payload['word'], $payload['part_of_speech']);
 
        $isDuplicated = BundleVocabularyWord::query()
            ->where('vocabulary_set_id', $set->id)
            ->when($ignoreWordId, fn ($query) => $query->where('id', '!=', $ignoreWordId))
            ->get(['word', 'part_of_speech'])
            ->contains(fn ($existing) => $this->buildVocabularyDedupeKey($existing->word, $existing->part_of_speech) === $key);
 
        if ($isDuplicated) {
            $label = $payload['word'] . (!empty($payload['part_of_speech']) ? ' (' . $payload['part_of_speech'] . ')' : '');
 
            throw \Illuminate\Validation\ValidationException::withMessages([
                'word' => 'Từ "' . $label . '" đã có trong bộ này.',
            ]);
        }
    }
 
    /**
     * Cập nhật ngay flashcard của mọi học viên đang học từ này,
     * để nội dung mới hiển thị tức thì ở My Word List, luyện tập, sidebar...
     */
    private function syncStudentFlashcardsForBundleWord(BundleVocabularyWord $word): void
    {
        Flashcard::query()
            ->where('source', 'bundle')
            ->where('bundle_vocabulary_word_id', $word->id)
            ->update([
                'word'           => $word->word,
                'part_of_speech' => $word->part_of_speech,
                'pronunciation'  => $word->pronunciation,
                'definition'     => $word->definition ?: ($word->translation_vi ?: $word->word),
                'example'        => $word->example,
                'translation'    => $word->translation_vi,
                'updated_at'     => now(),
            ]);
    }
 
    private function refreshBundleVocabularySetWordCount(BundleVocabularySet $set): int
    {
        $count = BundleVocabularyWord::query()
            ->where('vocabulary_set_id', $set->id)
            ->count();
 
        // Chỉ cập nhật số từ, KHÔNG động vào status / approved_at
        $set->words_count = $count;
        $set->save();
 
        return $count;
    }
 
    private function formatBundleVocabularyWord(BundleVocabularyWord $word): array
    {
        return $word->only([
            'id', 'sort_order', 'word', 'part_of_speech', 'pronunciation',
            'definition', 'translation_vi', 'collocation', 'example',
            'audio_url', 'image_url',
        ]);
    }
}