<?php
// Jensiechat, basisversie. Copyright (c) 2026 Jens Kemna, Praktijkwerkbank (praktijkwerkbank.nl). MIT-licentie, zie LICENSE.
// Geen product van ManyChat of Meta. Gebruikt de officiële Instagram API van Meta, voor je eigen account.
//
// Dit is de motor. Wat het doet: iemand reageert onder een post of reel met een trefwoord. Dan stuurt Jensiechat
// een privébericht (Private Reply van Meta: een per reactie, tot 7 dagen na de reactie), plaatst een wisselend publiek
// antwoord onder de reactie en zet een regel in het dashboard. Links in het bericht lopen via een korte link (map r/),
// zodat het dashboard ziet of iemand klikte, zonder IP-adres en zonder cookies.
//
// Twee wegen naar binnen, met een afhandeling: de eigen controle (cron.php, elke minuut gestart, kijkt elke 15 tot 60
// seconden) en de webhook van Meta (webhook.php). Zonder App Review stuurt Meta meldingen over reacties alleen voor
// accounts met een rol op de app; de eigen controle is daarom de hoofdweg en de webhook een extra.
// Een reactie wordt maar een keer afgehandeld: de tabel 'gezien' heeft het reactie-ID als sleutel.
//
// Instellingen: config.php (sjabloon: config.voorbeeld.php). Opslag: SQLite, standaard buiten de webmap.
// Waar die bestanden staan: plek.php.
// Bewaard: gebruikersnaam en -ID, reactie, post, tijd, verstuurd, geklikt. Na 90 dagen worden naam, ID en tekst gewist; de cijfers blijven.
if (!defined('JC_APP')) { http_response_code(404); exit; }
// Een waarschuwing van PHP noemt het pad op de server; die hoort niet op het scherm. Sommige hosts zetten functies zoals ini_set, set_time_limit,
// link en chmod uit, en een uitgezette functie aanroepen stopt PHP meteen (ook met een @ ervoor). Daarom overal eerst function_exists.
if (function_exists('ini_set')) @ini_set('display_errors', '0'); elseif (function_exists('error_reporting')) error_reporting(0);
if (!is_file(__DIR__ . '/plek.php')) { // een half geuploade map: zeggen wat er ontbreekt in plaats van een witte pagina
  if (PHP_SAPI !== 'cli') { http_response_code(500); header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); }
  echo "Jensiechat is niet compleet: het bestand plek.php ontbreekt. Upload alle bestanden opnieuw. / Jensiechat is not complete: the file plek.php is missing. Upload all files again. / Jensiechat no está completo: falta el archivo plek.php. Vuelve a subir todos los archivos.\n";
  exit(1);
}
require __DIR__ . '/plek.php';
// Dezelfde kopregels als in .htaccess, voor servers die dat bestand niet lezen.
if (PHP_SAPI !== 'cli' && !headers_sent()) {
  header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY'); header('Referrer-Policy: same-origin');
  header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https://*.cdninstagram.com https://*.fbcdn.net; style-src 'self'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
}

const JC_VERSIE = '1.2.3';
const JC_BEWAAR_DAGEN = 90;          // daarna naam, ID en tekst wissen
const JC_ZELFDE_PERSOON_UREN = 24;   // dezelfde persoon krijgt hetzelfde bericht hooguit een keer per etmaal
const JC_PRIVATE_REPLY_DAGEN = 7;    // Meta: een privébericht op een reactie kan tot 7 dagen na de reactie
const JC_ANTWOORD_UREN = 6;          // zo lang probeert Jensiechat een uitgesteld publiek antwoord zelf; daarna kiest de gebruiker
const JC_PAUZE_LIMIET = 600;         // seconden wachten na een limietfout van Meta bij het lezen
const JC_PAUZE_TUSSEN = 1500000;     // microseconden tussen twee berichten uit de wachtrij
const JC_BUDGET_UUR = 600;           // noodrem op het eigen lezen; de echte rem is het verbruik dat Meta zelf meldt (jc_gebruik)
const JC_MAX_BYTES = 1000;           // Meta: een bericht zonder knoppen is maximaal 1000 bytes
const JC_MAX_KNOPTEKST = 640;        // Meta: de tekst boven de knoppen is maximaal 640 tekens
const JC_MAX_KNOP = 20;              // Meta: de tekst op een knop is maximaal 20 tekens
const JC_POSTS = 50;                 // zoveel van de nieuwste posts volgt de eigen controle; oudere alleen met een eigen automation
const JC_POSTS_KEUS = 200;            // zoveel bewaarde posts zijn in het dashboard hooguit te kiezen (de 50 nieuwste zitten daar altijd bij)
const JC_PAGINAS = 20;               // zoveel pagina's van 50 reacties per ronde en per post; de rest volgt in de volgende ronde
const JC_MAX_INVOER = 1048576;       // een verzoek van buiten is hooguit 1 MB

// ── Instellingen ─────────────────────────────────────────────────────────────
/** Tekst uit invoer van buiten. Een lijst of iets anders waar tekst hoort, telt als leeg. */
function jc_tekst($v) { return is_string($v) || is_int($v) || is_float($v) ? (string)$v : ''; }
/** Het lichaam van een verzoek, met een harde grens. null = te groot. */
function jc_invoer() {
  if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > JC_MAX_INVOER) return null;
  $x = (string)file_get_contents('php://input', false, null, 0, JC_MAX_INVOER + 1);
  return strlen($x) > JC_MAX_INVOER ? null : $x;
}
$JC_C = []; $JC_CONFIG_FOUT = ''; $JC_CONFIG_VARS = []; $JC_CONFIG_PAD = jc_plek_config();
if ($JC_CONFIG_PAD === '') {
  $JC_CONFIG_FOUT = '@cfg.geen';
} else {
  try { $x = (static function ($p) { return include $p; })($JC_CONFIG_PAD); }
  catch (Throwable $e) {
    // De foutmelding van PHP kan een stuk uit het bestand aanhalen (bijvoorbeeld een token zonder aanhalingstekens). Die pagina is
    // openbaar, dus alles tussen aanhalingstekens gaat eruit, behalve leestekens en de namen van de instellingen zelf.
    $namen = ['adres', 'dashboard_wachtwoord', 'meta_app_id', 'meta_app_geheim', 'meta_token', 'instagram_id', 'webhook_controlewoord', 'taal', 'naam', 'kleur', 'logo', 'website', 'tijdzone', 'datamap', 'mooie_links', 'korte_link_adres', 'graph_adres'];
    $veilig = preg_replace_callback('/"([^"]*)"/', fn($m) => (strlen($m[1]) <= 2 || in_array($m[1], $namen, true)) ? $m[0] : '"..."', $e->getMessage());
    $x = null; $JC_CONFIG_FOUT = '@cfg.tikfout'; $JC_CONFIG_VARS = ['bestand' => basename($JC_CONFIG_PAD), 'regel' => $e->getLine(), 'fout' => mb_substr((string)$veilig, 0, 160)];
  }
  if ($JC_CONFIG_FOUT === '' && !is_array($x)) { $JC_CONFIG_FOUT = '@cfg.geen_lijst'; $JC_CONFIG_VARS = ['bestand' => basename($JC_CONFIG_PAD)]; }
  elseif ($JC_CONFIG_FOUT === '') $JC_C = $x;
}
function jc_cfg($k, $def = '') { global $JC_C; $v = $JC_C[$k] ?? $def; return is_string($v) ? trim($v) : $v; }
/**
 * Het instellingenbestand schrijven (sinds 1.2, voor het invulscherm en de Meta-sleutels in het dashboard).
 * Met var_export, dus aanhalingstekens, backslashes en ?> in een waarde kunnen de PHP-code niet breken.
 * Eerst naar een tijdelijk bestand (alleen voor de eigenaar leesbaar), dan in een keer op zijn plek, zodat er nooit een half bestand staat.
 * $alleenNieuw: alleen aanmaken als er nog geen bestand is (het invulscherm); twee gelijktijdige verzoeken kunnen dan niet allebei winnen.
 * Geeft '' of een foutsleutel.
 */
function jc_config_schrijf(array $c, $pad, $alleenNieuw = false) {
  foreach ($c as $k => $v) if (is_string($v)) {
    // Per byte opschonen (zonder /u): werkt ook bij een waarde die geen geldige UTF-8 is, en raakt geen letters met accenten.
    $schoon = preg_replace('/[\x00-\x1F\x7F]/', '', $v);
    if ($schoon === null) return 'in.niet_schrijfbaar';
    $c[$k] = trim($schoon);
  }
  $inhoud = "<?php\n// Jensiechat " . JC_VERSIE . ", instellingen. Gemaakt of bijgewerkt op " . date('Y-m-d H:i') . " via het invulscherm of het dashboard.\n"
    . "// Uitleg per instelling: config.voorbeeld.php. Je mag dit bestand ook zelf bewerken in de bestandsbeheerder.\n"
    . "return " . var_export($c, true) . ";\n";
  $map = dirname($pad);
  if (!is_dir($map) || !is_writable($map) || (is_file($pad) && !is_writable($pad))) return 'in.niet_schrijfbaar';
  $slot = @fopen($map . '/.jc-config.lock', 'c'); if ($slot) flock($slot, LOCK_EX);
  $tmp = $map . '/.jc-config-' . bin2hex(random_bytes(8)) . '.tmp';
  // In het tijdelijke bestand staan wachtwoord en sleutels: het gaat altijd weg, ook na een fout of als PHP halverwege stopt.
  if (function_exists('register_shutdown_function')) register_shutdown_function(static function () use ($tmp) { if (is_file($tmp)) @unlink($tmp); });
  try {
    jc_config_tmp_opruimen($map);
    if ($alleenNieuw && is_file($pad)) return 'in.al_bestand';
    $oud = function_exists('umask') ? umask(0027) : null;
    $ok = @file_put_contents($tmp, $inhoud, LOCK_EX);
    if ($oud !== null) umask($oud);
    if ($ok === false) return 'in.niet_schrijfbaar';
    if (function_exists('chmod')) @chmod($tmp, 0640);
    $test = (static function ($p) { try { return include $p; } catch (Throwable $e) { return null; } })($tmp);
    if (!is_array($test) || $test != $c) return 'in.niet_schrijfbaar';
    // link() mislukt als het bestand intussen al bestaat; kan de host geen link maken, dan nog een laatste controle en rename.
    if (!$alleenNieuw || !function_exists('link') || !@link($tmp, $pad)) {
      if ($alleenNieuw && is_file($pad)) return 'in.al_bestand';
      if (!@rename($tmp, $pad)) return 'in.niet_schrijfbaar';
    }
    if (function_exists('opcache_invalidate')) @opcache_invalidate($pad, true);
    return '';
  } finally {
    if (is_file($tmp)) @unlink($tmp);
    if ($slot) { flock($slot, LOCK_UN); fclose($slot); }
  }
}
/** Tijdelijke instellingenbestanden die een oudere versie na een fout liet staan. Alleen van meer dan een uur oud, met precies deze naam. */
function jc_config_tmp_opruimen($map) {
  if (function_exists('scandir')) foreach ((@scandir($map) ?: []) as $f) {
    if (preg_match('/\A\.jc-config-[a-f0-9]{16}\.tmp\z/', $f) && (int)@filemtime($map . '/' . $f) < time() - 3600) @unlink($map . '/' . $f);
  }
}
/** Bevat het instellingenbestand alleen vaste waarden (tekst, getallen, true/false)? Dan mag het dashboard het herschrijven. */
function jc_config_alleen_waarden($pad) {
  if (!function_exists('token_get_all')) return false; // niet te zien, dus niet herschrijven
  $mag = [T_OPEN_TAG, T_RETURN, T_ARRAY, T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER, T_DOUBLE_ARROW, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_CLOSE_TAG];
  foreach (token_get_all((string)@file_get_contents($pad)) as $t) {
    if (is_string($t)) { if (strpos('[](),;-', $t) === false) return false; continue; }
    if (in_array($t[0], $mag, true)) continue;
    if ($t[0] === T_STRING && in_array(strtolower($t[1]), ['true', 'false', 'null'], true)) continue;
    return false;
  }
  return true;
}
/** Waar het invulscherm het instellingenbestand neerzet: liefst een map boven de webmap, anders in deze map. */
function jc_config_doel() { return jc_plek_nieuw('jensiechat-config', '.php') ?: __DIR__ . '/config.php'; }
/** De taal van het dashboard en de standaardteksten: 'nl' (standaard), 'en' of 'es' (sinds 1.1), uit config.php. */
function jc_taal() { $t = strtolower((string)jc_cfg('taal', 'nl')); return in_array($t, ['nl', 'en', 'es'], true) ? $t : 'nl'; }
/** Een tekst uit taal/<taal>.json. {naam} wordt vervangen door $v['naam']. Ontbreekt de tekst, dan de Nederlandse. */
function jc_t($k, $v = [], $taal = null) {
  static $L = [];
  $taal = $taal ?: jc_taal();
  // Ontbreekt een tekst: Spaans valt eerst terug op Engels (beter leesbaar voor een Spaanstalige), daarna op Nederlands.
  $volg = $taal === 'es' ? ['es', 'en', 'nl'] : [$taal, 'nl'];
  foreach ($volg as $t) if (!isset($L[$t])) $L[$t] = json_decode((string)@file_get_contents(__DIR__ . '/taal/' . $t . '.json'), true) ?: [];
  $s = $k; foreach ($volg as $t) if (isset($L[$t][$k])) { $s = $L[$t][$k]; break; }
  foreach ($v as $a => $b) $s = str_replace('{' . $a . '}', (string)$b, $s);
  return $s;
}
/** Voor meldingen als de taal nog niet bekend is (geen of een kapotte config.php): alle drie de talen. */
function jc_t2($k, $v = []) { return jc_t($k, $v, 'nl') . ' / ' . jc_t($k, $v, 'en') . ' / ' . jc_t($k, $v, 'es'); }

