<?php
// ═══════════════════════════════════════════════════════════════
//  estudantes/detalhe_rupe.php  —  RUPE Académico · UAN
//  Mostra os dados de pagamento de uma RUPE específica.
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
exigir_papel('estudante');

$user  = utilizador_sessao();
$rupeId = (int)($_GET['id'] ?? 0);
$nova   = isset($_GET['nova']);

if (!$rupeId) {
    header('Location: dashboard.php');
    exit;
}

// ── Carregar RUPE (só do estudante logado) ──────────────────────
$stmt = $conn->prepare("
    SELECT r.id, r.referencia, r.entidade, r.valor,
           r.estado, r.expira_em, r.criado_em, r.descricao,
           t.descricao AS tipo,
           u.nome AS estudante_nome,
           e.numero_estudante, e.bi,
           c.nome AS curso,
           f.nome AS faculdade
      FROM rupes r
      JOIN tipos_taxa t   ON t.id = r.tipo_taxa_id
      JOIN estudantes e   ON e.id = r.estudante_id
      JOIN utilizadores u ON u.id = e.utilizador_id
      JOIN cursos c       ON c.id = e.curso_id
      JOIN faculdades f   ON f.id = e.faculdade_id
     WHERE r.id = ? AND e.utilizador_id = ?
     LIMIT 1
");
$stmt->bind_param('ii', $rupeId, $user['id']);
$stmt->execute();
$rupe = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$rupe) {
    header('Location: dashboard.php');
    exit;
}

$estadoCor = [
    'pendente'  => ['#FFFBEB', '#92400E', '#FFB020'],
    'pago'      => ['#ECFDF5', '#065F46', '#00C48C'],
    'expirado'  => ['#F1F5F9', '#475569', '#94A3B8'],
    'cancelado' => ['#FFF1F2', '#9F1239', '#FF5A5F'],
];
[$bg, $cor, $dot] = $estadoCor[$rupe['estado']] ?? ['#F1F5F9', '#475569', '#94A3B8'];

$expirado  = strtotime($rupe['expira_em']) < time();
$diasResto = max(0, (int)ceil((strtotime($rupe['expira_em']) - time()) / 86400));

