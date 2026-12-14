<?php
header("Content-Type: application/json; charset=utf-8");

function respond($status, $message, $data = [])
{
    http_response_code($status);
    echo json_encode(array_merge([
        "success" => $status >= 200 && $status < 300,
        "message" => $message
    ], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    respond(405, "Metode permintaan tidak diizinkan.");
}

$isSecure = isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off";
session_set_cookie_params([
    "lifetime" => 0,
    "path" => "/",
    "secure" => $isSecure,
    "httponly" => true,
    "samesite" => "Lax"
]);
session_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    require __DIR__ . "/koneksi.php";

    $action = isset($_POST["action"]) && is_string($_POST["action"])
        ? $_POST["action"]
        : "";
    $username = isset($_POST["username"]) && is_string($_POST["username"])
        ? trim($_POST["username"])
        : "";
    $password = isset($_POST["password"]) && is_string($_POST["password"])
        ? $_POST["password"]
        : "";

    if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/D', $username)) {
        respond(422, "Username wajib diisi, 3-30 karakter, dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.");
    }

    if (strlen($password) < 6) {
        respond(422, "Password wajib diisi dan minimal 6 karakter.");
    }

    if ($action === "register") {
        $weightInput = isset($_POST["berat_badan"]) && is_string($_POST["berat_badan"])
            ? $_POST["berat_badan"]
            : "";
        $heightInput = isset($_POST["tinggi_badan"]) && is_string($_POST["tinggi_badan"])
            ? $_POST["tinggi_badan"]
            : "";

        if (!is_numeric($weightInput) || !is_numeric($heightInput)) {
            respond(422, "Berat badan dan tinggi badan wajib diisi dengan angka.");
        }

        $weight = (float) $weightInput;
        $height = (float) $heightInput;

        if (!is_finite($weight) || $weight < 1 || $weight > 500) {
            respond(422, "Berat badan harus antara 1 dan 500 kg.");
        }

        if (!is_finite($height) || $height < 1 || $height > 300) {
            respond(422, "Tinggi badan harus antara 1 dan 300 cm.");
        }

        $confirmPassword = isset($_POST["confirm_password"]) && is_string($_POST["confirm_password"])
            ? $_POST["confirm_password"]
            : "";

        if ($password !== $confirmPassword) {
            respond(422, "Password dan konfirmasi password tidak sama.");
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $statement = $conn->prepare(
            "INSERT INTO users (username, berat_badan, tinggi_badan, password_hash, role)
             VALUES (?, ?, ?, ?, 'user')"
        );
        $statement->bind_param("sdds", $username, $weight, $height, $passwordHash);
        $statement->execute();
        $statement->close();

        respond(201, "Pendaftaran berhasil. Silakan login.", [
            "username" => $username
        ]);
    }

    if ($action === "login") {
        $statement = $conn->prepare(
            "SELECT id, password_hash, role FROM users WHERE username = ? LIMIT 1"
        );
        $statement->bind_param("s", $username);
        $statement->execute();
        $statement->bind_result($userId, $passwordHash, $role);
        $accountFound = $statement->fetch();
        $statement->close();

        if (!$accountFound || !password_verify($password, $passwordHash)) {
            respond(401, "Username atau password salah.");
        }

        if (!session_regenerate_id(true)) {
            throw new RuntimeException("Gagal memperbarui ID session setelah login.");
        }

        $_SESSION["user_id"] = $userId;
        $_SESSION["username"] = $username;
        $_SESSION["role"] = $role;

        respond(200, "Login berhasil.", [
            "username" => $username,
            "role" => $role
        ]);
    }

    respond(400, "Aksi tidak dikenali.");
} catch (mysqli_sql_exception $error) {
    error_log($error->getMessage());

    if ((int) $error->getCode() === 1062) {
        respond(409, "Username sudah digunakan.");
    }

    respond(500, "Terjadi kesalahan saat mengakses database. Periksa konfigurasi MySQL XAMPP.");
} catch (Throwable $error) {
    error_log($error->getMessage());
    respond(500, "Terjadi kesalahan saat memproses permintaan. Periksa koneksi PHP dan database.");
}
