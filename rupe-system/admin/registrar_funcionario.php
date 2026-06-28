<?php
// ═══════════════════════════════════════════════════════════════
//  admin/registar_funcionario.php  —  RUPE Académico · UAN
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
exigir_papel('admin');

$admin = utilizador_sessao();
$erro = '';
$sucesso = '';

// Processar o Formulário de Cadastro
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome     = trim($_POST['nome'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $telefone = trim($_POST['telefone'] ?? '');
    $password = $_POST['password'] ?? '';

    // Validações básicas de segurança
    if (empty($nome) || empty($email) || empty($telefone) || empty($password)) {
        $erro = 'Por favor, preencha todos os campos obrigatórios.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'O endereço de email introduzido não é válido.';
    } elseif (strlen($password) < 6) {
        $erro = 'A palavra-passe deve conter pelo menos 6 caracteres.';
    } else {
        
        // 1. Verificar se o email já existe na tabela utilizadores
        $stmtChk = $conn->prepare("SELECT id FROM utilizadores WHERE email = ? LIMIT 1");
        $stmtChk->bind_param('s', $email);
        $stmtChk->execute();
        if ($stmtChk->get_result()->num_rows > 0) {
            $erro = 'Este endereço de email já se encontra registado no sistema.';
        }
        $stmtChk->close();

        // 2. Se não houver erros, fazer o registo
        if (empty($erro)) {
            $conn->begin_transaction();
            try {
                // Gerar o Hash seguro seguindo o padrão da sua base de dados
                $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $papel = 'admin';
                $activo = 1; // 1 = Activo (Tinyint no MySQL)

                // INSERÇÃO EXATA: nome, email, telefone, password_hash, papel, activo, criado_por
                $stmtUser = $conn->prepare("INSERT INTO utilizadores (nome, email, telefone, password_hash, papel, activo, criado_por) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmtUser->bind_param('sssssii', $nome, $email, $telefone, $passwordHash, $papel, $activo, $admin['id']);
                $stmtUser->execute();
                $stmtUser->close();

                // Gravar na trilha de Auditoria
                $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
                $detalheAuditoria = "Novo Administrador registado: $nome ($email) | Telefone: $telefone";
                $stmtAud = $conn->prepare("INSERT INTO auditoria (utilizador_id, acao, detalhe, ip) VALUES (?, 'criar_utilizador', ?, ?)");
                $stmtAud->bind_param('iss', $admin['id'], $detalheAuditoria, $ip);
                $stmtAud->execute();
                $stmtAud->close();

                $conn->commit();
                $sucesso = "Funcionário administrativo cadastrado com sucesso!";
                
                // Limpar variáveis para reiniciar o formulário
                $nome = $email = $telefone = '';
                
            } catch (Exception $e) {
                $conn->rollback();
                $erro = "Erro crítico ao salvar no sistema: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Cadastrar Funcionário — RUPE Académico</title>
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
        <a href="dashboard.php" class="nav-item">Dashboard</a>
      </div>
      <div class="nav-section">
        <div class="nav-label">Gestão</div>
        <a href="listar_estudantes.php" class="nav-item">Estudantes</a>
        <a href="pagamentos.php" class="nav-item">Pagamentos</a>
        <a href="rupes.php" class="nav-item">RUPEs</a>
      </div>
    </nav>
  </aside>

  <div class="content">
    <div class="page" style="max-width: 700px; margin: 0 auto;">
      <h1 class="page-title">Cadastrar Novo Funcionário</h1>
      <p class="page-subtitle">Crie contas com privilégios de Administrador para gerir o sistema da UAN</p>

      <?php if ($erro): ?>
        <div style="background: #FFF1F2; color: #9F1239; padding: 14px; border-radius: 8px; border: 1px solid #FDA4AF; margin: 20px 0; font-size: 14px; font-weight: 500;">
          ⚠️ <?= htmlspecialchars($erro) ?>
        </div>
      <?php endif; ?>

      <?php if ($sucesso): ?>
        <div style="background: #ECFDF5; color: #065F46; padding: 14px; border-radius: 8px; border: 1px solid #A7F3D0; margin: 20px 0; font-size: 14px; font-weight: 500;">
          ✅ <?= htmlspecialchars($sucesso) ?>
        </div>
      <?php endif; ?>

      <div class="filtros" style="display: block; padding: 24px; margin-top: 20px;">
        <form method="POST" action="">
          
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
            <div class="filtro-group">
              <label>Nome Completo *</label>
              <input class="filtro-input" type="text" name="nome" value="<?= htmlspecialchars($nome ?? '') ?>" required>
            </div>
            <div class="filtro-group">
              <label>Contacto Telefónico *</label>
              <input class="filtro-input" type="text" name="telefone" value="<?= htmlspecialchars($telefone ?? '') ?>" placeholder="Ex: +244 9XX XXX XXX" required>
            </div>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 24px;">
            <div class="filtro-group">
              <label>Email Institucional *</label>
              <input class="filtro-input" type="email" name="email" value="<?= htmlspecialchars($email ?? '') ?>" placeholder="admin@uan.ao" required>
            </div>
            <div class="filtro-group">
              <label>Palavra-passe Inicial *</label>
              <input class="filtro-input" type="password" name="password" placeholder="Mínimo 6 caracteres" required>
            </div>
          </div>

          <div style="display: flex; justify-content: flex-end; gap: 12px; border-top: 1px solid var(--border); padding-top: 20px;">
            <a href="dashboard.php" class="btn-limpar" style="line-height: 40px; text-align: center;">Cancelar</a>
            <button type="submit" class="btn-filtrar" style="width: auto; padding: 0 32px;">Registar Administrador</button>
          </div>

        </form>
      </div>

    </div>
  </div>
</div>
</body>
</html>