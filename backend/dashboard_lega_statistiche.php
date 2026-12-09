<?php
// ============================================================
// api/dashboard_lega_statistiche.php
// GET ?stagione=2026&competizione=CAMP|CHAMP
//
// Scheda "Statistiche" della Dashboard lega, per UNA competizione
// (campionato = default, Champions). Tutte le squadre della lega, con le
// stesse formule della Dashboard squadra (vedi lib/StatisticheLega.php).
//
//   competizione  "CAMP" | "CHAMP"
//   squadre       [{id, nome, logo}] tutte le squadre della stagione
//   giornate      giornate pubbliche (chiuse) giocate da almeno una squadra
//   metriche      catalogo delle metriche di squadra usate: key, label, gruppo,
//                 agg, dir (up|down|neutral), unita (""|"%"), dec, descr
//                 (fantapunti e casa/trasferta)
//   valori        chiave metrica -> { id_squadra: valore di stagione | null }
//   benchmark     chiave metrica -> { n, media, mediana, min, max } sulle squadre
//   voti          widget "Voti", per i due filtri giocatori: {schierati, rosa,
//                 rosa_non_disponibile}; ogni vista ha soglia, metriche (media voti,
//                 media voti avversari, % sufficienti, % insufficienti, una per fascia),
//                 valori, benchmark, n_voti e fasce. La UI sceglie la vista in base
//                 alla rotellina (rosa e' null se non calcolabile).
//   partite       id_squadra -> [{g, avv, segno, golf, gols, punti, ft, fta, casa, turno}]
//                 partite giocate (e pubbliche): da qui la UI ricava forma e matrice
//
// Regole: i risultati sono pubblici solo a giornata chiusa (o stagioni
// storiche). In Champions i gol sono quelli dei 90'.
// ============================================================
require_once __DIR__ . "/connect.php";
require_once __DIR__ . "/lib/StatoGiornata.php";
require_once __DIR__ . "/lib/ChampionsCalendario.php";
require_once __DIR__ . "/lib/DashboardSquadra.php";
require_once __DIR__ . "/lib/StatisticheLega.php";

$stagione = param_int("stagione");
$comp     = strtoupper(trim((string) (param_str("competizione", false) ?: "CAMP")));
if (!in_array($comp, ["CAMP", "CHAMP"], true)) api_error("Competizione non valida (CAMP o CHAMP)", 400);
$champ = $comp === "CHAMP";

$storica = $stagione !== sg_ultima_stagione();
$chiuse  = [];
foreach (query_all("SELECT giornata FROM NEW_CALENDARIO_CK
                    WHERE stagione = $stagione AND ck_giocata = 'S'") as $c) {
    $chiuse[(int) $c["giornata"]] = true;
}
$pub = fn(int $g): bool => $storica || isset($chiuse[$g]);

$squadre = query_all("SELECT id, nome, logo FROM NEW_SQUADRE WHERE stagione = $stagione ORDER BY nome");
if (!$squadre) api_error("Nessuna squadra per la stagione", 404);

$r = sl_calcola($stagione, $champ, $pub, $squadre);

api_success([
    "stagione"     => $stagione,
    "competizione" => $comp,
    "squadre"      => array_map(fn($s) => ["id" => (int) $s["id"], "nome" => $s["nome"], "logo" => $s["logo"]], $squadre),
] + $r);
