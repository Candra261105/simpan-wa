<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#3c50e0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <title>Masuk — Cortex PST | BPS Provinsi Kepulauan Bangka Belitung</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('logo.png') }}">
    
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        html, body { height: 100%; overflow: hidden; }

        body {
            font-family: 'Satoshi','Inter','Plus Jakarta Sans',ui-sans-serif,system-ui,sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        .login-container {
            display: flex;
            min-height: 100vh;
            min-height: -webkit-fill-available;
            position: relative;
            background: linear-gradient(180deg, #f1f5f9 0%, #e8ecf4 35%, #dcdfee 100%);
        }

        /* ── Dot pattern overlay ───────────────── */
        .login-container::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image: radial-gradient(#c8d0e8 1.2px, transparent 1.2px);
            background-size: 28px 28px;
            opacity: .5;
            pointer-events: none;
        }

        /* ── Floating circles (left side) ──────── */
        .bg-circle {
            position: absolute;
            border-radius: 50%;
            pointer-events: none;
        }

        .bg-circle-1 {
            width: 520px; height: 520px;
            background: radial-gradient(circle, rgba(60,80,224,.06) 0%, transparent 70%);
            top: -160px; left: -120px;
        }
        .bg-circle-2 {
            width: 340px; height: 340px;
            background: radial-gradient(circle, rgba(60,80,224,.04) 0%, transparent 70%);
            bottom: -80px; left: -60px;
        }
        .bg-circle-3 {
            width: 200px; height: 200px;
            background: radial-gradient(circle, rgba(60,80,224,.03) 0%, transparent 70%);
            top: 40%; left: 20%;
        }

        /* ── Left panel (form) ──────────────────── */
        .login-left {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: clamp(32px, 6vw, 80px);
            position: relative;
            z-index: 1;
            background: transparent;
        }

        .login-left-inner {
            width: 100%;
            max-width: 420px;
            margin: 0 auto;
            position: relative;
        }

        .login-left-inner::before {
            content: '';
            position: absolute;
            width: 120px; height: 120px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(60,80,224,.08) 0%, transparent 70%);
            top: -60px; right: -40px;
            pointer-events: none;
        }

        .login-brand {
            margin-bottom: 36px;
        }
        .login-brand-row {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .login-brand-logo {
            width: 50px; height: 50px;
            border-radius: 14px;
            background: rgba(255,255,255,.7);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            display: flex; align-items: center; justify-content: center;
            border: 1px solid rgba(255,255,255,.5);
            flex-shrink: 0;
            box-shadow: 0 2px 8px rgba(0,0,0,.04);
        }
        .login-brand-logo img { width: 30px; height: 30px; object-fit: contain; }
        .login-brand-text strong {
            display: block;
            font-size: 17px;
            font-weight: 700;
            color: #1c2434;
            letter-spacing: -.02em;
        }
        .login-brand-text span {
            display: block;
            font-size: 12px;
            color: #637381;
            font-weight: 500;
            margin-top: 1px;
        }
        .login-brand-accent {
            width: 28px;
            height: 3px;
            background: linear-gradient(90deg, #3c50e0, #5a6ff0);
            margin-top: 14px;
            border-radius: 4px;
        }

        .login-heading {
            font-size: clamp(20px, 2.5vw, 25px);
            font-weight: 700;
            color: #1c2434;
            line-height: 1.25;
            margin-bottom: 8px;
            letter-spacing: -.03em;
        }
        .login-subheading {
            font-size: 14px;
            color: #637381;
            margin-bottom: 32px;
            line-height: 1.65;
        }

        .form-field { margin-bottom: 18px; }
        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #1c2434;
            margin-bottom: 6px;
        }
        .form-input {
            width: 100%;
            padding: 12px 16px;
            border: 1.5px solid rgba(60,80,224,.15);
            border-radius: 10px;
            font-size: 14px;
            color: #1c2434;
            background: rgba(255,255,255,.7);
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
            outline: none;
            transition: border-color .2s, box-shadow .2s, background .2s;
            font-family: inherit;
        }
        .form-input:focus {
            border-color: #3c50e0;
            background: rgba(255,255,255,.95);
            box-shadow: 0 0 0 3px rgba(60,80,224,.1);
        }
        .form-input::placeholder { color: #8d98a7; }
        .form-input.error { border-color: #d34053; background: rgba(255,255,255,.85); }

        .input-icon-wrap { position: relative; }
        .input-icon-wrap .form-input { padding-right: 46px; }
        .input-icon-btn {
            position: absolute;
            right: 12px; top: 50%;
            transform: translateY(-50%);
            background: none; border: none;
            cursor: pointer; padding: 6px;
            color: #8d98a7;
            transition: color .2s;
        }
        .input-icon-btn:hover { color: #3c50e0; }
        .input-icon-btn svg { width: 19px; height: 19px; display: block; }

        .error-box {
            background: rgba(254,245,245,.85);
            backdrop-filter: blur(4px);
            border: 1px solid #fed7d7;
            color: #d34053;
            border-radius: 10px;
            padding: 12px 16px;
            font-size: 13px;
            margin-bottom: 20px;
        }
        .error-box p { margin: 2px 0; }

        .btn-submit {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #3c50e0, #2f3cc9);
            color: #fff;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: opacity .2s;
            font-family: inherit;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 6px;
            letter-spacing: .4px;
        }
        .btn-submit:hover { opacity: .9; }
        .btn-submit:active { opacity: .8; }
        .btn-submit:disabled { opacity: .55; cursor: not-allowed; }

        .login-footer {
            text-align: center;
            margin-top: 28px;
            font-size: 12px;
            color: #8d98a7;
        }

        /* ── Right panel (circles only) ────────── */
        .login-right {
            flex: 1;
            position: relative;
            z-index: 1;
            overflow: hidden;
            background: transparent;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Main decorative circles */
        .deco-circle {
            position: absolute;
            border-radius: 50%;
        }

        .deco-1 {
            width: 520px; height: 520px;
            background: radial-gradient(circle at 35% 35%, rgba(60,80,224,.3), rgba(47,60,201,.12) 60%, transparent 75%);
            top: -100px; right: -100px;
        }
        .deco-2 {
            width: 380px; height: 380px;
            background: radial-gradient(circle at 60% 40%, rgba(90,111,240,.25), rgba(60,80,224,.1) 55%, transparent 70%);
            bottom: 8%; right: 12%;
        }
        .deco-3 {
            width: 240px; height: 240px;
            background: radial-gradient(circle at 40% 50%, rgba(60,80,224,.15), transparent 65%);
            top: 22%; right: 38%;
        }
        .deco-4 {
            width: 160px; height: 160px;
            background: radial-gradient(circle at 50% 50%, rgba(90,111,240,.14), transparent 60%);
            bottom: 28%; right: 3%;
        }
        .deco-5 {
            width: 100px; height: 100px;
            background: radial-gradient(circle at 50% 50%, rgba(60,80,224,.1), transparent 55%);
            top: 52%; right: 22%;
        }

        /* Small accent dots on right side */
        .deco-dot {
            position: absolute;
            border-radius: 50%;
            background: rgba(60,80,224,.07);
        }
        .deco-dot-1 { width: 16px; height: 16px; top: 16%; right: 28%; }
        .deco-dot-2 { width: 10px; height: 10px; top: 42%; right: 10%; }
        .deco-dot-3 { width: 14px; height: 14px; bottom: 20%; right: 32%; }
        .deco-dot-4 { width: 8px; height: 8px; top: 28%; right: 48%; }
        .deco-dot-5 { width: 12px; height: 12px; bottom: 38%; right: 6%; }

        .login-right-content {
            position: relative;
            z-index: 2;
            width: 100%;
            max-width: 480px;
            text-align: center;
            padding: 40px 20px;
        }

        .login-right-content img {
            width: 100%;
            max-width: 440px;
            height: auto;
            display: block;
            margin: 0 auto;
        }

        .login-right-text {
            margin-top: 24px;
        }
        .login-right-text h2 {
            font-size: clamp(17px, 1.8vw, 21px);
            font-weight: 600;
            color: #1c2434;
            margin-bottom: 8px;
            letter-spacing: -.02em;
        }
        .login-right-text p {
            font-size: 13px;
            color: #637381;
            line-height: 1.7;
            max-width: 360px;
            margin: 0 auto;
        }

        /* ── Responsive ────────────────────────── */
        @media (max-width: 820px) {
            body { overflow: auto; }
            .login-container { overflow: auto; }
            .login-right { display: none; }
            .login-left { padding: 32px 24px; }
            .login-left-inner { max-width: 100%; }
            .login-heading { font-size: 20px; }
            .login-subheading { margin-bottom: 24px; }
        }

        @media (max-width: 540px) {
            .login-left { padding: 28px 20px; }
            .login-heading { font-size: 19px; }
            .login-subheading { font-size: 13px; margin-bottom: 20px; }
            .login-brand { margin-bottom: 20px; }
            .login-brand-logo { width: 44px; height: 44px; }
            .login-brand-logo img { width: 26px; height: 26px; }
            .login-brand-text strong { font-size: 15px; }
            .login-brand-accent { margin-top: 10px; }
            .form-field { margin-bottom: 14px; }
            .form-input { padding: 11px 14px; font-size: 14px; }
            .btn-submit { padding: 11px; font-size: 13.5px; }
        }

        @media (max-width: 380px) {
            .login-left { padding: 20px 14px; }
            .login-heading { font-size: 17px; }
            .login-subheading { font-size: 12px; margin-bottom: 16px; }
            .login-brand { margin-bottom: 16px; }
            .login-brand-logo { width: 38px; height: 38px; }
            .login-brand-logo img { width: 22px; height: 22px; }
            .login-brand-text strong { font-size: 14px; }
            .login-brand-text span { font-size: 11px; }
            .form-field { margin-bottom: 12px; }
            .form-input { padding: 10px 12px; font-size: 13px; }
            .btn-submit { padding: 10px; font-size: 13px; }
            .login-footer { font-size: 11px; margin-top: 20px; }
        }

        @media (max-height: 500px) and (orientation: landscape) {
            .login-left { padding: 12px 24px; justify-content: flex-start; padding-top: 16px; }
            .login-brand { margin-bottom: 8px; }
            .login-brand-logo { width: 36px; height: 36px; }
            .login-brand-logo img { width: 20px; height: 20px; }
            .login-brand-text strong { font-size: 14px; }
            .login-brand-accent { margin-top: 6px; }
            .login-heading { font-size: 16px; }
            .login-subheading { font-size: 12px; margin-bottom: 8px; }
            .form-field { margin-bottom: 6px; }
            .form-input { padding: 8px 12px; font-size: 13px; }
            .btn-submit { padding: 8px; font-size: 12px; }
        }

        @media print {
            .login-right { display: none; }
        }
    </style>
</head>
<body>

<div class="login-container">

    {{-- Floating background circles (left) --}}
    <div class="bg-circle bg-circle-1"></div>
    <div class="bg-circle bg-circle-2"></div>
    <div class="bg-circle bg-circle-3"></div>

    {{-- ── Form Side ──────────────────────────────── --}}
    <div class="login-left">
        <div class="login-left-inner">

            <div class="login-brand">
                <div class="login-brand-row">
                    <div class="login-brand-logo">
                        <img src="{{ asset('logo.png') }}" alt="BPS Logo">
                    </div>
                    <div class="login-brand-text">
                        <strong>Cortex PST</strong>
                        <span>BPS Bangka Belitung</span>
                    </div>
                </div>
                <div class="login-brand-accent"></div>
            </div>

            <h1 class="login-heading">Silakan masuk</h1>
            <p class="login-subheading">Gunakan akun yang sudah terdaftar untuk mengakses sistem dokumentasi percakapan.</p>

            @if ($errors->any())
                <div class="error-box">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('login.post') }}" x-data="{ submitting: false }" @submit="submitting = true">
                @csrf

                <div class="form-field">
                    <label for="email" class="form-label">Username</label>
                    <input
                        type="text"
                        id="email"
                        name="username"
                        value="{{ old('username') }}"
                        class="form-input {{ $errors->has('username') ? 'error' : '' }}"
                        placeholder="Masukkan username"
                        autocomplete="username"
                        required
                        autofocus>
                </div>

                <div class="form-field">
                    <label for="password" class="form-label">Kata Sandi</label>
                    <div class="input-icon-wrap" x-data="{ showPw: false }">
                        <input
                            :type="showPw ? 'text' : 'password'"
                            id="password"
                            name="password"
                            class="form-input {{ $errors->has('password') ? 'error' : '' }}"
                            placeholder="Masukkan kata sandi"
                            autocomplete="current-password"
                            required>
                        <button type="button" class="input-icon-btn" @click="showPw = !showPw" :aria-label="showPw ? 'Sembunyikan' : 'Tampilkan'">
                            <svg x-show="!showPw" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <svg x-show="showPw" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" style="display:none">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-submit" :disabled="submitting">
                    <svg x-show="submitting" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" style="display:none">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                    </svg>
                    <span x-show="!submitting">MASUK</span>
                    <span x-show="submitting" style="display:none">Memproses…</span>
                </button>
            </form>

            <p class="login-footer">Sistem Informasi Manajemen Percakapan WhatsApp BPS</p>

        </div>
    </div>

    {{-- ── Visual Side (circles only) ──────────── --}}
    <div class="login-right">
        <div class="deco-circle deco-1"></div>
        <div class="deco-circle deco-2"></div>
        <div class="deco-circle deco-3"></div>
        <div class="deco-circle deco-4"></div>
        <div class="deco-circle deco-5"></div>

        <div class="deco-dot deco-dot-1"></div>
        <div class="deco-dot deco-dot-2"></div>
        <div class="deco-dot deco-dot-3"></div>
        <div class="deco-dot deco-dot-4"></div>
        <div class="deco-dot deco-dot-5"></div>

        <div class="login-right-content">
            <img src="{{ asset('login.png') }}" alt="Ilustrasi Cortex PST" loading="eager">
            <div class="login-right-text">
                <h2>Dokumentasi Percakapan Terpusat</h2>
                <p>Kelola, pantau, dan analisis seluruh percakapan WhatsApp masyarakat dalam satu sistem terintegrasi.</p>
            </div>
        </div>
    </div>

</div>

</body>
</html>
