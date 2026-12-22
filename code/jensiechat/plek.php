<?php
// Jensiechat, basisversie. Copyright (c) 2026 Jens Kemna, Praktijkwerkbank (praktijkwerkbank.nl). MIT-licentie, zie LICENSE.
// Waar staan het instellingenbestand en de gegevens? Een plek voor lib.php en keuring.php samen, zodat ze nooit iets anders zeggen (sinds 1.2.3).
// Geschreven in oude PHP-schrijfwijze, want keuring.php moet ook op een te oude PHP-versie een uitslag geven.
//
// Een cronjob kent de webmap van de server niet (geen DOCUMENT_ROOT). Daarom is alles wat bestaat terug te vinden vanaf de map van
// Jensiechat zelf, en kiest alleen een bezoek via het web een nieuwe plek.
if (!defined('JC_APP') && !defined('JC_KEURING')) { http_response_code(404); exit; }

/** Een omgevingsvariabele (alleen om te testen); leeg als hij er niet is of als de host getenv heeft uitgezet. */
function jc_plek_env($naam) { $v = function_exists('getenv') ? getenv($naam) : ''; return is_string($v) ? $v : ''; }
/** Ligt $pad in $map (of is het $map zelf)? */
function jc_plek_binnen($pad, $map) { return $map !== '' && strpos(rtrim($pad, '/') . '/', rtrim($map, '/') . '/') === 0; }
/** De webmappen die de server zelf meldt en waar Jensiechat in staat. Leeg bij een cronjob. */
function jc_plek_docroots() {
  if (PHP_SAPI === 'cli') return array();
  $uit = array(); $k = array(isset($_SERVER['DOCUMENT_ROOT']) ? (string)$_SERVER['DOCUMENT_ROOT'] : '');
  // DOCUMENT_ROOT klopt niet op elke host. Bestand min webadres geeft de webmap ook.
  $f = isset($_SERVER['SCRIPT_FILENAME']) ? @realpath((string)$_SERVER['SCRIPT_FILENAME']) : false; $n = isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '';
  if ($f && $n !== '' && $n[0] === '/' && substr($f, -strlen($n)) === $n) $k[] = substr($f, 0, -strlen($n));
  foreach ($k as $p) {
    if ($p === '') continue;
    $r = @realpath($p); $r = rtrim($r ? $r : $p, '/');
    if ($r !== '' && jc_plek_binnen(dirname(__FILE__), $r)) $uit[$r] = strlen($r);
  }
  asort($uit); return array_keys($uit);
}
/** Mappen boven Jensiechat met een naam die hosts voor een webmap gebruiken, de buitenste eerst. */
function jc_plek_bekend() {
  $namen = array('public_html', 'htdocs', 'httpdocs', 'html', 'www', 'web', 'wwwroot', 'public'); $uit = array();
  for ($p = dirname(__FILE__); $p !== '' && $p !== '/' && $p !== '.' && dirname($p) !== $p; $p = dirname($p)) if (in_array(basename($p), $namen, true)) array_unshift($uit, $p);
  // /var/www, /www en een gebruiker die toevallig 'web' heet (/home/web) zijn zelf geen webmap als er een dieper ligt.
  $hoog = array('/', '/home', '/var', '/srv', '/opt', '/www', '/usr/local', '/Users');
  $rest = array(); $docs = jc_plek_docroots();
  foreach ($uit as $i => $p) {
    $dieper = isset($uit[$i + 1]); foreach ($docs as $d) if ($d !== $p && jc_plek_binnen($d, $p)) $dieper = true;
    if (!($dieper && in_array(dirname($p), $hoog, true))) $rest[] = $p;
  }
  return $rest;
}
/** Ligt deze map in een webmap, en is hij dus misschien via internet te openen? */
function jc_plek_in_web($map) {
  $r = @realpath($map); $map = $r ? $r : $map;
  $top = array_merge(jc_plek_docroots(), jc_plek_bekend()); if (!$top) $top = array(dirname(__FILE__));
  foreach ($top as $t) if (jc_plek_binnen($map, $t)) return true;
  return false;
}
/** Het webadres (vanaf /) van een bestand dat in de webmap ligt; leeg als het er niet in ligt of als dat niet te zien is. */
function jc_plek_url($bestand) {
  $r = @realpath(dirname($bestand)); $b = ($r ? $r : dirname($bestand)) . '/' . basename($bestand);
  foreach (array_reverse(jc_plek_docroots()) as $d) if (jc_plek_binnen($b, $d)) return implode('/', array_map('rawurlencode', explode('/', substr($b, strlen($d)))));
  return '';
}
/** De eigen naam van deze installatie bij een map erboven: chat.jouwpraktijk.nl, of chat.jouwpraktijk.nl-app. */
function jc_plek_naam($top) { return str_replace('/', '-', substr(dirname(__FILE__), strlen(rtrim(dirname($top), '/')) + 1)); }
/** Alle plekken waar iets van deze installatie kan staan. $voor = 'jensiechat-config' of 'jensiechat-data', $na = '.php' of ''. */
function jc_plek_kandidaten($voor, $na) {
  $uit = array();
  for ($p = dirname(__FILE__); $p !== '' && $p !== '/' && $p !== '.' && dirname($p) !== $p; $p = dirname($p)) $uit[] = rtrim(dirname($p), '/') . '/' . $voor . '-' . jc_plek_naam($p) . $na;
  $b = jc_plek_bekend(); if ($b) $uit[] = rtrim(dirname($b[count($b) - 1]), '/') . '/' . $voor . $na; // de vaste plek naast public_html
  return $uit;
}
/** Een nieuwe plek naast de webmap, waar geschreven mag worden en die niet zelf in een webmap ligt. Leeg als dat niet kan. */
function jc_plek_nieuw($voor, $na) {
  $docs = jc_plek_docroots(); if (!$docs) return ''; // een cronjob weet niet wat openbaar is en kiest dus niets
  $bekend = jc_plek_bekend(); $top = array(); foreach (array_merge($docs, $bekend) as $t) $top[$t] = strlen($t); asort($top);
  foreach (array_keys($top) as $t) {
    $boven = dirname($t); if ($boven === '/' || $boven === '.' || jc_plek_in_web($boven) || !@is_dir($boven) || !@is_writable($boven)) continue;
    // Naast public_html heet het gewoon jensiechat-config.php. Overal anders met de mapnaam erachter, zodat twee installaties elkaar niet raken.
    if ($bekend && $t === $bekend[count($bekend) - 1]) return $boven . '/' . $voor . $na;
    return $boven . '/' . $voor . '-' . jc_plek_naam($t) . $na;
  }
  return '';
}
/** Het instellingenbestand dat er is, of leeg. Eerst buiten de webmap, dan in deze map. */
function jc_plek_config() {
  $k = jc_plek_env('JC_CONFIG') !== '' ? array(jc_plek_env('JC_CONFIG')) : array();
  $k = array_merge($k, jc_plek_kandidaten('jensiechat-config', '.php'), array(dirname(__FILE__) . '/config.php'));
  foreach ($k as $pad) if (@is_file($pad)) return $pad; // @: op een host met open_basedir geeft een map boven de webmap een waarschuwing
  return '';
}
/** De map waar al een database van Jensiechat staat, of leeg. */
function jc_plek_data() {
  foreach (array_merge(jc_plek_kandidaten('jensiechat-data', ''), array(dirname(__FILE__) . '/data')) as $m) if (@is_file($m . '/jensiechat.db')) return $m;
  return '';
}
/** Een datamap krijgt altijd een slot, ook buiten de webmap: dan is hij ook dicht als de webmap ooit verandert. */
function jc_plek_slot($map) {
  if (!@is_file($map . '/.htaccess')) @file_put_contents($map . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
}
