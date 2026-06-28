<?php
session_start();

// Remove todas as variáveis da sessão
$_SESSION = [];

// Destrói a sessão
session_destroy();

//Redireciona para a pagina de login
header("Location: /rupe-system/login.php");
exit();
?>