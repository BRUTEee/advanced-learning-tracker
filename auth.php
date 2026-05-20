<?php
if (session_status() === PHP_SESSION_NONE) {
    $sessionPath = (string) session_save_path();

    if ($sessionPath === "" || !is_dir($sessionPath) || !is_writable($sessionPath)) {
        $fallbackSessionPath = __DIR__ . DIRECTORY_SEPARATOR . ".sessions";

        if (!is_dir($fallbackSessionPath)) {
            mkdir($fallbackSessionPath, 0775, true);
        }

        if (is_dir($fallbackSessionPath) && is_writable($fallbackSessionPath)) {
            session_save_path($fallbackSessionPath);
        }
    }

    session_start();
}

require_once "db.php";

function current_user_id(): ?int
{
    return isset($_SESSION["user_id"]) ? (int) $_SESSION["user_id"] : null;
}

function current_user_name(): string
{
    return (string) ($_SESSION["user_name"] ?? "");
}

function current_user_email(): string
{
    return (string) ($_SESSION["user_email"] ?? "");
}

function is_logged_in(): bool
{
    return current_user_id() !== null;
}

function require_login(string $mode = "page"): int
{
    $userId = current_user_id();

    if ($userId !== null) {
        return $userId;
    }

    if ($mode === "json") {
        json_response([
            "success" => false,
            "auth_required" => true,
            "message" => "Please sign in to continue.",
        ], 401);
    }

    header("Location: login.php");
    exit;
}

function fetch_user_by_email(mysqli $conn, string $email): ?array
{
    $statement = $conn->prepare("SELECT * FROM users WHERE email = ?");
    $statement->bind_param("s", $email);
    $statement->execute();
    $result = $statement->get_result();
    $user = $result->fetch_assoc();
    $statement->close();

    return $user ?: null;
}

function fetch_user_by_id(mysqli $conn, int $id): ?array
{
    $statement = $conn->prepare("SELECT id, full_name, email, created_at FROM users WHERE id = ?");
    $statement->bind_param("i", $id);
    $statement->execute();
    $result = $statement->get_result();
    $user = $result->fetch_assoc();
    $statement->close();

    return $user ?: null;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION["user_id"] = (int) $user["id"];
    $_SESSION["user_name"] = (string) $user["full_name"];
    $_SESSION["user_email"] = (string) $user["email"];
}

function logout_user(): void
{
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), "", time() - 42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
    }

    session_destroy();
}

function normalize_email(string $value): string
{
    return strtolower(trim($value));
}

function claim_initial_learning_data(mysqli $conn, int $userId): void
{
    $countRow = $conn->query("SELECT COUNT(*) AS total FROM users")->fetch_assoc();
    $userCount = (int) ($countRow["total"] ?? 0);

    if ($userCount !== 1) {
        return;
    }

    $conn->begin_transaction();

    try {
        $statement = $conn->prepare("UPDATE learning_topics SET user_id = ? WHERE user_id IS NULL");
        $statement->bind_param("i", $userId);
        $statement->execute();
        $statement->close();

        $statement = $conn->prepare("UPDATE learning_activity SET user_id = ? WHERE user_id IS NULL");
        $statement->bind_param("i", $userId);
        $statement->execute();
        $statement->close();

        $statement = $conn->prepare("UPDATE learning_stats SET user_id = ? WHERE user_id IS NULL");
        $statement->bind_param("i", $userId);
        $statement->execute();
        $statement->close();

        $conn->commit();
    } catch (Throwable $error) {
        $conn->rollback();
        throw $error;
    }
}
?>
