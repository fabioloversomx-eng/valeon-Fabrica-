<?php
// Guarda el PDF de la cotización que arma la página (jsPDF), para mandarlo por WhatsApp.
// Nombre: cot/<num>-<k>.pdf con k = sha256("<num>|<dígitos del teléfono>") primeros 10 (no se puede adivinar).
header('Content-Type: application/json'); header('Cache-Control: no-store');
$num = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_POST['num'] ?? ''));
$tel = preg_replace('/\D/', '', (string)($_POST['tel'] ?? ''));
if (!preg_match('/^VF-\d{6}-\d{3}$/', $num) || strlen($tel) < 8 || empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) { echo '{"ok":false}'; exit; }
$tmp = $_FILES['file']['tmp_name'];
if (filesize($tmp) > 2 * 1024 * 1024 || file_get_contents($tmp, false, null, 0, 4) !== '%PDF') { echo '{"ok":false}'; exit; }
$dir = __DIR__ . '/cot';
if (!is_dir($dir)) { @mkdir($dir, 0755, true); @file_put_contents($dir . '/index.html', ''); }
$k = substr(hash('sha256', $num . '|' . $tel), 0, 10);
$ok = @move_uploaded_file($tmp, "$dir/$num-$k.pdf");
echo json_encode(['ok' => (bool)$ok]);
