<?php
// ═══════════════════════════════════════════════════════════════
//  admin/dashboard.php  —  RUPE Académico · UAN
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
exigir_papel('admin');

$admin = utilizador_sessao();

// ── Métricas ────────────────────────────────────────────────────
$metricas = [];

// Total de estudantes activos
$r = $conn->query("SELECT COUNT(*) as n FROM estudantes WHERE estado = 'activo'");
$metricas['estudantes_activos'] = (int)$r->fetch_assoc()['n'];

// RUPEs pendentes
$r = $conn->query("SELECT COUNT(*) as n FROM rupes WHERE estado = 'pendente'");
$metricas['rupes_pendentes'] = (int)$r->fetch_assoc()['n'];

// RUPEs pagas este mês
$r = $conn->query("SELECT COUNT(*) as n FROM rupes WHERE estado = 'pago' AND MONTH(actualizado_em) = MONTH(NOW()) AND YEAR(actualizado_em) = YEAR(NOW())");
$metricas['pagas_mes'] = (int)$r->fetch_assoc()['n'];

// Total cobrado este mês (via pagamentos confirmados)
$r = $conn->query("SELECT COALESCE(SUM(p.valor_pago), 0) as total FROM pagamentos p JOIN rupes r ON r.id = p.rupe_id WHERE p.estado = 'confirmado' AND MONTH(p.data_pagamento) = MONTH(NOW()) AND YEAR(p.data_pagamento) = YEAR(NOW())");
$metricas['total_mes'] = (float)$r->fetch_assoc()['total'];

