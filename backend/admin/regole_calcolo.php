<?php
// ============================================================
// api/admin/regole_calcolo.php
//
// Gestione della configurazione usata da CalcolatoreVoti (fase 2 di
// "Gestione voti" e, in futuro, da un'ipotetica simulazione): voci di
// bonus/malus del giocatore, parametri degli algoritmi di modificatore
// (difesa, centrocampo, attacco) e parametri di stagione non
// riconducibili a bonus/malus o modificatori (limiti di sostituzione,
// ultima giornata con fattore casa, fasce gol-da-punteggio, ecc.). Vedi
// backend/lib/CalcolatoreVoti.php e backend/admin/calcolo_giornata.php.
//
// GET  ?stagione=2026
//      → { stagione, bonus:[...], algoritmi:{ DIFESA:{...}, CENTROCAMPO:{...}, ATTACCO:{...} },
//          parametri:[{codice, etichetta, valore}, ...] }
//          champions:[{id,label,gironi:[...],turni:[{n,label,celle:[{codice,girone,opzionale,suggerita}]}]}],
//          ultima_stagione, modificabile }
//      "champions" descrive i turni della Champions: per ciascuna cella
//      (turno × girone) la giornata di fantacampionato si configura come
//      parametro CHAMP_* (vedi lib/ChampionsCalendario.php); "suggerita"
//      è la giornata del calendario Champions esistente (stagione stessa
//      o precedente), usabile come valore di partenza.
//      Ogni cella compare anche con "supplementari": true, con
//      "supplementari_codice" (parametro CHAMP_*_SUPPL, valore 1/0) e
//      "supplementari_default": il flag "in caso di parità si giocano
//      supplementari e calci di rigore" (di default attivo solo su semifinale di ritorno, finale e replay).
//      "algoritmi" contiene anche SUPPLEMENTARI ("calcolo supplementari":
//      fasce somma punti -> gol dei supplementari, vedi CalcolatoreVoti).
//      "modificabile" è true solo per l'ULTIMA stagione (MAX di
//      NEW_SQUADRE): le stagioni precedenti sono in sola lettura.
//      Se l'ultima stagione non ha ancora configurazione, viene copiata
//      automaticamente dalla stagione più recente che ne ha una,
//      oppure (se è la prima in assoluto) dai valori di default
//      codificati in questo file. Per le stagioni precedenti senza
//      configurazione la GET non scrive nulla: mostra in sola lettura
//      quella della stagione configurata più vicina.
//
// POST { stagione, bonus: [{codice, etichetta, valore, ordine, attivo}, ...],
//        algoritmi: { DIFESA: {algoritmo, parametri, descrizione}, ... },
//        parametri: [{codice, etichetta, valore}, ...] }
//      Sostituisce integralmente la configurazione della stagione.
//      Rifiutata (403) se la stagione non è l'ultima.
//      Si può inviare solo una parte (bonus / algoritmi / parametri):
//      quelle non inviate restano invariate.
//      I parametri CHAMP_* (giornata di fantacampionato di ogni turno
//      Champions, per girone) sono validati prima di qualsiasi
//      scrittura: intero tra 1 e NUMERO_GIORNATE, crescente nello
//      stesso girone e con ogni fase successiva alla precedente.
//      NUMERO_GIORNATE (1-99) e GIORNATA_SERIE_A_INIZIO (>= 1) devono
//      essere interi.
// ============================================================
require_once __DIR__ . "/../connect.php";
require_once __DIR__ . "/../lib/CalcolatoreVoti.php";
require_once __DIR__ . "/../lib/ChampionsCalendario.php";

mysqli_set_charset($conn, "utf8mb4");

const CODICI_BONUS_DEFAULT = [
    ['codice' => 'GOL_FATTO',          'etichetta' => 'Gol fatto',          'valore' =>  3.00, 'ordine' => 1],
    ['codice' => 'GOL_SUBITO',         'etichetta' => 'Gol subito',         'valore' => -1.00, 'ordine' => 2],
    ['codice' => 'RIGORE_REALIZZATO',  'etichetta' => 'Rigore realizzato',  'valore' =>  2.00, 'ordine' => 3],
    ['codice' => 'RIGORE_SBAGLIATO',   'etichetta' => 'Rigore sbagliato',   'valore' => -3.00, 'ordine' => 4],
    ['codice' => 'RIGORE_PARATO',      'etichetta' => 'Rigore parato',      'valore' =>  3.00, 'ordine' => 5],
    ['codice' => 'ASSIST',             'etichetta' => 'Assist',             'valore' =>  0.50, 'ordine' => 6],
    ['codice' => 'AMMONIZIONE',        'etichetta' => 'Ammonizione',        'valore' => -0.50, 'ordine' => 7],
    ['codice' => 'ESPULSIONE',         'etichetta' => 'Espulsione',         'valore' => -1.00, 'ordine' => 8],
    ['codice' => 'AUTOGOL',            'etichetta' => 'Autogol',            'valore' => -3.00, 'ordine' => 9],
    // Non è un bonus per-occorrenza come gli altri: si applica UNA
    // volta alla squadra che gioca in casa (vedi calcolo_giornata.php),
    // fino alla giornata indicata dal parametro ULTIMA_GIORNATA_FATTORE_CASA.
    ['codice' => 'FATTORE_CASA',       'etichetta' => 'Fattore casa',       'valore' =>  2.00, 'ordine' => 10],
];