$JC_ADRES      = rtrim((string)jc_cfg('adres'), '/');
$JC_APP_ID     = (string)jc_cfg('meta_app_id');
$JC_APP_SECRET = (string)jc_cfg('meta_app_geheim');
$JC_TOKEN      = (string)jc_cfg('meta_token');
$JC_IG_ID      = (string)jc_cfg('instagram_id');
$JC_VERIFY     = (string)jc_cfg('webhook_controlewoord');
$JC_DASH_KEY   = (string)jc_cfg('dashboard_wachtwoord');

if ($JC_CONFIG_FOUT === '') {
  $lokaal = (bool)preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?(/|$)#', $JC_ADRES);
  if ($JC_ADRES === '') $JC_CONFIG_FOUT = jc_t('cfg.adres_leeg', ['bestand' => basename($JC_CONFIG_PAD)]);
  elseif (!$lokaal && !preg_match('#^https://[^/\s]+#', $JC_ADRES)) $JC_CONFIG_FOUT = jc_t('cfg.adres_https', ['bestand' => basename($JC_CONFIG_PAD)]);
} else {
  // Zonder leesbare config.php is de taal onbekend: de melding in beide talen.
  $JC_CONFIG_FOUT = jc_t2(substr($JC_CONFIG_FOUT, 1), $JC_CONFIG_VARS);
}
/**
 * Klopt het dashboardwachtwoord in de kop X-Sleutel? Geeft 'ok', 'fout' of 'te_vaak'.
 * Tegen raden: na 20 foute pogingen in een kwartier wordt van dat adres een kwartier niets meer aangenomen. Geldt voor api.php en voor cron.php via het web.
 */
function jc_sleutel_check() {
  global $JC_DASH_KEY;
  // De rem telt per bezoeker (gehasht IP-adres, geen IP in de database), zodat een ander de eigenaar niet kan buitensluiten.
  // Bij IPv6 telt het netwerk (de eerste helft), want een bezoeker heeft daar vrijwel onbeperkt veel adressen.
  $ip = jc_tekst($_SERVER['REMOTE_ADDR'] ?? ''); $bin = @inet_pton($ip); if ($bin !== false && strlen($bin) === 16) $ip = bin2hex(substr($bin, 0, 8));
  $wie = substr(hash('sha256', $ip . '|' . $JC_DASH_KEY), 0, 16);
  $goed = $JC_DASH_KEY !== '' && hash_equals($JC_DASH_KEY, jc_tekst($_SERVER['HTTP_X_SLEUTEL'] ?? ''));
  // Tellen en bijschrijven in een transactie: pogingen die tegelijk binnenkomen tellen allemaal, en geen enkel adres valt uit de lijst.
  $db = jc_db(); $grens = time() - 900;
  $db->exec('BEGIN IMMEDIATE');
  try {
    $s = $db->prepare('SELECT COUNT(*) FROM pogingen WHERE wie=? AND ts>?'); $s->execute([$wie, $grens]);
    $uit = (int)$s->fetchColumn() >= 20 ? 'te_vaak' : ($goed ? 'ok' : 'fout');
    if ($uit === 'fout') {
      $db->prepare('DELETE FROM pogingen WHERE ts<=?')->execute([$grens]);
      $db->prepare('INSERT INTO pogingen (wie, ts) VALUES (?, ?)')->execute([$wie, time()]);
    }
    $db->exec('COMMIT');
  } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} throw $e; }
  if ($uit !== 'ok') usleep(400000);
  return $uit;
}
/** Is het dashboard te openen? Leeg = ja, anders de reden. */
function jc_dashboard_fout() {
  global $JC_DASH_KEY, $JC_CONFIG_PAD; $b = ['bestand' => basename($JC_CONFIG_PAD)];
  if ($JC_DASH_KEY === '') return jc_t('cfg.wachtwoord_leeg', $b);
  if (strlen($JC_DASH_KEY) < 12) return jc_t('cfg.wachtwoord_kort', $b);
  return '';
}

define('JC_GRAPH', rtrim((string)(jc_plek_env('JC_GRAPH_BASE') ?: (jc_cfg('graph_adres') ?: 'https://graph.facebook.com/v27.0')), '/'));
$jcTz = (string)jc_cfg('tijdzone', 'Europe/Amsterdam');
define('JC_TZ', in_array($jcTz, timezone_identifiers_list(), true) ? $jcTz : 'Europe/Amsterdam');
date_default_timezone_set(JC_TZ);

/** Het begin van de korte links, bijvoorbeeld https://jouwpraktijk.nl/chat/r */
function jc_korte_link_basis() { global $JC_ADRES; return rtrim((string)(jc_cfg('korte_link_adres') ?: $JC_ADRES . '/r'), '/'); }
/** De homepage van de site (voor een korte link die niet bestaat). */
function jc_homepage() {
  global $JC_ADRES; $h = (string)jc_cfg('website');
  if ($h !== '' && preg_match('#^https?://#', $h)) return $h;
  return preg_match('#^(https?://[^/]+)#', $JC_ADRES, $m) ? $m[1] . '/' : '/';
}
function jc_merk() {
  $naam = mb_substr((string)(jc_cfg('naam') ?: 'Jensiechat'), 0, 40);
  $logo = (string)jc_cfg('logo');
  if ($logo !== '' && (!preg_match('#^[A-Za-z0-9._\-/]+\.(png|jpe?g|svg|webp)$#i', $logo) || strpos($logo, '..') !== false || $logo[0] === '/')) $logo = '';
  if ($logo !== '' && !is_file(__DIR__ . '/' . $logo)) $logo = '';
  return ['naam' => $naam, 'logo' => $logo, 'kleur' => jc_kleur()];
}
function jc_kleur() { $k = (string)jc_cfg('kleur'); return preg_match('/^#[0-9a-fA-F]{6}$/', $k) ? strtolower($k) : '#2e6be6'; }

/** Stopt met een duidelijke melding in plaats van een witte pagina. De vorm hangt af van wie het vroeg. */
function jc_stop($melding, $code = 503) {
  $soort = defined('JC_APP') ? JC_APP : '';
  $tt = fn($k) => empty($GLOBALS['JC_C']) ? jc_t2($k) : jc_t($k); // zonder leesbare config.php: beide talen
  if (PHP_SAPI === 'cli') { fwrite(STDERR, "Jensiechat: $melding\n"); exit(1); }
  if (!headers_sent()) http_response_code($code);
  if ($soort === 'api' || $soort === 'cron') { if (!headers_sent()) header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'fout' => $melding, 'instellen' => true], JSON_UNESCAPED_UNICODE); exit; }
  if ($soort === 'html') {
    if (!headers_sent()) header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="' . jc_taal() . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Jensiechat</title>'
      . '<link rel="stylesheet" href="jensiechat.css?v=' . JC_VERSIE . '"><link rel="stylesheet" href="thema.php?v=' . JC_VERSIE . '"></head><body><main class="slot"><div class="slot-kaart">'
      . '<h1>' . htmlspecialchars($tt('stop.titel'), ENT_QUOTES, 'UTF-8') . '</h1><p class="fout">' . htmlspecialchars($melding, ENT_QUOTES, 'UTF-8') . '</p><p>' . htmlspecialchars($tt('stop.uitleg'), ENT_QUOTES, 'UTF-8') . '</p></div></main></body></html>';
    exit;
  }
  if (!headers_sent()) header('Content-Type: text/plain; charset=utf-8');
  echo $soort === 'link' ? $tt('stop.link') : $tt('stop.niet_ingesteld'); exit;
}
// Een onverwachte fout geeft een melding en geen witte pagina. De details gaan naar het logboek, niet naar de bezoeker.
set_exception_handler(function ($e) {
  // Zonder instellingenbestand niet loggen: dat zou een lege database aanmaken, en die houdt het invulscherm dicht.
  if ($GLOBALS['JC_CONFIG_PAD'] !== '') jc_log_veilig('fout', jc_t('log.onverwacht') . ' ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
  jc_stop($e instanceof JcFout ? $e->getMessage() : jc_t('stop.onverwacht'), 500);
});
class JcFout extends RuntimeException {}

// ── Opslag ───────────────────────────────────────────────────────────────────
/**
 * De datamap. Staat er een pad bij 'datamap', dan alleen dat pad: is het niet te gebruiken, dan stopt Jensiechat met een melding, want
 * ergens anders beginnen geeft een lege database op een plek die de gebruiker niet koos.
 * Staat er al een database, dan die map. Anders een nieuwe map buiten de webmap (jensiechat-data), zodat niemand de
 * database via internet kan opvragen. Lukt dat niet, dan de map data/ hier, afgeschermd met .htaccess; Gezondheid waarschuwt dan.
 */
function jc_dir() {
  static $dir = null; if ($dir !== null) return $dir;
  if (($eigen = jc_tekst(jc_cfg('datamap'))) !== '') {
    $pad = rtrim($eigen, '/'); $db = $pad . '/jensiechat.db';
    // Een volledig pad naar een map die er al is. Een pad zonder / vooraan wijst bij de cronjob een andere map aan dan bij het dashboard.
    if (!preg_match('#^(/|[A-Za-z]:[/\\\\])#', $pad) || !@is_dir($pad) || !@is_writable($pad) || (@is_file($db) && !@is_writable($db))) {
      // Deze melding kan een onbekende te zien krijgen (het wachtwoord is dan nog niet gecontroleerd), dus het pad staat alleen in de uitvoer van de cronjob en in het foutlog van de host.
      if (PHP_SAPI !== 'cli') { static $gemeld = false; if (!$gemeld && function_exists('error_log')) error_log('Jensiechat: datamap ' . $eigen); $gemeld = true; }
      throw new JcFout(jc_t('fout.datamap') . (PHP_SAPI === 'cli' ? ' (' . $eigen . ')' : ''));
    }
    jc_plek_slot($pad); return $dir = $pad;
  } elseif (($al = jc_plek_data()) !== '') $k = [$al];
  elseif (PHP_SAPI === 'cli') throw new JcFout(jc_t('fout.eerst_dashboard')); // een cronjob ziet niet wat openbaar is en kiest dus geen plek
  else $k = array_filter([jc_plek_nieuw('jensiechat-data', ''), __DIR__ . '/data']);
  $dir = '';
  foreach ($k as $pad) {
    if (!is_dir($pad)) @mkdir($pad, 0700, true);
    if (is_dir($pad) && is_writable($pad)) { $dir = $pad; jc_plek_slot($pad); break; }
  }
  return $dir;
}
/** Staat de database binnen de webmap? Dan is hij misschien via internet op te vragen. */
function jc_data_in_webroot() { return jc_dir() !== '' && jc_plek_in_web(jc_dir()); }
/**
 * De cronjob, de webhook en het dashboard schrijven soms op hetzelfde moment. SQLite meldt dan af en toe meteen
 * "database is locked", ook met een wachttijd ingesteld. Daarom probeert elke opdracht het bij die melding opnieuw.
 */
class JcStmt extends PDOStatement {
  protected function __construct() {}
  // After one row or one value, close the statement right away (1.0.2). A statement left open holds a read snapshot; if another
  // process (the second cron job, the webhook) writes meanwhile, every write from this process fails at once with "database is locked",
  // and retrying does not help while the statement stays open. Rows are always read with foreach or fetchAll in this code, never with
  // repeated fetch(), so those keep working.
  public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
    $r = parent::fetch($mode, $cursorOrientation, $cursorOffset); $this->closeCursor(); return $r;
  }
  public function fetchColumn(int $column = 0): mixed { $r = parent::fetchColumn($column); $this->closeCursor(); return $r; }
  public function execute(?array $params = null): bool {
    // Voor een nieuwe poging eerst het statement terugzetten (closeCursor), anders geeft SQLite 'bad parameter or other API misuse'.
    for ($i = 0; ; $i++) {
      try { return parent::execute($params); }
      catch (PDOException $e) {
        if ($i >= 12 || stripos($e->getMessage(), 'locked') === false) throw $e;
        try { $this->closeCursor(); } catch (Throwable $e2) {}
        usleep(120000 * ($i + 1));
      }
    }
  }
}
class JcPdo extends PDO {
  public function exec(string $sql): int|false {
    for ($i = 0; ; $i++) { try { return parent::exec($sql); } catch (PDOException $e) { if ($i >= 12 || stripos($e->getMessage(), 'locked') === false) throw $e; usleep(120000 * ($i + 1)); } }
  }
  public function query(string $sql, ?int $mode = null, mixed ...$args): PDOStatement|false {
    for ($i = 0; ; $i++) { try { return $mode === null ? parent::query($sql) : parent::query($sql, $mode, ...$args); } catch (PDOException $e) { if ($i >= 12 || stripos($e->getMessage(), 'locked') === false) throw $e; usleep(120000 * ($i + 1)); } }
  }
}
function jc_db() {
  static $db = null; if ($db) return $db;
  if (!extension_loaded('pdo_sqlite')) throw new JcFout(jc_t('fout.sqlite'));
  if (jc_dir() === '') throw new JcFout(jc_t('fout.opslag'));
  $db = new JcPdo('sqlite:' . jc_dir() . '/jensiechat.db', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 10]);
  $db->setAttribute(PDO::ATTR_STATEMENT_CLASS, [JcStmt::class]);
  $db->exec('PRAGMA busy_timeout=10000'); $db->exec('PRAGMA journal_mode=WAL'); $db->exec('PRAGMA synchronous=NORMAL'); $db->exec('PRAGMA foreign_keys=ON');
  $db->exec('PRAGMA secure_delete=ON'); // gewiste gegevens worden in het bestand overschreven, niet alleen vrijgegeven
  $db->exec('CREATE TABLE IF NOT EXISTS instellingen (k TEXT PRIMARY KEY, v TEXT);
    CREATE TABLE IF NOT EXISTS automations (id INTEGER PRIMARY KEY, naam TEXT NOT NULL, trefwoorden TEXT NOT NULL, media_id TEXT NOT NULL DEFAULT "",
      dm_tekst TEXT NOT NULL, link TEXT NOT NULL DEFAULT "", link2 TEXT NOT NULL DEFAULT "", slug TEXT NOT NULL UNIQUE, antwoorden TEXT NOT NULL DEFAULT "[]",
      aan INTEGER NOT NULL DEFAULT 0, test INTEGER NOT NULL DEFAULT 0, testers TEXT NOT NULL DEFAULT "[]", aan_sinds INTEGER NOT NULL DEFAULT 0,
      stijl TEXT NOT NULL DEFAULT "tekst", knop TEXT NOT NULL DEFAULT "", knop2 TEXT NOT NULL DEFAULT "", verwijderd INTEGER NOT NULL DEFAULT 0,
      gemaakt INTEGER NOT NULL, gewijzigd INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS gezien (comment_id TEXT PRIMARY KEY, ts INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS reacties (id INTEGER PRIMARY KEY, comment_id TEXT NOT NULL UNIQUE, automation_id INTEGER, media_id TEXT NOT NULL DEFAULT "",
      ig_user_id TEXT NOT NULL DEFAULT "", username TEXT NOT NULL DEFAULT "", tekst TEXT NOT NULL DEFAULT "", ts INTEGER NOT NULL, ontvangen INTEGER NOT NULL,
      bron TEXT NOT NULL, code TEXT NOT NULL UNIQUE, test INTEGER NOT NULL DEFAULT 0,
      dm_status TEXT NOT NULL, dm_fout TEXT NOT NULL DEFAULT "", dm_ts INTEGER, bezig_sinds INTEGER, pogingen INTEGER NOT NULL DEFAULT 0, vorm TEXT NOT NULL DEFAULT "",
      antwoord_status TEXT NOT NULL DEFAULT "wacht", antwoord_tekst TEXT NOT NULL DEFAULT "", antwoord_fout TEXT NOT NULL DEFAULT "",
      kliks INTEGER NOT NULL DEFAULT 0, klik_ts INTEGER, gewist INTEGER NOT NULL DEFAULT 0, volgende INTEGER NOT NULL DEFAULT 0);
    CREATE INDEX IF NOT EXISTS reacties_ts ON reacties(ts);
    CREATE INDEX IF NOT EXISTS reacties_status ON reacties(dm_status);
    CREATE TABLE IF NOT EXISTS klikken (id INTEGER PRIMARY KEY, automation_id INTEGER, reactie_id INTEGER, welke INTEGER NOT NULL DEFAULT 1, ts INTEGER NOT NULL,
      aantal INTEGER NOT NULL DEFAULT 1, dag TEXT NOT NULL DEFAULT "");
    CREATE TABLE IF NOT EXISTS media (id TEXT PRIMARY KEY, caption TEXT NOT NULL DEFAULT "", permalink TEXT NOT NULL DEFAULT "", thumb TEXT NOT NULL DEFAULT "",
      soort TEXT NOT NULL DEFAULT "", ts INTEGER NOT NULL DEFAULT 0, comments_count INTEGER NOT NULL DEFAULT -1, bijgewerkt INTEGER NOT NULL DEFAULT 0);
    CREATE TABLE IF NOT EXISTS logboek (id INTEGER PRIMARY KEY, ts INTEGER NOT NULL, soort TEXT NOT NULL, tekst TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS labels (persoon TEXT NOT NULL, label TEXT NOT NULL, ts INTEGER NOT NULL, PRIMARY KEY (persoon, label));
    CREATE TABLE IF NOT EXISTS pogingen (wie TEXT NOT NULL, ts INTEGER NOT NULL);
    CREATE INDEX IF NOT EXISTS pogingen_wie ON pogingen(wie, ts);');
  // Schemaversie. Versie 2 (1.2.3): 'volgende' voor de wachttijd in de wachtrij, 'aantal' en 'dag' om oude klikken samen te voegen.
  if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 2) {
    $db->exec('BEGIN IMMEDIATE');
    try {
      // Nog eens kijken binnen het slot: een cronjob en het dashboard kunnen dit tegelijk willen doen.
      if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 2) {
        foreach ([['reacties', 'volgende', 'INTEGER NOT NULL DEFAULT 0'], ['klikken', 'aantal', 'INTEGER NOT NULL DEFAULT 1'], ['klikken', 'dag', 'TEXT NOT NULL DEFAULT ""']] as [$tabel, $kolom, $soort]) {
          if (!in_array($kolom, array_column($db->query("PRAGMA table_info($tabel)")->fetchAll(), 'name'), true)) $db->exec("ALTER TABLE $tabel ADD COLUMN $kolom $soort");
        }
        $db->exec('CREATE INDEX IF NOT EXISTS klikken_dag ON klikken(dag, ts)'); $db->exec('PRAGMA user_version=2');
      }
      $db->exec('COMMIT');
    } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} $db = null; throw $e; }
  }
  return $db;
}
function jc_get($k, $def = null) { $s = jc_db()->prepare('SELECT v FROM instellingen WHERE k=?'); $s->execute([$k]); $v = $s->fetchColumn(); return $v === false ? $def : $v; }
function jc_set($k, $v) { jc_db()->prepare('INSERT INTO instellingen (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v=excluded.v')->execute([$k, (string)$v]); }
/** Loggen dat zelf nooit een fout mag geven (voor in een catch). */
function jc_log_veilig($soort, $tekst) { try { jc_log($soort, $tekst); } catch (Throwable $e) {} }
/**
 * Een logregel met een naam erin, na een aanroep naar Meta. Is die persoon tijdens de aanroep gewist, dan komt er 'iemand' te staan.
 * Kijken en schrijven gebeurt in een opdracht, zodat wissen er niet tussen kan komen.
 */
