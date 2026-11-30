<?php
// ============================================================
// api/admin/log_errori.php
//
// Consultazione dell'archivio degli errori di comunicazione
// (NEW_LOG_ERRORI, vedi lib/LogErrori.php). Solo amministratori.
//
// Solo POST. Body comune: { stagione, utenza, password, azione, ... }
// ACCESSO: utenza con NEW_UTENZE.amministratore = 'Y', password
// verificata lato server.
//
// azione "riepilogo"   Body: giorni (1-60, default 7)
//      → { giorni, totale, recuperati, per_origine[], per_codice[],
//          per_endpoint[], per_giorno[], per_ora[], per_dispositivo[],
//          per_connessione[], per_utente[] }
//        per_ora: ora italiana (offset attuale, approssimato a cavallo
//        del cambio ora legale).
//
// azione "elenco"      Body: giorni (default 7), codice, origine ('CLIENT'|'SERVER'),
//                            endpoint (contiene), solo_non_recuperati (bool),
//                            pagina (default 1), per_pagina (10-200, default 50)
//      → { righe[], totale, pagina, per_pagina }  (data_ora in UTC)
//
// azione "elimina"     Body: giorni_conserva (0-365; 0 = svuota tutto)
//      → { eliminati }
// ============================================================
require_once __DIR__ . "/../connect.php";
require_once __DIR__ . "/../lib/LogErrori.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    api_error("Metodo non consentito. Usare POST.", 405);
}

$input    = json_decode(file_get_contents("php://input"), true) ?? $_POST;
$stagione = (int) ($input["stagione"] ?? 0);
$utenza   = trim((string) ($input["utenza"] ?? ""));
$password = (string) ($input["password"] ?? "");
$azione   = strtolower(trim((string) ($input["azione"] ?? "")));

if ($stagione < 2000 || $stagione > 2100) {
    api_error("Parametro 'stagione' obbligatorio e deve essere un anno a 4 cifre plausibile (2000-2100)", 400);
}
if (!logerr_verifica_admin($conn, $stagione, $utenza, $password)) {
    api_error("Credenziali non valide oppure utenza non amministratore", 403);
}
if (!logerr_tabella_presente()) {
    api_error("Tabella " . LOGERR_TABELLA . " mancante: eseguire Script DB/my_marighettia.sql", 500);
}
if (!in_array($azione, ["riepilogo", "elenco", "elimina"], true)) {
    api_error("Azione non valida: usare riepilogo, elenco o elimina", 400);
}

$T = LOGERR_TABELLA;

/** Condizione sull'intervallo di giorni (valore gia' validato come intero). */
function lg_finestra(array $input): array
{
    $g = (int) ($input["giorni"] ?? 7);
    $g = max(1, min(60, $g));
    return [$g, "l.data_ora >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL $g DAY)"];
}

if ($azione === "elimina") {
    $giorni = max(0, min(365, (int) ($input["giorni_conserva"] ?? 60)));
    api_success(["eliminati" => logerr_pulisci($giorni)]);
}

[$giorni, $where] = lg_finestra($input);

