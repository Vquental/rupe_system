<?php
// ═══════════════════════════════════════════════════════════════
//  admin/listar_estudantes.php  —  RUPE Académico · UAN
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
exigir_papel('admin');

$admin  = utilizador_sessao();
$search = trim($_GET['q'] ?? '');
$pagina = max(1, (int)($_GET['p'] ?? 1));
$porPagina = 15;
$offset    = ($pagina - 1) * $porPagina;

$where = '';
$params = [];
$types  = '';

if ($search !== '') {
    $where  = "WHERE (u.nome LIKE ? OR e.numero_estudante LIKE ? OR u.email LIKE ?)";
    $like   = "%$search%";
    $params = [$like, $like, $like];
    $types  = 'sss';
}

$sqlCount = "SELECT COUNT(*) as total
               FROM estudantes e
               JOIN utilizadores u ON u.id = e.utilizador_id
               JOIN cursos c       ON c.id = e.curso_id
               JOIN faculdades f   ON f.id = e.faculdade_id
             $where";
$stmtC = $conn->prepare($sqlCount);
if ($types) $stmtC->bind_param($types, ...$params);
$stmtC->execute();
$total = $stmtC->get_result()->fetch_assoc()['total'];
$stmtC->close();
$totalPaginas = max(1, (int)ceil($total / $porPagina));

$sqlData = "SELECT e.id, e.numero_estudante, e.bi, e.regime,
                   e.ano_curricular, e.estado, e.criado_em,
                   u.nome, u.email,
                   c.nome AS curso,
                   f.sigla AS faculdade_sigla
              FROM estudantes e
              JOIN utilizadores u ON u.id = e.utilizador_id
              JOIN cursos c       ON c.id = e.curso_id
              JOIN faculdades f   ON f.id = e.faculdade_id
            $where
            ORDER BY e.criado_em DESC
            LIMIT ? OFFSET ?";

$stmtD = $conn->prepare($sqlData);
if ($types) {
    $stmtD->bind_param($types . 'ii', ...[...$params, $porPagina, $offset]);
} else {
    $stmtD->bind_param('ii', $porPagina, $offset);
}
$stmtD->execute();
$estudantes = $stmtD->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtD->close();

$criado     = $_GET['criado'] ?? '';
$nomeCriado = htmlspecialchars($_GET['nome'] ?? '');

$estadoLabel = [
    'activo'    => ['Activo',    '#ECFDF5', '#065F46'],
    'suspenso'  => ['Suspenso',  '#FFFBEB', '#92400E'],
    'concluido' => ['Concluído', '#EFF6FF', '#1E40AF'],
    'cancelado' => ['Cancelado', '#FFF1F2', '#9F1239'],
];
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Estudantes — RUPE Académico</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../css/listar_estudantes.css">
</head>
<body>

<header class="topbar">
  <a href="dashboard.php" class="topbar-brand">
    <div class="topbar-brand-icon">
      <svg viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
    </div>
    RUPE Académico
  </a>
  <div class="topbar-right">
    <span class="topbar-user">Admin: <strong><?= htmlspecialchars($admin['nome']) ?></strong></span>
    <a href="../logout.php" class="btn-ghost">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
      Sair
    </a>
  </div>
</header>

