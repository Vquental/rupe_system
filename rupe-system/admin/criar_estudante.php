<?php
// ═══════════════════════════════════════════════════════════════
//  admin/criar_estudante.php  —  RUPE Académico · UAN
//  Formulário em 2 passos para criar utilizador + ficha de estudante.
//  Senha inicial = número do BI do estudante.
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
exigir_papel('admin');

$admin = utilizador_sessao();
$erro  = '';
$passo = isset($_POST['passo']) ? (int)$_POST['passo'] : 1;

// ── Carregar faculdades para o select ───────────────────────────
$faculdades = $conn->query("SELECT id, nome, sigla FROM faculdades WHERE activo = 1 ORDER BY nome")->fetch_all(MYSQLI_ASSOC);

// ── Processar submissão final (passo 2) ─────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $passo === 2) {

    // Recolher todos os campos
    $nome            = trim($_POST['nome']            ?? '');
    $email           = trim($_POST['email']           ?? '');
    $telefone        = trim($_POST['telefone']        ?? '');
    $bi              = trim($_POST['bi']              ?? '');
    $faculdade_id    = (int)($_POST['faculdade_id']   ?? 0);
    $curso_id        = (int)($_POST['curso_id']       ?? 0);
    $numero_estudante= trim($_POST['numero_estudante']?? '');
    $regime          = $_POST['regime']               ?? '';
    $ano_letivo      = (int)($_POST['ano_letivo']     ?? date('Y'));
    $ano_curricular  = (int)($_POST['ano_curricular'] ?? 1);

    // Validações
    if (!$nome || !$email || !$telefone || !$bi || !$faculdade_id || !$curso_id || !$numero_estudante || !$regime) {
        $erro = 'Preencha todos os campos obrigatórios.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Formato de e-mail inválido.';
    } elseif (!in_array($regime, ['diurno', 'nocturno'])) {
        $erro = 'Regime inválido.';
    } elseif ($ano_curricular < 1 || $ano_curricular > 6) {
        $erro = 'Ano curricular inválido.';
    } else {
        // Verificar duplicados
        $stmtChk = $conn->prepare("SELECT id FROM utilizadores WHERE email = ? LIMIT 1");
        $stmtChk->bind_param('s', $email);
        $stmtChk->execute();
        $stmtChk->store_result();
        if ($stmtChk->num_rows > 0) { $erro = 'Já existe uma conta com este e-mail.'; }
        $stmtChk->close();
    }

    if (!$erro) {
        $stmtChk2 = $conn->prepare("SELECT id FROM estudantes WHERE bi = ? OR numero_estudante = ? LIMIT 1");
        $stmtChk2->bind_param('ss', $bi, $numero_estudante);
        $stmtChk2->execute();
        $stmtChk2->store_result();
        if ($stmtChk2->num_rows > 0) { $erro = 'Já existe um estudante com este BI ou número de estudante.'; }
        $stmtChk2->close();
    }

    if (!$erro) {
        // Senha inicial = número do BI
        $password_hash = password_hash($bi, PASSWORD_BCRYPT, ['cost' => 12]);

        $conn->begin_transaction();
        try {
            // 1. Criar utilizador
            $s1 = $conn->prepare(
                "INSERT INTO utilizadores (nome, email, telefone, password_hash, papel, criado_por)
                 VALUES (?, ?, ?, ?, 'estudante', ?)"
            );
            $s1->bind_param('ssssi', $nome, $email, $telefone, $password_hash, $admin['id']);
            $s1->execute();
            $utilizador_id = $conn->insert_id;
            $s1->close();

            // 2. Criar ficha de estudante
            $s2 = $conn->prepare(
                "INSERT INTO estudantes
                    (utilizador_id, faculdade_id, curso_id, numero_estudante, bi, regime, ano_letivo, ano_curricular)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $s2->bind_param('iiiissii', $utilizador_id, $faculdade_id, $curso_id, $numero_estudante, $bi, $regime, $ano_letivo, $ano_curricular);
            $s2->execute();
            $s2->close();

            // 3. Auditoria
            $ip  = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            $det = "Estudante criado: $nome ($email) | NºEst: $numero_estudante";
            $s3  = $conn->prepare("INSERT INTO auditoria (utilizador_id, acao, detalhe, ip) VALUES (?, 'criar_estudante', ?, ?)");
            $s3->bind_param('iss', $admin['id'], $det, $ip);
            $s3->execute();
            $s3->close();

            $conn->commit();

            // Redirecionar para lista com mensagem de sucesso
            header('Location: listar_estudantes.php?criado=1&nome=' . urlencode($nome));
            exit;

        } catch (Exception $e) {
            $conn->rollback();
            $erro = 'Erro ao guardar. Tente novamente.';
            error_log('[RUPE] criar_estudante: ' . $e->getMessage());
        }
    }

    // Se há erro no passo 2, manter passo 2
    if ($erro) $passo = 2;
}

