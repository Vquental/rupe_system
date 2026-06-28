<?php
// ═══════════════════════════════════════════════════════════════
//  diagnostico.php  —  RUPE Académico · UAN
//  Testa a ligação à BD e verifica todas as tabelas e dados seed.
//  APAGAR este ficheiro após usar! Nunca deixar em produção.
// ═══════════════════════════════════════════════════════════════
require_once __DIR__ . '/db.php';

$ok  = '<span style="color:#00C48C;font-weight:600">✓ OK</span>';
$err = '<span style="color:#FF5A5F;font-weight:600">✗ ERRO</span>';

$resultados = [];

// 1. Ligação
$resultados[] = ['Ligação à base de dados', true, 'mysqli conectado'];

// 2. Charset
$charset = $conn->character_set_name();
$resultados[] = ['Charset', $charset === 'utf8mb4', $charset];

// 3. Fuso horário
$tz = $conn->query("SELECT @@session.time_zone as tz")->fetch_assoc()['tz'];
$resultados[] = ['Fuso horário (deve ser +01:00)', $tz === '+01:00', $tz];

// 4. Tabelas e contagem de registos
$tabelas = [
    'faculdades'   => ['min' => 1,  'label' => 'Faculdades seed'],
    'cursos'       => ['min' => 1,  'label' => 'Cursos seed'],
    'utilizadores' => ['min' => 1,  'label' => 'Admin inicial'],
    'estudantes'   => ['min' => 0,  'label' => 'Estudantes (pode estar vazio)'],
    'tipos_taxa'   => ['min' => 1,  'label' => 'Tipos de taxa seed'],
    'rupes'        => ['min' => 0,  'label' => 'RUPEs (pode estar vazio)'],
    'pagamentos'   => ['min' => 0,  'label' => 'Pagamentos (pode estar vazio)'],
    'auditoria'    => ['min' => 0,  'label' => 'Auditoria (pode estar vazio)'],
];

foreach ($tabelas as $tabela => $cfg) {
    $res = $conn->query("SELECT COUNT(*) as n FROM `$tabela`");
    if (!$res) {
        $resultados[] = [$cfg['label'] . " ($tabela)", false, $conn->error];
    } else {
        $n = (int) $res->fetch_assoc()['n'];
        $passou = $n >= $cfg['min'];
        $resultados[] = [$cfg['label'] . " ($tabela)", $passou, "$n registo(s)"];
    }
}

// 5. Verificar admin seed
$admin = $conn->query("SELECT email, papel FROM utilizadores WHERE papel='admin' LIMIT 1")->fetch_assoc();
if ($admin) {
    $resultados[] = ['Conta admin encontrada', true, $admin['email']];
} else {
    $resultados[] = ['Conta admin encontrada', false, 'Nenhuma conta admin na BD'];
}

// 6. Verificar password_hash do admin (Admin@UAN2025)
$adminFull = $conn->query("SELECT password_hash FROM utilizadores WHERE papel='admin' LIMIT 1")->fetch_assoc();
if ($adminFull) {
    $hashValido = password_verify('Admin@UAN2025', $adminFull['password_hash']);
    $resultados[] = ['Hash da senha admin válida', $hashValido, $hashValido ? 'password_verify passou' : 'Hash não corresponde a Admin@UAN2025'];
}

// 7. Testar prepared statement
$stmt = $conn->prepare("SELECT id FROM utilizadores WHERE email = ? LIMIT 1");
$testEmail = 'admin@uan.ao';
$stmt->bind_param('s', $testEmail);
$stmt->execute();
$stmt->store_result();
$found = $stmt->num_rows > 0;
$stmt->close();
$resultados[] = ['Prepared statements', true, 'Funcional'];
$resultados[] = ['Admin admin@uan.ao existe', $found, $found ? 'Encontrado' : 'Não encontrado'];

