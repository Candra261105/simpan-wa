<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#075985">
    <title>Masuk — SIMPAN WA | BPS Provinsi Kepulauan Bangka Belitung</title>
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-page">
    <header class="login-masthead">
        <a href="{{ route('login') }}" class="institution-brand" aria-label="SIMPAN WA — halaman masuk">
            <img src="{{ asset('logo.png') }}" width="48" height="48" alt="Logo BPS">
            <div><strong>Badan Pusat Statistik</strong><span>Provinsi Kepulauan Bangka Belitung</span></div>
        </a>
        <a href="https://babel.bps.go.id/" target="_blank" rel="noopener noreferrer" class="login-official-link">Website BPS Babel ↗</a>
    </header>
    <main class="login-main">
        <section class="login-intro" aria-labelledby="intro-heading">
            <p class="section-eyebrow">Pelayanan Statistik Terpadu</p>
            <h1 id="intro-heading">Percakapan tertata.<br>Pelayanan berkelanjutan.</h1>
            <p class="login-description">SIMPAN WA membantu petugas mendokumentasikan percakapan WhatsApp, menindaklanjuti kebutuhan data, dan menjaga kesinambungan layanan.</p>
            <ul class="login-service-list">
                <li><span class="service-step">01</span><div><strong>Kelola percakapan</strong><p>Temukan pesan dan tentukan prioritas penanganan.</p></div></li>
                <li><span class="service-step">02</span><div><strong>Lanjutkan penanganan</strong><p>Gunakan template, ringkasan, dan catatan internal.</p></div></li>
                <li><span class="service-step">03</span><div><strong>Jaga dokumentasi</strong><p>Akses percakapan sesuai peran dan wilayah kerja.</p></div></li>
            </ul>
            <p class="login-public-note">Mencari data atau layanan konsultasi? <a href="https://pst.bps.go.id/" target="_blank" rel="noopener noreferrer">Kunjungi portal PST BPS ↗</a></p>
        </section>
        <section class="login-form-panel" aria-labelledby="login-heading">
            <div class="login-form-heading">
                <p class="section-eyebrow">SIMPAN WA · Akses petugas</p>
                <h2 id="login-heading">Masuk ke ruang kerja</h2>
                <p>Gunakan akun yang sudah terdaftar pada sistem.</p>
            </div>
            @if ($errors->any())
                <div class="login-error" role="alert" id="login-error">
                    @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif
            <form method="POST" action="{{ route('login.post') }}" x-data="{ submitting: false, showPw: false }" @submit="submitting = true">
                @csrf
                <div class="login-field">
                    <label for="username" class="input-label">Username</label>
                    <input id="username" name="username" type="text" value="{{ old('username') }}"
                           class="input" placeholder="Masukkan username" autocomplete="username" required
                           @if($errors->has('username')) aria-invalid="true" aria-describedby="login-error" @endif>
                </div>
                <div class="login-field">
                    <label for="password" class="input-label">Kata sandi</label>
                    <div class="login-password">
                        <input id="password" name="password" type="password" :type="showPw ? 'text' : 'password'"
                               class="input" placeholder="Masukkan kata sandi" autocomplete="current-password" required
                               @if($errors->has('password')) aria-invalid="true" aria-describedby="login-error" @endif>
                        <button type="button" @click="showPw = !showPw" :aria-pressed="showPw.toString()" :aria-label="showPw ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'">
                            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>
                                <path x-show="showPw" d="m3 3 18 18"/>
                            </svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary login-submit" :disabled="submitting">
                    <span x-text="submitting ? 'Memproses…' : 'Masuk'">Masuk</span>
                    <svg x-show="!submitting" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
                </button>
            </form>
            <div class="login-access-note">
                <strong>Belum memiliki akses?</strong>
                <p>Hubungi administrator wilayah untuk pendaftaran akun atau bantuan masuk. Jangan bagikan kata sandi Anda.</p>
            </div>
        </section>
    </main>
    <footer class="login-bottom">
        <p>© {{ date('Y') }} SIMPAN WA · BPS Provinsi Kepulauan Bangka Belitung</p>
        <span>Sistem pengelolaan percakapan WhatsApp</span>
    </footer>
</body>
</html>
