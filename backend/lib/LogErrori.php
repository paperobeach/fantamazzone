<?php
// ============================================================
// backend/lib/LogErrori.php
//
// Archivio degli errori di comunicazione (tabella NEW_LOG_ERRORI).
//
// Funzioni:
//   logerr_tabella_presente()          → la tabella esiste?
//   logerr_scrivi($r)                  → inserisce un record (non lancia mai eccezioni)
//   logerr_pulisci($giorni)            → elimina i record piu' vecchi di N giorni
//   logerr_verifica_admin(...)         → utenza amministratore + password (lato server)
//   logerr_registra_server()           → attiva il log automatico di fatal error e
//                                        risposte HTTP 5xx di QUALSIASI endpoint
//
// ATTIVAZIONE del log lato server (una tantum): in backend/connect.php,
// subito dopo mysqli_set_charset($conn, "utf8mb4"), aggiungere
//     require_once __DIR__ . "/lib/LogErrori.php";
//     logerr_registra_server();
//
// Principio: il log non deve MAI peggiorare la situazione. Ogni funzione
// cattura qualsiasi errore e in tal caso non fa nulla.
// ============================================================

const LOGERR_TABELLA   = "NEW_LOG_ERRORI";
const LOGERR_CONSERVA_GIORNI = 60;

function logerr_tabella_presente(): bool
{
    static $presente = null;
    if ($presente !== null) return $presente;
    try {
        $conn = $GLOBALS["conn"] ?? null;
        if (!($conn instanceof mysqli)) return $presente = false;
        $res = mysqli_query($conn, "SHOW TABLES LIKE '" . LOGERR_TABELLA . "'");
        $presente = $res && mysqli_num_rows($res) > 0;
        if ($res) mysqli_free_result($res);
    } catch (\Throwable $e) {
        $presente = false;
    }
    return $presente;
}

/** Testo ripulito da caratteri di controllo e troncato (UTF-8 sicuro). */
function logerr_testo($v, int $max): string
{
    $v = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $v) ?? "";
    return mb_substr(trim($v), 0, $max, "UTF-8");
}

/**
 * Inserisce un record. Campi accettati (tutti facoltativi):
 *   origine, stagione, id_utente, pagina, metodo, endpoint, codice, http,
 *   messaggio, tecnico, durata_ms, tentativi, recuperato (bool), online (bool|null),
 *   connessione, browser, eta_s (secondi trascorsi dall'evento: data_ora = adesso - eta_s)
 * @return bool true se salvato
 */
function logerr_scrivi(array $r): bool
{
    try {
        $conn = $GLOBALS["conn"] ?? null;
        if (!($conn instanceof mysqli) || !logerr_tabella_presente()) return false;

        $origine  = ($r["origine"] ?? "CLIENT") === "SERVER" ? "SERVER" : "CLIENT";
        $stagione = max(0, (int) ($r["stagione"] ?? 0));
        $idUt     = isset($r["id_utente"]) && (int) $r["id_utente"] > 0 ? (int) $r["id_utente"] : null;
        $pagina   = logerr_testo($r["pagina"]   ?? "", 120);
        $metodo   = strtoupper(logerr_testo($r["metodo"] ?? "", 6));
        $endpoint = logerr_testo($r["endpoint"] ?? "", 100);
        $codice   = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($r["codice"] ?? "")) ?: "UNKNOWN";
        $codice   = substr($codice, 0, 30);
        $http     = max(0, min(999, (int) ($r["http"] ?? 0)));
        $msg      = logerr_testo($r["messaggio"] ?? "", 255);
        $tecnico  = isset($r["tecnico"]) && $r["tecnico"] !== null ? logerr_testo($r["tecnico"], 255) : null;
        $durata   = isset($r["durata_ms"]) && is_numeric($r["durata_ms"]) ? max(0, (int) $r["durata_ms"]) : null;
        $tentativi = max(1, min(99, (int) ($r["tentativi"] ?? 1)));
        $recup    = !empty($r["recuperato"]) ? "Y" : "N";
        $online   = array_key_exists("online", $r) && $r["online"] !== null ? (!empty($r["online"]) ? "Y" : "N") : null;
        $conness  = isset($r["connessione"]) ? logerr_testo($r["connessione"], 12) : null;
        $browser  = logerr_testo($r["browser"] ?? "", 150);
        $eta      = max(0, min(7 * 86400, (int) ($r["eta_s"] ?? 0)));

        $st = mysqli_prepare($conn,
            "INSERT INTO " . LOGERR_TABELLA . "
               (data_ora, origine, stagione, id_utente, pagina, metodo, endpoint, codice, http,
                messaggio, tecnico, durata_ms, tentativi, recuperato, online, connessione, browser)
             VALUES (DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? SECOND), ?, ?, ?, ?, ?, ?, ?, ?,
                     ?, ?, ?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($st, "isiissssissiissss",
            $eta, $origine, $stagione, $idUt, $pagina, $metodo, $endpoint, $codice, $http,
            $msg, $tecnico, $durata, $tentativi, $recup, $online, $conness, $browser);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);

        // Pulizia occasionale (circa 1 inserimento su 50): niente cron necessario
        if (mt_rand(1, 50) === 1) logerr_pulisci(LOGERR_CONSERVA_GIORNI);
        return true;
    } catch (\Throwable $e) {
        return false;
    }
}

