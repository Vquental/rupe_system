<?php
// ═══════════════════════════════════════════════════════════════
//  estudantes/dashboard.php  —  RUPE Académico · UAN
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
exigir_papel('estudante');

$user = utilizador_sessao();

// ── Dados do estudante ──────────────────────────────────────────
$stmt = $conn->prepare("
    SELECT e.id, e.numero_estudante, e.bi, e.regime,
           e.ano_curricular, e.ano_letivo, e.estado,
           c.nome AS curso, f.nome AS faculdade, f.sigla AS faculdade_sigla
      FROM estudantes e
      JOIN cursos c     ON c.id = e.curso_id
      JOIN faculdades f ON f.id = e.faculdade_id
     WHERE e.utilizador_id = ?
     LIMIT 1
");
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$estudante = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$estudante) {
    // Conta sem ficha de estudante — não devia acontecer mas protege
    session_destroy();
    header('Location: /login.php?erro=sem_ficha');
    exit;
}

$estudanteId = $estudante['id'];

// ── Métricas do estudante ───────────────────────────────────────
$r = $conn->prepare("SELECT COUNT(*) as n FROM rupes WHERE estudante_id = ? AND estado = 'pendente'");
$r->bind_param('i', $estudanteId); $r->execute();
$pendentes = (int)$r->get_result()->fetch_assoc()['n']; $r->close();

$r = $conn->prepare("SELECT COUNT(*) as n FROM rupes WHERE estudante_id = ? AND estado = 'pago'");
$r->bind_param('i', $estudanteId); $r->execute();
$pagas = (int)$r->get_result()->fetch_assoc()['n']; $r->close();

$r = $conn->prepare("SELECT COALESCE(SUM(p.valor_pago),0) as total FROM pagamentos p JOIN rupes ru ON ru.id = p.rupe_id WHERE ru.estudante_id = ? AND p.estado = 'confirmado'");
$r->bind_param('i', $estudanteId); $r->execute();
$totalPago = (float)$r->get_result()->fetch_assoc()['total']; $r->close();

