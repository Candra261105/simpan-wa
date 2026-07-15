<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Generate file audio dari teks (opsional, untuk balasan suara WA).
 * Membutuhkan: pip install edge-tts  ATAU  pip install gTTS
 * Opsional ffmpeg untuk konversi ke ogg.
 */
class TextToSpeechService
{
    public function synthesize(string $text, string $lang = 'id'): ?string
    {
        if (! $this->ttsEnabled()) {
            return null;
        }

        $text = trim(mb_substr($text, 0, 500));
        if ($text === '') {
            return null;
        }

        $dir = storage_path('app/tts/' . date('Ymd'));
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $base = $dir . '/' . Str::uuid();
        $mp3  = $base . '.mp3';
        $ogg  = $base . '.ogg';

        if ($this->viaEdgeTts($text, $mp3) || $this->viaGTts($text, $mp3, $lang)) {
            if ($this->convertToOgg($mp3, $ogg) && file_exists($ogg)) {
                return $ogg;
            }

            return file_exists($mp3) ? $mp3 : null;
        }

        return null;
    }

    private function viaEdgeTts(string $text, string $outputPath): bool
    {
        $python = config('services.tts.python', 'python');
        $voice  = config('services.tts.edge_voice', 'id-ID-ArdiNeural');
        $err    = $this->stderrRedirect();

        $cmd = sprintf(
            '%s -m edge_tts --voice %s --text %s --write-media %s %s',
            escapeshellcmd($python),
            escapeshellarg($voice),
            escapeshellarg($text),
            escapeshellarg($outputPath),
            $err
        );

        exec($cmd, $out, $code);

        if ($code !== 0) {
            Log::warning('edge-tts gagal', ['code' => $code, 'output' => implode("\n", $out)]);
        }

        return $code === 0 && file_exists($outputPath) && filesize($outputPath) > 0;
    }

    private function viaGTts(string $text, string $outputPath, string $lang): bool
    {
        $python = config('services.tts.python', 'python');
        $tmp    = $outputPath . '.txt';
        file_put_contents($tmp, $text);
        $err = $this->stderrRedirect();

        $cmd = sprintf(
            '%s -m gtts_cli -f %s --lang %s --output %s %s',
            escapeshellcmd($python),
            escapeshellarg($tmp),
            escapeshellarg($lang),
            escapeshellarg($outputPath),
            $err
        );

        exec($cmd, $out, $code);
        @unlink($tmp);

        return $code === 0 && file_exists($outputPath);
    }

    private function convertToOgg(string $input, string $output): bool
    {
        $ffmpeg = config('services.tts.ffmpeg', 'ffmpeg');
        $err    = $this->stderrRedirect();

        $cmd = sprintf(
            '%s -y -i %s -c:a libopus %s %s',
            escapeshellcmd($ffmpeg),
            escapeshellarg($input),
            escapeshellarg($output),
            $err
        );

        exec($cmd, $out, $code);

        return $code === 0 && file_exists($output);
    }

    public function isAvailable(): bool
    {
        if (! $this->ttsEnabled()) {
            return false;
        }

        $python = config('services.tts.python', 'python');
        $err    = $this->stderrRedirect();

        exec(escapeshellcmd($python) . " -m edge_tts --version {$err}", $o, $c1);
        if ($c1 === 0) {
            return true;
        }

        exec(escapeshellcmd($python) . " -m gtts_cli --version {$err}", $o2, $c2);

        return $c2 === 0;
    }

    private function ttsEnabled(): bool
    {
        return config('services.tts.enabled', false)
            || config('services.auto_reply.voice_reply', false);
    }

    private function stderrRedirect(): string
    {
        return PHP_OS_FAMILY === 'Windows' ? '2>NUL' : '2>/dev/null';
    }
}
