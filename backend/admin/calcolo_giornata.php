<?php
// ============================================================
// api/admin/calcolo_giornata.php
//
// POST { stagione, giornata [, modalita] }
//
// Fase 2 di "Gestione voti": calcola il punteggio fantacalcio di ogni
// giocatore titolare e il risultato di ogni partita della giornata, a
// partire dai voti Serie A caricati in fase 1 (NEW_VOTI_SERIE_A) e
// dalle formazioni (NEW_FORMAZIONI), usando CalcolatoreVoti.php con la
// configurazione di NEW_REGOLE_BONUS / NEW_REGOLE_ALGORITMI.
//
// Scrive:
//   - NEW_VOTI       → punteggio del singolo titolare (DELETE + INSERT
//                       per stagione/giornata/squadra)
//   - NEW_RISULTATI  → risultato di ogni partita, DUE righe (una per
//                       prospettiva squadra), tramite RisultatoPartita.php
//
// Ripetibile: un nuovo calcolo sulla stessa giornata sovrascrive quanto
// già presente, finché la giornata non è chiusa.
//
// RICALCOLO CORRETTIVO DI UNA GIORNATA CHIUSA (parametro "modalita"):
//   - assente / ""        calcolo ordinario: rifiutato (403) se la giornata è chiusa
//   - "anteprima"         giornata CHIUSA: ricalcola in sola memoria, NON scrive nulla e
//                         restituisce il confronto prima/dopo (partite, giocatori,
//                         classifica) e i potenziali impatti sulle competizioni diverse
//                         dal campionato (lib/ImpattiRicalcolo.php)
//   - "ricalcolo_chiusa"  giornata CHIUSA: applica il ricalcolo del SOLO campionato della
//                         giornata selezionata (NEW_VOTI + NEW_RISULTATI), poi ricostruisce
//                         statistiche, classifica generale e Top/Flop 11 fino all'ultima
//                         giornata chiusa. Il flag di chiusura NON viene toccato. Le scritture
//                         avvengono solo a calcolo completato (le tabelle sono MyISAM, senza
//                         rollback) e sotto lo stesso lock di chiusura/riapertura.
//   Champions League e All Star Game NON vengono mai scritti in queste modalita': sono
//   ricalcolati in sola simulazione e confrontati con i dati a DB per segnalarne l'impatto
//   (la loro gestione applicativa e' demandata a release successive).
//
// Convenzioni concordate (vedi documento di proposta validato e
// correzioni successive):
//   - titolari = NEW_FORMAZIONI.MAGLIA fra 1 e 11; modulo_difensori =
//     conteggio dei titolari con ruolo Difensore (NEW_GIOCATORI.ruolo=2)
//   - corrispondenza giocatore fantacalcio ↔ Serie A: NEW_GIOCATORI.id
//     = NEW_VOTI_SERIE_A.id_giocatore (stesso "Cod." del listone)
//   - NEW_VOTI.rigores = Rp + Rf (rigori parati + realizzati),
//     NEW_VOTI.rigorep = Rs (rigori sbagliati) — mapping richiesto
//   - modificatore attacco: voce di squadra separata (NEW_RISULTATI.mod_att),
//     NON sommata al voto del singolo giocatore in NEW_VOTI.totale
//   - modificatore difesa: generato dai difensori di una squadra e
//     sommato al punteggio dell'AVVERSARIA, vedi
//     CalcolatoreVoti::modificatoreDifesa(); in NEW_RISULTATI la riga di
//     una squadra salva in `modificatore` il valore GENERATO dalla
//     propria difesa e in `modificatore_a` quello generato dalla difesa
//     avversaria, ENTRAMBI CON SEGNO INVERTITO rispetto al bonus
//     realmente sommato al punteggio (es. +1 sommato a una squadra
//     = -1 in `modificatore_a` della sua riga)
//   - modificatore centrocampo: confronto a parità di numero di
//     centrocampisti, pareggiato con un voto fittizio parametrizzabile
//     (algoritmo CENTROCAMPO, parametro "voto_fittizio")
//   - FATTORE_CASA (bonus/malus, valore di default 2): si somma UNA
//     volta al punteggio finale della squadra che gioca in casa,
//     applicato qui (non in CalcolatoreVoti, che non conosce il
//     concetto di "casa/ospite reale"), fino alla giornata indicata dal
//     parametro di stagione ULTIMA_GIORNATA_FATTORE_CASA (vuoto=sempre)
//   - golf (gol fatti) di NEW_RISULTATI: derivato dal punteggio totale
//     finale della squadra (fattore casa incluso) tramite le fasce del
//     parametro di stagione FASCE_GOL_PUNTEGGIO; gols (gol subiti) =
//     golf della squadra avversaria. Sui gol così ottenuti si applicano
//     le regole correttive di CalcolatoreVoti::applicaRegoleGolPartita:
//       a. fasce diverse ma distacco < 3 punti: la squadra in svantaggio
//          pareggia (gol aggiuntivo);
//       b. come (a) ma con una squadra sotto i 66 punti: 0-0;
//       c. squadra sotto i 59 punti: gol omaggio all'avversaria se ha
//          almeno 59 punti e stacca di almeno 3 punti.
//     Soglie modificabili da "Gestisci regole di calcolo" → sezione
//     "Casi particolari" (parametri di stagione GOL_DISTACCO_MIN_PUNTI,
//     GOL_SOGLIA_PAREGGIO, GOL_SOGLIA_OMAGGIO; default 3 / 66 / 59).
//   - giocatore "senza voto" (sv) → NEW_VOTI: voto = 0, giocata = 0,
//     totale = 0 (stesso trattamento già riservato dalla tabella
//     esistente ai giocatori non entrati in campo)
//   - SOSTITUZIONI: un titolare senza voto viene sostituito dal primo
//     giocatore in panchina (MAGLIA > 11, in ordine di maglia) dello
//     STESSO ruolo che abbia un voto valido, nel rispetto dei limiti di
//     sostituzione della stagione (parametri SOSTITUZIONI_MAX_MOVIMENTO
//     e SOSTITUZIONI_MAX_PORTIERE, di default 5 + 1, modificabili da
//     "Gestisci regole di calcolo"). Il titolare sostituito, o rimasto
//     senza voto e senza sostituto disponibile, resta comunque
//     tracciato in NEW_VOTI con una riga a zero (nessun contributo al
//     punteggio), tramite salva_non_giocanti().
//
//   - RISERVE D'UFFICIO (NEW_VOTI.rufficio = 1): se un titolare non ha
//     voto e non c'è un sostituto idoneo in panchina, si inserisce una
//     riserva d'ufficio, nel rispetto del limite RISERVE_UFFICIO_MAX
//     (default 1) e dei limiti di sostituzione (la riserva d'ufficio
//     CONCORRE al totale delle sostituzioni consentite):
//       1. portiere senza voto (né lui né i panchinari)  → voto
//          VOTO_UFFICIO_PORTIERE (default 3)
//       2. giocatore di movimento senza voto (né lui né i panchinari
//          dello stesso ruolo)                           → voto
//          VOTO_UFFICIO_MOVIMENTO (default 4)
//       3. titolare senza voto ma AMMONITO               → voto
//          VOTO_UFFICIO_AMMONITO (default 5), con l'ID del giocatore
//          stesso (precede la ricerca del sostituto in panchina)
//     Nei casi 1 e 2 la riserva è salvata con un ID FITTIZIO NEGATIVO
//     (vedi id_riserva_ufficio()) e il titolare resta tracciato con la
//     sua riga a zero. Nei dati storici la riga d'ufficio riporta invece
//     l'ID del calciatore titolare: dettaglio_partita.php gestisce
//     entrambe le forme.
//
// CHAMPIONS: se la giornata ospita un turno di Champions (NEW_CALENDARIO_CHAMP)
// il calcolo elabora anche quelle partite, con la formazione Champions
// distinta se ammessa e salvata (lib/FormazioniChampions.php), altrimenti
// con quella di campionato. Voti in NEW_VOTI_CHAMP, risultati in
// NEW_RISULTATI_CHAMP (stessi parametri di calcolo, fattore casa incluso).
//
// SUPPLEMENTARI E RIGORI (solo Champions): se il turno ha il flag attivo
// (parametri CHAMP_*_SUPPL: di default semifinale di ritorno, finale e
// replay) e la sfida è in parità (somma dei gol delle due partite nelle
// semifinali, la partita stessa nelle finali) si calcolano i supplementari
// e, se serve, i calci di rigore: vedi lib/ChampionsSupplementari.php.
// L'esito è salvato nelle colonne supp_* / rig_* / passa / dett_extra di
// NEW_RISULTATI_CHAMP; golf/gols restano i gol dei tempi regolamentari.
//
// ALL STAR GAME: se la giornata è quella configurata (parametro ASG_GIORNATA) si calcola
// anche la partita Est - Ovest (lib/AllStarGame.php): formazioni di NEW_FORMAZIONI_ASG
// (inviata, altrimenti l'ultima bozza), stessi parametri di calcolo, nessun fattore
// casa, supplementari e rigori in caso di parità come in Champions. Voti in
// NEW_VOTI_ASG, risultati in NEW_RISULTATI_ASG.
//
// Tutti i parametri di stagione non riconducibili a bonus/malus o
// modificatori (sostituzioni, fattore casa, fasce gol) vivono in
// NEW_PARAMETRI_STAGIONE, generica (codice => valore testuale): questo
// file legge il singolo codice che le serve con un default di riserva
// se il parametro non è stato configurato (vedi $config['parametri']).
// ============================================================
require_once __DIR__ . "/../connect.php";
require_once __DIR__ . "/../lib/CalcolatoreVoti.php";
require_once __DIR__ . "/../lib/RegoleCalcolo.php";
require_once __DIR__ . "/../lib/RisultatoPartita.php";
require_once __DIR__ . "/../lib/FormazioniChampions.php";
require_once __DIR__ . "/../lib/ChampionsSupplementari.php";
require_once __DIR__ . "/../lib/AllStarGame.php";
require_once __DIR__ . "/../lib/AggiornamentiGiornata.php";
require_once __DIR__ . "/../lib/ImpattiRicalcolo.php";
require_once __DIR__ . "/../lib/RosaStorico.php";
require_once __DIR__ . "/../lib/FormazioniAutomatiche.php";

