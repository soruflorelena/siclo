<?php
// Sesión independiente por pestaña: cada pestaña lleva su identificador (t) y usa su propia cookie.
$tab = (string) ($_GET['t'] ?? $_POST['t'] ?? '');

if (!preg_match('/^[a-f0-9]{16}$/', $tab)) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        // La pestaña no trae identificador: se toma el suyo (o uno nuevo) y se recarga la página con él
        $url = json_encode($_SERVER['REQUEST_URI'] ?? '/', JSON_UNESCAPED_SLASHES);
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><script>'
            . 'var t = sessionStorage.getItem("siclo_t");'
            . 'if (!/^[a-f0-9]{16}$/.test(t || "")) {'
            . '  var b = new Uint8Array(8); crypto.getRandomValues(b);'
            . '  t = Array.from(b, function (x) { return ("0" + x.toString(16)).slice(-2); }).join("");'
            . '  sessionStorage.setItem("siclo_t", t);'
            . '}'
            . 'var u = ' . $url . ';'
            . 'location.replace(u + (u.indexOf("?") === -1 ? "?" : "&") + "t=" + t);'
            . '</script></head><body></body></html>';
        exit;
    }
    $tab = bin2hex(random_bytes(8));
}

define('SICLO_TAB', $tab);

session_name('SICLO' . $tab);
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
session_start();

// Enlaces y formularios conservan el identificador de la pestaña
ini_set('url_rewriter.tags', 'a=href,area=href,form=');
output_add_rewrite_var('t', $tab);

// Las redirecciones también lo conservan
header_register_callback(function () use ($tab) {
    foreach (headers_list() as $h) {
        if (stripos($h, 'Location:') === 0) {
            $url = trim(substr($h, 9));
            if (!preg_match('/[?&]t=/', $url)) {
                header('Location: ' . $url . (strpos($url, '?') === false ? '?' : '&') . 't=' . $tab);
            }
        }
    }
});
