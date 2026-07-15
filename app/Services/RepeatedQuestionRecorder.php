<?php

namespace App\Services;

use App\Models\RepeatedQuestionStat;
use App\Support\ChatCategory;
use Illuminate\Support\Str;

/**
 * Catat pasangan pertanyaan–jawaban & hit pertanyaan (lintas nomor WA).
 */
class RepeatedQuestionRecorder
{
    public function record(string $userId, string $question, string $answer, ?string $contactNumber = null): void
    {
        $question = trim($question);
        $answer   = trim($answer);

        if (strlen($question) < 3 || strlen($answer) < 5) {
            return;
        }

        if ($this->isSystemPlaceholder($question) || $this->isSystemPlaceholder($answer)) {
            return;
        }

        $qKey      = $this->key($question);
        $aKey      = $this->key($answer);
        $ctxKey    = $this->contextKey($question);
        $contact   = $this->normalizeContact($contactNumber);

        $row = RepeatedQuestionStat::query()
            ->where('user_id', $userId)
            ->where(function ($q) use ($qKey, $aKey, $ctxKey) {
                $q->where(function ($q2) use ($qKey, $aKey) {
                    $q2->where('question_key', $qKey)->where('answer_key', $aKey);
                })->orWhere(function ($q2) use ($ctxKey, $aKey) {
                    $q2->where('context_key', $ctxKey)->where('answer_key', $aKey);
                });
            })
            ->first();

        if ($row) {
            $row->increment('hit_count');
            $this->mergeContact($row, $contact);
            $row->update([
                'question_sample' => mb_substr($question, 0, 500),
                'answer_sample'   => mb_substr($answer, 0, 1000),
                'context_key'     => $ctxKey,
            ]);

            return;
        }

        RepeatedQuestionStat::create([
            'id'              => Str::uuid()->toString(),
            'user_id'         => $userId,
            'question_key'    => $qKey,
            'answer_key'      => $aKey,
            'context_key'     => $ctxKey,
            'question_sample' => mb_substr($question, 0, 500),
            'answer_sample'   => mb_substr($answer, 0, 1000),
            'hit_count'       => 1,
            'contact_count'   => $contact ? 1 : 0,
            'contact_numbers' => $contact ? [$contact] : [],
        ]);
    }

    /**
     * Catat pertanyaan masuk (audio/teks) — untuk deteksi konteks sama dari nomor berbeda.
     */
    public function trackInboundQuestion(string $userId, string $question, ?string $contactNumber = null): void
    {
        $question = trim($question);
        if (strlen($question) < 4 || $this->isSystemPlaceholder($question)) {
            return;
        }

        $qKey    = $this->key($question);
        $ctxKey  = $this->contextKey($question);
        $contact = $this->normalizeContact($contactNumber);
        $pending = md5('pending');

        $row = RepeatedQuestionStat::query()
            ->where('user_id', $userId)
            ->where(function ($q) use ($qKey, $ctxKey) {
                $q->where('question_key', $qKey)
                    ->orWhere('context_key', $ctxKey);
            })
            ->orderByDesc('hit_count')
            ->first();

        if ($row) {
            $row->increment('hit_count');
            $this->mergeContact($row, $contact);
            if (mb_strlen($question) > mb_strlen((string) $row->question_sample)) {
                $row->update([
                    'question_sample' => mb_substr($question, 0, 500),
                    'context_key'     => $ctxKey,
                ]);
            }

            return;
        }

        RepeatedQuestionStat::create([
            'id'              => Str::uuid()->toString(),
            'user_id'         => $userId,
            'question_key'    => $qKey,
            'answer_key'      => $pending,
            'context_key'     => $ctxKey,
            'question_sample' => mb_substr($question, 0, 500),
            'answer_sample'   => '',
            'hit_count'       => 1,
            'contact_count'   => $contact ? 1 : 0,
            'contact_numbers' => $contact ? [$contact] : [],
        ]);
    }

    private function mergeContact(RepeatedQuestionStat $row, ?string $contact): void
    {
        if (! $contact) {
            return;
        }

        $numbers = is_array($row->contact_numbers) ? $row->contact_numbers : [];
        if (! in_array($contact, $numbers, true)) {
            $numbers[] = $contact;
            $row->update([
                'contact_numbers' => array_slice($numbers, -30),
                'contact_count'   => count($numbers),
            ]);
        }
    }

    public function contextKey(string $question): string
    {
        $category = ChatCategory::detect($question);
        $norm     = mb_strtolower(trim($question));
        $norm     = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $norm) ?? $norm;
        $norm     = trim(preg_replace('/\s+/u', ' ', $norm) ?? $norm);

        $words = array_values(array_filter(
            explode(' ', $norm),
            fn ($w) => mb_strlen($w) >= 3
        ));
        sort($words);
        $core = implode(' ', array_slice(array_unique($words), 0, 10));

        return md5($category . '|' . $core);
    }

    private function key(string $text): string
    {
        $norm = mb_strtolower(trim($text));
        $norm = preg_replace('/\s+/u', ' ', $norm) ?? $norm;
        $norm = preg_replace('/[^\p{L}\p{N}\s]/u', '', $norm) ?? $norm;

        return md5($norm);
    }

    private function normalizeContact(?string $number): ?string
    {
        if (! $number) {
            return null;
        }
        $clean = preg_replace('/\D/', '', $number) ?? '';
        if ($clean === '') {
            return null;
        }
        if (str_starts_with($clean, '08')) {
            return '62' . substr($clean, 1);
        }

        return $clean;
    }

    private function isSystemPlaceholder(string $text): bool
    {
        if (str_starts_with($text, '[') && str_contains($text, ']')) {
            return true;
        }

        $lower = mb_strtolower($text);

        return str_contains($lower, 'pesan suara anda telah kami terima')
            || str_contains($lower, 'transkripsi:')
            || str_contains($lower, 'anda terhubung ke petugas');
    }
}
