<?php

namespace App\Services\AI;

use App\Models\Chat;
use App\Models\KnowledgeItem;
use App\Models\MessageTag;
use App\Models\User;
use App\Services\AiDatabaseService;
use App\Services\KnowledgeBaseService;
use App\Services\MessageEnrichmentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Carbon;

class AIAgentService
{
    private array $conversationContext = [];
    private array $availableTools = [];

    private const ALL_INTENTS = [
        'statistik_wilayah', 'sentiment_query', 'kontak_query', 'pesan_query',
        'response_time', 'eskalasi', 'audio_stats',
        'laporan_perbandingan', 'faq_query', 'phone_lookup', 'date_range',
        'top_kontak', 'greetings', 'help', 'info_umum', 'pertanyaan_umum',
        'permintaan_tak_wajar', 'keluhan', 'saran', 'lainnya',
        'enriched_search', 'group_data', 'knowledge_query', 'cross_analysis',
    ];

    public function __construct(
        private readonly AIProviderManager $ai,
        private readonly AiDatabaseService $dbContext,
        private readonly ?MessageEnrichmentService $enricher = null,
        private readonly ?KnowledgeBaseService $kb = null,
    ) {
        $this->initializeTools();
    }

    private function initializeTools(): void
    {
        $this->availableTools['query_knowledge'] = [
            'name' => 'query_knowledge',
            'description' => 'Cari pengetahuan BPS, statistik, publikasi, layanan berdasarkan kata kunci',
            'parameters' => ['query' => 'string - kata kunci pencarian'],
        ];

        $this->availableTools['get_chat_history'] = [
            'name' => 'get_chat_history',
            'description' => 'Ambil riwayat chat kontak untuk memahami konteks',
            'parameters' => ['contact_number' => 'string - nomor WhatsApp', 'limit' => 'int - jumlah pesan (default 5)'],
        ];

        $this->availableTools['get_region_stats'] = [
            'name' => 'get_region_stats',
            'description' => 'Ambil statistik chat per wilayah (Bangka Barat, Bangka Tengah, Belitung, dll)',
            'parameters' => ['region' => 'string - nama wilayah (opsional)', 'period' => 'string - periode (opsional)'],
        ];

        $this->availableTools['get_all_regions'] = [
            'name' => 'get_all_regions',
            'description' => 'Dapatkan daftar seluruh wilayah yang tersedia di sistem',
            'parameters' => [],
        ];

        $this->availableTools['get_sentiment_data'] = [
            'name' => 'get_sentiment_data',
            'description' => 'Ambil data sentimen (positif/negatif/netral) dari chat',
            'parameters' => ['sentiment' => 'string - positif/negatif/netral', 'region' => 'string - wilayah (opsional)'],
        ];

        $this->availableTools['get_contacts'] = [
            'name' => 'get_contacts',
            'description' => 'Cari kontak berdasarkan kriteria',
            'parameters' => ['region' => 'string - wilayah', 'limit' => 'int - jumlah'],
        ];

        $this->availableTools['get_faq'] = [
            'name' => 'get_faq',
            'description' => 'Ambil FAQ / pertanyaan berulang',
            'parameters' => ['limit' => 'int - jumlah (default 5)'],
        ];

        $this->availableTools['get_audio_stats'] = [
            'name' => 'get_audio_stats',
            'description' => 'Statistik pesan suara/audio',
            'parameters' => ['region' => 'string - wilayah (opsional)'],
        ];

        $this->availableTools['get_response_time'] = [
            'name' => 'get_response_time',
            'description' => 'Statistik waktu respon petugas',
            'parameters' => ['region' => 'string - wilayah (opsional)'],
        ];

        $this->availableTools['get_escalation_data'] = [
            'name' => 'get_escalation_data',
            'description' => 'Data eskalasi/handover chat ke petugas',
            'parameters' => ['region' => 'string - wilayah (opsional)'],
        ];

        $this->availableTools['get_perbandingan'] = [
            'name' => 'get_perbandingan',
            'description' => 'Perbandingan statistik bulan ini vs bulan lalu',
            'parameters' => ['region' => 'string - wilayah (opsional)'],
        ];

        $this->availableTools['get_phone_detail'] = [
            'name' => 'get_phone_detail',
            'description' => 'Detail lengkap nomor telepon',
            'parameters' => ['phone' => 'string - nomor telepon (62...)'],
        ];

        $this->availableTools['enriched_search'] = [
            'name' => 'enriched_search',
            'description' => 'Cari data chat lengkap dengan filter intent, urgensi, sentimen, wilayah, topik, nomor, dan kata kunci',
            'parameters' => [
                'query' => 'string - kata kunci',
                'intent_category' => 'string - permintaan_data/konsultasi_statistik/keluhan/informasi_umum/administrasi/lainnya',
                'urgency' => 'string - rendah/sedang/tinggi/darurat',
                'sentiment' => 'string - positif/netral/negatif',
                'wilayah' => 'string - nama wilayah',
                'contact_number' => 'string - nomor telepon',
                'limit' => 'int - maksimal hasil',
            ],
        ];

        $this->availableTools['group_by_dimension'] = [
            'name' => 'group_by_dimension',
            'description' => 'Kelompokkan data chat berdasarkan dimensi tertentu (wilayah, intent, sentimen, urgensi, topik)',
            'parameters' => [
                'dimension' => 'string - wilayah/intent/sentimen/urgensi/topik',
                'filter' => 'string - filter tambahan (opsional)',
            ],
        ];

        $this->availableTools['get_knowledge_base'] = [
            'name' => 'get_knowledge_base',
            'description' => 'Cari knowledge base (Q&A yang sudah dipelajari AI dari chat sebelumnya)',
            'parameters' => [
                'query' => 'string - kata kunci pertanyaan',
                'category' => 'string - kategori (opsional)',
                'wilayah' => 'string - wilayah (opsional)',
                'limit' => 'int - jumlah hasil',
            ],
        ];

        $this->availableTools['cross_analyze'] = [
            'name' => 'cross_analyze',
            'description' => 'Analisis lintas dimensi: hubungan antara intent, sentimen, wilayah, dan urgensi',
            'parameters' => [
                'dimensions' => 'string - dimensi yang dianalisis (contoh: intent+wilayah, sentimen+urgensi)',
                'wilayah' => 'string - filter wilayah (opsional)',
            ],
        ];
    }

