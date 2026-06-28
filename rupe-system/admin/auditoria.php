<?php
// ═══════════════════════════════════════════════════════════════
//  admin/auditoria.php  —  RUPE Académico · UAN
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
exigir_papel('admin');

$admin = utilizador_sessao();

// ── Filtros e Paginação ──────────────────────────────────────────
$filtroAcao = $_GET['acao'] ?? '';
$filtroDe   = $_GET['de']   ?? '';
$filtroAte  = $_GET['ate']  ?? '';
$search     = trim($_GET['q'] ?? '');
$pagina     = max(1, (int)($_GET['p'] ?? 1));
$porPagina  = 20; // Logs costumam ter mais registos por página
$offset     = ($pagina - 1) * $porPagina;

$where  = "WHERE 1=1";
$params = [];
$types  = '';

if ($filtroAcao) {
    $where   .= " AND a.acao = ?";
    $params[] = $filtroAcao;
    $types   .= 's';
}
if ($filtroDe) {
    $where   .= " AND DATE(a.criado_em) >= ?";
    $params[] = $filtroDe;
    $types   .= 's';
}
if ($filtroAte) {
    $where   .= " AND DATE(a.criado_em) <= ?";
    $params[] = $filtroAte;
    $types   .= 's';
}
if ($search) {
    $like     = "%$search%";
    $where   .= " AND (a.detalhe LIKE ? OR u.nome LIKE ? OR a.ip LIKE ?)";
    $params   = array_merge($params, [$like, $like, $like]);
    $types   .= 'sss';
}

