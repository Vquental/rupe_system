<?php
// ═══════════════════════════════════════════════════════════════
//  admin/rupes.php  —  RUPE Académico · UAN
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
exigir_papel('admin');

$admin = utilizador_sessao();

// ── Filtros e Paginação ──────────────────────────────────────────
$filtroEstado = $_GET['estado'] ?? '';
$filtroDe     = $_GET['de']     ?? '';
$filtroAte    = $_GET['ate']    ?? '';
$search       = trim($_GET['q'] ?? '');
$pagina       = max(1, (int)($_GET['p'] ?? 1));
$porPagina    = 15;
$offset       = ($pagina - 1) * $porPagina;

// Estados oficiais mapeados no ENUM da tabela `rupes`
$estadosValidos = ['pendente', 'pago', 'expirado', 'cancelado'];

$where  = "WHERE 1=1";
$params = [];
$types  = '';

if ($filtroEstado && in_array($filtroEstado, $estadosValidos)) {
    $where   .= " AND r.estado = ?";
    $params[] = $filtroEstado;
    $types   .= 's';
}
if ($filtroDe) {
    $where   .= " AND DATE(r.criado_em) >= ?";
    $params[] = $filtroDe;
    $types   .= 's';
}
if ($filtroAte) {
    $where   .= " AND DATE(r.criado_em) <= ?";
    $params[] = $filtroAte;
    $types   .= 's';
}
if ($search) {
    $like     = "%$search%";
    $where   .= " AND (u.nome LIKE ? OR e.numero_estudante LIKE ? OR r.referencia LIKE ?)";
    $params   = array_merge($params, [$like, $like, $like]);
    $types   .= 'sss';
}

