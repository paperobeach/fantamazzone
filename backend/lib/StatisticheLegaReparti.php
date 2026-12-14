<?php
// ============================================================
// backend/lib/StatisticheLegaReparti.php
//
// Sezione "Reparti" della scheda Statistiche della Dashboard lega, per UNA
// competizione e per i due filtri giocatori (SCHIERATI / ROSA).
//
// Le formule sono quelle della Dashboard squadra (dashboard_ruoli.php e
// lib/MetricheSquadra.php), applicate a TUTTE le squadre della lega:
//
//   unità di calcolo   (squadra, giornata): una "partita di reparto"
//   media di giornata  media del reparto in quella partita
//   VOTO / FANTAVOTO   media (di squadra) delle medie di giornata: ogni partita
//                      pesa uguale, a prescindere da quanti giocatori del
//                      reparto hanno giocato
//   gol                gol segnati dai giocatori del reparto (NEW_VOTI.reti);
//                      per i portieri i gol SUBITI dal portiere (NEW_VOTI.retis)
//   clean sheet        (portieri) partite di reparto con 0 gol subiti dal portiere
//   giocatori con voto media a partita dei giocatori del reparto con voto
//                      (vista SCHIERATI: chi ha concorso al punteggio)
//   riserve d'ufficio  ID negativo, il reparto è nell'ID: contano come in
//                      dashboard_ruoli.php
//
// Due livelli:
//   slr_reparti_lega()      riepilogo per il widget (miglior/peggior squadra per metrica),
//                           incluso nella risposta di dashboard_lega_statistiche.php
//   slr_dettaglio_reparto() dettaglio di UN reparto su tutta la lega (stessi grafici del
//                           dettaglio della Dashboard squadra), usato da
//                           dashboard_lega_reparti.php
//
// Va incluso DOPO connect.php, lib/StatoGiornata.php, lib/ChampionsCalendario.php
// e lib/DashboardSquadra.php.
// ============================================================

require_once __DIR__ . "/MetricheSquadra.php";
require_once __DIR__ . "/StatisticheRosa.php";

// ── Helper ───────────────────────────────────────────────────

/** Media arrotondata a 2 decimali (come dr_media di dashboard_ruoli.php). */
function slr_media(array $v): ?float
{
    return $v ? round(array_sum($v) / count($v), 2) : null;
}

/**
 * Distribuzione dei valori per fasce di ampiezza $passo ([da, a), a partire dal multiplo
 * di $passo che contiene il minimo), con le fasce vuote intermedie (come dr_fasce).
 */
function slr_fasce(array $valori, float $passo = 0.5): array
{
    if (!$valori) return [];
    $da  = floor(min($valori) / $passo) * $passo;
    $max = max($valori);
    $out = [];
    for ($a = $da; $a <= $max + 1e-9; $a += $passo) {
        $n = 0;
        foreach ($valori as $v) if ($v >= $a - 1e-9 && $v < $a + $passo - 1e-9) $n++;
        $out[] = ["da" => round($a, 2), "a" => round($a + $passo, 2), "n" => $n];
    }
    return $out;
}

/** Distribuzione di valori discreti: valore => numero di partite (ordinata per valore). */
function slr_distribuzione(array $valori): array
{
    $per = [];
    foreach ($valori as $v) {
        $k = (string) round((float) $v, 2);
        $per[$k] = ($per[$k] ?? 0) + 1;
    }
    uksort($per, fn($a, $b) => (float) $a <=> (float) $b);
    $out = [];
    foreach ($per as $k => $n) $out[] = ["valore" => (float) $k, "n" => $n];
    return $out;
}

/** Giornate pubbliche giocate da ciascuna squadra: id_squadra => [giornate]. */
function slr_giornate_per_squadra(array $ids, array $partitePerSq): array
{
    $out = [];
    foreach ($ids as $id) {
        $out[$id] = array_values(array_unique(array_map(fn($p) => (int) $p["giornata"], $partitePerSq[$id] ?? [])));
    }
    return $out;
}

/**
 * Voti della vista ROSA di una squadra (lib/StatisticheRosa.php), calcolati una sola volta per
 * richiesta: li usano sia il widget "Voti" sia i widget "Reparti" della stessa risposta.
 * @throws StatisticheRosaNonDisponibili
 */