// ── Totais para Blocos de Métricas (Dados de Hoje e Gerais) ─────
$totais = $conn->query("
    SELECT 
        COUNT(*) as total_geral,
        COUNT(CASE WHEN DATE(criado_em) = CURDATE() THEN 1 END) as hoje,
        COUNT(CASE WHEN acao = 'login' AND DATE(criado_em) = CURDATE() THEN 1 END) as logins_hoje
    FROM auditoria
")->fetch_assoc();

// Lista distintas de ações para popular dinamicamente o select de filtros
$listaAcoesResult = $conn->query("SELECT DISTINCT acao FROM auditoria ORDER BY acao ASC");
$acoesDisponiveis = $listaAcoesResult->fetch_all(MYSQLI_ASSOC);

// ── Contagem de Registos Filtrados (Para a paginação) ──────────
$sqlCount = "
    SELECT COUNT(*) as n 
    FROM auditoria a
    LEFT JOIN utilizadores u ON u.id = a.utilizador_id
    $where
";
$stmtC = $conn->prepare($sqlCount);
if ($types) $stmtC->bind_param($types, ...$params);
$stmtC->execute();
$total = (int)$stmtC->get_result()->fetch_assoc()['n'];
$stmtC->close();
$totalPaginas = max(1, (int)ceil($total / $porPagina));

// ── Consulta dos Logs de Auditoria com Relacionamento ──────────
$sqlData = "
    SELECT a.id, a.acao, a.detalhe, a.ip, a.criado_em,
           u.nome AS utilizador_nome, u.papel AS utilizador_papel
    FROM auditoria a
    LEFT JOIN utilizadores u ON u.id = a.utilizador_id
    $where
    ORDER BY a.criado_em DESC
    LIMIT ? OFFSET ?
";
$stmtD = $conn->prepare($sqlData);
if ($types) {
    $stmtD->bind_param($types . 'ii', ...[...$params, $porPagina, $offset]);
} else {
    $stmtD->bind_param('ii', $porPagina, $offset);
}
$stmtD->execute();
$logs = $stmtD->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtD->close();

// ── Função auxiliar para badges de ações ────────────────────────
function getAcaoEstilo(string $acao): array {
    switch ($acao) {
        case 'login':          return ['#E0F2FE', '#0369a1']; // Azul
        case 'gerar_rupe':     return ['#ECFDF5', '#065F46']; // Verde
        case 'confirmar_pago': return ['#F0FDF4', '#15803d']; // Verde Escuro
        case 'erro_sistema':   return ['#FFF1F2', '#9F1239']; // Vermelho
        default:               return ['#F1F5F9', '#475569']; // Cinza padrão
    }
}

function buildUrl(array $override = []): string {
    $params = array_merge([
        'acao' => $_GET['acao'] ?? '',
        'de'   => $_GET['de']   ?? '',
        'ate'  => $_GET['ate']  ?? '',
        'q'    => $_GET['q']    ?? '',
        'p'    => $_GET['p']    ?? 1,
    ], $override);
    return '?' . http_build_query(array_filter($params, fn($v) => $v !== '' && $v !== null));
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Auditoria de Sistema — RUPE Académico</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../css/pagamentos.css">
</head>
<body>
<div class="layout">

  <aside class="sidebar" id="sidebar">
    <a href="dashboard.php" class="sidebar-logo">
      <div class="logo-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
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
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
          Dashboard
        </a>
      </div>
      <div class="nav-section">
        <div class="nav-label">Gestão</div>
        <a href="listar_estudantes.php" class="nav-item">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          Estudantes
        </a>
        <a href="pagamentos.php" class="nav-item">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
          Pagamentos
        </a>
        <a href="rupes.php" class="nav-item">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
          RUPEs
        </a>
      </div>
      <div class="nav-section">
        <div class="nav-label">Sistema</div>
        <a href="auditoria.php" class="nav-item active">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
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
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        Terminar sessão
      </a>
    </div>
  </aside>

  <div class="overlay" id="overlay" onclick="fecharMenu()"></div>

  <div class="content">
    <div class="topbar-mobile">
      <span class="topbar-mobile-brand">RUPE Académico</span>
      <button class="menu-toggle" onclick="abrirMenu()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
      </button>
    </div>

    <div class="page">
      <h1 class="page-title">Trilhas de Auditoria (Logs)</h1>
      <p class="page-subtitle">Monitorização de segurança, acessos e operações críticas de dados</p>

      <div class="metrics">
        <div class="metric-card">
          <div class="metric-icon" style="background:#E0F2FE;">
            <svg viewBox="0 0 24 24" style="stroke:#0369a1; fill:none; stroke-width:2;"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
          </div>
          <div class="metric-value"><?= number_format((int)($totais['hoje'] ?? 0)) ?></div>
          <div class="metric-label">Ações Hoje</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon" style="background:#ECFDF5;">
            <svg viewBox="0 0 24 24" style="stroke:#065F46; fill:none; stroke-width:2;"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
          </div>
          <div class="metric-value"><?= number_format((int)($totais['logins_hoje'] ?? 0)) ?></div>
          <div class="metric-label">Autenticações (Hoje)</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon" style="background:#F1F5F9;">
            <svg viewBox="0 0 24 24" style="stroke:#475569; fill:none; stroke-width:2;"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="9" y1="9" x2="15" y2="9"/><line x1="9" y1="13" x2="15" y2="13"/><line x1="9" y1="17" x2="13" y2="17"/></svg>
          </div>
          <div class="metric-value"><?= number_format((int)($totais['total_geral'] ?? 0)) ?></div>
          <div class="metric-label">Histórico Acumulado</div>
        </div>
      </div>

      <div class="filtros">
        <form method="GET" action="">
          <div class="filtros-row">
            <div class="filtro-search filtro-group">
              <label>Pesquisar termo</label>
              <div style="position:relative;">
                <svg style="position:absolute;left:12px;top:50%;transform:translateY(-50%);width:16px;height:16px;stroke:var(--muted2);fill:none;stroke-width:2;" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input class="filtro-input" style="padding-left:36px;width:100%;" type="text" name="q" placeholder="Detalhe, IP ou Utilizador..." value="<?= htmlspecialchars($search) ?>">
              </div>
            </div>
            
            <div class="filtro-group">
              <label>Ação</label>
              <select class="filtro-input" name="acao">
                <option value="">Todas</option>
                <?php foreach ($acoesDisponiveis as $ac): ?>
                  <option value="<?= htmlspecialchars($ac['acao']) ?>" <?= $filtroAcao === $ac['acao'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars(str_replace('_', ' ', $ac['acao'])) ?>
                  </option>
                <?php endforeach; ?>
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
            <?php if ($search || $filtroAcao || $filtroDe || $filtroAte): ?>
            <a href="auditoria.php" class="btn-limpar">
              Limpar
            </a>
            <?php endif; ?>
          </div>
        </form>
      </div>

      <div class="results-info">
        <span class="badge-count"><?= $total ?></span> evento(s) registado(s)
      </div>

      <div class="table-wrap">
        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th>Data / Hora</th>
                <th>Operador / Utilizador</th>
                <th>Ação</th>
                <th>Detalhes Técnicos da Operação</th>
                <th>Endereço IP</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($logs)): ?>
              <tr><td colspan="5">
                <div class="empty-state">
                  <p class="empty-title">Nenhum registo de auditoria encontrado</p>
                  <p class="empty-desc">Experimente alterar os filtros selecionados.</p>
                </div>
              </td></tr>
              <?php else: ?>
              <?php foreach ($logs as $log): 
                [$bg, $cor] = getAcaoEstilo($log['acao']);
                $nomeExibir = $log['utilizador_nome'] ?? 'Sistema / Cron';
                $papelExibir = $log['utilizador_papel'] ? ucfirst($log['utilizador_papel']) : 'Automatismo';
              ?>
              <tr>
                <td style="font-size:13px; font-weight:500; color:var(--dark); white-space:nowrap;">
                  <?= date('d/m/Y H:i:s', strtotime($log['criado_em'])) ?>
                </td>
                <td>
                  <div style="font-weight: 500; color: var(--dark);"><?= htmlspecialchars($nomeExibir) ?></div>
                  <div style="font-size: 11px; color: var(--muted);"><?= $papelExibir ?></div>
                </td>
                <td>
                  <span class="badge" style="background:<?= $bg ?>; color:<?= $cor ?>; font-weight: 600; text-transform: uppercase; font-size:11px;">
                    <?= htmlspecialchars(str_replace('_', ' ', $log['acao'])) ?>
                  </span>
                </td>
                <td style="font-size:13px; color:#334155; max-width: 400px; word-break: break-word;">
                  <?= htmlspecialchars($log['detalhe']) ?>
                </td>
                <td style="font-family: monospace; font-size: 13px; color: var(--muted2);">
                  <?= htmlspecialchars($log['ip']) ?>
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
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
            </a>
            <?php for($i=max(1,$pagina-2);$i<=min($totalPaginas,$pagina+2);$i++): ?>
            <a href="<?= buildUrl(['p' => $i]) ?>" class="page-btn <?= $i===$pagina?'active':'' ?>"><?= $i ?></a>
            <?php endfor; ?>
            <a href="<?= buildUrl(['p' => $pagina + 1]) ?>" class="page-btn <?= $pagina>=$totalPaginas?'disabled':'' ?>">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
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