// 8. Testar INSERT + DELETE na auditoria (teste real de escrita)
$ip   = '127.0.0.1';
$acao = 'diagnostico_teste';
$det  = 'Teste automático de escrita — pode apagar';
$ins  = $conn->prepare("INSERT INTO auditoria (utilizador_id, acao, detalhe, ip) VALUES (NULL,?,?,?)");
$ins->bind_param('sss', $acao, $det, $ip);
$ins->execute();
$newId = $conn->insert_id;
$ins->close();
$conn->query("DELETE FROM auditoria WHERE id = $newId");
$resultados[] = ['Escrita na BD (INSERT/DELETE)', $newId > 0, $newId > 0 ? "ID $newId criado e apagado" : 'Falhou'];

// 9. Verificar FKs activas
$fk = $conn->query("SELECT @@foreign_key_checks as fk")->fetch_assoc()['fk'];
$resultados[] = ['Foreign keys activas', (bool)$fk, $fk ? 'Sim' : 'Não'];

$totalOk   = count(array_filter($resultados, fn($r) => $r[1]));
$totalFail = count($resultados) - $totalOk;
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Diagnóstico BD — RUPE Académico</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Inter', sans-serif; background: #F8FAFC; color: #0F172A; padding: 40px 20px; }
    .card { max-width: 720px; margin: 0 auto; background: #fff; border-radius: 16px; border: 1px solid #E2E8F0; overflow: hidden; box-shadow: 0 8px 24px rgba(15,23,42,0.07); }
    .card-header { background: linear-gradient(135deg, #0D47D9, #0A2FA0); padding: 28px 32px; }
    .card-header h1 { font-size: 20px; font-weight: 700; color: #fff; }
    .card-header p  { font-size: 13px; color: rgba(255,255,255,0.65); margin-top: 4px; }
    .summary { display: flex; gap: 16px; padding: 20px 32px; border-bottom: 1px solid #E2E8F0; }
    .badge { display: flex; align-items: center; gap: 8px; padding: 8px 16px; border-radius: 8px; font-size: 14px; font-weight: 600; }
    .badge-ok   { background: #ECFDF5; color: #065F46; }
    .badge-fail { background: #FFF1F2; color: #9F1239; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; padding: 12px 32px; font-size: 12px; font-weight: 600; color: #64748B; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid #E2E8F0; background: #F8FAFC; }
    td { padding: 14px 32px; font-size: 14px; border-bottom: 1px solid #F1F5F9; vertical-align: middle; }
    tr:last-child td { border-bottom: none; }
    .status { display: inline-flex; align-items: center; gap: 6px; }
    .detalhe { color: #64748B; font-size: 13px; }
    .warning { background: #FFFBEB; border: 1px solid #FEF3C7; border-radius: 8px; padding: 14px 16px; margin: 20px 32px 24px; font-size: 13px; color: #92400E; display: flex; gap: 8px; }
  </style>
</head>
<body>
<div class="card">
  <div class="card-header">
    <h1>Diagnóstico da Base de Dados</h1>
    <p>RUPE Académico · UAN — <?= date('d/m/Y H:i:s') ?></p>
  </div>
  <div class="summary">
    <div class="badge badge-ok">✓ <?= $totalOk ?> verificações passaram</div>
    <?php if ($totalFail > 0): ?>
    <div class="badge badge-fail">✗ <?= $totalFail ?> falharam</div>
    <?php endif; ?>
  </div>
  <table>
    <tr><th>Verificação</th><th>Estado</th><th>Detalhe</th></tr>
    <?php foreach ($resultados as [$label, $passou, $detalhe]): ?>
    <tr>
      <td><?= htmlspecialchars($label) ?></td>
      <td><?= $passou ? $ok : $err ?></td>
      <td class="detalhe"><?= htmlspecialchars($detalhe) ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <div class="warning">
    ⚠️ <strong>Lembrete:</strong> Apaga este ficheiro do servidor após usar. Nunca deve ficar acessível em produção.
  </div>
</div>
</body>
</html>