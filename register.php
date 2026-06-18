<?php
/**
 * Halaman Register (Sign Up)
 */
require_once __DIR__ . '/auth.php';

// Jika sudah login, redirect ke dashboard
if (Auth::check()) {
    header('Location: index.php');
    exit;
}

$error = '';
$registered = false;
$registeredEmail = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama     = trim($_POST['nama'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (empty($nama) || empty($email) || empty($password)) {
        $error = 'Semua field wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
    } elseif ($password !== $confirm) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        $auth   = new Auth();
        $result = $auth->register($email, $password, $nama);

        if ($result['success']) {
            $registered = true;
            $registeredEmail = $email;
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Daftar Akun - Dashboard Guru The Journey of Ayat">
    <title>Daftar | The Journey of Ayat</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 20px;
        }

        .auth-container {
            width: 100%;
            max-width: 440px;
            position: relative;
            z-index: 1;
        }

        .auth-brand {
            text-align: center;
            margin-bottom: 36px;
        }

        .auth-brand .brand-icon {
            width: 72px;
            height: 72px;
            border-radius: 20px;
            background: linear-gradient(135deg, var(--accent-primary), var(--accent-secondary));
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 34px;
            margin-bottom: 16px;
            box-shadow: 0 8px 30px var(--accent-glow);
            animation: float 3s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-8px); }
        }

        .auth-brand h1 {
            font-size: 28px;
            font-weight: 800;
            background: linear-gradient(135deg, var(--text-primary), var(--accent-secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 4px;
        }

        .auth-brand p {
            color: var(--text-muted);
            font-size: 14px;
        }

        .auth-card {
            background: var(--bg-card);
            backdrop-filter: blur(20px);
            border: 1px solid var(--border-glass);
            border-radius: var(--radius);
            padding: 36px;
            box-shadow: var(--shadow);
        }

        .auth-card h2 {
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .auth-card .subtitle {
            color: var(--text-muted);
            font-size: 14px;
            margin-bottom: 28px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 8px;
        }

        .form-group input {
            width: 100%;
            padding: 13px 16px;
            background: var(--bg-glass);
            border: 1px solid var(--border-glass);
            border-radius: var(--radius-sm);
            color: var(--text-primary);
            font-size: 14px;
            font-family: inherit;
            transition: var(--transition);
            outline: none;
        }

        .form-group input::placeholder {
            color: var(--text-muted);
        }

        .form-group input:focus {
            border-color: var(--accent-primary);
            box-shadow: 0 0 0 3px var(--accent-glow);
        }

        .form-group .hint {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 6px;
        }

        .btn-auth {
            width: 100%;
            padding: 14px;
            font-size: 15px;
            font-weight: 700;
            border: none;
            border-radius: var(--radius-sm);
            background: linear-gradient(135deg, var(--accent-primary), var(--accent-secondary));
            color: white;
            cursor: pointer;
            transition: var(--transition);
            font-family: inherit;
            box-shadow: 0 4px 15px var(--accent-glow);
            margin-top: 8px;
        }

        .btn-auth:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px var(--accent-glow);
        }

        .btn-auth:active {
            transform: translateY(0);
        }

        .auth-footer {
            text-align: center;
            margin-top: 24px;
            font-size: 14px;
            color: var(--text-muted);
        }

        .auth-footer a {
            color: var(--accent-primary);
            font-weight: 600;
            transition: var(--transition);
        }

        .auth-footer a:hover {
            color: var(--accent-secondary);
        }

        .alert {
            padding: 14px 18px;
            border-radius: var(--radius-sm);
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-error {
            background: var(--red-bg);
            color: var(--red);
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        .password-toggle {
            position: relative;
        }

        .password-toggle input {
            padding-right: 48px;
        }

        .password-toggle button {
            position: absolute;
            right: 4px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            padding: 8px;
            font-size: 16px;
            transition: var(--transition);
        }

        .password-toggle button:hover {
            color: var(--text-primary);
        }

        .divider {
            display: flex;
            align-items: center;
            gap: 16px;
            margin: 24px 0;
            color: var(--text-muted);
            font-size: 12px;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: var(--border-glass);
        }

        .strength-bar {
            height: 4px;
            border-radius: 4px;
            background: rgba(255,255,255,0.05);
            margin-top: 8px;
            overflow: hidden;
        }

        .strength-bar-fill {
            height: 100%;
            border-radius: 4px;
            transition: all 0.3s ease;
            width: 0;
        }

        .strength-label {
            font-size: 11px;
            margin-top: 4px;
            font-weight: 600;
        }
        .verify-card {
            text-align: center;
            padding: 44px 36px;
        }

        .verify-icon {
            width: 88px;
            height: 88px;
            border-radius: 50%;
            background: linear-gradient(135deg, rgba(34,197,94,0.15), rgba(16,185,129,0.1));
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 42px;
            margin-bottom: 24px;
            animation: pulse 2s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(34,197,94,0.3); }
            50% { box-shadow: 0 0 0 16px rgba(34,197,94,0); }
        }

        .verify-card h2 {
            font-size: 22px;
            font-weight: 800;
            margin-bottom: 10px;
            color: var(--green);
        }

        .verify-card p {
            color: var(--text-secondary);
            font-size: 14px;
            line-height: 1.7;
            margin-bottom: 8px;
        }

        .verify-email-highlight {
            display: inline-block;
            margin: 12px 0;
            padding: 10px 20px;
            background: rgba(99,102,241,0.1);
            border: 1px solid rgba(99,102,241,0.2);
            border-radius: var(--radius-sm);
            color: var(--accent-primary);
            font-weight: 700;
            font-size: 15px;
        }

        .verify-steps {
            text-align: left;
            margin: 24px 0;
            padding: 20px 24px;
            background: var(--bg-glass);
            border: 1px solid var(--border-glass);
            border-radius: var(--radius-sm);
        }

        .verify-steps h4 {
            font-size: 13px;
            font-weight: 700;
            color: var(--text-secondary);
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .verify-steps ol {
            list-style: none;
            counter-reset: steps;
            padding: 0;
        }

        .verify-steps ol li {
            counter-increment: steps;
            padding: 8px 0 8px 36px;
            position: relative;
            font-size: 13px;
            color: var(--text-secondary);
            line-height: 1.5;
        }

        .verify-steps ol li::before {
            content: counter(steps);
            position: absolute;
            left: 0;
            top: 8px;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--accent-primary), var(--accent-secondary));
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 700;
        }

        .btn-login-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 14px 32px;
            font-size: 15px;
            font-weight: 700;
            border: none;
            border-radius: var(--radius-sm);
            background: linear-gradient(135deg, var(--accent-primary), var(--accent-secondary));
            color: white;
            cursor: pointer;
            transition: var(--transition);
            text-decoration: none;
            box-shadow: 0 4px 15px var(--accent-glow);
            margin-top: 8px;
        }

        .btn-login-link:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px var(--accent-glow);
        }
    </style>
