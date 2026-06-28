<?php
// ═══════════════════════════════════════════════════════════════
//  config/db.php
//  Ligação à base de dados do RUPE Académico · UAN
//  Incluir em todos os ficheiros PHP com: include("config/db.php");
// ═══════════════════════════════════════════════════════════════

define('DB_HOST',    'localhost');
define('DB_USER',    'root');        // alterar em produção
define('DB_PASS',    '');            // alterar em produção
define('DB_NAME',    'rupe_system');
define('DB_CHARSET', 'utf8mb4');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Verificar ligação
if ($conn->connect_error) {
    // Em produção: nunca mostrar detalhes ao utilizador
    error_log("[RUPE] Falha na ligação à BD: " . $conn->connect_error);
    http_response_code(503);
    die("Serviço temporariamente indisponível. Por favor tente mais tarde.");
}

// Forçar UTF-8 em todas as queries
$conn->set_charset(DB_CHARSET);

// Fuso horário Angola (UTC+1 — WAT, sem horário de Verão)
$conn->query("SET time_zone = '+01:00'");