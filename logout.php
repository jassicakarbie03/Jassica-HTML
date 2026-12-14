<?php
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    http_response_code(405);
    exit("Metode permintaan tidak diizinkan.");
}

session_start();
$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $cookieParams = session_get_cookie_params();
    setcookie(session_name(), "", [
        "expires" => time() - 42000,
        "path" => $cookieParams["path"],
        "domain" => $cookieParams["domain"],
        "secure" => $cookieParams["secure"],
        "httponly" => $cookieParams["httponly"],
        "samesite" => isset($cookieParams["samesite"])
            ? $cookieParams["samesite"]
            : "Lax"
    ]);
}

session_destroy();

header("Location: labalaba.html");
exit;