/** Elimina i record piu' vecchi di $giorni (0 = tutti). @return int righe eliminate */
function logerr_pulisci(int $giorni): int
{
    try {
        $conn = $GLOBALS["conn"] ?? null;
        if (!($conn instanceof mysqli) || !logerr_tabella_presente()) return 0;
        $giorni = max(0, $giorni);
        $sql = $giorni === 0
            ? "DELETE FROM " . LOGERR_TABELLA
            : "DELETE FROM " . LOGERR_TABELLA . " WHERE data_ora < DATE_SUB(UTC_TIMESTAMP(), INTERVAL $giorni DAY)";
        mysqli_query($conn, $sql);
        return max(0, mysqli_affected_rows($conn));
    } catch (\Throwable $e) {
        return 0;
    }
}

/** L'utenza e' un amministratore della stagione indicata (password verificata lato server)? */
function logerr_verifica_admin($conn, int $stagione, string $utenza, string $password): bool
{
    if ($utenza === "" || $password === "") return false;
    $esc  = mysqli_real_escape_string($conn, $utenza);
    $righe = query_all("SELECT PASSWORD, amministratore FROM NEW_UTENZE WHERE stagione = $stagione AND utenza = '$esc'");
    foreach ($righe as $c) {
        if (hash_equals((string) $c["PASSWORD"], $password)
            && strtoupper(trim((string) $c["amministratore"])) === "Y") {
            return true;
        }
    }
    return false;
}

/** Percorso dell'endpoint corrente, relativo alla cartella API (es. "admin/voti.php"). */
function logerr_endpoint_corrente(): string
{
    $p = (string) ($_SERVER["SCRIPT_NAME"] ?? $_SERVER["PHP_SELF"] ?? "");
    $p = preg_replace('~^.*/(php_API|api|backend)/~i', "", $p) ?? $p;
    return ltrim($p, "/");
}

/**
 * Attiva il log automatico lato server:
 *  - fatal error PHP (inclusi "Maximum execution time exceeded" e "Allowed memory size exhausted");
 *  - qualunque risposta con codice HTTP >= 500 (4xx = errori di validazione/permessi: ignorati).
 * Se l'eccezione e' passata dall'handler centrale (error_handling.php) ne registra anche il messaggio.
 */
function logerr_registra_server(): void
{
    static $attivo = false;
    if ($attivo) return;
    $attivo = true;

    // Concatena un handler davanti a quello gia' installato da error_handling.php:
    // memorizza l'ultima eccezione e poi passa il controllo all'handler originale.
    $precedente = set_exception_handler(function (\Throwable $e) use (&$precedente) {
        $GLOBALS["__logerr_eccezione"] = $e;
        if (is_callable($precedente)) {
            $precedente($e);
        } else {
            throw $e;
        }
    });

    register_shutdown_function(function () {
        try {
            if (PHP_SAPI === "cli") return;
            $err     = error_get_last();
            $fatali  = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];
            $fatale  = $err !== null && in_array($err["type"], $fatali, true);
            $http    = (int) http_response_code();
            if (!$fatale && $http < 500) return;

            $ecc = $GLOBALS["__logerr_eccezione"] ?? null;
            if ($fatale) {
                $codice = "PHP_FATAL";
                $msg    = $err["message"] . " (" . basename($err["file"]) . ":" . $err["line"] . ")";
            } elseif ($ecc instanceof \Throwable) {
                $codice = "PHP_ECCEZIONE";
                $msg    = get_class($ecc) . ": " . $ecc->getMessage();
            } else {
                $codice = "SERVER_ERROR";
                $msg    = "Risposta HTTP $http";
            }

            logerr_scrivi([
                "origine"   => "SERVER",
                "stagione"  => (int) ($_GET["stagione"] ?? 0),
                "metodo"    => $_SERVER["REQUEST_METHOD"] ?? "",
                "endpoint"  => logerr_endpoint_corrente(),
                "codice"    => $codice,
                "http"      => $fatale && $http < 500 ? 500 : $http,
                "messaggio" => $msg,
                "durata_ms" => isset($_SERVER["REQUEST_TIME_FLOAT"])
                                 ? (int) round((microtime(true) - $_SERVER["REQUEST_TIME_FLOAT"]) * 1000) : null,
                "browser"   => $_SERVER["HTTP_USER_AGENT"] ?? "",
            ]);
        } catch (\Throwable $e) {
            // il log non deve mai produrre errori
        }
    });
}
