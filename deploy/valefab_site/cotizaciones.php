<?php
// Copia di ogni preventivo fatto nella oficina di valefab.mx (con il nome se il cliente lo scrive o se viene dal recibo PDF).
// POST JSON  -> salva una riga
// ?list=K[&since=YYYY-MM-DDTHH:MM] -> elenco (JSON)
header('Cache-Control: no-store');
date_default_timezone_set('America/Cancun');
$KEY = 'vf7Kq2';
$file = dirname(__DIR__) . '/vf_cotizaciones.jsonl';
if (!is_writable(dirname($file))) { $file = __DIR__ . '/.vf_cotizaciones.jsonl'; }

// Las cotizaciones ya mandadas al instante por el PC de Fabio (avvisa-subito.py) se marcan aquí:
// ?sent=K&num=VF-...  -> marca;  ?list=K -> no las incluye (las manda ya el PC); &todos=1 -> todas (para reportes)
$sentFile = dirname($file) . '/' . (strpos(basename($file), '.') === 0 ? '.' : '') . 'vf_enviados.txt';
$sent = is_file($sentFile) ? array_flip(file($sentFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : [];
if (isset($_GET['sent'])) {
  header('Content-Type: application/json');
  if ($_GET['sent'] !== $KEY) { http_response_code(403); echo '{}'; exit; }
  $n = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_GET['num'] ?? ''));
  if ($n && !isset($sent[$n])) file_put_contents($sentFile, $n . "\n", FILE_APPEND | LOCK_EX);
  echo json_encode(['ok' => (bool)$n]); exit;
}
if (isset($_GET['list'])) {
  header('Content-Type: application/json');
  if ($_GET['list'] !== $KEY) { http_response_code(403); echo '[]'; exit; }
  $since = isset($_GET['since']) ? $_GET['since'] : '';
  $out = [];
  if (is_file($file)) {
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
      $r = json_decode($l, true);
      if (!$r || ($since && strcmp($r['fecha'], $since) <= 0)) continue;
      $r['enviado'] = isset($sent[$r['num'] ?? '']);
      if ($r['enviado'] && empty($_GET['todos'])) continue;
      $out[] = $r;
    }
  }
  echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(204); exit; }
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) { http_response_code(204); exit; }
$num = function($v){ return is_numeric($v) ? round($v + 0, 2) : null; };
$str = function($v, $n){ return substr(preg_replace('/[^A-Za-z0-9 \-\.\/×]/u', '', (string)$v), 0, $n); };
$r = [
  'fecha'   => date('Y-m-d\TH:i:s'),
  'num'     => $str($in['num'] ?? '', 20),
  'nombre'  => substr(trim(preg_replace('/[^\p{L}0-9 .\'-]/u', '', (string)($in['nombre'] ?? ''))), 0, 60),
  'telefono'=> substr(preg_replace('/\D/', '', (string)($in['telefono'] ?? '')), 0, 15),
  'idioma'  => ($in['idioma'] ?? '') === 'en' ? 'en' : 'es',
  'fuente'  => in_array($in['fuente'] ?? '', ['pdf','foto','recibo'], true) ? $in['fuente'] : 'manual',
  'kwh'     => $num($in['kwh'] ?? null),
  'pago'    => $num($in['pago'] ?? null),
  'tarifa'  => $str($in['tarifa'] ?? '', 6),
  'paneles' => $num($in['paneles'] ?? null),
  'kw'      => $num($in['kw'] ?? null),
  'inversor'=> $str($in['inversor'] ?? '', 20),
  'precio'  => $num($in['precio'] ?? null),
  'anios'   => $num($in['anios'] ?? null),
  'medida'  => !empty($in['medida']),
  'prefiere'=> (($in['prefiere'] ?? '') === 'llamada') ? 'llamada' : 'cotizacion',
  'cuando'  => substr(trim(preg_replace('/[^\p{L}0-9 .\/()·:,-]/u', '', (string)($in['cuando'] ?? ''))), 0, 60),
  'codigo'  => substr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($in['codigo'] ?? ''))), 0, 20),  'archivo' => preg_replace('/[^A-Za-z0-9.\-]/', '', (string)($in['archivo'] ?? '')),
  'recibo'  => '',
  'sin_leer'=> !empty($in['sin_leer']),
];
if ($r['archivo']) $r['recibo'] = 'https://valefab.mx/recibo.php?ver=' . $KEY . '&f=' . $r['archivo'];
file_put_contents($file, json_encode($r, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
http_response_code(204);
