<?php
// ============================================================
// api/dashboard_prepara.php
// GET ?stagione=2026&id_squadra=3&competizione=CAMP|CHAMP
//
// Area "Prepara la prossima partita" della Dashboard squadra, per UNA
// competizione (campionato = default, Champions).
//
//   match              prossima partita della competizione (giornata,
//                      casa/trasferta, avversario, scadenza formazione);
//                      null se non c'è
//   forma_avversario   ultime 10 partite dell'avversario nella stessa
//                      competizione (la UI mostra le ultime 5 o 10)
//   moduli_avversario  moduli schierati dall'avversario nella stagione
//   storico            scontri diretti con l'avversario del match (campionato
//                      E Champions, tutte le stagioni), calcolati sull'avversario
//                      della competizione selezionata; null se non c'e' match
//   formazioni         formazione propria e dell'avversario per questo match,
//                      se inserite (null altrimenti)
//   rosa               ogni giocatore della rosa con: squadra di Serie A,
//                      avversaria di Serie A della giornata, casa/trasferta,
//                      presenze e medie voto/fantavoto (per il Top 11).
//                      presenze/media_* contano solo le giornate in cui il
//                      giocatore ha concorso al punteggio (schierato);
//                      tutta_rosa {presenze, media_voto, media_fantavoto} conta
//                      le giornate in cui era in rosa con un voto reale,
//                      schierato o no (lib/StatisticheRosa.php); null se non
//                      calcolabile (vedi rosa_non_disponibile)
//   rosa_non_disponibile  messaggio se la vista "tutta la rosa" non è
//                      calcolabile per la stagione (voti Serie A o regole
//                      mancanti), altrimenti null
//   incontri_serie_a   partite di Serie A della giornata, con i giocatori
//                      della rosa schierabili da ciascun lato
//   rosa_avversario    giocatori della rosa dell'AVVERSARIO del match (squadra di
//                      Serie A, avversaria della giornata, casa/trasferta);
//                      [] se non c'e' match
//   incontri_avversario  come incontri_serie_a, ma con i giocatori dell'avversario
//   ultima_formazione_avversario  ultima formazione schierata dall'avversario nella
//                      competizione selezionata (campionato o Champions), con voti e
//                      fantavoti: {giornata, partita, giocatori}; null se non ha giocato
//   rosa[].forma / forma_rosa, rosa_avversario[].forma / forma_rosa
//                      widget "Giocatori piu' in forma": stesse medie di presenze/media_voto/
//                      media_fantavoto ma calcolate SOLO sulle ultime DP_GIORNATE_FORMA (5)
//                      giornate giocate (e chiuse) dalla squadra nella competizione:
//                      `forma` = solo schierati, `forma_rosa` = tutta la rosa (null se non
//                      calcolabile). Le giornate considerate sono in giornate_forma
//                      {mia, avversario}.
//   rosa_avversario[].presenze / media_voto / media_fantavoto / tutta_rosa  medie dei
//                      giocatori dell'avversario nella competizione (stesso significato di `rosa`):
//                      servono a evidenziare i giocatori da temere (fantamedia piu' alta)
//
// Giornata di Serie A = giornata di fantacampionato + GIORNATA_SERIE_A_INIZIO
// - 1 (vedi ds_inizio_giornata). Per la Champions si usa la giornata del match.
// VOTO = voto base senza bonus/malus, FANTAVOTO = voto con bonus/malus.
// Le giornate non chiuse non entrano mai nelle medie, nella forma e nei moduli.
//
// ATTENZIONE: FORMAZIONE_AVVERSARIO_VISIBILE decide se la formazione già
// inserita dall'avversario è mostrata anche PRIMA del limite di inserimento
// (comportamento della dashboard esistente). Con false resta nascosta fino
// alla scadenza.
// FORMAZIONE NASCOSTA: se l'avversario ha scelto "nascondi formazione"
// (parametro NASCONDI_FORMAZIONE_CONSENTITO, lib/FormazioniBlocco.php), la sua
// formazione resta nascosta (avversario_nascosta = true) fino all'inizio della
// prima partita di Serie A della giornata. Lo stesso vale per la formazione
// "mia" se la dashboard è guardata da un'altra squadra (id_richiedente, che
// se assente coincide con id_squadra): mia_nascosta = true.
// ============================================================
require_once __DIR__ . "/connect.php";
require_once __DIR__ . "/lib/StatoGiornata.php";
require_once __DIR__ . "/lib/ChampionsCalendario.php";
require_once __DIR__ . "/lib/FormazioniChampions.php";
require_once __DIR__ . "/lib/DashboardSquadra.php";
require_once __DIR__ . "/lib/FormazioniBlocco.php";
require_once __DIR__ . "/lib/StatisticheRosa.php";
require_once __DIR__ . "/lib/ListaGiocatori.php";
require_once __DIR__ . "/lib/FormazioniAutomatiche.php";