</head>
<body>
<div class="auth-container">
    <!-- Brand -->
    <div class="auth-brand animate-in">
        <div class="brand-icon">📖</div>
        <h1>Journey of Ayat</h1>
        <p>Dashboard Guru</p>
    </div>

    <?php if ($registered): ?>
    <!-- Verifikasi Email Notice -->
    <div class="auth-card verify-card animate-in">
        <div class="verify-icon">📧</div>
        <h2>Registrasi Berhasil!</h2>
        <p>Kami telah mengirimkan link verifikasi ke email Anda:</p>
        <div class="verify-email-highlight"><?= htmlspecialchars($registeredEmail) ?></div>

        <div class="verify-steps">
            <h4>Langkah selanjutnya</h4>
            <ol>
                <li>Buka inbox email Anda (cek juga folder Spam/Junk)</li>
                <li>Klik link verifikasi dari <strong>Supabase</strong></li>
                <li>Setelah terverifikasi, kembali ke sini dan login</li>
            </ol>
        </div>

        <a href="login.php" class="btn-login-link">Ke Halaman Login →</a>

        <p style="margin-top:20px; font-size:12px; color:var(--text-muted);">
            Tidak menerima email? Tunggu beberapa menit atau coba daftar kembali.
        </p>
    </div>
    <?php else: ?>
    <!-- Register Card -->
    <div class="auth-card animate-in">
        <h2>Buat Akun Baru ✨</h2>
        <p class="subtitle">Daftar untuk mulai memantau siswa Anda.</p>

        <?php if (!empty($error)): ?>
        <div class="alert alert-error" id="alertError">
            ⚠️ <?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>

        <form method="POST" action="register.php" id="registerForm" novalidate>
            <div class="form-group">
                <label for="nama">Nama Lengkap</label>
                <input
                    type="text"
                    id="nama"
                    name="nama"
                    placeholder="Masukkan nama lengkap"
                    value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>"
                    required
                    autocomplete="name"
                >
            </div>

            <div class="form-group">
                <label for="email">Email</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="contoh@email.com"
                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                    required
                    autocomplete="email"
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="password-toggle">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Minimal 6 karakter"
                        required
                        autocomplete="new-password"
                        oninput="checkStrength(this.value)"
                    >
                    <button type="button" onclick="togglePassword('password', this)" aria-label="Tampilkan password">
                        👁️
                    </button>
                </div>
                <div class="strength-bar"><div class="strength-bar-fill" id="strengthFill"></div></div>
                <div class="strength-label" id="strengthLabel"></div>
            </div>

            <div class="form-group">
                <label for="confirm_password">Konfirmasi Password</label>
                <div class="password-toggle">
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Ulangi password"
                        required
                        autocomplete="new-password"
                    >
                    <button type="button" onclick="togglePassword('confirm_password', this)" aria-label="Tampilkan password">
                        👁️
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-auth" id="submitBtn">
                Daftar Sekarang
            </button>
        </form>

        <div class="divider">atau</div>

        <div class="auth-footer">
            Sudah punya akun? <a href="login.php">Masuk</a>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