function jc_log_persoon($id, $sleutel, $naam, $fout) {
  $regel = fn($wie) => mb_substr(jc_zonder_geheim(jc_t($sleutel, ['wie' => $wie, 'fout' => $fout])), 0, 500); $iemand = jc_t('log.iemand');
  jc_db()->prepare("INSERT INTO logboek (ts, soort, tekst) SELECT ?, 'fout', CASE WHEN gewist=1 THEN ? ELSE ? END FROM reacties WHERE id=?")
    ->execute([time(), $regel($iemand), $regel((string)$naam !== '' ? '@' . $naam : $iemand), (int)$id]);
}
function jc_log($soort, $tekst) {
  jc_db()->prepare('INSERT INTO logboek (ts, soort, tekst) VALUES (?,?,?)')->execute([time(), $soort, mb_substr(jc_zonder_geheim($tekst), 0, 500)]);
}
/** Haalt sleutels uit een tekst van buiten (een fout van Meta, een uitzondering) voordat hij bewaard of getoond wordt. */
function jc_zonder_geheim($t) {
  global $JC_TOKEN, $JC_APP_SECRET, $JC_DASH_KEY, $JC_VERIFY; $t = (string)$t;
  foreach ([$JC_TOKEN, $JC_APP_SECRET, $JC_DASH_KEY, $JC_VERIFY] as $g) if (is_string($g) && strlen($g) >= 8) $t = str_replace([$g, rawurlencode($g)], '***', $t);
  // Ook een ouder of afgekapt token: tokens van Meta beginnen met EA of IG, en verder elke lange reeks zonder spatie.
  return (string)preg_replace(['/\b(?:EA|IG)[A-Za-z0-9_\-]{18,}/', '/[A-Za-z0-9_\-|%]{36,}/'], '***', $t);
}
/** Een waarschuwing in het logboek, hooguit een keer per $elke seconden per soort: een storing mag het logboek niet vol zetten. */
function jc_melding($soort, $tekst, $elke = 900) {
  if ((int)jc_get('melding_' . $soort, 0) > time() - $elke) return false;
  jc_set('melding_' . $soort, time()); jc_log('fout', $tekst); return true;
}

// ── Meta Graph API ───────────────────────────────────────────────────────────
/** Een aanroep. Geeft ['ok'=>bool, 'status'=>int, 'data'=>array, 'code'=>int, 'fout'=>string]. $json = body als JSON (voor /messages). */
function jc_graph($methode, $pad, $params = [], $json = null, $opt = []) {
  global $JC_TOKEN, $JC_APP_SECRET;
  if ($JC_TOKEN === '') return ['ok' => false, 'status' => 0, 'data' => [], 'code' => -1, 'fout' => jc_t('fout.geen_token')];
  if (!function_exists('curl_init') || !function_exists('curl_setopt_array') || !function_exists('curl_exec')) return ['ok' => false, 'status' => 0, 'data' => [], 'code' => -1, 'fout' => jc_t('fout.curl')];
  $auth = ['access_token' => $JC_TOKEN];
  // Geeft de aanroeper zelf een token mee (het app-token voor debug_token), dan hoort daar geen proof van het gewone token bij.
  if ($JC_APP_SECRET !== '' && !isset($params['access_token'])) $auth['appsecret_proof'] = hash_hmac('sha256', $JC_TOKEN, $JC_APP_SECRET);
  $url = JC_GRAPH . '/' . ltrim($pad, '/');
  $ch = curl_init();
  $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $opt['timeout'] ?? 15, CURLOPT_CONNECTTIMEOUT => min(6, $opt['timeout'] ?? 6)];
  if ($methode === 'GET') { $opts[CURLOPT_URL] = $url . '?' . http_build_query($params + $auth); }
  else {
    $opts[CURLOPT_POST] = true;
    if ($json !== null) { $opts[CURLOPT_URL] = $url . '?' . http_build_query($auth); $opts[CURLOPT_POSTFIELDS] = json_encode($json, JSON_UNESCAPED_UNICODE); $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json']; }
    else { $opts[CURLOPT_URL] = $url; $opts[CURLOPT_POSTFIELDS] = http_build_query($params + $auth); }
  }
  // Meta meldt in de antwoordkoppen hoeveel van het budget verbruikt is; de controle remt daarop af.
  $opts[CURLOPT_HEADERFUNCTION] = function ($ch, $regel) {
    if (preg_match('/^x-(app|business-use-case)-usage:\s*(.+)$/i', trim($regel), $m) && preg_match_all('/"(?:call_count|total_time|total_cputime)":\s*(\d+)/', $m[2], $g)) {
      $p = max(array_map('intval', $g[1])); $GLOBALS['JC_GEBRUIK'] = max($GLOBALS['JC_GEBRUIK'] ?? 0, $p);
      // Het laatste percentage per soort kop apart, zodat te zien is welke limiet oploopt: die van de app of die van het account.
      $GLOBALS['JC_GEBRUIK_NU'][strtolower($m[1])] = $p;
    }
    return strlen($regel);
  };
  // HTTP/1.1: via HTTP/2 brak de verbinding met Meta soms af ("stream reset"). Lezen (GET) mag bij zo'n hapering een keer meteen opnieuw.
  $opts[CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_1_1;
  curl_setopt_array($ch, $opts);
  jc_tel_aanroep();
  $body = curl_exec($ch);
  if ($body === false && $methode === 'GET' && ($opt['herhaal'] ?? true)) { usleep(300000); $body = curl_exec($ch); }
  $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch);
  if ($body === false) return ['ok' => false, 'status' => 0, 'data' => [], 'code' => -2, 'fout' => jc_t('fout.verbinding', ['fout' => jc_zonder_geheim($cerr)])];
  $data = json_decode($body, true); if (!is_array($data)) $data = [];
  if (isset($data['error'])) {
    $e = is_array($data['error']) ? $data['error'] : ['message' => jc_tekst($data['error'])];
    return ['ok' => false, 'status' => $status, 'data' => $data, 'code' => (int)($e['code'] ?? 0), 'sub' => (int)($e['error_subcode'] ?? 0),
      'fout' => jc_uitleg($e) . trim((jc_zonder_geheim(jc_tekst($e['message'] ?? '')) ?: jc_t('fout.onbekend')) . ' (code ' . ($e['code'] ?? '?') . (isset($e['error_subcode']) ? '/' . $e['error_subcode'] : '') . ')')];
  }
  return ['ok' => $status >= 200 && $status < 300, 'status' => $status, 'data' => $data, 'code' => 0, 'fout' => $status >= 300 ? "HTTP $status" : ''];
}
/** Een korte Nederlandse uitleg bij bekende fouten van Meta, voor in het dashboard. */
function jc_uitleg($e) {
  $c = (int)($e['code'] ?? 0); $s = (int)($e['error_subcode'] ?? 0); $m = strtolower((string)($e['message'] ?? ''));
  if ($s === 2534022 || strpos($m, 'outside of allowed window') !== false) return jc_t('meta.venster') . ' ';
  if ($c === 551 || $s === 2534014 || strpos($m, 'not available') !== false) return jc_t('meta.niet_beschikbaar') . ' ';
  if ($c === 190) return jc_t('meta.token') . ' ';
  if ($c === 10 || $c === 200 || $c === 3) return jc_t('meta.recht') . ' ';
  if (in_array($c, [4, 17, 32, 613], true)) return jc_t('meta.limiet') . ' ';
  return '';
}
/** Telt de aanroepen naar Meta per klokuur. Meta begrenst een app zonder beoordeling op ongeveer 200 per uur; daarboven weigert het ook het versturen. */
function jc_tel_aanroep() {
  try { $k = 'aanroepen_' . date('YmdH'); jc_db()->prepare("INSERT INTO instellingen (k, v) VALUES (?, '1') ON CONFLICT(k) DO UPDATE SET v = CAST(v AS INTEGER) + 1")->execute([$k]); } catch (Throwable $e) {}
}
/** Aanroepen in het lopende uur plus het deel van het vorige uur dat nog binnen de laatste 60 minuten valt (geschat). */
function jc_aanroepen_uur() {
  $nu = (int)jc_get('aanroepen_' . date('YmdH'), 0); $vorig = (int)jc_get('aanroepen_' . date('YmdH', time() - 3600), 0);
  return $nu + (int)round($vorig * (1 - ((int)date('i')) / 60));
}
/** Is het leesbudget voor dit uur op? Dan wordt er alleen nog verstuurd en niet meer zelf gekeken. */
function jc_budget_op($marge = 0) { return jc_aanroepen_uur() >= JC_BUDGET_UUR + $marge || jc_gebruik() >= 75; }
/** Het verbruik dat Meta zelf meldt, in procenten van de limiet (het hoogste van de laatste antwoorden; 0 als Meta niets meldde). */
function jc_gebruik() { $n = $GLOBALS['JC_GEBRUIK_NU'] ?? []; return $n ? max($n) : 0; }
/** Is het druk? Dan gaan de privéberichten voor en volgt het publieke antwoord later. */
function jc_druk() {
  if (jc_gebruik() >= 50) return true;
  return (int)jc_db()->query("SELECT COUNT(*) FROM reacties WHERE dm_status='wacht' AND volgende<=" . time())->fetchColumn() > 10;
}
/** Tijdelijke storing (geen verbinding, Meta even stuk): later vanzelf opnieuw proberen. */
function jc_is_tijdelijk($r) { return $r['code'] === -2 || $r['status'] >= 500 || in_array($r['code'], [1, 2], true); }
function jc_lees_pauze() { jc_set('lees_pauze_tot', time() + JC_PAUZE_LIMIET); }
/** Limietfouten van Meta: dan even pauzeren en het later opnieuw proberen. */
function jc_is_limiet($r) { return in_array($r['code'], [4, 17, 32, 613, 80002, 80006], true) || $r['status'] === 429; }
function jc_pauze_tot() { return (int)jc_get('pauze_tot', 0); }
/** Het token zelf werkt niet (ontbreekt, verlopen, ingetrokken). Dan heeft geen enkel bericht kans; alles wacht. */
function jc_is_tokenfout($r) { return in_array($r['code'], [-1, 102, 190], true); }
/** De app mist een recht. Met een subcode, of buiten het toegestane venster, gaat de weigering over dit ene bericht: dat is definitief. */
function jc_is_rechtenfout($r) { return in_array($r['code'], [3, 10, 200], true) && empty($r['sub']) && stripos((string)($r['data']['error']['message'] ?? ''), 'window') === false; }
/** Even niets versturen (het token werkt niet, of Meta heeft een storing). Lezen gaat door. */
function jc_verzend_pauze() { return (int)jc_get('verzend_pauze_tot', 0); }
/** Het werkt weer: de pauze eraf, en wat door een storing wachtte mag meteen. */
function jc_verzend_hervat() {
  jc_set('verzend_pauze_tot', 0); jc_set('verzend_mis', 0);
  jc_db()->exec("UPDATE reacties SET volgende=0 WHERE volgende>0 AND (dm_status='wacht' OR antwoord_status='wacht')");
}