// ── Totais Reais para os Blocos de Métricas (Mapeados na BD) ───
$totais = $conn->query("
    SELECT
        COUNT(*) as total_rupes,
        COUNT(CASE WHEN estado='pendente' THEN 1 END) as n_pendentes,
        COUNT(CASE WHEN estado='pago' THEN 1 END) as n_pagas,
        COUNT(CASE WHEN estado='expirado' THEN 1 END) as n_expiradas
    FROM rupes
")->fetch_assoc();

// ── Contagem de Registos Filtrados (Para a paginação) ──────────
$sqlCount = "
    SELECT COUNT(*) as n
      FROM rupes r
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

// ── Consulta Paginada Ajustada ao Esquema Real SQL ─────────────
$sqlData = "
    SELECT r.id, r.referencia, r.valor, r.criado_em, r.expira_em, r.estado, r.descricao,
           t.descricao AS tipo_taxa_nome,
           u.nome AS estudante_nome,
           e.numero_estudante,
           f.sigla AS faculdade_sigla
      FROM rupes r
      JOIN estudantes e   ON e.id = r.estudante_id
      JOIN utilizadores u ON u.id = e.utilizador_id
      JOIN tipos_taxa t   ON t.id = r.tipo_taxa_id
      JOIN cursos c       ON c.id = e.curso_id
      JOIN faculdades f   ON f.id = c.faculdade_id
    $where
    ORDER BY r.criado_em DESC
    LIMIT ? OFFSET ?
";
$stmtD = $conn->prepare($sqlData);
if ($types) {
    $stmtD->bind_param($types . 'ii', ...[...$params, $porPagina, $offset]);
} else {
    $stmtD->bind_param('ii', $porPagina, $offset);
}
$stmtD->execute();
$rupes = $stmtD->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtD->close();

// ── Configuração Estética dos Badges (Design System) ────────────
$estadoConfig = [
    'pendente'  => ['Pendente',  '#FFF1F2', '#9F1239'],
    'pago'      => ['Pago',      '#ECFDF5', '#065F46'],
    'expirado'  => ['Expirado',  '#F1F5F9', '#475569'],
    'cancelado' => ['Cancelado', '#F8FAFFC4', '#0F172A'],
];

function formatAOA(float $v): string {
    return number_format($v, 2, ',', '.') . ' Kz';
}

function chunksOfFour(string $ref): string {
    return implode(' ', str_split($ref, 4));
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
  <title>RUPEs — RUPE Académico</title>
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
        <a href="rupes.php" class="nav-item active">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
          RUPEs
        </a>
      </div>
      <div class="nav-section">
        <div class="nav-label">Sistema</div>
        <a href="auditoria.php" class="nav-item">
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
      <h1 class="page-title">Referências Emitem (RUPEs)</h1>
      <p class="page-subtitle">Controlo de ciclo de vida e monitorização de referências geradas</p>

      <div class="metrics">
        <div class="metric-card">
          <div class="metric-icon" style="background:#E0F2FE;">
            <svg viewBox="0 0 24 24" style="stroke:#0369a1; fill:none; stroke-width:2;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
          </div>
          <div class="metric-value"><?= number_format((int)($totais['total_rupes'] ?? 0)) ?></div>
          <div class="metric-label">Total Gerado</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon" style="background:#FFF7ED;">
            <svg viewBox="0 0 24 24" style="stroke:#c2410c; fill:none; stroke-width:2;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          </div>
          <div class="metric-value"><?= number_format((int)($totais['n_pendentes'] ?? 0)) ?></div>
          <div class="metric-label">Aguardar Pagamento</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon" style="background:#ECFDF5;">
            <svg viewBox="0 0 24 24" style="stroke:var(--success); fill:none; stroke-width:2;"><polyline points="20 6 9 17 4 12"/></svg>
          </div>
          <div class="metric-value"><?= number_format((int)($totais['n_pagas'] ?? 0)) ?></div>
          <div class="metric-label">Liquidadas</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon" style="background:#F1F5F9;">
            <svg viewBox="0 0 24 24" style="stroke:#475569; fill:none; stroke-width:2;"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          </div>
          <div class="metric-value"><?= number_format((int)($totais['n_expiradas'] ?? 0)) ?></div>
          <div class="metric-label">Expiradas</div>
        </div>
      </div>

      <div class="filtros">
        <form method="GET" action="">
          <div class="filtros-row">
            <div class="filtro-search filtro-group">
              <label>Pesquisar</label>
              <div style="position:relative;">
                <svg style="position:absolute;left:12px;top:50%;transform:translateY(-50%);width:16px;height:16px;stroke:var(--muted2);fill:none;stroke-width:2;" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input class="filtro-input" style="padding-left:36px;width:100%;" type="text" name="q" placeholder="Nome, RUPE ou nº estudante..." value="<?= htmlspecialchars($search) ?>">
              </div>
            </div>
            <div class="filtro-group">
              <label>Estado</label>
              <select class="filtro-input" name="estado">
                <option value="">Todos</option>
                <option value="pendente"  <?= $filtroEstado==='pendente'  ?'selected':'' ?>>Pendente</option>
                <option value="pago"      <?= $filtroEstado==='pago'      ?'selected':'' ?>>Pago</option>
                <option value="expirado"  <?= $filtroEstado==='expirado'  ?'selected':'' ?>>Expirado</option>
                <option value="cancelado" <?= $filtroEstado==='cancelado' ?'selected':'' ?>>Cancelado</option>
              </select>
            </div>
            <div class="filtro-group">
              <label>Gerada De</label>
              <input class="filtro-input" type="date" name="de" value="<?= htmlspecialchars($filtroDe) ?>">
            </div>
            <div class="filtro-group">
              <label>Até</label>
              <input class="filtro-input" type="date" name="ate" value="<?= htmlspecialchars($filtroAte) ?>">
            </div>
            <button type="submit" class="btn-filtrar">Filtrar</button>
            <?php if ($search || $filtroEstado || $filtroDe || $filtroAte): ?>
            <a href="rupes.php" class="btn-limpar">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
              Limpar
            </a>
            <?php endif; ?>
          </div>
        </form>
      </div>

      <div class="results-info">
        <span class="badge-count"><?= $total ?></span> referência(s) encontrada(s)
      </div>

      <div class="table-wrap">
        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th>Estudante</th>
                <th>Referência RUPE</th>
                <th>Emissão / Detalhe</th>
                <th class="valor-cell" style="text-align: right;">Valor</th>
                <th>Validade / Expiração</th>
                <th>Estado</th>
                <th>Identificador</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($rupes)): ?>
              <tr><td colspan="7">
                <div class="empty-state">
                  <div class="empty-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                  </div>
                  <p class="empty-title">Nenhuma referência encontrada</p>
                  <p class="empty-desc">Não existem dados correspondentes aos filtros aplicados.</p>
                </div>
              </td></tr>
              <?php else: ?>
              <?php foreach ($rupes as $rupe):
                [$label, $bg, $cor] = $estadoConfig[$rupe['estado']] ?? ['—','#F1F5F9','#64748B'];
                $partes   = explode(' ', $rupe['estudante_nome']);
                $iniciais = strtoupper(($partes[0][0] ?? '') . (isset($partes[1]) ? $partes[1][0] : ''));
              ?>
              <tr>
                <td>
                  <div class="student-info">
                    <div class="avatar"><?= $iniciais ?></div>
                    <div>
                      <div class="student-name"><?= htmlspecialchars($rupe['estudante_nome']) ?></div>
                      <div class="student-num"><?= htmlspecialchars($rupe['numero_estudante']) ?> · <?= htmlspecialchars($rupe['faculdade_sigla']) ?></div>
                    </div>
                  </div>
                </td>
                <td class="ref-cell" style="font-family: monospace; font-size: 14px; letter-spacing: 0.5px; font-weight: 600;">
                    <?= chunksOfFour(htmlspecialchars($rupe['referencia'])) ?>
                </td>
                <td>
                  <div style="font-size:13px; font-weight:500; color:var(--dark);"><?= htmlspecialchars($rupe['tipo_taxa_nome']) ?></div>
                  <div style="font-size:11px; color:var(--muted);" title="<?= htmlspecialchars($rupe['descricao']) ?>">
                    <?= date('d/m/Y H:i', strtotime($rupe['criado_em'])) ?>
                  </div>
                </td>
                <td class="valor-cell" style="font-weight: 600; text-align: right; color: var(--dark);">
                    <?= formatAOA((float)$rupe['valor']) ?>
                </td>
                <td style="font-size:12px; color:var(--muted); white-space:nowrap;">
                  <?= date('d/m/Y', strtotime($rupe['expira_em'])) ?><br>
                  <span style="color:var(--error); font-size:11px;">Expira às <?= date('H:i', strtotime($rupe['expira_em'])) ?></span>
                </td>
                <td>
                  <span class="badge" style="background:<?= $bg ?>; color:<?= $cor ?>; font-weight: 600; text-transform: capitalize;"><?= $label ?></span>
                </td>
                <td>
                  <button type="button" class="btn-filtrar" style="padding: 4px 10px; font-size: 11px; height: auto;" onclick="alert('ID Único do Registo:\n<?= $rupe['id'] ?>')">
                    Ver ID
                  </button>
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