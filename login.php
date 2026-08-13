<?php
// login.php — checks email & password against the users table.
session_start();
require __DIR__ . '/db.php';

// Already logged in? Go to dashboard.
if (!empty($_SESSION['user_id'])) {
    header('Location: create_agent.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $mysqli->prepare('SELECT id, email, password, role FROM users WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $res  = $stmt->get_result();
    $user = $res->fetch_assoc();
    $stmt->close();

    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['email']   = $user['email'];
        $_SESSION['role']    = (int) $user['role'];
        header('Location: create_agent.php');
        exit;
    }
    $error = 'Invalid email or password.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — AgentHub</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
        font-family: 'Segoe UI', Roboto, Arial, sans-serif;
        background: linear-gradient(135deg, #4f46e5, #7c3aed);
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .login-card {
        background: #fff;
        width: 360px;
        max-width: 92%;
        padding: 36px 32px;
        border-radius: 14px;
        box-shadow: 0 20px 40px rgba(0,0,0,.25);
    }
    .login-card h1 { font-size: 1.4rem; margin-bottom: 4px; color: #1f2937; }
    .login-card p.sub { color: #6b7280; font-size: .9rem; margin-bottom: 24px; }
    label { display: block; font-weight: 600; font-size: .85rem; margin-bottom: 6px; color: #374151; }
    input {
        width: 100%;
        padding: 11px 12px;
        border: 1px solid #e5e7eb;
        border-radius: 8px;
        font-size: .95rem;
        margin-bottom: 18px;
    }
    input:focus { outline: none; border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79,70,229,.15); }
    button {
        width: 100%;
        background: #4f46e5;
        color: #fff;
        border: none;
        padding: 12px;
        border-radius: 8px;
        font-size: .95rem;
        font-weight: 600;
        cursor: pointer;
    }
    button:hover { background: #4338ca; }
    .error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #b91c1c;
        padding: 10px 12px;
        border-radius: 8px;
        font-size: .85rem;
        margin-bottom: 18px;
    }
    .brand { text-align: center; font-size: 1.6rem; margin-bottom: 16px; }
</style>
</head>
<body>
    <form class="login-card" method="post" action="">
        <div class="brand">⚡ AgentHub</div>
        <h1>Sign in</h1>
        <p class="sub">Enter your credentials to continue.</p>

        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <label for="email">Email</label>
        <input type="email" id="email" name="email" placeholder="you@example.com"
               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required autofocus>

        <label for="password">Password</label>
        <input type="password" id="password" name="password" placeholder="••••••••" required>

        <button type="submit">Sign in</button>
    </form>
<?php include __DIR__ . '/theme.php'; ?>
</body>
</html>