function formatAOA(float $v): string {
    return number_format($v, 2, ',', '.') . ' Kz';
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Detalhe RUPE — RUPE Académico</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../css/detalhe_rupe.css">
</head>
<body>

<!-- Topbar -->
<header class="topbar">
  <a href="dashboard.php" class="topbar-brand">
    <div class="logo-icon">
      <svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
    </div>
    <span class="logo-text">RUPE Académico</span>
  </a>
  <a href="dashboard.php" class="btn-ghost">
    <svg viewBox="0 0 24 24"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
    Voltar
  </a>
</header>

<main class="main">

  <!-- Breadcrumb -->
  <div class="breadcrumb">
    <a href="dashboard.php">Início</a>
    <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"/></svg>
    <a href="minhas_rupes.php">Minhas RUPEs</a>
    <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"/></svg>
    <span><?= htmlspecialchars($rupe['referencia']) ?></span>
  </div>

  <!-- Alerta nova RUPE -->
  <?php if ($nova): ?>
  <div class="alert-success">
    <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
    <div>
      <p>RUPE gerada com sucesso!</p>
      <p>Use os dados abaixo para efectuar o pagamento no seu banco.</p>
    </div>
  </div>
  <?php endif; ?>

  <!-- Card principal -->
  <div class="card">

    <!-- Header com referência e valor -->
    <div class="card-top">
      <div class="card-top-row">
        <div>
          <p class="card-top-label">Referência de pagamento</p>
          <p class="card-top-ref"><?= htmlspecialchars($rupe['referencia']) ?></p>
          <p class="card-top-desc"><?= htmlspecialchars($rupe['descricao']) ?></p>
        </div>
        <div class="estado-badge" style="color:<?= $dot ?>;">
          <?= ucfirst($rupe['estado']) ?>
        </div>
      </div>
      <div class="valor-destaque">
        <div class="valor-amount"><?= formatAOA($rupe['valor']) ?></div>
        <div class="valor-sub">Valor total a pagar · Kwanzas (AOA)</div>
      </div>
    </div>

    <div class="card-body">

      <!-- Dados de pagamento -->
      <div class="pay-section">
        <div class="pay-section-title">Dados para pagamento bancário</div>
        <div class="pay-grid">
          <div class="pay-field">
            <div class="pay-label">Entidade</div>
            <div class="pay-value mono"><?= htmlspecialchars($rupe['entidade']) ?></div>
          </div>
          <div class="pay-field">
            <div class="pay-label">Referência</div>
            <div class="pay-value mono"><?= htmlspecialchars($rupe['referencia']) ?></div>
          </div>
          <div class="pay-field">
            <div class="pay-label">Valor</div>
            <div class="pay-value big"><?= formatAOA($rupe['valor']) ?></div>
          </div>
          <div class="pay-field">
            <div class="pay-label">Tipo de taxa</div>
            <div class="pay-value"><?= htmlspecialchars($rupe['tipo']) ?></div>
          </div>
        </div>
      </div>

      <!-- Dados do estudante -->
      <div class="pay-section">
        <div class="pay-section-title">Dados do estudante</div>
        <div class="pay-grid">
          <div class="pay-field">
            <div class="pay-label">Nome</div>
            <div class="pay-value"><?= htmlspecialchars($rupe['estudante_nome']) ?></div>
          </div>
          <div class="pay-field">
            <div class="pay-label">Nº de estudante</div>
            <div class="pay-value mono"><?= htmlspecialchars($rupe['numero_estudante']) ?></div>
          </div>
          <div class="pay-field">
            <div class="pay-label">Curso</div>
            <div class="pay-value"><?= htmlspecialchars($rupe['curso']) ?></div>
          </div>
          <div class="pay-field">
            <div class="pay-label">Faculdade</div>
            <div class="pay-value"><?= htmlspecialchars($rupe['faculdade']) ?></div>
          </div>
        </div>
      </div>

      <!-- Validade -->
      <?php if ($rupe['estado'] === 'pendente'): ?>
      <div class="validade-box <?= $diasResto <= 1 ? 'urgente' : '' ?>">
        <div class="validade-left">
          <div class="validade-icon" style="background:<?= $diasResto <= 1 ? '#FFFBEB' : 'var(--blue-light)' ?>;">
            <svg viewBox="0 0 24 24" style="stroke:<?= $diasResto <= 1 ? 'var(--warning)' : 'var(--blue)' ?>;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          </div>
          <div>
            <div class="validade-label">Válida até</div>
            <div class="validade-data"><?= date('d/m/Y \à\s H:i', strtotime($rupe['expira_em'])) ?></div>
          </div>
        </div>
        <span class="validade-dias" style="background:<?= $diasResto <= 1 ? '#FFFBEB' : 'var(--blue-light)' ?>;color:<?= $diasResto <= 1 ? 'var(--warning)' : 'var(--blue)' ?>;">
          <?= $diasResto === 0 ? 'Expira hoje' : ($diasResto === 1 ? '1 dia restante' : "$diasResto dias") ?>
        </span>
      </div>

      <!-- Instruções de pagamento -->
      <div class="pay-section">
        <div class="pay-section-title">Como efectuar o pagamento</div>
        <div class="steps-pay">
          <div class="step-pay">
            <div class="step-num">1</div>
            <div class="step-text">Aceda ao seu banco (ATM, internet banking ou balcão) e seleccione a opção <strong>Pagamento de Serviços</strong>.</div>
          </div>
          <div class="step-pay">
            <div class="step-num">2</div>
            <div class="step-text">Introduza a <strong>entidade <?= htmlspecialchars($rupe['entidade']) ?></strong> e a <strong>referência <?= htmlspecialchars($rupe['referencia']) ?></strong>.</div>
          </div>
          <div class="step-pay">
            <div class="step-num">3</div>
            <div class="step-text">Confirme o valor de <strong><?= formatAOA($rupe['valor']) ?></strong> e autorize o pagamento.</div>
          </div>
          <div class="step-pay">
            <div class="step-num">4</div>
            <div class="step-text">O sistema é <strong>notificado automaticamente</strong>. Não é necessário enviar comprovativo.</div>
          </div>
        </div>
      </div>
      <?php endif; ?>

      <?php if ($rupe['estado'] === 'pago'): ?>
      <div style="background:#ECFDF5;border:1px solid #A7F3D0;border-radius:12px;padding:20px 24px;display:flex;align-items:center;gap:14px;">
        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#00C48C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        <div>
          <p style="font-size:15px;font-weight:600;color:#065F46;">Pagamento confirmado</p>
          <p style="font-size:13px;color:#047857;margin-top:2px;">Este pagamento foi processado e confirmado pelo sistema bancário.</p>
        </div>
      </div>
      <?php endif; ?>

    </div><!-- /card-body -->

    <!-- Acções -->
    <div class="card-footer">
      <?php if ($rupe['estado'] === 'pendente'): ?>
      <button onclick="window.print()" class="btn-primary">
        <svg viewBox="0 0 24 24"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
        Imprimir / Guardar PDF
      </button>
      <?php endif; ?>
      <a href="minhas_rupes.php" class="btn-secondary">
        <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        Ver todas as RUPEs
      </a>
      <a href="dashboard.php" class="btn-secondary">
        <svg viewBox="0 0 24 24"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
        Voltar ao início
      </a>
    </div>

  </div><!-- /card -->
</main>
</body>
</html>