/** Het Instagram-account-ID: uit config.php, anders eenmalig opgezocht met het token en onthouden. */
function jc_ig_id() {
  global $JC_IG_ID;
  if ($JC_IG_ID !== '') return $JC_IG_ID;
  $v = jc_get('ig_id', ''); if ($v !== '') return $v;
  if ((int)jc_get('ig_id_gezocht', 0) > time() - 300) return '';
  jc_set('ig_id_gezocht', time());
  // Unified login: het token is van een systeemgebruiker; die ziet zijn Instagram-accounts via assigned_instagram_accounts.
  $r = jc_graph('GET', 'me/assigned_instagram_accounts', ['fields' => 'id,username']);
  foreach ($r['data']['data'] ?? [] as $acc) if (!empty($acc['id'])) { jc_set('ig_id', $acc['id']); jc_set('ig_username', $acc['username'] ?? ''); return $acc['id']; }
  $r = jc_graph('GET', 'me/accounts', ['fields' => 'id,name,instagram_business_account{id,username}']);
  foreach ($r['data']['data'] ?? [] as $p) if (!empty($p['instagram_business_account']['id'])) {
    jc_set('ig_id', $p['instagram_business_account']['id']); jc_set('ig_username', $p['instagram_business_account']['username'] ?? ''); jc_set('page_id', $p['id']);
    return $p['instagram_business_account']['id'];
  }
  jc_log('fout', jc_t('log.ig_niet_gevonden', ['fout' => $r['fout'] ?: '-']));
  return '';
}

// ── Automations ──────────────────────────────────────────────────────────────
function jc_automation_rij($r) {
  foreach (['id', 'verwijderd', 'aan', 'test', 'aan_sinds'] as $k) $r[$k] = (int)($r[$k] ?? 0);
  $r['trefwoorden'] = json_decode($r['trefwoorden'], true) ?: []; $r['antwoorden'] = json_decode($r['antwoorden'], true) ?: []; $r['testers'] = json_decode($r['testers'], true) ?: [];
  return $r;
}
function jc_automations() { return array_map('jc_automation_rij', jc_db()->query('SELECT * FROM automations WHERE verwijderd=0 ORDER BY id')->fetchAll()); }
function jc_automation($id) { $s = jc_db()->prepare('SELECT * FROM automations WHERE id=?'); $s->execute([$id]); $r = $s->fetch(); return $r ? jc_automation_rij($r) : null; }
function jc_automation_slug($slug) { $s = jc_db()->prepare('SELECT * FROM automations WHERE slug=?'); $s->execute([$slug]); $r = $s->fetch(); return $r ? jc_automation_rij($r) : null; }

/** Een vrije korte link die op deze lijkt: gids wordt gids-2, gids-2 wordt gids-3. Ook die van verwijderde automations tellen als bezet. */
function jc_vrije_slug($slug) {
  $n = 2; if (preg_match('/^(.+)-(\d{1,2})$/', $slug, $m)) { $slug = $m[1]; $n = (int)$m[2] + 1; }
  for (; ; $n++) { $vrij = rtrim(substr($slug, 0, 39 - strlen((string)$n)), '-') . '-' . $n; if (!jc_automation_slug($vrij)) return $vrij; }
}

/** Tekst gelijkmaken: kleine letters, zonder accenten. */
function jc_norm($t) {
  $t = mb_strtolower((string)$t, 'UTF-8');
  if (class_exists('Normalizer')) { $t = Normalizer::normalize($t, Normalizer::FORM_D); $t = preg_replace('/\p{Mn}+/u', '', $t); }
  else { $t = strtr($t, ['á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c']); }
  return $t;
}
/** Bevat de reactie het trefwoord als los woord? "GIDS", "gids!", "Gids graag" ja; "gidsen" nee. Een trefwoord van meer woorden mag ook. */
function jc_bevat($tekst, $woord) {
  $w = trim(jc_norm($woord)); if ($w === '') return false;
  return (bool)preg_match('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '(?![\p{L}\p{N}])/u', jc_norm($tekst));
}
/** Staat deze gebruiker in de testlijst? */
function jc_is_tester($a, $user) { return in_array(strtolower((string)$user), array_map('strtolower', $a['testers']), true); }
/**
 * Welke automation hoort bij deze reactie? $alleenAan: alleen automations die aan staan (of in testmodus).
 * $user en $ts (van een echte reactie): een automation in testmodus of van na de reactie houdt een andere die wel past niet tegen.
 */
function jc_zoek_automation($tekst, $mediaId, $alleenAan = true, $user = null, $ts = null) {
  // Een automation voor een post gaat voor op een algemene met hetzelfde trefwoord. Bij 'Probeer een reactie' eerst wat echt zou reageren.
  $soort = fn($a) => $alleenAan ? 0 : (!$a['aan'] ? 2 : ($a['test'] ? 1 : 0));
  $alle = jc_automations(); usort($alle, fn($x, $y) => [$soort($x), $x['media_id'] === '', $x['id']] <=> [$soort($y), $y['media_id'] === '', $y['id']]);
  $rest = null;
  foreach ($alle as $a) {
    if ($alleenAan && !$a['aan']) continue;
    // "Probeer een reactie" (niet $alleenAan, geen post gekozen) kijkt naar alle automations, ook die aan een post hangen.
    if ($a['media_id'] !== '' && $a['media_id'] !== (string)$mediaId && ($alleenAan || (string)$mediaId !== '')) continue;
    if ($ts !== null && $ts < $a['aan_sinds'] - 60) continue; // van voor het aanzetten
    foreach ($a['trefwoorden'] as $w) if (jc_bevat($tekst, $w)) {
      if ($user !== null && $a['test'] && !jc_is_tester($a, $user)) { $rest = $rest ?? $a; break; }
      return $a;
    }
  }
  return $rest;
}
/**
 * "De volgende post of reel": een automation met media_id 'volgende' hecht zich aan de eerste post die na het aanzetten is geplaatst.
 * $mediaId = de post waar net een reactie op kwam; kennen we die nog niet, dan halen we eerst de nieuwste posts op.
 */
function jc_bind_volgende($mediaId = '') {
  $db = jc_db();
  $open = $db->query("SELECT id, naam, aan_sinds FROM automations WHERE aan=1 AND verwijderd=0 AND media_id='volgende'")->fetchAll(); if (!$open) return;
  if ($mediaId !== '' && $mediaId !== null) { $s = $db->prepare('SELECT 1 FROM media WHERE id=?'); $s->execute([$mediaId]); if (!$s->fetchColumn()) jc_media_ophalen(6); }
  foreach ($open as $a) {
    $s = $db->prepare('SELECT id FROM media WHERE ts >= ? ORDER BY ts ASC LIMIT 1'); $s->execute([(int)$a['aan_sinds']]); $m = $s->fetchColumn();
    if (!$m) continue;
    // Alleen als de keuze nog dezelfde is: de gebruiker kan intussen een andere post gekozen of opnieuw aangezet hebben.
    $s = $db->prepare("UPDATE automations SET media_id=?, gewijzigd=? WHERE id=? AND media_id='volgende' AND aan=1 AND verwijderd=0 AND aan_sinds=?"); $s->execute([$m, time(), $a['id'], $a['aan_sinds']]);
    if ($s->rowCount() === 1) jc_log('wijziging', jc_t('log.volgende_gebonden', ['naam' => $a['naam'], 'post' => jc_media_kort($m)]));
  }
}
/** De korte link voor een persoon. Zonder mooie links (geen .htaccess op de server) wordt het r/?s=...&c=... */
function jc_redirect_url($a, $code, $welke = 1) {
  if (jc_cfg('mooie_links', true) === false) return jc_korte_link_basis() . '/?s=' . $a['slug'] . '&c=' . $code . ($welke === 2 ? '&w=2' : '');
  return jc_korte_link_basis() . '/' . $a['slug'] . '/' . $code . ($welke === 2 ? '/2' : '');
}
/** De tekst van het privébericht zoals hij verstuurd wordt. */
function jc_dm_tekst($a, $code, $username = '') {
  $t = str_replace(['{link}', '{link2}', '{naam}'], [jc_redirect_url($a, $code, 1), jc_redirect_url($a, $code, 2), $username !== '' ? '@' . $username : ''], $a['dm_tekst']);
  return trim(preg_replace("/[ \t]+\n/", "\n", $t));
}
/** De knoppen van een automation in knopvorm: [['title' => ..., 'url' => ...], ...]. Leeg bij de tekstvorm. Hooguit twee. */
function jc_knoppen($a, $code) {
  if (($a['stijl'] ?? 'tekst') !== 'knop' || $a['link'] === '' || trim($a['knop'] ?? '') === '') return [];
  $k = [['type' => 'web_url', 'title' => trim($a['knop']), 'url' => jc_redirect_url($a, $code, 1)]];
  if ($a['link2'] !== '' && trim($a['knop2'] ?? '') !== '') $k[] = ['type' => 'web_url', 'title' => trim($a['knop2']), 'url' => jc_redirect_url($a, $code, 2)];
  return $k;
}
/** Dezelfde inhoud als gewone tekst, voor als Meta de knoppen niet toestaat: de links staan er dan onder. */
function jc_knop_als_tekst($tekst, $knoppen) {
  foreach ($knoppen as $k) $tekst .= "\n\n" . $k['title'] . ': ' . $k['url'];
  return $tekst;
}
function jc_code() {
  $abc = 'abcdefghjkmnpqrstuvwxyz23456789'; $c = '';
  for ($i = 0; $i < 7; $i++) $c .= $abc[random_int(0, strlen($abc) - 1)];
  return $c;
}

// ── Een reactie afhandelen ───────────────────────────────────────────────────
/**
 * $c = ['id', 'text', 'media_id', 'from_id', 'username', 'ts', 'parent_id']. $bron = webhook of controle.
 * Geeft het nieuwe reactie-ID terug als er iets te versturen is, anders null.
 */
function jc_nieuwe_reactie($c, $bron) {
  $db = jc_db(); $cid = (string)($c['id'] ?? ''); if ($cid === '') return null;
  // Alles wat het netwerk nodig heeft eerst, buiten de transactie.
  $ig = jc_ig_id(); jc_bind_volgende($c['media_id'] ?? ''); jc_gezien_afdruk('');
  // 'Gezien' en de reactie zelf in een transactie: gaat er halverwege iets mis, dan is de reactie niet 'gezien' en komt hij terug.
  $db->beginTransaction();
  try { $uit = jc_nieuwe_reactie_tx($db, $c, $cid, $ig, $bron); $db->commit(); return $uit; }
  catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}
/** De afdruk van een reactie-ID. In 'gezien' staat alleen die afdruk: met het ID zelf is de persoon bij Meta terug te vinden. */
function jc_gezien_afdruk($cid) {
  static $zout = null;
  if ($zout === null) {
    jc_db()->prepare('INSERT OR IGNORE INTO instellingen (k, v) VALUES (?, ?)')->execute(['gezien_zout', bin2hex(random_bytes(16))]);
    $zout = (string)jc_get('gezien_zout', '');
  }
  return 'h:' . hash_hmac('sha256', (string)$cid, $zout);
}
/** Is deze reactie al gezien? Kijkt ook naar het ID zelf, van voor versie 1.2.3. */
function jc_is_gezien($cid) { $s = jc_db()->prepare('SELECT 1 FROM gezien WHERE comment_id IN (?, ?)'); $s->execute([jc_gezien_afdruk($cid), (string)$cid]); return (bool)$s->fetchColumn(); }
/** Zet een reactie op gezien. Geeft false als hij dat al was. */
function jc_gezien_zet($cid) {
  if (jc_is_gezien($cid)) return false;
  $s = jc_db()->prepare('INSERT OR IGNORE INTO gezien (comment_id, ts) VALUES (?, ?)'); $s->execute([jc_gezien_afdruk($cid), time()]); return $s->rowCount() === 1;
}
/** Oude regels met het ID zelf vervangen door de afdruk. Niet weggooien: dan zou de reactie opnieuw binnenkomen en krijgt iemand nog een bericht. */
function jc_gezien_omzetten() {
  $db = jc_db(); $oud = $db->query("SELECT comment_id FROM gezien WHERE comment_id NOT LIKE 'h:%'")->fetchAll(PDO::FETCH_COLUMN); if (!$oud) return;
  $db->exec('BEGIN IMMEDIATE');
  try {
    $zet = $db->prepare('UPDATE OR REPLACE gezien SET comment_id=? WHERE comment_id=?');
    foreach ($oud as $cid) $zet->execute([jc_gezien_afdruk($cid), $cid]);
    $db->exec('COMMIT');
  } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} throw $e; }
}
function jc_nieuwe_reactie_tx($db, $c, $cid, $ig, $bron) {
  // Een keer per reactie: de eerste weg die hem ziet, wint.
  if (!jc_gezien_zet($cid)) return null;
  $eigen = strtolower((string)jc_get('ig_username', ''));
  if (($ig !== '' && (string)($c['from_id'] ?? '') === $ig) || ($eigen !== '' && strtolower((string)($c['username'] ?? '')) === $eigen)) return null; // eigen reacties en eigen antwoorden
  $ts = (int)($c['ts'] ?? time()); $user = (string)($c['username'] ?? ''); $van = (string)($c['from_id'] ?? '');
  // Reacties van voor het aanzetten laten we helemaal liggen (die zijn al met de hand of door een andere dienst beantwoord); ook niet bewaren.
  $a = jc_zoek_automation($c['text'] ?? '', $c['media_id'] ?? '', true, $user, $ts); if (!$a) return null;
  $status = 'wacht'; $fout = '';
  if ($a['test'] && !jc_is_tester($a, $user)) { $status = 'overgeslagen'; $fout = jc_t('reden.testmodus'); }
  elseif ($ts < time() - JC_PRIVATE_REPLY_DAGEN * 86400) { $status = 'overgeslagen'; $fout = jc_t('reden.te_oud'); }
  elseif (!$a['test'] && ($van !== '' || $user !== '') && !jc_is_tester($a, $user)) {
    // Accounts in de testlijst mogen altijd opnieuw testen; alle anderen hooguit één keer per etmaal.
    // Wie twee keer hetzelfde woord typt, krijgt niet twee keer hetzelfde bericht. Stuurt Meta geen nummer mee, dan telt de gebruikersnaam.
    $s = $db->prepare("SELECT 1 FROM reacties WHERE automation_id=? AND dm_status IN ('verstuurd','wacht','bezig') AND ts > ?
      AND ((?<>'' AND ig_user_id=?) OR (?<>'' AND (?='' OR ig_user_id='') AND lower(username)=lower(?))) LIMIT 1");
    $s->execute([$a['id'], time() - JC_ZELFDE_PERSOON_UREN * 3600, $van, $van, $user, $van, $user]);
    if ($s->fetchColumn()) { $status = 'overgeslagen'; $fout = jc_t('reden.al_gehad', ['uur' => JC_ZELFDE_PERSOON_UREN]); }
  }
  for ($i = 0; $i < 5; $i++) {
    try {
      $db->prepare('INSERT INTO reacties (comment_id, automation_id, media_id, ig_user_id, username, tekst, ts, ontvangen, bron, code, test, dm_status, dm_fout, antwoord_status)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$cid, $a['id'], (string)($c['media_id'] ?? ''), (string)($c['from_id'] ?? ''), $user,
        mb_substr((string)($c['text'] ?? ''), 0, 500), $ts, time(), $bron, jc_code(), $a['test'], $status, $fout, $status === 'wacht' ? 'wacht' : 'overgeslagen']);
      $id = (int)$db->lastInsertId(); break;
    } catch (PDOException $e) { if (strpos($e->getMessage(), 'code') === false) throw $e; }
  }
  if (empty($id)) return null;
  jc_log('reactie', jc_t('log.reactie', ['wie' => $user !== '' ? "@$user" : jc_t('log.iemand'), 'naam' => $a['naam'], 'bron' => jc_t('bron.' . $bron)]) . ($status !== 'wacht' ? ': ' . jc_t('log.overgeslagen', ['reden' => $fout]) : ''));
  return $status === 'wacht' ? $id : null;
}

