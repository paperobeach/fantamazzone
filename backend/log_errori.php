<?php
// ============================================================
// api/log_errori.php
//
// Riceve dal browser le segnalazioni degli errori di comunicazione
// (vedi frontend/src/lib/segnalaErrori.js) e le archivia in
// NEW_LOG_ERRORI. Endpoint pubblico: anche chi non e' connesso, o ha
// appena perso la rete, deve poterle inviare.
//
// POST { errori: [ { codice, http, metodo, endpoint, pagina, messaggio, tecnico,
//                    durata_ms, tentativi, recuperato, online, connessione,
//                    browser, stagione, id_utente, eta_s }, ... ] }
//      (massimo 10 segnalazioni per chiamata, corpo massimo 32 KB)
//
// Risposta: { ok: true, salvati: n, scartati: n }  -  non restituisce mai
// errori applicativi: il browser non deve ritentare ne' segnalare nulla.
//
// DIFESE: limite globale di 60 segnalazioni al minuto (oltre, scartate),
// testi troncati e ripuliti, query parametrizzate.
// ============================================================
require_once __DIR__ . "/connect.php";
require_once __DIR__ . "/lib/LogErrori.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    api_error("Metodo non consentito. Usare POST.", 405);
}

const LOGERR_MAX_PER_CHIAMATA = 10;
const LOGERR_MAX_BYTES        = 32768;
const LOGERR_MAX_AL_MINUTO    = 60;

$raw = file_get_contents("php://input", false, null, 0, LOGERR_MAX_BYTES + 1);
if ($raw === false || strlen($raw) > LOGERR_MAX_BYTES) {
    api_success(["ok" => false, "salvati" => 0, "scartati" => 0]);
}
$dati   = json_decode($raw, true);
$lista  = is_array($dati) && isset($dati["errori"]) && is_array($dati["errori"]) ? $dati["errori"] : [];
$lista  = array_slice($lista, 0, LOGERR_MAX_PER_CHIAMATA);

if (!logerr_tabella_presente()) {
    api_success(["ok" => false, "salvati" => 0, "scartati" => count($lista)]);
}

// Limite globale: segnalazioni CLIENT dell'ultimo minuto
$ultimoMinuto = query_one("SELECT COUNT(*) AS n FROM " . LOGERR_TABELLA . "
                           WHERE origine = 'CLIENT' AND data_ora >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE)");
$margine = max(0, LOGERR_MAX_AL_MINUTO - (int) ($ultimoMinuto["n"] ?? 0));

$salvati = 0;
$scartati = 0;
foreach ($lista as $r) {
    if (!is_array($r) || $salvati >= $margine) { $scartati++; continue; }
    $r["origine"] = "CLIENT";
    // L'endpoint non deve contenere parametri (potrebbero includere dati personali)
    if (isset($r["endpoint"])) $r["endpoint"] = explode("?", (string) $r["endpoint"])[0];
    logerr_scrivi($r) ? $salvati++ : $scartati++;
}

api_success(["ok" => true, "salvati" => $salvati, "scartati" => $scartati]);