if ($azione === "riepilogo") {
    $tot = query_one("SELECT COUNT(*) AS n, COALESCE(SUM(l.recuperato = 'Y'), 0) AS rec FROM $T l WHERE $where");

    // Ore: offset attuale di Roma rispetto a UTC, in secondi
    $off = (new DateTime("now", new DateTimeZone("Europe/Rome")))->getOffset();

    $perCodice = query_all("SELECT l.codice, l.origine, COUNT(*) AS n, SUM(l.recuperato = 'Y') AS recuperati
                            FROM $T l WHERE $where GROUP BY l.codice, l.origine ORDER BY n DESC");
    $perEndpoint = query_all("SELECT l.endpoint, COUNT(*) AS n, SUM(l.recuperato = 'Y') AS recuperati,
                                     ROUND(AVG(l.durata_ms)) AS durata_media_ms, MAX(l.data_ora) AS ultimo
                              FROM $T l WHERE $where AND l.endpoint <> ''
                              GROUP BY l.endpoint ORDER BY n DESC LIMIT 15");
    $perGiorno = query_all("SELECT DATE(DATE_ADD(l.data_ora, INTERVAL $off SECOND)) AS giorno, COUNT(*) AS n
                            FROM $T l WHERE $where GROUP BY giorno ORDER BY giorno");
    $perOra = query_all("SELECT HOUR(DATE_ADD(l.data_ora, INTERVAL $off SECOND)) AS ora, COUNT(*) AS n
                         FROM $T l WHERE $where GROUP BY ora ORDER BY ora");
    $perDisp = query_all("SELECT CASE WHEN l.browser LIKE '%Mobile%' OR l.browser LIKE '%Android%'
                                        OR l.browser LIKE '%iPhone%' THEN 'Mobile' ELSE 'Desktop' END AS dispositivo,
                                 COUNT(*) AS n
                          FROM $T l WHERE $where AND l.origine = 'CLIENT' GROUP BY dispositivo ORDER BY n DESC");
    $perConn = query_all("SELECT COALESCE(NULLIF(l.connessione, ''), 'n.d.') AS connessione, COUNT(*) AS n
                          FROM $T l WHERE $where AND l.origine = 'CLIENT' GROUP BY connessione ORDER BY n DESC");
    $perUtente = query_all("SELECT COALESCE(u.utenza, 'non connesso') AS utente, COUNT(*) AS n
                            FROM $T l LEFT JOIN NEW_UTENZE u ON u.id = l.id_utente AND u.stagione = l.stagione
                            WHERE $where AND l.origine = 'CLIENT'
                            GROUP BY utente ORDER BY n DESC LIMIT 10");

    api_success([
        "giorni"          => $giorni,
        "totale"          => (int) $tot["n"],
        "recuperati"      => (int) $tot["rec"],
        "per_codice"      => $perCodice,
        "per_endpoint"    => $perEndpoint,
        "per_giorno"      => $perGiorno,
        "per_ora"         => $perOra,
        "per_dispositivo" => $perDisp,
        "per_connessione" => $perConn,
        "per_utente"      => $perUtente,
    ]);
}

// ---- elenco ----
$cond = [$where];
$codice = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($input["codice"] ?? ""));
if ($codice !== "") $cond[] = "l.codice = '" . mysqli_real_escape_string($conn, $codice) . "'";
$origine = strtoupper(trim((string) ($input["origine"] ?? "")));
if (in_array($origine, ["CLIENT", "SERVER"], true)) $cond[] = "l.origine = '$origine'";
$endpoint = trim((string) ($input["endpoint"] ?? ""));
if ($endpoint !== "") {
    $like = addcslashes(mysqli_real_escape_string($conn, mb_substr($endpoint, 0, 100)), "%_");
    $cond[] = "l.endpoint LIKE '%$like%'";
}
if (!empty($input["solo_non_recuperati"])) $cond[] = "l.recuperato = 'N'";
$condSql = implode(" AND ", $cond);

$perPagina = max(10, min(200, (int) ($input["per_pagina"] ?? 50)));
$pagina    = max(1, (int) ($input["pagina"] ?? 1));
$offset    = ($pagina - 1) * $perPagina;

$totale = (int) query_one("SELECT COUNT(*) AS n FROM $T l WHERE $condSql")["n"];
$righe  = query_all("SELECT l.id, l.data_ora, l.origine, l.stagione, l.id_utente, u.utenza AS utente,
                            l.pagina, l.metodo, l.endpoint, l.codice, l.http, l.messaggio, l.tecnico,
                            l.durata_ms, l.tentativi, l.recuperato, l.online, l.connessione, l.browser
                     FROM $T l LEFT JOIN NEW_UTENZE u ON u.id = l.id_utente AND u.stagione = l.stagione
                     WHERE $condSql ORDER BY l.data_ora DESC, l.id DESC LIMIT $perPagina OFFSET $offset");

api_success(["righe" => $righe, "totale" => $totale, "pagina" => $pagina, "per_pagina" => $perPagina]);
