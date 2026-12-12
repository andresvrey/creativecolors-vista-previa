<?php
// Recibe «Trabaja con nosotros» (src/components/paginas/Trabaja.astro) y lo manda por correo,
// con la hoja de vida adjunta, usando mail() del hosting (InMotion). Mismas defensas que enviar.php.
// Destinatarios que confirmó Magda por correo el 11-dic: selección y Johanna Casas.
// Campos de ese mismo correo; la edad queda fuera mientras la revisan. Solo PDF.
const DESTINATARIO = 'seleccion.creative@schwancosmetics.com, Johanna.Casas@schwancosmetics.com';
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
$correo = $limpio($_POST['correo'] ?? '');
$celular = $limpio($_POST['celular'] ?? '');
$ciudad = $limpio($_POST['ciudad'] ?? '');
$barrio = $limpio($_POST['barrio'] ?? '');
$profesion = $limpio($_POST['profesion'] ?? '');
$experiencia = trim(str_replace("\0", '', mb_substr((string) ($_POST['experiencia'] ?? ''), 0, 2000)));
if ($nombre === '' || $correo === '' || $celular === '' || $ciudad === '' || $barrio === '' || $profesion === '' || $experiencia === '')
  salir(422, false, 'Faltan datos del formulario');
if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) salir(422, false, 'El correo no es válido');
if (empty($_POST['acepto'])) salir(422, false, 'Falta la autorización de tratamiento de datos');

// La hoja de vida: PDF, máximo 5 MB, comprobando la extensión y el contenido real.
$hv = $_FILES['hoja_vida'] ?? null;
if (!$hv || $hv['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($hv['tmp_name'])) salir(422, false, 'Falta la hoja de vida');
if ($hv['size'] > MAX_BYTES) salir(413, false, 'La hoja de vida supera los 5 MB');
$ext = strtolower(pathinfo($hv['name'], PATHINFO_EXTENSION));
$cabeza = (string) file_get_contents($hv['tmp_name'], false, null, 0, 5);
$mime = function_exists('finfo_open') ? finfo_file(finfo_open(FILEINFO_MIME_TYPE), $hv['tmp_name']) : ($cabeza === '%PDF-' ? 'application/pdf' : '');
if ($ext !== 'pdf' || $mime !== 'application/pdf') salir(415, false, 'La hoja de vida debe estar en PDF');
$archivo = 'hoja-de-vida-' . preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $nombre) ?: 'candidato')) . '.pdf';

$lineas = ["Nombres completos: $nombre", "Correo electrónico: $correo", "Celular: $celular", "Ciudad / Municipio de residencia: $ciudad",
  "Barrio o localidad: $barrio", "Profesión: $profesion", '', 'Experiencia laboral, funciones y fortalezas:', $experiencia, '',
  'Autorizó el tratamiento de datos: sí', 'Enviado: ' . date('Y-m-d H:i') . ' desde ' . ($_SERVER['HTTP_REFERER'] ?? $host), '', 'La hoja de vida va adjunta.'];

$limite = 'cc-' . bin2hex(random_bytes(12));
$cuerpo = "--$limite\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . implode("\r\n", $lineas) . "\r\n"
  . "--$limite\r\nContent-Type: application/pdf; name=\"$archivo\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$archivo\"\r\n\r\n"
  . chunk_split(base64_encode(file_get_contents($hv['tmp_name']))) . "--$limite--";

$asunto = '=?UTF-8?B?' . base64_encode('Hoja de vida desde el sitio: ' . $nombre) . '?=';
$cabeceras = "From: Creative Colors <" . REMITENTE . ">\r\nReply-To: $correo\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$limite\"";
if (!mail(DESTINATARIO, $asunto, $cuerpo, $cabeceras, '-f' . REMITENTE)) salir(500, false, 'No se pudo enviar');
salir(200, true);