function slr_voti_rosa(int $stagione, int $idSquadra, bool $champ, array $giornate): array
{
    static $cache = [];
    $k = $stagione . "|" . ($champ ? 1 : 0) . "|" . $idSquadra . "|" . implode(",", $giornate);
    if (!isset($cache[$k])) {
        try {
            $cache[$k] = sr_voti_rosa($stagione, $idSquadra, $champ, $giornate);
        } catch (StatisticheRosaNonDisponibili $e) {
            $cache[$k] = $e;
        }
    }
    if ($cache[$k] instanceof StatisticheRosaNonDisponibili) throw $cache[$k];
    return $cache[$k];
}

// ── Righe voto di tutta la lega ──────────────────────────────

/**
 * Righe voto di tutte le squadre nella vista richiesta, nel formato letto da dashboard_ruoli.php
 * più id_squadra: giornata, id_giocatore, voto, totale, reti, retis, ruolo_g (null = non in anagrafica).
 *   SCHIERATI  giocatori che hanno concorso al punteggio (giocata = 1), riserve d'ufficio comprese
 *   ROSA       tutti i giocatori in rosa con un voto reale (lib/StatisticheRosa.php)
 * Solo giornate pubbliche.
 *
 * @param int[]   $ids            id delle squadre della lega
 * @param array   $giornatePerSq  id_squadra => giornate giocate (serve alla vista ROSA)
 * @throws StatisticheRosaNonDisponibili (solo vista ROSA)
 */
