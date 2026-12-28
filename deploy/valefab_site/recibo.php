<?php
// Lee el recibo CFE (PDF o foto) con Claude y devuelve kWh del bimestre más alto, pago, nombre y tarifa.
// POST multipart: file=<recibo>, num=<VF-...>. El archivo se guarda (privado) para que la Oficina lo vea.
// GET ?ver=K&f=<nombre> -> devuelve un recibo guardado (para el aviso a la Oficina).
header('Cache-Control: no-store');
date_default_timezone_set('America/Cancun');
$KEY = 'vf7Kq2';
$dir = dirname(__DIR__) . '/vf_recibos';
if (!is_dir($dir) && !@mkdir($dir, 0700, true)) { $dir = __DIR__ . '/.vf_recibos'; @mkdir($dir, 0700, true); @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n"); }

if (isset($_GET['ver'])) {
  if ($_GET['ver'] !== $KEY) { http_response_code(403); exit; }
  $f = basename((string)($_GET['f'] ?? ''));
  $p = $dir . '/' . $f;
  if (!$f || !is_file($p)) { http_response_code(404); exit; }
  $ext = strtolower(pathinfo($p, PATHINFO_EXTENSION));
  header('Content-Type: ' . ($ext === 'pdf' ? 'application/pdf' : ($ext === 'png' ? 'image/png' : ($ext === 'webp' ? 'image/webp' : 'image/jpeg'))));
  readfile($p); exit;
}

header('Content-Type: application/json');
$fail = function($why, $extra = []) { echo json_encode(['ok' => false, 'error' => $why] + $extra); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) $fail('sin_archivo');
$tmp = $_FILES['file']['tmp_name'];
if (filesize($tmp) > 12 * 1024 * 1024) $fail('muy_grande');
$head = file_get_contents($tmp, false, null, 0, 12);
if (strncmp($head, '%PDF', 4) === 0) { $mime = 'application/pdf'; $ext = 'pdf'; }
elseif (strncmp($head, "\xFF\xD8\xFF", 3) === 0) { $mime = 'image/jpeg'; $ext = 'jpg'; }
elseif (strncmp($head, "\x89PNG", 4) === 0) { $mime = 'image/png'; $ext = 'png'; }
elseif (substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP') { $mime = 'image/webp'; $ext = 'webp'; }
else $fail('formato');

$num = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_POST['num'] ?? '')) ?: ('VF-' . date('ymd-His'));
$name = $num . '.' . $ext;
@copy($tmp, $dir . '/' . $name);

$api = '';
if (is_file(__DIR__ . '/_vf_secret.php')) { include __DIR__ . '/_vf_secret.php'; $api = defined('VF_ANTHROPIC_KEY') ? VF_ANTHROPIC_KEY : ''; }
if (!$api) $fail('sin_llave', ['archivo' => $name]);

$data = base64_encode(file_get_contents($tmp));
$block = $mime === 'application/pdf'
  ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $data]]
  : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $data]];
$prompt = 'Esto debería ser un recibo de luz de CFE (México). Léelo como lo haría una persona. '
  . 'Responde SOLO con un JSON, sin texto alrededor: {"es_recibo":true|false,"nombre":"titular del servicio escrito como se dice: nombre(s) y después apellidos, ej. Giovanni Lo Verso (en el recibo suele venir al revés); vacío si no hay","tarifa":"ej. 1C, 1D, DAC, PDBT o vacío",'
  . '"historial":[{"periodo":"texto","kwh":número,"dias":número o null}],"kwh_periodo_actual":número o null,"dias_periodo_actual":número o null,"total_a_pagar":número o null}. '
  . 'El historial sale de la tabla/gráfica de consumo histórico (todas las filas que veas). Si es recibo mensual, pon dias≈30. Números sin comas ni símbolos. JSON compacto en una sola línea, máximo 14 filas de historial.';
$req = json_encode([
  'model' => 'claude-haiku-5-5',
  'max_tokens' => 4000,
  'messages' => [['role' => 'user', 'content' => [$block, ['type' => 'text', 'text' => $prompt]]]],
]);
$ch = curl_init('https://api.anthropic.com/v1/messages');
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
  CURLOPT_HTTPHEADER => ['content-type: application/json', 'x-api-key: ' . $api, 'anthropic-version: 2023-06-01'],
  CURLOPT_POSTFIELDS => $req]);
$res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
if ($code !== 200 || !$res) $fail('api_' . $code, ['archivo' => $name]);
$txt = '';
foreach ((json_decode($res, true)['content'] ?? []) as $c) if (($c['type'] ?? '') === 'text') $txt .= $c['text'];
@file_put_contents($dir . '/_lecturas.log', date('c') . ' ' . $name . ' ' . str_replace("\n", ' ', mb_substr($txt, 0, 1500)) . "\n", FILE_APPEND);
if (!preg_match('/\{.*\}/s', $txt, $m)) $fail('sin_json', ['archivo' => $name]);
$j = json_decode($m[0], true);
if (!is_array($j) || empty($j['es_recibo'])) $fail('no_es_recibo', ['archivo' => $name]);

// Regla de Fabio: el bimestre más alto (equivalente a 60 días)
$per = [];
foreach (($j['historial'] ?? []) as $h) {
  $k = (float)($h['kwh'] ?? 0); $d = (float)($h['dias'] ?? 0);
  if ($k > 0) $per[] = ($d > 0 && $d < 45) ? $k * 60 / $d : $k;
}
$ka = (float)($j['kwh_periodo_actual'] ?? 0); $da = (float)($j['dias_periodo_actual'] ?? 0);
if ($ka > 0) $per[] = ($da > 0 && $da < 45) ? $ka * 60 / $da : $ka;
$kwhMax = $per ? round(max($per)) : 0;
if ($kwhMax <= 0) $fail('sin_consumo', ['archivo' => $name]);
$pago = (float)($j['total_a_pagar'] ?? 0);
if ($da > 0 && $da < 45 && $pago > 0) $pago = $pago * 60 / $da;
echo json_encode(['ok' => true, 'archivo' => $name, 'kwhMax' => $kwhMax, 'pago' => round($pago),
  'nombre' => mb_substr(trim((string)($j['nombre'] ?? '')), 0, 60), 'tarifa' => mb_substr((string)($j['tarifa'] ?? ''), 0, 6)], JSON_UNESCAPED_UNICODE);
