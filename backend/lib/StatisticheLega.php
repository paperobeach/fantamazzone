<?php
// ============================================================
// backend/lib/StatisticheLega.php
//
// Dati della scheda "Statistiche" della Dashboard lega, per UNA competizione.
// Tutto è calcolato per TUTTE le squadre della lega, con le stesse formule
// della Dashboard squadra:
//
//   - fantapunti, casa/trasferta: metriche del catalogo di
//     lib/MetricheSquadra.php (fanta_media, fanta_subiti, fanta_diff,
//     fanta_max, fanta_min, ppp_casa, ppp_trasferta, fanta_casa,
//     fanta_trasferta), con il benchmark di lega (media delle squadre);
//   - voti: statistiche di dst_voti_stat() (lib/StatisticheVoti.php) per
//     ogni squadra e per entrambi i filtri giocatori (schierati / rosa),
//     con le stesse regole di dashboard_statistiche.php: voto puro dei
//     giocatori della squadra (tutte le sue partite) e degli avversari
//     (nella partita contro la squadra); riserve d'ufficio escluse;
//   - partite: elenco compatto delle partite di ogni squadra, da cui la UI
//     ricava forma (ultime N) e matrice dei risultati.
//
// Va incluso DOPO connect.php, lib/StatoGiornata.php,
// lib/ChampionsCalendario.php e lib/DashboardSquadra.php.
// ============================================================

require_once __DIR__ . "/MetricheSquadra.php";
require_once __DIR__ . "/StatisticheRosa.php";
require_once __DIR__ . "/StatisticheVoti.php";

/** Metriche del catalogo di squadra usate dalla scheda (le altre non servono e non si inviano). */
const SL_CHIAVI_METRICHE = [
    "fanta_media", "fanta_subiti", "fanta_diff", "fanta_max", "fanta_min",
    "ppp_casa", "ppp_trasferta", "fanta_casa", "fanta_trasferta",
];

/** Partita in forma compatta (prospettiva della squadra). */
function sl_partita_compatta(array $p): array
{
    return [
        "g"     => (int) $p["giornata"],
        "avv"   => $p["id_avv"],
        "segno" => $p["segno"],
        "golf"  => (int) $p["golf"],
        "gols"  => (int) $p["gols"],
        "punti" => (int) $p["punti"],
        "ft"    => round((float) $p["ftotale"], 2),
        "fta"   => round((float) $p["ftotale_a"], 2),
        "casa"  => $p["casa"],
        "turno" => $p["turno"],
    ];
}

/** Definizione di una metrica dei voti (stessa struttura del catalogo di MetricheSquadra). */
function sl_def_voto(string $key, string $label, string $dir, string $unita = "", int $dec = 2, string $descr = ""): array
{
    return ms_def($key, $label, "Voti", "mean", $dir, $unita, $dec, $descr, true);
}

/**
 * Voti di tutta la lega in una vista.
 * $perSq: id_squadra => risultato di dst_voti_stat() (o null se la squadra non ha voti).
 * Ritorna il catalogo, i valori per squadra, il benchmark di lega e le fasce usate.
 */
function sl_riepilogo_voti(array $perSq, array $idSquadre): array
{
    // Fasce comuni a tutta la lega: dalla più bassa alla più alta tra tutte le squadre
    $daMin = null; $daMax = null;
    foreach ($perSq as $st) {
        if (!$st) continue;
        foreach ($st["fasce"] as $f) {
            $daMin = $daMin === null ? $f["da"] : min($daMin, $f["da"]);
            $daMax = $daMax === null ? $f["da"] : max($daMax, $f["da"]);
        }
    }
    $fasce = [];
    if ($daMin !== null) for ($a = $daMin; $a <= $daMax; $a++) $fasce[] = ["da" => $a, "a" => $a + 1];

    $catalogo = [
        sl_def_voto("media_voto",      "Media voti",                  "up",   "", 2, "Media di tutti i voti dei giocatori della squadra"),
        sl_def_voto("media_voto_avv",  "Media voti avversari",        "down", "", 2, "Media dei voti dei giocatori degli avversari nelle partite contro la squadra"),
        sl_def_voto("perc_suff",       "Giocatori con voto sufficiente",   "up",   "%", 1, "Percentuale di voti >= " . DST_SOGLIA_SUFFICIENZA),
        sl_def_voto("perc_insuff",     "Giocatori con voto insufficiente", "down", "%", 1, "Percentuale di voti < " . DST_SOGLIA_SUFFICIENZA),
    ];
    foreach ($fasce as $f) {
        $catalogo[] = sl_def_voto("fascia_" . $f["da"], $f["da"] . " – " . $f["a"], "neutral", "%", 1,
                                  "Percentuale di giocatori con voto da " . $f["da"] . " a " . $f["a"] . " (escluso)");
    }

    $valori = []; $benchmark = []; $nVoti = [];
    foreach ($catalogo as $def) {
        $k = $def["key"];
        $vm = [];
        foreach ($idSquadre as $id) {
            $st = $perSq[$id] ?? null;
            $v = null;
            if ($st) {
                if     ($k === "media_voto")     $v = $st["giocatori"]["media"];
                elseif ($k === "media_voto_avv") $v = $st["avversari"]["media"];
                elseif ($k === "perc_suff")      $v = $st["sufficienti"]["perc"];
                elseif ($k === "perc_insuff")    $v = $st["insufficienti"]["perc"];
                else {
                    $da = (int) substr($k, 7);
                    $n = $st["giocatori"]["n"];
                    $cnt = 0;
                    foreach ($st["fasce"] as $f) if ($f["da"] === $da) $cnt = $f["n"];
                    $v = $n > 0 ? round($cnt / $n * 100, 1) : null;
                }
            }
            $vm[$id] = $v === null ? null : (float) $v;
        }
        $valori[$k]    = (object) $vm;
        $benchmark[$k] = ms_benchmark($vm);
    }
    foreach ($idSquadre as $id) {
        $st = $perSq[$id] ?? null;
        $nVoti[$id] = $st ? ["giocatori" => $st["giocatori"]["n"], "avversari" => $st["avversari"]["n"]] : null;
    }

    return [
        "soglia"    => DST_SOGLIA_SUFFICIENZA,
        "metriche"  => $catalogo,
        "valori"    => (object) $valori,
        "benchmark" => (object) $benchmark,
        "n_voti"    => (object) $nVoti,
        "fasce"     => $fasce,
    ];
}

