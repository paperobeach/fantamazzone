<?php
// ============================================================
// backend/lib/MercatoRiparazione.php
//
// Mercato di riparazione - PRIMA FINESTRA (4 sessioni).
//
// REGOLE
//  - Parametro di stagione MERCATO_GIORNATA_INIZIO (G0): terminata (chiusa)
//    la giornata G0 si apre la sessione 1. La sessione k (1..4) si apre alla
//    chiusura della giornata G0+k-1 e termina quando INIZIA la giornata
//    G0+k (prima partita di Serie A della giornata, vedi ds_inizio_giornata;
//    se il calendario Serie A non c'e', alla chiusura di G0+k).
//  - All'apertura della sessione 1 si salva la classifica del campionato
//    (NEW_MERCATO_CLASSIFICA). L'ordine di chiamata della sessione 1 e'
//    l'inverso della classifica (ultimo = primo a muoversi); ogni sessione
//    successiva scala di un posto (rolling).
//  - Ogni squadra, al proprio turno, puo' fare UN'operazione: acquistare uno
//    svincolato a prezzo fisso per ruolo (parametri MERCATO_PREZZO_*) cedendo
//    un proprio giocatore dello stesso ruolo (i crediti con cui era stato
//    pagato vengono recuperati), oppure passare.
//  - Non si puo' acquistare un giocatore ceduto da un'altra squadra nella
//    stessa sessione. Una squadra non puo' (ri)acquistare un giocatore da lei
//    stessa ceduto in tutta la finestra. Dalle sessioni successive a quella
//    della cessione, le altre squadre possono acquistare il giocatore.
//  - Budget (parametro MERCATO_BUDGET_CREDITI, default 470): crediti totali di
//    ogni squadra. Il budget a disposizione e' il residuo di quanto non speso
//    per la rosa (somma di NEW_GIOCATORI.crediti, che comprende anche il saldo
//    degli scambi di mercato). VINCOLANTE in mr_acquista: l'operazione e' rifiutata
//    se, dopo lo scambio, i crediti della rosa supererebbero il budget.
//    Mostrato anche nella pagina "Svincolati" (mr_analisi_svincolati).
//  - Ogni operazione e' salvata in NEW_MERCATO_TRANSAZIONI.
//  - Tempo limite per fantallenatore (MERCATO_TEMPO_LIMITE_ORE): scaduto,
//    si inviano solleciti ogni MERCATO_SOLLECITO_ORE (la squadra NON viene
//    saltata automaticamente).
//  - Email a tutti: apertura sessione + prossima squadra chiamata, ogni
//    cambio turno, riepilogo a fine sessione.
//  - Il turno di una squadra si chiude SOLO alla conferma dell'operazione
//    (o al "passa"): ne' il tempo limite ne' il cron lo chiudono.
//
// mr_tick() e' idempotente: apre/chiude le sessioni e invia i solleciti.
// Viene richiamata dalla chiusura giornata e da mercato.php (GET); il cron
// cron_mercato.php la usa SOLO per i solleciti.
//
// Va incluso DOPO connect.php (usa query_one / query_all).
// ============================================================

require_once __DIR__ . "/DashboardSquadra.php";
require_once __DIR__ . "/StatoGiornata.php";
require_once __DIR__ . "/RosaStorico.php";
require_once __DIR__ . "/ListaGiocatori.php";   // lg_fuori_lista: giocatori non piu' in lista, non acquistabili
require_once __DIR__ . "/../mailer.php";

const MR_FINESTRA_1       = 1;
const MR_SESSIONI_FINESTRA_1 = 4;

const MR_PARAM_GIORNATA   = "MERCATO_GIORNATA_INIZIO";
const MR_PARAM_TEMPO      = "MERCATO_TEMPO_LIMITE_ORE";
const MR_PARAM_SOLLECITO  = "MERCATO_SOLLECITO_ORE";
const MR_PARAM_BUDGET     = "MERCATO_BUDGET_CREDITI";   // budget crediti di ogni squadra (rosa + mercato)
const MR_BUDGET_DEFAULT   = 470;
const MR_PARAM_PREZZI     = [
    1 => "MERCATO_PREZZO_PORTIERE",
    2 => "MERCATO_PREZZO_DIFENSORE",
    3 => "MERCATO_PREZZO_CENTROCAMPISTA",
    4 => "MERCATO_PREZZO_ATTACCANTE",
];
const MR_PREZZI_DEFAULT   = [1 => 5, 2 => 5, 3 => 10, 4 => 20];
const MR_RUOLI            = [1 => "Portiere", 2 => "Difensore", 3 => "Centrocampista", 4 => "Attaccante"];

/** Eccezione con codice HTTP, per gli errori di validazione delle operazioni. */
class MercatoErrore extends Exception
{
    public int $http;
    public function __construct(string $msg, int $http = 400) { parent::__construct($msg); $this->http = $http; }
}

// ------------------------------------------------------------
// Configurazione
// ------------------------------------------------------------
function mr_param(int $stagione, string $codice): ?string
{
    $c = addslashes($codice);
    $r = query_one("SELECT valore FROM NEW_PARAMETRI_STAGIONE WHERE stagione = $stagione AND codice = '$c'");
    if (!$r) return null;
    $v = trim((string) $r["valore"]);
    return $v === "" ? null : $v;
}

function mr_config(int $stagione): array
{
    $g = mr_param($stagione, MR_PARAM_GIORNATA);
    $prezzi = [];
    foreach (MR_PARAM_PREZZI as $ruolo => $codice) {
        $v = mr_param($stagione, $codice);
        $prezzi[$ruolo] = ($v !== null && ctype_digit($v)) ? (int) $v : MR_PREZZI_DEFAULT[$ruolo];
    }
    $t = mr_param($stagione, MR_PARAM_TEMPO);
    $s = mr_param($stagione, MR_PARAM_SOLLECITO);
    $b = mr_param($stagione, MR_PARAM_BUDGET);
    return [
        "budget"          => ($b !== null && ctype_digit($b)) ? (int) $b : MR_BUDGET_DEFAULT,
        "giornata_inizio" => ($g !== null && ctype_digit($g) && (int) $g >= 1) ? (int) $g : null,
        "prezzi"          => $prezzi,
        "tempo_limite_ore" => ($t !== null && ctype_digit($t) && (int) $t >= 1) ? (int) $t : 24,
        "sollecito_ore"   => ($s !== null && ctype_digit($s) && (int) $s >= 1) ? (int) $s : 6,
    ];
}

// ------------------------------------------------------------
// Utilita'
// ------------------------------------------------------------
function mr_now(): string { return date("Y-m-d H:i:s"); }

function mr_esc(string $s): string { global $conn; return mysqli_real_escape_string($conn, $s); }

function mr_nome_squadra(int $stagione, int $id): string
{
    $r = query_one("SELECT nome FROM NEW_SQUADRE WHERE stagione = $stagione AND id = $id");
    return $r ? (string) $r["nome"] : "Squadra $id";
}

