<?php
// ═══════════════════════════════════════════════════════════════
//  estudantes/historico.php  —  RUPE Académico · UAN
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
exigir_papel('estudante');

$user = utilizador_sessao();

// ── 1. Obter o ID do estudante mapeado pelo Utilizador da Sessão ──
$stmtEst = $conn->prepare("SELECT id, numero_estudante, curso_id FROM estudantes WHERE utilizador_id = ? LIMIT 1");
$stmtEst->bind_param('i', $user['id']);
$stmtEst->execute();
$dadosEstudante = $stmtEst->get_result()->fetch_assoc();
$stmtEst->close();

if (!$dadosEstudante) {
    die("Erro: Perfil de estudante não encontrado para este utilizador.");
}

$estudante_id = $dadosEstudante['id'];

// ── 2. Filtros e Paginação ──────────────────────────────────────
$filtroEstado = $_GET['estado'] ?? '';
$filtroDe     = $_GET['de']     ?? '';
$filtroAte    = $_GET['ate']    ?? '';
$pagina       = max(1, (int)($_GET['p'] ?? 1));
$porPagina    = 10;
$offset       = ($pagina - 1) * $porPagina;

$estadosValidos = ['pendente', 'pago', 'expirado', 'cancelado'];

$where  = "WHERE r.estudante_id = ?";
$params = [$estudante_id];
$types  = 'i';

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

