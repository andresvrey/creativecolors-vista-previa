<?php
// Recibe «Trabaja con nosotros» (src/components/paginas/Trabaja.astro) y lo manda por correo,
// con la hoja de vida adjunta, usando mail() del hosting (InMotion). Mismas defensas que enviar.php.
// DESTINATARIO queda vacío hasta que Creative Colors diga el buzón de Gestión Humana:
// mientras esté vacío responde 503 y el formulario muestra su mensaje de error.
const DESTINATARIO = '';
const REMITENTE = 'no-responder@creativecolors.com.co';
const MAX_BYTES = 5 * 1024 * 1024;

date_default_timezone_set('America/Bogota');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
function salir($codigo, $ok, $msg = '') { http_response_code($codigo); echo json_encode(['ok' => $ok, 'mensaje' => $msg]); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir(405, false, 'Método no permitido');
$origen = $_SERVER['HTTP_ORIGIN'] ?? '';
$host = $_SERVER['HTTP_HOST'] ?? '';
if ($origen !== '' && parse_url($origen, PHP_URL_HOST) !== $host) salir(403, false, 'Origen no permitido');
if (trim($_POST['sitio_web'] ?? '') !== '') salir(200, true);
if (DESTINATARIO === '') salir(503, false, 'Formulario sin destinatario configurado');

$limpio = function ($v) { return trim(str_replace(["\r", "\n", "\0"], ' ', mb_substr((string) $v, 0, 200))); };
$nombre = $limpio($_POST['nombre'] ?? '');
$celular = $limpio($_POST['celular'] ?? '');
$profesion = $limpio($_POST['profesion'] ?? '');
if ($nombre === '' || $celular === '' || $profesion === '') salir(422, false, 'Faltan el nombre, el celular o la profesión');
if (empty($_POST['acepto'])) salir(422, false, 'Falta la autorización de tratamiento de datos');

// La hoja de vida: PDF o Word, máximo 5 MB, comprobando la extensión y el contenido real.
$hv = $_FILES['hoja_vida'] ?? null;
if (!$hv || $hv['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($hv['tmp_name'])) salir(422, false, 'Falta la hoja de vida');
if ($hv['size'] > MAX_BYTES) salir(413, false, 'La hoja de vida supera los 5 MB');
$permitidos = [
  'pdf' => ['application/pdf'],
  'doc' => ['application/msword', 'application/vnd.ms-office', 'application/octet-stream'],
  'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
];
$ext = strtolower(pathinfo($hv['name'], PATHINFO_EXTENSION));
$mime = function_exists('finfo_open') ? finfo_file(finfo_open(FILEINFO_MIME_TYPE), $hv['tmp_name']) : 'application/octet-stream';
if (!isset($permitidos[$ext]) || !in_array($mime, $permitidos[$ext], true)) salir(415, false, 'La hoja de vida debe ser PDF o Word');
$archivo = 'hoja-de-vida-' . preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $nombre) ?: 'candidato')) . '.' . $ext;

$lineas = ["Nombre: $nombre", "Celular: $celular", "Profesión u oficio: $profesion", 'Autorizó el tratamiento de datos: sí',
  'Enviado: ' . date('Y-m-d H:i') . ' desde ' . ($_SERVER['HTTP_REFERER'] ?? $host), '', 'La hoja de vida va adjunta.'];

$limite = 'cc-' . bin2hex(random_bytes(12));
$cuerpo = "--$limite\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . implode("\r\n", $lineas) . "\r\n"
  . "--$limite\r\nContent-Type: " . ($ext === 'pdf' ? 'application/pdf' : ($ext === 'doc' ? 'application/msword' : $permitidos['docx'][0]))
  . "; name=\"$archivo\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$archivo\"\r\n\r\n"
  . chunk_split(base64_encode(file_get_contents($hv['tmp_name']))) . "--$limite--";

$asunto = '=?UTF-8?B?' . base64_encode('Hoja de vida desde el sitio: ' . $nombre) . '?=';
$cabeceras = "From: Creative Colors <" . REMITENTE . ">\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$limite\"";
if (!mail(DESTINATARIO, $asunto, $cuerpo, $cabeceras, '-f' . REMITENTE)) salir(500, false, 'No se pudo enviar');
salir(200, true);