// Dados do passo 1 guardados para o passo 2
$p1 = [
    'nome'     => trim($_POST['nome']     ?? ''),
    'email'    => trim($_POST['email']    ?? ''),
    'telefone' => trim($_POST['telefone'] ?? ''),
    'bi'       => trim($_POST['bi']       ?? ''),
];
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Criar Estudante — RUPE Académico</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../css/estudante.css">
</head>
<body>

<!-- ── Topbar ── -->
<header class="topbar">
  <a href="dashboard.php" class="topbar-brand">
    <div class="topbar-brand-icon">
      <svg viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <rect x="3" y="11" width="18" height="11" rx="2"/>
        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
      </svg>
    </div>
    RUPE Académico
  </a>
  <div class="topbar-right">
    <span class="topbar-user">Admin: <strong><?= htmlspecialchars($admin['nome']) ?></strong></span>
    <a href="../logout.php" class="btn-ghost">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
        <polyline points="16 17 21 12 16 7"/>
        <line x1="21" y1="12" x2="9" y2="12"/>
      </svg>
      Sair
    </a>
  </div>
</header>

<!-- ── Conteúdo principal ── -->
<main class="main">

  <div class="page-header">
    <div class="breadcrumb">
      <a href="dashboard.php">Dashboard</a>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
      <a href="listar_estudantes.php">Estudantes</a>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
      <span>Novo estudante</span>
    </div>
    <h1 class="page-title">Criar novo estudante</h1>
    <p class="page-subtitle">Preencha os dados pessoais e académicos para criar a conta.</p>
  </div>

  <!-- Indicador de passos -->
  <div class="steps">
    <div class="step <?= $passo >= 1 ? ($passo > 1 ? 'done' : 'active') : 'pending' ?>">
      <div class="step-num">
        <?php if ($passo > 1): ?>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
        <?php else: ?>1<?php endif; ?>
      </div>
      <div class="step-info">
        <div class="step-label">Passo 1</div>
        <div class="step-desc">Dados pessoais</div>
      </div>
    </div>
    <div class="step-connector <?= $passo > 1 ? 'done' : 'pending' ?>"></div>
    <div class="step <?= $passo === 2 ? 'active' : 'pending' ?>">
      <div class="step-num">2</div>
      <div class="step-info">
        <div class="step-label">Passo 2</div>
        <div class="step-desc">Dados académicos</div>
      </div>
    </div>
  </div>

  <?php if ($passo === 1): ?>
  <!-- ════════════════════════════════════════
       PASSO 1 — Dados pessoais
  ════════════════════════════════════════ -->
  <div class="card">
    <div class="card-header">
      <div class="card-header-icon">
        <svg viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
          <circle cx="12" cy="7" r="4"/>
        </svg>
      </div>
      <div>
        <h2>Dados pessoais</h2>
        <p>Informações de identificação e acesso ao portal</p>
      </div>
    </div>

    <form method="POST" action="">
      <input type="hidden" name="passo" value="2">

      <div class="card-body">
        <div class="grid-2">

          <div class="field full">
            <div class="section-title">Identificação</div>
          </div>

          <div class="field full">
            <label for="nome">Nome completo <span>*</span></label>
            <div class="input-wrap">
              <svg class="icon" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              <input type="text" id="nome" name="nome" placeholder="Nome completo do estudante" value="<?= htmlspecialchars($p1['nome']) ?>" required maxlength="150">
            </div>
          </div>

          <div class="field">
            <label for="bi">Número do BI <span>*</span></label>
            <div class="input-wrap">
              <svg class="icon" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
              <input type="text" id="bi" name="bi" placeholder="000000000LA000" value="<?= htmlspecialchars($p1['bi']) ?>" required maxlength="20">
            </div>
            <span class="field-hint">14 caracteres — será a senha inicial do estudante</span>
          </div>

          <div class="field">
            <label for="telefone">Telefone <span>*</span></label>
            <div class="input-wrap">
              <svg class="icon" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.6 3.5 2 2 0 0 1 3.6 1.32h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 9a16 16 0 0 0 6 6l.91-.91a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 21.72 16.92z"/></svg>
              <input type="tel" id="telefone" name="telefone" placeholder="+244 9XX XXX XXX" value="<?= htmlspecialchars($p1['telefone']) ?>" required maxlength="30">
            </div>
          </div>

          <div class="field full">
            <div class="section-title">Acesso ao portal</div>
          </div>

          <div class="field full">
            <label for="email">E-mail institucional <span>*</span></label>
            <div class="input-wrap">
              <svg class="icon" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
              <input type="email" id="email" name="email" placeholder="estudante@uan.ao" value="<?= htmlspecialchars($p1['email']) ?>" required maxlength="180">
            </div>
          </div>

          <div class="field full">
            <div class="info-box">
              <svg viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
              <p>A senha inicial do estudante será o <strong>número do BI</strong>. O estudante deverá alterá-la após o primeiro acesso.</p>
            </div>
          </div>

        </div>
      </div>

      <div class="card-footer">
        <a href="listar_estudantes.php" class="btn-secondary">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
          Cancelar
        </a>
        <button type="submit" class="btn-primary">
          Próximo passo
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </button>
      </div>
    </form>
  </div>

  <?php else: ?>
  <!-- ════════════════════════════════════════
       PASSO 2 — Dados académicos
  ════════════════════════════════════════ -->
  <div class="card">
    <div class="card-header">
      <div class="card-header-icon">
        <svg viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M22 10v6M2 10l10-5 10 5-10 5z"/>
          <path d="M6 12v5c3 3 9 3 12 0v-5"/>
        </svg>
      </div>
      <div>
        <h2>Dados académicos</h2>
        <p>Matrícula, curso e regime de frequência</p>
      </div>
    </div>

    <?php if ($erro): ?>
    <div style="padding: 24px 32px 0;">
      <div class="alert-error">
        <svg viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span><?= htmlspecialchars($erro) ?></span>
      </div>
    </div>
    <?php endif; ?>

    <form method="POST" action="">
      <input type="hidden" name="passo"    value="2">
      <input type="hidden" name="nome"     value="<?= htmlspecialchars($p1['nome']) ?>">
      <input type="hidden" name="email"    value="<?= htmlspecialchars($p1['email']) ?>">
      <input type="hidden" name="telefone" value="<?= htmlspecialchars($p1['telefone']) ?>">
      <input type="hidden" name="bi"       value="<?= htmlspecialchars($p1['bi']) ?>">

      <div class="card-body">
        <div class="grid-2">

          <div class="field full">
            <div class="section-title">Matrícula</div>
          </div>

          <div class="field">
            <label for="numero_estudante">Número de estudante <span>*</span></label>
            <div class="input-wrap">
              <svg class="icon" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
              <input type="text" id="numero_estudante" name="numero_estudante" placeholder="ex: 2024001234" required maxlength="20">
            </div>
          </div>

          <div class="field">
            <label for="ano_letivo">Ano lectivo <span>*</span></label>
            <div class="input-wrap has-select">
              <svg class="icon" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              <select id="ano_letivo" name="ano_letivo" required>
                <?php for ($y = date('Y'); $y >= date('Y') - 3; $y--): ?>
                <option value="<?= $y ?>" <?= $y == date('Y') ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
              </select>
            </div>
          </div>

          <div class="field full">
            <div class="section-title">Curso e regime</div>
          </div>

          <div class="field full">
            <label for="faculdade_id">Faculdade <span>*</span></label>
            <div class="input-wrap has-select">
              <svg class="icon" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
              <select id="faculdade_id" name="faculdade_id" required onchange="carregarCursos(this.value)">
                <option value="">Selecione a faculdade</option>
                <?php foreach ($faculdades as $f): ?>
                <option value="<?= $f['id'] ?>"><?= htmlspecialchars($f['sigla'] . ' — ' . $f['nome']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="field full">
            <label for="curso_id">Curso <span>*</span></label>
            <div class="input-wrap has-select">
              <svg class="icon" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
              <select id="curso_id" name="curso_id" required disabled>
                <option value="">Selecione primeiro a faculdade</option>
              </select>
            </div>
          </div>

          <div class="field">
            <label for="regime">Regime <span>*</span></label>
            <div class="input-wrap has-select">
              <svg class="icon" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
              <select id="regime" name="regime" required>
                <option value="">Selecione o regime</option>
                <option value="nocturno">Nocturno</option>
                <option value="diurno">Diurno</option>
              </select>
            </div>
          </div>

          <div class="field">
            <label for="ano_curricular">Ano curricular <span>*</span></label>
            <div class="input-wrap has-select">
              <svg class="icon" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
              <select id="ano_curricular" name="ano_curricular" required>
                <?php for ($a = 1; $a <= 6; $a++): ?>
                <option value="<?= $a ?>"><?= $a ?>º ano</option>
                <?php endfor; ?>
              </select>
            </div>
          </div>

        </div>
      </div>

      <div class="card-footer">
        <button type="button" class="btn-secondary" onclick="history.back()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
          Voltar
        </button>
        <button type="submit" class="btn-primary">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
          Criar estudante
        </button>
      </div>
    </form>
  </div>
  <?php endif; ?>

</main>

<script>
// Carregar cursos via AJAX quando a faculdade muda
function carregarCursos(faculdadeId) {
  const select = document.getElementById('curso_id');
  if (!faculdadeId) {
    select.innerHTML = '<option value="">Selecione primeiro a faculdade</option>';
    select.disabled = true;
    return;
  }
  select.disabled = true;
  select.innerHTML = '<option value="">A carregar...</option>';

  fetch('../get_cursos.php?faculdade_id=' + faculdadeId)
    .then(r => r.json())
    .then(cursos => {
      select.innerHTML = '<option value="">Selecione o curso</option>';
      cursos.forEach(c => {
        const opt = document.createElement('option');
        opt.value = c.id;
        opt.textContent = c.nome;
        select.appendChild(opt);
      });
      select.disabled = false;
    })
    .catch(() => {
      select.innerHTML = '<option value="">Erro ao carregar cursos</option>';
      select.disabled = false;
    });
}
</script>

</body>
</html>