/** Verstuurt het privébericht en het publieke antwoord voor een reactie uit de wachtrij. */
function jc_verstuur($id) {
  $db = jc_db();
  if (max(jc_pauze_tot(), jc_verzend_pauze()) > time()) return 'pauze';
  // Claimen: alleen wie de status van 'wacht' naar 'bezig' zet, verstuurt. Zo gaat er nooit twee keer een bericht uit.
  $s = $db->prepare("UPDATE reacties SET dm_status='bezig', bezig_sinds=? WHERE id=? AND dm_status='wacht'"); $s->execute([time(), $id]);
  if ($s->rowCount() !== 1) return 'al bezig';
  $r = $db->query('SELECT * FROM reacties WHERE id=' . (int)$id)->fetch();
  $a = jc_automation((int)$r['automation_id']); $ig = jc_ig_id();
  if (!$a || $a['verwijderd']) { $db->prepare("UPDATE reacties SET dm_status='fout', dm_fout=?, bezig_sinds=NULL WHERE id=?")->execute([jc_t('reden.auto_weg'), $id]); return 'fout'; }
  // Account nog onbekend (token ontbreekt of werkt even niet): laten wachten, niet afschrijven.
  // Overal hieronder: is de persoon intussen gewist, dan gaat de rij niet terug in de wachtrij en komt er geen tekst meer bij.
  if ($ig === '') { $db->prepare("UPDATE reacties SET dm_status=CASE WHEN gewist=1 THEN 'overgeslagen' ELSE 'wacht' END, bezig_sinds=NULL WHERE id=?")->execute([$id]); return 'later'; }
  if ((int)$r['ts'] < time() - JC_PRIVATE_REPLY_DAGEN * 86400) { $db->prepare("UPDATE reacties SET dm_status='overgeslagen', dm_fout=?, antwoord_status='overgeslagen' WHERE id=?")->execute([jc_t('reden.te_oud'), $id]); return 'te oud'; }

  // Uitgezet of in testmodus gezet terwijl dit bericht wachtte: dan gaat het niet uit. Deze controle zit hier, dus elke weg komt erlangs.
  $stop = !$a['aan'] ? 'reden.auto_uit' : ($a['test'] && !jc_is_tester($a, $r['username']) ? 'reden.testmodus' : '');
  if ($stop !== '') { $db->prepare("UPDATE reacties SET dm_status='overgeslagen', dm_fout=?, antwoord_status='overgeslagen', bezig_sinds=NULL WHERE id=?")->execute([jc_t($stop), $id]); return 'overgeslagen'; }

  // 1. Het privébericht
  $tekst = jc_dm_tekst($a, $r['code'], $r['username']); $knoppen = jc_knoppen($a, $r['code']); $vorm = 'tekst'; $res = null; $knopRes = null;
  // Knopvorm: eerst als bericht met knoppen. Weigert Meta dat, dan gaat dezelfde inhoud als gewone tekst met de links eronder.
  // De weigering kost het ene privébericht niet. Na een weigering zes uur niet opnieuw proberen.
  if ($knoppen && (int)jc_get('knop_geweigerd', 0) < time() - 6 * 3600) {
    $res = jc_graph('POST', $ig . '/messages', [], ['recipient' => ['comment_id' => $r['comment_id']],
      'message' => ['attachment' => ['type' => 'template', 'payload' => ['template_type' => 'button', 'text' => $tekst, 'buttons' => $knoppen]]]]);
    if ($res['ok']) { $vorm = 'knop'; jc_set('knop_kan', 1); }
    elseif (!jc_is_limiet($res) && !jc_is_tijdelijk($res) && !jc_is_tokenfout($res)) { $knopRes = $res; $res = null; }
  }
  if ($res === null) {
    if ($knoppen) $tekst = jc_knop_als_tekst($tekst, $knoppen);
    if (strlen($tekst) > JC_MAX_BYTES) { $db->prepare("UPDATE reacties SET dm_status='fout', dm_fout=?, bezig_sinds=NULL WHERE id=?")->execute([jc_t('reden.te_lang', ['n' => strlen($tekst)]), $id]); return 'fout'; }
    $res = jc_graph('POST', $ig . '/messages', [], ['recipient' => ['comment_id' => $r['comment_id']], 'message' => ['text' => $tekst]]);
  }
  if (!$res['ok'] && jc_is_limiet($res)) {
    jc_set('pauze_tot', time() + 180); jc_log('limiet', jc_t('log.limiet', ['fout' => $res['fout']]));
    $db->prepare("UPDATE reacties SET dm_status=CASE WHEN gewist=1 THEN 'overgeslagen' ELSE 'wacht' END, bezig_sinds=NULL WHERE id=?")->execute([$id]); return 'pauze';
  }
  // Lukt dezelfde inhoud wel als tekst, dan lag het aan de knoppen. Lukt dat ook niet, dan ligt het aan iets anders (deze persoon, het token).
  if ($knopRes && $res['ok']) { jc_set('knop_geweigerd', time()); jc_set('knop_kan', 0); jc_log('fout', jc_t('log.knop_geweigerd', ['fout' => $knopRes['fout']])); }
  if (!$res['ok'] && (jc_is_tokenfout($res) || jc_is_rechtenfout($res) || jc_is_tijdelijk($res))) {
    // Niets aangenomen door Meta, of een storing: het bericht blijft wachten, steeds iets langer, tot de grens van zeven dagen.
    // Kwam het bij een storing toch aan, dan weigert Meta de tweede (een per reactie), dus dubbel kan niet.
    $token = jc_is_tokenfout($res); $n = (int)$r['pogingen']; $wacht = $token ? 0 : [30, 120, 600, 1800, 3600][min($n, 4)];
    $db->prepare("UPDATE reacties SET dm_status=CASE WHEN gewist=1 THEN 'overgeslagen' ELSE 'wacht' END, bezig_sinds=NULL, pogingen=pogingen+1, volgende=?, dm_fout=CASE WHEN gewist=1 THEN '' ELSE ? END WHERE id=?")->execute([time() + $wacht, jc_t('reden.opnieuw', ['fout' => $res['fout']]), $id]);
    $mis = (int)jc_get('verzend_mis', 0) + 1; jc_set('verzend_mis', $mis);
    // Bij een kapot token meteen de hele rij stil, bij een storing na drie mislukte berichten achter elkaar.
    if ($token || $mis >= 3) { jc_set('verzend_pauze_tot', time() + ($token ? 600 : min(900, 60 * ($mis - 2)))); jc_melding('verzenden', jc_t('log.verzenden_wacht', ['fout' => $res['fout']]), 3600); }
    // Gezondheid moet dit meteen laten zien; over tien minuten kijkt de cronjob opnieuw naar het token.
    if ($token) { jc_set('token_ok', 0); jc_set('token_fout', $res['fout']); jc_set('token_was_ok', 0); jc_set('token_check_ts', time() - 3000); }
    return 'later';
  }
  if ((int)jc_get('verzend_mis', 0)) jc_set('verzend_mis', 0);
  $dmOk = $res['ok'];
  $db->prepare("UPDATE reacties SET dm_status=?, dm_fout=CASE WHEN gewist=1 THEN '' ELSE ? END, dm_ts=?, vorm=?, bezig_sinds=NULL WHERE id=?")->execute([$dmOk ? 'verstuurd' : 'fout', $dmOk ? '' : $res['fout'], time(), $dmOk ? $vorm : '', $id]);
  if (!$dmOk) jc_log_persoon($id, 'log.dm_mislukt', $r['username'], $res['fout']);

  // 2. Het publieke antwoord. Alleen als het bericht echt verstuurd is: anders staat er "kijk in je berichten" terwijl er niets kwam.
  //    Bij drukte gaat het privébericht voor: het antwoord blijft op 'wacht' en volgt zodra de rij leeg is (jc_antwoorden_inhalen).
  if ($dmOk && !jc_druk()) jc_plaats_antwoord($r, $a);
  return $dmOk ? 'verstuurd' : 'fout';
}
/** Plaatst het publieke antwoord onder een reactie (wisselend; nooit twee keer achter elkaar hetzelfde). */
function jc_plaats_antwoord($r, $a) {
  $db = jc_db(); $id = (int)$r['id'];
  $ant = array_values(array_filter($a['antwoorden'], fn($x) => trim($x) !== ''));
  if ($ant && $r['antwoord_status'] === 'wacht') {
    // Intussen gewist (het privébericht was nog onderweg): dan ook geen publiek antwoord meer.
    if ((int)$db->query('SELECT gewist FROM reacties WHERE id=' . $id)->fetchColumn()) return false;
    if (!$a['aan'] || ($a['test'] && !jc_is_tester($a, $r['username']))) { $db->prepare("UPDATE reacties SET antwoord_status='overgeslagen' WHERE id=?")->execute([$id]); return false; }
    $vorige = (string)jc_get('vorig_antwoord_' . $a['id'], '');
    $keus = array_values(array_filter($ant, fn($x) => $x !== $vorige)) ?: $ant;
    $zin = $keus[random_int(0, count($keus) - 1)];
    $pr = jc_graph('POST', $r['comment_id'] . '/replies', ['message' => $zin]);
    if (!$pr['ok'] && jc_is_limiet($pr)) jc_set('pauze_tot', time() + JC_PAUZE_LIMIET);
    // Zeker niet aangenomen door Meta (limiet of token): later vanzelf opnieuw. Bij een storing niet, want dan kan het antwoord er al staan.
    if (!$pr['ok'] && (jc_is_limiet($pr) || jc_is_tokenfout($pr))) { $db->prepare("UPDATE reacties SET volgende=?, antwoord_fout=CASE WHEN gewist=1 THEN '' ELSE ? END WHERE id=?")->execute([time() + 600, jc_t('reden.opnieuw', ['fout' => $pr['fout']]), $id]); return false; }
    $db->prepare("UPDATE reacties SET antwoord_status=?, antwoord_tekst=CASE WHEN gewist=1 THEN '' ELSE ? END, antwoord_fout=CASE WHEN gewist=1 THEN '' ELSE ? END WHERE id=?")->execute([$pr['ok'] ? 'geplaatst' : 'fout', $zin, $pr['ok'] ? '' : $pr['fout'], $id]);
    if ($pr['ok']) { jc_set('vorig_antwoord_' . $a['id'], $zin); if (!empty($pr['data']['id'])) jc_gezien_zet(jc_tekst($pr['data']['id'])); }
    else jc_log_persoon($id, 'log.antwoord_mislukt', $r['username'], $pr['fout']);
    return $pr['ok'];
  } elseif (!$ant) $db->prepare("UPDATE reacties SET antwoord_status='geen' WHERE id=?")->execute([$id]);
  return true;
}
/** Een automation gaat uit of weg: wat nog wacht, gaat niet meer uit. Geeft het aantal berichten dat hierdoor vervalt. */
function jc_rij_stop($autoId) {
  $db = jc_db(); $db->prepare("UPDATE reacties SET antwoord_status='overgeslagen' WHERE automation_id=? AND dm_status='verstuurd' AND antwoord_status='wacht'")->execute([$autoId]);
  $s = $db->prepare("UPDATE reacties SET dm_status='overgeslagen', dm_fout=?, antwoord_status='overgeslagen' WHERE automation_id=? AND dm_status='wacht'"); $s->execute([jc_t('reden.auto_uit'), $autoId]);
  return $s->rowCount();
}
/** De wachtrij afwerken, met een pauze tussen berichten. Reacties die vastliepen terwijl ze 'bezig' waren, worden niet opnieuw verstuurd. */
function jc_wachtrij($max = 10, $totTijd = 0) {
  $db = jc_db(); $n = 0;
  $db->prepare("UPDATE reacties SET dm_status='fout', dm_fout=? WHERE dm_status='bezig' AND bezig_sinds < ?")->execute([jc_t('reden.onderbroken'), time() - 300]);
  jc_antwoorden_verlopen(); // voor de pauzes hieronder, want juist dan verlopen ze
  while ($n < $max && max(jc_pauze_tot(), jc_verzend_pauze()) <= time() && (!$totTijd || time() < $totTijd)) {
    $id = $db->query("SELECT id FROM reacties WHERE dm_status='wacht' AND volgende<=" . time() . " ORDER BY volgende, ts LIMIT 1")->fetchColumn();
    if (!$id) break;
    $uit = jc_verstuur((int)$id); $n++;
    if ($uit === 'pauze' || $uit === 'later') break;
    usleep(JC_PAUZE_TUSSEN);
  }
  if ($n < $max) jc_antwoorden_inhalen($max - $n, $totTijd);
  return $n;
}
/**
 * Publieke antwoorden die te lang wachtten gaan op 'fout', zodat de gebruiker het ziet en de knop krijgt om ze alsnog te plaatsen.
 * Hoort er geen antwoord meer bij (automation uit of weg, geen zinnen, persoon gewist), dan is er niets mislukt.
 * Met $id alleen die ene reactie, ook als hij net nog geprobeerd is.
 */
