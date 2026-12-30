<?php
// ============================================================
// backend/lib/FormazioniAutomatiche.php
//
// FORMAZIONE AUTOMATICA per le squadre che non l'hanno inserita in tempo.
//
// Attiva solo se il parametro di stagione BLOCCO_FORMAZIONE_ATTIVO vale '1'
// (vedi lib/FormazioniBlocco.php). Dall'inizio della prima partita di Serie A
// della giornata in corso, e finché la giornata non viene chiusa, ogni squadra
// in calendario (campionato o Champions) SENZA alcuna riga in NEW_FORMAZIONI
// per quella giornata riceve la formazione schierata nella giornata precedente.
//
// Regole:
//   - una formazione già inserita non viene MAI toccata;
//   - si copia quella della giornata precedente; se per quella giornata non ce
//     n'è una (es. blocco attivato a stagione iniziata), l'ultima disponibile
//     prima di essa. Se non esiste alcuna formazione precedente (giornata 1)
//     non si inserisce nulla;
//   - i giocatori non più utilizzabili (usciti dalla rosa con il mercato, o
//     "ceduti", cioè fuori dal listone) vengono tolti. Il posto di un titolare
//     è preso dal primo panchinaro dello stesso ruolo; se in panchina non ce
//     n'è, dal giocatore dello stesso ruolo in tribuna con la fantamedia più
//     alta (tipicamente chi è arrivato dal mercato al suo posto);
//   - CHAMPIONS: non si scrive NEW_FORMAZIONI_CHAMP. Se una formazione Champions
//     distinta è stata inserita resta valida, altrimenti per la Champions vale
//     quella di campionato (regola già esistente, lib/FormazioniChampions.php).
//
// Quando viene eseguita: non serve un cron dedicato. La funzione è richiamata
// dal cron API-Football e da tutte le pagine/operazioni che leggono le
// formazioni della giornata in corso (formazioni, dettaglio partita, dashboard,
// LIVE, simulazione, calcolo giornata): la prima chiamata dopo l'inizio della
// giornata inserisce le formazioni mancanti, le successive non fanno nulla.
//
// Va incluso DOPO connect.php (usa query_one / query_all / $conn).
// ============================================================

require_once __DIR__ . "/FormazioniBlocco.php";
require_once __DIR__ . "/ListaGiocatori.php";
require_once __DIR__ . "/Fantamedia.php";

/**
 * Inserisce le formazioni mancanti della giornata in corso, se dovute.
 * Non solleva mai eccezioni: un problema qui non deve bloccare la pagina che la richiama
 * (viene scritto nel log). Eseguita al più una volta per richiesta e per stagione.
 *
 * @return array[] formazioni inserite da QUESTA chiamata:
 *                 [{ id_squadra, giornata, da_giornata, titolari, sostituiti }]
 */
function fa_inserisci_mancanti(int $stagione): array
{
    static $fatte = [];
    if (isset($fatte[$stagione])) return [];
    $fatte[$stagione] = true;

    try {
        if (!fb_blocco_attivo($stagione)) return [];
        $stato = sg_stato_corrente($stagione);
        if (!$stato["in_corso"]) return [];
        $giornata = (int) $stato["giornata"];

        $inizio = fb_inizio_giornata_ts($stagione, $giornata);
        if ($inizio === null || time() < $inizio) return [];

        if (!fa_squadre_senza_formazione($stagione, $giornata)) return [];
        return fa_esegui($stagione, $giornata);
    } catch (Throwable $e) {
        error_log("Formazioni automatiche ($stagione): " . $e->getMessage());
        return [];
    }
}