mysqli_set_charset($conn, "utf8mb4");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    api_error("Metodo non consentito. Usare POST.", 405);
}

$input    = json_decode(file_get_contents("php://input"), true) ?? $_POST;
$stagione = (int) ($input["stagione"] ?? 0);
$giornata = (int) ($input["giornata"] ?? 0);
if (!$stagione) api_error("Parametro obbligatorio mancante: stagione", 400);
if (!$giornata) api_error("Parametro obbligatorio mancante: giornata", 400);

// Modalità: "" = calcolo ordinario · "anteprima" / "ricalcolo_chiusa" = ricalcolo correttivo
$modalita = (string) ($input["modalita"] ?? "");
if (!in_array($modalita, ["", "anteprima", "ricalcolo_chiusa"], true)) {
    api_error("Parametro modalita non valido (valori ammessi: anteprima, ricalcolo_chiusa)", 400);
}
$correttivo = $modalita !== "";

// ------------------------------------------------------------
// Precondizioni
// ------------------------------------------------------------
$ck = query_one("SELECT ck_giocata FROM NEW_CALENDARIO_CK
                 WHERE stagione = $stagione AND giornata = $giornata");
$giornataChiusa = $ck && $ck["ck_giocata"] === "S";
if ($giornataChiusa && !$correttivo) {
    api_error("La giornata $giornata è già chiusa: impossibile ricalcolare con il calcolo ordinario "
            . "(per correggere una giornata chiusa usare il ricalcolo correttivo)", 403);
}
if (!$giornataChiusa && $correttivo) {
    api_error("La giornata $giornata non è chiusa: il ricalcolo correttivo vale solo per le giornate già chiuse, "
            . "usare il calcolo ordinario", 400);
}

$ultimaChiusa = 0;
if ($correttivo) {
    $rUc = query_one("SELECT MAX(giornata) AS m FROM NEW_CALENDARIO_CK
                      WHERE stagione = $stagione AND ck_giocata = 'S'");
    $ultimaChiusa = (int) ($rUc["m"] ?? 0);
}

// Il ricalcolo correttivo applicato prende lo stesso lock di chiusura/riapertura:
// una sola operazione alla volta per stagione. Il lock è rilasciato esplicitamente a
// fine operazione e comunque dalla chiusura della connessione a fine richiesta.
$lockName = "fantamazzone_chiusura_$stagione";
$rilascia = function () use ($conn, $lockName) {
    mysqli_query($conn, "SELECT RELEASE_LOCK('$lockName')");
};
if ($modalita === "ricalcolo_chiusa") {
    $lockRes = mysqli_query($conn, "SELECT GET_LOCK('$lockName', 0) AS l");
    $lockRow = $lockRes ? mysqli_fetch_assoc($lockRes) : null;
    if (!$lockRow || (int) $lockRow["l"] !== 1) {
        api_error("Un'altra operazione di chiusura/riapertura/ricalcolo è già in corso per la stagione $stagione", 409);
    }
}

$votiSerieA = query_one("SELECT COUNT(*) AS n FROM NEW_VOTI_SERIE_A
                         WHERE stagione = $stagione AND giornata = $giornata");
if ((int) ($votiSerieA["n"] ?? 0) === 0) {
    api_error("Nessun voto Serie A caricato per la giornata $giornata: caricarlo prima (fase 1)", 400);
}

try {
    $config = caricaConfigurazioneCalcolo($conn, $stagione);
} catch (Throwable $e) {
    api_error($e->getMessage(), 400);
}

// Squadre senza formazione a giornata iniziata: vale quella della giornata precedente
// (lib/FormazioniAutomatiche.php). Mai nel ricalcolo di una giornata già chiusa.
$formazioniAuto = $correttivo ? [] : fa_inserisci_mancanti($stagione);

// I limiti di sostituzione, la soglia del fattore casa e le fasce
// gol-da-punteggio sono parametri di stagione generici (vedi
// NEW_PARAMETRI_STAGIONE, $config['parametri']): si leggono qui con un
// default di riserva, così un calcolo non si blocca se l'admin non ha
// ancora toccato "Gestisci regole di calcolo" dopo l'introduzione di
// un nuovo parametro.
$maxSostituzioniMovimento    = (int) ($config['parametri']['SOSTITUZIONI_MAX_MOVIMENTO'] ?? 5);
$maxSostituzioniPortiere     = (int) ($config['parametri']['SOSTITUZIONI_MAX_PORTIERE'] ?? 1);
$ultimaGiornataFattoreCasa   = trim((string) ($config['parametri']['ULTIMA_GIORNATA_FATTORE_CASA'] ?? ''));
$fasceGolPunteggio           = json_decode($config['parametri']['FASCE_GOL_PUNTEGGIO'] ?? '', true) ?: [
    ['da' => null, 'a' => null, 'gol' => 0], // nessuna fascia configurata: 0 gol per tutti, per non bloccare il calcolo
];
$fattoreCasaValore = (float) ($config['bonus']['FATTORE_CASA'] ?? 0);

// Soglie delle regole correttive sui gol (vedi
// CalcolatoreVoti::applicaRegoleGolPartita), modificabili in "Gestisci
// regole di calcolo" → "Casi particolari". Se assenti valgono i
// default 3 / 66 / 59.
$regoleGol = [
    'diff_min'        => is_numeric($config['parametri']['GOL_DISTACCO_MIN_PUNTI'] ?? null) ? (float) $config['parametri']['GOL_DISTACCO_MIN_PUNTI'] : 3,
    'soglia_pareggio' => is_numeric($config['parametri']['GOL_SOGLIA_PAREGGIO'] ?? null)    ? (float) $config['parametri']['GOL_SOGLIA_PAREGGIO']    : 66,
    'soglia_omaggio'  => is_numeric($config['parametri']['GOL_SOGLIA_OMAGGIO'] ?? null)     ? (float) $config['parametri']['GOL_SOGLIA_OMAGGIO']     : 59,
];

// Parametro numerico di stagione con default di riserva (vuoto = default)
function parametro_numerico(array $config, string $codice, float $default): float
{
    $v = $config['parametri'][$codice] ?? null;
    if ($v === null || trim((string) $v) === '' || !is_numeric($v)) return $default;
    return (float) $v;
}

// Riserve d'ufficio: numero massimo schierabile e voti assegnati
$configUfficio = [
    'max'            => max(0, (int) parametro_numerico($config, 'RISERVE_UFFICIO_MAX', 1)),
    'voto_portiere'  => parametro_numerico($config, 'VOTO_UFFICIO_PORTIERE', 3),
    'voto_movimento' => parametro_numerico($config, 'VOTO_UFFICIO_MOVIMENTO', 4),
    'voto_ammonito'  => parametro_numerico($config, 'VOTO_UFFICIO_AMMONITO', 5),
];

// ID fittizio (NEGATIVO) di una riserva d'ufficio non riferita a un
// calciatore reale: -(ruolo*1000000 + idSquadra*100 + progressivo).
// Univoco per squadra/giornata (la PK di NEW_VOTI è id_giocatore +
// stagione + giornata, senza squadra); il ruolo è ricavabile
// dall'ID stesso (vedi dettaglio_partita.php).
function id_riserva_ufficio(int $ruolo, int $idSquadra, int $progressivo): int
{
    return -($ruolo * 1000000 + $idSquadra * 100 + $progressivo);
}

// Statistiche di una riserva d'ufficio nel formato di CalcolatoreVoti:
// voto fisso, nessun bonus/malus (anche l'eventuale ammonizione è solo
// registrata, non penalizza: il voto d'ufficio è un valore fisso).
function crea_stat_ufficio(int $idGiocatore, float $voto, int $ammonizioniRegistrate = 0): array
{
    return [
        'id_giocatore' => $idGiocatore, 'voto' => $voto, 'sv' => false, 'trovato' => true,
        'rufficio' => true, 'amm_reg' => $ammonizioniRegistrate,
        'gf' => 0, 'gs' => 0, 'rp' => 0, 'rf' => 0, 'rs' => 0, 'au' => 0, 'amm' => 0, 'esp' => 0, 'ass' => 0,
    ];
}

// Ricava i gol fatti di una squadra dal suo punteggio totale finale,
// secondo le fasce configurate (vedi FASCE_GOL_PUNTEGGIO in
// backend/admin/regole_calcolo.php per i valori di default).
function gol_da_punteggio(float $punteggio, array $fasce): int
{
    foreach ($fasce as $f) {
        $da = $f['da'] ?? null;
        $a  = $f['a']  ?? null;
        if ($da !== null && $punteggio < (float) $da) continue;
        if ($a  !== null && $punteggio > (float) $a)  continue;
        return (int) ($f['gol'] ?? 0);
    }

    // Punteggio oltre l'ultima fascia configurata: la scala dei gol prosegue con lo
    // stesso passo dell'ultima fascia (es. 101-104.9 = 9 gol -> 105-108.9 = 10, ...),
    // invece di fermarsi a 0 gol.
    $ultima = null;
    foreach ($fasce as $f) {
        if (($f['a'] ?? null) === null || ($f['da'] ?? null) === null) continue;
        if ($ultima === null || (float) $f['a'] > (float) $ultima['a']) $ultima = $f;
    }
    if ($ultima !== null && $punteggio > (float) $ultima['a']) {
        $passo  = max(1.0, round((float) $ultima['a'] - (float) $ultima['da'] + 0.1, 2));
        $inizio = (float) $ultima['da'] + $passo;
        $gol    = (int) ($ultima['gol'] ?? 0);
        if ($punteggio >= $inizio) $gol += 1 + (int) floor(($punteggio - $inizio) / $passo);
        return $gol;
    }
    return 0;
}

// ------------------------------------------------------------
// Helper: statistiche di un giocatore dal voto Serie A della giornata,
// normalizzate nel formato richiesto da CalcolatoreVoti. Se il
// giocatore non ha alcun voto caricato per quella giornata, viene
// trattato come "senza voto" (sv = true) allo stesso modo di un vero
// SV segnalato nel file.
// ------------------------------------------------------------
function carica_stat_giocatore($conn, int $stagione, int $giornata, int $idGiocatore): array
{
    $voto = query_one("SELECT voto, sv, gf, gs, rp, rs, rf, au, amm, esp, ass
                       FROM NEW_VOTI_SERIE_A
                       WHERE stagione = $stagione AND giornata = $giornata
                         AND id_giocatore = $idGiocatore");

    if ($voto === null) {
        return ['id_giocatore' => $idGiocatore, 'voto' => null, 'sv' => true, 'trovato' => false,
                'gf' => 0, 'gs' => 0, 'rp' => 0, 'rf' => 0, 'rs' => 0, 'au' => 0, 'amm' => 0, 'esp' => 0, 'ass' => 0];
    }
    return [
        'id_giocatore' => $idGiocatore,
        'voto'    => $voto['voto'] !== null ? (float) $voto['voto'] : null,
        'sv'      => $voto['sv'] === 'Y' || $voto['voto'] === null,
        'trovato' => true,
        'gf'   => (int) $voto['gf'], 'gs' => (int) $voto['gs'],
        'rp'   => (int) $voto['rp'], 'rf' => (int) $voto['rf'], 'rs' => (int) $voto['rs'],
        'au'   => (int) $voto['au'], 'amm' => (int) $voto['amm'], 'esp' => (int) $voto['esp'],
        'ass'  => (int) $voto['ass'],
    ];
}

// ------------------------------------------------------------
// Helper: carica la formazione EFFETTIVA (dopo le sostituzioni) di una
// squadra, nel formato richiesto da CalcolatoreVoti.
//
// Un titolare (MAGLIA 1-11) privo di voto viene sostituito, se
// possibile, dal primo giocatore in panchina (MAGLIA > 11, in ordine di
// maglia = ordine di priorità) dello STESSO ruolo che abbia un voto
// valido, nel rispetto dei limiti di sostituzione della stagione
// ($maxSostituzioniMovimento per i ruoli diversi dal portiere,
// $maxSostituzioniPortiere per il portiere — vedi NEW_REGOLE_SOSTITUZIONI
// e "Gestisci regole di calcolo"). Se non è possibile sostituirlo
// (limite raggiunto o nessun panchinaro idoneo dello stesso ruolo con
// un voto), il titolare resta "senza voto".
//
// $nonGiocanti in uscita elenca i titolari che NON hanno contribuito al
// calcolo (sostituiti, o senza voto senza sostituto disponibile): a
// loro va comunque scritta una riga a zero in NEW_VOTI per completezza
// storica (il contributo al punteggio squadra arriva dal sostituto).
// ------------------------------------------------------------
function carica_formazione($conn, int $stagione, int $giornata, int $idSquadra, array &$warning, array &$nonGiocanti, int $maxSostituzioniMovimento, int $maxSostituzioniPortiere, array $configUfficio, string $tabellaFormazioni = "NEW_FORMAZIONI"): array
{
    // Anagrafica STORICA: un giocatore ceduto dopo la giornata non è più in
    // NEW_GIOCATORI ma deve restare nella formazione che ha giocato.
    $anagrafica = rs_sql_anagrafica($stagione);
    $tutti = query_all("SELECT f.ID_GIOCATORE AS id_giocatore, f.MAGLIA AS maglia,
                               COALESCE(g.ruolo, b.ruolo) AS ruolo,
                               COALESCE(g.descrizione, b.nome, CONCAT('Giocatore ', f.ID_GIOCATORE)) AS descrizione
                        FROM $tabellaFormazioni f
                        LEFT JOIN $anagrafica g ON g.id = f.ID_GIOCATORE AND g.stagione = f.STAGIONE
                        LEFT JOIN NEW_GIOCATORI_BASE_ASTA b ON b.id_giocatore = f.ID_GIOCATORE AND b.stagione = f.STAGIONE
                        WHERE f.STAGIONE = $stagione AND f.ID_SQUADRA = $idSquadra AND f.GIORNATA = $giornata
                        ORDER BY f.MAGLIA");

    $titolari = array_values(array_filter($tutti, fn($r) => (int) $r['maglia'] >= 1 && (int) $r['maglia'] <= 11));
    $panchina = array_values(array_filter($tutti, fn($r) => (int) $r['maglia'] > 11));

    // Nel ricalcolo correttivo un giocatore senza anagrafica farebbe perdere dati
    // già salvati: la partita viene dichiarata non calcolabile.
    global $correttivo;
    foreach ($tutti as $r) {
        if ($correttivo && (int) $r['ruolo'] === 0) {
            throw new Exception("Anagrafica non trovata per il giocatore {$r['id_giocatore']} (squadra $idSquadra, giornata $giornata)");
        }
    }

    if (count($titolari) === 0) {
        throw new Exception("Formazione titolare assente per la squadra $idSquadra alla giornata $giornata");
    }
    if (count($titolari) < 11) {
        $warning[] = "La squadra $idSquadra ha solo " . count($titolari) . " titolari su 11 (si procede comunque)";
    }

    // Panchina raggruppata per ruolo, in ordine di maglia (= priorità di sostituzione)
    $panchinaPerRuolo = [];
    foreach ($panchina as $p) $panchinaPerRuolo[(int) $p['ruolo']][] = $p;
    $panchinariProvati = []; // id_giocatore già tentati (con o senza successo), per non ririproporli

    $formazione = ['portiere' => null, 'difensori' => [], 'centrocampisti' => [], 'attaccanti' => []];
    $mappaRuolo = [1 => 'portiere', 2 => 'difensori', 3 => 'centrocampisti', 4 => 'attaccanti'];

    $sostituzioniMovimento = 0;
    $sostituzioniPortiere  = 0;
    $riserveUfficio        = 0; // riserve d'ufficio già schierate (max: RISERVE_UFFICIO_MAX)
    $sostitutiEntrati      = []; // panchinari entrati al posto di un titolare (servono ai supplementari)

    foreach ($titolari as $t) {
        $ruoloInt = (int) $t['ruolo'];
        $ruoloKey = $mappaRuolo[$ruoloInt] ?? null;
        if ($ruoloKey === null) {
            $warning[] = "Giocatore {$t['descrizione']} (id {$t['id_giocatore']}): ruolo non riconosciuto, escluso dal calcolo";
            continue;
        }

        $idGiocatore = (int) $t['id_giocatore'];
        $stat = carica_stat_giocatore($conn, $stagione, $giornata, $idGiocatore);
        if (!$stat['trovato']) {
            $warning[] = "Giocatore {$t['descrizione']} (id $idGiocatore): nessun voto Serie A trovato";
        }

        if ($stat['sv']) {
            $limiteRaggiunto = $ruoloInt === 1
                ? $sostituzioniPortiere >= $maxSostituzioniPortiere
                : $sostituzioniMovimento >= $maxSostituzioniMovimento;
            // La riserva d'ufficio concorre alle sostituzioni consentite
            // ed è limitata da RISERVE_UFFICIO_MAX
            $puoUfficio = !$limiteRaggiunto && $riserveUfficio < $configUfficio['max'];
            $sostituto = null;

            if ($puoUfficio && (int) $stat['amm'] > 0) {
                // Caso 3: senza voto ma ammonito → voto d'ufficio con l'ID
                // del giocatore stesso (nessuna ricerca in panchina)
                $stat = crea_stat_ufficio($idGiocatore, $configUfficio['voto_ammonito'], (int) $stat['amm']);
                $riserveUfficio++;
                if ($ruoloInt === 1) $sostituzioniPortiere++; else $sostituzioniMovimento++;
                $warning[] = "Squadra $idSquadra: {$t['descrizione']} senza voto ma ammonito, riserva d'ufficio con voto {$configUfficio['voto_ammonito']}";
            } else {
                if (!$limiteRaggiunto) {
                    foreach ($panchinaPerRuolo[$ruoloInt] ?? [] as $candidato) {
                        $idCandidato = (int) $candidato['id_giocatore'];
                        if (isset($panchinariProvati[$idCandidato])) continue;
                        $panchinariProvati[$idCandidato] = true;

                        $statCandidato = carica_stat_giocatore($conn, $stagione, $giornata, $idCandidato);
                        if (!$statCandidato['sv']) {
                            $sostituto = $statCandidato;
                            $sostitutiEntrati[] = $idCandidato;
                            $warning[] = "Squadra $idSquadra: {$t['descrizione']} senza voto, sostituito da {$candidato['descrizione']}";
                            if ($ruoloInt === 1) $sostituzioniPortiere++; else $sostituzioniMovimento++;
                            break;
                        }
                    }
                }

                if ($sostituto !== null) {
                    $stat = $sostituto;
                } elseif ($puoUfficio) {
                    // Casi 1 e 2: né il titolare né i panchinari dello
                    // stesso ruolo hanno voto → riserva d'ufficio con ID
                    // fittizio; il titolare resta tracciato a zero.
                    $voto = $ruoloInt === 1 ? $configUfficio['voto_portiere'] : $configUfficio['voto_movimento'];
                    $riserveUfficio++;
                    if ($ruoloInt === 1) $sostituzioniPortiere++; else $sostituzioniMovimento++;
                    $stat = crea_stat_ufficio(id_riserva_ufficio($ruoloInt, $idSquadra, $riserveUfficio), $voto);
                    $nonGiocanti[] = ['id_giocatore' => $idGiocatore];
                    $warning[] = "Squadra $idSquadra: {$t['descrizione']} senza voto e nessun sostituto, riserva d'ufficio con voto $voto";
                } else {
                    $motivo = $limiteRaggiunto ? 'limite sostituzioni raggiunto' : 'nessun sostituto con voto disponibile nello stesso ruolo';
                    if (!$limiteRaggiunto) $motivo .= ' e limite riserve d\'ufficio raggiunto';
                    $warning[] = "Squadra $idSquadra: {$t['descrizione']} senza voto, non sostituito ($motivo)";
                    $nonGiocanti[] = ['id_giocatore' => $idGiocatore];
                    continue; // resta fuori dalla formazione effettiva: nessun contributo al punteggio
                }
            }
        }

        if ($ruoloKey === 'portiere') {
            $formazione['portiere'] = $stat;
        } else {
            $formazione[$ruoloKey][] = $stat;
        }
    }

    $formazione['modulo_difensori']   = count($formazione['difensori']);
    $formazione['sostituti_entrati']  = $sostitutiEntrati;
    return $formazione;
}

// ------------------------------------------------------------
// Righe di NEW_VOTI calcolate per una squadra (righe_voti_squadra) e
// loro salvataggio (salva_voti_squadra). La separazione serve al
// ricalcolo correttivo, che deve poter confrontare le righe ricalcolate
// con quelle a DB senza scriverle.
// ------------------------------------------------------------
function righe_voti_squadra(int $idSquadra, array $formazione, array $risultatoSquadra): array
{
    // Indicizza le statistiche originali per id_giocatore (servono i
    // campi grezzi gf/gs/rp/rf/rs/au/amm/esp/ass, non solo il punteggio)
    $statistiche = [];
    foreach (['portiere', 'difensori', 'centrocampisti', 'attaccanti'] as $r) {
        $lista = $r === 'portiere' ? ($formazione['portiere'] ? [$formazione['portiere']] : []) : $formazione[$r];
        foreach ($lista as $stat) $statistiche[$stat['id_giocatore']] = $stat;
    }

    $righe = [];
    foreach ($risultatoSquadra['giocatori'] as $g) {
        $idGiocatore = (int) $g['id_giocatore'];
        $stat        = $statistiche[$idGiocatore] ?? null;
        if ($stat === null) continue;

        $sv      = !empty($stat['sv']) || $stat['voto'] === null;
        $voto    = $sv ? 0 : (float) $stat['voto'];
        $giocata = $sv ? 0 : 1;
        $totale  = $sv ? 0 : (float) $g['punti'];

        // Mapping concordato: rigores = Rp + Rf, rigorep = Rs
        $rigores = (int) $stat['rp'] + (int) $stat['rf'];
        $rigorep = (int) $stat['rs'];
        $rufficio = !empty($stat['rufficio']) ? 1 : 0;
        // Riserva d'ufficio con ammonizione: si registra l'ammonizione
        // (informativa), ma il voto d'ufficio resta fisso
        $ammonizioni = (int) ($stat['amm_reg'] ?? $stat['amm']);

        $righe[] = [
            'id_squadra' => $idSquadra, 'id_giocatore' => $idGiocatore, 'voto' => $voto,
            'reti' => $stat['gf'], 'ammonizioni' => $ammonizioni, 'espulsioni' => $stat['esp'],
            'autogol' => $stat['au'], 'retis' => $stat['gs'],
            'rigores' => $rigores, 'rigorep' => $rigorep, 'rufficio' => $rufficio,
            'giocata' => $giocata, 'totale' => $totale, 'assist' => $stat['ass'],
        ];
    }
    return $righe;
}

function salva_voti_squadra($conn, int $stagione, int $giornata, int $idSquadra, array $formazione, array $risultatoSquadra, string $tabellaVoti = "NEW_VOTI"): void
{
    mysqli_query($conn, "DELETE FROM $tabellaVoti
                         WHERE stagione = $stagione AND giornata = $giornata AND id_squadra = $idSquadra");

    foreach (righe_voti_squadra($idSquadra, $formazione, $risultatoSquadra) as $r) {
        mysqli_query($conn, "INSERT INTO $tabellaVoti
            (id_squadra, id_giocatore, stagione, voto, giornata,
             reti, ammonizioni, espulsioni, autogol, retis,
             rigores, rigorep, rufficio, giocata, totale, assist)
            VALUES ($idSquadra, {$r['id_giocatore']}, $stagione, {$r['voto']}, $giornata,
                    {$r['reti']}, {$r['ammonizioni']}, {$r['espulsioni']}, {$r['autogol']}, {$r['retis']},
                    {$r['rigores']}, {$r['rigorep']}, {$r['rufficio']}, {$r['giocata']}, {$r['totale']}, {$r['assist']})");
    }
}

// Righe a zero per i titolari rimasti senza voto e senza sostituto
// idoneo (vedi carica_formazione): non contribuiscono al punteggio, ma
// restano tracciati in NEW_VOTI per completezza storica.
function righe_non_giocanti(int $idSquadra, array $nonGiocanti): array
{
    $righe = [];
    foreach ($nonGiocanti as $ng) {
        $righe[] = [
            'id_squadra' => $idSquadra, 'id_giocatore' => (int) $ng['id_giocatore'], 'voto' => 0,
            'giocata' => 0, 'totale' => 0, 'rufficio' => 0,
        ];
    }
    return $righe;
}

function salva_non_giocanti($conn, int $stagione, int $giornata, int $idSquadra, array $nonGiocanti, string $tabellaVoti = "NEW_VOTI"): void
{
    foreach (righe_non_giocanti($idSquadra, $nonGiocanti) as $r) {
        $idGiocatore = $r['id_giocatore'];
        mysqli_query($conn, "INSERT INTO $tabellaVoti
            (id_squadra, id_giocatore, stagione, voto, giornata,
             reti, ammonizioni, espulsioni, autogol, retis,
             rigores, rigorep, rufficio, giocata, totale, assist)
            VALUES ($idSquadra, $idGiocatore, $stagione, 0, $giornata,
                    0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0)");
    }
}

// ------------------------------------------------------------
// Partite della giornata: stesso accoppiamento (posizione dispari =
// casa, pari = ospite) usato da calendario.php
// ------------------------------------------------------------
$righeCalendario = query_all("SELECT posizione, squadra AS id_squadra
                              FROM NEW_CALENDARIO
                              WHERE stagione = $stagione AND giornata = $giornata
                              ORDER BY posizione");
if (empty($righeCalendario)) {
    api_error("Nessuna partita a calendario per la giornata $giornata", 400);
}

$partite = [];
foreach ($righeCalendario as $r) {
    $indice = (int) (($r["posizione"] - 1) / 2);
    if ($r["posizione"] % 2 === 1) {
        $partite[$indice]["casa"] = (int) $r["id_squadra"];
    } else {
        $partite[$indice]["ospite"] = (int) $r["id_squadra"];
    }
}

$warning          = [];
foreach ($formazioniAuto as $fa) {
    $warning[] = "Squadra {$fa['id_squadra']}: formazione non inserita, schierata automaticamente quella della giornata {$fa['da_giornata']}"
               . ($fa['sostituiti'] > 0 ? " ({$fa['sostituiti']} titolari non più in rosa sostituiti)" : "");
}
$partiteElaborate = 0;
$partiteSaltate    = [];
$championsElaborate = 0;
$championsSaltate   = [];
$asgElaborate       = 0;
$asgSaltate         = [];

// Gestione delle scritture in base alla modalità:
//   - ordinaria          : scrittura immediata (comportamento storico)
//   - ricalcolo_chiusa   : le scritture del CAMPIONATO vengono accodate ed eseguite solo
//                          a calcolo completato (vedi sotto)
//   - anteprima          : nessuna scrittura
// Le scritture di Champions e All Star Game avvengono SOLO nel calcolo ordinario.
$codaScritture = [];
$scriviCampionato = function (callable $fn) use (&$codaScritture, $modalita): void {
    if ($modalita === "") {
        $fn();
    } elseif ($modalita === "ricalcolo_chiusa") {
        $codaScritture[] = $fn;
    }
};
$scriviAltre = function (callable $fn) use ($modalita): void {
    if ($modalita === "") $fn();
};

// Esiti ricalcolati, raccolti solo nel ricalcolo correttivo (per confronto e impatti)
$righeVotiNuove = [];   // righe NEW_VOTI del campionato
$partiteNuove   = [];   // partite del campionato
$champNuovi     = [];   // partite Champions (simulazione)
$asgNuovi       = [];   // partita All Star Game (simulazione)

mysqli_begin_transaction($conn);
try {
    foreach ($partite as $partita) {
        $idCasa   = $partita["casa"]   ?? null;
        $idOspite = $partita["ospite"] ?? null;
        if (!$idCasa || !$idOspite) continue;

        try {
            $nonGiocantiCasa   = [];
            $nonGiocantiOspite = [];
            $formazioneCasa   = carica_formazione(
                $conn, $stagione, $giornata, $idCasa, $warning, $nonGiocantiCasa,
                $maxSostituzioniMovimento, $maxSostituzioniPortiere, $configUfficio
            );
            $formazioneOspite = carica_formazione(
                $conn, $stagione, $giornata, $idOspite, $warning, $nonGiocantiOspite,
                $maxSostituzioniMovimento, $maxSostituzioniPortiere, $configUfficio
            );
        } catch (Throwable $e) {
            $partiteSaltate[] = $e->getMessage();
            continue;
        }

        $risultato = CalcolatoreVoti::calcolaPartita($formazioneCasa, $formazioneOspite, $config);

        $scriviCampionato(fn() => salva_voti_squadra($conn, $stagione, $giornata, $idCasa,   $formazioneCasa,   $risultato['casa']));
        $scriviCampionato(fn() => salva_voti_squadra($conn, $stagione, $giornata, $idOspite, $formazioneOspite, $risultato['ospite']));
        $scriviCampionato(fn() => salva_non_giocanti($conn, $stagione, $giornata, $idCasa,   $nonGiocantiCasa));
        $scriviCampionato(fn() => salva_non_giocanti($conn, $stagione, $giornata, $idOspite, $nonGiocantiOspite));
        if ($correttivo) {
            $righeVotiNuove = array_merge(
                $righeVotiNuove,
                righe_voti_squadra($idCasa,   $formazioneCasa,   $risultato['casa']),
                righe_voti_squadra($idOspite, $formazioneOspite, $risultato['ospite']),
                righe_non_giocanti($idCasa,   $nonGiocantiCasa),
                righe_non_giocanti($idOspite, $nonGiocantiOspite)
            );
        }

        // Fattore casa: si applica UNA volta al punteggio finale della
        // squadra di CASA (mai all'ospite), se la giornata rientra nel
        // limite configurato (vuoto = sempre applicato).
        $applicaFattoreCasa = $ultimaGiornataFattoreCasa === '' || $giornata <= (int) $ultimaGiornataFattoreCasa;
        $fattoreCampoCasa   = 0;
        if ($applicaFattoreCasa && $fattoreCasaValore != 0) {
            $fattoreCampoCasa = (int) round($fattoreCasaValore);
            $risultato['casa']['totale_squadra'] = round($risultato['casa']['totale_squadra'] + $fattoreCasaValore, 2);
            $warning[] = "Squadra $idCasa: fattore casa (+$fattoreCasaValore) applicato alla giornata $giornata";
        }

        // golf/gols: golf derivato dal punteggio totale finale (fattore
        // casa incluso) tramite le fasce configurate; gols = golf della
        // squadra avversaria (punto E confermato)
        $golfCasa   = gol_da_punteggio($risultato['casa']['totale_squadra'], $fasceGolPunteggio);
        $golfOspite = gol_da_punteggio($risultato['ospite']['totale_squadra'], $fasceGolPunteggio);

        // regole correttive a/b/c sui gol (pareggi forzati, 0-0, gol omaggio)
        $esitoGol = CalcolatoreVoti::applicaRegoleGolPartita(
            $risultato['casa']['totale_squadra'], $risultato['ospite']['totale_squadra'],
            $golfCasa, $golfOspite, $regoleGol
        );
        if ($esitoGol['regola'] !== null) {
            $warning[] = "Campionato - squadre $idCasa-$idOspite (giornata $giornata): regola gol {$esitoGol['regola']} - {$esitoGol['nota']} ($golfCasa-$golfOspite → {$esitoGol['golf_casa']}-{$esitoGol['golf_ospite']})";
        }
        $golfCasa   = $esitoGol['golf_casa'];
        $golfOspite = $esitoGol['golf_ospite'];

        if ($correttivo) {
            $partiteNuove[] = [
                'casa' => $idCasa, 'ospite' => $idOspite,
                'ft_casa' => $risultato['casa']['totale_squadra'], 'ft_ospite' => $risultato['ospite']['totale_squadra'],
                'golf_casa' => $golfCasa, 'golf_ospite' => $golfOspite,
                'mod_casa'   => rc_modificatori_nuovi($risultato['casa'], $fattoreCampoCasa),
                'mod_ospite' => rc_modificatori_nuovi($risultato['ospite'], 0),
            ];
        }
        $scriviCampionato(fn() => salvaRigaRisultato(
            $conn, $stagione, $giornata, $idCasa, $idOspite,
            $risultato['casa']['totale_squadra'], $risultato['ospite']['totale_squadra'],
            $golfCasa, $golfOspite,
            (int) round(-$risultato['ospite']['modificatori']['difesa']), (int) round(-$risultato['casa']['modificatori']['difesa']),
            $risultato['casa']['modificatori']['attacco'],
            $risultato['casa']['numero_centrocampisti'], $risultato['casa']['somma_centrocampisti'], $risultato['casa']['modificatori']['centrocampo'],
            $fattoreCampoCasa,
            $risultato['casa']['totale_giocatori'], $risultato['ospite']['totale_giocatori']
        ));
        $scriviCampionato(fn() => salvaRigaRisultato(
            $conn, $stagione, $giornata, $idOspite, $idCasa,
            $risultato['ospite']['totale_squadra'], $risultato['casa']['totale_squadra'],
            $golfOspite, $golfCasa,
            (int) round(-$risultato['casa']['modificatori']['difesa']), (int) round(-$risultato['ospite']['modificatori']['difesa']),
            $risultato['ospite']['modificatori']['attacco'],
            $risultato['ospite']['numero_centrocampisti'], $risultato['ospite']['somma_centrocampisti'], $risultato['ospite']['modificatori']['centrocampo'],
            0,
            $risultato['ospite']['totale_giocatori'], $risultato['casa']['totale_giocatori']
        ));

        $partiteElaborate++;
    }

    // --------------------------------------------------------
    // CHAMPIONS: se nella giornata si gioca un turno, si calcolano
    // anche le sue partite. Ogni squadra schiera la formazione
    // Champions distinta, se ammessa e salvata (parametro di stagione
    // FORMAZIONE_CHAMPIONS_DIVERSA + NEW_FORMAZIONI_CHAMP), altrimenti
    // quella di campionato. Voti e risultati vanno in NEW_VOTI_CHAMP e
    // NEW_RISULTATI_CHAMP: statistiche, Top/Flop 11 e classifica del
    // campionato non ne sono influenzati. Stessi parametri di calcolo
    // del campionato, fattore casa incluso (casa = prima squadra della
    // coppia in NEW_CALENDARIO_CHAMP).
    // --------------------------------------------------------
    $flagSupplementari = champions_flag_supplementari($stagione);
    foreach (champions_partite_giornata($stagione, $giornata)['partite'] as $pc) {
        $idCasa   = $pc['casa'];
        $idOspite = $pc['ospite'];
        $girone   = $pc['girone'];

        $warnChamp = [];
        try {
            $tabCasa   = formazione_tabella_champions($stagione, $giornata, $idCasa);
            $tabOspite = formazione_tabella_champions($stagione, $giornata, $idOspite);
            $nonGiocantiCasa   = [];
            $nonGiocantiOspite = [];
            $formazioneCasa   = carica_formazione(
                $conn, $stagione, $giornata, $idCasa, $warnChamp, $nonGiocantiCasa,
                $maxSostituzioniMovimento, $maxSostituzioniPortiere, $configUfficio, $tabCasa
            );
            $formazioneOspite = carica_formazione(
                $conn, $stagione, $giornata, $idOspite, $warnChamp, $nonGiocantiOspite,
                $maxSostituzioniMovimento, $maxSostituzioniPortiere, $configUfficio, $tabOspite
            );
        } catch (Throwable $e) {
            $championsSaltate[] = "Champions (girone $girone): " . $e->getMessage();
            continue;
        }
        foreach ($warnChamp as $w) $warning[] = "Champions - $w";

        $risultato = CalcolatoreVoti::calcolaPartita($formazioneCasa, $formazioneOspite, $config);

        $scriviAltre(fn() => salva_voti_squadra($conn, $stagione, $giornata, $idCasa,   $formazioneCasa,   $risultato['casa'],   'NEW_VOTI_CHAMP'));
        $scriviAltre(fn() => salva_voti_squadra($conn, $stagione, $giornata, $idOspite, $formazioneOspite, $risultato['ospite'], 'NEW_VOTI_CHAMP'));
        $scriviAltre(fn() => salva_non_giocanti($conn, $stagione, $giornata, $idCasa,   $nonGiocantiCasa,   'NEW_VOTI_CHAMP'));
        $scriviAltre(fn() => salva_non_giocanti($conn, $stagione, $giornata, $idOspite, $nonGiocantiOspite, 'NEW_VOTI_CHAMP'));

        $applicaFattoreCasa = $ultimaGiornataFattoreCasa === '' || $giornata <= (int) $ultimaGiornataFattoreCasa;
        $fattoreCampoCasa   = 0;
        if ($applicaFattoreCasa && $fattoreCasaValore != 0) {
            $fattoreCampoCasa = (int) round($fattoreCasaValore);
            $risultato['casa']['totale_squadra'] = round($risultato['casa']['totale_squadra'] + $fattoreCasaValore, 2);
            $warning[] = "Champions - Squadra $idCasa: fattore casa (+$fattoreCasaValore) applicato alla giornata $giornata";
        }

        $golfCasa   = gol_da_punteggio($risultato['casa']['totale_squadra'], $fasceGolPunteggio);
        $golfOspite = gol_da_punteggio($risultato['ospite']['totale_squadra'], $fasceGolPunteggio);

        // regole correttive a/b/c sui gol (pareggi forzati, 0-0, gol omaggio)
        $esitoGol = CalcolatoreVoti::applicaRegoleGolPartita(
            $risultato['casa']['totale_squadra'], $risultato['ospite']['totale_squadra'],
            $golfCasa, $golfOspite, $regoleGol
        );
        if ($esitoGol['regola'] !== null) {
            $warning[] = "Champions - squadre $idCasa-$idOspite (giornata $giornata): regola gol {$esitoGol['regola']} - {$esitoGol['nota']} ($golfCasa-$golfOspite → {$esitoGol['golf_casa']}-{$esitoGol['golf_ospite']})";
        }
        $golfCasa   = $esitoGol['golf_casa'];
        $golfOspite = $esitoGol['golf_ospite'];

        // Supplementari e rigori, se il turno li prevede e la sfida è in parità
        $extra = null;
        if ($pc['cella'] !== null && !empty($flagSupplementari[$pc['cella']])) {
            $caricaStat = fn(int $idG) => carica_stat_giocatore($conn, $stagione, $giornata, $idG);
            try {
                $extra = champions_valuta_extra(
                    $stagione, $giornata, $girone, (int) $pc['giornata_champ'],
                    $idCasa, $idOspite, $golfCasa, $golfOspite,
                    $risultato['casa']['totale_squadra'], $risultato['ospite']['totale_squadra'],
                    $formazioneCasa, $formazioneOspite, $tabCasa, $tabOspite,
                    $config, $caricaStat, $warning
                );
            } catch (Throwable $e) {
                $warning[] = "Champions - squadre $idCasa-$idOspite: supplementari/rigori non calcolati ({$e->getMessage()})";
                $extra = null;
            }
        }

        if ($correttivo) {
            $champNuovi[] = [
                'girone' => $girone, 'casa' => $idCasa, 'ospite' => $idOspite,
                'ft_casa' => $risultato['casa']['totale_squadra'], 'ft_ospite' => $risultato['ospite']['totale_squadra'],
                'golf_casa' => $golfCasa, 'golf_ospite' => $golfOspite,
                'passa_casa'   => champions_colonne_extra($extra, $idCasa, $idOspite, $idCasa)['passa'],
                'passa_ospite' => champions_colonne_extra($extra, $idCasa, $idOspite, $idOspite)['passa'],
                'mod_casa'   => rc_modificatori_nuovi($risultato['casa'], $fattoreCampoCasa),
                'mod_ospite' => rc_modificatori_nuovi($risultato['ospite'], 0),
            ];
        }
        $scriviAltre(fn() => salvaRigaRisultatoChampions(
            $conn, $stagione, $giornata, $girone, $idCasa, $idOspite,
            $risultato['casa']['totale_squadra'], $risultato['ospite']['totale_squadra'],
            $golfCasa, $golfOspite,
            (int) round(-$risultato['ospite']['modificatori']['difesa']), (int) round(-$risultato['casa']['modificatori']['difesa']),
            $risultato['casa']['modificatori']['attacco'],
            $risultato['casa']['numero_centrocampisti'], $risultato['casa']['somma_centrocampisti'], $risultato['casa']['modificatori']['centrocampo'],
            $fattoreCampoCasa,
            champions_colonne_extra($extra, $idCasa, $idOspite, $idCasa),
            $risultato['casa']['totale_giocatori'], $risultato['ospite']['totale_giocatori']
        ));
        $scriviAltre(fn() => salvaRigaRisultatoChampions(
            $conn, $stagione, $giornata, $girone, $idOspite, $idCasa,
            $risultato['ospite']['totale_squadra'], $risultato['casa']['totale_squadra'],
            $golfOspite, $golfCasa,
            (int) round(-$risultato['casa']['modificatori']['difesa']), (int) round(-$risultato['ospite']['modificatori']['difesa']),
            $risultato['ospite']['modificatori']['attacco'],
            $risultato['ospite']['numero_centrocampisti'], $risultato['ospite']['somma_centrocampisti'], $risultato['ospite']['modificatori']['centrocampo'],
            0,
            champions_colonne_extra($extra, $idCasa, $idOspite, $idOspite),
            $risultato['ospite']['totale_giocatori'], $risultato['casa']['totale_giocatori']
        ));

        $championsElaborate++;
    }

    // --------------------------------------------------------
    // ALL STAR GAME
    // --------------------------------------------------------
    if (asg_in_giornata($stagione, $giornata)) {
        $idCasa   = ASG_ID_EST;
        $idOspite = ASG_ID_OVEST;
        $tabAsg   = ASG_TAB_FORMAZIONI;
        $warnAsg  = [];
        try {
            asg_controlla_formazione($stagione, $giornata, $idCasa);
            asg_controlla_formazione($stagione, $giornata, $idOspite);
            $ngCasa = []; $ngOspite = [];
            $formazioneCasa   = carica_formazione($conn, $stagione, $giornata, $idCasa,   $warnAsg, $ngCasa,   $maxSostituzioniMovimento, $maxSostituzioniPortiere, $configUfficio, $tabAsg);
            $formazioneOspite = carica_formazione($conn, $stagione, $giornata, $idOspite, $warnAsg, $ngOspite, $maxSostituzioniMovimento, $maxSostituzioniPortiere, $configUfficio, $tabAsg);

            foreach ([$idCasa, $idOspite] as $idL) {
                if (!asg_stato_lato($stagione, $giornata, $idL)["inviata"]) {
                    $warnAsg[] = "formazione " . asg_nome_lato($idL) . " non inviata: usata l'ultima bozza salvata";
                }
            }
            foreach ($warnAsg as $w) $warning[] = "All Star Game - $w";

            $risultato = CalcolatoreVoti::calcolaPartita($formazioneCasa, $formazioneOspite, $config);

            $scriviAltre(fn() => salva_voti_squadra($conn, $stagione, $giornata, $idCasa,   $formazioneCasa,   $risultato['casa'],   ASG_TAB_VOTI));
            $scriviAltre(fn() => salva_voti_squadra($conn, $stagione, $giornata, $idOspite, $formazioneOspite, $risultato['ospite'], ASG_TAB_VOTI));
            $scriviAltre(fn() => salva_non_giocanti($conn, $stagione, $giornata, $idCasa,   $ngCasa,   ASG_TAB_VOTI));
            $scriviAltre(fn() => salva_non_giocanti($conn, $stagione, $giornata, $idOspite, $ngOspite, ASG_TAB_VOTI));

            // Campo neutro: nessun fattore casa
            $fattoreCampoCasa = 0;
            if (ASG_FATTORE_CASA_APPLICATO && $fattoreCasaValore != 0) {
                $fattoreCampoCasa = (int) round($fattoreCasaValore);
                $risultato['casa']['totale_squadra'] = round($risultato['casa']['totale_squadra'] + $fattoreCasaValore, 2);
            }

            $golfCasa   = gol_da_punteggio($risultato['casa']['totale_squadra'], $fasceGolPunteggio);
            $golfOspite = gol_da_punteggio($risultato['ospite']['totale_squadra'], $fasceGolPunteggio);
            $esitoGol = CalcolatoreVoti::applicaRegoleGolPartita(
                $risultato['casa']['totale_squadra'], $risultato['ospite']['totale_squadra'],
                $golfCasa, $golfOspite, $regoleGol
            );
            if ($esitoGol['regola'] !== null) {
                $warning[] = "All Star Game - regola gol {$esitoGol['regola']} - {$esitoGol['nota']} ($golfCasa-$golfOspite → {$esitoGol['golf_casa']}-{$esitoGol['golf_ospite']})";
            }
            $golfCasa   = $esitoGol['golf_casa'];
            $golfOspite = $esitoGol['golf_ospite'];

            // Supplementari e rigori in caso di parità (stessa gestione della Champions)
            $extra = null;
            $caricaStat = fn(int $idG) => carica_stat_giocatore($conn, $stagione, $giornata, $idG);
            try {
                $extra = champions_valuta_extra(
                    $stagione, $giornata, ASG_CODICE_TURNO, 1, $idCasa, $idOspite, $golfCasa, $golfOspite,
                    $risultato['casa']['totale_squadra'], $risultato['ospite']['totale_squadra'],
                    $formazioneCasa, $formazioneOspite, $tabAsg, $tabAsg,
                    $config, $caricaStat, $warning, ASG_TAB_RIGORISTI, "All Star Game"
                );
            } catch (Throwable $e) {
                $warning[] = "All Star Game: supplementari/rigori non calcolati ({$e->getMessage()})";
            }

            if ($correttivo) {
                $asgNuovi[] = [
                    'girone' => ASG_CODICE_TURNO, 'casa' => $idCasa, 'ospite' => $idOspite,
                    'ft_casa' => $risultato['casa']['totale_squadra'], 'ft_ospite' => $risultato['ospite']['totale_squadra'],
                    'golf_casa' => $golfCasa, 'golf_ospite' => $golfOspite,
                    'passa_casa'   => champions_colonne_extra($extra, $idCasa, $idOspite, $idCasa)['passa'],
                    'passa_ospite' => champions_colonne_extra($extra, $idCasa, $idOspite, $idOspite)['passa'],
                    'mod_casa'   => rc_modificatori_nuovi($risultato['casa'], $fattoreCampoCasa),
                    'mod_ospite' => rc_modificatori_nuovi($risultato['ospite'], 0),
                ];
            }
            $scriviAltre(fn() => asg_salva_riga_risultato(
                $conn, $stagione, $giornata, $idCasa, $idOspite,
                $risultato['casa']['totale_squadra'], $risultato['ospite']['totale_squadra'], $golfCasa, $golfOspite,
                (int) round(-$risultato['ospite']['modificatori']['difesa']), (int) round(-$risultato['casa']['modificatori']['difesa']),
                $risultato['casa']['modificatori']['attacco'],
                $risultato['casa']['numero_centrocampisti'], $risultato['casa']['somma_centrocampisti'], $risultato['casa']['modificatori']['centrocampo'],
                $fattoreCampoCasa, champions_colonne_extra($extra, $idCasa, $idOspite, $idCasa)
            ));
            $scriviAltre(fn() => asg_salva_riga_risultato(
                $conn, $stagione, $giornata, $idOspite, $idCasa,
                $risultato['ospite']['totale_squadra'], $risultato['casa']['totale_squadra'], $golfOspite, $golfCasa,
                (int) round(-$risultato['casa']['modificatori']['difesa']), (int) round(-$risultato['ospite']['modificatori']['difesa']),
                $risultato['ospite']['modificatori']['attacco'],
                $risultato['ospite']['numero_centrocampisti'], $risultato['ospite']['somma_centrocampisti'], $risultato['ospite']['modificatori']['centrocampo'],
                0, champions_colonne_extra($extra, $idCasa, $idOspite, $idOspite)
            ));
            $asgElaborate++;
        } catch (Throwable $e) {
            $asgSaltate[] = "All Star Game: " . $e->getMessage();
        }
    }

    // --------------------------------------------------------
    // RICALCOLO CORRETTIVO: confronto prima/dopo e impatti. Letture SOLTANTO:
    // vanno eseguite PRIMA di applicare le scritture (altrimenti il "prima" sarebbe già
    // stato sovrascritto).
    // --------------------------------------------------------
    $confronto = null;
    $impatti   = [];
    if ($correttivo) {
        $confrontoPartite   = rc_confronto_partite($stagione, $giornata, $partiteNuove);
        $confrontoGiocatori = rc_confronto_giocatori($stagione, $giornata, $righeVotiNuove);
        $classificaRc       = rc_confronto_classifica($stagione, $giornata, $ultimaChiusa, $partiteNuove);
        $impatti = rc_impatti_altre_competizioni(
            $stagione, $giornata, $ultimaChiusa, $classificaRc,
            $champNuovi, $championsSaltate, $asgNuovi, $asgSaltate,
            $confrontoGiocatori["variazioni_presenza"], $partiteNuove
        );
        unset($classificaRc["_per_giornata"], $confrontoGiocatori["variazioni_presenza"]);
        $confronto = [
            "partite"    => $confrontoPartite,
            "giocatori"  => $confrontoGiocatori,
            "classifica" => $classificaRc,
        ];

        // Un ricalcolo parziale lascerebbe la giornata incoerente (alcune partite con i dati
        // vecchi, altre con i nuovi): si applica solo se TUTTE le partite sono state ricalcolate.
        if ($modalita === "ricalcolo_chiusa" && $partiteSaltate) {
            mysqli_rollback($conn);
            $rilascia();
            api_error("Ricalcolo non applicato: alcune partite non sono state calcolate ("
                    . implode("; ", $partiteSaltate) . "). Nessun dato è stato modificato.", 409);
        }
    }

    // Applicazione delle scritture del campionato accodate (solo ricalcolo_chiusa)
    if ($modalita === "ricalcolo_chiusa") {
        foreach ($codaScritture as $scrittura) $scrittura();
    }

    mysqli_commit($conn);
} catch (Throwable $e) {
    mysqli_rollback($conn);
    if ($modalita === "ricalcolo_chiusa") {
        $rilascia();
        api_error("Errore durante il ricalcolo: " . $e->getMessage()
                . ". Le tabelle non sono transazionali: la giornata potrebbe essere stata aggiornata solo in parte, "
                . "rilanciare il ricalcolo correttivo.", 500);
    }
    api_error("Errore durante il calcolo: " . $e->getMessage(), 500);
}

// ------------------------------------------------------------
// Risposta del ricalcolo correttivo (anteprima / applicazione)
// ------------------------------------------------------------
if ($correttivo) {
    $passi  = [];
    $avvisi = [];
    $erroreAgg = null;

    if ($modalita === "ricalcolo_chiusa") {
        // Tabelle aggregate ricostruite fino all'ULTIMA giornata chiusa (non fino alla giornata
        // ricalcolata): la classifica deve restare coerente con tutte le giornate chiuse.
        $passiDef = [
            ["statistiche", "Statistiche giocatori", function () use ($conn, $stagione, $ultimaChiusa) {
                $n = agg_statistiche($conn, $stagione, $ultimaChiusa);
                return "$n giocatori (fino alla giornata $ultimaChiusa)";
            }],
            ["generale", "Classifica generale", function () use ($conn, $stagione, $ultimaChiusa) {
                $n = agg_generale($conn, $stagione, $ultimaChiusa);
                return "$n squadre (fino alla giornata $ultimaChiusa)";
            }],
            ["top_flop", "Top 11 / Flop 11", function () use ($conn, $stagione, &$avvisi) {
                $av = agg_top_flop($conn, $stagione);
                foreach ($av as $a) $avvisi[] = $a;
                return empty($av) ? "completi" : count($av) . " avvisi";
            }],
        ];
        foreach ($passiDef as [$codice, $etichetta, $fn]) {
            try {
                $passi[] = ["codice" => $codice, "etichetta" => $etichetta, "ok" => true, "dettaglio" => $fn()];
            } catch (Throwable $e) {
                $passi[] = ["codice" => $codice, "etichetta" => $etichetta, "ok" => false, "errore" => $e->getMessage()];
                $erroreAgg = "$etichetta: " . $e->getMessage()
                           . " — voti e risultati della giornata sono stati ricalcolati ma le classifiche non sono allineate: rilanciare il ricalcolo correttivo.";
                break;
            }
        }
        $rilascia();
    }

    api_success([
        "ok"                  => $erroreAgg === null,
        "errore"              => $erroreAgg,
        "modalita"            => $modalita,
        "applicato"           => $modalita === "ricalcolo_chiusa" && $erroreAgg === null,
        "applicabile"         => empty($partiteSaltate),
        "stagione"            => $stagione,
        "giornata"            => $giornata,
        "ultima_chiusa"       => $ultimaChiusa,
        "partite_elaborate"   => $partiteElaborate,
        "partite_saltate"     => $partiteSaltate,
        "confronto"           => $confronto,
        "impatti_altre_competizioni" => $impatti,
        "nota_altre_competizioni" => "Il ricalcolo correttivo non modifica Champions League, All Star Game, "
            . "mercati e altri dati collegati: gli impatti elencati sono solo segnalati e andranno gestiti a parte.",
        "passi"               => $passi,
        "avvisi"              => $avvisi,
        "warning"             => $warning,
    ]);
}

api_success([
    "ok"                => true,
    "stagione"          => $stagione,
    "giornata"          => $giornata,
    "partite_elaborate" => $partiteElaborate,
    "partite_saltate"   => $partiteSaltate,
    "champions_elaborate" => $championsElaborate,
    "champions_saltate"   => $championsSaltate,
    "all_star_game_elaborata" => $asgElaborate,
    "all_star_game_saltata"   => $asgSaltate,
    "warning"           => $warning,
]);