/**
 * Widget "Voti" di tutta la lega, per i due filtri giocatori.
 * Stesse regole di dst_voti() (dashboard_statistiche.php), ma i voti si leggono una sola volta
 * per squadra: i voti di un avversario nella partita giocata contro la squadra sono le sue
 * righe di quella giornata.
 *
 * @param array $squadre    [["id",...]]
 * @param array $partitePerSq id_squadra => partite (ds_partite_camp / ds_partite_champ)
 * @return array {schierati, rosa, rosa_non_disponibile}: rosa = null se non calcolabile
 */
function sl_voti_lega(int $stagione, bool $champ, array $squadre, array $partitePerSq): array
{
    $ids = array_map(fn($s) => (int) $s["id"], $squadre);
    $out = ["schierati" => null, "rosa" => null, "rosa_non_disponibile" => null];

    // Giornate pubbliche giocate da ciascuna squadra
    $giornate = [];
    foreach ($ids as $id) {
        $giornate[$id] = array_values(array_unique(array_map(fn($p) => (int) $p["giornata"], $partitePerSq[$id] ?? [])));
    }

    /** Dai voti per squadra e giornata (id => g => [voti]) alle statistiche di ogni squadra. */
    $statistiche = function (array $votiSqG) use ($ids, $giornate, $partitePerSq): array {
        $res = [];
        foreach ($ids as $id) {
            $miei = [];
            foreach ($giornate[$id] as $g) foreach ($votiSqG[$id][$g] ?? [] as $v) $miei[] = $v;
            $avv = [];
            foreach ($partitePerSq[$id] ?? [] as $p) {
                if (empty($p["id_avv"])) continue;
                foreach ($votiSqG[(int) $p["id_avv"]][(int) $p["giornata"]] ?? [] as $v) $avv[] = $v;
            }
            $res[$id] = dst_voti_stat($miei, $avv);
        }
        return $res;
    };

    // ── Vista schierati: chi ha concorso al punteggio (giocata = 1), riserve d'ufficio escluse ──
    $tab = $champ ? "NEW_VOTI_CHAMP" : "NEW_VOTI";
    $votiS = [];
    $righe = query_all("SELECT id_squadra, giornata, voto FROM $tab
                        WHERE stagione = $stagione AND giocata = 1 AND id_giocatore > 0");
    foreach ($righe as $r) $votiS[(int) $r["id_squadra"]][(int) $r["giornata"]][] = (float) $r["voto"];
    $out["schierati"] = sl_riepilogo_voti($statistiche($votiS), $ids);

    // ── Vista rosa: tutti i giocatori in rosa con un voto reale (lib/StatisticheRosa.php) ──
    try {
        $votiR = [];
        foreach ($ids as $id) {
            foreach (sr_voti_rosa($stagione, $id, $champ, $giornate[$id]) as $v) {
                $votiR[$id][(int) $v["giornata"]][] = (float) $v["voto"];
            }
        }
        $out["rosa"] = sl_riepilogo_voti($statistiche($votiR), $ids);
    } catch (StatisticheRosaNonDisponibili $e) {
        $out["rosa_non_disponibile"] = $e->getMessage();
    }
    return $out;
}

/**
 * Calcolo complessivo della scheda Statistiche della Dashboard lega.
 * $squadre: [["id","nome","logo"], ...]; $pub: callable giornata pubblica.
 */
function sl_calcola(int $stagione, bool $champ, callable $pub, array $squadre): array
{
    // Fantapunti e casa/trasferta: stesse metriche (e stesso benchmark) della Dashboard squadra
    $ms = ms_calcola($stagione, $champ, $pub, $squadre, "SCHIERATI");
    $metriche = array_values(array_filter($ms["metriche"], fn($d) => in_array($d["key"], SL_CHIAVI_METRICHE, true)));
    $valori = []; $benchmark = [];
    foreach ($metriche as $d) {
        $valori[$d["key"]]    = $ms["valori"]->{$d["key"]};
        $benchmark[$d["key"]] = $ms["benchmark"]->{$d["key"]};
    }

    // Partite di ogni squadra (forma e matrice dei risultati)
    $partitePerSq = [];
    $compatte = [];
    foreach ($squadre as $s) {
        $id = (int) $s["id"];
        $partitePerSq[$id] = $champ ? ds_partite_champ($stagione, $id, $pub) : ds_partite_camp($stagione, $id, $pub);
        $compatte[$id] = array_map("sl_partita_compatta", $partitePerSq[$id]);
    }

    return [
        "giornate"  => $ms["giornate"],
        "metriche"  => $metriche,
        "valori"    => (object) $valori,
        "benchmark" => (object) $benchmark,
        "voti"      => sl_voti_lega($stagione, $champ, $squadre, $partitePerSq),
        "partite"   => (object) $compatte,
    ];
}