const ALGORITMI_DEFAULT = [
    'DIFESA' => [
        'algoritmo' => 'fasce_media_v1',
        'descrizione' => 'Bonus/malus alla squadra in base alla media dei propri difensori, corretto dal modulo schierato',
        'parametri' => [
            'fasce' => [
                ['da' => 6.5,  'a' => null, 'bonus' => 3],
                ['da' => 6.0,  'a' => 6.49, 'bonus' => 1],
                ['da' => 5.5,  'a' => 5.99, 'bonus' => 0],
                ['da' => 5.0,  'a' => 5.49, 'bonus' => -1],
                ['da' => null, 'a' => 4.99, 'bonus' => -3],
            ],
            'aggiustamento_modulo' => ['3' => -1, '4' => 0, '5' => 1],
        ],
    ],
    'CENTROCAMPO' => [
        'algoritmo' => 'fasce_differenza_v1',
        'descrizione' => 'Bonus/malus incrociato in base alla differenza fra le somme dei voti dei centrocampisti, a parità di numero (i mancanti si equiparano con un voto fittizio)',
        'parametri' => [
            'fasce' => [
                ['da' => 0,   'a' => 0.99, 'bonus' => 0],
                ['da' => 1.0, 'a' => 1.99, 'bonus' => 1],
                ['da' => 2.0, 'a' => null, 'bonus' => 2],
            ],
            'voto_fittizio' => 5,
        ],
    ],
    'ATTACCO' => [
        'algoritmo' => 'bonus_voto_netto_v1',
        'descrizione' => 'Bonus all\'attaccante senza gol fatto né rigore segnato, in base al solo voto puro (senza bonus/malus)',
        'parametri' => [
            'fasce' => [
                ['da' => 6.0, 'a' => 6.49, 'bonus' => 0.5],
                ['da' => 6.5, 'a' => 6.99, 'bonus' => 1],
                ['da' => 7.0, 'a' => null, 'bonus' => 1.5],
            ],
        ],
    ],
];

// Calcolo supplementari: stessa fonte dei default usata dal motore di calcolo
const ALGORITMO_SUPPLEMENTARI_DEFAULT = CalcolatoreVoti::ALGORITMO_SUPPLEMENTARI_DEFAULT;

// Fasce di default per derivare i gol fatti di una squadra dal suo
// punteggio totale (NEW_RISULTATI.golf). "da"/"a" null = illimitato.
const FASCE_GOL_PUNTEGGIO_DEFAULT = [
    ['da' => null, 'a' => 65.999,  'gol' => 0],
    ['da' => 66,   'a' => 71.999,  'gol' => 1],
    ['da' => 72,   'a' => 76.999,  'gol' => 2],
    ['da' => 77,   'a' => 80.999,  'gol' => 3],
    ['da' => 81,   'a' => 84.999,  'gol' => 4],
    ['da' => 85,   'a' => 88.999,  'gol' => 5],
    ['da' => 89,   'a' => 92.999,  'gol' => 6],
    ['da' => 93,   'a' => 96.999,  'gol' => 7],
    ['da' => 97,   'a' => 100.999, 'gol' => 8],
    ['da' => 101,  'a' => 104.999, 'gol' => 9],
    ['da' => 105,  'a' => 108.999, 'gol' => 10],
    ['da' => 109,  'a' => null,    'gol' => 11],
];

// Giornate di campionato di default dei turni Champions.
//   Fase 1: girone A 2,4,6,10,12,14 - girone B 3,5,7,11,13,15
//   Fase 2: gironi C e D (celle A e B) 17,18,19,21,22,23
//   Semifinali 26,28 - finale 30 - replay finale 31
const CHAMPIONS_GIORNATE_DEFAULT = [
    'CHAMP_F1_A_T1' => 2,  'CHAMP_F1_A_T2' => 4,  'CHAMP_F1_A_T3' => 6,
    'CHAMP_F1_A_T4' => 10, 'CHAMP_F1_A_T5' => 12, 'CHAMP_F1_A_T6' => 14,
    'CHAMP_F1_B_T1' => 3,  'CHAMP_F1_B_T2' => 5,  'CHAMP_F1_B_T3' => 7,
    'CHAMP_F1_B_T4' => 11, 'CHAMP_F1_B_T5' => 13, 'CHAMP_F1_B_T6' => 15,
    'CHAMP_F2_A_T1' => 17, 'CHAMP_F2_A_T2' => 18, 'CHAMP_F2_A_T3' => 19,
    'CHAMP_F2_A_T4' => 21, 'CHAMP_F2_A_T5' => 22, 'CHAMP_F2_A_T6' => 23,
    'CHAMP_F2_B_T1' => 17, 'CHAMP_F2_B_T2' => 18, 'CHAMP_F2_B_T3' => 19,
    'CHAMP_F2_B_T4' => 21, 'CHAMP_F2_B_T5' => 22, 'CHAMP_F2_B_T6' => 23,
    'CHAMP_SF_T1' => 26, 'CHAMP_SF_T2' => 28,
    'CHAMP_FIN_T1' => 30, 'CHAMP_FIN_REPLAY' => 31,
];

