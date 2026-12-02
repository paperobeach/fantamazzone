<?php
// ============================================================
// backend/lib/AvvisiAdmin.php
//
// Avvisi periodici agli amministratori: ogni "rilevatore" controlla una
// condizione e, se si verifica, produce un EVENTO che viene notificato via
// email a tutti gli amministratori (stessi destinatari delle segnalazioni:
// segn_email_gestori). Tabella di appoggio: NEW_AVVISI_ADMIN
// (Script DB/my_marighettia.sql oppure Script DB/migrazione_avvisi_admin.sql).
//
// Rilevatori attuali:
//   ORARI_SERIE_A_MANCANTI   giornate di Serie A entro AVV_ORARI_GIORNI_ANTICIPO
//                            giorni con partite senza orario definitivo
//                            (ora NULL o stato orario diverso da "Ufficiale")
//   SEGNALAZIONI_DA_ANALIZZARE
//                            segnalazioni degli utenti ancora in stato NUOVA
//                            da piu' di AVV_SEGN_ATTESA_ORE ore
//
// Anti-spam: ogni evento ha una chiave stabile (es. "2026:G12"). La mail parte
// la prima volta che l'evento viene rilevato e poi si ripete come promemoria
// ogni N ore SOLO finche' la condizione persiste. Se la condizione cessa
// (orari inseriti, segnalazioni gestite) non parte piu' nulla.
// Un invio fallito non viene registrato: al giro successivo si riprova.
//
// Funzioni principali:
//   avv_esegui($opzioni)   esegue tutti i rilevatori e invia le mail dovute
//   avv_rilevatori()       elenco dei rilevatori (tipo => callable)
//
// Aggiungere un nuovo caso d'uso = scrivere una funzione che restituisce un
// array di eventi e registrarla in avv_rilevatori().
// Evento: ["chiave"=>string, "oggetto"=>string, "corpo"=>string,
//          "riepilogo"=>string, "promemoria_ore"=>int|null]
//
// Richiede connect.php (query_one, query_all), lib/StatoGiornata.php e
// lib/Segnalazioni.php gia' inclusi dal chiamante.
// ============================================================

require_once __DIR__ . "/Segnalazioni.php";

const AVV_TABELLA                = "NEW_AVVISI_ADMIN";
const AVV_PREFISSO_OGGETTO       = "[FantaMazzone] ";
const AVV_FUSO                   = "Europe/Rome";

// Caso 1: orari Serie A
const AVV_ORARI_GIORNI_ANTICIPO  = 21;   // si avvisa quando la partita e' entro 3 settimane
const AVV_ORARI_PROMEMORIA_ORE   = 72;   // promemoria ogni 3 giorni finche' mancano gli orari
const AVV_ORARI_MAX_RIGHE        = 20;   // partite elencate nella mail
// Valori di NEW_CALENDARIO_SERIE_A.stato_orario che indicano un orario definitivo
// (confronto senza maiuscole). Lo stato vuoto con orario valorizzato e' definitivo.
const AVV_STATI_ORARIO_DEFINITIVI = ["ufficiale", "definitivo", "confermato"];

// Caso 2: segnalazioni
const AVV_SEGN_ATTESA_ORE        = 12;   // la nuova segnalazione e' gia' stata notificata alla creazione:
                                         // si sollecita solo se resta NUOVA da oltre queste ore
const AVV_SEGN_PROMEMORIA_ORE    = 24;   // promemoria quotidiano
const AVV_SEGN_MAX_RIGHE         = 15;

function avv_tabella_presente(): bool
{
    static $presente = null;
    if ($presente !== null) return $presente;
    try {
        $conn = $GLOBALS["conn"] ?? null;
        if (!($conn instanceof mysqli)) return $presente = false;
        $res = mysqli_query($conn, "SHOW TABLES LIKE '" . AVV_TABELLA . "'");
        $presente = $res && mysqli_num_rows($res) > 0;
        if ($res) mysqli_free_result($res);
    } catch (\Throwable $e) {
        $presente = false;
    }
    return $presente;
}

/** Elenco dei rilevatori: tipo => funzione($stagione, $adesso) che restituisce gli eventi. */
function avv_rilevatori(): array
{
    return [
        "ORARI_SERIE_A_MANCANTI"     => "avv_rileva_orari_mancanti",
        "SEGNALAZIONI_DA_ANALIZZARE" => "avv_rileva_segnalazioni",
    ];
}

// ----------------------------------------------------------------
// Utilita'
// ----------------------------------------------------------------

function avv_adesso_locale(): DateTimeImmutable
{
    return new DateTimeImmutable("now", new DateTimeZone(AVV_FUSO));
}