function slr_righe(int $stagione, bool $champ, string $vista, array $ids, array $giornatePerSq, callable $pub): array
{
    $out = [];
    if ($vista === "ROSA") {
        foreach ($ids as $id) {
            foreach (slr_voti_rosa($stagione, $id, $champ, $giornatePerSq[$id] ?? []) as $v) {
                if (!$pub((int) $v["giornata"])) continue;
                $v["id_squadra"] = $id;
                $out[] = $v;
            }
        }
        return $out;
    }

    $set = array_flip($ids);
    $tab = $champ ? "NEW_VOTI_CHAMP" : "NEW_VOTI";
    $rows = query_all("SELECT v.id_squadra, v.giornata, v.id_giocatore, v.voto, v.totale, v.reti, v.retis,
                              g.ruolo AS ruolo_g
                       FROM $tab v
                       LEFT JOIN " . rs_sql_anagrafica($stagione) . " g ON g.id = v.id_giocatore AND g.stagione = v.stagione
                       WHERE v.stagione = $stagione AND v.giocata = 1");
    foreach ($rows as $r) {
        if (!isset($set[(int) $r["id_squadra"]]) || !$pub((int) $r["giornata"])) continue;
        $out[] = $r;
    }
    return $out;
}

/**
 * Raggruppa le righe per squadra, reparto e giornata:
 *   id_squadra => ruolo => giornata => [n, voti[], totali[], gol]
 * Il reparto di una riserva d'ufficio si ricava dall'ID (come in dashboard_ruoli.php).
 */
function slr_raggruppa(array $righe): array
{
    $acc = [];
    foreach ($righe as $r) {
        $idG = (int) $r["id_giocatore"];
        if ($r["ruolo_g"] !== null)  $ruolo = (int) $r["ruolo_g"];
        elseif ($idG < 0)            $ruolo = intdiv(-$idG, 1000000);   // riserva d'ufficio
        else                         continue;                          // giocatore non in anagrafica
        if ($ruolo < 1 || $ruolo > 4) continue;

        $sq = (int) $r["id_squadra"];
        $g  = (int) $r["giornata"];
        if (!isset($acc[$sq][$ruolo][$g])) $acc[$sq][$ruolo][$g] = ["n" => 0, "voti" => [], "totali" => [], "gol" => 0];
        $x = &$acc[$sq][$ruolo][$g];
        $x["n"]++;
        $x["voti"][]   = (float) $r["voto"];
        $x["totali"][] = (float) $r["totale"];
        // portieri: gol SUBITI dal portiere (retis); gli altri reparti: gol segnati (reti)
        $x["gol"] += (int) ($ruolo === 1 ? $r["retis"] : $r["reti"]);
        unset($x);
    }
    return $acc;
}

// ── Riepilogo per widget ─────────────────────────────────────

/** Catalogo delle metriche di reparto mostrate dalla scheda (stessa struttura di ms_def). */
function slr_catalogo(): array
{
    $G = "Reparti";
    $c = [];
    foreach (MS_REPARTI as $r => $nome) {
        $c[] = ms_def("rep_{$r}_voto", "Media voto $nome", $G, "mean", "up", "", 2,
                      "Voto base senza bonus/malus: media delle medie di partita del reparto", true);
        $c[] = ms_def("rep_{$r}_fantavoto", "Media fantavoto $nome", $G, "mean", "up", "", 2,
                      "Voto con bonus/malus: media delle medie di partita del reparto", true);
        if ($r === 1) {
            $c[] = ms_def("rep_1_gol", "Gol subiti dai portieri", $G, "sum", "down", "", 0,
                          "Gol subiti dal portiere (malus \"gol subito\"), non il punteggio fanta della partita", true);
            $c[] = ms_def("rep_1_clean", "Clean sheet dei portieri", $G, "sum", "up", "", 0,
                          "Partite senza gol subiti dal portiere", true);
        } else {
            $c[] = ms_def("rep_{$r}_gol", "Gol fatti dai $nome", $G, "sum", "up", "", 0,
                          "Gol segnati dai giocatori del reparto", true);
            $c[] = ms_def("rep_{$r}_con_voto", "Giocatori con voto a partita ($nome)", $G, "mean", "neutral", "", 2,
                          "Media a partita dei giocatori del reparto con voto", true);
            $c[] = ms_def("rep_{$r}_con_voto_tot", "Giocatori con voto, totale ($nome)", $G, "sum", "neutral", "", 0,
                          "Somma delle presenze con voto del reparto in tutte le partite", true);
        }
    }
    return $c;
}

/** Sintesi di un reparto di una squadra da giornata => [n, voti, totali, gol]; null se senza dati. */
function slr_sintesi(array $perG): ?array
{
    if (!$perG) return null;
    $mv = []; $mf = []; $gol = 0; $puliti = 0; $n = 0;
    foreach ($perG as $x) {
        $mv[] = array_sum($x["voti"])   / count($x["voti"]);
        $mf[] = array_sum($x["totali"]) / count($x["totali"]);
        $gol += $x["gol"];
        $n   += $x["n"];
        if ($x["gol"] === 0) $puliti++;
    }
    $p = count($perG);
    return [
        "voto" => array_sum($mv) / $p, "fanta" => array_sum($mf) / $p,
        "gol" => $gol, "puliti" => $puliti, "n_tot" => $n, "n_medio" => $n / $p,
    ];
}

/**
 * Valori e benchmark di lega delle metriche di reparto.
 * $grp: risultato di slr_raggruppa(); ritorna {metriche, valori, benchmark} come le altre sezioni.
 */
function slr_riepilogo(array $grp, array $ids): array
{
    $catalogo = slr_catalogo();
    $sintesi = [];
    foreach ($ids as $id) {
        foreach (MS_REPARTI as $r => $_) $sintesi[$id][$r] = slr_sintesi($grp[$id][$r] ?? []);
    }

    $valori = []; $benchmark = [];
    foreach ($catalogo as $def) {
        $k = $def["key"];
        preg_match('/^rep_(\d)_(.+)$/', $k, $m);
        $r = (int) $m[1]; $campo = $m[2];
        $vm = [];
        foreach ($ids as $id) {
            $s = $sintesi[$id][$r];
            $v = null;
            if ($s !== null) {
                switch ($campo) {
                    case "voto":         $v = round($s["voto"], 2); break;
                    case "fantavoto":    $v = round($s["fanta"], 2); break;
                    case "gol":          $v = (float) $s["gol"]; break;
                    case "clean":        $v = (float) $s["puliti"]; break;
                    case "con_voto":     $v = round($s["n_medio"], 2); break;
                    case "con_voto_tot": $v = (float) $s["n_tot"]; break;
                }
            }
            $vm[$id] = $v;
        }
        $valori[$k]    = (object) $vm;
        $benchmark[$k] = ms_benchmark($vm);
    }
    return ["metriche" => $catalogo, "valori" => (object) $valori, "benchmark" => (object) $benchmark];
}

/**
 * Widget "Reparti" di tutta la lega, per i due filtri giocatori.
 * Ritorna {schierati, rosa, rosa_non_disponibile}: rosa = null (con il messaggio) se non calcolabile.
 *
 * @param array $squadre      [["id",...]]
 * @param array $partitePerSq id_squadra => partite (ds_partite_camp / ds_partite_champ)
 */
function slr_reparti_lega(int $stagione, bool $champ, array $squadre, array $partitePerSq, callable $pub): array
{
    $ids = array_map(fn($s) => (int) $s["id"], $squadre);
    $gPerSq = slr_giornate_per_squadra($ids, $partitePerSq);
    $out = ["schierati" => null, "rosa" => null, "rosa_non_disponibile" => null];

    $out["schierati"] = slr_riepilogo(slr_raggruppa(slr_righe($stagione, $champ, "SCHIERATI", $ids, $gPerSq, $pub)), $ids);
    try {
        $out["rosa"] = slr_riepilogo(slr_raggruppa(slr_righe($stagione, $champ, "ROSA", $ids, $gPerSq, $pub)), $ids);
    } catch (StatisticheRosaNonDisponibili $e) {
        $out["rosa_non_disponibile"] = $e->getMessage();
    }
    return $out;
}

// ── Dettaglio di un reparto ──────────────────────────────────

/**
 * Dettaglio di UN reparto su tutta la lega: gli stessi grafici del dettaglio della Dashboard
 * squadra (dashboard_ruoli.php), contestualizzati sull'intera lega.
 *
 * Unità = partita di reparto (squadra, giornata). Per ogni giornata si sommano/mediano le
 * partite di tutte le squadre; le distribuzioni contano le partite di reparto di tutta la lega.
 * Il modificatore (D/C/A; non nella vista ROSA) è visto dalla squadra: positivo = favorevole.
 *
 * @param array $squadre [["id","nome","logo"], ...]
 * @return array risposta di dashboard_lega_reparti.php (senza i campi stagione/competizione)
 */
function slr_dettaglio_reparto(int $stagione, bool $champ, int $ruolo, string $vista, array $squadre,
                               array $partitePerSq, callable $pub): array
{
    $rosa = $vista === "ROSA";
    $ids  = array_map(fn($s) => (int) $s["id"], $squadre);
    $gPerSq = slr_giornate_per_squadra($ids, $partitePerSq);
    $righe = slr_righe($stagione, $champ, $vista, $ids, $gPerSq, $pub);   // può lanciare StatisticheRosaNonDisponibili
    $grp = slr_raggruppa($righe);

    // Modificatore del reparto (dal punto di vista della squadra), per (squadra, giornata)
    $colMod = $rosa ? null : ([2 => "modificatore", 3 => "mod_cc", 4 => "mod_att"][$ruolo] ?? null);
    $modPer = [];
    if ($colMod !== null) {
        $tabRis   = $champ ? "NEW_RISULTATI_CHAMP" : "NEW_RISULTATI";
        $colSqRis = $champ ? "squadra" : "id_squadra";
        foreach (query_all("SELECT giornata, $colSqRis AS sq, $colMod AS mod_val FROM $tabRis
                            WHERE stagione = $stagione") as $r) {
            $modPer[(int) $r["sq"]][(int) $r["giornata"]] = (float) $r["mod_val"];
        }
    }

    $portiere = $ruolo === 1;
    $perGiornata = [];   // giornata => [unità]
    $perSquadra  = [];   // id => dati di squadra
    $mediePartitaVoto = []; $mediePartitaFanta = []; $golPartita = []; $modValori = [];
    $perN = [];          // numero di giocatori => medie
    $golTot = 0; $nSchierati = 0;

    foreach ($squadre as $s) {
        $id = (int) $s["id"];
        $perG = $grp[$id][$ruolo] ?? [];
        if (!$perG) continue;
        ksort($perG);
        $perSquadra[$id] = [
            "id" => $id, "nome" => $s["nome"], "logo" => $s["logo"],
            "partite" => 0, "gol" => 0, "voti" => [], "totali" => [], "per_giornata" => [],
        ];
        $sq = &$perSquadra[$id];
        foreach ($perG as $g => $x) {
            $mn = slr_media($x["voti"]);
            $ml = slr_media($x["totali"]);
            $mod = $colMod !== null && isset($modPer[$id]) && array_key_exists($g, $modPer[$id]) ? $modPer[$id][$g] : null;

            $perGiornata[$g][] = ["voto" => $mn, "fanta" => $ml, "gol" => $x["gol"], "n" => $x["n"], "mod" => $mod];
            $mediePartitaVoto[]  = $mn;
            $mediePartitaFanta[] = $ml;
            $golPartita[] = $x["gol"];
            $golTot += $x["gol"];
            $nSchierati += $x["n"];
            if ($mod !== null) $modValori[] = $mod;
            $perN[$x["n"]]["voto"][]      = $mn;
            $perN[$x["n"]]["fantavoto"][] = $ml;

            $sq["partite"]++;
            $sq["gol"] += $x["gol"];
            $sq["voti"][]   = $mn;
            $sq["totali"][] = $ml;
            $sq["per_giornata"][$g] = $x["gol"];
        }
        unset($sq);
    }
    ksort($perGiornata);

    $partiteN = count($mediePartitaVoto);

    // Giornate: totale della lega e media per squadra
    $giornate = [];
    foreach ($perGiornata as $g => $lista) {
        $nSq = count($lista);
        $mods = array_values(array_filter(array_column($lista, "mod"), fn($v) => $v !== null));
        $golG = array_sum(array_column($lista, "gol"));
        $giornate[] = [
            "giornata"        => $g,
            "squadre"         => $nSq,
            "schierati"       => round(array_sum(array_column($lista, "n")) / $nSq, 2),
            "media_voto"      => slr_media(array_column($lista, "voto")),
            "media_fantavoto" => slr_media(array_column($lista, "fanta")),
            "gol"             => $golG,
            "media_gol"       => round($golG / $nSq, 2),
            "modificatore"    => $mods ? round(array_sum($mods) / count($mods), 2) : null,
        ];
    }

    // Squadre
    $elencoSquadre = [];
    foreach ($perSquadra as $sq) {
        $elencoSquadre[] = [
            "id" => $sq["id"], "nome" => $sq["nome"], "logo" => $sq["logo"],
            "partite" => $sq["partite"], "gol" => $sq["gol"],
            "media_voto" => slr_media($sq["voti"]), "media_fantavoto" => slr_media($sq["totali"]),
            "per_giornata" => (object) $sq["per_giornata"],
        ];
    }
    usort($elencoSquadre, fn($a, $b) => [$b["gol"], $a["nome"]] <=> [$a["gol"], $b["nome"]]);

    // Numero di giocatori (vista ROSA: con voto)
    ksort($perN);
    $distribuzioneN = [];
    foreach ($perN as $n => $m) {
        $distribuzioneN[] = [
            "schierati" => $n, "partite" => count($m["voto"]),
            "media_voto" => slr_media($m["voto"]), "media_fantavoto" => slr_media($m["fantavoto"]),
        ];
    }

    // Modificatore
    $modificatore = null;
    if ($colMod !== null && $modValori) {
        $nm  = count($modValori);
        $pos = count(array_filter($modValori, fn($v) => $v > 0));
        $neg = count(array_filter($modValori, fn($v) => $v < 0));
        $modificatore = [
            "campione" => $nm, "medio" => round(array_sum($modValori) / $nm, 2), "totale" => round(array_sum($modValori), 2),
            "positivi" => $pos, "negativi" => $neg, "nulli" => $nm - $pos - $neg,
            "perc_positivi" => round($pos / $nm * 100, 1), "perc_negativi" => round($neg / $nm * 100, 1),
            "distribuzione" => slr_distribuzione($modValori),
        ];
    }

    return [
        "ruolo"        => $ruolo,
        "vista"        => $vista,
        "partite"      => $partiteN,
        "n_squadre"    => count($perSquadra),
        "riepilogo"    => [
            "media_voto"      => slr_media($mediePartitaVoto),
            "media_fantavoto" => slr_media($mediePartitaFanta),
            "gol_totali"      => $golTot,
            "media_gol"       => $partiteN ? round($golTot / $partiteN, 2) : null,
            "media_schierati" => $partiteN ? round($nSchierati / $partiteN, 2) : null,
            "clean_sheet"     => $portiere ? count(array_filter($golPartita, fn($v) => $v === 0)) : null,
        ],
        "giornate"          => $giornate,
        "squadre"           => $elencoSquadre,
        "schierati"         => $distribuzioneN,
        "fasce_voto"        => slr_fasce($mediePartitaVoto),
        "fasce_fantavoto"   => slr_fasce($mediePartitaFanta),
        "distribuzione_gol" => slr_distribuzione($golPartita),
        "modificatore"      => $modificatore,
    ];
}
