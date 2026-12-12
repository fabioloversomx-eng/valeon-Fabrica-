<?php
// Contatore anonimo dei passi nella "oficina" di valefab.mx (nessun dato personale).
// ?ev=nome  -> +1 all'evento (solo nomi in lista)
// ?stats=K  -> totali e conteggio per giorno (JSON)
header('Cache-Control: no-store');
date_default_timezone_set('America/Cancun');
$EV = ['pagina','entrar','entrar_en','como','cotizar','recibo_pdf','datos_manual','cotizacion','descarga_pdf','whatsapp','llamar','formulario','lead','tienda','telefono'];
$KEY = 'vf7Kq2';
$file = dirname(__DIR__) . '/vf_eventos.json';
if (!is_writable(dirname($file))) { $file = __DIR__ . '/.vf_eventos.json'; }

if (isset($_GET['stats'])) {
  header('Content-Type: application/json');
  if ($_GET['stats'] !== $KEY) { http_response_code(403); echo '{}'; exit; }
  $d = is_file($file) ? json_decode(file_get_contents($file), true) : [];
  echo json_encode($d ?: new stdClass(), JSON_PRETTY_PRINT);
  exit;
}

$ev = isset($_GET['ev']) ? $_GET['ev'] : '';
if (!in_array($ev, $EV, true)) { http_response_code(204); exit; }
$fp = fopen($file, 'c+');
if ($fp && flock($fp, LOCK_EX)) {
  $raw = stream_get_contents($fp);
  $d = $raw ? json_decode($raw, true) : [];
  if (!is_array($d)) $d = [];
  $day = date('Y-m-d');
  $d['total'][$ev] = ($d['total'][$ev] ?? 0) + 1;
  $d['dias'][$day][$ev] = ($d['dias'][$day][$ev] ?? 0) + 1;
  ftruncate($fp, 0); rewind($fp);
  fwrite($fp, json_encode($d));
  fflush($fp); flock($fp, LOCK_UN);
}
if ($fp) fclose($fp);
http_response_code(204);