function jc_antwoorden_verlopen($id = 0) {
  $db = jc_db();
  $s = $db->prepare("SELECT id, automation_id, username, gewist FROM reacties WHERE dm_status='verstuurd' AND antwoord_status='wacht' AND dm_ts<=? AND " . ($id ? 'id=' . (int)$id : 'volgende<=' . time()) . ' LIMIT 500');
  $s->execute([time() - JC_ANTWOORD_UREN * 3600]);
  $zet = $db->prepare("UPDATE reacties SET antwoord_status=?, antwoord_fout=? WHERE id=? AND antwoord_status='wacht'");
  foreach ($s->fetchAll() as $r) {
    $a = jc_automation((int)$r['automation_id']); $stand = 'fout';
    if ((int)$r['gewist'] || !$a || $a['verwijderd'] || !$a['aan'] || ($a['test'] && !jc_is_tester($a, $r['username']))) $stand = 'overgeslagen';
    elseif (!array_filter($a['antwoorden'], fn($x) => trim($x) !== '')) $stand = 'geen';
    $zet->execute([$stand, $stand === 'fout' ? jc_t('reden.antwoord_verlopen', ['uur' => JC_ANTWOORD_UREN]) : '', $r['id']]);
  }
}
/** Publieke antwoorden die bij drukte zijn uitgesteld, alsnog plaatsen. Alleen als er geen privéberichten meer wachten. */
function jc_antwoorden_inhalen($max = 5, $totTijd = 0) {
  $db = jc_db(); $n = 0;
  if (max(jc_pauze_tot(), jc_verzend_pauze()) > time() || jc_gebruik() >= 50 || (int)$db->query("SELECT COUNT(*) FROM reacties WHERE dm_status='wacht' AND volgende<=" . time())->fetchColumn() > 0) return 0;
  $s = $db->prepare("SELECT * FROM reacties WHERE dm_status='verstuurd' AND antwoord_status='wacht' AND volgende<=? AND dm_ts > ? ORDER BY dm_ts LIMIT " . (int)$max); $s->execute([time(), time() - JC_ANTWOORD_UREN * 3600]);
  foreach ($s->fetchAll() as $r) {
    if ($totTijd && time() >= $totTijd) break;
    $a = jc_automation((int)$r['automation_id']); if (!$a || $a['verwijderd']) { $db->prepare("UPDATE reacties SET antwoord_status='overgeslagen' WHERE id=?")->execute([$r['id']]); continue; }
    jc_plaats_antwoord($r, $a); $n++;
    if (jc_pauze_tot() > time()) break;
    usleep(JC_PAUZE_TUSSEN);
  }
  return $n;
}

