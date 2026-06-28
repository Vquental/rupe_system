<?php
// ═══════════════════════════════════════════════════════════════
//  admin/pagamentos.php  —  RUPE Académico · UAN
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
exigir_papel('admin');

$admin = utilizador_sessao();

// ── Filtros ─────────────────────────────────────────────────────
$filtroEstado = $_GET['estado'] ?? '';
$filtroDe     = $_GET['de']     ?? '';
$filtroAte    = $_GET['ate']    ?? '';
$search       = trim($_GET['q'] ?? '');
$pagina       = max(1, (int)($_GET['p'] ?? 1));
$porPagina    = 15;
$offset       = ($pagina - 1) * $porPagina;

$estadosValidos = ['confirmado', 'falhou', 'reembolsado'];

$where  = "WHERE 1=1";
$params = [];
$types  = '';

if ($filtroEstado && in_array($filtroEstado, $estadosValidos)) {
    $where   .= " AND p.estado = ?";
    $params[] = $filtroEstado;
    $types   .= 's';
}
if ($filtroDe) {
    $where   .= " AND DATE(p.data_pagamento) >= ?";
    $params[] = $filtroDe;
    $types   .= 's';
}
if ($filtroAte) {
    $where   .= " AND DATE(p.data_pagamento) <= ?";
    $params[] = $filtroAte;
    $types   .= 's';
}
if ($search) {
    $like     = "%$search%";
    $where   .= " AND (u.nome LIKE ? OR e.numero_estudante LIKE ? OR r.referencia LIKE ?)";
    $params   = array_merge($params, [$like, $like, $like]);
    $types   .= 'sss';
}

