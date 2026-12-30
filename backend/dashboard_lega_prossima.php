<?php
// ============================================================
// api/dashboard_lega_prossima.php
// GET ?stagione=2026&competizione=CAMP|CHAMP[&id_richiedente=3]
//
// Scheda "Prossima giornata" della Dashboard lega, per UNA competizione
// (campionato = default, Champions). Tutte le squadre che giocano il prossimo
// turno, con le stesse formule dell'area "Prepara la prossima partita" della
// Dashboard squadra (vedi lib/ProssimaGiornataLega.php).
//
//   conclusa            true se non c'è un prossimo turno (stagione conclusa / storica)
//   giornata            giornata di fantacampionato del turno
//   giornata_serie_a    giornata di Serie A corrispondente
//   scadenza            inizio della prima partita di Serie A (limite formazioni)
//   squadre             [{id, nome, logo}] tutte le squadre della stagione
//   partite             [{casa:{id,nome,logo}, ospite:{...}, turno}] partite del turno
//   riposa              [{id, nome, logo}] squadre che riposano (solo Champions / numero dispari)
//   ordine              id delle squadre del turno, nell'ordine delle partite
//   ultimi_risultati    id_squadra -> ultime 10 partite (più recente per prima); la UI ne
//                       mostra 5 o 10
//   storico             per ogni partita del turno: {id_casa, id_ospite, campionato,
//                       champions}, ciascuno nel formato di dashboard_prepara.php (storico)
//   giocatori_forma     giocatori delle squadre del turno con forma / forma_rosa (medie delle
//                       ultime 5 giornate giocate dalla propria squadra, come rosa[].forma di
//                       dashboard_prepara.php); la UI sceglie vista e primi 5 / 10
//   giornate_forma      id_squadra -> giornate considerate
//   rosa_non_disponibile  messaggio se la vista "tutta la rosa" non è calcolabile
//   reparti             {schierati, rosa, rosa_non_disponibile}: id_squadra -> ruolo (1..4) ->
//                       {media_voto, media_fanta, serie:[{g, voto, fanta}]} (ultime 10 giornate)
//   serie_a             {giornata_serie_a, incontri, squadre}: incontri di Serie A con i giocatori
//                       delle formazioni INSERITE (e visibili al richiedente) e, per squadra,
//                       lo stato della formazione (inserita | nascosta | mancante) con i suoi
//                       giocatori (squadra di Serie A, casa/trasferta)
//
// Regole: i risultati sono pubblici solo a giornata chiusa; le giornate non chiuse non entrano
// mai in risultati, forma e reparti. In Champions i gol sono quelli dei 90'.
// Il richiedente (id_richiedente, assente = sconosciuto) vede la propria formazione anche se
// l'ha nascosta agli altri.
// ============================================================
require_once __DIR__ . "/connect.php";
require_once __DIR__ . "/lib/StatoGiornata.php";
require_once __DIR__ . "/lib/ChampionsCalendario.php";
require_once __DIR__ . "/lib/FormazioniChampions.php";
require_once __DIR__ . "/lib/DashboardSquadra.php";
require_once __DIR__ . "/lib/FormazioniBlocco.php";
require_once __DIR__ . "/lib/ListaGiocatori.php";
require_once __DIR__ . "/lib/ProssimaGiornataLega.php";
require_once __DIR__ . "/lib/FormazioniAutomatiche.php";

$stagione = param_int("stagione");
$comp     = strtoupper(trim((string) (param_str("competizione", false) ?: "CAMP")));
if (!in_array($comp, ["CAMP", "CHAMP"], true)) api_error("Competizione non valida (CAMP o CHAMP)", 400);
$champ = $comp === "CHAMP";
$idRichiedente = param_int("id_richiedente", false);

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
$conclusa  = $storica || $ultimaCalendario === 0 || $ultimaChiusa >= $ultimaCalendario;
$giornataF = $conclusa ? $ultimaCalendario : $ultimaChiusa + 1;
// Squadre senza formazione a giornata iniziata: vale quella della giornata precedente
fa_inserisci_mancanti($stagione);

$squadre = query_all("SELECT id, nome, logo FROM NEW_SQUADRE WHERE stagione = $stagione ORDER BY nome");
if (!$squadre) api_error("Nessuna squadra per la stagione", 404);
$perId = [];
foreach ($squadre as $s) {
    $perId[(int) $s["id"]] = ["id" => (int) $s["id"], "nome" => $s["nome"], "logo" => $s["logo"]];
}

