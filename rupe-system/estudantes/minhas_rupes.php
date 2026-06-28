<?php
// ═══════════════════════════════════════════════════════════════
//  estudantes/minhas_rupes.php  —  RUPE Académico · UAN
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
exigir_papel('estudante');

$user = utilizador_sessao();

// ── Dados do estudante ──────────────────────────────────────────
$stmt = $conn->prepare("SELECT id FROM estudantes WHERE utilizador_id = ? LIMIT 1");
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$estudante = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$estudante) { header('Location: dashboard.php'); exit; }
$estudanteId = $estudante['id'];

// ── Filtros ─────────────────────────────────────────────────────
$filtroEstado = $_GET['estado'] ?? '';
$pagina       = max(1, (int)($_GET['p'] ?? 1));
$porPagina    = 10;
$offset       = ($pagina - 1) * $porPagina;

$estadosValidos = ['pendente', 'pago', 'expirado', 'cancelado'];

$where  = "WHERE r.estudante_id = ?";
$params = [$estudanteId];
$types  = 'i';

if ($filtroEstado && in_array($filtroEstado, $estadosValidos)) {
    $where  .= " AND r.estado = ?";
    $params[] = $filtroEstado;
    $types   .= 's';
}

// Total
$stmtC = $conn->prepare("SELECT COUNT(*) as n FROM rupes r $where");
$stmtC->bind_param($types, ...$params);
$stmtC->execute();
$total = (int)$stmtC->get_result()->fetch_assoc()['n'];
$stmtC->close();
$totalPaginas = max(1, (int)ceil($total / $porPagina));