// ── De eigen controle (de hoofdweg) ──────────────────────────────────────────
function jc_media_kort($mediaId, $max = 48) {
  if ($mediaId === '' || $mediaId === null) return '';
  $s = jc_db()->prepare('SELECT caption FROM media WHERE id=?'); $s->execute([$mediaId]); $c = (string)$s->fetchColumn();
  $c = trim(preg_replace('/\s+/', ' ', $c)); if ($c === '' || mb_strlen($c) <= $max) return $c;
  $k = mb_substr($c, 0, $max - 1); $sp = mb_strrpos($k, ' '); if ($sp > $max * .6) $k = mb_substr($k, 0, $sp);
  return rtrim($k, ' .,;:!?') . '…';
}
/** Haalt de nieuwste posts en reels op en bewaart ze. Geeft de lijst terug, of null bij een fout. */
function jc_media_ophalen($limit = 12, $licht = false) {
  $ig = jc_ig_id(); if ($ig === '') return [];
  // De snelle ronde vraagt alleen id, tijd en aantal reacties. Staat er een post bij die we nog niet kennen, dan volgt de volledige lijst.
  if ($licht) {
    $r = jc_graph('GET', $ig . '/media', ['fields' => 'id,timestamp,comments_count', 'limit' => $limit], null, ['timeout' => 8]);
    if ($r['ok']) {
      $bekend = array_flip(jc_db()->query('SELECT id FROM media')->fetchAll(PDO::FETCH_COLUMN)); $uit = []; $nieuw = false;
      foreach ($r['data']['data'] ?? [] as $m) { if (!isset($bekend[$m['id']])) { $nieuw = true; break; } $uit[] = ['id' => $m['id'], 'ts' => strtotime($m['timestamp'] ?? 'now'), 'count' => (int)($m['comments_count'] ?? -1)]; }
      if (!$nieuw) { jc_set('controle_fout', ''); jc_set('controle_mis_sinds', 0); return $uit; }
    }
  }
  $r = jc_graph('GET', $ig . '/media', ['fields' => 'id,caption,permalink,timestamp,comments_count,media_product_type,media_type,thumbnail_url,media_url', 'limit' => $limit]);
  if (!$r['ok']) {
    if (jc_is_limiet($r)) jc_lees_pauze(); jc_log('fout', jc_t('log.posts_mislukt', ['fout' => $r['fout']])); jc_set('controle_fout', $r['fout']);
    // Pas een extra melding als het een kwartier achter elkaar misgaat: een hapering is geen nieuws.
    if ((int)jc_get('controle_mis_sinds', 0) === 0) jc_set('controle_mis_sinds', time());
    elseif ((int)jc_get('controle_mis_sinds', 0) < time() - 900) jc_melding('controle', jc_t('log.controle_kwartier', ['fout' => mb_substr($r['fout'], 0, 160)]), 6 * 3600);
    return null;
  }
  jc_set('controle_mis_sinds', 0);
  jc_set('controle_fout', '');
  $db = jc_db(); $uit = [];
  foreach ($r['data']['data'] ?? [] as $m) {
    $thumb = $m['thumbnail_url'] ?? (($m['media_type'] ?? '') === 'IMAGE' ? ($m['media_url'] ?? '') : '');
    $soort = ($m['media_product_type'] ?? '') === 'REELS' ? 'reel' : 'post';
    $db->prepare('INSERT INTO media (id, caption, permalink, thumb, soort, ts, bijgewerkt) VALUES (?,?,?,?,?,?,?)
      ON CONFLICT(id) DO UPDATE SET caption=excluded.caption, permalink=excluded.permalink, thumb=excluded.thumb, soort=excluded.soort, ts=excluded.ts, bijgewerkt=excluded.bijgewerkt')
      ->execute([$m['id'], (string)($m['caption'] ?? ''), (string)($m['permalink'] ?? ''), $thumb, $soort, strtotime($m['timestamp'] ?? 'now'), time()]);
    $uit[] = ['id' => $m['id'], 'ts' => strtotime($m['timestamp'] ?? 'now'), 'count' => (int)($m['comments_count'] ?? -1)];
  }
  return $uit;
}
/**
 * Leest de reacties onder een post. Geeft [aantal nieuwe, alles gelezen?].
 * De nieuwste vier pagina's altijd (een trefwoord kan ook in een antwoord op een oudere reactie staan), daarna door zolang er reacties
 * bij zitten die we nog niet kenden, tot de grens van zeven dagen. Is dat meer dan JC_PAGINAS, dan onthoudt 'verder_<post>' waar we
 * bleven en gaat de volgende ronde daar verder.
 */
function jc_lees_reacties($mediaId) {
  $sleutel = 'verder_' . $mediaId; $verder = (string)jc_get($sleutel, ''); $grens = time() - JC_PRIVATE_REPLY_DAGEN * 86400;
  $params = ['fields' => 'id,text,timestamp,username,from,replies{id,text,timestamp,username,from}', 'limit' => 50];
  $nieuw = 0; $ok = true; $inhalen = false; $begin = $verder === '*'; // '*': helemaal opnieuw van voren af aan
  for ($pagina = 0; ; $pagina++) {
    if ($pagina >= JC_PAGINAS || ($pagina > 0 && jc_budget_op())) { jc_set($sleutel, $params['after'] ?? '*'); return [$nieuw, false]; }
    $r = jc_graph('GET', $mediaId . '/comments', $params);
    if (!$r['ok']) {
      if (jc_is_limiet($r)) jc_lees_pauze(); jc_log('fout', jc_t('log.reacties_mislukt', ['fout' => $r['fout']]));
      // Een bewaarde plek die Meta niet meer kent: de volgende ronde van voren af aan. Bij een storing blijft de plek staan.
      if (!jc_is_limiet($r) && !jc_is_tijdelijk($r) && !jc_is_tokenfout($r)) { if ($inhalen) jc_set($sleutel, '*'); }
      elseif ($pagina > 0 && !$inhalen && $verder === '') jc_set($sleutel, $params['after'] ?? '*');
      return [$nieuw, false];
    }
    $oudste = PHP_INT_MAX; $onbekend = false;
    foreach ($r['data']['data'] ?? [] as $c) {
      $ts = strtotime($c['timestamp'] ?? 'now'); $oudste = min($oudste, $ts);
      // De reactie zelf en de antwoorden eronder (een trefwoord kan ook in een antwoord staan).
      foreach (array_merge([$c], $c['replies']['data'] ?? []) as $x) {
        $xts = strtotime($x['timestamp'] ?? 'now'); if ($xts < $grens) continue;
        try {
          if (jc_is_gezien($x['id'])) continue; $onbekend = true;
          if (jc_nieuwe_reactie(['id' => $x['id'], 'text' => $x['text'] ?? '', 'media_id' => $mediaId, 'from_id' => $x['from']['id'] ?? '',
            'username' => $x['username'] ?? ($x['from']['username'] ?? ''), 'ts' => $xts], 'controle')) $nieuw++;
        } catch (Throwable $e) { $ok = false; jc_log_veilig('fout', jc_t('log.vastleggen_mislukt', ['fout' => $e->getMessage()])); }
      }
    }
    $volgende = $r['data']['paging']['cursors']['after'] ?? ''; $klaar = $volgende === '' || empty($r['data']['paging']['next']) || $oudste < $grens;
    if ($klaar) { if ($verder !== '' && $ok) jc_set($sleutel, ''); return [$nieuw, $ok]; }
    $params['after'] = $volgende;
    if (!$inhalen && !$begin && $pagina >= 3 && !$onbekend) {
      if ($verder === '') return [$nieuw, $ok];          // de rest kennen we al
      $params['after'] = $verder; $inhalen = true;        // er lag nog een stuk open van een vorige ronde
    }
  }
}
/**
 * Kijkt zelf naar nieuwe reacties. $alleenRecent: alleen posts van de laatste 48 uur (de snelle ronde). $nu: op de knop gedrukt.
 * Haalt de reacties van een post alleen op als het aantal reacties veranderde, zodat een stille ronde een aanroep kost.
 */
function jc_controle($alleenRecent = false, $nu = false) {
  // Een limiet op lezen pauzeert alleen het lezen; berichten uit de wachtrij gaan gewoon door.
  if (max(jc_pauze_tot(), (int)jc_get('lees_pauze_tot', 0)) > time() || jc_budget_op()) return 0;
  $actief = array_filter(jc_automations(), fn($a) => $a['aan']);
  if (!$actief) {
    // Niets aan: geen reacties lezen, maar wel eens per tien minuten (of op de knop) de posts ophalen, zodat je ze in het dashboard kunt kiezen.
    if (!$alleenRecent && ($nu || (int)jc_get('laatste_media', 0) < time() - 600)) { jc_set('laatste_media', time()); jc_media_ophalen(JC_POSTS); }
    jc_set('laatste_controle', time()); return 0;
  }
  // Eens per uur ook lezen als het aantal reacties gelijk bleef (een weg en een erbij geeft hetzelfde aantal), bij de twaalf nieuwste posts
  // en bij posts met een eigen automation. Niet vaker: dat eet het uurbudget van Meta op.
  $volledig = !$alleenRecent && (int)jc_get('laatste_volledig', 0) < time() - 3600;
  $media = jc_media_ophalen($alleenRecent ? 6 : JC_POSTS, $alleenRecent || (!$nu && (int)jc_get('laatste_zwaar', 0) > time() - 600)); if ($media === null) return 0;
  if (!$alleenRecent && (int)jc_get('laatste_zwaar', 0) <= time() - 600) jc_set('laatste_zwaar', time());
  jc_bind_volgende(); $actief = array_filter(jc_automations(), fn($a) => $a['aan']);
  $db = jc_db(); $nieuw = 0;
  $nodig = []; foreach ($actief as $a) $nodig[$a['media_id']] = true;
  $lijst = []; foreach ($media as $i => $m) $lijst[$m['id']] = $m + ['ver' => $i >= 12 && empty($nodig[$m['id']]), 'apart' => false];
  if (!$alleenRecent) {
    // Posts met een eigen automation die niet meer bij de nieuwste staan: een per ronde, elke post hooguit eens per vijf minuten,
    // en alle samen hooguit een keer per minuut. Zo past het in het uurbudget.
    $oud = array_filter(array_keys($nodig), fn($id) => (string)$id !== '' && $id !== 'volgende' && !isset($lijst[$id]));
    $keer = json_decode((string)jc_get('oude_posts', '{}'), true) ?: []; $keer = array_intersect_key($keer, array_flip($oud));
    foreach ($oud as $id) $keer += [$id => 0];
    if ($keer) {
      asort($keer); $id = array_key_first($keer);
      if ($nu || $keer[$id] <= time() - max(300, 60 * count($keer))) {
        $keer[$id] = time(); $lijst[$id] = ['id' => (string)$id, 'ts' => 0, 'count' => -1, 'ver' => false, 'apart' => true];
      }
    }
    jc_set('oude_posts', json_encode((object)$keer));
  }
  $over = 5; // oudere posts bij 'alle posts' zijn de eerste keer allemaal onbekend: een paar per ronde
  foreach ($lijst as $m) {
    if ($alleenRecent && $m['ts'] < time() - 48 * 3600) continue;
    if (empty($nodig['']) && empty($nodig[$m['id']])) continue;
    $s = $db->prepare('SELECT comments_count FROM media WHERE id=?'); $s->execute([$m['id']]); $oud = $s->fetchColumn(); $oud = $oud === false ? -1 : (int)$oud;
    if ($m['ver']) { if ($m['count'] < 0 || $m['count'] === $oud || $over <= 0) continue; if ($m['count'] === 0 && $oud < 0) { $db->prepare('UPDATE media SET comments_count=0 WHERE id=?')->execute([$m['id']]); continue; } $over--; }
    elseif (!$m['apart'] && !$volledig && $m['count'] >= 0 && $m['count'] === $oud) continue;
    [$n, $ok] = jc_lees_reacties($m['id']); $nieuw += $n;
    // Het nieuwe aantal pas onthouden als alles gelezen is; anders probeert de volgende ronde het opnieuw.
    if ($ok && !$m['apart']) $db->prepare('UPDATE media SET comments_count=? WHERE id=?')->execute([$m['count'], $m['id']]);
    if (jc_budget_op() || (int)jc_get('lees_pauze_tot', 0) > time()) break;
  }
  jc_set('laatste_controle', time()); if ($volledig) jc_set('laatste_volledig', time());
  jc_set('gebruik', (string)jc_gebruik()); jc_set('gebruik_soorten', json_encode($GLOBALS['JC_GEBRUIK_NU'] ?? []));
  return $nieuw;
}

// ── Webhook ──────────────────────────────────────────────────────────────────
/** Haalt de reacties uit een melding van Meta. Kent beide vormen: met 'changes' (Unified en Facebook-login) en zonder (Instagram-login). */
function jc_webhook_reacties($payload) {
  $uit = [];
  foreach ((array)($payload['entry'] ?? []) as $e) {
    if (!is_array($e)) continue; $wijz = (array)($e['changes'] ?? []);
    if (!$wijz && isset($e['field'])) $wijz = [['field' => $e['field'], 'value' => $e['value'] ?? []]];
    foreach ($wijz as $w) {
      if (!is_array($w) || ($w['field'] ?? '') !== 'comments' || !is_array($w['value'] ?? null)) continue; $v = $w['value'];
      $uit[] = ['id' => jc_tekst($v['id'] ?? ($v['comment_id'] ?? '')), 'text' => jc_tekst($v['text'] ?? ''), 'media_id' => jc_tekst($v['media']['id'] ?? ''),
        'from_id' => jc_tekst($v['from']['id'] ?? ''), 'username' => jc_tekst($v['from']['username'] ?? ''), 'ts' => jc_sec(jc_tekst($e['time'] ?? time())), 'parent_id' => jc_tekst($v['parent_id'] ?? '')];
    }
  }
  return $uit;
}
/** Meta stuurt tijden soms in milliseconden. */
function jc_sec($t) { $t = (int)$t; return $t > 100000000000 ? intdiv($t, 1000) : $t; }

// ── Opruimen (90 dagen) ──────────────────────────────────────────────────────
function jc_opruimen() {
  $db = jc_db(); $grens = time() - JC_BEWAAR_DAGEN * 86400;
  // Ook het reactie-ID gaat weg: daarmee is de persoon bij Meta terug te vinden.
  $s = $db->prepare("UPDATE reacties SET ig_user_id='', username='', tekst='', antwoord_tekst='', dm_fout='', antwoord_fout='', comment_id='gewist-' || id, gewist=1 WHERE gewist=0 AND ts < ?"); $s->execute([$grens]);
  $db->prepare('DELETE FROM gezien WHERE ts < ?')->execute([time() - 30 * 86400]); jc_gezien_omzetten();
  $db->prepare('DELETE FROM pogingen WHERE ts < ?')->execute([time() - 900]); $db->exec("DELETE FROM instellingen WHERE k='dash_fout'");
  jc_klikken_samenvoegen();
  $db->exec("DELETE FROM labels WHERE persoon NOT IN (SELECT lower(username) FROM reacties WHERE gewist=0 AND username<>'')");
  // Logregels noemen soms een gebruikersnaam: ook die na 90 dagen weg. Klikken bevatten geen persoonsgegevens.
  $db->prepare('DELETE FROM logboek WHERE ts < ?')->execute([$grens]);
  // Tellers van aanroepen per uur ouder dan twee dagen zijn niet meer nodig.
  $db->prepare("DELETE FROM instellingen WHERE k LIKE 'aanroepen_%' AND k < ?")->execute(['aanroepen_' . date('YmdH', time() - 2 * 86400)]);
  return $s->rowCount();
}
/** Klikken van voor gisteren samenvoegen tot een regel per dag, automation en link. De cijfers blijven gelijk, de tabel blijft klein. */
function jc_klikken_samenvoegen() {
  $db = jc_db(); $tz = new DateTimeZone(JC_TZ); $grens = (new DateTime('yesterday', $tz))->getTimestamp();
  for ($i = 0; $i < 400; $i++) {
    $s = $db->prepare("SELECT MIN(ts) FROM klikken WHERE dag='' AND ts < ?"); $s->execute([$grens]); $t = (int)$s->fetchColumn(); if (!$t) return;
    $d = (new DateTime('@' . $t))->setTimezone($tz)->setTime(0, 0); $van = $d->getTimestamp(); $dag = $d->format('Y-m-d'); $tot = $d->modify('+1 day')->getTimestamp();
    $db->exec('BEGIN IMMEDIATE');
    try {
      // reactie_id: leeg blijft leeg (een klik zonder persoon), de rest wordt 0 (een klik uit een bericht).
      $db->prepare("INSERT INTO klikken (automation_id, reactie_id, welke, ts, aantal, dag) SELECT automation_id, CASE WHEN reactie_id IS NULL THEN NULL ELSE 0 END, welke, MIN(ts), SUM(aantal), ?
        FROM klikken WHERE dag='' AND ts >= ? AND ts < ? GROUP BY automation_id, reactie_id IS NULL, welke")->execute([$dag, $van, $tot]);
      $db->prepare("DELETE FROM klikken WHERE dag='' AND ts >= ? AND ts < ?")->execute([$van, $tot]);
      $db->exec('COMMIT');
    } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} throw $e; }
  }
}
/**
 * Telt een klik, met een rem per minuut: 10 per persoonlijke link en 60 per automation voor links zonder persoon. Wie een link blijft
 * verversen, vult de database dus niet. Het doorsturen staat hier los van. Er wordt niets over de bezoeker bewaard.
 */