$base = [
    "stagione" => $stagione, "competizione" => $comp, "conclusa" => $conclusa,
    "giornata" => null, "giornata_serie_a" => null, "scadenza" => null,
    "squadre" => array_values($perId), "partite" => [], "riposa" => [], "ordine" => [],
    "ultimi_risultati" => (object) [], "storico" => [],
    "giocatori_forma" => [], "giornate_forma" => (object) [], "rosa_non_disponibile" => null,
    "reparti" => ["schierati" => (object) [], "rosa" => null, "rosa_non_disponibile" => null],
    "serie_a" => ["giornata_serie_a" => null, "incontri" => [], "squadre" => []],
];
if ($conclusa) api_success($base);

// ── Prossimo turno ───────────────────────────────────────────

$turno = pgl_prossimo_turno($stagione, $champ, $giornataF);
if (!$turno["partite"]) {
    $base["giornata"] = $turno["giornata"];
    api_success($base);
}
$giornataMatch = $turno["giornata"];
[$giornataSerieA, $scadenza] = ds_inizio_giornata($stagione, $giornataMatch);

$ordine = [];
foreach ($turno["partite"] as $p) {
    $ordine[] = $p["casa"];
    $ordine[] = $p["ospite"];
}
$ordine = array_values(array_unique(array_filter($ordine, fn($id) => isset($perId[$id]))));
$squadrePart = array_map(fn($id) => $perId[$id], $ordine);

$partiteUi = [];
foreach ($turno["partite"] as $p) {
    if (!isset($perId[$p["casa"]], $perId[$p["ospite"]])) continue;
    $partiteUi[] = ["casa" => $perId[$p["casa"]], "ospite" => $perId[$p["ospite"]], "turno" => $p["turno"]];
}

// ── Sintesi: ultimi risultati e storico incontri ─────────────

$partitePerSq = [];
foreach ($ordine as $id) {
    $partitePerSq[$id] = $champ ? ds_partite_champ($stagione, $id, $pub) : ds_partite_camp($stagione, $id, $pub);
}
$ultimi = [];
foreach ($ordine as $id) {
    $ultimi[$id] = array_slice(array_reverse($partitePerSq[$id]), 0, PGL_ULTIME_PARTITE);
}

$storico = [];
foreach ($partiteUi as $p) {
    $storico[] = ["id_casa" => $p["casa"]["id"], "id_ospite" => $p["ospite"]["id"], "turno" => $p["turno"]]
        + pgl_storico($stagione, $p["casa"]["id"], $p["ospite"]["id"], $pub);
}

// ── Serie A: calendario della giornata e squadre dei giocatori ──

$partiteSerieA = query_all("SELECT n_partita, data_partita, ora_partita, squadra_casa, squadra_ospite
                            FROM NEW_CALENDARIO_SERIE_A
                            WHERE stagione = $stagione AND giornata = $giornataSerieA");
$incontriSq = [];   // nome Serie A normalizzato => dati della sua partita
foreach ($partiteSerieA as $p) {
    $b = ["data" => $p["data_partita"], "ora" => $p["ora_partita"]];
    $incontriSq[pgl_norm($p["squadra_casa"])]   = $b + ["avversaria" => $p["squadra_ospite"], "casa" => true];
    $incontriSq[pgl_norm($p["squadra_ospite"])] = $b + ["avversaria" => $p["squadra_casa"],   "casa" => false];
}
$serieASq   = pgl_squadre_serie_a($stagione);
$fuoriLista = lg_fuori_lista($stagione);

// ── Forma: giocatori e reparti ───────────────────────────────

$forma   = pgl_giocatori_forma($stagione, $champ, $ordine, $partitePerSq, $serieASq, $incontriSq, $fuoriLista);
$reparti = pgl_reparti($stagione, $champ, $pub, $squadrePart, $partitePerSq);

// ── Serie A: formazioni inserite ─────────────────────────────

$serieA = pgl_serie_a($stagione, $champ, $giornataMatch, $giornataSerieA, $scadenza, $ordine, $idRichiedente, $serieASq);

api_success([
    "stagione"             => $stagione,
    "competizione"         => $comp,
    "conclusa"             => false,
    "giornata"             => $giornataMatch,
    "giornata_serie_a"     => $giornataSerieA,
    "scadenza"             => $scadenza,
    "squadre"              => array_values($perId),
    "partite"              => $partiteUi,
    "riposa"               => array_values(array_filter(array_map(fn($id) => $perId[$id] ?? null, $turno["riposa"]))),
    "ordine"               => $ordine,
    "ultimi_risultati"     => (object) $ultimi,
    "storico"              => $storico,
    "giocatori_forma"      => $forma["giocatori"],
    "giornate_forma"       => $forma["giornate"],
    "rosa_non_disponibile" => $forma["rosa_non_disponibile"],
    "reparti"              => $reparti,
    "serie_a"              => $serieA,
]);