<main class="main">
  <div class="page-header">
    <div>
      <h1 class="page-title">Estudantes</h1>
      <p class="page-subtitle">Gerir todos os estudantes registados no sistema</p>
    </div>
    <a href="criar_estudante.php" class="btn-primary">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
      Novo estudante
    </a>
  </div>

  <?php if ($criado && $nomeCriado): ?>
  <div class="alert-success">
    <svg viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
    <span>Estudante <strong><?= $nomeCriado ?></strong> criado com sucesso. A senha inicial é o número do BI.</span>
  </div>
  <?php endif; ?>

  <form method="GET" action="" class="search-bar">
    <div class="search-wrap">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      <input type="text" name="q" placeholder="Pesquisar por nome, número de estudante ou e-mail..." value="<?= htmlspecialchars($search) ?>" autocomplete="off">
    </div>
    <button type="submit" class="btn-search">Pesquisar</button>
    <?php if ($search): ?>
    <a href="listar_estudantes.php" class="btn-clear">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      Limpar
    </a>
    <?php endif; ?>
  </form>

  <div class="results-info">
    <?php if ($search): ?>
      Resultados para <strong>"<?= htmlspecialchars($search) ?>"</strong>:
      <span class="badge-count"><?= $total ?> encontrado(s)</span>
    <?php else: ?>
      <span class="badge-count"><?= $total ?></span> estudante(s) registado(s)
    <?php endif; ?>
  </div>

  <div class="table-wrap">
    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>Estudante</th><th>BI</th><th>Curso</th><th>Regime</th><th>Ano</th><th>Estado</th><th></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($estudantes)): ?>
          <tr><td colspan="7">
            <div class="empty-state">
              <div class="empty-icon">
                <svg viewBox="0 0 24 24" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
              </div>
              <p class="empty-title"><?= $search ? 'Nenhum estudante encontrado' : 'Ainda não há estudantes' ?></p>
              <p class="empty-desc"><?= $search ? 'Tente pesquisar com outros termos.' : 'Clique em "Novo estudante" para adicionar o primeiro.' ?></p>
            </div>
          </td></tr>
          <?php else: ?>
          <?php foreach ($estudantes as $e):
            $partes   = explode(' ', $e['nome']);
            $iniciais = strtoupper(($partes[0][0] ?? '') . (isset($partes[1]) ? $partes[1][0] : ''));
            [$estadoTxt, $estadoBg, $estadoColor] = $estadoLabel[$e['estado']] ?? ['—','#F1F5F9','#64748B'];
          ?>
          <tr>
            <td>
              <div class="student-info">
                <div class="avatar"><?= htmlspecialchars($iniciais) ?></div>
                <div>
                  <div class="student-name"><?= htmlspecialchars($e['nome']) ?></div>
                  <div class="student-email"><?= htmlspecialchars($e['email']) ?></div>
                </div>
              </div>
            </td>
            <td style="font-size:13px;color:var(--muted);font-family:monospace;"><?= htmlspecialchars($e['bi']) ?></td>
            <td>
              <div style="font-size:13px;font-weight:500;"><?= htmlspecialchars($e['curso']) ?></div>
              <div style="font-size:12px;color:var(--muted);"><?= htmlspecialchars($e['faculdade_sigla']) ?></div>
            </td>
            <td><span class="badge-regime <?= $e['regime'] ?>"><?= ucfirst($e['regime']) ?></span></td>
            <td style="font-weight:600;text-align:center;"><?= $e['ano_curricular'] ?>º</td>
            <td><span class="badge-estado" style="background:<?= $estadoBg ?>;color:<?= $estadoColor ?>;"><?= $estadoTxt ?></span></td>
            <td>
              <div class="actions">
                <a href="editar_estudante.php?id=<?= $e['id'] ?>" class="btn-action" title="Editar">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                </a>
                <a href="rupes_estudante.php?id=<?= $e['id'] ?>" class="btn-action" title="Ver RUPEs">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                </a>
              </div>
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
        <a href="?q=<?= urlencode($search) ?>&p=<?= $pagina-1 ?>" class="page-btn <?= $pagina<=1?'disabled':'' ?>">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
        </a>
        <?php for($i=max(1,$pagina-2);$i<=min($totalPaginas,$pagina+2);$i++): ?>
        <a href="?q=<?= urlencode($search) ?>&p=<?= $i ?>" class="page-btn <?= $i===$pagina?'active':'' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <a href="?q=<?= urlencode($search) ?>&p=<?= $pagina+1 ?>" class="page-btn <?= $pagina>=$totalPaginas?'disabled':'' ?>">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
        </a>
      </div>
    </div>
    <?php endif; ?>
  </div>

</main>
</body>
</html>