    public function process(string $message, array $context = []): array
    {
        $contactNumber = $context['contact_number'] ?? null;
        $wilayah = $context['wilayah'] ?? null;
        $user = $context['user'] ?? null;

        $this->loadConversationContext($contactNumber);

        $this->conversationContext[] = [
            'role' => 'user',
            'content' => $message,
        ];

        $reasoning = [];
        $toolsUsed = [];
        $maxSteps = config('ai.agent.reasoning.max_steps', 5);

        $reasoning[] = ['step' => 1, 'action' => 'analyze_intent'];
        $intentAnalysis = $this->analyzeIntentDeep($message, $context);
        $intent = $intentAnalysis['intent'];
        $reasoning[] = ['step' => 1, 'result' => $intentAnalysis];

        $reasoning[] = ['step' => 2, 'action' => 'select_tools'];
        $toolsToUse = $this->selectToolsDynamic($message, $intent, $context);
        $reasoning[] = ['step' => 2, 'result' => $toolsToUse];

        $toolResults = [];
        foreach ($toolsToUse as $toolName) {
            $reasoning[] = ['step' => 3, 'action' => "execute_tool:{$toolName}"];

            try {
                $result = $this->executeTool($toolName, [
                    'message' => $message,
                    'wilayah' => $wilayah,
                    'contact_number' => $contactNumber,
                    'user' => $user,
                ]);

                $toolResults[$toolName] = $result;
                $toolsUsed[] = $toolName;
                $reasoning[] = ['step' => 3, 'result' => "success:{$toolName}"];
            } catch (\Throwable $e) {
                Log::warning("Tool execution failed: {$toolName}", ['error' => $e->getMessage()]);
                $reasoning[] = ['step' => 3, 'result' => "failed:{$toolName}"];
            }
        }

        $reasoning[] = ['step' => 4, 'action' => 'generate_response'];
        $agentOutput = $this->generateResponseSmart($message, $toolResults, $context, $intent);
        $response = $agentOutput['response'] ?? '';
        $confidence = $agentOutput['confidence'] ?? 0.0;
        $reasoning[] = ['step' => 4, 'result' => 'response_generated', 'confidence' => $confidence];

        $this->conversationContext[] = [
            'role' => 'assistant',
            'content' => $response,
        ];
        $this->saveConversationContext($contactNumber);

        return [
            'response' => $response,
            'confidence' => $confidence,
            'reasoning' => $reasoning,
            'tools_used' => $toolsUsed,
            'intent' => $intent,
        ];
    }

