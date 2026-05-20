<?php
include "auth.php";

if (is_logged_in()) {
    header("Location: index.php");
    exit;
}

$email = "";
$error = "";
$notice = "";
$styleVersion = file_exists(__DIR__ . "/style.css") ? (string) filemtime(__DIR__ . "/style.css") : "1";

if (isset($_GET["logged_out"])) {
    $notice = "You have been signed out successfully.";
} elseif (isset($_GET["registered"])) {
    $notice = "Account created successfully. Please sign in.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = normalize_email((string) ($_POST["email"] ?? ""));
    $password = (string) ($_POST["password"] ?? "");

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Enter a valid email address.";
    } elseif ($password === "") {
        $error = "Password is required.";
    } else {
        $user = fetch_user_by_email($conn, $email);

        if (!$user || !password_verify($password, $user["password_hash"])) {
            $error = "Email or password is incorrect.";
        } else {
            login_user($user);
            header("Location: index.php");
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - Advanced Personal Learning Analytics and Roadmap Tracker</title>
    <link rel="stylesheet" href="style.css?v=<?php echo urlencode($styleVersion); ?>">
</head>
<body class="auth-body">
    <main class="auth-shell">
        <section class="auth-panel auth-panel--brand">
            <p class="eyebrow">Advanced Personal Learning Analytics and Roadmap Tracker</p>
            <h1>Sign in to your learning workspace.</h1>
            <p class="auth-copy">
                Keep your roadmap personal, track your own progress, and protect your exports, deadlines, and analytics behind your account.
            </p>
            <div class="auth-feature-list">
                <div class="auth-feature">
                    <strong>Private roadmap</strong>
                    <p>Each user sees only their own learning topics and reports.</p>
                </div>
                <div class="auth-feature">
                    <strong>Deadline alerts</strong>
                    <p>Overdue and due-soon items stay tied to your own plan.</p>
                </div>
                <div class="auth-feature">
                    <strong>Export-ready history</strong>
                    <p>CSV and PDF exports now follow your account session too.</p>
                </div>
            </div>
        </section>

        <section class="auth-panel auth-panel--form">
            <p class="section-label">Welcome Back</p>
            <h2>Sign In</h2>
            <p class="auth-copy">Use your email and password to continue into the tracker.</p>

            <?php if ($notice !== ""): ?>
                <div class="auth-message auth-message--success"><?php echo htmlspecialchars($notice, ENT_QUOTES, "UTF-8"); ?></div>
            <?php endif; ?>

            <?php if ($error !== ""): ?>
                <div class="auth-message auth-message--error"><?php echo htmlspecialchars($error, ENT_QUOTES, "UTF-8"); ?></div>
            <?php endif; ?>

            <form method="post" class="auth-form">
                <label>
                    Email Address
                    <input type="email" name="email" value="<?php echo htmlspecialchars($email, ENT_QUOTES, "UTF-8"); ?>" placeholder="you@example.com" autocomplete="email" inputmode="email" required>
                </label>

                <label>
                    Password
                    <input type="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                </label>

                <button type="submit" class="primary-button auth-submit">Sign In</button>
            </form>

            <p class="auth-switch">
                New here?
                <a href="register.php">Create an account</a>
            </p>
        </section>
    </main>
</body>
</html>
