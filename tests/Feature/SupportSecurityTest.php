<?php

namespace Tests\Feature;

use App\Casts\DeterministicEncrypted;
use App\Casts\EncryptedPii;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\RequestId;
use App\Http\Middleware\VerifyWaSecret;
use App\Models\ChatTemplate;
use App\Services\FaqClusteringService;
use App\Services\TemplateService;
use App\Support\MediaValidator;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Tests\TestCase;

class SupportSecurityTest extends TestCase
{
    public function test_pii_roundtrip_and_legacy_reads(): void
    {
        $plain = 'Nama pelanggan dan permintaan data';
        $cipher = EncryptedPii::encryptValue($plain);
        $this->assertNotSame($plain, $cipher);
        $this->assertNotSame($cipher, EncryptedPii::encryptValue($plain));
        $this->assertSame($plain, EncryptedPii::decryptValue($cipher));
        $this->assertSame($plain, EncryptedPii::decryptValue($plain));
        $this->assertSame($cipher, EncryptedPii::encryptValue($cipher));
        $this->assertNull(EncryptedPii::decryptValue(null));
        $number = DeterministicEncrypted::encryptValue('6281234567890');
        $this->assertSame($number, DeterministicEncrypted::encryptValue('6281234567890'));
        $this->assertSame('6281234567890', DeterministicEncrypted::decryptValue($number));
    }

    public function test_indonesian_phone_formats(): void
    {
        foreach (['0812-3456-7890', '+62 812 3456 7890', '81234567890'] as $number) {
            $this->assertSame('6281234567890', PhoneNumber::normalize($number));
            $this->assertTrue(PhoneNumber::isValidMobile($number));
        }
        $this->assertFalse(PhoneNumber::isValidMobile('123'));
        $this->assertStringNotContainsString('81234567890', PhoneNumber::mask('6281234567890'));
    }

    public function test_media_rejects_invalid_base64_and_disguised_script(): void
    {
        $this->assertFalse(MediaValidator::validateBase64('!not-base64!', 'image')['ok']);
        $this->assertFalse(MediaValidator::validateBase64(base64_encode('<?php echo 1;'), 'image', 'foto.jpg')['ok']);
        $this->assertFalse(MediaValidator::validateScreenshotBase64(base64_encode('<script>alert(1)</script>'))['ok']);
        $png = base64_encode(hex2bin('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000b49444154789c636000020000050001a5f645400000000049454e44ae426082'));
        $this->assertTrue(MediaValidator::validateScreenshotBase64($png)['ok']);
    }

    public function test_secret_rotation_and_source_allowlist(): void
    {
        config(['services.wa_sidecar.secret' => 'active', 'services.wa_sidecar.previous_secret' => 'previous']);
        $this->assertTrue(VerifyWaSecret::isValid('active'));
        $this->assertTrue(VerifyWaSecret::isValid('previous'));
        $this->assertFalse(VerifyWaSecret::isValid('wrong'));
        $middleware = new VerifyWaSecret;
        $request = Request::create('/api/wa/incoming', 'POST', [], [], [], ['REMOTE_ADDR' => '192.0.2.10', 'HTTP_X_WA_SECRET' => 'active']);
        config(['services.wa_sidecar.allowed_ips' => ['127.0.0.1']]);
        $this->assertSame(403, $middleware->handle($request, fn () => response('ok'))->getStatusCode());
    }

    public function test_https_does_not_trust_arbitrary_forwarded_header(): void
    {
        config(['app.force_https' => true]);
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_PROTO);
        $request = Request::create('http://localhost/api/write', 'POST', [], [], [], ['HTTP_X_FORWARDED_PROTO' => 'https']);
        $this->assertSame(403, (new ForceHttps)->handle($request, fn () => response('ok'))->getStatusCode());
        $request = Request::create('https://localhost/api/write', 'POST');
        $this->assertSame(200, (new ForceHttps)->handle($request, fn () => response('ok'))->getStatusCode());
    }

    public function test_request_id_is_validated_and_propagated(): void
    {
        $request = Request::create('/');
        $request->headers->set('X-Request-Id', 'request-12345');
        $response = (new RequestId)->handle($request, fn () => response('ok'));
        $this->assertSame('request-12345', $response->headers->get('X-Request-Id'));
        $request->headers->set('X-Request-Id', 'invalid id');
        $response = (new RequestId)->handle($request, fn () => response('ok'));
        $this->assertMatchesRegularExpression('/^[a-f0-9-]{36}$/', $response->headers->get('X-Request-Id'));
    }

    public function test_buttons_are_rendered_as_numbered_choices(): void
    {
        $template = new ChatTemplate(['type' => 'buttons', 'content' => 'Halo {{nama}}', 'buttons' => [['label' => 'Data'], ['label' => 'Petugas']]]);
        $this->assertSame("Halo Budi\n\nPilihan:\n1. Data\n2. Petugas", (new TemplateService)->renderForWhatsApp($template, ['nama' => 'Budi']));
    }

    public function test_local_tfidf_clusters_similar_questions(): void
    {
        $clusters = (new FaqClusteringService)->cluster([
            ['question' => 'Data inflasi Babel', 'answer' => 'Jawaban inflasi', 'frequency' => 3],
            ['question' => 'Mohon data inflasi Babel', 'answer' => 'Jawaban inflasi', 'frequency' => 2],
            ['question' => 'Jadwal konsultasi metodologi', 'answer' => 'Jadwal layanan', 'frequency' => 4],
        ]);
        $this->assertCount(2, $clusters);
        $this->assertSame(5, $clusters[0]['frequency']);
        $this->assertCount(2, $clusters[0]['sample_questions']);
    }
}