// ── Últimas RUPEs ───────────────────────────────────────────────
$stmt2 = $conn->prepare("
    SELECT r.id, r.referencia, r.entidade, r.valor,
           r.estado, r.expira_em, r.criado_em, r.descricao,
           t.descricao AS tipo
      FROM rupes r
      JOIN tipos_taxa t ON t.id = r.tipo_taxa_id
     WHERE r.estudante_id = ?
     ORDER BY r.criado_em DESC
     LIMIT 5
");
$stmt2->bind_param('i', $estudanteId);
$stmt2->execute();
$ultimasRupes = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt2->close();

// ── Tipos de taxa disponíveis para gerar RUPE ───────────────────
$taxas = $conn->query("
    SELECT id, codigo, descricao, valor_base
      FROM tipos_taxa
     WHERE activo = 1
       AND (regime = 'ambos' OR regime = '{$estudante['regime']}')
     ORDER BY descricao
")->fetch_all(MYSQLI_ASSOC);

$estadoRupe = [
    'pendente'  => ['Pendente',  '#FFFBEB', '#92400E'],
    'pago'      => ['Pago',      '#ECFDF5', '#065F46'],
    'expirado'  => ['Expirado',  '#F1F5F9', '#475569'],
    'cancelado' => ['Cancelado', '#FFF1F2', '#9F1239'],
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
  <title>Área do Estudante — RUPE Académico</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../css/dashboard_estudantes.css">
</head>
<body>

<div class="layout">

  <!-- ── Sidebar ── -->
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
        <a href="dashboard.php" class="nav-item active">
          <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
          Início
        </a>
      </div>
      <div class="nav-section">
        <div class="nav-label">Pagamentos</div>
        <a href="minhas_rupes.php" class="nav-item">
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
          <div class="user-role"><?= htmlspecialchars($estudante['numero_estudante']) ?></div>
        </div>
      </div>
      <a href="../logout.php" class="logout-btn">
        <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        Terminar sessão
      </a>
    </div>
  </aside>

  <div class="overlay" id="overlay" onclick="fecharMenu()"></div>

  <!-- ── Content ── -->
  <div class="content">

    <div class="topbar-mobile">
      <span class="topbar-mobile-brand">RUPE Académico</span>
      <button class="menu-toggle" onclick="abrirMenu()">
        <svg viewBox="0 0 24 24"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
      </button>
    </div>

    <div class="page">

      <!-- Hero card -->
      <div class="hero-card">
        <div class="hero-left">
          <p class="hero-greeting">Bem-vindo de volta</p>
          <h1 class="hero-name"><?= htmlspecialchars($user['nome']) ?></h1>
          <div class="hero-tags">
            <div class="hero-tag">
              <svg viewBox="0 0 24 24"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
              <?= htmlspecialchars($estudante['faculdade_sigla']) ?>
            </div>
            <div class="hero-tag">
              <svg viewBox="0 0 24 24"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/></svg>
              <?= htmlspecialchars($estudante['curso']) ?>
            </div>
            <div class="hero-tag">
              <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
              <?= $estudante['ano_curricular'] ?>º ano · <?= ucfirst($estudante['regime']) ?>
            </div>
            <div class="hero-tag">
              <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              <?= $estudante['ano_letivo'] ?>/<?= $estudante['ano_letivo'] + 1 ?>
            </div>
          </div>
        </div>
        <div class="hero-right">
          <div class="hero-avatar"><?= $iniciais ?></div>
        </div>
      </div>

      <!-- Métricas -->
      <div class="metrics">
        <div class="metric-card">
          <div class="metric-icon" style="background:#FFFBEB;">
            <svg viewBox="0 0 24 24" style="stroke:#FFB020;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          </div>
          <div class="metric-value"><?= $pendentes ?></div>
          <div class="metric-label">RUPEs pendentes</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon" style="background:#ECFDF5;">
            <svg viewBox="0 0 24 24" style="stroke:#00C48C;"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
          </div>
          <div class="metric-value"><?= $pagas ?></div>
          <div class="metric-label">Pagamentos confirmados</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon" style="background:var(--blue-light);">
            <svg viewBox="0 0 24 24" style="stroke:var(--blue);"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
          </div>
          <div class="metric-value kz"><?= formatAOA($totalPago) ?></div>
          <div class="metric-label">Total pago</div>
        </div>
      </div>

      <!-- Secções -->
      <div class="sections">

        <!-- Últimas RUPEs -->
        <div class="section-card">
          <div class="section-head">
            <span class="section-title">Minhas RUPEs recentes</span>
            <a href="minhas_rupes.php" class="section-link">Ver todas →</a>
          </div>
          <div class="rupe-list">
            <?php if (empty($ultimasRupes)): ?>
            <div class="empty-state">
              <div class="empty-icon">
                <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
              </div>
              <p class="empty-title">Sem RUPEs geradas</p>
              <p class="empty-desc">Gere a sua primeira RUPE usando o formulário ao lado.</p>
            </div>
            <?php else: ?>
            <?php foreach ($ultimasRupes as $rupe):
              [$txt, $bg, $cor] = $estadoRupe[$rupe['estado']] ?? ['—','#F1F5F9','#64748B'];
              $iconeColor = $rupe['estado'] === 'pago' ? '#00C48C' : ($rupe['estado'] === 'pendente' ? '#FFB020' : '#94A3B8');
              $iconeBg    = $rupe['estado'] === 'pago' ? '#ECFDF5' : ($rupe['estado'] === 'pendente' ? '#FFFBEB' : '#F1F5F9');
            ?>
            <div class="rupe-item">
              <div class="rupe-icon" style="background:<?= $iconeBg ?>;">
                <svg viewBox="0 0 24 24" style="stroke:<?= $iconeColor ?>;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/></svg>
              </div>
              <div class="rupe-info">
                <div class="rupe-tipo"><?= htmlspecialchars($rupe['tipo']) ?></div>
                <div class="rupe-ref">Ref: <?= htmlspecialchars($rupe['referencia']) ?></div>
                <span class="badge" style="background:<?= $bg ?>;color:<?= $cor ?>;"><?= $txt ?></span>
              </div>
              <div class="rupe-right">
                <div class="rupe-valor"><?= formatAOA($rupe['valor']) ?></div>
                <div class="rupe-data"><?= date('d/m/Y', strtotime($rupe['criado_em'])) ?></div>
              </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <!-- Gerar RUPE -->
        <div class="gerar-card">
          <div class="gerar-head">
            <div class="section-title">Gerar nova RUPE</div>
            <p>Selecione o tipo de taxa a pagar</p>
          </div>
          <div class="gerar-body">
            <form method="POST" action="gerar_rupe.php">
              <input type="hidden" name="estudante_id" value="<?= $estudanteId ?>">

              <div class="field">
                <label for="tipo_taxa_id">Tipo de taxa</label>
                <div class="input-wrap has-arrow">
                  <svg class="icon" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                  <select id="tipo_taxa_id" name="tipo_taxa_id" required onchange="actualizarValor(this)">
                    <option value="">Selecione...</option>
                    <?php foreach ($taxas as $taxa): ?>
                    <option value="<?= $taxa['id'] ?>" data-valor="<?= $taxa['valor_base'] ?>">
                      <?= htmlspecialchars($taxa['descricao']) ?> — <?= formatAOA($taxa['valor_base']) ?>
                    </option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>

              <div class="valor-preview" id="valorPreview" style="display:none;">
                <span class="valor-preview-label">Valor a pagar</span>
                <span class="valor-preview-amount" id="valorAmount">0,00 Kz</span>
              </div>

              <button type="submit" class="btn-primary" id="btnGerar" disabled>
                <svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                Gerar referência RUPE
              </button>

              <div class="info-box">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <p>A referência gerada é válida por <strong>5 dias</strong>. Efectue o pagamento no seu banco usando a entidade e referência apresentadas.</p>
              </div>
            </form>
          </div>
        </div>

      </div><!-- /sections -->
    </div><!-- /page -->
  </div><!-- /content -->
</div><!-- /layout -->

<script>
  function actualizarValor(select) {
    const opt     = select.options[select.selectedIndex];
    const valor   = parseFloat(opt.dataset.valor || 0);
    const preview = document.getElementById('valorPreview');
    const amount  = document.getElementById('valorAmount');
    const btn     = document.getElementById('btnGerar');

    if (valor > 0 && select.value) {
      const formatado = valor.toLocaleString('pt-AO', { minimumFractionDigits: 2 }) + ' Kz';
      amount.textContent = formatado;
      preview.style.display = 'flex';
      btn.disabled = false;
    } else {
      preview.style.display = 'none';
      btn.disabled = true;
    }
  }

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