// Etichetta del flag "supplementari e rigori" di una cella Champions
function etichetta_flag_suppl(string $cella): string
{
    $nomi = [
        'CHAMP_SF_T2'      => 'Semifinali ritorno',
        'CHAMP_FIN_T1'     => 'Finale',
        'CHAMP_FIN_REPLAY' => 'Replay finale',
    ];
    return 'Champions - ' . ($nomi[$cella] ?? $cella) . ': supplementari e rigori in caso di parità (1 = sì, 0 = no)';
}

// Parametri di stagione non riconducibili a bonus/malus o modificatori.
// Funzione (non const): una "const" non può contenere una chiamata di
// funzione come json_encode() nell'inizializzatore.
function parametri_default(): array
{
    $parametri = [
        ['codice' => 'SOSTITUZIONI_MAX_MOVIMENTO',   'etichetta' => 'Sostituzioni di movimento (portiere escluso)', 'valore' => '5'],
        ['codice' => 'SOSTITUZIONI_MAX_PORTIERE',    'etichetta' => 'Sostituzioni portiere',                        'valore' => '1'],
        ['codice' => 'RISERVE_UFFICIO_MAX',          'etichetta' => "Riserve d'ufficio: numero massimo schierabile", 'valore' => '1'],
        ['codice' => 'VOTO_UFFICIO_PORTIERE',        'etichetta' => "Voto d'ufficio portiere",                      'valore' => '3'],
        ['codice' => 'VOTO_UFFICIO_MOVIMENTO',       'etichetta' => "Voto d'ufficio giocatore di movimento",        'valore' => '4'],
        ['codice' => 'VOTO_UFFICIO_AMMONITO',        'etichetta' => "Voto d'ufficio giocatore ammonito senza voto", 'valore' => '5'],
        ['codice' => 'ULTIMA_GIORNATA_FATTORE_CASA', 'etichetta' => 'Ultima giornata con fattore casa (vuoto = sempre)', 'valore' => '28'],
        ['codice' => 'NUMERO_GIORNATE',              'etichetta' => 'Numero di giornate della stagione',            'valore' => '34'],
        ['codice' => 'TOPFLOP_SOGLIA_PERCENTUALE',   'etichetta' => 'Top/Flop 11: giocate minime (% delle partite giocate)', 'valore' => '50'],
        ['codice' => 'GIORNATA_SERIE_A_INIZIO',      'etichetta' => 'Giornata di Serie A di partenza',              'valore' => '4'],
        ['codice' => 'FORMAZIONE_CHAMPIONS_DIVERSA', 'etichetta' => 'Formazione Champions diversa da quella di campionato (1 = sì, 0 = no)', 'valore' => '1'],
        ['codice' => 'BLOCCO_FORMAZIONE_ATTIVO',     'etichetta' => 'Blocco inserimento formazione a 1 minuto dalla prima partita di Serie A (1 = sì, 0 = no)', 'valore' => '0'],
        // All Star Game (lib/AllStarGame.php): giornata in cui si gioca, vuoto = disattivato
        ['codice' => 'ASG_GIORNATA', 'etichetta' => 'All Star Game: giornata di fantacampionato in cui si gioca (vuoto = disattivato)', 'valore' => ''],
        ['codice' => 'NASCONDI_FORMAZIONE_CONSENTITO', 'etichetta' => 'Consenti di nascondere la formazione fino alla prima partita di Serie A (1 = sì, 0 = no)', 'valore' => '0'],
        // Mercato di riparazione - prima finestra (vedi lib/MercatoRiparazione.php).
        // MERCATO_GIORNATA_INIZIO vuoto = mercato disattivato.
        ['codice' => 'MERCATO_GIORNATA_INIZIO',       'etichetta' => 'Mercato di riparazione: giornata dopo la quale parte la prima sessione (vuoto = disattivato)', 'valore' => ''],
        ['codice' => 'MERCATO_PREZZO_PORTIERE',       'etichetta' => 'Mercato di riparazione: prezzo portiere (crediti)',       'valore' => '5'],
        ['codice' => 'MERCATO_PREZZO_DIFENSORE',      'etichetta' => 'Mercato di riparazione: prezzo difensore (crediti)',      'valore' => '5'],
        ['codice' => 'MERCATO_PREZZO_CENTROCAMPISTA', 'etichetta' => 'Mercato di riparazione: prezzo centrocampista (crediti)', 'valore' => '10'],
        ['codice' => 'MERCATO_PREZZO_ATTACCANTE',     'etichetta' => 'Mercato di riparazione: prezzo attaccante (crediti)',     'valore' => '20'],
        ['codice' => 'MERCATO_BUDGET_CREDITI',        'etichetta' => 'Mercato: budget crediti di ogni squadra (rosa + mercato)', 'valore' => '470'],
        ['codice' => 'MERCATO_TEMPO_LIMITE_ORE',      'etichetta' => 'Mercato di riparazione: tempo limite per fantallenatore (ore)', 'valore' => '24'],
        ['codice' => 'MERCATO_SOLLECITO_ORE',         'etichetta' => 'Mercato di riparazione: intervallo tra solleciti dopo la scadenza (ore)', 'valore' => '6'],
        ['codice' => 'FASCE_GOL_PUNTEGGIO',          'etichetta' => 'Fasce gol fatti da punteggio totale',
            'valore' => json_encode(FASCE_GOL_PUNTEGGIO_DEFAULT, JSON_UNESCAPED_UNICODE)],
        // Casi particolari della conversione punteggio -> gol
        // (CalcolatoreVoti::applicaRegoleGolPartita)
        ['codice' => 'GOL_DISTACCO_MIN_PUNTI',       'etichetta' => 'Punti di scarto minimo in fasce diverse', 'valore' => '3'],
        ['codice' => 'GOL_SOGLIA_PAREGGIO',          'etichetta' => 'Scarto minimo 1 a 0',                     'valore' => '66'],
        ['codice' => 'GOL_SOGLIA_OMAGGIO',           'etichetta' => 'Punteggio minimo al di sotto del quale scatta 1 gol per avversario', 'valore' => '59'],
    ];

    // Giornate di fantacampionato dei turni Champions (parametri CHAMP_*).
    // Fase 2: i gironi C e D corrispondono alle celle di configurazione A e B.
    foreach (CHAMPIONS_GIORNATE_DEFAULT as $codice => $giornata) {
        $parametri[] = ['codice' => $codice, 'etichetta' => "Champions - $codice: giornata di fantacampionato", 'valore' => (string) $giornata];
    }
    // Flag "supplementari e rigori" (semifinale di ritorno, finale, replay)
    foreach (CHAMPIONS_SUPPL_DEFAULT as $cella => $attivo) {
        $parametri[] = ['codice' => champions_codice_suppl($cella), 'etichetta' => etichetta_flag_suppl($cella), 'valore' => $attivo ? '1' : '0'];
    }
    return $parametri;
}