function mr_nomi_squadre(int $stagione): array
{
    $out = [];
    foreach (query_all("SELECT s.id, s.nome, a.descrizione AS allenatore
                        FROM NEW_SQUADRE s
                        LEFT JOIN NEW_ALLENATORI a ON a.id_squadra = s.id AND a.stagione = s.stagione
                        WHERE s.stagione = $stagione") as $r) {
        $out[(int) $r["id"]] = ["nome" => (string) $r["nome"], "allenatore" => (string) ($r["allenatore"] ?? "")];
    }
    return $out;
}

/** Sessione terminata? (giornata G0+k iniziata o chiusa) */
function mr_sessione_terminata(int $stagione, int $g0, int $k): bool
{
    $gFine = $g0 + $k;
    if (sg_giornata_chiusa($stagione, $gFine)) return true;
    $inizio = mr_inizio_giornata_ts($stagione, $gFine);
    return $inizio !== null && time() >= $inizio;
}

function mr_inizio_giornata_ts(int $stagione, int $giornata): ?int
{
    [, $inizio] = ds_inizio_giornata($stagione, $giornata);
    if ($inizio === null) return null;
    $ts = strtotime($inizio);
    return $ts === false ? null : $ts;
}

// ------------------------------------------------------------
// Email
// ------------------------------------------------------------
/** Invia la stessa email a tutti i fantallenatori della stagione. Ritorna [inviate, fallite]. */
function mr_mail_tutti(int $stagione, string $oggetto, string $corpo): array
{
    $ok = 0; $ko = 0; $viste = [];
    foreach (query_all("SELECT email FROM NEW_ALLENATORI WHERE stagione = $stagione") as $r) {
        $e = strtolower(trim((string) $r["email"]));
        if ($e === "" || isset($viste[$e])) continue;
        $viste[$e] = true;
        $esito = invia_email($e, $oggetto, $corpo);
        if ($esito["ok"]) $ok++; else $ko++;
    }
    return [$ok, $ko];
}

function mr_mail_squadra(int $stagione, int $idSquadra, string $oggetto, string $corpo): array
{
    $r = query_one("SELECT email FROM NEW_ALLENATORI WHERE stagione = $stagione AND id_squadra = $idSquadra LIMIT 1");
    return invia_email($r["email"] ?? "", $oggetto, $corpo);
}

function mr_scadenza_turno(array $cfg, ?string $turnoInizio): ?string
{
    if ($turnoInizio === null) return null;
    $ts = strtotime($turnoInizio);
    return $ts === false ? null : date("d/m/Y H:i", $ts + $cfg["tempo_limite_ore"] * 3600);
}

function mr_mail_turno(int $stagione, int $finestra, int $sessione, ?string $esitoPrecedente, bool $apertura): void
{
    $cfg   = mr_config($stagione);
    $nomi  = mr_nomi_squadre($stagione);
    $turno = mr_turno_corrente($stagione, $finestra, $sessione);

    $righe = [];
    if ($apertura) {
        $righe[] = "Si e' aperta la sessione $sessione di " . MR_SESSIONI_FINESTRA_1 . " della prima finestra del Mercato di riparazione.";
    } elseif ($esitoPrecedente !== null) {
        $righe[] = $esitoPrecedente;
    }
    if ($turno) {
        $n = $nomi[(int) $turno["id_squadra"]] ?? ["nome" => "Squadra " . $turno["id_squadra"], "allenatore" => ""];
        $righe[] = "";
        $righe[] = "Prossima squadra chiamata ad agire: " . $n["nome"] . ($n["allenatore"] !== "" ? " (" . $n["allenatore"] . ")" : "");
        $righe[] = "Tempo limite: entro il " . mr_scadenza_turno($cfg, $turno["turno_inizio"]) . " (" . $cfg["tempo_limite_ore"] . " ore).";
        $oggetto = "Mercato di riparazione - sessione $sessione: tocca a " . $n["nome"];
    } else {
        $righe[] = "";
        $righe[] = "Tutte le squadre hanno agito: la sessione $sessione e' completata.";
        $oggetto = "Mercato di riparazione - sessione $sessione completata";
    }
    mr_mail_tutti($stagione, $oggetto, implode("\n", $righe) . "\n");
}

function mr_mail_riepilogo(int $stagione, int $finestra, int $sessione): void
{
    $nomi = mr_nomi_squadre($stagione);
    $righe = ["Riepilogo della sessione $sessione di " . MR_SESSIONI_FINESTRA_1 . " - Mercato di riparazione (prima finestra).", ""];
    $tr = query_all("SELECT * FROM NEW_MERCATO_TRANSAZIONI
                     WHERE stagione = $stagione AND finestra = $finestra AND sessione = $sessione ORDER BY id");
    $nOp = 0;
    foreach ($tr as $t) {
        $nome = $nomi[(int) $t["id_squadra"]]["nome"] ?? ("Squadra " . $t["id_squadra"]);
        if ($t["tipo"] === "PASSO") { $righe[] = "- $nome: ha passato"; continue; }
        $nOp++;
        $righe[] = "- $nome: acquista {$t['giocatore_acquistato']} ({$t['crediti_acquisto']} cr.), cede {$t['giocatore_ceduto']} (recupera {$t['crediti_recuperati']} cr.)";
    }
    $nonAgito = query_all("SELECT id_squadra FROM NEW_MERCATO_ORDINE
                           WHERE stagione = $stagione AND finestra = $finestra AND sessione = $sessione AND stato = 'ATTESA'
                           ORDER BY posizione");
    foreach ($nonAgito as $o) {
        $righe[] = "- " . ($nomi[(int) $o["id_squadra"]]["nome"] ?? ("Squadra " . $o["id_squadra"])) . ": non ha operato";
    }
    $righe[] = "";
    $righe[] = "Operazioni effettuate: $nOp.";
    mr_mail_tutti($stagione, "Mercato di riparazione - riepilogo sessione $sessione", implode("\n", $righe) . "\n");
}

// ------------------------------------------------------------
// Stato sessione / turni
// ------------------------------------------------------------
function mr_sessione_aperta(int $stagione, int $finestra): ?array
{
    return query_one("SELECT * FROM NEW_MERCATO_SESSIONI
                      WHERE stagione = $stagione AND finestra = $finestra AND stato = 'APERTA'
                      ORDER BY sessione DESC LIMIT 1") ?: null;
}

function mr_turno_corrente(int $stagione, int $finestra, int $sessione): ?array
{
    return query_one("SELECT * FROM NEW_MERCATO_ORDINE
                      WHERE stagione = $stagione AND finestra = $finestra AND sessione = $sessione AND stato = 'ATTESA'
                      ORDER BY posizione LIMIT 1") ?: null;
}

/** Avvia il turno della prima squadra in attesa. Ritorna l'id squadra o null. */
function mr_avvia_turno(int $stagione, int $finestra, int $sessione): ?int
{
    global $conn;
    $t = mr_turno_corrente($stagione, $finestra, $sessione);
    if (!$t) return null;
    $now = mr_now();
    mysqli_query($conn, "UPDATE NEW_MERCATO_ORDINE SET turno_inizio = '$now', solleciti = 0, ultimo_sollecito = NULL
                         WHERE stagione = $stagione AND finestra = $finestra AND sessione = $sessione
                           AND posizione = " . (int) $t["posizione"]);
    return (int) $t["id_squadra"];
}

/** Salva la classifica del campionato (se non gia' salvata) e la restituisce in ordine di classifica. */
function mr_classifica_salvata(int $stagione, int $finestra): array
{
    global $conn;
    $esiste = query_one("SELECT COUNT(*) AS n FROM NEW_MERCATO_CLASSIFICA WHERE stagione = $stagione AND finestra = $finestra");
    if ((int) $esiste["n"] === 0) {
        $rows = query_all("SELECT id_squadra, punti, golf, gols FROM NEW_GENERALE
                           WHERE stagione = $stagione ORDER BY punti DESC, golf DESC, gols DESC, id_squadra ASC");
        $pos = 1;
        foreach ($rows as $r) {
            mysqli_query($conn, "INSERT INTO NEW_MERCATO_CLASSIFICA (stagione, finestra, posizione, id_squadra, punti, golf, gols)
                                 VALUES ($stagione, $finestra, $pos, " . (int) $r["id_squadra"] . ", " . (int) $r["punti"] . ", "
                                 . (int) $r["golf"] . ", " . (int) $r["gols"] . ")");
            $pos++;
        }
    }
    return query_all("SELECT c.posizione, c.id_squadra, c.punti, c.golf, c.gols, s.nome
                      FROM NEW_MERCATO_CLASSIFICA c
                      LEFT JOIN NEW_SQUADRE s ON s.id = c.id_squadra AND s.stagione = c.stagione
                      WHERE c.stagione = $stagione AND c.finestra = $finestra ORDER BY c.posizione");
}

/** Ordine di chiamata della sessione k: classifica invertita, ruotata di (k-1) posti. */
function mr_ordine_sessione(array $classifica, int $k): array
{
    $ids = array_map(fn($r) => (int) $r["id_squadra"], array_reverse($classifica));
    $n = count($ids);
    if ($n === 0) return [];
    $shift = ($k - 1) % $n;
    return array_merge(array_slice($ids, $shift), array_slice($ids, 0, $shift));
}

function mr_apri_sessione(int $stagione, int $finestra, int $k, int $gApertura): void
{
    global $conn;
    $classifica = mr_classifica_salvata($stagione, $finestra);
    if (empty($classifica)) throw new MercatoErrore("Classifica del campionato non disponibile", 500);
    $now = mr_now();
    mysqli_query($conn, "INSERT INTO NEW_MERCATO_SESSIONI (stagione, finestra, sessione, giornata_apertura, stato, aperta_il)
                         VALUES ($stagione, $finestra, $k, $gApertura, 'APERTA', '$now')");
    $pos = 1;
    foreach (mr_ordine_sessione($classifica, $k) as $id) {
        mysqli_query($conn, "INSERT INTO NEW_MERCATO_ORDINE (stagione, finestra, sessione, posizione, id_squadra, stato)
                             VALUES ($stagione, $finestra, $k, $pos, $id, 'ATTESA')");
        $pos++;
    }
    mr_avvia_turno($stagione, $finestra, $k);
    mr_mail_turno($stagione, $finestra, $k, null, true);
}

function mr_chiudi_sessione(int $stagione, int $finestra, int $k): void
{
    global $conn;
    $now = mr_now();
    mysqli_query($conn, "UPDATE NEW_MERCATO_SESSIONI SET stato = 'CHIUSA', chiusa_il = '$now'
                         WHERE stagione = $stagione AND finestra = $finestra AND sessione = $k");
    mr_mail_riepilogo($stagione, $finestra, $k);
    mysqli_query($conn, "UPDATE NEW_MERCATO_SESSIONI SET riepilogo_inviato = 1
                         WHERE stagione = $stagione AND finestra = $finestra AND sessione = $k");
}

function mr_lock(int $stagione, int $timeout = 0): bool
{
    global $conn;
    $r = mysqli_query($conn, "SELECT GET_LOCK('fantamazzone_mercato_$stagione', $timeout) AS l");
    $row = $r ? mysqli_fetch_assoc($r) : null;
    return $row && (int) $row["l"] === 1;
}

function mr_unlock(int $stagione): void
{
    global $conn;
    mysqli_query($conn, "SELECT RELEASE_LOCK('fantamazzone_mercato_$stagione')");
}

/**
 * Apre/chiude le sessioni e invia i solleciti. Idempotente.
 * Il TURNO non viene mai chiuso qui: si chiude solo quando l'utente conferma
 * l'operazione (mr_acquista), passa (mr_passa) o l'admin salta la squadra.
 * Con $soloSolleciti = true (cron) non si aprono ne' si chiudono sessioni.
 * Ritorna un rapporto { attivo, aperte, chiuse, solleciti }.
 * $lockGiaPreso = true se il chiamante ha gia' il lock del mercato.
 */
function mr_tick(int $stagione, int $finestra = MR_FINESTRA_1, bool $lockGiaPreso = false, bool $soloSolleciti = false): array
{
    global $conn;
    $rep = ["attivo" => false, "aperte" => [], "chiuse" => [], "solleciti" => 0];
    if ($stagione !== sg_ultima_stagione()) return $rep;       // stagioni storiche: nulla da fare
    $cfg = mr_config($stagione);
    if ($cfg["giornata_inizio"] === null) return $rep;
    $rep["attivo"] = true;
    $g0 = $cfg["giornata_inizio"];

    if (!$lockGiaPreso && !mr_lock($stagione, 0)) return $rep;  // un altro processo se ne sta occupando
    try {
        // 1. Chiusura sessioni terminate (non eseguita dal cron: $soloSolleciti)
        foreach ($soloSolleciti ? [] : query_all("SELECT sessione FROM NEW_MERCATO_SESSIONI
                            WHERE stagione = $stagione AND finestra = $finestra AND stato = 'APERTA'") as $s) {
            $k = (int) $s["sessione"];
            if (mr_sessione_terminata($stagione, $g0, $k)) {
                mr_chiudi_sessione($stagione, $finestra, $k);
                $rep["chiuse"][] = $k;
            }
        }
        // 2. Apertura nuove sessioni
        for ($k = 1; !$soloSolleciti && $k <= MR_SESSIONI_FINESTRA_1; $k++) {
            $gAp = $g0 + $k - 1;
            $esiste = query_one("SELECT COUNT(*) AS n FROM NEW_MERCATO_SESSIONI
                                 WHERE stagione = $stagione AND finestra = $finestra AND sessione = $k");
            if ((int) $esiste["n"] > 0) continue;
            if (!sg_giornata_chiusa($stagione, $gAp)) break;     // le successive dipendono da questa
            if (mr_sessione_terminata($stagione, $g0, $k)) continue; // finestra di tempo gia' passata
            mr_apri_sessione($stagione, $finestra, $k, $gAp);
            $rep["aperte"][] = $k;
        }
        // 3. Solleciti
        $aperta = mr_sessione_aperta($stagione, $finestra);
        // Nessun sollecito se la sessione e' ormai terminata (verra' chiusa al prossimo accesso)
        if ($aperta && !mr_sessione_terminata($stagione, $g0, (int) $aperta["sessione"])) {
            $turno = mr_turno_corrente($stagione, $finestra, (int) $aperta["sessione"]);
            if ($turno && $turno["turno_inizio"] !== null) {
                $scad = strtotime($turno["turno_inizio"]) + $cfg["tempo_limite_ore"] * 3600;
                $ultimo = $turno["ultimo_sollecito"] !== null ? strtotime($turno["ultimo_sollecito"]) : null;
                $prossimo = $ultimo === null ? $scad : $ultimo + $cfg["sollecito_ore"] * 3600;
                if (time() >= $prossimo) {
                    $idSq = (int) $turno["id_squadra"];
                    $nome = mr_nome_squadra($stagione, $idSq);
                    $corpo = "Il tuo tempo limite per agire nella sessione " . $aperta["sessione"]
                           . " del Mercato di riparazione e' scaduto il " . date("d/m/Y H:i", $scad) . ".\n"
                           . "Gli altri fantallenatori sono in attesa: entra in FantaMazzone e completa la tua operazione oppure passa il turno.\n";
                    mr_mail_squadra($stagione, $idSq, "Mercato di riparazione - sollecito per $nome", $corpo);
                    mysqli_query($conn, "UPDATE NEW_MERCATO_ORDINE SET solleciti = solleciti + 1, ultimo_sollecito = '" . mr_now() . "'
                                         WHERE stagione = $stagione AND finestra = $finestra
                                           AND sessione = " . (int) $aperta["sessione"] . " AND posizione = " . (int) $turno["posizione"]);
                    $rep["solleciti"]++;
                }
            }
        }
    } finally {
        if (!$lockGiaPreso) mr_unlock($stagione);
    }
    return $rep;
}

// ------------------------------------------------------------
// Operazioni
// ------------------------------------------------------------
function mr_verifica_turno(int $stagione, int $finestra, int $idSquadra): array
{
    $sess = mr_sessione_aperta($stagione, $finestra);
    if (!$sess) throw new MercatoErrore("Nessuna sessione di mercato aperta in questo momento", 409);
    $turno = mr_turno_corrente($stagione, $finestra, (int) $sess["sessione"]);
    if (!$turno) throw new MercatoErrore("Tutte le squadre hanno gia' agito in questa sessione", 409);
    if ((int) $turno["id_squadra"] !== $idSquadra) {
        throw new MercatoErrore("Non e' il turno di questa squadra: e' chiamata " . mr_nome_squadra($stagione, (int) $turno["id_squadra"]), 403);
    }
    return [$sess, $turno];
}

/**
 * Giocatori NON acquistabili per una squadra, per effetto delle cessioni di mercato:
 *  - quelli da lei stessa ceduti in qualunque sessione della finestra;
 *  - quelli ceduti da un'altra squadra nella sessione indicata ($sessione).
 * Le altre squadre possono acquistare un giocatore ceduto solo dalle sessioni successive.
 * Ritorna [id_giocatore => true].
 */
function mr_non_acquistabili(int $stagione, int $finestra, ?int $idSquadra, ?int $sessione): array
{
    $cond = [];
    if ($idSquadra)           $cond[] = "id_squadra = $idSquadra";
    if ($sessione !== null)   $cond[] = "sessione = $sessione";
    if (!$cond) return [];
    $out = [];
    foreach (query_all("SELECT id_giocatore_ceduto FROM NEW_MERCATO_TRANSAZIONI
                        WHERE stagione = $stagione AND finestra = $finestra AND tipo = 'SCAMBIO'
                          AND (" . implode(" OR ", $cond) . ")") as $r) {
        $out[(int) $r["id_giocatore_ceduto"]] = true;
    }
    return $out;
}

function mr_acquista(int $stagione, int $finestra, int $idSquadra, int $idAcq, int $idCed): array
{
    global $conn;
    if ($stagione !== sg_ultima_stagione()) throw new MercatoErrore("Il mercato e' disponibile solo per l'ultima stagione", 403);
    if (!mr_lock($stagione, 5)) throw new MercatoErrore("Un'altra operazione di mercato e' in corso: riprova tra qualche secondo", 409);
    try {
        mr_tick($stagione, $finestra, true);
        [$sess, $turno] = mr_verifica_turno($stagione, $finestra, $idSquadra);
        $k = (int) $sess["sessione"];
        $cfg = mr_config($stagione);

        $acq = query_one("SELECT id, descrizione, ruolo, nazione FROM NEW_GIOCATORI_SVINCOLATI WHERE stagione = $stagione AND id = $idAcq");
        if (!$acq) throw new MercatoErrore("Il giocatore da acquistare non e' tra gli svincolati", 400);
        if (isset(lg_fuori_lista($stagione)[$idAcq])) {
            throw new MercatoErrore("Il giocatore non e' piu' in lista: non e' acquistabile", 400);
        }
        $ced = query_one("SELECT id, descrizione, ruolo, nazione, crediti FROM NEW_GIOCATORI
                          WHERE stagione = $stagione AND id = $idCed AND squadra = $idSquadra");
        if (!$ced) throw new MercatoErrore("Il giocatore da cedere non fa parte della tua rosa", 400);
        if ((int) $acq["ruolo"] !== (int) $ced["ruolo"]) {
            throw new MercatoErrore("Il giocatore ceduto deve avere lo stesso ruolo di quello acquistato ("
                . (MR_RUOLI[(int) $acq["ruolo"]] ?? "?") . ")", 400);
        }
        $ruolo = (int) $acq["ruolo"];

        // 1) squadra cedente: mai riacquistabile nella finestra
        if (isset(mr_non_acquistabili($stagione, $finestra, $idSquadra, null)[$idAcq])) {
            throw new MercatoErrore("Hai ceduto questo giocatore nel mercato di riparazione: non puoi riacquistarlo", 400);
        }
        // 2) altre squadre: non acquistabile nella stessa sessione della cessione
        if (isset(mr_non_acquistabili($stagione, $finestra, null, $k)[$idAcq])) {
            throw new MercatoErrore("Il giocatore e' stato ceduto in questa sessione da un'altra squadra: non e' acquistabile in questa sessione", 400);
        }

        $prezzo = (int) $cfg["prezzi"][$ruolo];
        $recuperati = (int) $ced["crediti"];

        // Budget vincolante: dopo l'operazione i crediti spesi per la rosa non devono superare il budget
        $bud = mr_budget_squadra($stagione, $finestra, $idSquadra);
        $residuoDopo = $bud["residuo"] + $recuperati - $prezzo;
        if ($residuoDopo < 0) {
            throw new MercatoErrore("Budget insufficiente: acquisto a $prezzo crediti, cedendo {$ced['descrizione']} ne recuperi $recuperati, "
                . "ma il tuo residuo e' " . $bud["residuo"] . " su " . $bud["totale"] . " (mancano " . (-$residuoDopo) . " crediti). "
                . "Scegli un giocatore da cedere pagato di piu'.", 400);
        }
        $nomeAcq = mr_esc((string) $acq["descrizione"]);
        $nazAcq  = mr_esc((string) $acq["nazione"]);
        $nomeCed = mr_esc((string) $ced["descrizione"]);
        $nazCed  = mr_esc((string) $ced["nazione"]);

        // Tabelle MyISAM (NEW_GIOCATORI): nessun rollback, quindi ogni passo e' verificato
        // e in caso di errore si ripristina quanto gia' fatto.
        $fatti = [];
        $annulla = function () use ($conn, &$fatti, $stagione, $idAcq, $idCed, $idSquadra, $acq, $ced, $nomeAcq, $nazAcq, $nomeCed, $nazCed) {
            foreach (array_reverse($fatti) as $f) {
                if ($f === "del_svinc")  mysqli_query($conn, "INSERT INTO NEW_GIOCATORI_SVINCOLATI (id, stagione, descrizione, ruolo, nazione) VALUES ($idAcq, $stagione, '$nomeAcq', " . (int) $acq["ruolo"] . ", '$nazAcq')");
                if ($f === "ins_rosa")   mysqli_query($conn, "DELETE FROM NEW_GIOCATORI WHERE stagione = $stagione AND id = $idAcq");
                if ($f === "del_rosa")   mysqli_query($conn, "INSERT INTO NEW_GIOCATORI (id, stagione, descrizione, squadra, flag, ruolo, nazione, crediti) VALUES ($idCed, $stagione, '$nomeCed', $idSquadra, 0, " . (int) $ced["ruolo"] . ", '$nazCed', " . (int) $ced["crediti"] . ")");
                if ($f === "ins_svinc")  mysqli_query($conn, "DELETE FROM NEW_GIOCATORI_SVINCOLATI WHERE stagione = $stagione AND id = $idCed");
            }
        };
        $passo = function (string $nome, string $sql) use ($conn, &$fatti, $annulla) {
            $ok = mysqli_query($conn, $sql);
            if (!$ok || mysqli_affected_rows($conn) < 1) {
                $annulla();
                throw new MercatoErrore("Operazione non riuscita (passo $nome): nessuna modifica applicata", 500);
            }
            $fatti[] = $nome;
        };
        $passo("del_svinc", "DELETE FROM NEW_GIOCATORI_SVINCOLATI WHERE stagione = $stagione AND id = $idAcq");
        $passo("ins_rosa",  "INSERT INTO NEW_GIOCATORI (id, stagione, descrizione, squadra, flag, ruolo, nazione, crediti)
                             VALUES ($idAcq, $stagione, '$nomeAcq', $idSquadra, 0, $ruolo, '$nazAcq', $prezzo)");
        $passo("del_rosa",  "DELETE FROM NEW_GIOCATORI WHERE stagione = $stagione AND id = $idCed AND squadra = $idSquadra");
        $passo("ins_svinc", "INSERT INTO NEW_GIOCATORI_SVINCOLATI (id, stagione, descrizione, ruolo, nazione)
                             VALUES ($idCed, $stagione, '$nomeCed', $ruolo, '$nazCed')");

        // Il giocatore ceduto esce dalle formazioni (campionato e Champions) delle giornate non ancora chiuse
        $ult = query_one("SELECT COALESCE(MAX(giornata), 0) AS g FROM NEW_CALENDARIO_CK WHERE stagione = $stagione AND ck_giocata = 'S'");
        $gUlt = (int) $ult["g"];
        // Storico rosa: il ceduto resta nella rosa di $idSquadra fino a $gUlt, l'acquistato
        // vi entra dalla giornata successiva (le rose cambiano solo durante il mercato)
        rs_registra_cessione($stagione, $idSquadra, $idCed, $gUlt);
        rs_registra_acquisto($stagione, $idSquadra, $idAcq, $gUlt);
        foreach (["NEW_FORMAZIONI", "NEW_FORMAZIONI_CHAMP"] as $tab) {
            mysqli_query($conn, "DELETE FROM $tab WHERE STAGIONE = $stagione AND ID_SQUADRA = $idSquadra
                                 AND ID_GIOCATORE = $idCed AND GIORNATA > $gUlt");
        }
        mysqli_query($conn, "DELETE FROM NEW_RIGORISTI_CHAMP WHERE STAGIONE = $stagione AND ID_SQUADRA = $idSquadra
                             AND ID_GIOCATORE = $idCed AND GIORNATA > $gUlt");

        $now = mr_now();
        mysqli_query($conn, "INSERT INTO NEW_MERCATO_TRANSAZIONI
            (stagione, finestra, sessione, id_squadra, tipo, id_giocatore_acquistato, giocatore_acquistato, ruolo,
             crediti_acquisto, id_giocatore_ceduto, giocatore_ceduto, crediti_recuperati, creato_il)
            VALUES ($stagione, $finestra, $k, $idSquadra, 'SCAMBIO', $idAcq, '$nomeAcq', $ruolo,
                    $prezzo, $idCed, '$nomeCed', $recuperati, '$now')");
        mysqli_query($conn, "UPDATE NEW_MERCATO_ORDINE SET stato = 'FATTO'
                             WHERE stagione = $stagione AND finestra = $finestra AND sessione = $k
                               AND posizione = " . (int) $turno["posizione"]);

        mr_avvia_turno($stagione, $finestra, $k);
        $nomeSq = mr_nome_squadra($stagione, $idSquadra);
        mr_mail_turno($stagione, $finestra, $k,
            "$nomeSq ha acquistato {$acq['descrizione']} ($prezzo crediti) cedendo {$ced['descrizione']} (recupera $recuperati crediti).", false);

        return ["ok" => true, "sessione" => $k, "prezzo" => $prezzo, "recuperati" => $recuperati, "saldo" => $prezzo - $recuperati];
    } finally {
        mr_unlock($stagione);
    }
}

function mr_passa(int $stagione, int $finestra, int $idSquadra, bool $perConto = false): array
{
    global $conn;
    if ($stagione !== sg_ultima_stagione()) throw new MercatoErrore("Il mercato e' disponibile solo per l'ultima stagione", 403);
    if (!mr_lock($stagione, 5)) throw new MercatoErrore("Un'altra operazione di mercato e' in corso: riprova tra qualche secondo", 409);
    try {
        mr_tick($stagione, $finestra, true);
        [$sess, $turno] = mr_verifica_turno($stagione, $finestra, $idSquadra);
        $k = (int) $sess["sessione"];
        $now = mr_now();
        mysqli_query($conn, "INSERT INTO NEW_MERCATO_TRANSAZIONI
            (stagione, finestra, sessione, id_squadra, tipo, crediti_acquisto, crediti_recuperati, creato_il)
            VALUES ($stagione, $finestra, $k, $idSquadra, 'PASSO', 0, 0, '$now')");
        mysqli_query($conn, "UPDATE NEW_MERCATO_ORDINE SET stato = 'PASSATO'
                             WHERE stagione = $stagione AND finestra = $finestra AND sessione = $k
                               AND posizione = " . (int) $turno["posizione"]);
        mr_avvia_turno($stagione, $finestra, $k);
        $nomeSq = mr_nome_squadra($stagione, $idSquadra);
        mr_mail_turno($stagione, $finestra, $k, $perConto ? "$nomeSq e' stata saltata dall'amministratore." : "$nomeSq ha passato il turno.", false);
        return ["ok" => true, "sessione" => $k];
    } finally {
        mr_unlock($stagione);
    }
}

// ------------------------------------------------------------
// Lettura
// ------------------------------------------------------------
function mr_stato(int $stagione, int $finestra, ?int $idRichiedente): array
{
    $cfg  = mr_config($stagione);
    $nomi = mr_nomi_squadre($stagione);
    $ultima = $stagione === sg_ultima_stagione();
    $out = [
        "stagione" => $stagione, "finestra" => $finestra,
        "attivo" => $cfg["giornata_inizio"] !== null,
        "ultima_stagione" => $ultima,
        "giornata_inizio" => $cfg["giornata_inizio"],
        "prezzi" => $cfg["prezzi"],
        "budget" => $cfg["budget"],
        "tempo_limite_ore" => $cfg["tempo_limite_ore"],
        "budget_squadra" => $idRichiedente !== null ? mr_budget_squadra($stagione, $finestra, $idRichiedente) : null,
        "sessioni_totali" => MR_SESSIONI_FINESTRA_1,
        "sessione_corrente" => null, "ordine" => [], "turno" => null,
        "tuo_turno" => false, "sessioni" => [], "classifica" => [],
        "prossima_apertura" => null,
    ];
    if ($cfg["giornata_inizio"] === null) return $out;
    $g0 = $cfg["giornata_inizio"];

    $righe = [];
    foreach (query_all("SELECT * FROM NEW_MERCATO_SESSIONI WHERE stagione = $stagione AND finestra = $finestra ORDER BY sessione") as $s) {
        $righe[(int) $s["sessione"]] = $s;
    }
    for ($k = 1; $k <= MR_SESSIONI_FINESTRA_1; $k++) {
        $s = $righe[$k] ?? null;
        $out["sessioni"][] = [
            "sessione" => $k,
            "stato" => $s ? $s["stato"] : "DA_APRIRE",
            "giornata_apertura" => $g0 + $k - 1,
            "aperta_il" => $s["aperta_il"] ?? null,
            "chiusa_il" => $s["chiusa_il"] ?? null,
        ];
        if (!$s && $out["prossima_apertura"] === null) $out["prossima_apertura"] = $g0 + $k - 1;
    }
    $out["classifica"] = array_map(fn($r) => [
        "posizione" => (int) $r["posizione"], "id_squadra" => (int) $r["id_squadra"],
        "nome" => $r["nome"], "punti" => (int) $r["punti"],
    ], query_all("SELECT c.posizione, c.id_squadra, c.punti, s.nome FROM NEW_MERCATO_CLASSIFICA c
                  LEFT JOIN NEW_SQUADRE s ON s.id = c.id_squadra AND s.stagione = c.stagione
                  WHERE c.stagione = $stagione AND c.finestra = $finestra ORDER BY c.posizione"));

    // Sessione da mostrare: quella aperta, altrimenti l'ultima chiusa
    $mostra = mr_sessione_aperta($stagione, $finestra);
    if (!$mostra && !empty($righe)) $mostra = $righe[max(array_keys($righe))];
    if (!$mostra) return $out;

    $k = (int) $mostra["sessione"];
    $out["sessione_corrente"] = ["sessione" => $k, "stato" => $mostra["stato"], "aperta_il" => $mostra["aperta_il"], "chiusa_il" => $mostra["chiusa_il"]];
    $turno = $mostra["stato"] === "APERTA" ? mr_turno_corrente($stagione, $finestra, $k) : null;
    foreach (query_all("SELECT * FROM NEW_MERCATO_ORDINE WHERE stagione = $stagione AND finestra = $finestra AND sessione = $k ORDER BY posizione") as $o) {
        $id = (int) $o["id_squadra"];
        $out["ordine"][] = [
            "posizione" => (int) $o["posizione"], "id_squadra" => $id,
            "nome" => $nomi[$id]["nome"] ?? "Squadra $id", "allenatore" => $nomi[$id]["allenatore"] ?? "",
            "stato" => $o["stato"], "solleciti" => (int) $o["solleciti"],
            "in_turno" => $turno && (int) $turno["posizione"] === (int) $o["posizione"],
        ];
    }
    if ($turno) {
        $id = (int) $turno["id_squadra"];
        $out["turno"] = [
            "id_squadra" => $id, "nome" => $nomi[$id]["nome"] ?? "Squadra $id",
            "turno_inizio" => $turno["turno_inizio"],
            "scadenza" => $turno["turno_inizio"] ? date("Y-m-d H:i:s", strtotime($turno["turno_inizio"]) + $cfg["tempo_limite_ore"] * 3600) : null,
            "scaduto" => $turno["turno_inizio"] ? time() >= strtotime($turno["turno_inizio"]) + $cfg["tempo_limite_ore"] * 3600 : false,
        ];
        $out["tuo_turno"] = $idRichiedente !== null && $idRichiedente === $id;
    }
    return $out;
}

function mr_svincolati(int $stagione, int $finestra, ?int $ruolo, string $q, ?int $idRichiedente = null): array
{
    $w = "stagione = $stagione";
    if ($ruolo !== null) $w .= " AND ruolo = $ruolo";
    if ($q !== "") $w .= " AND descrizione LIKE '%" . mr_esc($q) . "%'";
    // Non acquistabili: ceduti dalla squadra richiedente (intera finestra) e ceduti da altre squadre nella sessione aperta
    $sessAperta = mr_sessione_aperta($stagione, $finestra);
    $ceduti = mr_non_acquistabili($stagione, $finestra, $idRichiedente ?: null, $sessAperta ? (int) $sessAperta["sessione"] : null);
    $fuoriLista = lg_fuori_lista($stagione);   // non piu' nel listone: mai acquistabili
    $out = [];
    foreach (query_all("SELECT id, descrizione, ruolo, nazione FROM NEW_GIOCATORI_SVINCOLATI WHERE $w ORDER BY ruolo, descrizione") as $r) {
        $out[] = [
            "id" => (int) $r["id"], "descrizione" => $r["descrizione"], "ruolo" => (int) $r["ruolo"],
            "nazione" => $r["nazione"],
            "acquistabile" => !isset($ceduti[(int) $r["id"]]) && !isset($fuoriLista[(int) $r["id"]]),
            "fuori_lista" => isset($fuoriLista[(int) $r["id"]]),
        ];
    }
    return $out;
}

function mr_storico(int $stagione, int $finestra, ?int $sessione): array
{
    $w = "t.stagione = $stagione AND t.finestra = $finestra";
    if ($sessione !== null) $w .= " AND t.sessione = $sessione";
    return query_all("SELECT t.id, t.sessione, t.id_squadra, s.nome AS squadra, t.tipo,
                             t.giocatore_acquistato, t.ruolo, t.crediti_acquisto,
                             t.giocatore_ceduto, t.crediti_recuperati, t.creato_il
                      FROM NEW_MERCATO_TRANSAZIONI t
                      LEFT JOIN NEW_SQUADRE s ON s.id = t.id_squadra AND s.stagione = t.stagione
                      WHERE $w ORDER BY t.id DESC");
}


// ------------------------------------------------------------
// Budget di mercato
// ------------------------------------------------------------
/**
 * Budget di una squadra: totale (parametro), speso per la rosa, saldo degli scambi
 * di mercato, residuo e, per ruolo, il massimo recuperabile cedendo un giocatore
 * (i crediti con cui e' stato pagato tornano disponibili).
 */
function mr_budget_squadra(int $stagione, int $finestra, int $idSquadra): array
{
    $cfg = mr_config($stagione);
    $r = query_one("SELECT COALESCE(SUM(crediti), 0) AS speso, COUNT(*) AS n
                    FROM NEW_GIOCATORI WHERE stagione = $stagione AND squadra = $idSquadra");
    $speso = (int) ($r["speso"] ?? 0);
    $t = query_one("SELECT COALESCE(SUM(crediti_acquisto - crediti_recuperati), 0) AS saldo
                    FROM NEW_MERCATO_TRANSAZIONI
                    WHERE stagione = $stagione AND finestra = $finestra
                      AND id_squadra = $idSquadra AND tipo = 'SCAMBIO'");
    $saldoMercato = (int) ($t["saldo"] ?? 0);
    $maxCedibile = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
    foreach (query_all("SELECT ruolo, MAX(crediti) AS m FROM NEW_GIOCATORI
                        WHERE stagione = $stagione AND squadra = $idSquadra GROUP BY ruolo") as $m) {
        $maxCedibile[(int) $m["ruolo"]] = (int) $m["m"];
    }
    return [
        "id_squadra"      => $idSquadra,
        "nome"            => mr_nome_squadra($stagione, $idSquadra),
        "totale"          => $cfg["budget"],
        "speso"           => $speso,
        "speso_iniziale"  => $speso - $saldoMercato,
        "saldo_mercato"   => $saldoMercato,
        "residuo"         => $cfg["budget"] - $speso,
        "max_cedibile"    => $maxCedibile,
    ];
}

// ------------------------------------------------------------
// Analisi svincolati (pagina "Mercato > Svincolati")
// ------------------------------------------------------------
/** Squadra di Serie A di ogni giocatore: staging asta, poi l'ultima squadra nei voti (trasferimenti). */
function mr_squadre_serie_a(int $stagione): array
{
    $mappa = [];
    foreach (query_all("SELECT id_giocatore, squadra_serie_a AS squadra
                        FROM NEW_GIOCATORI_BASE_ASTA WHERE stagione = $stagione") as $r) {
        $mappa[(int) $r["id_giocatore"]] = trim((string) $r["squadra"]);
    }
    foreach (query_all("SELECT id_giocatore, squadra FROM NEW_VOTI_SERIE_A
                        WHERE stagione = $stagione ORDER BY giornata") as $r) {
        $mappa[(int) $r["id_giocatore"]] = trim((string) $r["squadra"]);
    }
    return $mappa;
}

/** Maiuscolo (con fallback se mbstring non e' disponibile), per confrontare nomi di squadre. */
function mr_maiuscolo(?string $s): string
{
    $s = trim((string) $s);
    return function_exists("mb_strtoupper") ? mb_strtoupper($s, "UTF-8") : strtoupper($s);
}

/** Prossimo incontro di ogni squadra di Serie A (chiave: nome maiuscolo) per la prossima fantagiornata. */
function mr_prossimi_incontri(int $stagione, int $giornataFanta): array
{
    [$gSerieA] = ds_inizio_giornata($stagione, $giornataFanta);
    $out = [];
    foreach (query_all("SELECT data_partita, ora_partita, squadra_casa, squadra_ospite
                        FROM NEW_CALENDARIO_SERIE_A WHERE stagione = $stagione AND giornata = $gSerieA") as $p) {
        $base = ["data" => $p["data_partita"], "giornata_serie_a" => $gSerieA];
        $out[mr_maiuscolo($p["squadra_casa"])]   = $base + ["avversaria" => $p["squadra_ospite"], "casa" => true];
        $out[mr_maiuscolo($p["squadra_ospite"])] = $base + ["avversaria" => $p["squadra_casa"],  "casa" => false];
    }
    return $out;
}

/**
 * Elenco completo degli svincolati con i dati per valutarne la bonta':
 * rendimento nelle giornate chiuse (da NEW_VOTI_SERIE_A, voti ufficiali Serie A),
 * forma recente, affidabilita', indice di valore, posizione nel ruolo, prezzo di
 * acquisto e sostenibilita' rispetto al budget residuo della squadra richiedente.
 *
 * Indice di valore = media del fantavoto "corretta" verso la media del ruolo:
 *   (somma fantavoti + K * media ruolo) / (presenze + K), K = 3.
 * Chi ha poche presenze viene quindi riportato verso la media: una sola partita
 * da 9 non supera chi rende 7 con continuita'.
 */
function mr_analisi_svincolati(int $stagione, int $finestra, ?int $idRichiedente): array
{
    $K = 3.0;
    $cfg = mr_config($stagione);

    // Bonus/malus della stagione (stessi del calcolo ufficiale dei punteggi)
    $bonus = []; $bonusOk = true;
    try {
        require_once __DIR__ . "/CalcolatoreVoti.php";
        require_once __DIR__ . "/RegoleCalcolo.php";
        global $conn;
        $bonus = caricaConfigurazioneCalcolo($conn, $stagione)["bonus"];
    } catch (Throwable $e) {
        $bonusOk = false;   // regole non configurate: si usa il solo voto base
    }

    // Giornate considerate: solo quelle chiuse (stagione corrente); storiche: tutte
    $chiuse = [];
    foreach (query_all("SELECT giornata FROM NEW_CALENDARIO_CK WHERE stagione = $stagione AND ck_giocata = 'S'") as $r) {
        $chiuse[(int) $r["giornata"]] = true;
    }
    $ultimaChiusa = $chiuse ? max(array_keys($chiuse)) : 0;

    // Svincolati
    $fuoriLista = lg_fuori_lista($stagione);   // non piu' nel listone: non acquistabili
    $svinc = [];
    foreach (query_all("SELECT id, descrizione, ruolo, nazione FROM NEW_GIOCATORI_SVINCOLATI
                        WHERE stagione = $stagione ORDER BY ruolo, descrizione") as $r) {
        $svinc[(int) $r["id"]] = $r;
    }
    // Non acquistabili: ceduti dalla squadra richiedente (intera finestra) e ceduti da altre squadre nella sessione aperta
    $sessAperta = mr_sessione_aperta($stagione, $finestra);
    $ceduti = mr_non_acquistabili($stagione, $finestra, $idRichiedente ?: null, $sessAperta ? (int) $sessAperta["sessione"] : null);

    // Voti Serie A: un passaggio su tutti i giocatori (serve anche la media del ruolo)
    $statiRuolo = [1 => [0.0, 0], 2 => [0.0, 0], 3 => [0.0, 0], 4 => [0.0, 0]];  // [somma fantavoti, presenze]
    $lettera = ["P" => 1, "D" => 2, "C" => 3, "A" => 4];
    $perGiocatore = [];
    foreach (query_all("SELECT id_giocatore, giornata, ruolo, voto, sv, gf, gs, rp, rs, rf, au, amm, esp, ass
                        FROM NEW_VOTI_SERIE_A WHERE stagione = $stagione ORDER BY giornata") as $v) {
        $g = (int) $v["giornata"];
        if ($chiuse && !isset($chiuse[$g])) continue;
        $id = (int) $v["id_giocatore"];
        $isSv = $v["sv"] === "Y" || $v["voto"] === null;
        $fv = null;
        if (!$isSv) {
            $fv = CalcolatoreVoti::puntiGiocatore([
                "voto" => (float) $v["voto"], "sv" => false,
                "gf" => (int) $v["gf"], "gs" => (int) $v["gs"], "rp" => (int) $v["rp"], "rf" => (int) $v["rf"],
                "rs" => (int) $v["rs"], "au" => (int) $v["au"], "amm" => (int) $v["amm"], "esp" => (int) $v["esp"],
                "ass" => (int) $v["ass"],
            ], $bonus);
            $rl = $lettera[strtoupper(trim((string) $v["ruolo"]))] ?? null;
            if ($rl !== null) { $statiRuolo[$rl][0] += $fv; $statiRuolo[$rl][1]++; }
        }
        if (!isset($svinc[$id])) continue;
        $perGiocatore[$id][] = ["g" => $g, "sv" => $isSv, "voto" => $isSv ? null : (float) $v["voto"], "fv" => $fv, "v" => $v];
    }
    $mediaRuolo = [];
    foreach ($statiRuolo as $r => [$somma, $n]) $mediaRuolo[$r] = $n > 0 ? $somma / $n : 6.0;

    $serieA  = mr_squadre_serie_a($stagione);
    $prossimaFanta = $ultimaChiusa + 1;
    $incontri = mr_prossimi_incontri($stagione, max(1, $prossimaFanta));

    $budget = $idRichiedente ? mr_budget_squadra($stagione, $finestra, $idRichiedente) : null;

    $out = [];
    foreach ($svinc as $id => $r) {
        $ruolo = (int) $r["ruolo"];
        $righe = $perGiocatore[$id] ?? [];
        $conVoto = array_values(array_filter($righe, fn($x) => !$x["sv"]));
        $n = count($conVoto);
        $sommaVoto = array_sum(array_map(fn($x) => $x["voto"], $conVoto));
        $sommaFv   = array_sum(array_map(fn($x) => $x["fv"], $conVoto));
        $tot = fn(string $k) => array_sum(array_map(fn($x) => (int) $x["v"][$k], $righe));

        $ultimi = array_slice($conVoto, -5);
        $forma = $ultimi ? array_sum(array_map(fn($x) => $x["fv"], $ultimi)) / count($ultimi) : null;
        $sa = $serieA[$id] ?? "";
        $inc = $sa !== "" ? ($incontri[mr_maiuscolo($sa)] ?? null) : null;

        $prezzo = (int) $cfg["prezzi"][$ruolo];
        $nettoMin = $budget ? $prezzo - $budget["max_cedibile"][$ruolo] : null;   // costo netto cedendo il giocatore piu' pagato del ruolo
        $out[] = [
            "id"            => $id,
            "descrizione"   => $r["descrizione"],
            "ruolo"         => $ruolo,
            "nazione"       => $r["nazione"],
            "serie_a"       => $sa !== "" ? $sa : null,
            "acquistabile"  => !isset($ceduti[$id]) && !isset($fuoriLista[$id]),
            "fuori_lista"   => isset($fuoriLista[$id]),
            "presenze"      => $n,
            "senza_voto"    => count($righe) - $n,
            "media_voto"    => $n ? round($sommaVoto / $n, 2) : null,
            "fantamedia"    => $n ? round($sommaFv / $n, 2) : null,
            "forma"         => $forma !== null ? round($forma, 2) : null,
            "ultimi"        => array_map(fn($x) => ["giornata" => $x["g"], "voto" => $x["voto"], "fantavoto" => $x["fv"]], $ultimi),
            "gol"           => $tot("gf"),
            "assist"        => $tot("ass"),
            "ammonizioni"   => $tot("amm"),
            "espulsioni"    => $tot("esp"),
            "gol_subiti"    => $tot("gs"),
            "rigori_parati" => $tot("rp"),
            "rigori_segnati" => $tot("rf"),
            "rigori_sbagliati" => $tot("rs"),
            "autogol"       => $tot("au"),
            "ultima_presenza" => $conVoto ? end($conVoto)["g"] : null,
            "indice"        => round(($sommaFv + $K * $mediaRuolo[$ruolo]) / ($n + $K), 2),
            "prossima"      => $inc,
            "prezzo"        => $prezzo,
            "costo_netto_min" => $nettoMin,
            "alla_portata"  => $budget ? ($nettoMin <= $budget["residuo"]) : null,
            "senza_cessione" => $budget ? ($prezzo <= $budget["residuo"]) : null,
            "pos_ruolo"     => null,
        ];
    }

    // Posizione nel ruolo (per indice di valore) tra gli svincolati
    foreach ([1, 2, 3, 4] as $rl) {
        $idx = array_keys(array_filter($out, fn($x) => $x["ruolo"] === $rl));
        usort($idx, fn($a, $b) => $out[$b]["indice"] <=> $out[$a]["indice"] ?: $out[$b]["presenze"] <=> $out[$a]["presenze"]);
        foreach ($idx as $pos => $i) $out[$i]["pos_ruolo"] = $pos + 1;
    }

    return [
        "stagione"        => $stagione,
        "budget"          => $budget,
        "budget_totale"   => $cfg["budget"],
        "prezzi"          => $cfg["prezzi"],
        "ultima_giornata" => $ultimaChiusa,
        "media_ruolo"     => array_map(fn($x) => round($x, 2), $mediaRuolo),
        "bonus_applicati" => $bonusOk,
        "squadre_serie_a" => array_values(array_unique(array_filter(array_column($out, "serie_a")))),
        "giocatori"       => $out,
    ];
}
