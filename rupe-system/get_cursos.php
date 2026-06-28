<?php
// ═══════════════════════════════════════════════════════════════
//  get_cursos.php  —  RUPE Académico · UAN
//  Endpoint AJAX — devolve os cursos de uma faculdade em JSON.
//  Chamado por: admin/criar_estudante.php
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/config/db.php';

header('Content-Type: application/json; charset=utf-8');

$faculdade_id = (int)($_GET['faculdade_id'] ?? 0);

if ($faculdade_id <= 0) {
    echo json_encode([]);
    exit;
}

$stmt = $conn->prepare(
    "SELECT id, nome, grau, duracao_anos
       FROM cursos
      WHERE faculdade_id = ? AND activo = 1
      ORDER BY nome"
);
$stmt->bind_param('i', $faculdade_id);
$stmt->execute();
$result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

echo json_encode($result);