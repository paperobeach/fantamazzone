<?php
// ============================================================
// api/dashboard_lega_reparti.php
// GET ?stagione=2026&ruolo=1..4&competizione=CAMP|CHAMP&vista=SCHIERATI|ROSA
//
// Scheda "Statistiche" della Dashboard lega, sezione "Reparti": dettaglio di UN
// reparto (1 = portieri, 2 = difensori, 3 = centrocampisti, 4 = attaccanti) e UNA
// competizione (campionato = default, Champions) sull'INTERA lega.
//
// Sono gli stessi grafici del dettaglio della Dashboard squadra (dashboard_ruoli.php),
// con le stesse definizioni, contestualizzati su tutte le squadre. Il calcolo sta in
// lib/StatisticheLegaReparti.php (slr_dettaglio_reparto):
//
//   partite        "partite di reparto" della lega: coppie (squadra, giornata) con dati
//   riepilogo      media voto / fantavoto (media delle medie di partita di tutta la lega),
//                  gol totali e a partita, giocatori medi a partita, clean sheet (portieri)
//   giornate       per giornata: totale dei gol della lega, medie per squadra, medie di voto
//   squadre        per squadra: partite, gol, medie, gol per giornata (matrice squadra x giornata)
//   schierati      partite per numero di giocatori (vista ROSA: con voto)
//   fasce_*        distribuzione delle medie di partita per fasce da 0,5
//   distribuzione_gol  partite per numero di gol del reparto
//   modificatore   solo D/C/A e solo vista SCHIERATI (dipende dallo schieramento)
//
// VISTA e definizioni di gol, voto, fantavoto, riserva d'ufficio: vedi dashboard_ruoli.php.
// Con `vista` = ROSA, se mancano i voti Serie A o le regole di calcolo della stagione la
// risposta contiene `non_disponibile` (messaggio).
// Le giornate non ancora chiuse non vengono mai considerate (stagioni storiche: tutte).
// ============================================================
require_once __DIR__ . "/connect.php";
require_once __DIR__ . "/lib/StatoGiornata.php";
require_once __DIR__ . "/lib/ChampionsCalendario.php";
require_once __DIR__ . "/lib/DashboardSquadra.php";
require_once __DIR__ . "/lib/StatisticheLegaReparti.php";

$stagione = param_int("stagione");
$ruolo    = param_int("ruolo");
$comp     = strtoupper(trim((string) (param_str("competizione", false) ?: "CAMP")));
if (!in_array($comp, ["CAMP", "CHAMP"], true)) api_error("Competizione non valida (CAMP o CHAMP)", 400);
if ($ruolo < 1 || $ruolo > 4) api_error("Ruolo non valido (1 = P, 2 = D, 3 = C, 4 = A)", 400);
$champ = $comp === "CHAMP";
$vista = strtoupper(trim((string) (param_str("vista", false) ?: "SCHIERATI")));
if (!in_array($vista, ["SCHIERATI", "ROSA"], true)) api_error("Vista non valida (SCHIERATI o ROSA)", 400);

// ── Giornate pubbliche ───────────────────────────────────────

$storica = $stagione !== sg_ultima_stagione();
$chiuse  = [];
foreach (query_all("SELECT giornata FROM NEW_CALENDARIO_CK
                    WHERE stagione = $stagione AND ck_giocata = 'S'") as $c) {
    $chiuse[(int) $c["giornata"]] = true;
}
$pub = fn(int $g): bool => $storica || isset($chiuse[$g]);

$squadre = query_all("SELECT id, nome, logo FROM NEW_SQUADRE WHERE stagione = $stagione ORDER BY nome");
if (!$squadre) api_error("Nessuna squadra per la stagione", 404);

$partitePerSq = [];
foreach ($squadre as $s) {
    $id = (int) $s["id"];
    $partitePerSq[$id] = $champ ? ds_partite_champ($stagione, $id, $pub) : ds_partite_camp($stagione, $id, $pub);
}

$base = ["stagione" => $stagione, "competizione" => $comp];

try {
    $r = slr_dettaglio_reparto($stagione, $champ, $ruolo, $vista, $squadre, $partitePerSq, $pub);
} catch (StatisticheRosaNonDisponibili $e) {
    api_success($base + [
        "ruolo" => $ruolo, "vista" => $vista, "partite" => 0, "non_disponibile" => $e->getMessage(),
    ]);
}

api_success($base + $r);