/** Squadre in calendario nella giornata senza alcuna riga in NEW_FORMAZIONI. */
function fa_squadre_senza_formazione(int $stagione, int $giornata): array
{
    return array_map(fn($r) => (int) $r["id"], query_all(
        "SELECT s.id FROM NEW_SQUADRE s
         WHERE s.stagione = $stagione
           AND (EXISTS (SELECT 1 FROM NEW_CALENDARIO c
                        WHERE c.stagione = $stagione AND c.giornata = $giornata AND c.squadra = s.id)
             OR EXISTS (SELECT 1 FROM NEW_CALENDARIO_CHAMP cc
                        WHERE cc.stagione = $stagione AND cc.giornata_camp = $giornata AND cc.squadra = s.id))
           AND NOT EXISTS (SELECT 1 FROM NEW_FORMAZIONI f
                           WHERE f.STAGIONE = $stagione AND f.GIORNATA = $giornata AND f.ID_SQUADRA = s.id)
         ORDER BY s.id"));
}

/** Inserimento vero e proprio, sotto lock (due richieste contemporanee non si sovrappongono). */
function fa_esegui(int $stagione, int $giornata): array
{
    global $conn;
    $lock = "fantamazzone_formauto_$stagione";
    $r = query_one("SELECT GET_LOCK('$lock', 5) AS l");
    if (!$r || (int) $r["l"] !== 1) return [];

    try {
        $fuoriLista = lg_fuori_lista($stagione);
        $fatte = [];
        // Riletto sotto lock: un'altra richiesta può averle appena inserite
        foreach (fa_squadre_senza_formazione($stagione, $giornata) as $idSquadra) {
            $f = fa_componi($stagione, $giornata, $idSquadra, $fuoriLista);
            if ($f === null) continue;

            // Un'unica INSERT: chi legge vede tutta la formazione o niente
            $valori = [];
            foreach ($f["righe"] as $maglia => $id) $valori[] = "($stagione, $idSquadra, $id, $giornata, $maglia)";
            $ok = mysqli_query($conn, "INSERT INTO NEW_FORMAZIONI (STAGIONE, ID_SQUADRA, ID_GIOCATORE, GIORNATA, MAGLIA)
                                       VALUES " . implode(", ", $valori));
            if (!$ok) {
                error_log("Formazione automatica non inserita (squadra $idSquadra, giornata $giornata): " . mysqli_error($conn));
                continue;
            }
            $fatte[] = [
                "id_squadra" => $idSquadra, "giornata" => $giornata, "da_giornata" => $f["da_giornata"],
                "titolari" => $f["titolari"], "sostituiti" => $f["sostituiti"],
            ];
        }
        return $fatte;
    } finally {
        mysqli_query($conn, "SELECT RELEASE_LOCK('$lock')");
    }
}

/**
 * Formazione da schierare in automatico: maglia => id giocatore (1..11 titolari, 12+ panchina).
 * null se non c'è una formazione precedente o se nessun titolare è utilizzabile.
 */
function fa_componi(int $stagione, int $giornata, int $idSquadra, array $fuoriLista): ?array
{
    $p = query_one("SELECT MAX(GIORNATA) AS g FROM NEW_FORMAZIONI
                    WHERE STAGIONE = $stagione AND ID_SQUADRA = $idSquadra
                      AND GIORNATA < $giornata AND MAGLIA BETWEEN 1 AND 11");
    $da = (int) ($p["g"] ?? 0);
    if ($da < 1) return null;

    // Rosa utilizzabile oggi: id => ruolo
    $rosa = [];
    foreach (query_all("SELECT id, ruolo FROM NEW_GIOCATORI
                        WHERE stagione = $stagione AND squadra = $idSquadra") as $g) {
        if (!isset($fuoriLista[(int) $g["id"]])) $rosa[(int) $g["id"]] = (int) $g["ruolo"];
    }

    // Formazione precedente. Il ruolo di chi non è più in rosa serve per sostituirlo.
    $anagrafica = rs_sql_anagrafica($stagione);
    $titolari = []; $panchina = []; $vuoti = [];
    foreach (query_all("SELECT f.ID_GIOCATORE AS id, f.MAGLIA AS maglia, COALESCE(g.ruolo, b.ruolo) AS ruolo
                        FROM NEW_FORMAZIONI f
                        LEFT JOIN $anagrafica g ON g.id = f.ID_GIOCATORE AND g.stagione = f.STAGIONE
                        LEFT JOIN NEW_GIOCATORI_BASE_ASTA b ON b.id_giocatore = f.ID_GIOCATORE AND b.stagione = f.STAGIONE
                        WHERE f.STAGIONE = $stagione AND f.ID_SQUADRA = $idSquadra AND f.GIORNATA = $da
                        ORDER BY f.MAGLIA") as $r) {
        $id = (int) $r["id"]; $maglia = (int) $r["maglia"];
        $ok = isset($rosa[$id]);
        if ($maglia >= 1 && $maglia <= 11) {
            if ($ok) $titolari[$maglia] = $id; else $vuoti[$maglia] = (int) $r["ruolo"];
        } elseif ($ok) {
            $panchina[] = $id;
        }
    }

    // Titolari non più utilizzabili: primo panchinaro dello stesso ruolo, poi la tribuna
    $sostituiti = 0;
    if ($vuoti) {
        $tribuna = array_values(array_diff(array_keys($rosa), $titolari, $panchina));
        $fm = fm_fantamedie($stagione, $tribuna);
        usort($tribuna, fn($a, $b) => [$fm[$b]["fantamedia"] ?? -99, $a] <=> [$fm[$a]["fantamedia"] ?? -99, $b]);
        foreach ($vuoti as $maglia => $ruolo) {
            foreach (["panchina", "tribuna"] as $elenco) {
                foreach ($$elenco as $k => $id) {
                    if ($rosa[$id] !== $ruolo) continue;
                    $titolari[$maglia] = $id;
                    unset(${$elenco}[$k]);
                    $sostituiti++;
                    continue 3;
                }
            }
        }
    }
    if (!$titolari) return null;

    ksort($titolari);
    $righe = $titolari;
    $maglia = 12;
    foreach ($panchina as $id) $righe[$maglia++] = $id;
    return ["righe" => $righe, "da_giornata" => $da, "titolari" => count($titolari), "sostituiti" => $sostituiti];
}