function togglePassword(id, btn) {
    const input = document.getElementById(id);
    if (input.type === 'password') {
        input.type = 'text';
        btn.textContent = '🙈';
    } else {
        input.type = 'password';
        btn.textContent = '👁️';
    }
}

function checkStrength(val) {
    const fill = document.getElementById('strengthFill');
    const label = document.getElementById('strengthLabel');
    if (!fill || !label) return;
    let score = 0;

    if (val.length >= 6) score++;
    if (val.length >= 10) score++;
    if (/[A-Z]/.test(val)) score++;
    if (/[0-9]/.test(val)) score++;
    if (/[^A-Za-z0-9]/.test(val)) score++;

    const levels = [
        { width: '0%', color: 'transparent', text: '', textColor: '' },
        { width: '20%', color: 'var(--red)', text: 'Sangat lemah', textColor: 'var(--red)' },
        { width: '40%', color: 'var(--orange)', text: 'Lemah', textColor: 'var(--orange)' },
        { width: '60%', color: 'var(--yellow)', text: 'Cukup', textColor: 'var(--yellow)' },
        { width: '80%', color: 'var(--blue)', text: 'Kuat', textColor: 'var(--blue)' },
        { width: '100%', color: 'var(--green)', text: 'Sangat kuat', textColor: 'var(--green)' },
    ];

    const level = levels[score] || levels[0];
    fill.style.width = level.width;
    fill.style.background = level.color;
    label.textContent = val.length > 0 ? level.text : '';
    label.style.color = level.textColor;
}

const regForm = document.getElementById('registerForm');
if (regForm) {
    regForm.addEventListener('submit', function(e) {
        const nama = document.getElementById('nama').value.trim();
        const email = document.getElementById('email').value.trim();
        const pass = document.getElementById('password').value;
        const confirm = document.getElementById('confirm_password').value;

        if (!nama || !email || !pass) {
            e.preventDefault();
            alert('Semua field wajib diisi.');
            return;
        }
        if (pass.length < 6) {
            e.preventDefault();
            alert('Password minimal 6 karakter.');
            return;
        }
        if (pass !== confirm) {
            e.preventDefault();
            alert('Konfirmasi password tidak cocok.');
        }
    });
}
</script>
</body>
</html>
