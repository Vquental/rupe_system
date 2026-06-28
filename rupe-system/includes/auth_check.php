<?php
define('AUTH_DEV_BYPASS', false);

if (!AUTH_DEV_BYPASS) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['utilizador_id'])) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        header('Location: /rupe-system/login.php');
        exit;
    }
}

function exigir_papel(string $papel): void {
    if (AUTH_DEV_BYPASS) return;

    if (($_SESSION['papel'] ?? '') !== $papel) {
        http_response_code(403);
        $destino = ($_SESSION['papel'] === 'admin')
            ? '/rupe-system/admin/dashboard.php'
            : '/rupe-system/estudantes/dashboard.php';
        header('Location: ' . $destino);
        exit;
    }
}

function utilizador_sessao(): array {
    if (AUTH_DEV_BYPASS) {
        return [
            'id'    => 0,
            'nome'  => 'Dev User',
            'papel' => 'admin',
            'email' => 'dev@local',
        ];
    }
    return [
        'id'    => $_SESSION['utilizador_id'] ?? null,
        'nome'  => $_SESSION['nome']          ?? '',
        'papel' => $_SESSION['papel']         ?? '',
        'email' => $_SESSION['email']         ?? '',
    ];
}