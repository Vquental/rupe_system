<?php
// ═══════════════════════════════════════════════════════════════
//  estudantes/gerar_rupe.php  —  RUPE Académico · UAN
//  Processa o formulário do dashboard e gera a referência RUPE.
//  Referência: mock por agora (pronta para ligar à API real).
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
exigir_papel('estudante');

$user = utilizador_sessao();

// Só aceita POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$tipo_taxa_id = (int)($_POST['tipo_taxa_id'] ?? 0);
$estudante_id = (int)($_POST['estudante_id'] ?? 0);

// ── Validar que o estudante_id pertence ao utilizador logado ────
$stmtChk = $conn->prepare("SELECT id FROM estudantes WHERE id = ? AND utilizador_id = ? LIMIT 1");
$stmtChk->bind_param('ii', $estudante_id, $user['id']);
$stmtChk->execute();
$stmtChk->store_result();
if ($stmtChk->num_rows === 0) {
    header('Location: dashboard.php?erro=invalido');
    exit;
}
$stmtChk->close();

// ── Validar tipo de taxa ─────────────────────────────────────────
$stmtTaxa = $conn->prepare("SELECT id, descricao, valor_base FROM tipos_taxa WHERE id = ? AND activo = 1 LIMIT 1");
$stmtTaxa->bind_param('i', $tipo_taxa_id);
$stmtTaxa->execute();
$taxa = $stmtTaxa->get_result()->fetch_assoc();
$stmtTaxa->close();

if (!$taxa) {
    header('Location: dashboard.php?erro=taxa_invalida');
    exit;
}

// ── Verificar RUPE pendente duplicada ───────────────────────────
$stmtDup = $conn->prepare("
    SELECT id FROM rupes
     WHERE estudante_id = ? AND tipo_taxa_id = ? AND estado = 'pendente'
     LIMIT 1
");
$stmtDup->bind_param('ii', $estudante_id, $tipo_taxa_id);
$stmtDup->execute();
$stmtDup->store_result();
$temPendente = $stmtDup->num_rows > 0;
$stmtDup->close();

if ($temPendente) {
    header('Location: dashboard.php?erro=ja_pendente');
    exit;
}

// ── Gerar referência mock ────────────────────────────────────────
//  Formato: RUP + ano + 8 dígitos aleatórios
//  Quando a API bancária real estiver disponível, substituir
//  este bloco pela chamada ao endpoint POST /referencias/criar
// ────────────────────────────────────────────────────────────────
function gerarReferenciaMock(): string {
    return 'RUP' . date('Y') . str_pad(mt_rand(1, 99999999), 8, '0', STR_PAD_LEFT);
}

// Garantir unicidade
do {
    $referencia = gerarReferenciaMock();
    $stmtUniq = $conn->prepare("SELECT id FROM rupes WHERE referencia = ? LIMIT 1");
    $stmtUniq->bind_param('s', $referencia);
    $stmtUniq->execute();
    $stmtUniq->store_result();
    $existe = $stmtUniq->num_rows > 0;
    $stmtUniq->close();
} while ($existe);

$entidade  = '00040';                           // Entidade bancária mock
$expira_em = date('Y-m-d H:i:s', strtotime('+5 days'));
$descricao = $taxa['descricao'] . ' — ' . date('F Y');
$valor     = $taxa['valor_base'];

// ── Inserir RUPE na BD ──────────────────────────────────────────
$conn->begin_transaction();
try {
    $stmtIns = $conn->prepare("
        INSERT INTO rupes
            (estudante_id, tipo_taxa_id, referencia, entidade, valor, descricao, estado, expira_em)
        VALUES (?, ?, ?, ?, ?, ?, 'pendente', ?)
    ");
    $stmtIns->bind_param('iissdss', $estudante_id, $tipo_taxa_id, $referencia, $entidade, $valor, $descricao, $expira_em);
    $stmtIns->execute();
    $rupeId = $conn->insert_id;
    $stmtIns->close();

    // Auditoria
    $ip  = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $det = "RUPE gerada: $referencia | Taxa: {$taxa['descricao']} | Valor: $valor AOA";
    $stmtAud = $conn->prepare("INSERT INTO auditoria (utilizador_id, acao, detalhe, ip) VALUES (?, 'gerar_rupe', ?, ?)");
    $stmtAud->bind_param('iss', $user['id'], $det, $ip);
    $stmtAud->execute();
    $stmtAud->close();

    $conn->commit();

    // Redirecionar para página de detalhe da RUPE
    header('Location: detalhe_rupe.php?id=' . $rupeId . '&nova=1');
    exit;

} catch (Exception $e) {
    $conn->rollback();
    error_log('[RUPE] gerar_rupe: ' . $e->getMessage());
    header('Location: dashboard.php?erro=falha_gerar');
    exit;
}