    private function analyzeIntentDeep(string $message, array $context = []): array
    {
        $msg = mb_strtolower(trim($message));
        $detected = $this->detectIntentByKeywords($msg);

        if ($detected !== 'lainnya') {
            return [
                'intent' => $detected,
                'method' => 'keyword',
                'confidence' => 0.7,
            ];
        }

        $userRole = $context['role'] ?? 'petugas';
        $wilayah = $context['wilayah'] ?? 'BPS';

        $intentList = implode(', ', self::ALL_INTENTS);
        $prompt = "Anda adalah asisten AI untuk {$userRole} {$wilayah}.\n"
            . "Analisis INTENT dari pesan user berikut.\n\n"
            . "Intent yang tersedia: {$intentList}\n\n"
            . "Pilih SATU intent yang PALING sesuai.\n"
            . "Jika pesan tidak masuk akal atau di luar konteks, pilih 'info_umum'.\n"
            . "Jika pesan meminta sesuatu yang tidak mungkin/tidak wajar, pilih 'permintaan_tak_wajar'.\n"
            . "Jawab HANYA dengan nama intent, tanpa format lain.\n\n"
            . "Pesan: \"{$message}\"\n\nIntent:";

        try {
            $result = $this->ai->generate($prompt, ['max_tokens' => 20]);
            $intent = strtolower(trim($result));

            if (in_array($intent, self::ALL_INTENTS)) {
                return [
                    'intent' => $intent,
                    'method' => 'ai',
                    'confidence' => 0.85,
                ];
            }

            foreach (self::ALL_INTENTS as $valid) {
                if (str_contains($intent, $valid)) {
                    return [
                        'intent' => $valid,
                        'method' => 'ai_fuzzy',
                        'confidence' => 0.75,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::debug('AI intent analysis failed, using keyword fallback', ['error' => $e->getMessage()]);
        }

        return [
            'intent' => 'pertanyaan_umum',
            'method' => 'fallback',
            'confidence' => 0.5,
        ];
    }

    private function detectIntentByKeywords(string $msg): string
    {
        if (str_contains($msg, 'halo') || str_contains($msg, 'hai') || str_contains($msg, 'hi') || str_contains($msg, 'pagi') || str_contains($msg, 'siang') || $msg === '') {
            return 'greetings';
        }

        if (str_contains($msg, 'bantuan') || str_contains($msg, 'tolong') || str_contains($msg, 'help') || str_contains($msg, 'menu') || str_contains($msg, 'bisa')) {
            return 'help';
        }

        if ($this->matchesAny($msg, ['negatif', 'keluhan', 'marah', 'kecewa', 'sentimen', 'positif', 'puas', 'bagus', 'sentiment'])) {
            return 'sentiment_query';
        }

        if ($this->matchesAny($msg, ['wilayah', 'per wilayah', 'provinsi', 'bangka', 'belitung', 'pangkalpinang', 'sungailiat', 'kabupaten', 'kota'])) {
            return 'statistik_wilayah';
        }

        if ($this->matchesAny($msg, ['kontak', 'contact', 'nomor', 'pengirim', 'siapa', 'menghubungi', 'orang'])) {
            return 'kontak_query';
        }

        if ($this->matchesAny($msg, ['pesan', 'chat', 'terbaru', 'terakhir', 'baru', 'percakapan', 'inbox'])) {
            return 'pesan_query';
        }

        if ($this->matchesAny($msg, ['respon', 'response', 'cepat', 'lambat', 'waktu', 'detik', 'menit'])) {
            return 'response_time';
        }

        if ($this->matchesAny($msg, ['eskalasi', 'handover', 'petugas', 'komplain', 'dialihkan', 'teruskan'])) {
            return 'eskalasi';
        }

        if ($this->matchesAny($msg, ['audio', 'suara', 'voice', 'rekaman', 'ucapan'])) {
            return 'audio_stats';
        }

        if ($this->matchesAny($msg, ['laporan', 'ringkasan', 'summary', 'aktivitas', 'bulan ini', 'bulan lalu', 'perbandingan'])) {
            return 'laporan_perbandingan';
        }

        if ($this->matchesAny($msg, ['faq', 'pertanyaan', 'berulang', 'sering', 'tanya'])) {
            return 'faq_query';
        }

        if (preg_match('/62\d{10,13}/', $msg)) {
            return 'phone_lookup';
        }

        if ($this->matchesAny($msg, ['hari ini', 'kemarin', 'minggu', 'tanggal', 'januari', 'februari', 'maret', 'april', 'mei', 'juni', 'juli', 'agustus', 'september', 'oktober', 'november', 'desember'])) {
            return 'date_range';
        }

        if ($this->matchesAny($msg, ['aktif', 'sering', 'top', 'terbanyak', 'paling'])) {
            return 'top_kontak';
        }

        if ($this->matchesAny($msg, ['info', 'informasi', 'tentang', 'apa', 'bagaimana', 'kenapa', 'kapan', 'dimana'])) {
            return 'info_umum';
        }

        if ($this->matchesAny($msg, ['saran', 'masukan', 'ide'])) {
            return 'saran';
        }

        if ($this->matchesAny($msg, ['cari', 'search', 'temukan', 'filter', 'enriched', 'enrich'])) {
            return 'enriched_search';
        }

        if ($this->matchesAny($msg, ['kelompok', 'group', 'grup', 'distribusi', 'sebaran', 'per kategori', 'per intent', 'per topik'])) {
            return 'group_data';
        }

        if ($this->matchesAny($msg, ['knowledge', 'pengetahuan', 'pembelajaran', 'qa', 'tanya jawab', 'database pertanyaan'])) {
            return 'knowledge_query';
        }

        if ($this->matchesAny($msg, ['analisis lintas', 'cross', 'hubungan', 'korelasi', 'pola', 'pattern'])) {
            return 'cross_analysis';
        }

        return 'lainnya';
    }

    private function matchesAny(string $msg, array $keywords): bool
    {
        foreach ($keywords as $kw) {
            if (str_contains($msg, $kw)) {
                return true;
            }
        }
        return false;
    }

    private function selectToolsDynamic(string $message, string $intent, array $context): array
    {
        $tools = [];

        $intentToolMap = [
            'statistik_wilayah' => ['get_region_stats', 'get_all_regions'],
            'sentiment_query' => ['get_sentiment_data'],
            'kontak_query' => ['get_contacts'],
            'pesan_query' => ['get_chat_history'],
            'response_time' => ['get_response_time'],
            'eskalasi' => ['get_escalation_data'],
            'audio_stats' => ['get_audio_stats'],
            'laporan_perbandingan' => ['get_perbandingan', 'get_region_stats'],
            'faq_query' => ['get_faq'],
            'phone_lookup' => ['get_phone_detail'],
            'date_range' => ['get_region_stats'],
            'top_kontak' => ['get_contacts'],
            'info_umum' => ['query_knowledge'],
            'pertanyaan_umum' => ['query_knowledge', 'get_all_regions'],
            'keluhan' => ['get_sentiment_data', 'get_escalation_data'],
            'help' => ['get_all_regions'],
            'greetings' => [],
            'saran' => [],
            'permintaan_tak_wajar' => ['get_all_regions'],
            'lainnya' => ['query_knowledge', 'get_all_regions'],
            'enriched_search' => ['enriched_search', 'get_all_regions'],
            'group_data' => ['group_by_dimension', 'get_all_regions'],
            'knowledge_query' => ['get_knowledge_base', 'query_knowledge'],
            'cross_analysis' => ['cross_analyze', 'group_by_dimension'],
        ];

        if (isset($intentToolMap[$intent])) {
            foreach ($intentToolMap[$intent] as $toolName) {
                if (isset($this->availableTools[$toolName])) {
                    $tools[] = $toolName;
                }
            }
        }

        $msg = mb_strtolower($message);
        if (isset($context['wilayah']) && $context['wilayah']) {
            $regionKeyword = mb_strtolower($context['wilayah']);
            foreach (['bangka', 'belitung', 'pangkalpinang', 'sungailiat', 'provinsi', 'babel'] as $kw) {
                if (str_contains($regionKeyword, $kw) && !in_array('get_region_stats', $tools)) {
                    $tools[] = 'get_region_stats';
                    break;
                }
            }
        }

        if (empty($tools) && $intent !== 'greetings') {
            $tools[] = 'query_knowledge';
            if (isset($this->availableTools['get_all_regions'])) {
                $tools[] = 'get_all_regions';
            }
        }

        return array_unique($tools);
    }

    private function executeTool(string $toolName, array $params): array
    {
        return match($toolName) {
            'query_knowledge' => $this->toolQueryKnowledge($params),
            'get_chat_history' => $this->toolGetChatHistory($params),
            'get_region_stats' => $this->toolGetRegionStats($params),
            'get_all_regions' => $this->toolGetAllRegions(),
            'get_sentiment_data' => $this->toolGetSentimentData($params),
            'get_contacts' => $this->toolGetContacts($params),
            'get_faq' => $this->toolGetFaq($params),
            'get_audio_stats' => $this->toolGetAudioStats($params),
            'get_response_time' => $this->toolGetResponseTime($params),
            'get_escalation_data' => $this->toolGetEscalationData($params),
            'get_perbandingan' => $this->toolGetPerbandingan($params),
            'get_phone_detail' => $this->toolGetPhoneDetail($params),
            'enriched_search' => $this->toolEnrichedSearch($params),
            'group_by_dimension' => $this->toolGroupByDimension($params),
            'get_knowledge_base' => $this->toolGetKnowledgeBase($params),
            'cross_analyze' => $this->toolCrossAnalyze($params),
            default => ['found' => false, 'error' => 'Unknown tool'],
        };
    }

    private function toolQueryKnowledge(array $params): array
    {
        $query = $params['message'] ?? '';
        $msg = mb_strtolower(trim($query));

        // Cari di knowledge_items (Q&A pairs dari percakapan nyata)
        $results = DB::table('knowledge_items')
            ->where(function($q) use ($msg) {
                $words = array_filter(explode(' ', $msg));
                foreach ($words as $word) {
                    if (strlen($word) > 2) {
                        $q->where('question', 'like', '%' . $word . '%')
                          ->orWhere('answer', 'like', '%' . $word . '%');
                    }
                }
            })
            ->orderByDesc('frequency')
            ->limit(5)
            ->get(['question as title', 'answer as content', 'category', 'frequency']);

        return [
            'found' => $results->count() > 0,
            'results' => $results->toArray(),
        ];
    }

    private function toolGetChatHistory(array $params): array
    {
        $contactNumber = $params['contact_number'] ?? null;
        $limit = (int) ($params['limit'] ?? 5);

        if (!$contactNumber) {
            $msg = $params['message'] ?? '';
            if (preg_match('/(62\d{10,13})/', $msg, $m)) {
                $contactNumber = $m[1];
            }
        }

        if (!$contactNumber) {
            return ['found' => false, 'results' => []];
        }

        $history = Chat::where('contact_number', $contactNumber)
            ->orderByDesc('timestamp')
            ->limit($limit)
            ->get(['message', 'direction', 'timestamp', 'contact_name']);

        return [
            'found' => $history->count() > 0,
            'results' => $history->toArray(),
        ];
    }

    private function toolGetRegionStats(array $params): array
    {
        $user = $params['user'] ?? null;
        if (!$user) {
            return ['found' => false, 'error' => 'User context required'];
        }

        $region = $params['region'] ?? null;
        $msg = mb_strtolower($params['message'] ?? '');

        if (!$region) {
            $region = $this->dbContext->extractRegionFromMessage($msg);
        }

        $stats = $this->dbContext->getStatsByRegion($user, $region);

        return [
            'found' => true,
            'results' => [['content' => $stats]],
        ];
    }

    private function toolGetAllRegions(): array
    {
        $regions = User::whereNotNull('wilayah')
            ->where('wilayah', '!=', '')
            ->distinct()
            ->pluck('wilayah')
            ->values()
            ->toArray();

        return [
            'found' => !empty($regions),
            'regions' => $regions,
            'results' => [['content' => 'Wilayah tersedia: ' . implode(', ', $regions)]],
        ];
    }

    private function toolGetSentimentData(array $params): array
    {
        $user = $params['user'] ?? null;
        if (!$user) return ['found' => false, 'error' => 'User context required'];

        $msg = mb_strtolower($params['message'] ?? '');
        $filters = $this->dbContext->extractFilters($msg);

        $negatif = $this->dbContext->getMessagesBySentiment($user, 'negatif', $filters);
        $positif = $this->dbContext->getMessagesBySentiment($user, 'positif', $filters);

        $region = $filters['region'] ? " di {$filters['region']}" : '';

        $resultText = "DATA SENTIMEN{$region}:\n{$negatif}\n\n{$positif}";

        return [
            'found' => true,
            'results' => [['content' => $resultText]],
        ];
    }

    private function toolGetContacts(array $params): array
    {
        $user = $params['user'] ?? null;
        if (!$user) return ['found' => false, 'error' => 'User context required'];

        $msg = mb_strtolower($params['message'] ?? '');
        $filters = $this->dbContext->extractFilters($msg);

        $result = $this->dbContext->getContactsAdvanced($user, $filters);

        return [
            'found' => true,
            'results' => [['content' => $result]],
        ];
    }

    private function toolGetFaq(array $params): array
    {
        $limit = (int) ($params['limit'] ?? 5);

        $stats = \App\Models\RepeatedQuestionStat::query()
            ->where('hit_count', '>=', 2)
            ->orderByDesc('hit_count')
            ->limit($limit)
            ->get(['question_sample', 'answer_sample', 'hit_count']);

        return [
            'found' => $stats->count() > 0,
            'results' => $stats->toArray(),
        ];
    }

    private function toolGetAudioStats(array $params): array
    {
        $user = $params['user'] ?? null;
        if (!$user) return ['found' => false, 'error' => 'User context required'];

        $msg = mb_strtolower($params['message'] ?? '');
        $filters = $this->dbContext->extractFilters($msg);

        $result = $this->dbContext->getAudioStats($user, $filters);

        return [
            'found' => true,
            'results' => [['content' => $result]],
        ];
    }

    private function toolGetResponseTime(array $params): array
    {
        $user = $params['user'] ?? null;
        if (!$user) return ['found' => false, 'error' => 'User context required'];

        $msg = mb_strtolower($params['message'] ?? '');
        $filters = $this->dbContext->extractFilters($msg);

        $result = $this->dbContext->getResponseTimeStats($user, $filters);

        return [
            'found' => true,
            'results' => [['content' => $result]],
        ];
    }

    private function toolGetAutoReplyStats(array $params): array
    {
        $user = $params['user'] ?? null;
        if (!$user) return ['found' => false, 'error' => 'User context required'];

        $msg = mb_strtolower($params['message'] ?? '');
        $filters = $this->dbContext->extractFilters($msg);

        $result = $this->dbContext->getAutoReplyStats($user, $filters);

        return [
            'found' => true,
            'results' => [['content' => $result]],
        ];
    }

    private function toolGetEscalationData(array $params): array
    {
        $user = $params['user'] ?? null;
        if (!$user) return ['found' => false, 'error' => 'User context required'];

        $msg = mb_strtolower($params['message'] ?? '');
        $filters = $this->dbContext->extractFilters($msg);

        $result = $this->dbContext->getHandoverAdvanced($user, $filters);

        return [
            'found' => true,
            'results' => [['content' => $result]],
        ];
    }

    private function toolGetPerbandingan(array $params): array
    {
        $user = $params['user'] ?? null;
        if (!$user) return ['found' => false, 'error' => 'User context required'];

        $result = $this->dbContext->getMonthlyStats($user) . "\n\n" . $this->dbContext->getComparisonStats($user);

        return [
            'found' => true,
            'results' => [['content' => $result]],
        ];
    }

    private function toolGetPhoneDetail(array $params): array
    {
        $user = $params['user'] ?? null;
        if (!$user) return ['found' => false, 'error' => 'User context required'];

        $msg = $params['message'] ?? '';
        $result = $this->dbContext->getPhoneDetails($user, $msg);

        return [
            'found' => !str_contains($result, 'Tidak ditemukan'),
            'results' => [['content' => $result]],
        ];
    }

    private function toolEnrichedSearch(array $params): array
    {
        $query = $params['message'] ?? '';
        $intentFilter = $params['intent_category'] ?? null;
        $urgency = $params['urgency'] ?? null;
        $sentiment = $params['sentiment'] ?? null;
        $wilayah = $params['wilayah'] ?? null;
        $contactNumber = $params['contact_number'] ?? null;
        $limit = min((int) ($params['limit'] ?? 20), 50);
        $user = $params['user'] ?? null;

        $q = Chat::inbound();

        if ($user && !$user->isProvinsi()) {
            $q->where('wilayah', $user->wilayah);
        }

        if ($wilayah) {
            $q->where('wilayah', 'like', "%{$wilayah}%");
        }

        if ($intentFilter) {
            $q->where('intent_category', $intentFilter);
        }

        if ($urgency) {
            $q->where('urgency_level', $urgency);
        }

        if ($sentiment) {
            $q->where('sentiment', $sentiment);
        }

        if ($contactNumber) {
            $q->where('contact_number', $contactNumber);
        }

        if (!empty($query)) {
            $msg = mb_strtolower(trim($query));
            $words = array_filter(explode(' ', $msg));
            $q->where(function ($sub) use ($words, $msg) {
                foreach ($words as $word) {
                    if (strlen($word) > 2) {
                        $sub->where('message', 'like', "%{$word}%");
                    }
                }
                $sub->orWhere('transcription', 'like', "%{$msg}%");
                $sub->orWhere('contact_name', 'like', "%{$msg}%");
                $sub->orWhere('contact_number', 'like', "%{$msg}%");
            });
        }

        $results = $q->orderByDesc('timestamp')
            ->limit($limit)
            ->get(['id', 'contact_number', 'contact_name', 'message', 'transcription', 'sentiment', 'intent_category', 'urgency_level', 'wilayah', 'timestamp', 'topic_tags']);

        if ($results->isEmpty()) {
            return ['found' => false, 'results' => [['content' => 'Tidak ada data yang cocok dengan kriteria pencarian.']]];
        }

        return [
            'found' => true,
            'results' => [['content' => "Ditemukan {$results->count()} chat:\n" . $results->map(fn($c) =>
                "- [{$c->wilayah}] {$c->contact_number} ({$c->sentiment}/{$c->intent_category}/{$c->urgency_level}): "
                . substr($c->transcription ?? $c->message, 0, 100)
                . (isset($c->topic_tags) && is_array($c->topic_tags) ? ' | Tags: ' . implode(', ', $c->topic_tags) : '')
            )->implode("\n")]],
        ];
    }

    private function toolGroupByDimension(array $params): array
    {
        $dimension = $params['dimension'] ?? 'wilayah';
        $filter = $params['filter'] ?? null;
        $user = $params['user'] ?? null;

        $validDimensions = ['wilayah', 'intent', 'sentimen', 'urgensi', 'topik'];
        if (!in_array($dimension, $validDimensions)) {
            return ['found' => false, 'results' => [['content' => "Dimensi tidak valid. Pilih: " . implode(', ', $validDimensions)]]];
        }

        $q = Chat::inbound();
        if ($user && !$user->isProvinsi()) {
            $q->where('wilayah', $user->wilayah);
        }

        $column = match($dimension) {
            'wilayah' => 'wilayah',
            'intent' => 'intent_category',
            'sentimen' => 'sentiment',
            'urgensi' => 'urgency_level',
            default => null,
        };

        $result = [];

        if ($dimension === 'topik') {
            $tags = MessageTag::where('tag_type', 'topic')
                ->selectRaw('tag_value, COUNT(*) as count')
                ->groupBy('tag_value')
                ->orderByDesc('count')
                ->limit(20)
                ->get();

            foreach ($tags as $tag) {
                $result[] = "{$tag->tag_value}: {$tag->count} chat";
            }
        } elseif ($column) {
            $stats = $q->selectRaw("{$column} as label, COUNT(*) as count")
                ->whereNotNull($column)
                ->groupBy($column)
                ->orderByDesc('count')
                ->get();

            foreach ($stats as $row) {
                $result[] = "{$row->label}: {$row->count} chat";
            }
        }

        if (empty($result)) {
            return ['found' => false, 'results' => [['content' => "Tidak ada data untuk dimensi {$dimension}"]]];
        }

        $total = array_sum(array_map(fn($r) => (int) explode(': ', $r)[1], $result));

        return [
            'found' => true,
            'results' => [['content' => "Distribusi per {$dimension} (total {$total} chat):\n" . implode("\n", $result)]],
        ];
    }

    private function toolGetKnowledgeBase(array $params): array
    {
        if (!$this->kb) {
            return ['found' => false, 'results' => [['content' => 'Knowledge base service tidak tersedia.']]];
        }

        $query = $params['query'] ?? ($params['message'] ?? '');
        $category = $params['category'] ?? null;
        $wilayah = $params['wilayah'] ?? null;
        $limit = min((int) ($params['limit'] ?? 10), 30);

        $results = $this->kb->search($query, $category, $wilayah, $limit);

        if (empty($results)) {
            return ['found' => false, 'results' => [['content' => 'Tidak ada item knowledge base yang cocok.']]];
        }

        $text = "Knowledge Base (ditemukan " . count($results) . "):\n";
        foreach ($results as $item) {
            $text .= "\n📌 {$item['question']}\n";
            $text .= "   Jawab: " . substr($item['answer'], 0, 150) . "\n";
            $text .= "   Kategori: {$item['category']} | Wilayah: {$item['wilayah']} | Frekuensi: {$item['frequency']}\n";
        }

        return ['found' => true, 'results' => [['content' => $text]]];
    }

    private function toolCrossAnalyze(array $params): array
    {
        $dimensions = $params['dimensions'] ?? 'intent+wilayah';
        $wilayah = $params['wilayah'] ?? null;
        $user = $params['user'] ?? null;

        $q = Chat::inbound();
        if ($user && !$user->isProvinsi()) {
            $q->where('wilayah', $user->wilayah);
        }
        if ($wilayah) {
            $q->where('wilayah', 'like', "%{$wilayah}%");
        }

        $result = [];

        if (str_contains($dimensions, 'intent') && str_contains($dimensions, 'wilayah')) {
            $data = (clone $q)
                ->selectRaw('intent_category, wilayah, COUNT(*) as count')
                ->whereNotNull('intent_category')
                ->whereNotNull('wilayah')
                ->groupBy('intent_category', 'wilayah')
                ->orderByDesc('count')
                ->limit(30)
                ->get();

            $grouped = [];
            foreach ($data as $row) {
                $grouped[$row->intent_category][$row->wilayah] = $row->count;
            }
            foreach ($grouped as $intent => $wilayahs) {
                $total = array_sum($wilayahs);
                $details = collect($wilayahs)->map(fn($c, $w) => "{$w}: {$c}")->implode(', ');
                $result[] = "📊 {$intent} (total {$total}): {$details}";
            }
        } elseif (str_contains($dimensions, 'sentimen') && str_contains($dimensions, 'urgensi')) {
            $data = (clone $q)
                ->selectRaw('sentiment, urgency_level, COUNT(*) as count')
                ->whereNotNull('sentiment')
                ->whereNotNull('urgency_level')
                ->groupBy('sentiment', 'urgency_level')
                ->orderByDesc('count')
                ->get();

            foreach ($data as $row) {
                $result[] = "{$row->sentiment} + {$row->urgency_level}: {$row->count} chat";
            }
        } elseif (str_contains($dimensions, 'intent') && str_contains($dimensions, 'sentimen')) {
            $data = (clone $q)
                ->selectRaw('intent_category, sentiment, COUNT(*) as count')
                ->whereNotNull('intent_category')
                ->whereNotNull('sentiment')
                ->groupBy('intent_category', 'sentiment')
                ->orderByDesc('count')
                ->limit(30)
                ->get();

            foreach ($data as $row) {
                $result[] = "{$row->intent_category} — {$row->sentiment}: {$row->count}";
            }
        } else {
            $result[] = "Analisis lintas dimensi untuk: {$dimensions}";
            $total = (clone $q)->count();
            $result[] = "Total chat: {$total}";
        }

        if (empty($result)) {
            return ['found' => false, 'results' => [['content' => 'Tidak cukup data untuk analisis lintas dimensi.']]];
        }

        return ['found' => true, 'results' => [['content' => implode("\n", $result)]]];
    }

    private function generateResponseSmart(string $message, array $toolResults, array $context, string $intent): array
    {
        $contextText = $this->buildToolContextText($toolResults, $context);
        $wilayah = $context['wilayah'] ?? 'BPS';
        $userRole = $context['role'] ?? 'petugas';
        $currentTime = Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s');

        $isUnreasonable = $this->isUnreasonableRequest($message, $intent);
        $hasData = $this->hasToolData($toolResults);

        $prompt = $this->buildAgentPrompt(
            $message, $contextText, $wilayah, $userRole, $currentTime,
            $intent, $isUnreasonable, $hasData
        );

        try {
            $raw = $this->ai->generateForUseCase('chatbot', $prompt, ['max_tokens' => 1000]);

            $clean = $this->cleanJson($raw);
            $json = json_decode($clean, true);

            if (is_array($json) && isset($json['response'])) {
                return [
                    'response' => $json['response'],
                    'confidence' => $json['confidence'] ?? 0.7,
                ];
            }

            if (!empty(trim($raw))) {
                return [
                    'response' => $raw,
                    'confidence' => 0.5,
                ];
            }

            throw new \Exception('Empty response');
        } catch (\Throwable $e) {
            Log::error('AI Agent generation failed', ['error' => $e->getMessage()]);
            return [
                'response' => $this->generateLocalFallback($message, $toolResults, $intent, $context),
                'confidence' => 0.4,
            ];
        }
    }

    private function isUnreasonableRequest(string $message, string $intent): bool
    {
        if ($intent === 'permintaan_tak_wajar') return true;

        $msg = mb_strtolower($message);

        $unreasonable = [
            'buatkan', 'ciptakan', 'kembangkan', ' hack', 'crack',
            'password', 'pinjam', 'transfer', 'kirim uang',
            'data pribadi', 'nomor kk', 'nik', 'ktp',
        ];

        foreach ($unreasonable as $pattern) {
            if (str_contains($msg, $pattern)) return true;
        }

        $contradictory = [
            'data yang tidak ada', 'angka yang salah', 'buat statistik palsu',
            'informasi bohong', 'rahasia negara', 'dokumen rahasia',
            'rahasia', 'dilarang',
        ];

        foreach ($contradictory as $pattern) {
            if (str_contains($msg, $pattern)) return true;
        }

        return false;
    }

    private function hasToolData(array $toolResults): bool
    {
        foreach ($toolResults as $result) {
            if (($result['found'] ?? false) && !empty($result['results'])) return true;
            if (!empty($result['regions'])) return true;
        }
        return false;
    }

    private function buildToolContextText(array $toolResults, array $context): string
    {
        $parts = [];

        foreach ($toolResults as $toolName => $result) {
            if (!empty($result['results'])) {
                $parts[] = "--- Hasil {$toolName} ---";
                foreach ($result['results'] as $item) {
                    if (is_object($item)) {
                        $item = (array) $item;
                    }
                    if (is_array($item)) {
                        $parts[] = json_encode($item, JSON_UNESCAPED_UNICODE);
                    } elseif (is_string($item)) {
                        $parts[] = $item;
                    }
                }
                $parts[] = "--- Akhir {$toolName} ---";
            }

            if (!empty($result['regions'])) {
                $parts[] = "Wilayah terdaftar: " . implode(', ', $result['regions']);
            }
        }

        if (!empty($context['wilayah'])) {
            $parts[] = "Wilayah user: {$context['wilayah']}";
        }

        return implode("\n", $parts);
    }

    private function buildAgentPrompt(
        string $message, string $contextText, string $wilayah, string $userRole,
        string $currentTime, string $intent, bool $isUnreasonable, bool $hasData
    ): string {
        $dataInstruction = $hasData
            ? "Gunakan data dari KONTEKS DATABASE di bawah untuk menjawab secara akurat."
            : "Tidak ada data spesifik dari database. Gunakan pengetahuan umum Anda untuk membantu user dengan ramah.";

        $unreasonableInstruction = $isUnreasonable
            ? "User mengajukan permintaan yang tidak wajar atau di luar kewenangan. "
            . "Jelaskan dengan sopan bahwa Anda tidak bisa memproses permintaan tersebut, "
            . "berikan alasan yang jelas, dan tawarkan alternatif bantuan yang valid."
            : "";

        $regionInstruction = "Anda memiliki akses data untuk seluruh wilayah BPS di Kepulauan Bangka Belitung. "
            . "Wilayah yang tersedia: Bangka Barat, Bangka Tengah, Bangka Selatan, Bangka Timur, "
            . "Belitung Timur, Belitung, Pangkalpinang, Bangka, dan Provinsi Kepulauan Bangka Belitung. "
            . "Sebutkan wilayah dalam setiap jawaban yang relevan.";

        return "Anda adalah asisten AI cerdas untuk {$userRole} PST {$wilayah}.\n"
            . "Sistem: Cortex PST (Sistem Informasi Percakapan dan Ringkasan WhatsApp BPS).\n"
            . "Waktu: {$currentTime} WIB\n\n"
            . "### PANDUAN FORMAT JAWABAN (WAJIB) ###\n"
            . "1. Jawab dengan teks biasa yang rapi — JANGAN gunakan karakter tabel atau garis panjang.\n"
            . "2. Gunakan bullet point (-) dan nomor (1. 2. 3.) — jangan pakai | atau ---.\n"
            . "3. Tulis angka dengan digit, misalnya 150 bukan seratus lima puluh.\n"
            . "4. Gunakan tanda baca yang benar. Pisahkan bagian dengan baris kosong.\n"
            . "5. Cantumkan wilayah untuk setiap data yang disebut.\n"
            . "6. Gunakan emoji secukupnya: 📊 statistik, 💬 chat, 👥 kontak, ⏱️ waktu, 🎤 audio, 📱 WA.\n"
            . "7. {$regionInstruction}\n"
            . "8. {$dataInstruction}\n"
            . "9. Jawab dengan bahasa Indonesia yang ramah, informatif, dan tepat.\n"
            . "10. Jika user bertanya di luar konteks, tetap responsif dan bantu redirect dengan sopan.\n\n"
            . "{$unreasonableInstruction}\n\n"
            . "### DATA DARI TOOL (ANDA MEMILIKI AKSES DATABASE PENUH) ###\n"
            . "{$contextText}\n\n"
            . "### PESAN USER ###\n"
            . "User: \"{$message}\"\n"
            . "Intent terdeteksi: {$intent}\n\n"
            . "Jawab dengan JSON:\n"
            . "{\"response\": \"jawaban anda...\", \"confidence\": 0.95}";
    }

    private function generateLocalFallback(string $message, array $toolResults, string $intent, array $context): string
    {
        $user = $context['user'] ?? null;

        if ($intent === 'permintaan_tak_wajar') {
            return "Mohon maaf, saya tidak dapat memproses permintaan tersebut karena di luar kewenangan dan kapasitas sistem Cortex PST. Silakan ajukan pertanyaan terkait data statistik, chat WhatsApp, atau layanan PST BPS lainnya. 😊";
        }

        if ($intent === 'greetings') {
            $wilayah = $context['wilayah'] ?? 'BPS';
            return "Halo! 👋 Saya asisten AI Cortex PST {$wilayah}. Saya siap membantu Anda mengakses data chat, statistik per wilayah, informasi kontak, dan banyak lagi. Silakan tanyakan apa yang Anda butuhkan! 😊";
        }

        if ($intent === 'help') {
            return "🤖 Asisten Cortex PST\n\nSaya bisa membantu Anda:\n\n"
                . "📊 Statistik Wilayah: Data per wilayah, Statistik Bangka Barat\n"
                . "💬 Chat dan Pesan: Pesan terbaru, Chat negatif\n"
                . "👥 Kontak: Kontak paling aktif, Cari nomor 62xxx\n"
                . "⏱️ Performa: Waktu respon, Auto-reply\n"
                . "🎤 Audio: Statistik pesan suara\n"
                . "📅 Laporan: Ringkasan bulan ini\n\n"
                . "Ada yang bisa saya bantu? 😊";
        }

        if ($intent === 'info_umum' || $intent === 'pertanyaan_umum' || $intent === 'lainnya') {
            $wilayah = $context['wilayah'] ?? 'BPS';
            return "Terima kasih atas pertanyaannya! Saya akan bantu jawab sebaik mungkin. 😊\n\n"
                . "Saya adalah asisten AI Cortex PST {$wilayah}. Saya memiliki akses ke:\n"
                . "• Data chat WhatsApp dari seluruh wilayah BPS Babel\n"
                . "• Statistik pesan, kontak, dan performa petugas\n"
                . "• Informasi eskalasi dan FAQ\n\n"
                . "Bisa Anda jelaskan lebih detail apa yang ingin ditanyakan? Saya siap membantu! 👍";
        }

        $textParts = [];
        foreach ($toolResults as $toolName => $result) {
            if (!empty($result['results'])) {
                foreach ($result['results'] as $item) {
                    if (is_object($item) && isset($item->content)) {
                        $textParts[] = $item->content;
                    } elseif (is_array($item) && isset($item['content'])) {
                        $textParts[] = $item['content'];
                    }
                }
            }
        }

        if ($textParts) {
            return implode("\n\n", $textParts);
        }

        if ($user) {
            $stats = $this->dbContext->getChatStats($user);
            return $stats;
        }

        return "Saya akan bantu cari informasinya. Bisa Anda jelaskan lebih detail atau coba kata kunci lain? 😊";
    }

    private function cleanJson(string $text): string
    {
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text));

        if (preg_match('/\{.*\}/s', $text, $matches)) {
            return $matches[0];
        }

        throw new \Exception('No valid JSON found in AI response');
    }

    private function loadConversationContext(?string $contactNumber): void
    {
        if (!$contactNumber) return;

        $maxMessages = config('ai.agent.context.max_messages', 10);
        $cacheKey = "ai_context:{$contactNumber}";

        $this->conversationContext = Cache::get($cacheKey, []);

        if (count($this->conversationContext) > $maxMessages) {
            $this->conversationContext = array_slice($this->conversationContext, -$maxMessages);
        }
    }

    private function saveConversationContext(?string $contactNumber): void
    {
        if (!$contactNumber) return;

        $cacheKey = "ai_context:{$contactNumber}";
        $ttl = now()->addHours(24);

        Cache::put($cacheKey, $this->conversationContext, $ttl);
    }
}