// Ultima stagione disponibile (la stessa elenca sistema.php?tipo=stagioni):
// solo questa ha la configurazione modificabile.
function ultima_stagione(): int
{
    $r = query_one("SELECT MAX(stagione) AS s FROM NEW_SQUADRE");
    return (int) ($r['s'] ?? 0);
}

function carica_bonus(int $stagione, $conn): array
{
    return query_all("SELECT codice, etichetta, valore, ordine, attivo
                       FROM NEW_REGOLE_BONUS
                       WHERE stagione = $stagione
                       ORDER BY ordine, codice");
}

function carica_algoritmi(int $stagione, $conn): array
{
    $rows = query_all("SELECT tipo, algoritmo, parametri, descrizione
                        FROM NEW_REGOLE_ALGORITMI
                        WHERE stagione = $stagione");
    $out = [];
    foreach ($rows as $r) {
        $out[$r['tipo']] = [
            'algoritmo'   => $r['algoritmo'],
            'descrizione' => $r['descrizione'],
            'parametri'   => json_decode($r['parametri'], true),
        ];
    }
    return $out;
}

function carica_parametri(int $stagione, $conn): array
{
    return query_all("SELECT codice, etichetta, valore
                       FROM NEW_PARAMETRI_STAGIONE
                       WHERE stagione = $stagione
                       ORDER BY codice");
}

function salva_parametro(int $stagione, string $codice, string $etichetta, string $valore, $conn): void
{
    $codiceEsc    = mysqli_real_escape_string($conn, $codice);
    $etichettaEsc = mysqli_real_escape_string($conn, $etichetta);
    $valoreEsc    = mysqli_real_escape_string($conn, $valore);

    $exists = query_one("SELECT COUNT(*) AS n FROM NEW_PARAMETRI_STAGIONE
                         WHERE stagione = $stagione AND codice = '$codiceEsc'");
    if ((int) $exists['n'] > 0) {
        mysqli_query($conn, "UPDATE NEW_PARAMETRI_STAGIONE
            SET etichetta = '$etichettaEsc', valore = '$valoreEsc'
            WHERE stagione = $stagione AND codice = '$codiceEsc'");
    } else {
        mysqli_query($conn, "INSERT INTO NEW_PARAMETRI_STAGIONE (stagione, codice, etichetta, valore)
            VALUES ($stagione, '$codiceEsc', '$etichettaEsc', '$valoreEsc')");
    }
}

// Copia bonus/algoritmi/parametri dalla stagione sorgente a quella nuova.
function copia_configurazione(int $stagioneOrigine, int $stagioneNuova, $conn): void
{
    $bonus = carica_bonus($stagioneOrigine, $conn);
    foreach ($bonus as $b) {
        $codice    = mysqli_real_escape_string($conn, $b['codice']);
        $etichetta = mysqli_real_escape_string($conn, $b['etichetta']);
        mysqli_query($conn, "INSERT INTO NEW_REGOLE_BONUS
            (stagione, codice, etichetta, valore, ordine, attivo)
            VALUES ($stagioneNuova, '$codice', '$etichetta', {$b['valore']}, {$b['ordine']}, {$b['attivo']})");
    }
    $algoritmi = carica_algoritmi($stagioneOrigine, $conn);
    foreach ($algoritmi as $tipo => $a) {
        salva_algoritmo($stagioneNuova, $tipo, $a['algoritmo'], $a['parametri'], $a['descrizione'], $conn);
    }
    $parametri = carica_parametri($stagioneOrigine, $conn);
    foreach ($parametri as $p) {
        salva_parametro($stagioneNuova, $p['codice'], $p['etichetta'], $p['valore'], $conn);
    }
}

function semina_default(int $stagione, $conn): void
{
    foreach (CODICI_BONUS_DEFAULT as $b) {
        mysqli_query($conn, "INSERT INTO NEW_REGOLE_BONUS
            (stagione, codice, etichetta, valore, ordine, attivo)
            VALUES ($stagione, '{$b['codice']}', '{$b['etichetta']}', {$b['valore']}, {$b['ordine']}, 1)");
    }
    foreach (ALGORITMI_DEFAULT as $tipo => $a) {
        salva_algoritmo($stagione, $tipo, $a['algoritmo'], $a['parametri'], $a['descrizione'], $conn);
    }
    $s = ALGORITMO_SUPPLEMENTARI_DEFAULT;
    salva_algoritmo($stagione, 'SUPPLEMENTARI', $s['algoritmo'], $s['parametri'], $s['descrizione'], $conn);
    foreach (parametri_default() as $p) {
        salva_parametro($stagione, $p['codice'], $p['etichetta'], $p['valore'], $conn);
    }
}

function salva_algoritmo(int $stagione, string $tipo, string $algoritmo, array $parametri, ?string $descrizione, $conn): void
{
    $tipoEsc  = mysqli_real_escape_string($conn, $tipo);
    $algoEsc  = mysqli_real_escape_string($conn, $algoritmo);
    $descEsc  = $descrizione !== null ? "'" . mysqli_real_escape_string($conn, $descrizione) . "'" : "NULL";
    $paramEsc = mysqli_real_escape_string($conn, json_encode($parametri, JSON_UNESCAPED_UNICODE));

    $exists = query_one("SELECT COUNT(*) AS n FROM NEW_REGOLE_ALGORITMI
                         WHERE stagione = $stagione AND tipo = '$tipoEsc'");
    if ((int) $exists['n'] > 0) {
        mysqli_query($conn, "UPDATE NEW_REGOLE_ALGORITMI
            SET algoritmo = '$algoEsc', parametri = '$paramEsc', descrizione = $descEsc
            WHERE stagione = $stagione AND tipo = '$tipoEsc'");
    } else {
        mysqli_query($conn, "INSERT INTO NEW_REGOLE_ALGORITMI (stagione, tipo, algoritmo, parametri, descrizione)
            VALUES ($stagione, '$tipoEsc', '$algoEsc', '$paramEsc', $descEsc)");
    }
}

// ============================================================
// POST
// ============================================================
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $input    = json_decode(file_get_contents("php://input"), true) ?? $_POST;
    $stagione = (int) ($input['stagione'] ?? 0);
    if (!$stagione) api_error("Parametro obbligatorio mancante: stagione", 400);
    if ($stagione !== ultima_stagione()) {
        api_error("Le regole di calcolo sono modificabili solo per l'ultima stagione", 403);
    }

    // Giornate Champions: validate prima di scrivere qualunque cosa.
    if (isset($input['parametri']) && is_array($input['parametri'])) {
        $champ = [];
        $maxGiornate = null;
        $mercatoG0 = null;
        $asgG = null;
        foreach ($input['parametri'] as $p) {
            $cod = trim((string) ($p['codice'] ?? ''));
            $val = trim((string) ($p['valore'] ?? ''));
            if ($cod === 'NUMERO_GIORNATE' && (!ctype_digit($val) || (int) $val < 1 || (int) $val > 99)) {
                api_error("Il numero di giornate deve essere un intero tra 1 e 99", 400);
            }
            if ($cod === 'MERCATO_GIORNATA_INIZIO' && $val !== '' && (!ctype_digit($val) || (int) $val < 1)) {
                api_error("La giornata di inizio del mercato di riparazione deve essere un intero >= 1 (oppure vuota per disattivarlo)", 400);
            }
            if (in_array($cod, ['MERCATO_PREZZO_PORTIERE', 'MERCATO_PREZZO_DIFENSORE', 'MERCATO_PREZZO_CENTROCAMPISTA', 'MERCATO_PREZZO_ATTACCANTE'], true)
                && !ctype_digit($val)) {
                api_error("I prezzi del mercato di riparazione devono essere numeri interi >= 0", 400);
            }
            if ($cod === 'MERCATO_BUDGET_CREDITI' && (!ctype_digit($val) || (int) $val < 1)) {
                api_error("Il budget di mercato deve essere un intero >= 1 (crediti)", 400);
            }
            if (in_array($cod, ['MERCATO_TEMPO_LIMITE_ORE', 'MERCATO_SOLLECITO_ORE'], true)
                && (!ctype_digit($val) || (int) $val < 1)) {
                api_error("Tempo limite e intervallo solleciti del mercato devono essere interi >= 1 (ore)", 400);
            }
            if ($cod === 'MERCATO_GIORNATA_INIZIO' && $val !== '') $mercatoG0 = (int) $val;
            if ($cod === 'ASG_GIORNATA' && $val !== '') {
                if (!ctype_digit($val) || (int) $val < 1) {
                    api_error("La giornata dell'All Star Game deve essere un intero >= 1 (vuoto = disattivato)", 400);
                }
                $asgG = (int) $val;
            }
            if ($cod === 'GIORNATA_SERIE_A_INIZIO' && (!ctype_digit($val) || (int) $val < 1)) {
                api_error("La giornata di Serie A di partenza deve essere un intero >= 1", 400);
            }
            if (in_array($cod, ['BLOCCO_FORMAZIONE_ATTIVO', 'NASCONDI_FORMAZIONE_CONSENTITO'], true)
                && !in_array($val, ['0', '1'], true)) {
                api_error("Il parametro \"$cod\" ammette solo 0 o 1", 400);
            }
            if ($cod === 'RISERVE_UFFICIO_MAX' && (!ctype_digit($val) || (int) $val > 11)) {
                api_error("Il numero massimo di riserve d'ufficio deve essere un intero tra 0 e 11", 400);
            }
            if (in_array($cod, ['GOL_DISTACCO_MIN_PUNTI', 'GOL_SOGLIA_PAREGGIO', 'GOL_SOGLIA_OMAGGIO'], true)
                && (!is_numeric($val) || (float) $val < 0)) {
                api_error("I parametri dei casi particolari sui gol devono essere numeri >= 0", 400);
            }
            if (in_array($cod, ['VOTO_UFFICIO_PORTIERE', 'VOTO_UFFICIO_MOVIMENTO', 'VOTO_UFFICIO_AMMONITO'], true)
                && (!is_numeric($val) || (float) $val < 0 || (float) $val > 10)) {
                api_error("Il voto d'ufficio deve essere un numero tra 0 e 10", 400);
            }
            if (substr($cod, -strlen(CHAMPIONS_SUPPL_SUFFISSO)) === CHAMPIONS_SUPPL_SUFFISSO
                && strpos($cod, 'CHAMP_') === 0) {
                // Flag supplementari e rigori: solo 1 / 0 e solo sulle celle che lo ammettono
                if (!in_array($val, ['0', '1'], true)
                    || !champions_cella_ammette_suppl(substr($cod, 0, -strlen(CHAMPIONS_SUPPL_SUFFISSO)))) {
                    api_error("Parametro \"$cod\" non valido: ammesso solo 0 o 1 su una cella valida della Champions", 400);
                }
            } elseif (strpos($cod, 'CHAMP_') === 0) {
                $champ[$cod] = (string) ($p['valore'] ?? '');
            }
            if ($cod === 'NUMERO_GIORNATE' && ctype_digit(trim((string) ($p['valore'] ?? '')))) {
                $maxGiornate = (int) $p['valore'];
            }
        }
        if ($asgG !== null && $maxGiornate !== null && $asgG > $maxGiornate) {
            api_error("La giornata dell'All Star Game non può superare il numero di giornate ($maxGiornate)", 400);
        }
        // Le 4 sessioni del mercato terminano all'inizio della giornata G0+4: deve esistere
        if ($mercatoG0 !== null && $maxGiornate !== null && $mercatoG0 + 4 > $maxGiornate) {
            api_error("Il mercato di riparazione occupa 4 sessioni: la giornata di inizio non puo' superare " . ($maxGiornate - 4) . " (numero giornate $maxGiornate)", 400);
        }
        if (!empty($champ)) {
            $errChamp = champions_valida_giornate($champ, $maxGiornate);
            if (!empty($errChamp)) {
                api_error("Giornate Champions non valide: " . implode(" — ", array_column($errChamp, 1)), 400);
            }
        }
    }

    if (isset($input['bonus']) && is_array($input['bonus'])) {
        foreach ($input['bonus'] as $b) {
            $codice = trim((string) ($b['codice'] ?? ''));
            if ($codice === '') continue;
            if (!preg_match('/^[A-Z0-9_]{2,30}$/', $codice)) {
                api_error("Codice bonus non valido: \"$codice\" (solo lettere maiuscole, cifre e underscore)", 400);
            }
            $etichetta = trim((string) ($b['etichetta'] ?? $codice));
            if (!is_numeric($b['valore'] ?? null)) {
                api_error("Valore non numerico per la voce \"$codice\"", 400);
            }
            $valore = (float) $b['valore'];
            $ordine = (int) ($b['ordine'] ?? 0);
            $attivo = empty($b['attivo']) ? 0 : 1;

            $codiceEsc    = mysqli_real_escape_string($conn, $codice);
            $etichettaEsc = mysqli_real_escape_string($conn, $etichetta);

            $exists = query_one("SELECT COUNT(*) AS n FROM NEW_REGOLE_BONUS
                                 WHERE stagione = $stagione AND codice = '$codiceEsc'");
            if ((int) $exists['n'] > 0) {
                mysqli_query($conn, "UPDATE NEW_REGOLE_BONUS
                    SET etichetta = '$etichettaEsc', valore = $valore, ordine = $ordine, attivo = $attivo
                    WHERE stagione = $stagione AND codice = '$codiceEsc'");
            } else {
                mysqli_query($conn, "INSERT INTO NEW_REGOLE_BONUS
                    (stagione, codice, etichetta, valore, ordine, attivo)
                    VALUES ($stagione, '$codiceEsc', '$etichettaEsc', $valore, $ordine, $attivo)");
            }
        }
    }

    if (isset($input['algoritmi']) && is_array($input['algoritmi'])) {
        foreach ($input['algoritmi'] as $tipo => $a) {
            if (!in_array($tipo, ['DIFESA', 'CENTROCAMPO', 'ATTACCO', 'SUPPLEMENTARI'], true)) {
                api_error("Tipo di algoritmo non valido: \"$tipo\"", 400);
            }
            $algoritmo = trim((string) ($a['algoritmo'] ?? ''));
            if ($algoritmo === '') api_error("Manca il codice algoritmo per \"$tipo\"", 400);
            $parametri = $a['parametri'] ?? null;
            if (!is_array($parametri)) api_error("Parametri mancanti o non validi per \"$tipo\"", 400);

            // Validazione minima delle fasce: da/a numerici o null, bonus numerico
            foreach ($parametri['fasce'] ?? [] as $f) {
                foreach (['da', 'a'] as $k) {
                    if (isset($f[$k]) && $f[$k] !== null && !is_numeric($f[$k])) {
                        api_error("Fascia non valida in \"$tipo\": \"$k\" deve essere numerico o vuoto", 400);
                    }
                }
                // I supplementari convertono punti in GOL (intero >= 0), gli altri in bonus
                $campoFascia = $tipo === 'SUPPLEMENTARI' ? 'gol' : 'bonus';
                if (!isset($f[$campoFascia]) || !is_numeric($f[$campoFascia])) {
                    api_error("Fascia non valida in \"$tipo\": \"$campoFascia\" deve essere numerico", 400);
                }
                if ($tipo === 'SUPPLEMENTARI' && ((float) $f['gol'] < 0 || (float) $f['gol'] != floor((float) $f['gol']))) {
                    api_error("Fascia non valida in \"SUPPLEMENTARI\": i gol devono essere un intero >= 0", 400);
                }
            }
            if ($tipo === 'SUPPLEMENTARI') {
                foreach (['ogni_punti', 'gol_ogni'] as $k) {
                    if (isset($parametri[$k]) && (!is_numeric($parametri[$k]) || (float) $parametri[$k] < 0)) {
                        api_error("\"$k\" dei supplementari deve essere un numero >= 0", 400);
                    }
                }
            }
            if ($tipo === 'CENTROCAMPO' && isset($parametri['voto_fittizio']) && !is_numeric($parametri['voto_fittizio'])) {
                api_error("\"voto_fittizio\" del centrocampo deve essere numerico", 400);
            }

            salva_algoritmo($stagione, $tipo, $algoritmo, $parametri, $a['descrizione'] ?? null, $conn);
        }
    }

    if (isset($input['parametri']) && is_array($input['parametri'])) {
        foreach ($input['parametri'] as $p) {
            $codice = trim((string) ($p['codice'] ?? ''));
            if ($codice === '') continue;
            if (!preg_match('/^[A-Z0-9_]{2,50}$/', $codice)) {
                api_error("Codice parametro non valido: \"$codice\" (solo lettere maiuscole, cifre e underscore)", 400);
            }
            $etichetta = trim((string) ($p['etichetta'] ?? $codice));
            $valore    = (string) ($p['valore'] ?? '');
            salva_parametro($stagione, $codice, $etichetta, $valore, $conn);
        }
    }

    api_success(["ok" => true]);
}

// ============================================================
// GET
// ============================================================
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    api_error("Metodo non consentito. Usare GET o POST.", 405);
}

$stagione = param_int("stagione");
if (!$stagione) api_error("Parametro obbligatorio mancante: stagione", 400);

$ultima       = ultima_stagione();
$modificabile = ($stagione === $ultima);

$bonus        = carica_bonus($stagione, $conn);
$algoritmi    = carica_algoritmi($stagione, $conn);
$parametri    = carica_parametri($stagione, $conn);
$ereditata_da = null;

if (empty($bonus) && empty($algoritmi) && empty($parametri)) {
    // Prima configurazione per questa stagione: eredita dalla stagione
    // configurata più recente, se esiste, altrimenti semina i default.
    $altra = query_one("SELECT MAX(stagione) AS s FROM NEW_REGOLE_BONUS WHERE stagione <> $stagione");
    $stagioneOrigine = (int) ($altra['s'] ?? 0);

    if ($modificabile) {
        if ($stagioneOrigine > 0) {
            copia_configurazione($stagioneOrigine, $stagione, $conn);
            $ereditata_da = $stagioneOrigine;
        } else {
            semina_default($stagione, $conn);
        }
        $bonus     = carica_bonus($stagione, $conn);
        $algoritmi = carica_algoritmi($stagione, $conn);
        $parametri = carica_parametri($stagione, $conn);
    } else {
        // Stagione precedente senza configurazione: sola lettura, nessuna
        // scrittura. Si mostra quella della stagione configurata più
        // vicina (preferibilmente precedente).
        $vicina = query_one("SELECT MAX(stagione) AS s FROM NEW_REGOLE_BONUS WHERE stagione < $stagione");
        $stagioneOrigine = (int) ($vicina['s'] ?? 0) ?: $stagioneOrigine;
        if ($stagioneOrigine > 0) {
            $bonus     = carica_bonus($stagioneOrigine, $conn);
            $algoritmi = carica_algoritmi($stagioneOrigine, $conn);
            $parametri = carica_parametri($stagioneOrigine, $conn);
            $ereditata_da = $stagioneOrigine;
        }
    }
}

// Calcolo supplementari: stagioni configurate prima della sua introduzione.
// Per l'ultima stagione (modificabile) si scrive la configurazione di default;
// per le precedenti la si mostra soltanto, senza scrivere nulla.
if (!isset($algoritmi['SUPPLEMENTARI']) && (!empty($algoritmi) || !empty($bonus))) {
    $sd = ALGORITMO_SUPPLEMENTARI_DEFAULT;
    if ($modificabile) {
        salva_algoritmo($stagione, 'SUPPLEMENTARI', $sd['algoritmo'], $sd['parametri'], $sd['descrizione'], $conn);
    }
    $algoritmi['SUPPLEMENTARI'] = [
        'algoritmo'   => $sd['algoritmo'],
        'descrizione' => $sd['descrizione'],
        'parametri'   => $sd['parametri'],
    ];
}

// Struttura dei turni Champions, con la giornata suggerita dal calendario
// esistente (stagione stessa o, in mancanza, precedente) per ogni cella.
$suggerite = champions_suggerite($stagione);
if (empty($suggerite)) $suggerite = champions_suggerite($stagione - 1);
$champions = champions_fasi();
foreach ($champions as &$fase) {
    foreach ($fase['turni'] as &$turno) {
        foreach ($turno['celle'] as &$cella) {
            $cella['suggerita'] = $suggerite[$cella['codice']] ?? null;
        }
        unset($cella);
    }
    unset($turno);
}
unset($fase);

// Compatibilità con i vecchi codici CHAMP_* senza girone: se la cella nuova
// non è ancora salvata, la si presenta con il valore del vecchio codice.
$presenti = array_column($parametri, 'codice');
foreach (champions_parametri_stagione($stagione) as $cod => $val) {
    if (!in_array($cod, $presenti, true)) {
        $parametri[] = ['codice' => $cod, 'etichetta' => $cod, 'valore' => $val];
    }
}

// Flag "supplementari e rigori": se non ancora salvato si propone il default
// (attivo su semifinale di ritorno, finale e replay).
$flagSuppl = champions_flag_supplementari($stagione);
foreach ($flagSuppl as $cella => $attivo) {
    $cod = champions_codice_suppl($cella);
    if (!in_array($cod, $presenti, true) && !in_array($cod, array_column($parametri, 'codice'), true)) {
        $parametri[] = ['codice' => $cod, 'etichetta' => etichetta_flag_suppl($cella), 'valore' => $attivo ? '1' : '0'];
    }
}

api_success([
    "stagione"        => $stagione,
    "ultima_stagione" => $ultima,
    "modificabile"    => $modificabile,
    "champions"       => $champions,
    "ereditata_da"    => $ereditata_da,
    "bonus"           => $bonus,
    "algoritmi"       => $algoritmi,
    "parametri"       => $parametri,
]);
