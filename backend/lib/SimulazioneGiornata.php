<?php
// ============================================================
// backend/lib/SimulazioneGiornata.php
//
// Simulazione del calcolo della giornata IN CORSO con i voti
// disponibili al momento (pagina "LIVE Giornata in corso").
//
// Riusa il motore CalcolatoreVoti::calcolaPartita() e la stessa
// configurazione di calcolo della fase 2 (RegoleCalcolo.php), ma NON
// scrive mai su NEW_VOTI / NEW_RISULTATI: salva su
//   - NEW_SIMULAZIONE_VOTI       (voti per giocatore)
//   - NEW_SIMULAZIONE_RISULTATI  (risultati, due righe per partita)
// ricostruite da zero ad ogni esecuzione. L'editing manuale vive in
//   - NEW_SIMULAZIONE_EDIT
// (vedi Script DB/NEW_SIMULAZIONE.sql).
//
// CHAMPIONS: le partite del turno di Champions della giornata si simulano
// con lo stesso motore ($competizione = 'CHAMP'), con la formazione
// Champions distinta se ammessa e salvata (altrimenti quella di
// campionato), e salvano su NEW_SIMULAZIONE_VOTI_CHAMP /
// NEW_SIMULAZIONE_RISULTATI_CHAMP. L'editing manuale dei voti
// (NEW_SIMULAZIONE_EDIT) è unico: riguarda il giocatore e vale per
// entrambe le competizioni.
//
// SUPPLEMENTARI E RIGORI (Champions): se il turno li prevede e la sfida è
// in parità, la simulazione calcola anche supplementari e calci di rigore
// (lib/ChampionsSupplementari.php) con i voti della simulazione (reale,
// manuale o 6 provvisorio) e li salva nelle colonne supp_* / rig_* / passa /
// dett_extra di NEW_SIMULAZIONE_RISULTATI_CHAMP.
//
// Le regole di sostituzione/riserva d'ufficio/fattore casa/fasce gol
// sono quelle di backend/admin/calcolo_giornata.php (le funzioni sono
// riscritte qui con prefisso sim_ per non modificare il calcolo reale).
//
// TRATTAMENTO DEL GIOCATORE SENZA VOTO (per ogni giocatore, in ordine):
//   1. esiste la riga in NEW_VOTI_SERIE_A per la giornata → dato REALE
//      (voti Italia, definitivi; se è un SV segue la normale sostituzione
//      da panchina/d'ufficio);
//   1b. altrimenti esiste la riga in NEW_VOTI_FANTACALCIO (sheet
//      "Fantacalcio" dello stesso file xlsx, voti PARZIALI disponibili a
//      fine partita) → dato FANTACALCIO (fantacalcio = 1): è la fonte
//      primaria dopo i voti Italia e prevale su editing manuale, API e 6;
//      come per il dato reale un SV segue la normale sostituzione;
//   2. la squadra di Serie A del giocatore HA GIÀ GIOCATO (esiste
//      almeno un voto, Italia o Fantacalcio, per quella squadra nella
//      giornata) ma il giocatore non ha riga → senza voto → va SOSTITUITO;
//   3. la squadra di Serie A DEVE ANCORA GIOCARE (nessun voto per la
//      squadra):
//        a. se c'è un editing manuale (NEW_SIMULAZIONE_EDIT) →
//           voto/dati manuali (manuale = 1): PREVALE su dato API e 6;
//        b. se ci sono statistiche API del giocatore (NEW_API_STATISTICHE,
//           associate tramite NEW_API_MAPPING_GIOCATORI) e ha giocato →
//           voto stimato dal rating API (vedi sim_api_voto) + bonus/malus
//           delle statistiche (api = 1); se la partita è ancora in corso il
//           dato è PARZIALE (parziale = 1) e si aggiorna a ogni
//           sincronizzazione; a partita conclusa chi ha giocato pochi minuti
//           (soglia sv_minuti_max) è senza voto;
//        c. partita conclusa secondo l'API, giocatore associato ma non sceso
//           in campo → senza voto → va SOSTITUITO;
//        d. altrimenti 6 PROVVISORIO (provvisorio = 1), nessun bonus.
//   Il dato API NON blocca l'editing manuale: l'utente può correggere il voto
//   (l'API non fornisce il fantavoto) finché non arriva il voto reale.
//   Se la squadra di Serie A del giocatore non è determinabile si
//   applica il punto 3 (con un avviso).
//
// Anche un panchinaro candidato alla sostituzione segue le stesse
// regole: se la sua squadra deve ancora giocare entra con il suo 6
// provvisorio (o con l'editing manuale), evidenziato come tale.
//
// Richiede connect.php (query_one / query_all) già incluso dal
// chiamante.
// ============================================================
require_once __DIR__ . "/CalcolatoreVoti.php";
require_once __DIR__ . "/RegoleCalcolo.php";
require_once __DIR__ . "/FormazioniChampions.php";
require_once __DIR__ . "/ChampionsSupplementari.php";
require_once __DIR__ . "/AllStarGame.php";
require_once __DIR__ . "/FormazioniAutomatiche.php";

const SIM_VOTO_PROVVISORIO = 6.0;

// Tabelle di simulazione per competizione ('CAMP' | 'CHAMP')
function sim_tabelle(string $competizione): array
{
    if ($competizione === 'ASG') return ['voti' => ASG_TAB_SIM_VOTI, 'ris' => ASG_TAB_SIM_RISULTATI];
    return $competizione === 'CHAMP'
        ? ['voti' => 'NEW_SIMULAZIONE_VOTI_CHAMP', 'ris' => 'NEW_SIMULAZIONE_RISULTATI_CHAMP']
        : ['voti' => 'NEW_SIMULAZIONE_VOTI',       'ris' => 'NEW_SIMULAZIONE_RISULTATI'];
}

// Nome squadra normalizzato per i confronti (maiuscolo, senza spazi ai lati)
function sim_norm(?string $s): string
{
    $s = trim((string) $s);
    return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s);
}

// La tabella esiste? (verifica in cache: il codice resta valido se le tabelle API non sono state create)
function sim_tabella_esiste(string $tabella): bool
{
    static $cache = [];
    if (!isset($cache[$tabella])) {
        global $conn;
        $r = @mysqli_query($conn, "SHOW TABLES LIKE '" . mysqli_real_escape_string($conn, $tabella) . "'");
        $cache[$tabella] = $r && mysqli_num_rows($r) > 0;
    }
    return $cache[$tabella];
}

// La tabella dei voti simulati ha le colonne api / parziale? (migrazione_simulazione_api.sql)
function sim_colonne_api(string $tabVoti): bool
{
    static $cache = [];
    if (!isset($cache[$tabVoti])) {
        global $conn;
        $r = @mysqli_query($conn, "SHOW COLUMNS FROM $tabVoti LIKE 'parziale'");
        $cache[$tabVoti] = $r && mysqli_num_rows($r) > 0;
    }
    return $cache[$tabVoti];
}

// La tabella dei voti simulati ha la colonna fantacalcio? (migrazione_voti_fantacalcio.sql)
function sim_colonne_fanta(string $tabVoti): bool
{
    static $cache = [];
    if (!isset($cache[$tabVoti])) {
        global $conn;
        $r = @mysqli_query($conn, "SHOW COLUMNS FROM $tabVoti LIKE 'fantacalcio'");
        $cache[$tabVoti] = $r && mysqli_num_rows($r) > 0;
    }
    return $cache[$tabVoti];
}

