<?php
include "auth.php";

if (is_logged_in()) {
    header("Location: index.php");
    exit;
}

$fullName = "";
$email = "";
$error = "";
$styleVersion = file_exists(__DIR__ . "/style.css") ? (string) filemtime(__DIR__ . "/style.css") : "1";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $fullName = limit_text((string) ($_POST["full_name"] ?? ""), 120);
    $email = normalize_email((string) ($_POST["email"] ?? ""));
    $password = (string) ($_POST["password"] ?? "");
    $confirmPassword = (string) ($_POST["confirm_password"] ?? "");

    if ($fullName === "") {
        $error = "Full name is required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Enter a valid email address.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters long.";
    } elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match.";
    } elseif (fetch_user_by_email($conn, $email)) {
        $error = "An account already exists for that email address.";
    } else {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $statement = $conn->prepare("INSERT INTO users (full_name, email, password_hash) VALUES (?, ?, ?)");
        $statement->bind_param("sss", $fullName, $email, $passwordHash);
        $statement->execute();
        $statement->close();

        $newUser = fetch_user_by_email($conn, $email);

        if ($newUser) {
            claim_initial_learning_data($conn, (int) $newUser["id"]);
            login_user($newUser);
            header("Location: index.php");
            exit;
        }

        header("Location: login.php?registered=1");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account - Advanced Personal Learning Analytics and Roadmap Tracker</title>
    <link rel="stylesheet" href="style.css?v=<?php echo urlencode($styleVersion); ?>">
</head>
<body class="auth-body">
    <main class="auth-shell">
        <section class="auth-panel auth-panel--brand">
            <p class="eyebrow">Advanced Personal Learning Analytics and Roadmap Tracker</p>
            <h1>Create your personal learning account.</h1>
            <p class="auth-copy">
                Your account keeps roadmap data, reports, and deadline tracking personal to you. If this is the first account in the project, existing tracker data will be claimed into it automatically.
            </p>
            <div class="auth-feature-list">
                <div class="auth-feature">
                    <strong>Personal analytics</strong>
                    <p>Progress, streaks, and learning summaries stay attached to your account.</p>
                </div>
                <div class="auth-feature">
                    <strong>Safer collaboration</strong>
                    <p>Multiple users can use the same app without mixing roadmap data.</p>
                </div>
                <div class="auth-feature">
                    <strong>Future-ready product flow</strong>
                    <p>This sets up the project for reminders, profile settings, and more.</p>
                </div>
            </div>
        </section>

        <section class="auth-panel auth-panel--form">
            <p class="section-label">Create Account</p>
            <h2>Get Started</h2>
            <p class="auth-copy">Create a secure login so the tracker becomes your own workspace.</p>

            <?php if ($error !== ""): ?>
                <div class="auth-message auth-message--error"><?php echo htmlspecialchars($error, ENT_QUOTES, "UTF-8"); ?></div>
            <?php endif; ?>

            <form method="post" class="auth-form">
                <label>
                    Full Name
                    <input type="text" name="full_name" value="<?php echo htmlspecialchars($fullName, ENT_QUOTES, "UTF-8"); ?>" placeholder="Your name" autocomplete="name" required>
                </label>

                <label>
                    Email Address
                    <input type="email" name="email" value="<?php echo htmlspecialchars($email, ENT_QUOTES, "UTF-8"); ?>" placeholder="you@example.com" autocomplete="email" inputmode="email" required>
                </label>

                <label>
                    Password
                    <input type="password" name="password" placeholder="Minimum 8 characters" autocomplete="new-password" minlength="8" required>
                </label>

                <label>
                    Confirm Password
                    <input type="password" name="confirm_password" placeholder="Repeat your password" autocomplete="new-password" minlength="8" required>
                </label>

                <button type="submit" class="primary-button auth-submit">Create Account</button>
            </form>

            <p class="auth-switch">
                Already have an account?
                <a href="login.php">Sign in here</a>
            </p>
        </section>
    </main>
</body>
</html>