// ── Últimas RUPEs geradas ────────────────────────────────────────
$ultimasRupes = $conn->query("
    SELECT r.id, r.referencia, r.valor, r.estado, r.criado_em,
           u.nome AS estudante, t.descricao AS tipo
      FROM rupes r
      JOIN estudantes e ON e.id = r.estudante_id
      JOIN utilizadores u ON u.id = e.utilizador_id
      JOIN tipos_taxa t ON t.id = r.tipo_taxa_id
     ORDER BY r.criado_em DESC
     LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

// ── Últimas acções de auditoria ──────────────────────────────────
$ultimasAcoes = $conn->query("
    SELECT a.acao, a.detalhe, a.criado_em, a.ip,
           u.nome AS utilizador
      FROM auditoria a
      LEFT JOIN utilizadores u ON u.id = a.utilizador_id
     ORDER BY a.criado_em DESC
     LIMIT 5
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
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard — RUPE Académico</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../css/dashboard_admin.css">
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
        <div class="logo-sub">Painel de Administração</div>
      </div>
    </a>

    <nav class="sidebar-nav">
      <div class="nav-section">
        <div class="nav-label">Principal</div>
        <a href="dashboard.php" class="nav-item active">
          <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
          Dashboard
        </a>
      </div>
      <div class="nav-section">
        <div class="nav-label">Gestão</div>
        <a href="listar_estudantes.php" class="nav-item">
          <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          Estudantes
        </a>
        <a href="pagamentos.php" class="nav-item">
          <svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
          Pagamentos
        </a>
        <a href="rupes.php" class="nav-item">
          <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
          RUPEs
        </a>
      </div>
      <div class="nav-section">
        <div class="nav-label">Sistema</div>
        <a href="auditoria.php" class="nav-item">
          <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
          Auditoria
        </a>
      </div>
      <div class="nav-section">
        <div class="nav-label"></div>
        <a href="registrar_funcionario.php" class="nav-item">
          <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
          Registrar Funcionário
        </a>
      </div>
    </nav>

    <div class="sidebar-footer">
      <div class="user-card">
        <div class="user-avatar">
          <?= strtoupper(substr($admin['nome'], 0, 2)) ?>
        </div>
        <div>
          <div class="user-name"><?= htmlspecialchars(explode(' ', $admin['nome'])[0]) ?></div>
          <div class="user-role">Administrador</div>
        </div>
      </div>
      <a href="../logout.php" class="logout-btn">
        <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        Terminar sessão
      </a>
    </div>
  </aside>

  <!-- Overlay mobile -->
  <div class="overlay" id="overlay" onclick="fecharMenu()"></div>

  <!-- ── Content ── -->
  <div class="content">

    <!-- Topbar mobile -->
    <div class="topbar-mobile">
      <span class="topbar-mobile-brand">RUPE Académico</span>
      <button class="menu-toggle" onclick="abrirMenu()">
        <svg viewBox="0 0 24 24"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
      </button>
    </div>

    <div class="page">

      <!-- Saudação -->
      <div class="page-greeting">
        <p class="greeting-time"><?= date('d \d\e F \d\e Y') ?></p>
        <h1 class="greeting-name">Olá, <?= htmlspecialchars(explode(' ', $admin['nome'])[0]) ?> 👋</h1>
        <p class="greeting-sub">Aqui está o resumo de hoje do sistema RUPE.</p>
      </div>

      <!-- Métricas -->
      <div class="metrics">

        <div class="metric-card">
          <div class="metric-header">
            <div class="metric-icon blue">
              <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            </div>
            <span class="metric-badge info">activos</span>
          </div>
          <div class="metric-value"><?= $metricas['estudantes_activos'] ?></div>
          <div class="metric-label">Estudantes activos</div>
        </div>

        <div class="metric-card">
          <div class="metric-header">
            <div class="metric-icon amber">
              <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </div>
            <span class="metric-badge" style="background:#FFFBEB;color:#92400E;">pendentes</span>
          </div>
          <div class="metric-value"><?= $metricas['rupes_pendentes'] ?></div>
          <div class="metric-label">RUPEs pendentes</div>
        </div>

        <div class="metric-card">
          <div class="metric-header">
            <div class="metric-icon green">
              <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            </div>
            <span class="metric-badge up">este mês</span>
          </div>
          <div class="metric-value"><?= $metricas['pagas_mes'] ?></div>
          <div class="metric-label">Pagamentos confirmados</div>
        </div>

        <div class="metric-card">
          <div class="metric-header">
            <div class="metric-icon purple">
              <svg viewBox="0 0 24 24"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
            </div>
            <span class="metric-badge info">este mês</span>
          </div>
          <div class="metric-value kz"><?= formatAOA($metricas['total_mes']) ?></div>
          <div class="metric-label">Total cobrado</div>
        </div>

      </div><!-- /metrics -->

      <!-- Secções -->
      <div class="sections">

        <!-- Últimas RUPEs -->
        <div class="section-card">
          <div class="section-head">
            <span class="section-title">Últimas RUPEs geradas</span>
            <a href="rupes.php" class="section-link">Ver todas →</a>
          </div>
          <?php if (empty($ultimasRupes)): ?>
          <div style="padding:40px;text-align:center;color:var(--muted);font-size:14px;">
            Ainda não há RUPEs geradas.
          </div>
          <?php else: ?>
          <div style="overflow-x:auto;">
            <table class="mini-table">
              <thead>
                <tr><th>Estudante</th><th>Tipo</th><th>Valor</th><th>Estado</th></tr>
              </thead>
              <tbody>
                <?php foreach ($ultimasRupes as $rupe):
                  [$txt, $bg, $cor] = $estadoRupe[$rupe['estado']] ?? ['—','#F1F5F9','#64748B'];
                ?>
                <tr>
                  <td style="font-weight:500;"><?= htmlspecialchars($rupe['estudante']) ?></td>
                  <td style="color:var(--muted);font-size:12px;"><?= htmlspecialchars($rupe['tipo']) ?></td>
                  <td style="font-weight:600;white-space:nowrap;"><?= formatAOA($rupe['valor']) ?></td>
                  <td>
                    <span class="badge" style="background:<?= $bg ?>;color:<?= $cor ?>;"><?= $txt ?></span>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>

        <!-- Coluna direita -->
        <div style="display:flex;flex-direction:column;gap:24px;">

          <!-- Atalhos rápidos -->
          <div class="section-card">
            <div class="section-head">
              <span class="section-title">Acções rápidas</span>
            </div>
            <div class="shortcuts">
              <a href="criar_estudante.php" class="shortcut">
                <div class="shortcut-icon" style="background:#EFF6FF;">
                  <svg viewBox="0 0 24 24" style="stroke:#0D47D9;"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                </div>
                <span class="shortcut-label">Novo estudante</span>
                <span class="shortcut-sub">Criar ficha académica</span>
              </a>
              <a href="pagamentos.php" class="shortcut">
                <div class="shortcut-icon" style="background:#ECFDF5;">
                  <svg viewBox="0 0 24 24" style="stroke:#00C48C;"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                </div>
                <span class="shortcut-label">Pagamentos</span>
                <span class="shortcut-sub">Ver histórico</span>
              </a>
              <a href="listar_estudantes.php" class="shortcut">
                <div class="shortcut-icon" style="background:#F5F3FF;">
                  <svg viewBox="0 0 24 24" style="stroke:#7C3AED;"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                </div>
                <span class="shortcut-label">Estudantes</span>
                <span class="shortcut-sub">Gerir registos</span>
              </a>
              
              <a href="auditoria.php" class="shortcut">
                <div class="shortcut-icon" style="background:#FFFBEB;">
                  <svg viewBox="0 0 24 24" style="stroke:#FFB020;"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                </div>
                <span class="shortcut-label">Auditoria</span>
                <span class="shortcut-sub">Log do sistema</span>
              </a>
            </div>
          </div>

          <!-- Actividade recente -->
          <div class="section-card">
            <div class="section-head">
              <span class="section-title">Actividade recente</span>
              <a href="auditoria.php" class="section-link">Ver tudo →</a>
            </div>
            <div class="audit-list">
              <?php if (empty($ultimasAcoes)): ?>
              <div style="padding:24px;text-align:center;color:var(--muted);font-size:14px;">Sem actividade registada.</div>
              <?php else: ?>
              <?php foreach ($ultimasAcoes as $a): ?>
              <div class="audit-item">
                <div class="audit-dot"></div>
                <div>
                  <div class="audit-acao"><?= htmlspecialchars(str_replace('_', ' ', $a['acao'])) ?></div>
                  <?php if ($a['detalhe']): ?>
                  <div class="audit-det"><?= htmlspecialchars(mb_strimwidth($a['detalhe'], 0, 60, '…')) ?></div>
                  <?php endif; ?>
                  <div class="audit-time"><?= date('d/m/Y H:i', strtotime($a['criado_em'])) ?> · <?= htmlspecialchars($a['utilizador'] ?? 'Sistema') ?></div>
                </div>
              </div>
              <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>

        </div><!-- /col direita -->
      </div><!-- /sections -->

    </div><!-- /page -->
  </div><!-- /content -->
</div><!-- /layout -->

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