const FORMAZIONE_AVVERSARIO_VISIBILE = true;

// Perimetro del widget "Giocatori piu' in forma": ultime N giornate giocate dalla squadra
const DP_GIORNATE_FORMA = 5;

$stagione  = param_int("stagione");
$idSquadra = param_int("id_squadra");
$idRichiedente = param_int("id_richiedente", false) ?? $idSquadra;
$comp      = strtoupper(trim((string) (param_str("competizione", false) ?: "CAMP")));
if (!in_array($comp, ["CAMP", "CHAMP"], true)) api_error("Competizione non valida (CAMP o CHAMP)", 400);
$champ = $comp === "CHAMP";

// ── Giornate pubbliche e giornata corrente ───────────────────

$storica = $stagione !== sg_ultima_stagione();
$chiuse  = [];
foreach (query_all("SELECT giornata FROM NEW_CALENDARIO_CK
                    WHERE stagione = $stagione AND ck_giocata = 'S'") as $c) {
    $chiuse[(int) $c["giornata"]] = true;
}
$pub = fn(int $g): bool => $storica || isset($chiuse[$g]);

$ultimaChiusa = $chiuse ? max(array_keys($chiuse)) : 0;
$ultCal = query_one("SELECT MAX(giornata) AS u FROM NEW_CALENDARIO WHERE stagione = $stagione");
$ultimaCalendario = (int) ($ultCal["u"] ?? 0);
$conclusa  = $ultimaCalendario === 0 || $ultimaChiusa >= $ultimaCalendario;
$giornataF = $conclusa ? $ultimaCalendario : $ultimaChiusa + 1;
// Squadre senza formazione a giornata iniziata: vale quella della giornata precedente
fa_inserisci_mancanti($stagione);

if (!query_one("SELECT id FROM NEW_SQUADRE WHERE id = $idSquadra AND stagione = $stagione")) {
    api_error("Squadra non trovata", 404);
}

$vuoto = [
    "stagione" => $stagione, "competizione" => $comp, "conclusa" => $conclusa,
    "match" => null, "forma_avversario" => [], "moduli_avversario" => null, "storico" => null,
    "formazioni" => ["mia" => null, "mia_nascosta" => false, "avversario" => null, "avversario_nascosta" => false],
    "giornata_serie_a" => null, "rosa" => [], "incontri_serie_a" => [],
    "rosa_avversario" => [], "incontri_avversario" => [], "ultima_formazione_avversario" => null,
    "giornate_forma" => ["mia" => [], "avversario" => []],
];
if ($conclusa) api_success($vuoto);

// ── Helper ───────────────────────────────────────────────────

function dp_norm(?string $s): string
{
    $s = trim((string) $s);
    return function_exists("mb_strtoupper") ? mb_strtoupper($s, "UTF-8") : strtoupper($s);
}

/**
 * id_giocatore => nome della squadra di Serie A. Base: staging dell'asta;
 * l'ultima squadra con cui il giocatore compare nei voti Serie A prevale
 * (gestisce i trasferimenti). Stessa regola di lib/SimulazioneGiornata.php.
 */
function dp_squadre_serie_a(int $stagione): array
{
    $mappa = [];
    foreach (query_all("SELECT id_giocatore, squadra_serie_a AS squadra
                        FROM NEW_GIOCATORI_BASE_ASTA WHERE stagione = $stagione") as $r) {
        $mappa[(int) $r["id_giocatore"]] = $r["squadra"];
    }
    foreach (query_all("SELECT id_giocatore, squadra FROM NEW_VOTI_SERIE_A
                        WHERE stagione = $stagione ORDER BY giornata") as $r) {
        $mappa[(int) $r["id_giocatore"]] = $r["squadra"];
    }
    return $mappa;
}

/** Ultime $n giornate (in ordine crescente) tra le partite giocate e pubbliche di una squadra. */
function dp_ultime_giornate(array $partite, int $n): array
{
    $g = array_values(array_unique(array_map(fn($p) => (int) $p["giornata"], $partite)));
    sort($g);
    return array_slice($g, -$n);
}

/**
 * Presenze e medie dei soli giocatori schierati (giocata = 1) nelle giornate indicate:
 * id_giocatore => riga con presenze, voto, fantavoto (stesso formato di $medie).
 */
function dp_medie_schierati(string $tabVoti, int $stagione, int $idSquadra, array $giornate): array
{
    if (!$giornate) return [];
    $lista = implode(",", array_map("intval", $giornate));
    $out = [];
    foreach (query_all("SELECT v.id_giocatore, COUNT(*) AS presenze, AVG(v.voto) AS voto, AVG(v.totale) AS fantavoto
                        FROM $tabVoti v
                        WHERE v.stagione = $stagione AND v.id_squadra = $idSquadra AND v.giocata = 1
                          AND v.giornata IN ($lista)
                        GROUP BY v.id_giocatore") as $r) {
        $out[(int) $r["id_giocatore"]] = $r;
    }
    return $out;
}

/** Riga {presenze, media_voto, media_fantavoto} di un giocatore dalle medie degli schierati. */
function dp_riga_forma(?array $m): array
{
    return [
        "presenze"        => $m ? (int) $m["presenze"] : 0,
        "media_voto"      => $m ? round((float) $m["voto"], 2) : null,
        "media_fantavoto" => $m ? round((float) $m["fantavoto"], 2) : null,
    ];
}

/** Modulo ("4-3-3") dai conteggi dei titolari per ruolo; null se non sono 11. */
function dp_modulo(array $perRuolo): ?string
{
    $d = $perRuolo[2] ?? 0; $c = $perRuolo[3] ?? 0; $a = $perRuolo[4] ?? 0; $p = $perRuolo[1] ?? 0;
    if ($p !== 1 || $d + $c + $a !== 10) return null;
    return "$d-$c-$a";
}

// ── Prossimo match della competizione ────────────────────────

$match = null;
$tabMia = FORMAZIONE_TAB_CAMPIONATO;
$tabAvv = FORMAZIONE_TAB_CAMPIONATO;
$giornataMatch = $giornataF;

if (!$champ) {
    $ac   = ds_avversario_camp($stagione, $giornataF, $idSquadra);
    $avvC = $ac ? ds_avversario($stagione, $ac["id_avv"]) : null;
    if ($avvC) {
        $match = ["giornata" => $giornataF, "casa" => $ac["casa"], "turno" => null,
                  "rigori" => false, "avversario" => $avvC];
    }
} else {
    $pc   = ds_prossima_champions($stagione, $idSquadra, $giornataF);
    $avvH = $pc ? ds_avversario($stagione, $pc["id_avv"]) : null;
    if ($pc && $avvH) {
        $giornataMatch = $pc["giornata"];
        $match = ["giornata" => $pc["giornata"], "casa" => $pc["casa"], "turno" => $pc["turno"],
                  "rigori" => $pc["rigori"], "avversario" => $avvH];
        $tabMia = formazione_tabella_champions($stagione, $giornataMatch, $idSquadra);
        $tabAvv = formazione_tabella_champions($stagione, $giornataMatch, $avvH["id"]);
    }
}

[$giornataSerieA, $scadenza] = ds_inizio_giornata($stagione, $giornataMatch);
if ($match) $match["scadenza"] = $scadenza;
$scaduta = $scadenza !== null && strtotime($scadenza) <= time();

// ── Avversario: forma, moduli, formazioni ────────────────────

$forma = [];
$ultimaFormAvv = null;
$moduli = null;
$formazioni = ["mia" => null, "avversario" => null, "avversario_nascosta" => false];

if ($match) {
    $idAvv = $match["avversario"]["id"];

    $partiteAvv = $champ
        ? ds_partite_champ($stagione, $idAvv, $pub)
        : ds_partite_camp($stagione, $idAvv, $pub);
    $forma = array_slice(array_reverse($partiteAvv), 0, 10);

    // Ultima formazione schierata dall'avversario (ultima partita pubblica della competizione)
    if ($partiteAvv) {
        $ultP = end($partiteAvv);
        $gU   = (int) $ultP["giornata"];
        $ultimaFormAvv = [
            "giornata"  => $gU,
            "partita"   => $ultP,
            "giocatori" => $champ
                ? ds_formazione_con_voti($stagione, $gU, $idAvv, formazione_tabella_champions($stagione, $gU, $idAvv), "NEW_VOTI_CHAMP")
                : ds_formazione_con_voti($stagione, $gU, $idAvv),
        ];
    }

    // Moduli schierati: una formazione completa (11 titolari) per giornata chiusa
    $perGiornata = [];   // giornata => [ruolo => n]
    if (!$champ) {
        foreach (query_all("SELECT f.GIORNATA AS g, gg.ruolo AS r, COUNT(*) AS n
                            FROM NEW_FORMAZIONI f
                            JOIN " . rs_sql_anagrafica($stagione) . " gg ON gg.id = f.ID_GIOCATORE AND gg.stagione = f.STAGIONE
                            WHERE f.STAGIONE = $stagione AND f.ID_SQUADRA = $idAvv
                              AND f.MAGLIA BETWEEN 1 AND 11
                            GROUP BY f.GIORNATA, gg.ruolo") as $r) {
            if (!$pub((int) $r["g"])) continue;
            $perGiornata[(int) $r["g"]][(int) $r["r"]] = (int) $r["n"];
        }
    } else {
        // Formazione Champions effettiva: dipende dalla giornata (può essere quella di campionato)
        foreach ($partiteAvv as $p) {
            $g   = (int) $p["giornata"];
            $tab = formazione_tabella_champions($stagione, $g, $idAvv);
            foreach (query_all("SELECT gg.ruolo AS r, COUNT(*) AS n
                                FROM $tab f
                                JOIN " . rs_sql_anagrafica($stagione) . " gg ON gg.id = f.ID_GIOCATORE AND gg.stagione = f.STAGIONE
                                WHERE f.STAGIONE = $stagione AND f.ID_SQUADRA = $idAvv AND f.GIORNATA = $g
                                  AND f.MAGLIA BETWEEN 1 AND 11
                                GROUP BY gg.ruolo") as $r) {
                $perGiornata[$g][(int) $r["r"]] = (int) $r["n"];
            }
        }
    }
    $conteggio = [];
    foreach ($perGiornata as $perRuolo) {
        $m = dp_modulo($perRuolo);
        if ($m !== null) $conteggio[$m] = ($conteggio[$m] ?? 0) + 1;
    }
    arsort($conteggio);
    $tot = array_sum($conteggio);
    $moduli = [
        "campione"     => $tot,
        "distribuzione" => array_map(fn($m, $n) => [
            "modulo" => $m, "n" => $n, "perc" => round($n / $tot * 100, 1),
        ], array_keys($conteggio), array_values($conteggio)),
    ];

    // Formazioni per questo scontro (se inserite)
    $mia = ds_formazione($stagione, $giornataMatch, $idSquadra, $tabMia);
    $avv = ds_formazione($stagione, $giornataMatch, $idAvv, $tabAvv);
    $formazioni["mia_nascosta"] = false;
    if ($mia && fb_formazione_nascosta_a($stagione, $giornataMatch, $idSquadra, $idRichiedente)) {
        $mia = [];
        $formazioni["mia_nascosta"] = true;
    }
    $formazioni["mia"] = $mia ?: null;
    $avvNascosta = $avv && fb_formazione_nascosta_a($stagione, $giornataMatch, $idAvv, $idRichiedente);
    if ($avv && (($avvNascosta) || (!FORMAZIONE_AVVERSARIO_VISIBILE && !$scaduta))) {
        $formazioni["avversario_nascosta"] = true;   // inserita, ma non ancora visibile
    } else {
        $formazioni["avversario"] = $avv ?: null;
    }
}

// ── Storico scontri diretti con l'avversario del match ───────
// Calcolato sull'avversario della competizione selezionata (in Champions e'
// quello del girone/turno, non quello di campionato: le due squadre si
// incontrano in Champions solo se sono nello stesso gruppo).
$storico = null;
if ($match) {
    $storico = ["campionato" => null, "champions" => null];
    $uMe  = query_one("SELECT utenza FROM NEW_UTENZE WHERE stagione = $stagione AND id = $idSquadra LIMIT 1");
    $uAvv = query_one("SELECT utenza FROM NEW_UTENZE WHERE stagione = $stagione AND id = " . (int) $match["avversario"]["id"] . " LIMIT 1");
    if ($uMe && $uAvv && $uMe["utenza"] !== null && $uAvv["utenza"] !== null) {
        $storico["campionato"] = ds_storico("NEW_RISULTATI",       "id_squadra", false, $stagione, $uMe["utenza"], $uAvv["utenza"], $pub);
        $storico["champions"]  = ds_storico_champions($stagione, $uMe["utenza"], $uAvv["utenza"], $pub);
    }
}

// ── Rosa: Serie A, avversarie, medie voto ────────────────────

$tabVoti = $champ ? "NEW_VOTI_CHAMP" : "NEW_VOTI";
$condPub = $storica ? "1 = 1"
         : ($chiuse ? "v.giornata IN (" . implode(",", array_keys($chiuse)) . ")" : "1 = 0");

$medie = [];
foreach (query_all("SELECT v.id_giocatore, COUNT(*) AS presenze, AVG(v.voto) AS voto, AVG(v.totale) AS fantavoto
                    FROM $tabVoti v
                    WHERE v.stagione = $stagione AND v.id_squadra = $idSquadra AND v.giocata = 1 AND $condPub
                    GROUP BY v.id_giocatore") as $r) {
    $medie[(int) $r["id_giocatore"]] = $r;
}

// Vista "tutta la rosa": presenze e medie indipendenti dallo schieramento
// (giornate giocate dalla squadra nella competizione, giocatore in rosa con voto)
$mieiRisultati = $champ ? ds_partite_champ($stagione, $idSquadra, $pub) : ds_partite_camp($stagione, $idSquadra, $pub);
$mediePerRosa = null;
$rosaNonDisponibile = null;
try {
    $mediePerRosa = sr_medie_per_giocatore(
        sr_voti_rosa($stagione, $idSquadra, $champ, array_column($mieiRisultati, "giornata"))
    );
} catch (StatisticheRosaNonDisponibili $e) {
    $rosaNonDisponibile = $e->getMessage();
}

// Widget "Giocatori piu' in forma": ultime DP_GIORNATE_FORMA giornate giocate dalla squadra
$giornateFormaMia = dp_ultime_giornate($mieiRisultati, DP_GIORNATE_FORMA);
$medieFormaMia = dp_medie_schierati($tabVoti, $stagione, $idSquadra, $giornateFormaMia);
$formaRosaMia = null;
if ($rosaNonDisponibile === null) {
    try {
        $formaRosaMia = sr_medie_per_giocatore(sr_voti_rosa($stagione, $idSquadra, $champ, $giornateFormaMia));
    } catch (StatisticheRosaNonDisponibili $e) { /* resta null */ }
}

$partiteSerieA = query_all("SELECT n_partita, data_partita, ora_partita, squadra_casa, squadra_ospite
                            FROM NEW_CALENDARIO_SERIE_A
                            WHERE stagione = $stagione AND giornata = $giornataSerieA
                            ORDER BY data_partita, COALESCE(ora_partita, '23:59:59'), n_partita");
$perSquadraSerieA = [];   // nome normalizzato => dati della sua partita
foreach ($partiteSerieA as $p) {
    $base = ["data" => $p["data_partita"], "ora" => $p["ora_partita"]];
    $perSquadraSerieA[dp_norm($p["squadra_casa"])]   = $base + ["avversaria" => $p["squadra_ospite"], "casa" => true];
    $perSquadraSerieA[dp_norm($p["squadra_ospite"])] = $base + ["avversaria" => $p["squadra_casa"],   "casa" => false];
}

$squadreSerieA = dp_squadre_serie_a($stagione);
$rosa = [];
$fuoriLista = lg_fuori_lista($stagione);   // "giocatori ceduti": non utilizzabili, fuori dalla preparazione della formazione
foreach (query_all("SELECT id, descrizione, ruolo FROM NEW_GIOCATORI
                    WHERE stagione = $stagione AND squadra = $idSquadra
                    ORDER BY ruolo, descrizione") as $g) {
    $id  = (int) $g["id"];
    if (isset($fuoriLista[$id])) continue;
    $sa  = $squadreSerieA[$id] ?? null;
    $inc = $sa !== null ? ($perSquadraSerieA[dp_norm($sa)] ?? null) : null;
    $m   = $medie[$id] ?? null;
    $rosa[] = [
        "id_giocatore" => $id,
        "nome"         => $g["descrizione"],
        "ruolo"        => (int) $g["ruolo"],
        "serie_a"      => $sa !== null && trim($sa) !== "" ? $sa : null,
        "avversaria"   => $inc["avversaria"] ?? null,
        "casa"         => $inc["casa"] ?? null,
        "data"         => $inc["data"] ?? null,
        "ora"          => $inc["ora"] ?? null,
        "presenze"     => $m ? (int) $m["presenze"] : 0,
        "media_voto"  => $m ? round((float) $m["voto"], 2) : null,
        "media_fantavoto"  => $m ? round((float) $m["fantavoto"], 2) : null,
        "tutta_rosa"   => $mediePerRosa === null ? null
                          : ($mediePerRosa[$id] ?? ["presenze" => 0, "media_voto" => null, "media_fantavoto" => null]),
        "forma"        => dp_riga_forma($medieFormaMia[$id] ?? null),
        "forma_rosa"   => $formaRosaMia === null ? null
                          : ($formaRosaMia[$id] ?? ["presenze" => 0, "media_voto" => null, "media_fantavoto" => null]),
    ];
}

// ── Incontri di Serie A con i giocatori della rosa ───────────

$perNome = [];   // nome Serie A normalizzato => giocatori della rosa
foreach ($rosa as $g) {
    if ($g["serie_a"] === null) continue;
    $perNome[dp_norm($g["serie_a"])][] = [
        "id_giocatore" => $g["id_giocatore"], "nome" => $g["nome"], "ruolo" => $g["ruolo"],
    ];
}
$incontri = array_map(fn($p) => [
    "n_partita"      => (int) $p["n_partita"],
    "data"           => $p["data_partita"],
    "ora"            => $p["ora_partita"],
    "casa"           => $p["squadra_casa"],
    "ospite"         => $p["squadra_ospite"],
    "giocatori_casa"   => $perNome[dp_norm($p["squadra_casa"])] ?? [],
    "giocatori_ospite" => $perNome[dp_norm($p["squadra_ospite"])] ?? [],
], $partiteSerieA);

// ── Rosa dell'avversario e suoi giocatori negli incontri di Serie A ──

$rosaAvv = [];
$giornateFormaAvv = [];
if ($match) {
    $idAvvRosa = (int) $match["avversario"]["id"];

    // Widget "Giocatori piu' in forma": ultime DP_GIORNATE_FORMA giornate giocate dall'avversario
    $giornateFormaAvv = dp_ultime_giornate($partiteAvv ?? [], DP_GIORNATE_FORMA);
    $medieFormaAvv = dp_medie_schierati($tabVoti, $stagione, $idAvvRosa, $giornateFormaAvv);
    $formaRosaAvv = null;
    try {
        $formaRosaAvv = sr_medie_per_giocatore(sr_voti_rosa($stagione, $idAvvRosa, $champ, $giornateFormaAvv));
    } catch (StatisticheRosaNonDisponibili $e) { /* resta null: si usano i soli schierati */ }

    // Medie dei giocatori dell'avversario nella competizione (schierati e tutta la rosa)
    $medieAvv = [];
    foreach (query_all("SELECT v.id_giocatore, COUNT(*) AS presenze, AVG(v.voto) AS voto, AVG(v.totale) AS fantavoto
                        FROM $tabVoti v
                        WHERE v.stagione = $stagione AND v.id_squadra = $idAvvRosa AND v.giocata = 1 AND $condPub
                        GROUP BY v.id_giocatore") as $r) {
        $medieAvv[(int) $r["id_giocatore"]] = $r;
    }
    $mediePerRosaAvv = null;
    try {
        $mediePerRosaAvv = sr_medie_per_giocatore(
            sr_voti_rosa($stagione, $idAvvRosa, $champ, array_column($partiteAvv ?? [], "giornata"))
        );
    } catch (StatisticheRosaNonDisponibili $e) { /* resta null: si usano i soli schierati */ }

    foreach (query_all("SELECT id, descrizione, ruolo FROM NEW_GIOCATORI
                        WHERE stagione = $stagione AND squadra = $idAvvRosa
                        ORDER BY ruolo, descrizione") as $g) {
        $id = (int) $g["id"];
        if (isset($fuoriLista[$id])) continue;
        $sa  = $squadreSerieA[$id] ?? null;
        $inc = $sa !== null ? ($perSquadraSerieA[dp_norm($sa)] ?? null) : null;
        $ma = $medieAvv[$id] ?? null;
        $rosaAvv[] = [
            "id_giocatore" => $id,
            "nome"         => $g["descrizione"],
            "ruolo"        => (int) $g["ruolo"],
            "serie_a"      => $sa !== null && trim($sa) !== "" ? $sa : null,
            "avversaria"   => $inc["avversaria"] ?? null,
            "casa"         => $inc["casa"] ?? null,
            "data"         => $inc["data"] ?? null,
            "ora"          => $inc["ora"] ?? null,
            "presenze"     => $ma ? (int) $ma["presenze"] : 0,
            "media_voto"   => $ma ? round((float) $ma["voto"], 2) : null,
            "media_fantavoto" => $ma ? round((float) $ma["fantavoto"], 2) : null,
            "tutta_rosa"   => $mediePerRosaAvv === null ? null
                              : ($mediePerRosaAvv[$id] ?? ["presenze" => 0, "media_voto" => null, "media_fantavoto" => null]),
            "forma"        => dp_riga_forma($medieFormaAvv[$id] ?? null),
            "forma_rosa"   => $formaRosaAvv === null ? null
                              : ($formaRosaAvv[$id] ?? ["presenze" => 0, "media_voto" => null, "media_fantavoto" => null]),
        ];
    }
}
$perNomeAvv = [];
foreach ($rosaAvv as $g) {
    if ($g["serie_a"] === null) continue;
    $perNomeAvv[dp_norm($g["serie_a"])][] = [
        "id_giocatore" => $g["id_giocatore"], "nome" => $g["nome"], "ruolo" => $g["ruolo"],
    ];
}
$incontriAvv = array_map(fn($p) => [
    "n_partita"      => (int) $p["n_partita"],
    "data"           => $p["data_partita"],
    "ora"            => $p["ora_partita"],
    "casa"           => $p["squadra_casa"],
    "ospite"         => $p["squadra_ospite"],
    "giocatori_casa"   => $perNomeAvv[dp_norm($p["squadra_casa"])] ?? [],
    "giocatori_ospite" => $perNomeAvv[dp_norm($p["squadra_ospite"])] ?? [],
], $partiteSerieA);

api_success([
    "stagione"          => $stagione,
    "competizione"      => $comp,
    "conclusa"          => false,
    "match"             => $match,
    "forma_avversario"  => $forma,
    "moduli_avversario" => $moduli,
    "storico"           => $storico,
    "formazioni"        => $formazioni,
    "giornata_serie_a"  => $giornataSerieA,
    "rosa"              => $rosa,
    "rosa_non_disponibile" => $rosaNonDisponibile,
    "incontri_serie_a"  => $incontri,
    "rosa_avversario"   => $rosaAvv,
    "incontri_avversario" => $incontriAvv,
    "ultima_formazione_avversario" => $ultimaFormAvv,
    "giornate_forma"  => ["mia" => $giornateFormaMia, "avversario" => $giornateFormaAvv],
]);
