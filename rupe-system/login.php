<?php
// ═══════════════════════════════════════════════════════════════
//  login.php  —  Autenticação · RUPE Académico · UAN
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/config/db.php';

if (session_status() === PHP_SESSION_NONE) session_start();

// Já autenticado → redirecionar
if (!empty($_SESSION['utilizador_id'])) {
    $destino = ($_SESSION['papel'] === 'admin') ? '/admin/dashboard.php' : '/estudantes/dashboard.php';
    header('Location: ' . $destino);
    exit;
}

$erro   = '';
$email  = '';

// ── Processar POST ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']  ?? '');
    $senha = trim($_POST['senha']  ?? '');

    if ($email === '' || $senha === '') {
        $erro = 'Preencha o e-mail e a senha.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Formato de e-mail inválido.';
    } else {
        $stmt = $conn->prepare(
            "SELECT id, nome, email, password_hash, papel, activo
               FROM utilizadores
              WHERE email = ?
              LIMIT 1"
        );
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $utilizador = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$utilizador) {
            $erro = 'E-mail ou senha incorrectos.';
        } elseif (!$utilizador['activo']) {
            $erro = 'Esta conta está desactivada. Contacte a secretaria.';
        } elseif (!password_verify($senha, $utilizador['password_hash'])) {
            $erro = 'E-mail ou senha incorrectos.';
            // Registar tentativa falhada na auditoria
            $ip   = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            $det  = "Login falhado para: $email";
            $conn->query("INSERT INTO auditoria (utilizador_id, acao, detalhe, ip)
                          VALUES (NULL, 'login_falhou', '$det', '$ip')");
        } else {
            // ── Sessão ──
            session_regenerate_id(true);
            $_SESSION['utilizador_id'] = $utilizador['id'];
            $_SESSION['nome']          = $utilizador['nome'];
            $_SESSION['email']         = $utilizador['email'];
            $_SESSION['papel']         = $utilizador['papel'];

            // Actualizar último login
            $conn->query("UPDATE utilizadores SET ultimo_login = NOW() WHERE id = {$utilizador['id']}");

            // Auditoria
            $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            $stmt2 = $conn->prepare("INSERT INTO auditoria (utilizador_id, acao, detalhe, ip)
                                     VALUES (?, 'login_sucesso', ?, ?)");
            $det = "Login bem-sucedido — papel: {$utilizador['papel']}";
            $stmt2->bind_param('iss', $utilizador['id'], $det, $ip);
            $stmt2->execute();
            $stmt2->close();

            // Redirecionar
            $destino = $_SESSION['redirect_after_login']
                ?? (($utilizador['papel'] === 'admin')  ? '/rupe-system/admin/dashboard.php'   : '/rupe-system/estudantes/dashboard.php');
            unset($_SESSION['redirect_after_login']);
            header('Location: ' . $destino);
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Entrar — RUPE Académico · UAN</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="css/login.css" rel="stylesheet">
  
</head>
<body>

<div class="wrapper">

  <!-- ── Painel esquerdo ── -->
  <div class="panel-brand">
    <div class="brand-content">

      <div class="brand-logo">
        <div class="brand-logo-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="11" width="18" height="11" rx="2"/>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
          </svg>
        </div>
        <span class="brand-logo-text">RUPE Académico</span>
      </div>

      <!-- Ilustração SVG animada -->
      <svg class="illustration" viewBox="0 0 220 180" fill="none" xmlns="http://www.w3.org/2000/svg">
        <!-- Documento principal -->
        <rect x="45" y="20" width="130" height="150" rx="12" fill="rgba(255,255,255,0.12)" stroke="rgba(255,255,255,0.25)" stroke-width="1.5"/>
        <rect x="45" y="20" width="130" height="40" rx="12" fill="rgba(255,255,255,0.18)"/>
        <rect x="45" y="48" width="130" height="12" fill="rgba(255,255,255,0.18)"/>
        <!-- Texto simulado no documento -->
        <rect x="62" y="78"  width="96" height="7" rx="3.5" fill="rgba(255,255,255,0.30)"/>
        <rect x="62" y="94"  width="80" height="6" rx="3"   fill="rgba(255,255,255,0.18)"/>
        <rect x="62" y="108" width="88" height="6" rx="3"   fill="rgba(255,255,255,0.18)"/>
        <rect x="62" y="122" width="60" height="6" rx="3"   fill="rgba(255,255,255,0.18)"/>
        <!-- Linha de separação -->
        <line x1="62" y1="140" x2="158" y2="140" stroke="rgba(255,255,255,0.15)" stroke-width="1"/>
        <!-- Valor em destaque -->
        <rect x="62" y="148" width="96" height="14" rx="7"  fill="rgba(32,212,255,0.25)" stroke="rgba(32,212,255,0.5)" stroke-width="1"/>
        <rect x="72" y="152" width="40" height="6" rx="3"   fill="rgba(32,212,255,0.70)"/>
        <!-- Ícone no cabeçalho -->
        <circle cx="70" cy="37" r="8" fill="rgba(32,212,255,0.30)"/>
        <path d="M67 37l2 2 4-4" stroke="#20D4FF" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
        <!-- Título simulado -->
        <rect x="86" y="32"  width="72" height="7" rx="3.5" fill="rgba(255,255,255,0.60)"/>
        <!-- Crachá de estado -->
        <rect x="140" y="108" width="40" height="16" rx="8" fill="rgba(0,196,140,0.25)" stroke="rgba(0,196,140,0.5)" stroke-width="1"/>
        <rect x="148" y="113" width="24" height="5" rx="2.5" fill="rgba(0,196,140,0.80)"/>
        <!-- Sombra decorativa -->
        <ellipse cx="110" cy="174" rx="55" ry="6" fill="rgba(0,0,0,0.12)"/>
      </svg>

      <h1 class="brand-title">Portal de Pagamentos<br>Académicos</h1>
      <p class="brand-desc">Gere as tuas RUPEs, acompanha o estado dos pagamentos e acede ao histórico académico — tudo num só lugar.</p>

      <div class="feature-pills">
        <div class="pill">
          <div class="pill-icon">
            <svg viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
            </svg>
          </div>
          <div>
            <div class="pill-label">Acesso seguro</div>
            <div class="pill-sub">Sessão protegida</div>
          </div>
        </div>
        <div class="pill">
          <div class="pill-icon">
            <svg viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <rect x="2" y="5" width="20" height="14" rx="2"/>
              <path d="M2 10h20"/>
            </svg>
          </div>
          <div>
            <div class="pill-label">RUPE automática</div>
            <div class="pill-sub">Geração instantânea</div>
          </div>
        </div>
        <div class="pill">
          <div class="pill-icon">
            <svg viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
              <polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
          </div>
          <div>
            <div class="pill-label">Confirmação real</div>
            <div class="pill-sub">Via API bancária</div>
          </div>
        </div>
      </div>

    </div>
  </div>

  <!-- ── Painel direito (formulário) ── -->
  <div class="panel-form">
    <div class="form-inner">

      <div class="form-header">
        <p class="form-eyebrow">Portal UAN</p>
        <h2 class="form-title">Bem-vindo de volta</h2>
        <p class="form-subtitle">Introduza as suas credenciais para aceder ao portal.</p>
      </div>

      <?php if ($erro): ?>
      <div class="alert-error" role="alert">
        <svg viewBox="0 0 24 24" fill="none" stroke="#FF5A5F" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="10"/>
          <line x1="12" y1="8" x2="12" y2="12"/>
          <line x1="12" y1="16" x2="12.01" y2="16"/>
        </svg>
        <span><?= htmlspecialchars($erro) ?></span>
      </div>
      <?php endif; ?>

      <form method="POST" action="" novalidate>

        <div class="field">
          <label for="email">E-mail institucional</label>
          <div class="input-wrap">
            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
              <polyline points="22,6 12,13 2,6"/>
            </svg>
            <input
              type="email"
              id="email"
              name="email"
              placeholder="nome@uan.ao"
              value="<?= htmlspecialchars($email) ?>"
              autocomplete="email"
              required
              class="<?= $erro ? 'error-field' : '' ?>"
            >
          </div>
        </div>

        <div class="field">
          <label for="senha">Senha</label>
          <div class="input-wrap">
            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <rect x="3" y="11" width="18" height="11" rx="2"/>
              <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <input
              type="password"
              id="senha"
              name="senha"
              placeholder="••••••••"
              autocomplete="current-password"
              required
              class="<?= $erro ? 'error-field' : '' ?>"
            >
            <button type="button" class="toggle-pass" id="toggleSenha" aria-label="Mostrar/ocultar senha">
              <svg id="eyeIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                <circle cx="12" cy="12" r="3"/>
              </svg>
            </button>
          </div>
          <div class="field-footer">
            <a href="/recuperar-senha.php" class="link-forgot">Esqueceu a senha?</a>
          </div>
        </div>

        <div class="field-check">
          <input type="checkbox" id="lembrar" name="lembrar">
          <label for="lembrar">Manter sessão iniciada</label>
        </div>

        <button type="submit" class="btn-primary">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>
            <polyline points="10 17 15 12 10 7"/>
            <line x1="15" y1="12" x2="3" y2="12"/>
          </svg>
          Entrar no portal
        </button>

        <div class="divider">ou</div>

        <div class="access-info">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"/>
            <line x1="12" y1="8" x2="12" y2="12"/>
            <line x1="12" y1="16" x2="12.01" y2="16"/>
          </svg>
          <p>O acesso ao portal é <strong>fornecido pela secretaria</strong>. Se ainda não tem conta, dirija-se ao balcão de atendimento ou contacte <strong>secretaria@uan.ao</strong></p>
        </div>

      </form>
    </div>
  </div>

</div>

<script>
  // Toggle visibilidade da senha
  const toggleBtn  = document.getElementById('toggleSenha');
  const senhaInput = document.getElementById('senha');
  const eyeIcon    = document.getElementById('eyeIcon');

  const eyeOpen = `<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>`;
  const eyeOff  = `<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/>`;

  toggleBtn.addEventListener('click', () => {
    const hidden = senhaInput.type === 'password';
    senhaInput.type = hidden ? 'text' : 'password';
    eyeIcon.innerHTML = hidden ? eyeOff : eyeOpen;
  });

  // Foco automático no campo email (se vazio) ou senha (se email já preenchido)
  window.addEventListener('DOMContentLoaded', () => {
    const email = document.getElementById('email');
    const senha = document.getElementById('senha');
    if (email.value) { senha.focus(); } else { email.focus(); }
  });
</script>

</body>
</html>