// ── 3. Totais Pessoais para os Blocos de Métricas ────────────────
$stmtTotais = $conn->prepare("
    SELECT
        COUNT(*) as total_rupes,
        COUNT(CASE WHEN estado='pendente' THEN 1 END) as n_pendentes,
        COUNT(CASE WHEN estado='pago' THEN 1 END) as n_pagas
    FROM rupes
    WHERE estudante_id = ?
");
$stmtTotais->bind_param('i', $estudante_id);
$stmtTotais->execute();
$totais = $stmtTotais->get_result()->fetch_assoc();
$stmtTotais->close();

// ── 4. Contagem de Registos Filtrados (Paginação) ───────────────
$sqlCount = "SELECT COUNT(*) as n FROM rupes r $where";
$stmtC = $conn->prepare($sqlCount);
$stmtC->bind_param($types, ...$params);
$stmtC->execute();
$total = (int)$stmtC->get_result()->fetch_assoc()['n'];
$stmtC->close();
$totalPaginas = max(1, (int)ceil($total / $porPagina));

// ── 5. Consulta das RUPEs do Estudante (Esquema Real da BD) ─────
$sqlData = "
    SELECT r.id, r.referencia, r.entidade, r.valor, r.criado_em, r.expira_em, r.estado, r.descricao,
           t.descricao AS tipo_taxa_nome
      FROM rupes r
      JOIN tipos_taxa t ON t.id = r.tipo_taxa_id
    $where
    ORDER BY r.criado_em DESC
    LIMIT ? OFFSET ?
";
$stmtD = $conn->prepare($sqlData);
$stmtD->bind_param($types . 'ii', ...[...$params, $porPagina, $offset]);
$stmtD->execute();
$rupes = $stmtD->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtD->close();

// Configuração visual dos badges
$estadoConfig = [
    'pendente'  => ['Pendente',  '#FFF1F2', '#9F1239'],
    'pago'      => ['Pago',      '#ECFDF5', '#065F46'],
    'expirado'  => ['Expirado',  '#F1F5F9', '#475569'],
    'cancelado' => ['Cancelado', '#FAF5FF', '#581C87'],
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
  <title>Meu Histórico de RUPEs — Portal do Estudante</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2 family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  
  <style>
    :root {
      --primary: #0284c7;
      --primary-hover: #0369a1;
      --bg: #f8fafc;
      --surface: #ffffff;
      --text: #1e293b;
      --muted: #64748b;
      --border: #e2e8f0;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Inter', sans-serif; }
    body { background-color: var(--bg); color: var(--text); padding: 24px 16px; }
    .container { max-width: 1100px; margin: 0 auto; }
    
    /* Header */
    .header { margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; }
    .page-title { font-size: 24px; font-weight: 700; color: #0f172a; }
    .page-subtitle { font-size: 14px; color: var(--muted); margin-top: 4px; }
    .btn-back { display: inline-flex; align-items: center; gap: 8px; text-decoration: none; color: var(--muted); font-size: 14px; font-weight: 500; padding: 8px 12px; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); transition: all 0.2s; }
    .btn-back:hover { color: var(--text); background: #f1f5f9; }

    /* Grid de Métricas */
    .metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 24px; }
    .metric-card { background: var(--surface); padding: 20px; border-radius: 12px; border: 1px solid var(--border); box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
    .metric-label { font-size: 13px; font-weight: 500; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; }
    .metric-value { font-size: 28px; font-weight: 700; color: #0f172a; margin-top: 8px; }

    /* Filtros */
    .filtros { background: var(--surface); padding: 16px; border-radius: 12px; border: 1px solid var(--border); margin-bottom: 16px; }
    .filtros-row { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; }
    .filtro-group { display: flex; flex-direction: column; gap: 6px; flex: 1; min-width: 180px; }
    .filtro-group label { font-size: 12px; font-weight: 600; color: #475569; }
    .filtro-input { height: 40px; padding: 0 12px; border-radius: 8px; border: 1px solid var(--border); font-size: 14px; color: var(--text); outline: none; background: #f8fafc; }
    .filtro-input:focus { border-color: var(--primary); background: #fff; }
    .btn-filtrar { height: 40px; padding: 0 20px; background: var(--primary); color: white; border: none; border-radius: 8px; font-size: 14px; font-weight: 500; cursor: pointer; transition: background 0.2s; }
    .btn-filtrar:hover { background: var(--primary-hover); }
    .btn-limpar { height: 40px; display: inline-flex; align-items: center; padding: 0 16px; border: 1px solid var(--border); border-radius: 8px; color: var(--muted); text-decoration: none; font-size: 14px; background: transparent; }
    .btn-limpar:hover { background: #f1f5f9; color: var(--text); }

    /* Tabela */
    .table-wrap { background: var(--surface); border-radius: 12px; border: 1px solid var(--border); overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
    .table-scroll { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; text-align: left; }
    th { background: #f8fafc; padding: 14px 16px; font-size: 13px; font-weight: 600; color: #475569; border-bottom: 1px solid var(--border); }
    td { padding: 16px; border-bottom: 1px solid var(--border); font-size: 14px; vertical-align: middle; }
    tr:last-child td { border-bottom: none; }
    
    /* Badges e Textos */
    .badge { display: inline-flex; padding: 4px 8px; border-radius: 6px; font-size: 12px; font-weight: 600; }
    .ref-code { font-family: monospace; font-size: 15px; font-weight: 600; color: #0f172a; }
    .tax-name { font-weight: 500; color: #0f172a; }
    .tax-date { font-size: 12px; color: var(--muted); margin-top: 2px; }
    
    /* Paginação */
    .pagination { display: flex; justify-content: space-between; align-items: center; padding: 16px; background: #f8fafc; border-top: 1px solid var(--border); flex-wrap: wrap; gap: 12px; }
    .pagination-info { font-size: 13px; color: var(--muted); }
    .pagination-pages { display: flex; gap: 4px; }
    .page-btn { display: inline-flex; align-items: center; justify-content: center; min-width: 32px; height: 32px; padding: 0 6px; border-radius: 6px; border: 1px solid var(--border); background: var(--surface); color: var(--text); text-decoration: none; font-size: 13px; font-weight: 500; }
    .page-btn:hover:not(.disabled) { background: #f1f5f9; }
    .page-btn.active { background: var(--primary); color: white; border-color: var(--primary); }
    .page-btn.disabled { opacity: 0.5; cursor: not-allowed; pointer-events: none; }

    /* Empty State */
    .empty-state { padding: 48px; text-align: center; color: var(--muted); }
    .empty-title { font-size: 16px; font-weight: 600; color: #334155; margin-bottom: 4px; }

    @media (max-width: 640px) {
      .filtros-row { flex-direction: column; align-items: stretch; }
      .filtro-group { min-width: 100%; }
      .btn-filtrar, .btn-limpar { width: 100%; justify-content: center; }
    }
  </style>
</head>
<body>

<div class="container">
  
  <div class="header">
    <div>
      <h1 class="page-title">Histórico de RUPEs</h1>
      <p class="page-subtitle">Consulte todas as suas referências emitidas e estados de pagamento</p>
    </div>
    <a href="dashboard.php" class="btn-back">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
      Voltar ao Dashboard
    </a>
  </div>

  <div class="metrics">
    <div class="metric-card">
      <div class="metric-label">Total de Referências</div>
      <div class="metric-value"><?= number_format((int)$totais['total_rupes']) ?></div>
    </div>
    <div class="metric-card" style="border-left: 4px solid #065F46;">
      <div class="metric-label" style="color: #065F46;">Referências Pagas</div>
      <div class="metric-value"><?= number_format((int)$totais['n_pagas']) ?></div>
    </div>
    <div class="metric-card" style="border-left: 4px solid #9F1239;">
      <div class="metric-label" style="color: #9F1239;">Aguardar Pagamento</div>
      <div class="metric-value"><?= number_format((int)$totais['n_pendentes']) ?></div>
    </div>
  </div>

  <div class="filtros">
    <form method="GET" action="">
      <div class="filtros-row">
        <div class="filtro-group">
          <label for="estado">Estado da RUPE</label>
          <select class="filtro-input" name="estado" id="estado">
            <option value="">Todos os Estados</option>
            <option value="pendente"  <?= $filtroEstado==='pendente'  ?'selected':'' ?>>Pendente</option>
            <option value="pago"      <?= $filtroEstado==='pago'      ?'selected':'' ?>>Pago</option>
            <option value="expirado"  <?= $filtroEstado==='expirado'  ?'selected':'' ?>>Expirado</option>
            <option value="cancelado" <?= $filtroEstado==='cancelado' ?'selected':'' ?>>Cancelado</option>
          </select>
        </div>
        <div class="filtro-group">
          <label for="de">Emitida desde</label>
          <input class="filtro-input" type="date" name="de" id="de" value="<?= htmlspecialchars($filtroDe) ?>">
        </div>
        <div class="filtro-group">
          <label for="ate">Até à data</label>
          <input class="filtro-input" type="date" name="ate" id="ate" value="<?= htmlspecialchars($filtroAte) ?>">
        </div>
        
        <button type="submit" class="btn-filtrar">Filtrar</button>
        
        <?php if ($filtroEstado || $filtroDe || $filtroAte): ?>
          <a href="historico.php" class="btn-limpar">Limpar Filtros</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <div class="table-wrap">
    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>Referência / Entidade</th>
            <th>Descrição da Taxa</th>
            <th style="text-align: right;">Valor</th>
            <th>Data Limite</th>
            <th>Estado</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rupes)): ?>
          <tr>
            <td colspan="5">
              <div class="empty-state">
                <p class="empty-title">Nenhuma referência encontrada</p>
                <p class="empty-desc">Não tem registos ou nenhuma RUPE corresponde aos filtros aplicados.</p>
              </div>
            </td>
          </tr>
          <?php else: ?>
          <?php foreach ($rupes as $rupe): 
            [$label, $bg, $cor] = $estadoConfig[$rupe['estado']] ?? ['—', '#F1F5F9', '#64748B'];
          ?>
          <tr>
            <td>
              <div class="ref-code"><?= chunksOfFour(htmlspecialchars($rupe['referencia'])) ?></div>
              <div style="font-size: 11px; color: var(--muted); margin-top:2px;">Entidade: <?= htmlspecialchars($rupe['entidade']) ?></div>
            </td>
            <td>
              <div class="tax-name"><?= htmlspecialchars($rupe['tipo_taxa_nome']) ?></div>
              <div class="tax-date">Gerada em: <?= date('d/m/Y H:i', strtotime($rupe['criado_em'])) ?></div>
            </td>
            <td style="font-weight: 600; text-align: right; color: #0f172a;">
              <?= formatAOA((float)$rupe['valor']) ?>
            </td>
            <td style="font-size: 13px; color: #334155;">
              <?= date('d/m/Y', strtotime($rupe['expira_em'])) ?>
              <span style="display:block; font-size:11px; color: var(--muted);"><?= date('H:i', strtotime($rupe['expira_em'])) ?></span>
            </td>
            <td>
              <span class="badge" style="background: <?= $bg ?>; color: <?= $cor ?>;">
                <?= $label ?>
              </span>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPaginas > 1): ?>
    <div class="pagination">
      <span class="pagination-info">A mostrar página <?= $pagina ?> de <?= $totalPaginas ?> (Total: <?= $total ?>)</span>
      <div class="pagination-pages">
        <a href="<?= buildUrl(['p' => $pagina - 1]) ?>" class="page-btn <?= $pagina <= 1 ? 'disabled' : '' ?>">Anterior</a>
        
        <?php for($i = max(1, $pagina - 2); $i <= min($totalPaginas, $pagina + 2); $i++): ?>
          <a href="<?= buildUrl(['p' => $i]) ?>" class="page-btn <?= $i === $pagina ? 'active' : '' ?>"><?= $i ?></a>
        <?php endfor; ?>
        
        <a href="<?= buildUrl(['p' => $pagina + 1]) ?>" class="page-btn <?= $pagina >= $totalPaginas ? 'disabled' : '' ?>">Seguinte</a>
      </div>
    </div>
    <?php endif; ?>
  </div>

</div>

</body>
</html>