// Giornata di Serie A corrispondente a una giornata di fantacampionato
// (serie_a = fanta + GIORNATA_SERIE_A_INIZIO - 1, come ds_inizio_giornata()).
function sim_giornata_serie_a(int $stagione, int $giornata): int
{
    $par = query_one("SELECT valore FROM NEW_PARAMETRI_STAGIONE
                      WHERE stagione = $stagione AND codice = 'GIORNATA_SERIE_A_INIZIO'");
    $v = $par ? trim((string) $par['valore']) : '';
    $inizio = ($v !== '' && ctype_digit($v) && (int) $v >= 1) ? (int) $v : 1;
    return $giornata + $inizio - 1;
}

// Stati API delle partite in corso e concluse (codici brevi di API-Football)
const SIM_STATI_API_IN_CORSO = ['1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE', 'INT'];
const SIM_STATI_API_FINALI   = ['FT', 'AET', 'PEN'];

// ------------------------------------------------------------
// Conversione del rating API in voto base (da usare per i giocatori con statistiche API)
//
// La regola deriva dal confronto, su 1.416 giocatori-partita di 5 giornate (Serie A 4-8), fra il
// "voto" di NEW_VOTI_SERIE_A e il rating di API-Football (NEW_API_STATISTICHE.voto_api):
//
//   voto = limita( arrotonda_a_0,5(  2,97 + 0,43 × rating
//                                  + 0,61 × (gol + rigori segnati) + 0,38 × assist
//                                  − 0,84 × rigori sbagliati + 0,83 × rigori parati
//                                  − 0,87 × espulsione ),  4, 9 )
//
// Fuori campione (addestrando su 4 giornate e provando sulla quinta): errore medio 0,33 punti,
// 90% dei voti entro ±0,5, bias nullo (con "sempre 6": 0,47 e 77%). Il bonus/malus delle
// statistiche si somma poi nel calcolo, come per i voti reali.
//
// Soglia "senza voto": a partita conclusa, chi ha giocato al massimo 11 minuti (secondo l'API) è SV,
// salvo chi ha segnato: 97,9% di concordanza con i voti ufficiali su 1.541 giocatori con minuti.
//
// Opzioni di config_api_football.php:
//   voto_conversione  "formula" (default) | "rating" (rating arrotondato a 0,5) | "sei" (sempre 6)
//   voto_formula      coefficienti alternativi (facoltativo, chiavi come SIM_API_FORMULA_DEFAULT)
//   sv_minuti_max     soglia dei minuti per il senza voto (default 11; 0 = disattivata)
// ------------------------------------------------------------
const SIM_API_FORMULA_DEFAULT = [
    'intercetta' => 2.97, 'rating' => 0.43, 'gol' => 0.61, 'assist' => 0.38,
    'rigore_sbagliato' => -0.84, 'rigore_parato' => 0.83, 'espulsione' => -0.87,
    'min' => 4.0, 'max' => 9.0, 'passo' => 0.5,
];
const SIM_API_SV_MINUTI_DEFAULT = 11;

// Configurazione della conversione (letta una sola volta)
function sim_api_conversione(): array
{
    static $c = null;
    if ($c === null) {
        require_once __DIR__ . '/ApiFootballClient.php';
        $modo = af_cfg('voto_conversione', null);
        if ($modo === null) $modo = af_cfg('voto_base_da_rating', false) ? 'rating' : 'formula';   // vecchia opzione
        $modo = strtolower(trim((string) $modo));
        if (!in_array($modo, ['formula', 'rating', 'sei'], true)) $modo = 'formula';

        $f = SIM_API_FORMULA_DEFAULT;
        $custom = af_cfg('voto_formula', []);
        if (is_array($custom)) {
            foreach ($f as $k => $v) {
                if (isset($custom[$k]) && is_numeric($custom[$k])) $f[$k] = (float) $custom[$k];
            }
        }
        $sv = af_cfg('sv_minuti_max', SIM_API_SV_MINUTI_DEFAULT);
        $sv = is_numeric($sv) ? max(0, (int) $sv) : SIM_API_SV_MINUTI_DEFAULT;
        $c = ['modo' => $modo, 'formula' => $f, 'sv_minuti_max' => $sv];
    }
    return $c;
}

// Voto base di un giocatore con statistiche API (rating + eventi). Senza rating: 6.
function sim_api_voto(array $a): float
{
    $c = sim_api_conversione();
    $rating = isset($a['voto_api']) && $a['voto_api'] !== null ? (float) $a['voto_api'] : 0.0;
    if ($c['modo'] === 'sei' || $rating <= 0) return SIM_VOTO_PROVVISORIO;

    $f = $c['formula'];
    if ($c['modo'] === 'rating') {
        return max($f['min'], min($f['max'], round($rating * 2) / 2));
    }
    $x = $f['intercetta'] + $f['rating'] * $rating
       + $f['gol'] * ((int) $a['gf'] + (int) $a['rf'])
       + $f['assist'] * (int) $a['ass']
       + $f['rigore_sbagliato'] * (int) $a['rs']
       + $f['rigore_parato'] * (int) $a['rp']
       + $f['espulsione'] * min(1, (int) $a['esp']);
    $passo = $f['passo'] > 0 ? $f['passo'] : 0.5;
    return max($f['min'], min($f['max'], round($x / $passo) * $passo));
}

// Il giocatore ha giocato troppo poco per avere un voto (senza voto)? Vale solo a partita conclusa.
// Chi ha segnato (gol o rigore) conserva il voto: nei dati ufficiali non esistono SV con gol.
function sim_api_e_sv(array $a): bool
{
    $soglia = sim_api_conversione()['sv_minuti_max'];
    if ($soglia <= 0 || (int) $a['minuti'] > $soglia) return false;
    return ((int) $a['gf'] + (int) $a['rf']) === 0;
}

// ------------------------------------------------------------
// Statistiche API della giornata (se le tabelle NEW_API_* esistono):
//   stat     id_giocatore => riga di NEW_API_STATISTICHE (+ 'parziale')
//   mappati  id_giocatore => true (associato a un giocatore del fornitore)
//   finite   squadre (nome normalizzato) la cui partita è CONCLUSA con statistiche salvate
//   in_corso squadre la cui partita è IN CORSO con statistiche parziali salvate
// ------------------------------------------------------------
function sim_api_dati(int $stagione, int $giornata): array
{
    $vuoto = ['stat' => [], 'mappati' => [], 'finite' => [], 'in_corso' => []];
    foreach (['NEW_API_PARTITE', 'NEW_API_STATISTICHE', 'NEW_API_MAPPING_GIOCATORI'] as $t) {
        if (!sim_tabella_esiste($t)) return $vuoto;
    }

    $gsa = sim_giornata_serie_a($stagione, $giornata);
    $partite = query_all("SELECT p.api_fixture_id, p.api_stato, c.squadra_casa, c.squadra_ospite
                          FROM NEW_API_PARTITE p
                          JOIN NEW_CALENDARIO_SERIE_A c ON c.stagione = p.stagione AND c.giornata = p.giornata AND c.n_partita = p.n_partita
                          WHERE p.stagione = $stagione AND p.giornata = $gsa
                            AND p.api_fixture_id IS NOT NULL AND p.n_giocatori > 0");
    if (!$partite) return $vuoto;

    $out = $vuoto;
    $parziale = [];   // fixture => bool
    foreach ($partite as $p) {
        $stato = (string) $p['api_stato'];
        if (in_array($stato, SIM_STATI_API_FINALI, true)) {
            $parziale[(int) $p['api_fixture_id']] = false;
            $out['finite'][sim_norm($p['squadra_casa'])] = true;
            $out['finite'][sim_norm($p['squadra_ospite'])] = true;
        } elseif (in_array($stato, SIM_STATI_API_IN_CORSO, true)) {
            $parziale[(int) $p['api_fixture_id']] = true;
            $out['in_corso'][sim_norm($p['squadra_casa'])] = true;
            $out['in_corso'][sim_norm($p['squadra_ospite'])] = true;
        }
    }
    if (!$parziale) return $vuoto;

    $ids = implode(',', array_keys($parziale));
    foreach (query_all("SELECT m.id_giocatore, s.api_fixture_id, s.presente, s.minuti, s.voto_api,
                               s.gf, s.gs, s.rp, s.rs, s.rf, s.au, s.amm, s.esp, s.ass
                        FROM NEW_API_STATISTICHE s
                        JOIN NEW_API_MAPPING_GIOCATORI m ON m.stagione = s.stagione AND m.api_player_id = s.api_player_id
                        WHERE s.stagione = $stagione AND s.api_fixture_id IN ($ids) AND m.id_giocatore IS NOT NULL") as $r) {
        $id = (int) $r['id_giocatore'];
        $r['parziale'] = $parziale[(int) $r['api_fixture_id']] ?? false;
        // un giocatore in più partite della giornata (non dovrebbe accadere): prevale chi ha giocato
        if (!isset($out['stat'][$id]) || ($r['presente'] === 'Y' && $out['stat'][$id]['presente'] !== 'Y')) {
            $out['stat'][$id] = $r;
        }
    }
    foreach (query_all("SELECT id_giocatore FROM NEW_API_MAPPING_GIOCATORI
                        WHERE stagione = $stagione AND id_giocatore IS NOT NULL") as $r) {
        $out['mappati'][(int) $r['id_giocatore']] = true;
    }
    return $out;
}

// ------------------------------------------------------------
// Contesto di calcolo (letture preliminari, una volta sola)
// ------------------------------------------------------------

// id_giocatore => nome squadra di Serie A. Base: staging dell'asta
// (NEW_GIOCATORI_BASE_ASTA); l'ultima squadra con cui il giocatore
// compare in NEW_VOTI_SERIE_A prevale (gestisce i trasferimenti).
function sim_squadre_serie_a_giocatori(int $stagione): array
{
    $mappa = [];
    foreach (query_all("SELECT id_giocatore, squadra_serie_a AS squadra
                        FROM NEW_GIOCATORI_BASE_ASTA WHERE stagione = $stagione") as $r) {
        $mappa[(int) $r['id_giocatore']] = $r['squadra'];
    }
    // Voti Italia e Fantacalcio in ordine di giornata (a parità di giornata
    // prevale il voto Italia, definitivo)
    $q = "SELECT id_giocatore, squadra, giornata, 1 AS pri FROM NEW_VOTI_SERIE_A WHERE stagione = $stagione";
    if (sim_tabella_esiste('NEW_VOTI_FANTACALCIO')) {
        $q .= " UNION ALL SELECT id_giocatore, squadra, giornata, 0 AS pri FROM NEW_VOTI_FANTACALCIO WHERE stagione = $stagione";
    }
    foreach (query_all($q . " ORDER BY giornata, pri") as $r) {
        $mappa[(int) $r['id_giocatore']] = $r['squadra'];
    }
    return $mappa;
}

// Contesto: voti Serie A della giornata, squadre già scese in campo,
// squadra di Serie A di ogni giocatore, editing manuale, statistiche API.
function sim_contesto(int $stagione, int $giornata): array
{
    $voti = [];
    $giocate = [];
    foreach (query_all("SELECT id_giocatore, squadra, voto, sv, gf, gs, rp, rs, rf, au, amm, esp, ass
                        FROM NEW_VOTI_SERIE_A
                        WHERE stagione = $stagione AND giornata = $giornata") as $r) {
        $voti[(int) $r['id_giocatore']] = $r;
        $giocate[sim_norm($r['squadra'])] = true;
    }

    // Voti Fantacalcio (fonte parziale, seconda dopo Italia): la tabella può
    // non esistere ancora (migrazione_voti_fantacalcio.sql). Anche le squadre
    // con voti Fantacalcio risultano "già scese in campo".
    $fanta = [];
    if (sim_tabella_esiste('NEW_VOTI_FANTACALCIO')) {
        foreach (query_all("SELECT id_giocatore, squadra, voto, sv, gf, gs, rp, rs, rf, au, amm, esp, ass
                            FROM NEW_VOTI_FANTACALCIO
                            WHERE stagione = $stagione AND giornata = $giornata") as $r) {
            $fanta[(int) $r['id_giocatore']] = $r;
            $giocate[sim_norm($r['squadra'])] = true;
        }
    }

    $edit = [];
    foreach (query_all("SELECT id_giocatore, voto, gf, gs, rp, rs, rf, au, amm, esp, ass
                        FROM NEW_SIMULAZIONE_EDIT
                        WHERE stagione = $stagione AND giornata = $giornata") as $r) {
        $edit[(int) $r['id_giocatore']] = $r;
    }

    return [
        'voti'    => $voti,
        'fanta'   => $fanta,
        'giocate' => $giocate,
        'squadre' => sim_squadre_serie_a_giocatori($stagione),
        'edit'    => $edit,
        'api'     => sim_api_dati($stagione, $giornata),
    ];
}

// La squadra di Serie A del giocatore ha già giocato nella giornata?
// null se la squadra non è determinabile.
function sim_squadra_ha_giocato(array $ctx, int $idGiocatore): ?bool
{
    $squadra = $ctx['squadre'][$idGiocatore] ?? null;
    if ($squadra === null || trim((string) $squadra) === '') return null;
    return isset($ctx['giocate'][sim_norm($squadra)]);
}

// Il giocatore è editabile? Solo se non ha già il voto reale e per la sua
// squadra di Serie A non sono ancora stati importati i voti ufficiali.
// I dati delle statistiche API NON bloccano l'editing (il voto vero non è
// disponibile via API).
// Ritorna [bool, motivo|null]
function sim_giocatore_modificabile(array $ctx, int $idGiocatore): array
{
    if (isset($ctx['voti'][$idGiocatore])) {
        return [false, "Il giocatore ha già un voto reale per la giornata"];
    }
    if (isset($ctx['fanta'][$idGiocatore])) {
        return [false, "Il giocatore ha già un voto Fantacalcio per la giornata: la fonte prevale su editing manuale e API (si aggiorna con i voti Italia)"];
    }
    if (sim_squadra_ha_giocato($ctx, $idGiocatore) === true) {
        return [false, "La squadra di Serie A del giocatore ha già giocato: il voto reale prevale"];
    }
    return [true, null];
}

// ------------------------------------------------------------
// Panchinari che NON possono più entrare
//
// Un panchinaro entra solo al posto di un titolare dello STESSO reparto
// che resta senza voto (vedi sim_carica_formazione). Se ogni titolare del
// reparto ha già il voto ufficiale (Italia o Fantacalcio, non SV) nessuno
// può più essere sostituito e i panchinari di quel reparto non potranno
// entrare: l'editing manuale non avrebbe alcun effetto, quindi è negato.
// Stesso discorso se i panchinari che lo precedono (ordine di maglia) con
// voto ufficiale assorbono già tutti i posti liberi, o se i limiti di
// sostituzione sono esauriti.
// ------------------------------------------------------------

// Parametri di sostituzione/riserva d'ufficio della stagione (stessi della simulazione)
function sim_config_sostituzioni($conn, int $stagione): array
{
    $config = caricaConfigurazioneCalcolo($conn, $stagione);
    return [
        'max_movimento' => (int) ($config['parametri']['SOSTITUZIONI_MAX_MOVIMENTO'] ?? 5),
        'max_portiere'  => (int) ($config['parametri']['SOSTITUZIONI_MAX_PORTIERE'] ?? 1),
        'ufficio' => [
            'max'            => max(0, (int) sim_parametro_numerico($config, 'RISERVE_UFFICIO_MAX', 1)),
            'voto_portiere'  => sim_parametro_numerico($config, 'VOTO_UFFICIO_PORTIERE', 3),
            'voto_movimento' => sim_parametro_numerico($config, 'VOTO_UFFICIO_MOVIMENTO', 4),
            'voto_ammonito'  => sim_parametro_numerico($config, 'VOTO_UFFICIO_AMMONITO', 5),
        ],
    ];
}

// Il dato del giocatore è ufficiale (voto Italia/Fantacalcio, o squadra di Serie A già scesa in campo)?
// Un dato ufficiale non cambia più: né l'editing né l'API possono modificarlo.
function sim_dato_ufficiale(array $ctx, int $idGiocatore): bool
{
    return isset($ctx['voti'][$idGiocatore])
        || isset($ctx['fanta'][$idGiocatore])
        || sim_squadra_ha_giocato($ctx, $idGiocatore) === true;
}

// Riga voto fittizia per lo scenario "migliore per l'ingresso": con voto o senza voto
function sim_riga_scenario(bool $senzaVoto): array
{
    return ['voto' => $senzaVoto ? null : SIM_VOTO_PROVVISORIO, 'sv' => $senzaVoto ? 'Y' : 'N',
            'gf' => 0, 'gs' => 0, 'rp' => 0, 'rs' => 0, 'rf' => 0, 'au' => 0, 'amm' => 0, 'esp' => 0, 'ass' => 0];
}

/**
 * Panchinari senza dato ufficiale che non hanno alcuna possibilità di entrare.
 * Per ogni panchinaro si simula lo scenario più favorevole al suo ingresso: i titolari
 * del suo reparto ancora "aperti" restano senza voto, quelli degli altri reparti hanno
 * voto, i panchinari che lo precedono nel reparto e non hanno dato ufficiale sono senza
 * voto; titolari e panchinari con dato ufficiale restano com'è. Se neppure così entra
 * (stessa logica e stessi limiti di sim_carica_formazione) non può entrare.
 *
 * @param array $righe formazione della squadra: id_giocatore, maglia, ruolo, descrizione
 * @return array id panchinaro => motivo del blocco
 */
function sim_panchinari_bloccati(array $ctx, array $righe, array $cfg): array
{
    $tutti = [];
    foreach ($righe as $r) {
        $tutti[] = [
            'id_giocatore' => (int) $r['id_giocatore'],
            'maglia'       => (int) $r['maglia'],
            'ruolo'        => (int) $r['ruolo'],
            'descrizione'  => (string) ($r['descrizione'] ?? $r['giocatore'] ?? ''),
        ];
    }
    $titolari = array_values(array_filter($tutti, fn($r) => $r['maglia'] >= 1 && $r['maglia'] <= 11));
    $panchina = array_values(array_filter($tutti, fn($r) => $r['maglia'] > 11));
    if (!$titolari || !$panchina) return [];

    $bloccati = [];
    foreach ($panchina as $i => $b) {
        $id    = $b['id_giocatore'];
        $ruolo = $b['ruolo'];
        if ($ruolo < 1 || $ruolo > 4) continue;
        if (sim_dato_ufficiale($ctx, $id)) continue;   // già non modificabile per il suo dato ufficiale

        // C'è almeno un titolare del reparto che può ancora restare senza voto?
        $titolariAperti = 0;
        $w0 = [];
        foreach ($titolari as $t) {
            if ($t['ruolo'] !== $ruolo) continue;
            if (!sim_dato_ufficiale($ctx, $t['id_giocatore'])
                || sim_stat_giocatore($ctx, $t['id_giocatore'], $w0, $t['descrizione'])['sv']) {
                $titolariAperti++;
            }
        }

        // Scenario più favorevole all'ingresso di questo panchinaro
        $scen = $ctx;
        foreach ($titolari as $t) {
            if (sim_dato_ufficiale($ctx, $t['id_giocatore'])) continue;
            $scen['voti'][$t['id_giocatore']] = sim_riga_scenario($t['ruolo'] === $ruolo);
        }
        foreach ($panchina as $j => $p) {
            if ($p['ruolo'] !== $ruolo || sim_dato_ufficiale($ctx, $p['id_giocatore'])) continue;
            if ($j < $i)       $scen['voti'][$p['id_giocatore']] = sim_riga_scenario(true);    // lo precede: non gli toglie il posto
            elseif ($j === $i) $scen['voti'][$p['id_giocatore']] = sim_riga_scenario(false);   // lui: ha un voto, quindi può entrare
        }

        try {
            $w = []; $ng = [];
            $f = sim_carica_formazione($scen, 0, 0, 0, $w, $ng, $cfg['max_movimento'], $cfg['max_portiere'],
                                       $cfg['ufficio'], 'NEW_FORMAZIONI', $tutti);
        } catch (Throwable $e) {
            continue;   // formazione non valutabile: nessun blocco
        }
        if (in_array($id, array_map('intval', $f['sostituti_entrati']), true)) continue;

        $bloccati[$id] = $titolariAperti === 0
            ? "Tutti i titolari del suo reparto hanno già il voto ufficiale: il giocatore non può più entrare"
            : "Il giocatore non può entrare: i posti liberi del suo reparto sono già coperti da panchinari con voto ufficiale o i limiti di sostituzione sono esauriti";
    }
    return $bloccati;
}

/**
 * Motivo per cui un giocatore NON è editabile perché panchinaro che non può entrare, oppure null.
 * L'editing è unico per giocatore e vale per tutte le competizioni: si nega solo se in OGNI
 * formazione della giornata in cui compare (campionato, Champions, All Star Game) è un
 * panchinaro che non può entrare; se è titolare in almeno una, resta editabile.
 */
function sim_giocatore_bloccato_panchina(array $ctx, int $stagione, int $giornata, int $idGiocatore, array $cfg): ?string
{
    $tabelle = ['NEW_FORMAZIONI'];
    if (formazione_champions_separata_attiva($stagione)) $tabelle[] = FORMAZIONE_TAB_CHAMPIONS;
    $tabelle[] = ASG_TAB_FORMAZIONI;

    $motivo = null;
    foreach ($tabelle as $tab) {
        if (!sim_tabella_esiste($tab)) continue;
        $f = query_one("SELECT ID_SQUADRA AS sq, MAGLIA AS maglia FROM $tab
                        WHERE STAGIONE = $stagione AND GIORNATA = $giornata AND ID_GIOCATORE = $idGiocatore");
        if ($f === null) continue;
        if ((int) $f['maglia'] <= 11) return null;   // titolare in questa formazione: editabile
        $sq = (int) $f['sq'];
        $righe = query_all("SELECT f.ID_GIOCATORE AS id_giocatore, f.MAGLIA AS maglia, g.ruolo, g.descrizione
                            FROM $tab f
                            JOIN NEW_GIOCATORI g ON g.id = f.ID_GIOCATORE AND g.stagione = f.STAGIONE
                            WHERE f.STAGIONE = $stagione AND f.ID_SQUADRA = $sq AND f.GIORNATA = $giornata
                            ORDER BY f.MAGLIA");
        $bloccati = sim_panchinari_bloccati($ctx, $righe, $cfg);
        if (!isset($bloccati[$idGiocatore])) return null;   // può entrare in questa formazione
        $motivo = $bloccati[$idGiocatore];
    }
    return $motivo;
}

// ------------------------------------------------------------
// Helper di calcolo (stessa logica di calcolo_giornata.php)
// ------------------------------------------------------------
function sim_parametro_numerico(array $config, string $codice, float $default): float
{
    $v = $config['parametri'][$codice] ?? null;
    if ($v === null || trim((string) $v) === '' || !is_numeric($v)) return $default;
    return (float) $v;
}

function sim_id_riserva_ufficio(int $ruolo, int $idSquadra, int $progressivo): int
{
    return -($ruolo * 1000000 + $idSquadra * 100 + $progressivo);
}

function sim_crea_stat_ufficio(int $idGiocatore, float $voto, int $ammonizioniRegistrate = 0): array
{
    return [
        'id_giocatore' => $idGiocatore, 'voto' => $voto, 'sv' => false, 'trovato' => true,
        'rufficio' => true, 'amm_reg' => $ammonizioniRegistrate, 'provvisorio' => false, 'manuale' => false, 'api' => false, 'parziale' => false, 'fantacalcio' => false,
        'gf' => 0, 'gs' => 0, 'rp' => 0, 'rf' => 0, 'rs' => 0, 'au' => 0, 'amm' => 0, 'esp' => 0, 'ass' => 0,
    ];
}

function sim_gol_da_punteggio(float $punteggio, array $fasce): int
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
// Statistiche di un giocatore secondo le regole della simulazione
// (vedi intestazione): dato reale / senza voto / editing / 6 provvisorio
// ------------------------------------------------------------
function sim_stat_giocatore(array $ctx, int $idGiocatore, array &$warning, string $nome = ''): array
{
    $base = ['id_giocatore' => $idGiocatore, 'provvisorio' => false, 'manuale' => false, 'api' => false, 'parziale' => false, 'fantacalcio' => false,
             'gf' => 0, 'gs' => 0, 'rp' => 0, 'rf' => 0, 'rs' => 0, 'au' => 0, 'amm' => 0, 'esp' => 0, 'ass' => 0];

    // 1. dato reale
    $r = $ctx['voti'][$idGiocatore] ?? null;
    if ($r !== null) {
        return array_merge($base, [
            'voto'    => $r['voto'] !== null ? (float) $r['voto'] : null,
            'sv'      => $r['sv'] === 'Y' || $r['voto'] === null,
            'trovato' => true,
            'gf' => (int) $r['gf'], 'gs' => (int) $r['gs'], 'rp' => (int) $r['rp'], 'rf' => (int) $r['rf'],
            'rs' => (int) $r['rs'], 'au' => (int) $r['au'], 'amm' => (int) $r['amm'], 'esp' => (int) $r['esp'],
            'ass' => (int) $r['ass'],
        ]);
    }

    // 1b. voto Fantacalcio (fonte parziale, primaria dopo i voti Italia): prevale su
    //     editing manuale, API e 6 provvisorio. Un SV (asterisco) è senza voto.
    $fc = $ctx['fanta'][$idGiocatore] ?? null;
    if ($fc !== null) {
        return array_merge($base, [
            'voto'    => $fc['voto'] !== null ? (float) $fc['voto'] : null,
            'sv'      => $fc['sv'] === 'Y' || $fc['voto'] === null,
            'trovato' => true,
            'fantacalcio' => true,
            'gf' => (int) $fc['gf'], 'gs' => (int) $fc['gs'], 'rp' => (int) $fc['rp'], 'rf' => (int) $fc['rf'],
            'rs' => (int) $fc['rs'], 'au' => (int) $fc['au'], 'amm' => (int) $fc['amm'], 'esp' => (int) $fc['esp'],
            'ass' => (int) $fc['ass'],
        ]);
    }

    // 2. squadra di Serie A già scesa in campo, ma il giocatore non ha riga → senza voto
    $haGiocato = sim_squadra_ha_giocato($ctx, $idGiocatore);
    if ($haGiocato === true) {
        return array_merge($base, ['voto' => null, 'sv' => true, 'trovato' => false]);
    }
    if ($haGiocato === null) {
        $warning[] = "Giocatore " . ($nome !== '' ? $nome : "id $idGiocatore") . ": squadra di Serie A non determinabile, trattato come \"non ancora in campo\"";
    }

    // 3a. editing manuale: prevale sul 6 provvisorio
    $e = $ctx['edit'][$idGiocatore] ?? null;
    if ($e !== null) {
        // Voto manuale a 0 = "senza voto" (come nella UI): il titolare va sostituito
        // da panchina / d'ufficio con le normali regole di sostituzione.
        $svManuale = $e['voto'] === null || (float) $e['voto'] <= 0;
        return array_merge($base, [
            'voto' => $svManuale ? null : (float) $e['voto'], 'sv' => $svManuale, 'trovato' => true, 'manuale' => true,
            'gf' => (int) $e['gf'], 'gs' => (int) $e['gs'], 'rp' => (int) $e['rp'], 'rf' => (int) $e['rf'],
            'rs' => (int) $e['rs'], 'au' => (int) $e['au'], 'amm' => (int) $e['amm'], 'esp' => (int) $e['esp'],
            'ass' => (int) $e['ass'],
        ]);
    }

    // 3b. statistiche API: prevalgono sul 6 provvisorio, non sull'editing manuale
    $api = $ctx['api'] ?? null;
    if ($api !== null) {
        $a = $api['stat'][$idGiocatore] ?? null;
        if ($a !== null && $a['presente'] === 'Y') {
            if (sim_api_e_sv($a)) {
                // Pochi minuti in campo: a partita CONCLUSA è senza voto (come nei voti ufficiali, restano
                // solo i malus disciplinari e l'autogol); a partita in corso è ancora valutabile → 6 provvisorio
                if (empty($a['parziale'])) {
                    return array_merge($base, [
                        'voto' => null, 'sv' => true, 'trovato' => true,
                        'au' => (int) $a['au'], 'amm' => (int) $a['amm'], 'esp' => (int) $a['esp'],
                    ]);
                }
            } else {
                return array_merge($base, [
                    'voto' => sim_api_voto($a), 'sv' => false, 'trovato' => true,
                    'api' => true, 'parziale' => (bool) $a['parziale'],
                    'gf' => (int) $a['gf'], 'gs' => (int) $a['gs'], 'rp' => (int) $a['rp'], 'rf' => (int) $a['rf'],
                    'rs' => (int) $a['rs'], 'au' => (int) $a['au'], 'amm' => (int) $a['amm'], 'esp' => (int) $a['esp'],
                    'ass' => (int) $a['ass'],
                ]);
            }
        }
        // 3c. partita conclusa secondo l'API e giocatore associato non sceso in campo → senza voto
        $sq = $ctx['squadre'][$idGiocatore] ?? null;
        if ($sq !== null && trim((string) $sq) !== '' && isset($api['finite'][sim_norm($sq)]) && isset($api['mappati'][$idGiocatore])) {
            return array_merge($base, ['voto' => null, 'sv' => true, 'trovato' => false]);
        }
    }

    // 3d. 6 provvisorio
    return array_merge($base, ['voto' => SIM_VOTO_PROVVISORIO, 'sv' => false, 'trovato' => true, 'provvisorio' => true]);
}

// ------------------------------------------------------------
// Formazione EFFETTIVA di una squadra (dopo sostituzioni), come
// carica_formazione() di calcolo_giornata.php ma con le statistiche
// della simulazione.
// ------------------------------------------------------------
function sim_carica_formazione(array $ctx, int $stagione, int $giornata, int $idSquadra, array &$warning, array &$nonGiocanti,
                               int $maxSostMovimento, int $maxSostPortiere, array $configUfficio, string $tabFormazioni = "NEW_FORMAZIONI",
                               ?array $righe = null): array
{
    // $righe: formazione già caricata (id_giocatore, maglia, ruolo, descrizione), usata dalle verifiche
    // "chi può entrare" per non rileggere il DB; se assente si legge da $tabFormazioni
    $tutti = $righe ?? query_all("SELECT f.ID_GIOCATORE AS id_giocatore, f.MAGLIA AS maglia, g.ruolo, g.descrizione
                        FROM $tabFormazioni f
                        JOIN NEW_GIOCATORI g ON g.id = f.ID_GIOCATORE AND g.stagione = f.STAGIONE
                        WHERE f.STAGIONE = $stagione AND f.ID_SQUADRA = $idSquadra AND f.GIORNATA = $giornata
                        ORDER BY f.MAGLIA");

    $titolari = array_values(array_filter($tutti, fn($r) => (int) $r['maglia'] >= 1 && (int) $r['maglia'] <= 11));
    $panchina = array_values(array_filter($tutti, fn($r) => (int) $r['maglia'] > 11));

    if (count($titolari) === 0) {
        throw new Exception("Formazione titolare assente per la squadra $idSquadra alla giornata $giornata");
    }
    if (count($titolari) < 11) {
        $warning[] = "La squadra $idSquadra ha solo " . count($titolari) . " titolari su 11 (si procede comunque)";
    }

    $panchinaPerRuolo = [];
    foreach ($panchina as $p) $panchinaPerRuolo[(int) $p['ruolo']][] = $p;
    $panchinariProvati = [];

    $formazione = ['portiere' => null, 'difensori' => [], 'centrocampisti' => [], 'attaccanti' => []];
    $mappaRuolo = [1 => 'portiere', 2 => 'difensori', 3 => 'centrocampisti', 4 => 'attaccanti'];

    $sostMovimento = 0;
    $sostPortiere  = 0;
    $riserveUfficio = 0;
    $sostitutiEntrati = []; // panchinari entrati al posto di un titolare (servono ai supplementari)

    foreach ($titolari as $t) {
        $ruoloInt = (int) $t['ruolo'];
        $ruoloKey = $mappaRuolo[$ruoloInt] ?? null;
        if ($ruoloKey === null) {
            $warning[] = "Giocatore {$t['descrizione']} (id {$t['id_giocatore']}): ruolo non riconosciuto, escluso dal calcolo";
            continue;
        }

        $idGiocatore = (int) $t['id_giocatore'];
        $stat = sim_stat_giocatore($ctx, $idGiocatore, $warning, $t['descrizione']);

        if ($stat['sv']) {
            $limiteRaggiunto = $ruoloInt === 1
                ? $sostPortiere >= $maxSostPortiere
                : $sostMovimento >= $maxSostMovimento;
            $puoUfficio = !$limiteRaggiunto && $riserveUfficio < $configUfficio['max'];
            $sostituto  = null;

            if ($puoUfficio && (int) $stat['amm'] > 0) {
                // Senza voto ma ammonito → voto d'ufficio con l'ID del giocatore stesso
                $stat = sim_crea_stat_ufficio($idGiocatore, $configUfficio['voto_ammonito'], (int) $stat['amm']);
                $riserveUfficio++;
                if ($ruoloInt === 1) $sostPortiere++; else $sostMovimento++;
                $warning[] = "Squadra $idSquadra: {$t['descrizione']} senza voto ma ammonito, riserva d'ufficio con voto {$configUfficio['voto_ammonito']}";
            } else {
                if (!$limiteRaggiunto) {
                    foreach ($panchinaPerRuolo[$ruoloInt] ?? [] as $candidato) {
                        $idCandidato = (int) $candidato['id_giocatore'];
                        if (isset($panchinariProvati[$idCandidato])) continue;
                        $panchinariProvati[$idCandidato] = true;

                        $statCandidato = sim_stat_giocatore($ctx, $idCandidato, $warning, $candidato['descrizione']);
                        if (!$statCandidato['sv']) {
                            $sostituto = $statCandidato;
                            $sostitutiEntrati[] = $idCandidato;
                            $warning[] = "Squadra $idSquadra: {$t['descrizione']} senza voto, sostituito da {$candidato['descrizione']}"
                                       . ($statCandidato['provvisorio'] ? " (voto provvisorio)" : "")
                                       . (!empty($statCandidato['fantacalcio']) ? " (voto Fantacalcio)" : "")
                                       . (!empty($statCandidato['api']) ? (!empty($statCandidato['parziale']) ? " (dato API parziale)" : " (dato API)") : "");
                            if ($ruoloInt === 1) $sostPortiere++; else $sostMovimento++;
                            break;
                        }
                    }
                }

                if ($sostituto !== null) {
                    $stat = $sostituto;
                } elseif ($puoUfficio) {
                    $voto = $ruoloInt === 1 ? $configUfficio['voto_portiere'] : $configUfficio['voto_movimento'];
                    $riserveUfficio++;
                    if ($ruoloInt === 1) $sostPortiere++; else $sostMovimento++;
                    $stat = sim_crea_stat_ufficio(sim_id_riserva_ufficio($ruoloInt, $idSquadra, $riserveUfficio), $voto);
                    $nonGiocanti[] = ['id_giocatore' => $idGiocatore];
                    $warning[] = "Squadra $idSquadra: {$t['descrizione']} senza voto e nessun sostituto, riserva d'ufficio con voto $voto";
                } else {
                    $motivo = $limiteRaggiunto ? 'limite sostituzioni raggiunto' : 'nessun sostituto con voto disponibile nello stesso ruolo';
                    if (!$limiteRaggiunto) $motivo .= ' e limite riserve d\'ufficio raggiunto';
                    $warning[] = "Squadra $idSquadra: {$t['descrizione']} senza voto, non sostituito ($motivo)";
                    $nonGiocanti[] = ['id_giocatore' => $idGiocatore];
                    continue;
                }
            }
        }

        if ($ruoloKey === 'portiere') {
            $formazione['portiere'] = $stat;
        } else {
            $formazione[$ruoloKey][] = $stat;
        }
    }

    $formazione['modulo_difensori'] = count($formazione['difensori']);
    $formazione['sostituti_entrati'] = $sostitutiEntrati;
    return $formazione;
}

// ------------------------------------------------------------
// Scrittura su NEW_SIMULAZIONE_VOTI
// ------------------------------------------------------------
function sim_salva_voti_squadra($conn, int $stagione, int $giornata, int $idSquadra, array $formazione, array $risultatoSquadra, string $tabVoti = 'NEW_SIMULAZIONE_VOTI'): void
{
    $statistiche = [];
    foreach (['portiere', 'difensori', 'centrocampisti', 'attaccanti'] as $r) {
        $lista = $r === 'portiere' ? ($formazione['portiere'] ? [$formazione['portiere']] : []) : $formazione[$r];
        foreach ($lista as $stat) $statistiche[$stat['id_giocatore']] = $stat;
    }

    $conApi   = sim_colonne_api($tabVoti);   // colonne api/parziale presenti (migrazione_simulazione_api.sql)?
    $conFanta = sim_colonne_fanta($tabVoti); // colonna fantacalcio presente (migrazione_voti_fantacalcio.sql)?
    foreach ($risultatoSquadra['giocatori'] as $g) {
        $idGiocatore = (int) $g['id_giocatore'];
        $stat        = $statistiche[$idGiocatore] ?? null;
        if ($stat === null) continue;

        $sv      = !empty($stat['sv']) || $stat['voto'] === null;
        $voto    = $sv ? 0 : (float) $stat['voto'];
        $giocata = $sv ? 0 : 1;
        $totale  = $sv ? 0 : (float) $g['punti'];

        $rigores  = (int) $stat['rp'] + (int) $stat['rf'];
        $rigorep  = (int) $stat['rs'];
        $rufficio = !empty($stat['rufficio']) ? 1 : 0;
        $amm      = (int) ($stat['amm_reg'] ?? $stat['amm']);
        $prov     = !empty($stat['provvisorio']) ? 1 : 0;
        $man      = !empty($stat['manuale']) ? 1 : 0;
        $apiF     = !empty($stat['api']) ? 1 : 0;
        $parz     = !empty($stat['parziale']) ? 1 : 0;
        $fanta    = !empty($stat['fantacalcio']) ? 1 : 0;

        $votoS   = sprintf('%.1f', $voto);
        $totaleS = sprintf('%.2f', $totale);
        $ok = mysqli_query($conn, "INSERT INTO $tabVoti
            (stagione, giornata, id_squadra, id_giocatore, voto,
             reti, ammonizioni, espulsioni, autogol, retis,
             rigores, rigorep, rufficio, giocata, totale, assist, provvisorio, manuale" . ($conApi ? ", api, parziale" : "") . ($conFanta ? ", fantacalcio" : "") . ")
            VALUES ($stagione, $giornata, $idSquadra, $idGiocatore, $votoS,
                    {$stat['gf']}, $amm, {$stat['esp']}, {$stat['au']}, {$stat['gs']},
                    $rigores, $rigorep, $rufficio, $giocata, $totaleS, {$stat['ass']}, $prov, $man" . ($conApi ? ", $apiF, $parz" : "") . ($conFanta ? ", $fanta" : "") . ")");
        if (!$ok) throw new Exception("Scrittura $tabVoti: " . mysqli_error($conn));
    }
}

// Titolari rimasti a zero (sostituiti o senza sostituto): tracciati a zero
function sim_salva_non_giocanti($conn, int $stagione, int $giornata, int $idSquadra, array $nonGiocanti, string $tabVoti = 'NEW_SIMULAZIONE_VOTI'): void
{
    foreach ($nonGiocanti as $ng) {
        $idGiocatore = (int) $ng['id_giocatore'];
        $ok = mysqli_query($conn, "INSERT IGNORE INTO $tabVoti
            (stagione, giornata, id_squadra, id_giocatore, voto,
             reti, ammonizioni, espulsioni, autogol, retis,
             rigores, rigorep, rufficio, giocata, totale, assist, provvisorio, manuale)
            VALUES ($stagione, $giornata, $idSquadra, $idGiocatore, 0,
                    0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0)");
        if (!$ok) throw new Exception("Scrittura $tabVoti: " . mysqli_error($conn));
    }
}

// ------------------------------------------------------------
// Scrittura di UNA riga di NEW_SIMULAZIONE_RISULTATI (prospettiva di
// una squadra). Stessa formula punti/segno di salvaRigaRisultato().
// ------------------------------------------------------------
function sim_salva_riga_risultato(
    $conn, int $stagione, int $giornata, int $idSquadra, int $idSquadraA,
    float $ftotale, float $ftotaleA, int $golf, int $gols,
    int $modificatore, int $modificatoreA, float $modAtt,
    int $numCc, float $totCc, float $modCc, int $fattoreCampo, ?string $utente = null,
    string $tabRis = 'NEW_SIMULAZIONE_RISULTATI',
    ?array $extra = null
): void {
    if ($golf > $gols)       { $punti = 3; $segno = 'V'; }
    elseif ($golf === $gols) { $punti = 1; $segno = 'N'; }
    else                     { $punti = 0; $segno = 'P'; }

    $f  = fn(float $v) => sprintf('%.2f', $v);
    $utenteSql = ($utente === null || trim($utente) === '')
        ? 'NULL'
        : "'" . mysqli_real_escape_string($conn, mb_substr(trim($utente), 0, 50)) . "'";
    // Supplementari e rigori (solo simulazione Champions): colonne extra
    $colEx = '';
    $valEx = '';
    if ($extra !== null) {
        $dett  = $extra['dett_extra'] === null ? 'NULL' : "'" . mysqli_real_escape_string($conn, (string) $extra['dett_extra']) . "'";
        $colEx = ', supp_giocati, supp_ftotale, supp_golf, supp_gols, rig_giocati, rig_golf, rig_gols, passa, dett_extra';
        $valEx = ', ' . (int) $extra['supp_giocati'] . ', ' . $f((float) $extra['supp_ftotale']) . ', '
               . (int) $extra['supp_golf'] . ', ' . (int) $extra['supp_gols'] . ', '
               . (int) $extra['rig_giocati'] . ', ' . (int) $extra['rig_golf'] . ', ' . (int) $extra['rig_gols'] . ', '
               . (int) $extra['passa'] . ', ' . $dett;
    }
    $ok = mysqli_query($conn, "INSERT INTO $tabRis
        (giornata, stagione, id_squadra, id_squadra_a, ftotale, ftotale_a, golf, gols,
         modificatore, modificatore_a, punti, fattore_campo, segno,
         mod_att, num_cc, tot_cc, mod_cc, calcolato_il, simulato_da$colEx)
        VALUES ($giornata, $stagione, $idSquadra, $idSquadraA, {$f($ftotale)}, {$f($ftotaleA)}, $golf, $gols,
                $modificatore, $modificatoreA, $punti, $fattoreCampo, '$segno',
                {$f($modAtt)}, $numCc, {$f($totCc)}, {$f($modCc)}, NOW(3), $utenteSql$valEx)");
    if (!$ok) throw new Exception("Scrittura $tabRis: " . mysqli_error($conn));
}

// ------------------------------------------------------------
// Esegue la simulazione dell'intera giornata per UNA competizione
// ('CAMP' = campionato, 'CHAMP' = turno di Champions) e ricostruisce
// le relative tabelle di simulazione (vedi sim_tabelle()).
// Le precondizioni (giornata in corso, non chiusa) sono a carico del
// chiamante. Solleva eccezioni (config mancante, errori SQL).
// Se $soloSquadra è valorizzato (id di una delle due squadre della
// partita) viene simulata e salvata SOLO quella partita: le righe delle
// altre partite restano invariate.
// $utente: nome dell'utente che esegue la simulazione (salvato in
// simulato_da).
// Per la Champions ogni squadra schiera la formazione Champions
// distinta se ammessa e salvata, altrimenti quella di campionato; se
// nella giornata non c'è alcun turno (e non è richiesta una squadra)
// non fa nulla.
// Ritorna: partite_elaborate, partite_saltate[], warning[],
//          provvisori, manuali
// ------------------------------------------------------------
function sim_esegui($conn, int $stagione, int $giornata, ?int $soloSquadra = null, ?string $utente = null, string $competizione = 'CAMP'): array
{
    mysqli_set_charset($conn, "utf8mb4");
    // Squadre senza formazione a giornata iniziata: vale quella della giornata precedente
    fa_inserisci_mancanti($stagione);

    $champ = $competizione === 'CHAMP';
    $tab   = sim_tabelle($competizione);
    $nomeCompetizione = $champ ? 'Champions' : 'Campionato';

    $config = caricaConfigurazioneCalcolo($conn, $stagione);

    $maxSostMovimento = (int) ($config['parametri']['SOSTITUZIONI_MAX_MOVIMENTO'] ?? 5);
    $maxSostPortiere  = (int) ($config['parametri']['SOSTITUZIONI_MAX_PORTIERE'] ?? 1);
    $ultimaGiornataFattoreCasa = trim((string) ($config['parametri']['ULTIMA_GIORNATA_FATTORE_CASA'] ?? ''));
    $fasceGolPunteggio = json_decode($config['parametri']['FASCE_GOL_PUNTEGGIO'] ?? '', true) ?: [
        ['da' => null, 'a' => null, 'gol' => 0],
    ];
    $fattoreCasaValore = (float) ($config['bonus']['FATTORE_CASA'] ?? 0);

    // Soglie delle regole correttive sui gol (default 3 / 66 / 59)
    $regoleGol = [
        'diff_min'        => sim_parametro_numerico($config, 'GOL_DISTACCO_MIN_PUNTI', 3),
        'soglia_pareggio' => sim_parametro_numerico($config, 'GOL_SOGLIA_PAREGGIO', 66),
        'soglia_omaggio'  => sim_parametro_numerico($config, 'GOL_SOGLIA_OMAGGIO', 59),
    ];

    $configUfficio = [
        'max'            => max(0, (int) sim_parametro_numerico($config, 'RISERVE_UFFICIO_MAX', 1)),
        'voto_portiere'  => sim_parametro_numerico($config, 'VOTO_UFFICIO_PORTIERE', 3),
        'voto_movimento' => sim_parametro_numerico($config, 'VOTO_UFFICIO_MOVIMENTO', 4),
        'voto_ammonito'  => sim_parametro_numerico($config, 'VOTO_UFFICIO_AMMONITO', 5),
    ];

    if ($champ) {
        $partite = array_map(
            fn($p) => ['casa' => $p['casa'], 'ospite' => $p['ospite']],
            champions_partite_giornata($stagione, $giornata)['partite']
        );
        if (empty($partite) && $soloSquadra === null) {
            return ['partite_elaborate' => 0, 'partite_saltate' => [], 'warning' => [], 'provvisori' => 0, 'manuali' => 0, 'api' => 0, 'parziali' => 0, 'fantacalcio' => 0];
        }
    } else {
        $righeCalendario = query_all("SELECT posizione, squadra AS id_squadra
                                      FROM NEW_CALENDARIO
                                      WHERE stagione = $stagione AND giornata = $giornata
                                      ORDER BY posizione");
        if (empty($righeCalendario)) {
            throw new Exception("Nessuna partita a calendario per la giornata $giornata");
        }
        $partite = [];
        foreach ($righeCalendario as $r) {
            $indice = (int) (($r['posizione'] - 1) / 2);
            if ($r['posizione'] % 2 === 1) $partite[$indice]['casa'] = (int) $r['id_squadra'];
            else                           $partite[$indice]['ospite'] = (int) $r['id_squadra'];
        }
    }

    // Simulazione di una singola partita: tengo solo quella
    $filtroSquadre = '';
    if ($soloSquadra !== null) {
        $partite = array_values(array_filter($partite, fn($p) =>
            ($p['casa'] ?? null) === $soloSquadra || ($p['ospite'] ?? null) === $soloSquadra));
        if (empty($partite) || !isset($partite[0]['casa'], $partite[0]['ospite'])) {
            throw new Exception("La squadra $soloSquadra non gioca alla giornata $giornata ($nomeCompetizione)");
        }
        $filtroSquadre = " AND id_squadra IN ({$partite[0]['casa']}, {$partite[0]['ospite']})";
    }

    $ctx = sim_contesto($stagione, $giornata);
    $flagSupplementari = $champ ? champions_flag_supplementari($stagione) : [];
    // Info di turno delle partite di Champions (girone, giornata Champions, cella di configurazione)
    $infoChamp = [];
    if ($champ) {
        foreach (champions_partite_giornata($stagione, $giornata)['partite'] as $pc) {
            $infoChamp[$pc['casa'] . '-' . $pc['ospite']] = $pc;
        }
    }

    $warning = [];
    $partiteSaltate = [];
    $elaborate = 0;

    mysqli_begin_transaction($conn);
    try {
        foreach ([$tab['voti'], $tab['ris']] as $t) {
            if (!mysqli_query($conn, "DELETE FROM $t WHERE stagione = $stagione AND giornata = $giornata$filtroSquadre")) {
                throw new Exception("Pulizia $t: " . mysqli_error($conn));
            }
        }

        foreach ($partite as $partita) {
            $idCasa   = $partita['casa']   ?? null;
            $idOspite = $partita['ospite'] ?? null;
            if (!$idCasa || !$idOspite) continue;

            $warnPartita = [];
            try {
                $ngCasa = []; $ngOspite = [];
                $tabCasa   = $champ ? formazione_tabella_champions($stagione, $giornata, $idCasa)   : 'NEW_FORMAZIONI';
                $tabOspite = $champ ? formazione_tabella_champions($stagione, $giornata, $idOspite) : 'NEW_FORMAZIONI';
                $formCasa   = sim_carica_formazione($ctx, $stagione, $giornata, $idCasa, $warnPartita, $ngCasa, $maxSostMovimento, $maxSostPortiere, $configUfficio, $tabCasa);
                $formOspite = sim_carica_formazione($ctx, $stagione, $giornata, $idOspite, $warnPartita, $ngOspite, $maxSostMovimento, $maxSostPortiere, $configUfficio, $tabOspite);
            } catch (Throwable $e) {
                $partiteSaltate[] = ($champ ? 'Champions: ' : '') . $e->getMessage();
                continue;
            }
            foreach ($warnPartita as $w) $warning[] = ($champ ? 'Champions - ' : '') . $w;

            $ris = CalcolatoreVoti::calcolaPartita($formCasa, $formOspite, $config);

            sim_salva_voti_squadra($conn, $stagione, $giornata, $idCasa,   $formCasa,   $ris['casa'],   $tab['voti']);
            sim_salva_voti_squadra($conn, $stagione, $giornata, $idOspite, $formOspite, $ris['ospite'], $tab['voti']);
            sim_salva_non_giocanti($conn, $stagione, $giornata, $idCasa,   $ngCasa,   $tab['voti']);
            sim_salva_non_giocanti($conn, $stagione, $giornata, $idOspite, $ngOspite, $tab['voti']);

            $fattoreCampoCasa = 0;
            $applicaFattoreCasa = $ultimaGiornataFattoreCasa === '' || $giornata <= (int) $ultimaGiornataFattoreCasa;
            if ($applicaFattoreCasa && $fattoreCasaValore != 0) {
                $fattoreCampoCasa = (int) round($fattoreCasaValore);
                $ris['casa']['totale_squadra'] = round($ris['casa']['totale_squadra'] + $fattoreCasaValore, 2);
            }

            $golfCasa   = sim_gol_da_punteggio($ris['casa']['totale_squadra'], $fasceGolPunteggio);
            $golfOspite = sim_gol_da_punteggio($ris['ospite']['totale_squadra'], $fasceGolPunteggio);

            // regole correttive a/b/c sui gol (pareggi forzati, 0-0, gol omaggio)
            $esitoGol = CalcolatoreVoti::applicaRegoleGolPartita(
                $ris['casa']['totale_squadra'], $ris['ospite']['totale_squadra'],
                $golfCasa, $golfOspite, $regoleGol
            );
            if ($esitoGol['regola'] !== null) {
                $warning[] = ($champ ? 'Champions' : 'Campionato') . " - squadre $idCasa-$idOspite: regola gol {$esitoGol['regola']} - {$esitoGol['nota']} ($golfCasa-$golfOspite → {$esitoGol['golf_casa']}-{$esitoGol['golf_ospite']})";
            }
            $golfCasa   = $esitoGol['golf_casa'];
            $golfOspite = $esitoGol['golf_ospite'];

            // Supplementari e rigori (solo Champions), se il turno li prevede
            // e la sfida è in parità: voti della simulazione (reale/manuale/6 provvisorio)
            $extra = null;
            $pc = $infoChamp[$idCasa . '-' . $idOspite] ?? null;
            if ($champ && $pc !== null && $pc['cella'] !== null && !empty($flagSupplementari[$pc['cella']])) {
                $caricaStat = function (int $idG) use ($ctx, &$warning) {
                    $w = [];
                    return sim_stat_giocatore($ctx, $idG, $w);
                };
                try {
                    $extra = champions_valuta_extra(
                        $stagione, $giornata, $pc['girone'], (int) $pc['giornata_champ'],
                        $idCasa, $idOspite, $golfCasa, $golfOspite,
                        $ris['casa']['totale_squadra'], $ris['ospite']['totale_squadra'],
                        $formCasa, $formOspite, $tabCasa, $tabOspite,
                        $config, $caricaStat, $warning
                    );
                } catch (Throwable $e) {
                    $warning[] = "Champions - squadre $idCasa-$idOspite: supplementari/rigori non calcolati ({$e->getMessage()})";
                    $extra = null;
                }
            }
            $exCasa   = $champ ? champions_colonne_extra($extra, $idCasa, $idOspite, $idCasa)   : null;
            $exOspite = $champ ? champions_colonne_extra($extra, $idCasa, $idOspite, $idOspite) : null;

            sim_salva_riga_risultato(
                $conn, $stagione, $giornata, $idCasa, $idOspite,
                $ris['casa']['totale_squadra'], $ris['ospite']['totale_squadra'],
                $golfCasa, $golfOspite,
                (int) round(-$ris['ospite']['modificatori']['difesa']), (int) round(-$ris['casa']['modificatori']['difesa']),
                $ris['casa']['modificatori']['attacco'],
                $ris['casa']['numero_centrocampisti'], $ris['casa']['somma_centrocampisti'], $ris['casa']['modificatori']['centrocampo'],
                $fattoreCampoCasa, $utente, $tab['ris'], $exCasa
            );
            sim_salva_riga_risultato(
                $conn, $stagione, $giornata, $idOspite, $idCasa,
                $ris['ospite']['totale_squadra'], $ris['casa']['totale_squadra'],
                $golfOspite, $golfCasa,
                (int) round(-$ris['casa']['modificatori']['difesa']), (int) round(-$ris['ospite']['modificatori']['difesa']),
                $ris['ospite']['modificatori']['attacco'],
                $ris['ospite']['numero_centrocampisti'], $ris['ospite']['somma_centrocampisti'], $ris['ospite']['modificatori']['centrocampo'],
                0, $utente, $tab['ris'], $exOspite
            );

            $elaborate++;
        }

        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        throw $e;
    }

    $conApi = sim_colonne_api($tab['voti']);
    $tot = query_one("SELECT COALESCE(SUM(provvisorio),0) AS p, COALESCE(SUM(manuale),0) AS m"
                     . ($conApi ? ", COALESCE(SUM(api),0) AS a, COALESCE(SUM(parziale),0) AS pz" : "")
                     . (sim_colonne_fanta($tab['voti']) ? ", COALESCE(SUM(fantacalcio),0) AS fc" : "")
                     . " FROM {$tab['voti']} WHERE stagione = $stagione AND giornata = $giornata");

    return [
        'partite_elaborate' => $elaborate,
        'partite_saltate'   => $partiteSaltate,
        'warning'           => $warning,
        'provvisori'        => (int) ($tot['p'] ?? 0),
        'manuali'           => (int) ($tot['m'] ?? 0),
        'api'               => (int) ($tot['a'] ?? 0),
        'parziali'          => (int) ($tot['pz'] ?? 0),
        'fantacalcio'       => (int) ($tot['fc'] ?? 0),
    ];
}

// ------------------------------------------------------------
// Simula campionato E Champions della giornata (se nella giornata c'è
// un turno di Champions). Con $soloSquadra ricalcola solo le partite
// di quella squadra: quella di campionato e, se la squadra gioca la
// Champions, anche quella di Champions. Ritorna lo stesso formato di
// sim_esegui(), con i totali sommati e in più champions_elaborate.
// ------------------------------------------------------------
function sim_esegui_giornata($conn, int $stagione, int $giornata, ?int $soloSquadra = null, ?string $utente = null): array
{
    // Solo All Star Game (pseudo id di una compagine)
    if ($soloSquadra !== null && asg_e_compagine($soloSquadra)) {
        $a = asg_sim_esegui($conn, $stagione, $giornata, $utente);
        $a['champions_elaborate'] = 0;
        $a['asg_elaborate'] = $a['partite_elaborate'];
        $a['partite_elaborate'] = 0;
        return $a;
    }

    $res = sim_esegui($conn, $stagione, $giornata, $soloSquadra, $utente, 'CAMP');
    $res['champions_elaborate'] = 0;

    if ($soloSquadra === null || champions_squadra_gioca_in_giornata($stagione, $giornata, $soloSquadra)) {
        $ch = sim_esegui($conn, $stagione, $giornata, $soloSquadra, $utente, 'CHAMP');
        $res['champions_elaborate'] = $ch['partite_elaborate'];
        $res['partite_saltate']     = array_merge($res['partite_saltate'], $ch['partite_saltate']);
        $res['warning']             = array_merge($res['warning'], $ch['warning']);
        $res['provvisori']         += $ch['provvisori'];
        $res['manuali']            += $ch['manuali'];
        $res['api']                += $ch['api'];
        $res['parziali']           += $ch['parziali'];
        $res['fantacalcio']        += $ch['fantacalcio'];
    }

    // All Star Game: si ricalcola sempre nella sua giornata (i giocatori possono
    // essere schierati anche in campionato: una modifica li riguarda comunque).
    // Un errore (es. tabelle non ancora create) non deve bloccare il resto.
    $res['asg_elaborate'] = 0;
    if (asg_in_giornata($stagione, $giornata)) {
        try {
            $a = asg_sim_esegui($conn, $stagione, $giornata, $utente);
            $res['asg_elaborate']   = $a['partite_elaborate'];
            $res['partite_saltate'] = array_merge($res['partite_saltate'], $a['partite_saltate']);
            $res['warning']         = array_merge($res['warning'], $a['warning']);
            $res['provvisori']     += $a['provvisori'];
            $res['manuali']        += $a['manuali'];
            $res['api']            += $a['api'];
            $res['parziali']       += $a['parziali'];
            $res['fantacalcio']    += $a['fantacalcio'];
        } catch (Throwable $e) {
            $res['warning'][] = 'All Star Game non simulato: ' . $e->getMessage();
        }
    }
    return $res;
}


// ------------------------------------------------------------
// Partita (casa/ospite) a cui partecipa una squadra nella giornata.
// Ritorna [idCasa, idOspite] oppure null.
// Per la Champions ($competizione = 'CHAMP') la partita è quella del
// turno di Champions della giornata.
// ------------------------------------------------------------
function sim_partita_di_squadra(int $stagione, int $giornata, int $idSquadra, string $competizione = 'CAMP'): ?array
{
    if ($competizione === 'CHAMP') {
        foreach (champions_partite_giornata($stagione, $giornata)['partite'] as $p) {
            if ($p['casa'] === $idSquadra || $p['ospite'] === $idSquadra) return [$p['casa'], $p['ospite']];
        }
        return null;
    }

    $r = query_one("SELECT posizione FROM NEW_CALENDARIO
                    WHERE stagione = $stagione AND giornata = $giornata AND squadra = $idSquadra");
    if ($r === null) return null;
    $pos = (int) $r['posizione'];
    $posCasa = $pos % 2 === 1 ? $pos : $pos - 1;
    $rows = query_all("SELECT posizione, squadra FROM NEW_CALENDARIO
                       WHERE stagione = $stagione AND giornata = $giornata
                         AND posizione IN ($posCasa, " . ($posCasa + 1) . ")");
    $casa = $ospite = null;
    foreach ($rows as $x) {
        if ((int) $x['posizione'] === $posCasa) $casa = (int) $x['squadra']; else $ospite = (int) $x['squadra'];
    }
    return ($casa && $ospite) ? [$casa, $ospite] : null;
}

// ------------------------------------------------------------
// Cancella la simulazione di UNA partita: voti e risultati simulati
// delle due squadre + editing manuale dei giocatori schierati dalle
// due squadre nella giornata. Le altre partite non vengono toccate.
// Ritorna il numero di editing manuali rimossi.
//
// Champions: l'editing manuale è per giocatore e vale anche per la
// partita di campionato; si rimuove quindi solo quello dei giocatori
// schierati SOLO nella formazione Champions (non in una formazione di
// campionato della giornata), per non alterare la simulazione del
// campionato.
// ------------------------------------------------------------
function sim_elimina_partita($conn, int $stagione, int $giornata, int $idSquadra, string $competizione = 'CAMP'): int
{
    if ($competizione === 'ASG') return asg_sim_elimina($conn, $stagione, $giornata);
    $p = sim_partita_di_squadra($stagione, $giornata, $idSquadra, $competizione);
    if ($p === null) throw new Exception("La squadra $idSquadra non gioca alla giornata $giornata");
    [$casa, $ospite] = $p;
    $tab = sim_tabelle($competizione);

    if ($competizione === 'CHAMP') {
        $eff = formazione_champions_sql_effettiva($stagione, $giornata, [$casa, $ospite]);
        $sqlEdit = "DELETE FROM NEW_SIMULAZIONE_EDIT WHERE stagione = $stagione AND giornata = $giornata
                      AND id_giocatore IN (SELECT ID_GIOCATORE FROM $eff x)
                      AND id_giocatore NOT IN (SELECT ID_GIOCATORE FROM NEW_FORMAZIONI
                                               WHERE STAGIONE = $stagione AND GIORNATA = $giornata)";
    } else {
        $sqlEdit = "DELETE FROM NEW_SIMULAZIONE_EDIT WHERE stagione = $stagione AND giornata = $giornata
                      AND id_giocatore IN (SELECT ID_GIOCATORE FROM NEW_FORMAZIONI
                                           WHERE STAGIONE = $stagione AND GIORNATA = $giornata
                                             AND ID_SQUADRA IN ($casa, $ospite))";
    }

    mysqli_begin_transaction($conn);
    try {
        $q = [
            "DELETE FROM {$tab['voti']} WHERE stagione = $stagione AND giornata = $giornata
               AND id_squadra IN ($casa, $ospite)",
            "DELETE FROM {$tab['ris']} WHERE stagione = $stagione AND giornata = $giornata
               AND id_squadra IN ($casa, $ospite)",
            $sqlEdit,
        ];
        $edit = 0;
        foreach ($q as $i => $sql) {
            if (!mysqli_query($conn, $sql)) throw new Exception("Cancellazione simulazione: " . mysqli_error($conn));
            if ($i === 2) $edit = mysqli_affected_rows($conn);
        }
        mysqli_commit($conn);
        return $edit;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        throw $e;
    }
}
