<?php

require_once __DIR__ . "/includes/auth.php";




if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    header("Location: index.php?pagina=configuracoes");
    exit;

}




jaboo_validar_csrf();





$_SESSION = [];


$parametrosCookie = session_get_cookie_params();


if (ini_get("session.use_cookies")) {

    setcookie(session_name(), "", [
        "expires" => time() - 42000,
        "path" => $parametrosCookie["path"],
        "domain" => $parametrosCookie["domain"],
        "secure" => $parametrosCookie["secure"],
        "httponly" => $parametrosCookie["httponly"],
        "samesite" => $parametrosCookie["samesite"] ?? "Lax"
    ]);

}


session_destroy();



header("Location: login.php");
exit;