function jc_klik_tel($autoId, $reactieId, $welke) {
  $db = jc_db(); $nu = time();
  $db->exec('BEGIN IMMEDIATE');
  try {
    if ($reactieId) { $s = $db->prepare("SELECT COUNT(*) FROM klikken WHERE dag='' AND ts > ? AND reactie_id=?"); $s->execute([$nu - 60, $reactieId]); $mag = (int)$s->fetchColumn() < 10; }
    else { $s = $db->prepare("SELECT COUNT(*) FROM klikken WHERE dag='' AND ts > ? AND reactie_id IS NULL AND automation_id=?"); $s->execute([$nu - 60, $autoId]); $mag = (int)$s->fetchColumn() < 60; }
    if ($mag) {
      if ($reactieId) $db->prepare('UPDATE reacties SET kliks=kliks+1, klik_ts=COALESCE(klik_ts, ?) WHERE id=?')->execute([$nu, $reactieId]);
      $db->prepare('INSERT INTO klikken (automation_id, reactie_id, welke, ts) VALUES (?,?,?,?)')->execute([$autoId, $reactieId, $welke, $nu]);
    }
    $db->exec('COMMIT'); return $mag;
  } catch (Throwable $e) { try { $db->exec('ROLLBACK'); } catch (Throwable $e2) {} throw $e; }
}
/** Alles van een persoon verwijderen (verzoek om verwijdering), op Instagram-naam. Ook wat onder een oudere naam van hetzelfde account staat. */
function jc_verwijder_persoon($username) {
  $u = ltrim(trim($username), '@'); if ($u === '') return 0;
  $db = jc_db();
  $s = $db->prepare("SELECT DISTINCT ig_user_id FROM reacties WHERE gewist=0 AND ig_user_id<>'' AND lower(username)=lower(?)"); $s->execute([$u]); $ids = $s->fetchAll(PDO::FETCH_COLUMN);
  $namen = [mb_strtolower($u) => $u];
  $s = $db->prepare("SELECT DISTINCT username FROM reacties WHERE gewist=0 AND username<>'' AND ig_user_id=?");
  foreach ($ids as $ig) { $s->execute([$ig]); foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $n) $namen[mb_strtolower($n)] = $n; }
  $n = 0; $leeg = "UPDATE reacties SET ig_user_id='', username='', tekst='', antwoord_tekst='', dm_fout='', antwoord_fout='', comment_id='gewist-' || id, gewist=1,
    dm_status=CASE WHEN dm_status='wacht' THEN 'overgeslagen' ELSE dm_status END, antwoord_status=CASE WHEN antwoord_status='wacht' THEN 'overgeslagen' ELSE antwoord_status END WHERE gewist=0 AND ";
  $opNr = $db->prepare($leeg . 'ig_user_id=?'); foreach ($ids as $ig) { $opNr->execute([$ig]); $n += $opNr->rowCount(); }
  $opNaam = $db->prepare($leeg . 'lower(username)=lower(?)'); $opNaam->execute([$u]); $n += $opNaam->rowCount();
  $label = $db->prepare('DELETE FROM labels WHERE persoon=?'); $weg = $db->prepare('DELETE FROM logboek WHERE id=?');
  // Logregels met precies deze naam (niet @jan bij @jansen)
  $log = $db->query('SELECT id, tekst FROM logboek')->fetchAll();
  foreach ($namen as $k => $naam) {
    $label->execute([$k]);
    foreach ($log as $l) if (preg_match('/@' . preg_quote((string)$naam, '/') . '(?![A-Za-z0-9._])/i', $l['tekst'])) $weg->execute([$l['id']]);
  }
  jc_gezien_omzetten(); // ook het reactie-ID van voor versie 1.2.3
  // Ook uit het tijdelijke schrijfbestand van SQLite (WAL), zodat de naam niet in een bestand achterblijft.
  try { $db->exec('PRAGMA wal_checkpoint(TRUNCATE)'); } catch (Throwable $e) {}
  return $n;
}

// ── Gezondheid ───────────────────────────────────────────────────────────────
/** Controleert eens per uur (of op verzoek) of het token werkt, en onthoudt de uitkomst. */
function jc_token_check($nu = false) {
  global $JC_TOKEN, $JC_APP_ID, $JC_APP_SECRET;
  if (!$nu && (int)jc_get('token_check_ts', 0) > time() - 3600) return;
  jc_set('token_check_ts', time());
  if ($JC_TOKEN === '') { jc_set('token_ok', 0); jc_set('token_fout', jc_t('fout.geen_token')); return; }
  $ig = jc_ig_id();
  $r = $ig !== '' ? jc_graph('GET', $ig, ['fields' => 'id,username,followers_count']) : ['ok' => false, 'fout' => jc_t('fout.ig_niet_gevonden')];
  // Een storing in de verbinding zegt niets over het token: de vorige uitkomst laten staan.
  if (!$r['ok'] && isset($r['code']) && jc_is_tijdelijk($r)) return;
  jc_set('token_ok', $r['ok'] ? 1 : 0); jc_set('token_fout', $r['ok'] ? '' : $r['fout']);
  if ($r['ok']) { jc_set('ig_username', $r['data']['username'] ?? ''); jc_set('volgers', (string)($r['data']['followers_count'] ?? '')); }
  if ($JC_APP_ID !== '' && $JC_APP_SECRET !== '') {
    // debug_token wil een app-token (app-ID|app-geheim), niet het token van de systeemgebruiker.
    $d = jc_graph('GET', 'debug_token', ['input_token' => $JC_TOKEN, 'access_token' => $JC_APP_ID . '|' . $JC_APP_SECRET]);
    if ($d['ok']) { jc_set('token_verloopt', (string)($d['data']['data']['expires_at'] ?? 0)); jc_set('token_rechten', implode(',', $d['data']['data']['scopes'] ?? [])); }
  }
  if (!$r['ok'] && (int)jc_get('token_was_ok', 1)) jc_log('fout', jc_t('log.token_stuk', ['fout' => mb_substr((string)$r['fout'], 0, 160)]));
  if ($r['ok'] && (!(int)jc_get('token_was_ok', 1) || jc_verzend_pauze() > time())) jc_verzend_hervat();
  jc_set('token_was_ok', $r['ok'] ? 1 : 0);
}
/**
 * Na een nieuw token: hoort het onthouden Instagram-account er nog bij? Zo niet, dan dat vergeten, zodat Jensiechat opnieuw zoekt.
 * Een ID dat nog werkt blijft staan (een token kan meer accounts zien). Geeft true als het account vergeten is.
 */
function jc_account_nakijken() {
  global $JC_IG_ID; $ig = jc_ig_id_bekend(); if ($ig === '') return true;
  $r = jc_graph('GET', $ig, ['fields' => 'id,username']);
  if ($r['ok'] || jc_is_tijdelijk($r) || jc_is_limiet($r) || jc_is_tokenfout($r)) return false; // geen uitspraak over het account
  $JC_IG_ID = ''; jc_account_vergeten(); return true;
}
function jc_account_vergeten() { foreach (['ig_id', 'ig_username', 'page_id', 'volgers', 'webhook_aangemeld'] as $k) jc_set($k, ''); jc_set('ig_id_gezocht', 0); }
/** De regel voor de cronjob, zoals je hem bij je host invult. */
function jc_cron_regel() { return '/usr/bin/php ' . (realpath(__DIR__ . '/cron.php') ?: __DIR__ . '/cron.php'); }
function jc_gezondheid() {
  global $JC_TOKEN, $JC_APP_SECRET, $JC_VERIFY, $JC_ADRES, $JC_CONFIG_PAD;
  $db = jc_db(); $inWeb = jc_data_in_webroot();
  return [
    'versie' => JC_VERSIE,
    'token' => $JC_TOKEN !== '', 'geheim' => $JC_APP_SECRET !== '', 'verify' => $JC_VERIFY !== '',
    'app_id' => $GLOBALS['JC_APP_ID'] !== '', 'ig_ingevuld' => $GLOBALS['JC_IG_ID'] !== '',
    'config_schrijfbaar' => $JC_CONFIG_PAD !== '' && is_writable($JC_CONFIG_PAD) && is_writable(dirname($JC_CONFIG_PAD)),
    'token_ok' => (int)jc_get('token_ok', 0), 'token_fout' => (string)jc_get('token_fout', ''), 'token_check_ts' => (int)jc_get('token_check_ts', 0),
    'token_verloopt' => (int)jc_get('token_verloopt', 0), 'token_rechten' => (string)jc_get('token_rechten', ''),
    'ig_id' => jc_ig_id_bekend(), 'ig_username' => (string)jc_get('ig_username', ''), 'volgers' => (string)jc_get('volgers', ''),
    'laatste_webhook' => (int)jc_get('laatste_webhook', 0), 'laatste_controle' => (int)jc_get('laatste_controle', 0), 'laatste_cron' => (int)jc_get('laatste_cron', 0),
    'controle_fout' => (string)jc_get('controle_fout', ''), 'webhook_aangemeld' => (string)jc_get('webhook_aangemeld', ''),
    'webhook_adres' => $JC_ADRES . '/webhook.php', 'cron_regel' => jc_cron_regel(),
    'aanroepen_uur' => jc_aanroepen_uur(), 'budget_uur' => JC_BUDGET_UUR,
    'cron_botsingen' => (int)jc_get('cron_botsingen', 0), 'cron_botsing' => (int)jc_get('cron_botsing', 0),
    'knop_kan' => jc_get('knop_kan', null) === null ? null : (int)jc_get('knop_kan'), 'pauze_tot' => jc_pauze_tot(), 'lees_pauze_tot' => (int)jc_get('lees_pauze_tot', 0),
    'gebruik' => (int)jc_get('gebruik', 0), 'gebruik_soorten' => json_decode((string)jc_get('gebruik_soorten', '{}'), true) ?: [],
    'wachtrij' => (int)$db->query("SELECT COUNT(*) FROM reacties WHERE dm_status IN ('wacht','bezig')")->fetchColumn(),
    'fouten_24u' => (int)$db->query("SELECT COUNT(*) FROM logboek WHERE soort IN ('fout','limiet') AND ts > " . (time() - 86400))->fetchColumn(),
    'logboek' => $db->query('SELECT ts, soort, tekst FROM logboek ORDER BY id DESC LIMIT 12')->fetchAll(),
    // Waar staan de gegevens? Binnen de webmap kan de database op sommige servers via internet op te vragen zijn.
    'data_in_webroot' => $inWeb, 'data_proef' => jc_plek_url(jc_dir() . '/jensiechat.db'), 'data_map' => jc_dir(), 'config_bestand' => $JC_CONFIG_PAD,
    'config_in_map' => $JC_CONFIG_PAD === __DIR__ . '/config.php',
    'nu' => time(),
  ];
}
function jc_ig_id_bekend() { global $JC_IG_ID; return $JC_IG_ID !== '' ? $JC_IG_ID : (string)jc_get('ig_id', ''); }

// ── Mensen en labels ─────────────────────────────────────────────────────────
/**
 * Iedereen die met een trefwoord reageerde (en nog niet gewist is), met per persoon wat er gebeurde en de labels.
 * Automatische labels worden afgeleid, niet opgeslagen: het trefwoord en 'geklikt'. Eigen labels staan in de tabel labels.
 */
function jc_mensen() {
  $db = jc_db(); $woord = [];
  foreach ($db->query('SELECT id, naam, trefwoorden FROM automations') as $a) { $w = json_decode($a['trefwoorden'], true) ?: []; $woord[(int)$a['id']] = mb_strtoupper($w[0] ?? $a['naam']); }
  $eigen = []; foreach ($db->query('SELECT persoon, label FROM labels ORDER BY ts') as $l) $eigen[$l['persoon']][] = $l['label'];
  $uit = [];
  foreach ($db->query("SELECT id, username, automation_id, media_id, ts, dm_status, kliks, test FROM reacties WHERE gewist=0 AND username<>'' ORDER BY ts DESC LIMIT 5000") as $r) {
    $k = mb_strtolower($r['username']);
    if (!isset($uit[$k])) $uit[$k] = ['persoon' => $k, 'username' => $r['username'], 'laatst' => (int)$r['ts'], 'eerst' => (int)$r['ts'], 'reacties' => 0, 'berichten' => 0, 'kliks' => 0, 'test' => 1, 'auto' => [], 'eigen' => $eigen[$k] ?? []];
    $p = &$uit[$k]; $p['reacties']++; $p['eerst'] = min($p['eerst'], (int)$r['ts']); if ($r['dm_status'] === 'verstuurd') $p['berichten']++; $p['kliks'] += (int)$r['kliks']; if (!(int)$r['test']) $p['test'] = 0;
    $p['auto'][$woord[(int)$r['automation_id']] ?? 'TREFWOORD'] = true; if ((int)$r['kliks'] > 0) $p['auto']['geklikt'] = true;
    unset($p);
  }
  foreach ($uit as &$p) { $p['auto'] = array_keys($p['auto']); if ($p['test']) $p['auto'][] = 'test'; } unset($p);
  return array_values($uit);
}
/** Zet of verwijdert een eigen label bij iemand. Labels zijn kort, zonder komma. */
function jc_label_zet($username, $label, $aan) {
  $k = mb_strtolower(ltrim(trim($username), '@')); $l = trim(preg_replace('/[\s,]+/u', ' ', $label)); $l = mb_substr($l, 0, 30);
  if ($k === '' || $l === '') return false;
  if ($aan) jc_db()->prepare('INSERT OR IGNORE INTO labels (persoon, label, ts) VALUES (?,?,?)')->execute([$k, $l, time()]);
  else jc_db()->prepare('DELETE FROM labels WHERE persoon=? AND lower(label)=lower(?)')->execute([$k, $l]);
  return true;
}

// ── Antwoord terug aan de bezoeker meteen afsluiten, daarna verder werken ────
function jc_klaar_met_antwoord() {
  if (function_exists('litespeed_finish_request')) litespeed_finish_request();
  elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
  else { @ob_end_flush(); @flush(); }
  if (function_exists('ignore_user_abort')) ignore_user_abort(true);
  if (function_exists('set_time_limit')) @set_time_limit(60);
}

// ── Klopt de instelling? Anders hier stoppen, met een duidelijke melding. ────
// Nog helemaal niets ingesteld en het invulscherm staat er: het dashboard stuurt daarheen (sinds 1.2).
/** Staat er al een database van Jensiechat (op een van de vaste plekken, zie plek.php)? Dan is dit geen nieuwe installatie. */
function jc_db_bestaat() { return jc_plek_data() !== ''; }
if (JC_APP === 'html' && $JC_CONFIG_PAD === '' && !jc_db_bestaat() && is_file(__DIR__ . '/instellen.php')) { header('Location: instellen.php', true, 302); exit; }
// Is alles ingesteld, dan mag een achtergebleven instellen.aan weg: anders blijft het invulscherm openzetbaar.
if (JC_APP === 'html' && $JC_CONFIG_PAD !== '' && is_file(__DIR__ . '/instellen.aan')) @unlink(__DIR__ . '/instellen.aan');
if ($JC_CONFIG_FOUT !== '' && JC_APP !== 'thema' && JC_APP !== 'instellen') jc_stop($JC_CONFIG_FOUT);
