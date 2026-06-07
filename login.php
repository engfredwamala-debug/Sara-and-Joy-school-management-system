<?php
require_once 'config.php';

// Check if user is already logged in
if (is_logged_in()) {
    redirect_to_dashboard();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = sanitize_input($_POST['username']);
    $password = $_POST['password'];
    
    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password.';
    } else {
        $database = new Database();
        $db = $database->connect();
        
        $query = "SELECT id, username, email, password_hash, full_name, role, branch_id, is_global_bursar 
                  FROM users WHERE username = :username OR email = :username AND is_active = 1";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':username', $username);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (password_verify($password, $user['password_hash'])) {
                // Set session variables
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['branch_id'] = $user['branch_id'];
                $_SESSION['is_global_bursar'] = $user['is_global_bursar'];
                
                redirect_to_dashboard();
            } else {
                $error = 'Invalid username or password.';
            }
        } else {
            $error = 'Invalid username or password.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap');

        * { box-sizing: border-box; margin: 0; padding: 0; }

        html {
            overflow-y: auto;
        }

        body {
            font-family: 'Poppins', 'Segoe UI', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: #0a0f2e;
            overflow-y: auto;
            overflow-x: hidden;
            position: relative;
        }

        /* ── Animated background blobs ── */
        body::before, body::after {
            content: '';
            position: fixed;
            border-radius: 50%;
            filter: blur(80px);
            opacity: 0.35;
            animation: floatBlob 8s ease-in-out infinite alternate;
            pointer-events: none;
        }
        body::before {
            width: 520px; height: 520px;
            background: radial-gradient(circle, #3b5bdb, #1a3a8f);
            top: -120px; left: -120px;
        }
        body::after {
            width: 420px; height: 420px;
            background: radial-gradient(circle, #f0c040, #e67e22);
            bottom: -100px; right: -100px;
            animation-delay: -4s;
        }
        @keyframes floatBlob {
            0%   { transform: translate(0, 0) scale(1); }
            100% { transform: translate(40px, 30px) scale(1.08); }
        }

        /* ── Wrapper ── */
        .login-wrapper {
            width: 100%;
            max-width: 460px;
            position: relative;
            z-index: 10;
        }

        /* ── Glassmorphism card ── */
        .login-card {
            background: rgba(255, 255, 255, 0.06);
            backdrop-filter: blur(22px);
            -webkit-backdrop-filter: blur(22px);
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 24px;
            box-shadow:
                0 32px 80px rgba(0, 0, 0, 0.55),
                inset 0 1px 0 rgba(255, 255, 255, 0.12);
            overflow: hidden;
        }

        /* ── Top accent strip ── */
        .card-accent {
            height: 4px;
            background: linear-gradient(90deg, #3b5bdb, #f0c040, #e84393, #3b5bdb);
            background-size: 300% 100%;
            animation: shimmer 4s linear infinite;
        }
        @keyframes shimmer {
            0%   { background-position: 0% 50%; }
            100% { background-position: 300% 50%; }
        }

        /* ── Banner ── */
        .login-banner {
            padding: 36px 28px 28px;
            text-align: center;
        }

        /* Hexagon logo container */
        .logo-hex-wrap {
            position: relative;
            display: inline-block;
            margin-bottom: 18px;
        }
        .logo-hex {
            width: 108px;
            height: 108px;
            border-radius: 30% 70% 70% 30% / 30% 30% 70% 70%;
            background: linear-gradient(145deg, #ffffff 0%, #e8eeff 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow:
                0 0 0 5px rgba(240, 192, 64, 0.45),
                0 0 0 10px rgba(240, 192, 64, 0.15),
                0 12px 40px rgba(0, 0, 0, 0.5);
            animation: morphShape 6s ease-in-out infinite alternate;
            overflow: hidden;
        }
        @keyframes morphShape {
            0%   { border-radius: 30% 70% 70% 30% / 30% 30% 70% 70%; }
            50%  { border-radius: 50% 50% 30% 70% / 50% 70% 30% 50%; }
            100% { border-radius: 70% 30% 50% 50% / 30% 70% 70% 30%; }
        }
        .logo-hex img {
            width: 88px;
            height: 88px;
            object-fit: contain;
        }

        /* Glowing ring pulse */
        .logo-hex-wrap::after {
            content: '';
            position: absolute;
            inset: -8px;
            border-radius: 40%;
            border: 2px solid rgba(240, 192, 64, 0.5);
            animation: pulseRing 2.5s ease-out infinite;
        }
        @keyframes pulseRing {
            0%   { transform: scale(0.95); opacity: 0.8; }
            70%  { transform: scale(1.15); opacity: 0; }
            100% { transform: scale(1.15); opacity: 0; }
        }

        .login-school-name {
            color: #ffffff;
            font-size: 1.35rem;
            font-weight: 700;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
            text-shadow: 0 2px 12px rgba(0, 0, 0, 0.4);
        }

        .login-motto {
            display: inline-block;
            color: #f0c040;
            font-size: 0.75rem;
            font-weight: 500;
            font-style: italic;
            letter-spacing: 1px;
            background: rgba(240, 192, 64, 0.12);
            border: 1px solid rgba(240, 192, 64, 0.3);
            border-radius: 20px;
            padding: 3px 14px;
            margin-top: 2px;
        }

        /* ── Divider ── */
        .banner-divider {
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.18), transparent);
            margin: 0 28px;
        }

        /* ── Form body ── */
        .login-body {
            padding: 28px 32px 24px;
        }

        .section-label {
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: rgba(255,255,255,0.45);
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .section-label::before,
        .section-label::after {
            content: '';
            flex: 1;
            height: 1px;
            background: rgba(255,255,255,0.12);
        }

        .form-label {
            font-weight: 500;
            color: rgba(255, 255, 255, 0.75);
            font-size: 0.82rem;
            margin-bottom: 6px;
        }

        /* Floating input style */
        .input-wrap {
            position: relative;
            margin-bottom: 18px;
        }
        .input-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: rgba(255,255,255,0.4);
            font-size: 0.85rem;
            transition: color .2s;
            pointer-events: none;
        }
        .input-wrap:focus-within .input-icon {
            color: #f0c040;
        }
        .input-field {
            width: 100%;
            background: rgba(255, 255, 255, 0.07);
            border: 1.5px solid rgba(255, 255, 255, 0.12);
            border-radius: 12px;
            padding: 12px 14px 12px 40px;
            color: #fff;
            font-size: 0.92rem;
            font-family: inherit;
            outline: none;
            transition: border-color .25s, background .25s, box-shadow .25s;
        }
        .input-field::placeholder {
            color: rgba(255,255,255,0.28);
            font-size: 0.88rem;
        }
        .input-field:focus {
            border-color: #f0c040;
            background: rgba(255, 255, 255, 0.1);
            box-shadow: 0 0 0 3px rgba(240, 192, 64, 0.18);
        }

        /* ── Login button ── */
        .btn-login {
            width: 100%;
            border: none;
            border-radius: 12px;
            padding: 13px;
            font-size: 0.95rem;
            font-weight: 700;
            font-family: inherit;
            letter-spacing: 0.8px;
            color: #0a0f2e;
            background: linear-gradient(135deg, #f0c040 0%, #f7a800 100%);
            box-shadow: 0 6px 24px rgba(240, 192, 64, 0.4);
            cursor: pointer;
            transition: transform .2s, box-shadow .2s, filter .2s;
            margin-top: 6px;
            text-transform: uppercase;
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 32px rgba(240, 192, 64, 0.55);
            filter: brightness(1.05);
        }
        .btn-login:active {
            transform: translateY(0);
        }

        /* ── Alert ── */
        .alert-custom {
            background: rgba(220, 53, 69, 0.15);
            border: 1px solid rgba(220, 53, 69, 0.4);
            border-radius: 10px;
            color: #ff8080;
            font-size: 0.83rem;
            padding: 10px 14px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .alert-success-custom {
            background: rgba(40, 167, 69, 0.15);
            border: 1px solid rgba(40, 167, 69, 0.4);
            border-radius: 10px;
            color: #6dffaa;
            font-size: 0.83rem;
            padding: 10px 14px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* ── Footer ── */
        .login-footer {
            padding: 14px 28px;
            text-align: center;
            border-top: 1px solid rgba(255, 255, 255, 0.07);
        }
        .login-footer small {
            color: rgba(255, 255, 255, 0.3);
            font-size: 0.72rem;
            letter-spacing: 0.3px;
        }

        /* ── Floating stars background ── */
        .stars {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 1;
            overflow: hidden;
        }
        .star {
            position: absolute;
            background: white;
            border-radius: 50%;
            opacity: 0;
            animation: twinkle var(--d) ease-in-out infinite var(--delay);
        }
        @keyframes twinkle {
            0%, 100% { opacity: 0; transform: scale(0.5); }
            50%       { opacity: var(--op); transform: scale(1); }
        }
    </style>
</head>
<body>

    <!-- Twinkling stars -->
    <div class="stars" id="stars"></div>

    <div class="login-wrapper">
        <div class="login-card">

            <!-- Rainbow shimmer top line -->
            <div class="card-accent"></div>

            <!-- ── Banner ── -->
            <div class="login-banner">
                <div class="logo-hex-wrap">
                    <div class="logo-hex">
                        <img src="assets/images/logo.jpeg" alt="Sara and Joy Schools Logo">
                    </div>
                </div>
                <p class="login-school-name">Sara and Joy Schools</p>
                <span class="login-motto">✦ The Future Is Bright ✦</span>
            </div>

            <div class="banner-divider"></div>

            <!-- ── Form ── -->
            <div class="login-body">

                <div class="section-label">Staff Portal Login</div>

                <?php if ($error): ?>
                    <div class="alert-custom">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert-success-custom">
                        <i class="fas fa-check-circle"></i> <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <label class="form-label">Username or Email</label>
                    <div class="input-wrap">
                        <i class="fas fa-user input-icon"></i>
                        <input type="text" class="input-field" name="username"
                               placeholder="Enter username or email" required
                               value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                    </div>

                    <label class="form-label">Password</label>
                    <div class="input-wrap" style="margin-bottom:12px;">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" class="input-field" id="password" name="password"
                               placeholder="Enter your password" required>
                    </div>

                    <!-- Show password checkbox -->
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:24px;">
                        <input type="checkbox" id="showPass"
                               style="width:16px;height:16px;cursor:pointer;accent-color:#f0c040;">
                        <label for="showPass"
                               style="color:rgba(255,255,255,0.55);font-size:0.82rem;cursor:pointer;margin:0;user-select:none;">
                            Show password
                        </label>
                    </div>

                    <button type="submit" class="btn-login">
                        <i class="fas fa-sign-in-alt" style="margin-right:8px;"></i>Sign In
                    </button>
                </form>
            </div>

            <!-- ── Footer ── -->
            <div class="login-footer">
                <small><i class="fas fa-shield-alt" style="margin-right:4px;"></i>Sara and Joy Schools Management System &copy; <?php echo date('Y'); ?></small>
            </div>

        </div>
    </div>

    <script>
        // Generate twinkling stars
        const container = document.getElementById('stars');
        for (let i = 0; i < 60; i++) {
            const s = document.createElement('div');
            s.className = 'star';
            const size = Math.random() * 2.5 + 0.5;
            s.style.cssText = `
                width:${size}px; height:${size}px;
                top:${Math.random()*100}%; left:${Math.random()*100}%;
                --d:${(Math.random()*4+2).toFixed(1)}s;
                --delay:-${(Math.random()*6).toFixed(1)}s;
                --op:${(Math.random()*0.6+0.2).toFixed(2)};
            `;
            container.appendChild(s);
        }
        // Show/hide password via checkbox
        document.getElementById('showPass').addEventListener('change', function() {
            document.getElementById('password').type = this.checked ? 'text' : 'password';
        });
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