// ── Totais para os cards de resumo ──────────────────────────────
$totais = $conn->query("
    SELECT
        COUNT(*) as total_pagamentos,
        COALESCE(SUM(CASE WHEN p.estado='confirmado' THEN p.valor_pago ELSE 0 END),0) as total_confirmado,
        COUNT(CASE WHEN p.estado='confirmado' THEN 1 END) as n_confirmados,
        COUNT(CASE WHEN p.estado='falhou' THEN 1 END) as n_falhou,
        COUNT(CASE WHEN MONTH(p.data_pagamento)=MONTH(NOW()) AND YEAR(p.data_pagamento)=YEAR(NOW()) AND p.estado='confirmado' THEN 1 END) as n_mes,
        COALESCE(SUM(CASE WHEN MONTH(p.data_pagamento)=MONTH(NOW()) AND YEAR(p.data_pagamento)=YEAR(NOW()) AND p.estado='confirmado' THEN p.valor_pago ELSE 0 END),0) as total_mes
    FROM pagamentos p
")->fetch_assoc();

// ── Contagem filtrada ────────────────────────────────────────────
$sqlCount = "
    SELECT COUNT(*) as n
      FROM pagamentos p
      JOIN rupes r        ON r.id = p.rupe_id
      JOIN estudantes e   ON e.id = r.estudante_id
      JOIN utilizadores u ON u.id = e.utilizador_id
      JOIN tipos_taxa t   ON t.id = r.tipo_taxa_id
    $where
";
$stmtC = $conn->prepare($sqlCount);
if ($types) $stmtC->bind_param($types, ...$params);
$stmtC->execute();
$total = (int)$stmtC->get_result()->fetch_assoc()['n'];
$stmtC->close();
$totalPaginas = max(1, (int)ceil($total / $porPagina));

// ── Dados paginados ──────────────────────────────────────────────
$sqlData = "
    SELECT p.id, p.transacao_id, p.valor_pago, p.data_pagamento, p.estado,
           r.referencia, r.valor AS valor_rupe,
           t.descricao AS tipo_taxa,
           u.nome AS estudante_nome, u.email AS estudante_email,
           e.numero_estudante,
           f.sigla AS faculdade
      FROM pagamentos p
      JOIN rupes r        ON r.id = p.rupe_id
      JOIN estudantes e   ON e.id = r.estudante_id
      JOIN utilizadores u ON u.id = e.utilizador_id
      JOIN tipos_taxa t   ON t.id = r.tipo_taxa_id
      JOIN faculdades f   ON f.id = e.faculdade_id
    $where
    ORDER BY p.data_pagamento DESC
    LIMIT ? OFFSET ?
";
$stmtD = $conn->prepare($sqlData);
if ($types) {
    $stmtD->bind_param($types . 'ii', ...[...$params, $porPagina, $offset]);
} else {
    $stmtD->bind_param('ii', $porPagina, $offset);
}
$stmtD->execute();
$pagamentos = $stmtD->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtD->close();

$estadoConfig = [
    'confirmado'  => ['Confirmado',  '#ECFDF5', '#065F46', '#00C48C'],
    'falhou'      => ['Falhou',      '#FFF1F2', '#9F1239', '#FF5A5F'],
    'reembolsado' => ['Reembolsado', '#F5F3FF', '#5B21B6', '#7C3AED'],
];

function formatAOA(float $v): string {
    return number_format($v, 2, ',', '.') . ' Kz';
}

function buildUrl(array $override = []): string {
    $params = array_merge([
        'estado' => $_GET['estado'] ?? '',
        'de'     => $_GET['de']     ?? '',
        'ate'    => $_GET['ate']    ?? '',
        'q'      => $_GET['q']      ?? '',
        'p'      => $_GET['p']      ?? 1,
    ], $override);
    return '?' . http_build_query(array_filter($params, fn($v) => $v !== '' && $v !== null));
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Pagamentos — RUPE Académico</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../css/pagamentos.css">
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
        <div class="logo-sub">Painel de Administração</div>
      </div>
    </a>
    <nav class="sidebar-nav">
      <div class="nav-section">
        <div class="nav-label">Principal</div>
        <a href="dashboard.php" class="nav-item">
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
        <a href="pagamentos.php" class="nav-item active">
          <svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
          Pagamentos
        </a>
        <a href="rupes.php" class="nav-item">
          <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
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
    </nav>
    <div class="sidebar-footer">
      <div class="user-card">
        <div class="user-avatar"><?= strtoupper(substr($admin['nome'], 0, 2)) ?></div>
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

  <div class="overlay" id="overlay" onclick="fecharMenu()"></div>

  <div class="content">
    <div class="topbar-mobile">
      <span class="topbar-mobile-brand">RUPE Académico</span>
      <button class="menu-toggle" onclick="abrirMenu()">
        <svg viewBox="0 0 24 24"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
      </button>
    </div>

    <div class="page">

      <h1 class="page-title">Pagamentos</h1>
      <p class="page-subtitle">Histórico de todos os pagamentos processados pelo sistema</p>

      <!-- Métricas -->
      <div class="metrics">
        <div class="metric-card">
          <div class="metric-icon" style="background:#ECFDF5;">
            <svg viewBox="0 0 24 24" style="stroke:var(--success);"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
          </div>
          <div class="metric-value"><?= number_format($totais['n_confirmados']) ?></div>
          <div class="metric-label">Total confirmados</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon" style="background:var(--blue-light);">
            <svg viewBox="0 0 24 24" style="stroke:var(--blue);"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
          </div>
          <div class="metric-value kz"><?= formatAOA((float)$totais['total_confirmado']) ?></div>
          <div class="metric-label">Volume total cobrado</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon" style="background:#FFFBEB;">
            <svg viewBox="0 0 24 24" style="stroke:var(--warning);"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          </div>
          <div class="metric-value"><?= number_format($totais['n_mes']) ?></div>
          <div class="metric-label">Pagamentos este mês</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon" style="background:#FFF1F2;">
            <svg viewBox="0 0 24 24" style="stroke:var(--error);"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
          </div>
          <div class="metric-value"><?= number_format($totais['n_falhou']) ?></div>
          <div class="metric-label">Pagamentos falhados</div>
        </div>
      </div>

      <!-- Filtros -->
      <div class="filtros">
        <form method="GET" action="">
          <div class="filtros-row">
            <div class="filtro-search filtro-group">
              <label>Pesquisar</label>
              <div style="position:relative;">
                <svg style="position:absolute;left:12px;top:50%;transform:translateY(-50%);width:16px;height:16px;stroke:var(--muted2);fill:none;stroke-width:2;" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input class="filtro-input" style="padding-left:36px;width:100%;" type="text" name="q" placeholder="Nome, referência, nº estudante..." value="<?= htmlspecialchars($search) ?>">
              </div>
            </div>
            <div class="filtro-group">
              <label>Estado</label>
              <select class="filtro-input" name="estado">
                <option value="">Todos</option>
                <option value="confirmado"  <?= $filtroEstado==='confirmado' ?'selected':'' ?>>Confirmado</option>
                <option value="falhou"      <?= $filtroEstado==='falhou'     ?'selected':'' ?>>Falhou</option>
                <option value="reembolsado" <?= $filtroEstado==='reembolsado'?'selected':'' ?>>Reembolsado</option>
              </select>
            </div>
            <div class="filtro-group">
              <label>De</label>
              <input class="filtro-input" type="date" name="de" value="<?= htmlspecialchars($filtroDe) ?>">
            </div>
            <div class="filtro-group">
              <label>Até</label>
              <input class="filtro-input" type="date" name="ate" value="<?= htmlspecialchars($filtroAte) ?>">
            </div>
            <button type="submit" class="btn-filtrar">Filtrar</button>
            <?php if ($search || $filtroEstado || $filtroDe || $filtroAte): ?>
            <a href="pagamentos.php" class="btn-limpar">
              <svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
              Limpar
            </a>
            <?php endif; ?>
          </div>
        </form>
      </div>

      <!-- Info resultados -->
      <div class="results-info">
        <span class="badge-count"><?= $total ?></span>
        pagamento(s) encontrado(s)
      </div>

      <!-- Tabela -->
      <div class="table-wrap">
        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th>Estudante</th>
                <th>Referência</th>
                <th>Tipo de taxa</th>
                <th>Valor pago</th>
                <th>Data</th>
                <th>Estado</th>
                <th>ID Transacção</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($pagamentos)): ?>
              <tr><td colspan="7">
                <div class="empty-state">
                  <div class="empty-icon">
                    <svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                  </div>
                  <p class="empty-title">Nenhum pagamento encontrado</p>
                  <p class="empty-desc">Ajuste os filtros ou aguarde os primeiros pagamentos.</p>
                </div>
              </td></tr>
              <?php else: ?>
              <?php foreach ($pagamentos as $pag):
                [$label, $bg, $cor] = $estadoConfig[$pag['estado']] ?? ['—','#F1F5F9','#64748B'];
                $partes   = explode(' ', $pag['estudante_nome']);
                $iniciais = strtoupper(($partes[0][0] ?? '') . (isset($partes[1]) ? $partes[1][0] : ''));
              ?>
              <tr>
                <td>
                  <div class="student-info">
                    <div class="avatar"><?= $iniciais ?></div>
                    <div>
                      <div class="student-name"><?= htmlspecialchars($pag['estudante_nome']) ?></div>
                      <div class="student-num"><?= htmlspecialchars($pag['numero_estudante']) ?> · <?= htmlspecialchars($pag['faculdade']) ?></div>
                    </div>
                  </div>
                </td>
                <td class="ref-cell"><?= htmlspecialchars($pag['referencia']) ?></td>
                <td style="font-size:13px;"><?= htmlspecialchars($pag['tipo_taxa']) ?></td>
                <td class="valor-cell"><?= formatAOA($pag['valor_pago']) ?></td>
                <td style="font-size:12px;color:var(--muted);white-space:nowrap;">
                  <?= date('d/m/Y', strtotime($pag['data_pagamento'])) ?><br>
                  <span style="color:var(--muted2);"><?= date('H:i', strtotime($pag['data_pagamento'])) ?></span>
                </td>
                <td>
                  <span class="badge" style="background:<?= $bg ?>;color:<?= $cor ?>;"><?= $label ?></span>
                </td>
                <td class="transacao-cell" title="<?= htmlspecialchars($pag['transacao_id']) ?>">
                  <?= htmlspecialchars($pag['transacao_id']) ?>
                </td>
              </tr>
              <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <?php if ($totalPaginas > 1): ?>
        <div class="pagination">
          <span class="pagination-info">Página <?= $pagina ?> de <?= $totalPaginas ?></span>
          <div class="pagination-pages">
            <a href="<?= buildUrl(['p' => $pagina - 1]) ?>" class="page-btn <?= $pagina<=1?'disabled':'' ?>">
              <svg viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"/></svg>
            </a>
            <?php for($i=max(1,$pagina-2);$i<=min($totalPaginas,$pagina+2);$i++): ?>
            <a href="<?= buildUrl(['p' => $i]) ?>" class="page-btn <?= $i===$pagina?'active':'' ?>"><?= $i ?></a>
            <?php endfor; ?>
            <a href="<?= buildUrl(['p' => $pagina + 1]) ?>" class="page-btn <?= $pagina>=$totalPaginas?'disabled':'' ?>">
              <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"/></svg>
            </a>
          </div>
        </div>
        <?php endif; ?>
      </div>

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