<?php
// ============================================================
// api/cron_avvisi_admin.php
//
// Endpoint per il CRON degli avvisi agli amministratori: rileva alcune
// condizioni e, se si verificano, invia una email a tutti gli amministratori
// (vedi lib/AvvisiAdmin.php per i rilevatori e le regole anti-spam):
//   - giornata di Serie A entro 3 settimane con orari definitivi non inseriti;
//   - segnalazioni degli utenti ancora da analizzare.
// Le mail non vengono ripetute a ogni chiamata: partono alla prima rilevazione
// e poi come promemoria (72 h orari, 24 h segnalazioni) finche' la condizione
// persiste. Cadenza consigliata del cron: ogni ora (cron-job.org o cron
// Altervista); chiamarlo piu' spesso non causa mail in piu'.
//
// GET/POST: ?token=<cron_token di config_api_football.php>
//           [&stagione=2026]  (default: ultima stagione del calendario Serie A)
//           [&dry=1]          (solo rilevazione: nessuna mail, nessuna scrittura)
//           [&forza=1]        (ignora l'anti-spam e rinvia gli avvisi rilevati: per prove)
//
// Stesso token del cron API-Football (nessuna nuova configurazione).
// Risposta HTTP 500 se qualche avviso non e' stato inviato (utile per gli
// avvisi di errore del servizio di cron).
// ============================================================
require_once __DIR__ . "/connect.php";
require_once __DIR__ . "/lib/ApiFootballClient.php";
require_once __DIR__ . "/lib/StatoGiornata.php";
require_once __DIR__ . "/lib/AvvisiAdmin.php";

$input = $_SERVER["REQUEST_METHOD"] === "POST"
    ? (json_decode(file_get_contents("php://input"), true) ?? $_POST)
    : $_GET;

if (!af_cron_token_valido(trim((string) ($input["token"] ?? "")))) {
    sleep(1);   // rallenta eventuali tentativi a vuoto
    api_error("Accesso negato", 403);
}

$stagione = (int) ($input["stagione"] ?? 0);
if ($stagione < 2000 || $stagione > 2100) {
    $r = query_one("SELECT MAX(stagione) AS s FROM NEW_CALENDARIO_SERIE_A");
    $stagione = (int) ($r["s"] ?? 0);
}
if ($stagione < 2000) $stagione = sg_ultima_stagione();
if ($stagione < 2000) api_error("Nessuna stagione disponibile", 404);

try {
    $rep = avv_esegui($stagione, [
        "dry"   => !empty($input["dry"]),
        "forza" => !empty($input["forza"]),
    ]);
} catch (Throwable $e) {
    api_error("Elaborazione avvisi non riuscita: " . $e->getMessage(), 500);
}

if (!$rep["ok"]) {
    api_error($rep["messaggio"] !== "" ? $rep["messaggio"] : "Avvisi non inviati", 500);
}
api_success($rep);