// Dados
$stmtD = $conn->prepare("
    SELECT r.id, r.referencia, r.entidade, r.valor,
           r.estado, r.expira_em, r.criado_em, r.descricao,
           t.descricao AS tipo
      FROM rupes r
      JOIN tipos_taxa t ON t.id = r.tipo_taxa_id
    $where
    ORDER BY r.criado_em DESC
    LIMIT ? OFFSET ?
");
$stmtD->bind_param($types . 'ii', ...[...$params, $porPagina, $offset]);
$stmtD->execute();
$rupes = $stmtD->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtD->close();

// Contagem por estado (para os tabs)
$contagens = ['pendente' => 0, 'pago' => 0, 'expirado' => 0, 'cancelado' => 0];
$stmtCount = $conn->prepare("SELECT estado, COUNT(*) as n FROM rupes WHERE estudante_id = ? GROUP BY estado");
$stmtCount->bind_param('i', $estudanteId);
$stmtCount->execute();
foreach ($stmtCount->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
    $contagens[$row['estado']] = (int)$row['n'];
}
$stmtCount->close();

$estadoConfig = [
    'pendente'  => ['Pendente',  '#FFFBEB', '#92400E', '#FFB020'],
    'pago'      => ['Pago',      '#ECFDF5', '#065F46', '#00C48C'],
    'expirado'  => ['Expirado',  '#F1F5F9', '#475569', '#94A3B8'],
    'cancelado' => ['Cancelado', '#FFF1F2', '#9F1239', '#FF5A5F'],
];

function formatAOA(float $v): string {
    return number_format($v, 2, ',', '.') . ' Kz';
}

$primeiroNome = explode(' ', $user['nome'])[0];
$iniciais = strtoupper(substr(explode(' ', $user['nome'])[0], 0, 1) . (isset(explode(' ', $user['nome'])[1]) ? substr(explode(' ', $user['nome'])[1], 0, 1) : ''));
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Minhas RUPEs — RUPE Académico</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../css/meu_rupe.css">
</head>
<body>

<div class="layout">

  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <a href="dashboard.php" class="sidebar-logo">
      <div class="logo-icon">
        <svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      </div>
      <div>
        <div class="logo-text">RUPE Académico</div>
        <div class="logo-sub">Área do Estudante</div>
      </div>
    </a>
    <nav class="sidebar-nav">
      <div class="nav-section">
        <div class="nav-label">Principal</div>
        <a href="dashboard.php" class="nav-item">
          <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
          Início
        </a>
      </div>
      <div class="nav-section">
        <div class="nav-label">Pagamentos</div>
        <a href="minhas_rupes.php" class="nav-item active">
          <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
          Minhas RUPEs
        </a>
        <a href="historico.php" class="nav-item">
          <svg viewBox="0 0 24 24"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
          Histórico
        </a>
      </div>
    </nav>
    <div class="sidebar-footer">
      <div class="user-card">
        <div class="user-avatar"><?= $iniciais ?></div>
        <div>
          <div class="user-name"><?= htmlspecialchars($primeiroNome) ?></div>
          <div class="user-role">Estudante</div>
        </div>
      </div>
      <a href="../logout.php" class="logout-btn">
        <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        Terminar sessão
      </a>
    </div>
  </aside>

  <div class="overlay" id="overlay" onclick="fecharMenu()"></div>

  <div class="content">
    <div class="topbar-mobile">
      <span class="topbar-mobile-brand">RUPE Académico</span>
      <button class="menu-toggle" onclick="abrirMenu()">
        <svg viewBox="0 0 24 24"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
      </button>
    </div>

    <div class="page">

      <div class="page-header">
        <div>
          <h1 class="page-title">Minhas RUPEs</h1>
          <p class="page-subtitle">Histórico de todas as referências de pagamento geradas</p>
        </div>
        <a href="dashboard.php#gerar" class="btn-primary">
          <svg viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          Nova RUPE
        </a>
      </div>

      <!-- Tabs de filtro -->
      <div class="tabs">
        <a href="?estado=" class="tab <?= $filtroEstado === '' ? 'active' : '' ?>">
          Todas
          <span class="tab-count"><?= array_sum($contagens) ?></span>
        </a>
        <?php foreach (['pendente','pago','expirado','cancelado'] as $est):
          [$label] = $estadoConfig[$est];
        ?>
        <a href="?estado=<?= $est ?>" class="tab <?= $filtroEstado === $est ? 'active' : '' ?>">
          <?= $label ?>
          <span class="tab-count"><?= $contagens[$est] ?></span>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- Lista -->
      <?php if (empty($rupes)): ?>
      <div class="empty-state">
        <div class="empty-icon">
          <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        </div>
        <p class="empty-title">
          <?= $filtroEstado ? 'Nenhuma RUPE ' . $filtroEstado . 'a' : 'Ainda não tem RUPEs' ?>
        </p>
        <p class="empty-desc">
          <?= $filtroEstado ? 'Tente outro filtro.' : 'Volte ao início e gere a sua primeira referência de pagamento.' ?>
        </p>
        <a href="dashboard.php" class="btn-primary" style="display:inline-flex;margin:0 auto;">
          <svg viewBox="0 0 24 24"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
          Voltar ao início
        </a>
      </div>

      <?php else: ?>
      <div class="rupes-list">
        <?php foreach ($rupes as $rupe):
          [$label, $bg, $cor, $dot] = $estadoConfig[$rupe['estado']] ?? ['—','#F1F5F9','#64748B','#94A3B8'];
          $diasResto = max(0, (int)ceil((strtotime($rupe['expira_em']) - time()) / 86400));
          $urgente   = $rupe['estado'] === 'pendente' && $diasResto <= 1;
          $iconeBg   = $rupe['estado'] === 'pago' ? '#ECFDF5' : ($rupe['estado'] === 'pendente' ? '#FFFBEB' : '#F1F5F9');
          $iconeClr  = $rupe['estado'] === 'pago' ? 'var(--success)' : ($rupe['estado'] === 'pendente' ? 'var(--warning)' : 'var(--muted2)');
        ?>
        <a href="detalhe_rupe.php?id=<?= $rupe['id'] ?>" class="rupe-card <?= $rupe['estado'] ?>">
          <div class="rupe-icon-wrap" style="background:<?= $iconeBg ?>;">
            <svg viewBox="0 0 24 24" style="stroke:<?= $iconeClr ?>;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
          </div>

          <div class="rupe-info">
            <div class="rupe-tipo"><?= htmlspecialchars($rupe['tipo']) ?></div>
            <div class="rupe-meta">
              <span class="rupe-ref">Ref: <?= htmlspecialchars($rupe['referencia']) ?></span>
              <span class="rupe-data"><?= date('d/m/Y', strtotime($rupe['criado_em'])) ?></span>
              <span class="badge" style="background:<?= $bg ?>;color:<?= $cor ?>;"><?= $label ?></span>
            </div>
          </div>

          <div class="rupe-direita">
            <div class="rupe-valor"><?= formatAOA($rupe['valor']) ?></div>
            <?php if ($rupe['estado'] === 'pendente'): ?>
            <div class="rupe-expira <?= $urgente ? 'urgente' : '' ?>">
              <?= $diasResto === 0 ? 'Expira hoje' : ($diasResto === 1 ? '1 dia restante' : "Expira em $diasResto dias") ?>
            </div>
            <?php else: ?>
            <div class="rupe-expira">
              <?= date('d/m/Y', strtotime($rupe['expira_em'])) ?>
            </div>
            <?php endif; ?>
          </div>
        </a>
        <?php endforeach; ?>
      </div>

      <!-- Paginação -->
      <?php if ($totalPaginas > 1): ?>
      <div class="pagination">
        <span class="pagination-info">Página <?= $pagina ?> de <?= $totalPaginas ?></span>
        <div class="pagination-pages">
          <a href="?estado=<?= urlencode($filtroEstado) ?>&p=<?= $pagina-1 ?>" class="page-btn <?= $pagina<=1?'disabled':'' ?>">
            <svg viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"/></svg>
          </a>
          <?php for($i=max(1,$pagina-2);$i<=min($totalPaginas,$pagina+2);$i++): ?>
          <a href="?estado=<?= urlencode($filtroEstado) ?>&p=<?= $i ?>" class="page-btn <?= $i===$pagina?'active':'' ?>"><?= $i ?></a>
          <?php endfor; ?>
          <a href="?estado=<?= urlencode($filtroEstado) ?>&p=<?= $pagina+1 ?>" class="page-btn <?= $pagina>=$totalPaginas?'disabled':'' ?>">
            <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"/></svg>
          </a>
        </div>
      </div>
      <?php endif; ?>
      <?php endif; ?>

    </div>
  </div>
</div>

<script>
  function abrirMenu() {
    document.getElementById('sidebar').classList.add('open');
    document.getElementById('overlay').classList.add('open');
  }
  function fecharMenu() {
    document.getElementById('sidebar').classList.remove('open');
    document.getElementById('overlay').classList.remove('open');
  }
</script>
</body>
</html>