function avv_data_it(string $dataIso): string
{
    static $giorni = ["domenica", "lunedì", "martedì", "mercoledì", "giovedì", "venerdì", "sabato"];
    $d = DateTimeImmutable::createFromFormat("Y-m-d", $dataIso, new DateTimeZone(AVV_FUSO));
    if (!$d) return $dataIso;
    return $giorni[(int) $d->format("w")] . " " . $d->format("d/m/Y");
}

function avv_orario_definitivo(array $p): bool
{
    if ($p["ora_partita"] === null || trim((string) $p["ora_partita"]) === "") return false;
    $stato = mb_strtolower(trim((string) ($p["stato_orario"] ?? "")), "UTF-8");
    return $stato === "" || in_array($stato, AVV_STATI_ORARIO_DEFINITIVI, true);
}

// ----------------------------------------------------------------
// Rilevatore 1: orari definitivi non inseriti
// ----------------------------------------------------------------

function avv_rileva_orari_mancanti(int $stagione, DateTimeImmutable $adesso): array
{
    $oggi   = $adesso->format("Y-m-d");
    $limite = $adesso->modify("+" . AVV_ORARI_GIORNI_ANTICIPO . " days")->format("Y-m-d");

    $righe = query_all("SELECT giornata, n_partita, data_partita, ora_partita,
                               squadra_casa, squadra_ospite, stato_orario
                        FROM NEW_CALENDARIO_SERIE_A
                        WHERE stagione = $stagione
                          AND data_partita BETWEEN '$oggi' AND '$limite'
                        ORDER BY giornata, data_partita, n_partita");

    $per_giornata = [];
    foreach ($righe as $r) {
        $g = (int) $r["giornata"];
        $per_giornata[$g]["tutte"][] = $r;
        if (!avv_orario_definitivo($r)) $per_giornata[$g]["mancanti"][] = $r;
    }

    $eventi = [];
    foreach ($per_giornata as $giornata => $d) {
        $mancanti = $d["mancanti"] ?? [];
        if (!$mancanti) continue;

        $tot      = count($d["tutte"]);
        $nMancanti = count($mancanti);
        $primaData = (string) $mancanti[0]["data_partita"];
        $giorniAl  = (int) $adesso->setTime(0, 0)->diff(
            new DateTimeImmutable($primaData, new DateTimeZone(AVV_FUSO))
        )->format("%r%a");

        $elenco = [];
        foreach (array_slice($mancanti, 0, AVV_ORARI_MAX_RIGHE) as $p) {
            $ora = $p["ora_partita"] === null ? "orario da definire" : substr((string) $p["ora_partita"], 0, 5)
                 . " (stato: " . ((string) $p["stato_orario"] !== "" ? $p["stato_orario"] : "n.d.") . ")";
            $elenco[] = "  - " . avv_data_it((string) $p["data_partita"]) . " · "
                      . $p["squadra_casa"] . " - " . $p["squadra_ospite"] . " · " . $ora;
        }
        if ($nMancanti > AVV_ORARI_MAX_RIGHE) {
            $elenco[] = "  … e altre " . ($nMancanti - AVV_ORARI_MAX_RIGHE) . " partite";
        }

        $quando = $giorniAl <= 0 ? "oggi" : ($giorniAl === 1 ? "domani" : "tra $giorniAl giorni");
        $corpo = implode("\n", array_merge([
            "Orari definitivi mancanti per la giornata $giornata di Serie A (stagione $stagione).",
            "",
            "Prima partita senza orario definitivo: " . avv_data_it($primaData) . " ($quando).",
            "Partite della giornata nei prossimi " . AVV_ORARI_GIORNI_ANTICIPO . " giorni: $tot, di cui senza orario definitivo: $nMancanti.",
            "",
            "Partite da aggiornare:",
        ], $elenco, [
            "",
            "Aggiorna il calendario da \"Importa calendario Serie A\" (serve l'accesso da amministratore):",
            SEGN_URL_APP . "/importa-calendario-serie-a",
            "",
            "Promemoria automatico: si ripete ogni " . AVV_ORARI_PROMEMORIA_ORE . " ore finché gli orari non vengono inseriti.",
        ]));

        $eventi[] = [
            "chiave"         => "$stagione:G$giornata",
            "oggetto"        => "Orari Serie A mancanti · giornata $giornata ($quando)",
            "corpo"          => $corpo,
            "riepilogo"      => "Giornata $giornata: $nMancanti/$tot partite senza orario definitivo, prima il $primaData",
            "promemoria_ore" => AVV_ORARI_PROMEMORIA_ORE,
        ];
    }
    return $eventi;
}

// ----------------------------------------------------------------
// Rilevatore 2: segnalazioni utenti da analizzare
// ----------------------------------------------------------------

function avv_rileva_segnalazioni(int $stagione, DateTimeImmutable $adesso): array
{
    if (!segn_tabelle_presenti()) return [];

    $righe = query_all("SELECT id, data_ora, categoria, utente, squadra, pagina, descrizione,
                               TIMESTAMPDIFF(HOUR, data_ora, UTC_TIMESTAMP()) AS ore_attesa
                        FROM " . SEGN_TABELLA . "
                        WHERE stato = 'NUOVA'
                        ORDER BY data_ora");
    if (!$righe) return [];

    // Si sollecita solo se almeno una e' in attesa da abbastanza tempo
    $inRitardo = array_filter($righe, fn($r) => (int) $r["ore_attesa"] >= AVV_SEGN_ATTESA_ORE);
    if (!$inRitardo) return [];

    $n = count($righe);
    $elenco = [];
    foreach (array_slice($righe, 0, AVV_SEGN_MAX_RIGHE) as $r) {
        $cat   = SEGN_CATEGORIE[$r["categoria"]] ?? $r["categoria"];
        $descr = preg_replace('/\s+/u', " ", (string) $r["descrizione"]);
        if (mb_strlen($descr, "UTF-8") > 110) $descr = mb_substr($descr, 0, 110, "UTF-8") . "…";
        $attesa = (int) $r["ore_attesa"];
        $attesaTxt = $attesa >= 48 ? intdiv($attesa, 24) . " giorni" : $attesa . " ore";
        $elenco[] = "  - #" . $r["id"] . " · $cat · " . $r["squadra"] . " · da $attesaTxt\n"
                  . "    " . $descr . "\n"
                  . "    " . SEGN_URL_APP . "/segnalazioni?id=" . $r["id"];
    }
    if ($n > AVV_SEGN_MAX_RIGHE) $elenco[] = "  … e altre " . ($n - AVV_SEGN_MAX_RIGHE) . " segnalazioni";

    $corpo = implode("\n", array_merge([
        "Ci sono $n segnalazioni degli utenti ancora da analizzare (stato NUOVA),",
        count($inRitardo) . " delle quali in attesa da oltre " . AVV_SEGN_ATTESA_ORE . " ore.",
        "",
    ], $elenco, [
        "",
        "Elenco completo (serve l'accesso da amministratore):",
        SEGN_URL_APP . "/segnalazioni",
        "",
        "Promemoria automatico: si ripete ogni " . AVV_SEGN_PROMEMORIA_ORE . " ore finché restano segnalazioni nuove.",
    ]));

    return [[
        "chiave"         => "NUOVE",
        "oggetto"        => $n === 1 ? "1 segnalazione da analizzare" : "$n segnalazioni da analizzare",
        "corpo"          => $corpo,
        "riepilogo"      => "$n segnalazioni NUOVE (" . count($inRitardo) . " in attesa da oltre " . AVV_SEGN_ATTESA_ORE . " h)",
        "promemoria_ore" => AVV_SEGN_PROMEMORIA_ORE,
    ]];
}

// ----------------------------------------------------------------
// Registro degli invii
// ----------------------------------------------------------------

/** Ore trascorse dall'ultimo invio di questo evento (null = mai inviato). */
function avv_ore_da_ultimo_invio(string $tipo, string $chiave): ?int
{
    $conn = $GLOBALS["conn"];
    $st = mysqli_prepare($conn,
        "SELECT TIMESTAMPDIFF(HOUR, ultimo_invio, UTC_TIMESTAMP()) AS ore
         FROM " . AVV_TABELLA . " WHERE tipo = ? AND chiave = ? AND ultimo_invio IS NOT NULL");
    mysqli_stmt_bind_param($st, "ss", $tipo, $chiave);
    mysqli_stmt_execute($st);
    $r = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);
    return $r ? (int) $r["ore"] : null;
}

function avv_registra_invio(string $tipo, string $chiave, int $stagione, string $riepilogo, int $nDestinatari, string $esito): void
{
    $conn = $GLOBALS["conn"];
    $riepilogo = mb_substr($riepilogo, 0, 255, "UTF-8");
    $st = mysqli_prepare($conn,
        "INSERT INTO " . AVV_TABELLA . "
            (tipo, chiave, stagione, primo_rilevamento, ultimo_invio, n_invii, n_destinatari, esito, riepilogo)
         VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), 1, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            ultimo_invio = UTC_TIMESTAMP(), n_invii = n_invii + 1,
            n_destinatari = VALUES(n_destinatari), esito = VALUES(esito), riepilogo = VALUES(riepilogo)");
    mysqli_stmt_bind_param($st, "ssiiss", $tipo, $chiave, $stagione, $nDestinatari, $esito, $riepilogo);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
}

/** Destinatari: amministratori della stagione; se nessuno, quelli dell'ultima stagione delle squadre. */
function avv_destinatari(int $stagione): array
{
    $dest = segn_email_gestori($stagione);
    if (!$dest) {
        $ultima = sg_ultima_stagione();
        if ($ultima > 0 && $ultima !== $stagione) $dest = segn_email_gestori($ultima);
    }
    return $dest;
}

// ----------------------------------------------------------------
// Esecuzione
// ----------------------------------------------------------------

/**
 * Esegue tutti i rilevatori e invia le email dovute.
 * Opzioni: "dry" (bool) solo rilevazione, niente mail ne' scritture;
 *          "forza" (bool) ignora l'anti-spam e invia comunque gli eventi rilevati.
 * Non solleva eccezioni per i singoli rilevatori: l'errore finisce nel report.
 * @return array ["ok","messaggio","stagione","destinatari","eventi"=>[...]]
 */
function avv_esegui(int $stagione, array $opzioni = []): array
{
    $dry   = !empty($opzioni["dry"]);
    $forza = !empty($opzioni["forza"]);
    $rep   = ["ok" => true, "messaggio" => "", "stagione" => $stagione, "dry" => $dry, "destinatari" => 0, "eventi" => []];

    if (!avv_tabella_presente()) {
        return ["ok" => false, "messaggio" => "Tabella " . AVV_TABELLA . " non presente: eseguire Script DB/migrazione_avvisi_admin.sql"] + $rep;
    }

    // Evita esecuzioni sovrapposte (due cron ravvicinati = mail doppie)
    $conn = $GLOBALS["conn"];
    $lock = mysqli_query($conn, "SELECT GET_LOCK('fantamazzone_avvisi_admin', 0) AS l");
    $l = $lock ? mysqli_fetch_assoc($lock) : null;
    if (!$l || (int) $l["l"] !== 1) {
        return ["messaggio" => "Esecuzione gia' in corso: saltata"] + $rep;
    }

    try {
        $adesso = avv_adesso_locale();
        $dest   = avv_destinatari($stagione);
        $rep["destinatari"] = count($dest);

        foreach (avv_rilevatori() as $tipo => $fn) {
            try {
                $eventi = $fn($stagione, $adesso);
            } catch (\Throwable $e) {
                $rep["ok"] = false;
                $rep["eventi"][] = ["tipo" => $tipo, "chiave" => null, "azione" => "errore_rilevatore", "dettaglio" => $e->getMessage()];
                continue;
            }

            foreach ($eventi as $ev) {
                $voce = ["tipo" => $tipo, "chiave" => $ev["chiave"], "riepilogo" => $ev["riepilogo"]];

                $ore = avv_ore_da_ultimo_invio($tipo, $ev["chiave"]);
                $dovuto = $forza || $ore === null
                       || ($ev["promemoria_ore"] !== null && $ore >= (int) $ev["promemoria_ore"]);
                if (!$dovuto) {
                    $voce["azione"] = "gia_notificato";
                    $voce["ore_da_ultimo_invio"] = $ore;
                    $rep["eventi"][] = $voce;
                    continue;
                }
                if ($dry) {
                    $voce["azione"] = $ore === null ? "da_inviare" : "promemoria_da_inviare";
                    $rep["eventi"][] = $voce;
                    continue;
                }
                if (!$dest) {
                    $voce["azione"] = "nessun_destinatario";
                    $rep["eventi"][] = $voce;
                    continue;
                }

                $ok = 0;
                foreach ($dest as $a) {
                    $esito = invia_email($a, AVV_PREFISSO_OGGETTO . $ev["oggetto"], $ev["corpo"]);
                    if (!empty($esito["ok"])) $ok++;
                }
                if ($ok > 0) {
                    avv_registra_invio($tipo, $ev["chiave"], $stagione, $ev["riepilogo"], $ok,
                                       $ok === count($dest) ? "ok" : "ok_parziale");
                    $voce["azione"] = $ore === null ? "inviato" : "promemoria_inviato";
                    $voce["mail_inviate"] = $ok;
                } else {
                    // Non registrato: al prossimo giro si riprova
                    $voce["azione"] = "invio_fallito";
                    $rep["ok"] = false;
                }
                $rep["eventi"][] = $voce;
            }
        }
        if (!$rep["ok"] && $rep["messaggio"] === "") $rep["messaggio"] = "Alcuni avvisi non sono stati inviati";
    } finally {
        mysqli_query($conn, "SELECT RELEASE_LOCK('fantamazzone_avvisi_admin')");
    }
    return $rep;
}
