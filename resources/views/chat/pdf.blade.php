<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Arsip Percakapan WhatsApp</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', symbola, sans-serif; font-size: 10px; color: #1e293b; }
        .header { background: #003087; color: #fff; padding: 20px 25px; }
        .header h1 { font-size: 16px; font-weight: bold; margin-bottom: 3px; }
        .header p { font-size: 10px; opacity: 0.85; }
        .info { padding: 15px 25px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
        .info table { width: 100%; }
        .info td { padding: 3px 0; font-size: 10px; }
        .info td:first-child { font-weight: bold; color: #003087; width: 100px; }
        .info td:last-child { color: #1e293b; }
        .thread { padding: 20px 25px; }

        .date-divider { text-align: center; margin: 20px 0 15px; }
        .date-divider span {
            display: inline-block; font-size: 9px; font-weight: bold; color: #64748b;
            text-transform: uppercase; letter-spacing: 1px;
            background: #f1f5f9; padding: 3px 14px; border-radius: 999px; border: 1px solid #e2e8f0;
        }

        .msg-row { margin-bottom: 12px; page-break-inside: avoid; }
        .msg-row-inbound { text-align: left; }
        .msg-row-outbound { text-align: right; }

        .msg-bubble {
            display: inline-block; max-width: 80%; text-align: left;
            border-radius: 16px; padding: 10px 14px; font-size: 10px; line-height: 1.5;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05);
        }
        .msg-inbound .msg-bubble {
            background: #ffffff; color: #1e293b; border: 1px solid #e2e8f0;
            border-top-left-radius: 4px;
        }
        .msg-outbound .msg-bubble {
            background: #003087; color: #ffffff;
            border-top-right-radius: 4px;
        }

        .msg-audio-label { font-size: 8px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; opacity: 0.7; margin-bottom: 3px; }
        .msg-audio-trans { font-size: 9px; font-style: italic; border-top: 1px solid rgba(255,255,255,0.2); padding-top: 5px; margin-top: 5px; opacity: 0.9; }
        .msg-inbound .msg-audio-trans { border-top-color: #e2e8f0; }
        .msg-outbound .msg-audio-trans { border-top-color: rgba(255,255,255,0.2); }

        .msg-footer { display: flex; align-items: center; justify-content: flex-end; gap: 6px; margin-top: 6px; opacity: 0.65; }
        .msg-time { font-size: 8px; font-weight: bold; }
        .msg-ai-badge { font-size: 7px; font-weight: bold; text-transform: uppercase; background: rgba(255,255,255,0.2); padding: 1px 5px; border-radius: 3px; }

        .footer { padding: 15px 25px; border-top: 1px solid #e2e8f0; font-size: 8px; color: #94a3b8; text-align: center; }
    </style>
</head>
<body>

<div class="header">
    <h1>Arsip Percakapan WhatsApp</h1>
    <p>Layanan PST BPS Bangka Belitung — {{ $periodLabel }}</p>
</div>

<div class="info">
    <table>
        <tr><td>Nama</td><td>{{ $contactName }}</td></tr>
        <tr><td>Nomor</td><td>{{ $decoded }}</td></tr>
        <tr><td>Wilayah</td><td>{{ $wilayah }}</td></tr>
        <tr><td>Periode</td><td>{{ $periodLabel }}</td></tr>
        <tr><td>Total Pesan</td><td>{{ $messages->count() }} pesan</td></tr>
        <tr><td>Diekspor</td><td>{{ $exportDate }}</td></tr>
    </table>
</div>

<div class="thread">
    @php
        $lastDate = null;

        $emojiToImg = function ($text) {
            if (empty($text)) return $text;

            $text = e($text);

            $it = IntlBreakIterator::createCharacterInstance();
            $it->setText($text);

            $result = '';
            $boundary = 0;
            foreach ($it as $next) {
                if ($next === 0) continue;
                $char = substr($text, $boundary, $next - $boundary);
                $boundary = $next;

                $isEmoji = preg_match('/\p{Extended_Pictographic}/u', $char);
                $isFlag = preg_match('/\p{Regional_Indicator}{2}/u', $char);

                if ($isEmoji || $isFlag) {
                    $cps = [];
                    for ($i = 0; $i < mb_strlen($char, 'UTF-8'); $i++) {
                        $cp = mb_ord(mb_substr($char, $i, 1, 'UTF-8'), 'UTF-8');
                        $cps[] = dechex($cp);
                    }
                    $filename = implode('-', $cps);
                    $result .= '<img src="https://cdn.jsdelivr.net/gh/twitter/twemoji@14.0.2/assets/72x72/'
                        . $filename . '.png" alt="" width="11" height="11" style="vertical-align: middle;" loading="lazy">';
                } else {
                    $result .= $char;
                }
            }

            return $result;
        };
    @endphp

    @foreach ($messages as $msg)
        @php
            $isInbound = $msg->direction === 'inbound';
            $ts = $msg->timestamp;
            $msgDate = $ts ? $ts->format('Y-m-d') : null;
            $today = now()->format('Y-m-d');
            $yesterday = now()->subDay()->format('Y-m-d');

            // Date divider
            if ($msgDate && $msgDate !== $lastDate):
                $lastDate = $msgDate;
                if ($msgDate === $today):
                    $dateLabel = 'Hari Ini';
                elseif ($msgDate === $yesterday):
                    $dateLabel = 'Kemarin';
                else:
                    $dateLabel = $ts->translatedFormat('l, d F Y');
                endif;
                @endphp
                <div class="date-divider"><span>{{ $dateLabel }}</span></div>
            @php endif; @endphp

        @php
            $time = $ts ? $ts->format('H:i') : '—';
            $label = $isInbound ? 'MASYARAKAT' : 'PETUGAS PST';
            $auto = $msg->is_auto_replied;
            $isAudio = $msg->message_type === 'audio';
            $content = $isAudio
                ? ($msg->transcription ?: null)
                : ($msg->message ?? '');
        @endphp

        <div class="msg-row msg-row-{{ $msg->direction }}">
            <div class="msg-bubble msg-{{ $msg->direction }}">
                @if ($isAudio)
                    <div class="msg-audio-label">Pesan Suara</div>
                    <div class="msg-text">{!! nl2br($emojiToImg($content ?: '(tidak ada transkripsi)')) !!}</div>
                @else
                    <div class="msg-text">{!! nl2br($emojiToImg($content)) !!}</div>
                @endif
                <div class="msg-footer">
                    @if ($auto)
                        <span class="msg-ai-badge">AI</span>
                    @endif
                    <span class="msg-time">{{ $time }}</span>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="footer">
    Dokumen ini merupakan arsip resmi layanan PST BPS Babel &bull; Dicetak {{ $exportDate }}
</div>

</body>
</html>
