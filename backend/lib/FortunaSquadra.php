<?php
// ============================================================
// backend/lib/FortunaSquadra.php
//
// Area "Analizza fortuna/sfortuna" della Dashboard squadra.
// Perimetro: TUTTE le giornate chiuse del campionato della stagione.
//
//   1. FORMAZIONE   scelte di formazione: bonus persi, fantapunteggio migliore
//                   possibile vs reale (con effetto sul risultato), media voti per
//                   reparto, percentile di scelta e di risultato, verdetto.
//   2. MERCATO      indice di rendimento dei giocatori (bonus vs crediti spesi),
//                   vista per ruolo, giocatori in tribuna (senza voto).
//   3. AVVERSARI    catalogo di eventi rari (rarità empirica della lega) e
//                   incidenza degli scarti minimi.
//   4. CALENDARIO   fortuna del calendario (stessa misura della pagina
//                   "Fortuna del calendario"), forza degli avversari, calendario residuo.
//
// COERENZA CON LE ALTRE SEZIONI (regola di progetto: nessun calcolo duplicato)
//   - Formazioni possibili, fantamedia, percentile, bonus persi, esiti V/N/P:
//     funzioni am_* di AnalisiMatch.php ("Analizza match passati" e "Prepara la
//     prossima partita"). Qui si ripete lo stesso calcolo per ogni giornata.
//   - Punteggi, gol, fasce gol, regole correttive a/b/c, fattore campo:
//     CalcolatoreVoti + regole di stagione (RegoleCalcolo).
//   - Punti attesi "all-play" di ogni giornata e fortuna del calendario:
//     fortuna_calendario() di FortunaCalendario.php (stessa funzione, stesso seme
//     del Monte Carlo, quindi gli stessi numeri della pagina dedicata).
//   - Rose per giornata: RosaStorico.php (periodi in rosa).
//
// DEFINIZIONI CHIAVE
//   Bonus persi          bonus POSITIVI dei giocatori in rosa con voto che non hanno
//                        concorso al punteggio (come "Analizza match passati").
//   Efficienza scelte    somma fantavoti schierati / somma fantavoti della miglior
//                        formazione possibile.
//   Percentile scelte    quota di formazioni possibili con fantamedia inferiore alla
//                        schierata (am_percentile): alta >= 65, bassa < 40 (come la UI
//                        di "Analizza match passati").
//   Percentile lega      quota di squadre della lega che nella giornata hanno
//                        segnato meno fantapunti (a pari merito metà).
//   Punti attesi         punti medi ottenibili dal fantapunteggio reale contro tutte le
//                        altre squadre della giornata (all-play).
//   Scarto di risultato  punti reali - punti attesi; z = scarto / dev. std. della somma.
//
// Va incluso DOPO connect.php, StatoGiornata.php, ChampionsCalendario.php e
// FormazioniChampions.php (costante FORMAZIONE_TAB_CAMPIONATO).
// ============================================================

require_once __DIR__ . "/AnalisiMatch.php";
require_once __DIR__ . "/FortunaCalendario.php";

const FS_PUNTI_SEGNO   = ["V" => 3, "N" => 1, "P" => 0];
const FS_PCT_ALTA      = 65;      // percentile scelte "alto" (come commentoSintesi in AreaMatchPassati)
const FS_PCT_BASSA     = 40;      // percentile scelte "basso"
const FS_CACHE_VERSIONE = 1;      // da incrementare se cambia il contenuto salvato in NEW_FORTUNA_CACHE

// ════════════════════════════════════════════════════════════
// UTILITÀ (pure)
// ════════════════════════════════════════════════════════════

function fs_punti_segno(?string $s): int
{
    return FS_PUNTI_SEGNO[$s ?? ""] ?? 0;
}

function fs_segno_da_gol(int $a, int $b): string
{
    return $a > $b ? "V" : ($a < $b ? "P" : "N");
}

function fs_norm_segno($s): string
{
    $s = strtoupper(trim((string) $s));
    return $s === "W" ? "V" : ($s === "L" ? "P" : $s);
}

function fs_media(array $x): ?float
{
    $x = array_values(array_filter($x, fn($v) => $v !== null));
    return $x ? array_sum($x) / count($x) : null;
}

function fs_mediana(array $x): ?float
{
    $x = array_values(array_filter($x, fn($v) => $v !== null));
    $n = count($x);
    if ($n === 0) return null;
    sort($x);
    return $n % 2 ? (float) $x[intdiv($n, 2)] : ($x[$n / 2 - 1] + $x[$n / 2]) / 2;
}

function fs_arr(?float $v, int $d = 2): ?float
{
    return $v === null ? null : round($v, $d);
}

/** Percentile (0-100) di $v rispetto a $tutti (incluso $v stesso): quota sotto + metà dei pari. */
function fs_percentile_lega(float $v, array $tutti): ?float
{
    $altri = count($tutti) - 1;
    if ($altri < 1) return null;
    $sotto = 0; $pari = 0;
    foreach ($tutti as $x) {
        if ($x < $v - 1e-9) $sotto++;
        elseif (abs($x - $v) <= 1e-9) $pari++;
    }
    $pari--;                                   // la squadra stessa
    return round(($sotto + $pari / 2) / $altri * 100, 1);
}

/**
 * Giudizio su 5 livelli da uno z-score (positivo = fortunato). Soglie 0,5 e 1,5 deviazioni standard.
 * @return array ['livello','etichetta']
 */
function fs_livello(?float $z): array
{
    if ($z === null) return ["livello" => null, "etichetta" => "Dati insufficienti"];
    if ($z <= -1.5) return ["livello" => "molto_sfortunato", "etichetta" => "Molto sfortunato"];
    if ($z <= -0.5) return ["livello" => "sfortunato",       "etichetta" => "Sfortunato"];
    if ($z <   0.5) return ["livello" => "in_media",         "etichetta" => "Nella media"];
    if ($z <   1.5) return ["livello" => "fortunato",        "etichetta" => "Fortunato"];
    return              ["livello" => "molto_fortunato", "etichetta" => "Molto fortunato"];
}

function fs_pct(float $a, float $b, int $d = 1): ?float
{
    return $b > 0 ? round($a / $b * 100, $d) : null;
}

// ════════════════════════════════════════════════════════════
// CONTESTO COMUNE (accesso ai dati)
// ════════════════════════════════════════════════════════════

/**
 * Giornate chiuse, squadre e risultati (NEW_RISULTATI, due righe per partita) della stagione.
 * @return array [storica, chiuse (giornate ordinate), squadre (id => nome/logo), risultati (g => id => riga)]
 */
function fs_contesto(int $stagione): array
{
    $storica = $stagione !== sg_ultima_stagione();
    $chiuse = [];
    foreach (query_all("SELECT giornata FROM NEW_CALENDARIO_CK WHERE stagione = $stagione AND ck_giocata = 'S'") as $c) {
        $chiuse[(int) $c["giornata"]] = true;
    }
    $pub = fn(int $g): bool => $storica || isset($chiuse[$g]);

    $squadre = [];
    foreach (query_all("SELECT id, nome, logo FROM NEW_SQUADRE WHERE stagione = $stagione ORDER BY nome") as $s) {
        $squadre[(int) $s["id"]] = ["id" => (int) $s["id"], "nome" => $s["nome"], "logo" => $s["logo"]];
    }

    $ris = [];
    foreach (query_all("SELECT giornata, id_squadra, id_squadra_a, ftotale, ftotale_a, golf, gols, punti, segno,
                               fattore_campo, modificatore, modificatore_a, mod_att, mod_cc
                        FROM NEW_RISULTATI WHERE stagione = $stagione ORDER BY giornata") as $r) {
        $g = (int) $r["giornata"];
        if (!$pub($g) || !isset($squadre[(int) $r["id_squadra"]])) continue;
        $r["segno"] = fs_norm_segno($r["segno"]);
        $ris[$g][(int) $r["id_squadra"]] = $r;
    }
    ksort($ris);
    return [
        "storica" => $storica, "pub" => $pub, "squadre" => $squadre,
        "giornate" => array_keys($ris), "risultati" => $ris,
    ];
}

/** Fantapunti medi di ogni squadra sulle giornate giocate: id => media. */
function fs_medie_fantapunti(array $ctx): array
{
    $somma = []; $n = [];
    foreach ($ctx["risultati"] as $righe) {
        foreach ($righe as $id => $r) {
            $somma[$id] = ($somma[$id] ?? 0.0) + (float) $r["ftotale"];
            $n[$id] = ($n[$id] ?? 0) + 1;
        }
    }
    $out = [];
    foreach ($somma as $id => $s) $out[$id] = $s / $n[$id];
    return $out;
}

/**
 * Punti attesi "all-play" per giornata della squadra, con la varianza, ricavati da
 * fortuna_calendario() (stesso modello della pagina "Fortuna del calendario").
 * Le simulazioni Monte Carlo (minimo 200) non influiscono su questi valori.
 *
 * @return array|null g => ['punti','attesi','var','vittorie_pct'] oppure null se non calcolabile
 */
function fs_attesi_all_play(int $stagione, int $idSquadra, int $simulazioni = 200): ?array
{
    global $conn;
    try {
        $f = fortuna_calendario($conn, $stagione, $simulazioni);
    } catch (Throwable $e) {
        return null;
    }
    if (empty($f["disponibile"])) return null;
    foreach ($f["squadre"] as $s) {
        if ((int) $s["id_squadra"] !== $idSquadra) continue;
        $out = [];
        foreach ($s["dettaglio"] as $d) {
            if ($d["punti_medi"] === null) continue;
            $m  = (float) $d["punti_medi"];
            $pv = (float) $d["vittorie_pct"] / 100;
            $pn = $m - 3 * $pv;                                   // media = 3 pV + pN
            $var = ($pn >= -1e-6 && $pv + $pn <= 1 + 1e-6) ? (9 * $pv + $pn - $m * $m) : 1.0;
            $out[(int) $d["giornata"]] = [
                "punti" => (int) $d["punti"], "attesi" => $m, "var" => max(0.0, $var),
                "vittorie_pct" => (float) $d["vittorie_pct"],
            ];
        }
        return $out;
    }
    return null;
}

// ════════════════════════════════════════════════════════════
// CACHE (NEW_FORTUNA_CACHE): le giornate chiuse non cambiano, il calcolo di
// tutte le formazioni possibili sì è costoso. La "firma" invalida la riga se
// cambiano risultati, voti o formazioni.
// ════════════════════════════════════════════════════════════

function fs_cache_esiste(): bool
{
    static $esiste = null;
    if ($esiste === null) {
        try {
            $r = query_one("SELECT 1 AS x FROM information_schema.tables
                            WHERE table_schema = DATABASE() AND table_name = 'NEW_FORTUNA_CACHE'");
            $esiste = $r !== null && $r !== false;
        } catch (Throwable $e) {
            $esiste = false;
        }
    }
    return $esiste;
}

/** g => ['firma' => ..., 'dati' => array] */
function fs_cache_leggi(int $stagione, int $idSquadra): array
{
    if (!fs_cache_esiste()) return [];
    $out = [];
    try {
        foreach (query_all("SELECT giornata, firma, payload FROM NEW_FORTUNA_CACHE
                            WHERE stagione = $stagione AND id_squadra = $idSquadra AND versione = " . FS_CACHE_VERSIONE) as $r) {
            $d = json_decode($r["payload"], true);
            if (is_array($d)) $out[(int) $r["giornata"]] = ["firma" => $r["firma"], "dati" => $d];
        }
    } catch (Throwable $e) {
        error_log("FortunaSquadra: lettura cache non riuscita: " . $e->getMessage());
    }
    return $out;
}

function fs_cache_scrivi(int $stagione, int $idSquadra, int $giornata, string $firma, array $dati): void
{
    global $conn;
    if (!fs_cache_esiste()) return;
    try {
        $f = mysqli_real_escape_string($conn, $firma);
        $p = mysqli_real_escape_string($conn, json_encode($dati, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
        mysqli_query($conn, "INSERT INTO NEW_FORTUNA_CACHE (stagione, id_squadra, giornata, versione, firma, payload, calcolato_il)
                             VALUES ($stagione, $idSquadra, $giornata, " . FS_CACHE_VERSIONE . ", '$f', '$p', NOW())
                             ON DUPLICATE KEY UPDATE firma = VALUES(firma), payload = VALUES(payload), calcolato_il = NOW()");
    } catch (Throwable $e) {
        error_log("FortunaSquadra: scrittura cache non riuscita ($stagione/$idSquadra/$giornata): " . $e->getMessage());
    }
}

// ════════════════════════════════════════════════════════════
// 1. FORMAZIONE — calcolo di una giornata (riusa am_*)
// ════════════════════════════════════════════════════════════

/**
 * Medie per reparto: formazione reale, miglior formazione "coerente" (modulo unico legale,
 * quella della massima somma di fantavoti) e limite teorico (ogni reparto per conto suo,
 * stesso numero di slot del modulo realmente schierato).
 *
 * @param array $reali elenco di ['ruolo','voto','fantavoto']  (am_scheda_giocatore)
 * @param array $best  idem per la miglior formazione
 * @param array $pool  giocatori disponibili (am_pool_giocatori: 'ruolo','voto','fv')
 */
function fs_reparti_giornata(array $reali, array $best, array $pool): array
{
    $out = [];
    foreach ([1 => "P", 2 => "D", 3 => "C", 4 => "A"] as $r => $nome) {
        $re = array_values(array_filter($reali, fn($p) => (int) $p["ruolo"] === $r));
        $be = array_values(array_filter($best,  fn($p) => (int) $p["ruolo"] === $r));
        $po = array_values(array_filter($pool,  fn($p) => (int) $p["ruolo"] === $r));
        $n = count($re);
        $media = function (array $lista, string $campo) {
            return $lista ? array_sum(array_map(fn($p) => (float) $p[$campo], $lista)) / count($lista) : null;
        };
        $top = function (string $campo) use ($po, $n) {
            if ($n === 0 || !$po) return null;
            $v = array_map(fn($p) => (float) $p[$campo], $po);
            rsort($v);
            $v = array_slice($v, 0, $n);
            return array_sum($v) / count($v);
        };
        $out[$nome] = [
            "n_reale"    => $n,
            "n_best"     => count($be),
            "reale_voto" => fs_arr($media($re, "voto"), 3),
            "reale_fv"   => fs_arr($media($re, "fantavoto"), 3),
            "best_voto"  => fs_arr($media($be, "voto"), 3),
            "best_fv"    => fs_arr($media($be, "fantavoto"), 3),
            "lim_voto"   => fs_arr($top("voto"), 3),
            "lim_fv"     => fs_arr($top("fv"), 3),
        ];
    }
    return $out;
}

/**
 * Analisi di UNA giornata: record compatto (salvabile in cache).
 *
 * @param array $rMia/$rAvv righe di NEW_RISULTATI delle due prospettive
 * @param array $effMia/$effAvv giocatori che hanno concorso al punteggio (am_voti_schierati)
 */
function fs_calcola_giornata(int $stagione, int $idSquadra, int $giornata, array $cfg,
                             array $rMia, array $rAvv, array $effMia, array $effAvv): array
{
    $base = [
        "giornata"  => $giornata,
        "id_avv"    => (int) $rMia["id_squadra_a"],
        "segno"     => $rMia["segno"],
        "punti"     => (int) $rMia["punti"],
        "ftotale"   => (float) $rMia["ftotale"],
        "ftotale_a" => (float) $rMia["ftotale_a"],
        "golf"      => (int) $rMia["golf"],
        "gols"      => (int) $rMia["gols"],
        "casa"      => (float) $rMia["fattore_campo"] > 0,
    ];
    if (!$effMia || !$effAvv) {
        return $base + ["disponibile" => false, "motivo" => "Dettaglio delle formazioni non disponibile."];
    }
    try {
        $pool = am_pool_giocatori($stagione, $giornata, $idSquadra, $effMia, FORMAZIONE_TAB_CAMPIONATO, $cfg["calc"]);
    } catch (RuntimeException $e) {
        return $base + ["disponibile" => false, "motivo" => $e->getMessage()];
    }
    return fs_analizza_con_pool($base, $pool, $cfg, $rMia, $rAvv, $effMia, $effAvv);
}

/** Parte di fs_calcola_giornata senza accesso al database (testabile con dati sintetici). */
function fs_analizza_con_pool(array $base, array $pool, array $cfg, array $rMia, array $rAvv, array $effMia, array $effAvv): array
{
    $profAvv = am_profilo($effAvv, $cfg["calc"]);
    $sc = am_scelte_squadra($effMia, $pool, $profAvv, $cfg, $rMia, (float) $rAvv["fattore_campo"]);
    if (empty($sc["disponibile"])) {
        return $base + ["disponibile" => false, "motivo" => $sc["motivo"] ?? "Analisi non disponibile."];
    }

    $sin = $sc["sintesi"];
    $segnoBest = $sc["migliore"]["segno"];
    // Miglior esito raggiungibile con una qualunque formazione possibile (contro l'avversario reale)
    $esitoMax = $sin["vincenti"] > 0 ? "V" : ($sin["pareggianti"] > 0 ? "N" : "P");

    $bp = $sc["bonus_persi"];
    $persi = array_map(fn($g) => [
        "id" => $g["id_giocatore"], "nome" => $g["giocatore"], "ruolo" => $g["ruolo"],
        "bonus" => $g["bonus"], "pos" => $g["posizione"],
    ], array_slice($bp["giocatori"], 0, 5));

    return $base + [
        "disponibile"   => true,
        "modulo_reale"  => $sc["schierata"]["modulo"],
        "modulo_best"   => $sc["migliore"]["modulo"],
        "fv_reale"      => $sc["schierata"]["somma"],
        "fv_best"       => $sc["migliore"]["somma"],
        "delta_fv"      => $sc["differenze"]["delta_somma"],
        "stessa"        => (bool) $sc["differenze"]["stessa_formazione"],
        "punteggio_modello" => $sc["schierata"]["punteggio"],
        "punteggio_best"    => $sc["migliore"]["punteggio"],
        "gol_best"      => $sc["gol_possibili"]["gol_migliore"],
        "gols_best"     => $sc["gol_possibili"]["gol_subiti_migliore"],
        "segno_best"    => $segnoBest,
        "esito_max"     => $esitoMax,
        "punti_best"    => fs_punti_segno($segnoBest),
        "punti_max"     => fs_punti_segno($esitoMax),
        "bonus_persi"   => [
            "totale" => $bp["totale"], "gol" => $bp["gol"], "assist" => $bp["assist"],
            "rigori_parati" => $bp["rigori_parati"], "n" => count($bp["giocatori"]), "top" => $persi,
        ],
        "pct_scelte"    => $sc["percentile"]["fantamedia"],
        "pct_punteggio" => $sc["percentile"]["punteggio"],
        "posizione"     => $sc["percentile"]["posizione"],
        "n_formazioni"  => $sin["formazioni"],
        "perc_v"        => $sin["perc_v"], "perc_n" => $sin["perc_n"], "perc_p" => $sin["perc_p"],
        "reparti"       => fs_reparti_giornata($sc["schierata"]["giocatori"], $sc["migliore"]["giocatori"], $pool),
        "scostamento_modello" => $sc["scostamento_modello"],
    ];
}

/** Firma dei dati che alimentano il calcolo di una giornata (invalida la cache se cambiano). */
function fs_firma_giornata(array $rMia, array $rAvv, array $effMia, array $effAvv, array $serieA): string
{
    $somma = fn(array $e) => [count($e), round(array_sum(array_map(fn($x) => (float) $x["totale"], $e)), 2)];
    return md5(json_encode([
        FS_CACHE_VERSIONE,
        [(float) $rMia["ftotale"], (float) $rMia["ftotale_a"], (int) $rMia["golf"], (int) $rMia["gols"], (float) $rMia["fattore_campo"]],
        [(float) $rAvv["fattore_campo"]],
        $somma($effMia), $somma($effAvv), $serieA,
    ]));
}

/**
 * Sezione 1: analisi di ogni giornata chiusa (con cache) e sintesi.
 *
 * @param float $budget secondi a disposizione per i calcoli nuovi: se non bastano la risposta è
 *                      parziale (`completo` = false) e il chiamante può richiamare per proseguire.
 */
function fs_formazione(int $stagione, int $idSquadra, float $budget = 35.0): array
{
    $t0 = microtime(true);
    @set_time_limit(120);
    $ctx = fs_contesto($stagione);
    if (!isset($ctx["squadre"][$idSquadra])) throw new RuntimeException("Squadra non trovata");
    $cfg = am_config($stagione);
    if ($cfg === null) {
        return ["disponibile" => false, "motivo" => "Regole di calcolo non configurate per la stagione $stagione."];
    }

    $mie = [];
    foreach ($ctx["risultati"] as $g => $righe) if (isset($righe[$idSquadra])) $mie[] = $g;
    if (!$mie) return ["disponibile" => false, "motivo" => "Nessuna giornata di campionato chiusa."];

    // Formazioni schierate: mie e degli avversari incontrati
    $effMia = am_voti_schierati($stagione, $idSquadra, false, $mie);
    $perAvv = [];
    foreach ($mie as $g) $perAvv[(int) $ctx["risultati"][$g][$idSquadra]["id_squadra_a"]][] = $g;
    $effAvv = [];
    foreach ($perAvv as $idAvv => $gg) {
        foreach (am_voti_schierati($stagione, $idAvv, false, $gg) as $g => $e) $effAvv[$g] = $e;
    }
    $serieA = [];
    foreach (query_all("SELECT giornata, COUNT(*) AS n, COALESCE(SUM(voto), 0) AS s FROM NEW_VOTI_SERIE_A
                        WHERE stagione = $stagione AND giornata IN (" . implode(",", $mie) . ") GROUP BY giornata") as $r) {
        $serieA[(int) $r["giornata"]] = [(int) $r["n"], round((float) $r["s"], 1)];
    }

    $cache = fs_cache_leggi($stagione, $idSquadra);
    $righe = [];
    $daCalcolare = 0;
    foreach ($mie as $g) {
        $rMia = $ctx["risultati"][$g][$idSquadra];
        $rAvv = $ctx["risultati"][$g][(int) $rMia["id_squadra_a"]] ?? null;
        if (!$rAvv) continue;
        $firma = fs_firma_giornata($rMia, $rAvv, $effMia[$g] ?? [], $effAvv[$g] ?? [], $serieA[$g] ?? [0, 0]);

        if (isset($cache[$g]) && $cache[$g]["firma"] === $firma) {
            $righe[$g] = $cache[$g]["dati"];
            continue;
        }
        if (microtime(true) - $t0 > $budget) { $daCalcolare++; continue; }
        $dati = fs_calcola_giornata($stagione, $idSquadra, $g, $cfg, $rMia, $rAvv, $effMia[$g] ?? [], $effAvv[$g] ?? []);
        fs_cache_scrivi($stagione, $idSquadra, $g, $firma, $dati);
        $righe[$g] = $dati;
    }
    ksort($righe);

    // Dati di lega e punti attesi
    $tutte = [];
    foreach ($ctx["risultati"] as $g => $rr) $tutte[$g] = array_map(fn($r) => (float) $r["ftotale"], $rr);
    $ap = fs_attesi_all_play($stagione, $idSquadra);
    foreach ($righe as $g => &$r) {
        $r["avversario"] = $ctx["squadre"][$r["id_avv"]]["nome"] ?? "#{$r["id_avv"]}";
        $r["pct_lega"]   = fs_percentile_lega($r["ftotale"], array_values($tutte[$g] ?? []));
        $r["attesi"]     = $ap[$g]["attesi"] ?? null;
        $r["var"]        = $ap[$g]["var"] ?? null;
    }
    unset($r);

    return [
        "disponibile" => true,
        "completo"    => $daCalcolare === 0,
        "giornate_totali"   => count($righe) + $daCalcolare,
        "giornate_calcolate" => count($righe),
        "cache"       => fs_cache_esiste(),
        "sintesi"     => fs_sintesi_formazione(array_values($righe)),
        "giornate"    => array_values($righe),
    ];
}

// ════════════════════════════════════════════════════════════
// 1. FORMAZIONE — sintesi (pura: riceve i record per giornata)
// ════════════════════════════════════════════════════════════

/** Fascia del percentile di scelta: alta / media / bassa. */
function fs_fascia_scelte(?float $p): ?string
{
    if ($p === null) return null;
    return $p >= FS_PCT_ALTA ? "alta" : ($p < FS_PCT_BASSA ? "bassa" : "media");
}

function fs_sintesi_formazione(array $giornate): array
{
    $ok = array_values(array_filter($giornate, fn($g) => !empty($g["disponibile"])));
    $n = count($ok);
    $out = [
        "n_giornate" => count($giornate), "n_analizzate" => $n,
        "non_analizzabili" => array_values(array_map(
            fn($g) => ["giornata" => $g["giornata"], "motivo" => $g["motivo"] ?? null],
            array_filter($giornate, fn($g) => empty($g["disponibile"])))),
    ];
    if ($n === 0) return $out + ["verdetto" => fs_livello(null)];

    // ── 1.1 Bonus persi ──
    $perGiornata = []; $tot = 0.0; $gol = 0; $ass = 0; $rp = 0; $perGiocatore = [];
    foreach ($ok as $g) {
        $b = $g["bonus_persi"];
        $tot += $b["totale"]; $gol += $b["gol"]; $ass += $b["assist"]; $rp += $b["rigori_parati"];
        $perGiornata[] = ["giornata" => $g["giornata"], "bonus" => round($b["totale"], 2)];
        foreach ($b["top"] as $p) {
            $k = $p["id"];
            if (!isset($perGiocatore[$k])) $perGiocatore[$k] = ["id" => $k, "nome" => $p["nome"], "ruolo" => $p["ruolo"], "bonus" => 0.0, "giornate" => 0];
            $perGiocatore[$k]["bonus"] += $p["bonus"];
            $perGiocatore[$k]["giornate"]++;
        }
    }
    usort($perGiornata, fn($a, $b) => $b["bonus"] <=> $a["bonus"]);
    $gioc = array_values($perGiocatore);
    usort($gioc, fn($a, $b) => $b["bonus"] <=> $a["bonus"]);
    $out["bonus_persi"] = [
        "totale" => round($tot, 2), "media" => round($tot / $n, 2),
        "gol" => $gol, "assist" => $ass, "rigori_parati" => $rp,
        "giornate_peggiori" => array_slice($perGiornata, 0, 5),
        "giocatori" => array_map(
            fn($p) => ["id" => $p["id"], "nome" => $p["nome"], "ruolo" => $p["ruolo"], "bonus" => round($p["bonus"], 2), "giornate" => $p["giornate"]],
            array_slice($gioc, 0, 5)),
    ];

    // ── 1.2 Fantapunteggio ottimo vs reale ed effetto sul risultato ──
    $fvR = array_sum(array_column($ok, "fv_reale"));
    $fvB = array_sum(array_column($ok, "fv_best"));
    $ptR = 0; $ptB = 0; $ptM = 0;
    $cambia = ["P_N" => 0, "P_V" => 0, "N_V" => 0];
    $evitabili = 0; $ottime = 0; $ottimeVinte = 0;
    foreach ($ok as $g) {
        $ptR += $g["punti"]; $ptB += $g["punti_best"]; $ptM += $g["punti_max"];
        $r = $g["segno"]; $b = $g["segno_best"];
        if ($r === "P" && $b === "N") $cambia["P_N"]++;
        if ($r === "P" && $b === "V") $cambia["P_V"]++;
        if ($r === "N" && $b === "V") $cambia["N_V"]++;
        if (fs_punti_segno($g["esito_max"]) > $g["punti"]) $evitabili++;
        if ($g["stessa"]) { $ottime++; if ($r === "V") $ottimeVinte++; }
    }
    $delta = array_map(fn($g) => ["giornata" => $g["giornata"], "delta" => $g["delta_fv"], "segno" => $g["segno"], "segno_best" => $g["segno_best"]], $ok);
    $peggiori = $delta;
    usort($peggiori, fn($a, $b) => $b["delta"] <=> $a["delta"]);
    $out["fantapunteggio"] = [
        "reale" => round($fvR, 2), "migliore" => round($fvB, 2),
        "delta" => round($fvB - $fvR, 2), "delta_medio" => round(($fvB - $fvR) / $n, 2),
        "efficienza" => fs_pct($fvR, $fvB),
        "giornate_ottime" => $ottime, "giornate_ottime_vinte" => $ottimeVinte,
        "giornate_peggiori" => array_slice($peggiori, 0, 5),
        "per_giornata" => array_map(fn($g) => ["giornata" => $g["giornata"], "reale" => $g["fv_reale"], "migliore" => $g["fv_best"]], $ok),
    ];
    $out["effetto_risultato"] = [
        "punti_reali" => $ptR, "punti_con_migliore" => $ptB, "punti_persi" => $ptB - $ptR,
        "punti_massimi" => $ptM, "punti_evitabili" => $ptM - $ptR,
        "cambiano" => $cambia, "partite_evitabili" => $evitabili,
        "nota" => "Esito ricalcolato con la formazione di massimo fantapunteggio contro la formazione reale dell'avversario (stesse regole di calcolo del calcolo giornata).",
    ];

    // ── 1.3 Media voti per reparto: reale vs migliore coerente vs limite teorico ──
    $rep = [];
    foreach (["P", "D", "C", "A"] as $r) {
        $col = fn(string $k) => fs_media(array_map(fn($g) => $g["reparti"][$r][$k] ?? null, $ok));
        $m = [
            "reale_voto" => $col("reale_voto"), "reale_fv" => $col("reale_fv"),
            "best_voto"  => $col("best_voto"),  "best_fv"  => $col("best_fv"),
            "lim_voto"   => $col("lim_voto"),   "lim_fv"   => $col("lim_fv"),
        ];
        $rep[$r] = array_map(fn($v) => fs_arr($v, 3), $m) + [
            "delta_coerente_fv"  => $m["best_fv"] !== null && $m["reale_fv"] !== null ? round($m["best_fv"] - $m["reale_fv"], 3) : null,
            "delta_teorico_fv"   => $m["lim_fv"]  !== null && $m["reale_fv"] !== null ? round($m["lim_fv"]  - $m["reale_fv"], 3) : null,
            "delta_coerente_voto" => $m["best_voto"] !== null && $m["reale_voto"] !== null ? round($m["best_voto"] - $m["reale_voto"], 3) : null,
            "delta_teorico_voto"  => $m["lim_voto"]  !== null && $m["reale_voto"] !== null ? round($m["lim_voto"]  - $m["reale_voto"], 3) : null,
            // punti di fantavoto persi in stagione nel reparto (media x slot x giornate): confrontabile tra reparti
            "punti_persi" => 0.0,
        ];
        $slot = fs_media(array_map(fn($g) => $g["reparti"][$r]["n_reale"] ?? null, $ok)) ?? 0;
        $rep[$r]["punti_persi"] = round(($rep[$r]["delta_teorico_fv"] ?? 0) * $slot * $n, 2);
    }
    $peggiore = null; $max = -INF;
    foreach ($rep as $r => $v) if (($v["punti_persi"] ?? 0) > $max) { $max = $v["punti_persi"]; $peggiore = $r; }
    $out["reparti"] = ["per_reparto" => $rep, "reparto_peggiore" => $peggiore];

    // ── 1.4 Percentili e matrice scelte x esito ──
    $matrice = [];
    foreach (["alta", "media", "bassa"] as $f) $matrice[$f] = ["V" => 0, "N" => 0, "P" => 0];
    foreach ($ok as $g) {
        $f = fs_fascia_scelte($g["pct_scelte"]);
        if ($f !== null && isset($matrice[$f][$g["segno"]])) $matrice[$f][$g["segno"]]++;
    }
    $q = [
        "vittoria_meritata"   => $matrice["alta"]["V"],
        "vittoria_in_linea"   => $matrice["media"]["V"],
        "vittoria_fortunata"  => $matrice["bassa"]["V"],
        "pareggio"            => $matrice["alta"]["N"] + $matrice["media"]["N"] + $matrice["bassa"]["N"],
        "sconfitta_sfortunata" => $matrice["alta"]["P"],
        "sconfitta_in_linea"  => $matrice["media"]["P"],
        "sconfitta_meritata"  => $matrice["bassa"]["P"],
    ];
    $vinc = fs_media(array_column($ok, "perc_v"));
    $pari = fs_media(array_column($ok, "perc_n"));
    $perd = fs_media(array_column($ok, "perc_p"));
    $vReali = count(array_filter($ok, fn($g) => $g["segno"] === "V"));
    $nReali = count(array_filter($ok, fn($g) => $g["segno"] === "N"));
    $pReali = count(array_filter($ok, fn($g) => $g["segno"] === "P"));
    $out["percentile"] = [
        "scelte_medio" => fs_arr(fs_media(array_column($ok, "pct_scelte")), 1),
        "punteggio_medio" => fs_arr(fs_media(array_column($ok, "pct_punteggio")), 1),
        "lega_medio"   => fs_arr(fs_media(array_column($ok, "pct_lega")), 1),
        "matrice" => $matrice, "quadranti" => $q,
        "formazioni_possibili" => [
            "vincenti_pct" => fs_arr($vinc, 1), "pareggianti_pct" => fs_arr($pari, 1), "perdenti_pct" => fs_arr($perd, 1),
            "reali_vittorie_pct" => fs_pct($vReali, $n), "reali_pareggi_pct" => fs_pct($nReali, $n), "reali_sconfitte_pct" => fs_pct($pReali, $n),
        ],
        "soglie" => ["alta" => FS_PCT_ALTA, "bassa" => FS_PCT_BASSA],
        "per_giornata" => array_map(fn($g) => [
            "giornata" => $g["giornata"], "scelte" => $g["pct_scelte"], "lega" => $g["pct_lega"],
            "segno" => $g["segno"], "avversario" => $g["avversario"] ?? null,
            "perc_v" => $g["perc_v"], "perc_n" => $g["perc_n"], "perc_p" => $g["perc_p"],
            "fascia" => fs_fascia_scelte($g["pct_scelte"]),
        ], $ok),
    ];

    // ── 1.5 Verdetto ──
    $scarto = 0.0; $varTot = 0.0; $nAtt = 0; $attesi = 0.0; $reali = 0;
    foreach ($ok as $g) {
        if ($g["attesi"] === null) continue;
        $scarto += $g["punti"] - $g["attesi"];
        $attesi += $g["attesi"]; $reali += $g["punti"];
        $varTot += $g["var"] ?? 1.0;
        $nAtt++;
    }
    $z = ($nAtt > 0 && $varTot > 0) ? $scarto / sqrt($varTot) : null;
    $eff = $out["fantapunteggio"]["efficienza"];
    $pc = $out["percentile"]["scelte_medio"];
    $qualita = fs_fascia_scelte($pc);
    $liv = fs_livello($z);
    $testoQ = ["alta" => "scelte di buon livello", "media" => "scelte nella media", "bassa" => "scelte deboli"][$qualita] ?? "scelte";
    $mot = "Hai ottenuto " . ($eff !== null ? "il $eff% del fantapunteggio massimo possibile" : "n/d")
         . " ($testoQ, percentile medio " . ($pc ?? "–") . "). ";
    if ($z !== null) {
        $mot .= sprintf("Con il fantapunteggio realizzato avresti dovuto fare %.1f punti, ne hai fatti %d (%+.1f). ", $attesi, $reali, $scarto);
    }
    $mot .= $q["sconfitta_sfortunata"] . " sconfitte con scelte alte (sfortunate) e " . $q["vittoria_fortunata"] . " vittorie con scelte basse (fortunate).";
    $out["verdetto"] = $liv + [
        "z" => fs_arr($z, 2), "scarto_punti" => round($scarto, 2), "punti_attesi" => round($attesi, 2),
        "punti_reali" => $reali, "qualita_scelte" => $qualita, "efficienza" => $eff,
        "motivazione" => $mot,
        "per_giornata" => array_map(fn($g) => [
            "giornata" => $g["giornata"], "scarto" => $g["attesi"] === null ? null : round($g["punti"] - $g["attesi"], 2),
        ], $ok),
    ];
    return $out;
}

// ════════════════════════════════════════════════════════════
// 2. MERCATO — indice di rendimento e giocatori in tribuna
//
// Indice di rendimento (per giocatore):
//   bonus      somma di (fantavoto - voto) nelle giornate chiuse in cui il giocatore era in
//              rosa E ha ricevuto un voto (bonus/malus delle regole di stagione)
//   atteso     crediti x giornate in rosa x m(ruolo), con m(ruolo) = MEDIANA di lega, per
//              ruolo, del rapporto bonus / (crediti x giornate in rosa) dei giocatori in
//              rosa. La mediana per ruolo rende confrontabili portieri (bonus netto spesso
//              negativo: gol subiti) e attaccanti.
//   scarto     bonus - atteso, in punti bonus: > 0 rendimento positivo, < 0 negativo.
//   NOTA: con una mediana vicina a zero (o negativa) il rapporto bonus/atteso non è
//   definito, quindi l'indice è lo scarto in punti e non un quoziente.
// Prezzi: NEW_GIOCATORI.crediti per chi è in rosa; per i giocatori ceduti dalla squadra, i
// crediti recuperati registrati dal mercato (NEW_MERCATO_TRANSAZIONI). Senza prezzo il
// giocatore non entra nell'indice.
// ════════════════════════════════════════════════════════════

const FS_TOLLERANZA_SCARTO = 0.25;   // punti bonus entro cui il rendimento è "neutro"

/** Statistiche di Serie A di un insieme di giocatori nelle giornate indicate: g => id => riga. */
function fs_stat_serie_a(int $stagione, array $giornate, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map("intval", $ids), fn($i) => $i > 0)));
    if (!$ids || !$giornate) return [];
    $out = [];
    $gl = implode(",", array_map("intval", $giornate));
    foreach (array_chunk($ids, 400) as $blocco) {
        foreach (query_all("SELECT giornata, id_giocatore, voto, sv, gf, gs, rp, rs, rf, au, amm, esp, ass
                            FROM NEW_VOTI_SERIE_A
                            WHERE stagione = $stagione AND giornata IN ($gl) AND id_giocatore IN (" . implode(",", $blocco) . ")") as $r) {
            $out[(int) $r["giornata"]][(int) $r["id_giocatore"]] = $r;
        }
    }
    return $out;
}

/** Il giocatore ha un voto utilizzabile in quella giornata? */
function fs_ha_voto(?array $riga): bool
{
    return $riga !== null && $riga["sv"] !== "Y" && $riga["voto"] !== null;
}

/**
 * Bonus netto e presenze di un giocatore nelle giornate in cui era in rosa.
 * @param array $periodi periodi [da, a] in rosa della squadra
 * @return array [g_rosa, presenze, bonus]
 */
function fs_bonus_giocatore(array $periodi, array $giornate, int $id, array $stat, array $bonusCfg): array
{
    $gRosa = 0; $pres = 0; $bonus = 0.0;
    foreach ($giornate as $g) {
        if (!rs_in_rosa($periodi, $g)) continue;
        $gRosa++;
        $r = $stat[$g][$id] ?? null;
        if (!fs_ha_voto($r)) continue;
        $pres++;
        $s = [
            "voto" => (float) $r["voto"], "sv" => false,
            "gf" => (int) $r["gf"], "gs" => (int) $r["gs"], "rp" => (int) $r["rp"], "rf" => (int) $r["rf"],
            "rs" => (int) $r["rs"], "au" => (int) $r["au"], "amm" => (int) $r["amm"], "esp" => (int) $r["esp"], "ass" => (int) $r["ass"],
        ];
        $bonus += CalcolatoreVoti::puntiGiocatore($s, $bonusCfg) - (float) $r["voto"];
    }
    return [$gRosa, $pres, round($bonus, 2)];
}

/** Mediana per ruolo di bonus / (crediti x giornate in rosa) sulle voci di baseline. */
function fs_mediane_ruolo(array $baseline): array
{
    $per = [1 => [], 2 => [], 3 => [], 4 => []];
    foreach ($baseline as $e) {
        if ($e["crediti"] > 0 && $e["g_rosa"] > 0 && isset($per[$e["ruolo"]])) {
            $per[$e["ruolo"]][] = $e["bonus"] / ($e["crediti"] * $e["g_rosa"]);
        }
    }
    return array_map(fn($v) => fs_mediana($v) ?? 0.0, $per);
}

function fs_applica_atteso(array $e, array $mediane): array
{
    $m = $mediane[$e["ruolo"]] ?? 0.0;
    $atteso = $e["crediti"] * $e["g_rosa"] * $m;
    $scarto = $e["bonus"] - $atteso;
    $e["atteso"] = round($atteso, 2);
    $e["scarto"] = round($scarto, 2);
    $e["classe"] = $scarto > FS_TOLLERANZA_SCARTO ? "positivo" : ($scarto < -FS_TOLLERANZA_SCARTO ? "negativo" : "neutro");
    return $e;
}

/** Sintesi per un insieme di voci con scarto (squadra o ruolo). */
function fs_sintesi_voci(array $voci): array
{
    $cr = array_sum(array_column($voci, "crediti"));
    $neg = array_filter($voci, fn($e) => $e["classe"] === "negativo");
    $sc = array_sum(array_column($voci, "scarto"));
    return [
        "giocatori" => count($voci), "crediti" => $cr,
        "positivi" => count(array_filter($voci, fn($e) => $e["classe"] === "positivo")),
        "neutri"   => count(array_filter($voci, fn($e) => $e["classe"] === "neutro")),
        "negativi" => count($neg),
        "crediti_negativi" => array_sum(array_column($neg, "crediti")),
        "crediti_negativi_pct" => fs_pct((float) array_sum(array_column($neg, "crediti")), (float) $cr),
        "bonus" => round(array_sum(array_column($voci, "bonus")), 2),
        "atteso" => round(array_sum(array_column($voci, "atteso")), 2),
        "scarto" => round($sc, 2),
        "scarto_per_10_crediti" => $cr > 0 ? round($sc / $cr * 10, 2) : null,
    ];
}

function fs_mercato(int $stagione, int $idSquadra): array
{
    @set_time_limit(60);
    $ctx = fs_contesto($stagione);
    if (!isset($ctx["squadre"][$idSquadra])) throw new RuntimeException("Squadra non trovata");
    $cfg = am_config($stagione);
    if ($cfg === null) return ["disponibile" => false, "motivo" => "Regole di calcolo non configurate per la stagione $stagione."];
    $giornate = $ctx["giornate"];
    if (!$giornate) return ["disponibile" => false, "motivo" => "Nessuna giornata di campionato chiusa."];
    $bonusCfg = $cfg["calc"]["bonus"];

    // Rose per giornata di tutte le squadre e prezzi
    $periodi = [];
    $ids = [];
    foreach ($ctx["squadre"] as $id => $_) {
        $periodi[$id] = rs_rosa_squadra($stagione, $id);
        foreach ($periodi[$id] as $idg => $__) $ids[$idg] = true;
    }
    $correnti = [];
    foreach (query_all("SELECT id, descrizione, squadra, ruolo, crediti FROM NEW_GIOCATORI WHERE stagione = $stagione AND squadra > 0") as $r) {
        $correnti[(int) $r["id"]] = ["nome" => $r["descrizione"], "squadra" => (int) $r["squadra"], "ruolo" => (int) $r["ruolo"], "crediti" => (int) $r["crediti"]];
        $ids[(int) $r["id"]] = true;
    }
    $cedutiMiei = [];
    try {
        foreach (query_all("SELECT id_giocatore_ceduto AS id, crediti_recuperati AS cr FROM NEW_MERCATO_TRANSAZIONI
                            WHERE stagione = $stagione AND id_squadra = $idSquadra AND id_giocatore_ceduto IS NOT NULL") as $r) {
            $cedutiMiei[(int) $r["id"]] = (int) $r["cr"];
        }
    } catch (Throwable $e) { /* mercato non configurato: nessuna cessione */ }

    $ids = array_keys($ids);
    $stat = fs_stat_serie_a($stagione, $giornate, $ids);
    $giornateConVoti = array_values(array_filter($giornate, fn($g) => !empty($stat[$g])));
    if (!$giornateConVoti) return ["disponibile" => false, "motivo" => "Voti Serie A non disponibili per le giornate chiuse."];
    $anag = am_anagrafica($stagione, $ids);

    // Baseline di lega: giocatori attualmente in rosa con prezzo
    $voci = [];   // per squadra: id => voce
    foreach ($correnti as $idg => $c) {
        if ($c["crediti"] <= 0) continue;
        $per = $periodi[$c["squadra"]][$idg] ?? [[1, null]];
        [$gr, $pr, $bn] = fs_bonus_giocatore($per, $giornateConVoti, $idg, $stat, $bonusCfg);
        $voci[$c["squadra"]][$idg] = [
            "id" => $idg, "nome" => $c["nome"], "ruolo" => $c["ruolo"], "crediti" => $c["crediti"],
            "g_rosa" => $gr, "presenze" => $pr, "bonus" => $bn, "attuale" => true,
        ];
    }
    $baseline = [];
    foreach ($voci as $v) foreach ($v as $e) $baseline[] = $e;
    $mediane = fs_mediane_ruolo($baseline);

    // Classifica di lega (solo giocatori attuali, confrontabile tra squadre)
    $lega = [];
    foreach ($ctx["squadre"] as $id => $s) {
        $vv = array_map(fn($e) => fs_applica_atteso($e, $mediane), array_values($voci[$id] ?? []));
        $sin = fs_sintesi_voci($vv);
        $lega[] = ["id_squadra" => $id, "squadra" => $s["nome"], "crediti" => $sin["crediti"], "scarto" => $sin["scarto"], "per10" => $sin["scarto_per_10_crediti"]];
    }
    usort($lega, fn($a, $b) => ($b["per10"] ?? -INF) <=> ($a["per10"] ?? -INF));
    $posizione = null;
    foreach ($lega as $i => $l) if ($l["id_squadra"] === $idSquadra) $posizione = $i + 1;

    // Giocatori della squadra (attuali e ceduti con prezzo noto)
    $miei = [];
    foreach ($periodi[$idSquadra] as $idg => $per) {
        $prezzo = null;
        if (isset($correnti[$idg]) && $correnti[$idg]["squadra"] === $idSquadra) $prezzo = $correnti[$idg]["crediti"];
        elseif (isset($cedutiMiei[$idg])) $prezzo = $cedutiMiei[$idg];
        if ($prezzo === null || $prezzo <= 0) continue;
        [$gr, $pr, $bn] = fs_bonus_giocatore($per, $giornateConVoti, $idg, $stat, $bonusCfg);
        if ($gr === 0) continue;
        $miei[] = fs_applica_atteso([
            "id" => $idg, "nome" => $anag[$idg]["nome"] ?? "Giocatore $idg", "ruolo" => $anag[$idg]["ruolo"] ?? 0,
            "crediti" => $prezzo, "g_rosa" => $gr, "presenze" => $pr, "bonus" => $bn,
            "attuale" => isset($correnti[$idg]) && $correnti[$idg]["squadra"] === $idSquadra,
        ], $mediane);
    }
    usort($miei, fn($a, $b) => $b["scarto"] <=> $a["scarto"]);

    // Per ruolo, con incidenza sul budget
    $totCr = max(1, array_sum(array_column($miei, "crediti")));
    $quotaLega = [1 => [], 2 => [], 3 => [], 4 => []];
    foreach ($voci as $idSq => $vv) {
        $tot = max(1, array_sum(array_column($vv, "crediti")));
        foreach ([1, 2, 3, 4] as $r) {
            $quotaLega[$r][] = array_sum(array_map(fn($e) => $e["ruolo"] === $r ? $e["crediti"] : 0, $vv)) / $tot * 100;
        }
    }
    $perRuolo = [];
    foreach ([1 => "P", 2 => "D", 3 => "C", 4 => "A"] as $r => $nome) {
        $vv = array_values(array_filter($miei, fn($e) => $e["ruolo"] === $r));
        $sin = fs_sintesi_voci($vv);
        $perRuolo[$nome] = $sin + [
            "quota_budget_pct" => round($sin["crediti"] / $totCr * 100, 1),
            "quota_lega_pct" => fs_arr(fs_media($quotaLega[$r]), 1),
            "mediana_lega" => round($mediane[$r] ?? 0, 4),
            "peso_scarto_pct" => null,
        ];
    }
    $scartoNeg = array_sum(array_map(fn($p) => min(0, $p["scarto"]), $perRuolo));
    foreach ($perRuolo as $k => $p) {
        $perRuolo[$k]["peso_scarto_pct"] = ($scartoNeg < 0 && $p["scarto"] < 0) ? round($p["scarto"] / $scartoNeg * 100, 1) : 0.0;
    }

    $sintesi = fs_sintesi_voci($miei);
    $tribuna = fs_tribuna($stagione, $idSquadra, $ctx, $periodi, $stat, $anag, $giornateConVoti, $correnti, $cedutiMiei);

    return [
        "disponibile" => true,
        "giornate" => count($giornateConVoti),
        "sintesi" => $sintesi + ["posizione_lega" => $posizione, "squadre" => count($lega)],
        "per_ruolo" => $perRuolo,
        "migliori" => array_slice(array_values(array_filter($miei, fn($e) => $e["scarto"] > 0)), 0, 5),
        "peggiori" => array_slice(array_reverse(array_values(array_filter($miei, fn($e) => $e["scarto"] < 0))), 0, 5),
        "giocatori" => $miei,
        "lega" => $lega,
        "tribuna" => $tribuna,
        "nota" => "Indice = bonus netti prodotti in rosa meno quelli attesi dai crediti spesi (mediana di lega per ruolo). Prezzi: crediti della rosa e crediti recuperati per i ceduti.",
    ];
}

/**
 * Giocatori in tribuna: in rosa alla giornata ma senza voto utilizzabile (non entrati, non
 * convocati, infortunati, squalificati oppure entrati senza voto: i dati non distinguono
 * infortunio, squalifica e scelta tecnica). Confronto con la media delle altre squadre.
 */
function fs_tribuna(int $stagione, int $idSquadra, array $ctx, array $periodi, array $stat,
                    array $anag, array $giornate, array $correnti, array $cedutiMiei): array
{
    // Titolari schierati senza voto (formazione inserita, nessun voto): sostituiti da panchina/riserva d'ufficio
    $titolari = [];
    foreach (query_all("SELECT GIORNATA AS g, ID_GIOCATORE AS id FROM NEW_FORMAZIONI
                        WHERE STAGIONE = $stagione AND ID_SQUADRA = $idSquadra AND MAGLIA BETWEEN 1 AND 11") as $r) {
        $titolari[(int) $r["g"]][] = (int) $r["id"];
    }

    $perGiornata = []; $perGiocatore = [];
    $sommaRosa = 0; $sommaTrib = 0; $sommaDorm = 0.0; $sommaCr = 0.0;
    $perRuolo = ["P" => 0, "D" => 0, "C" => 0, "A" => 0];
    $nomeRuolo = [1 => "P", 2 => "D", 3 => "C", 4 => "A"];
    foreach ($giornate as $g) {
        $rosa = 0; $trib = 0; $assenti = 0; $sv = 0; $dorm = 0.0; $crRosa = 0.0; $ruoli = ["P" => 0, "D" => 0, "C" => 0, "A" => 0];
        foreach ($periodi[$idSquadra] as $idg => $per) {
            if (!rs_in_rosa($per, $g)) continue;
            $rosa++;
            $prezzo = (isset($correnti[$idg]) && $correnti[$idg]["squadra"] === $idSquadra) ? $correnti[$idg]["crediti"] : ($cedutiMiei[$idg] ?? 0);
            $crRosa += $prezzo;
            $riga = $stat[$g][$idg] ?? null;
            if (fs_ha_voto($riga)) continue;
            $trib++;
            if ($riga === null) $assenti++; else $sv++;
            $dorm += $prezzo;
            $nr = $nomeRuolo[$anag[$idg]["ruolo"] ?? 0] ?? null;
            if ($nr) $ruoli[$nr]++;
            if (!isset($perGiocatore[$idg])) {
                $perGiocatore[$idg] = ["id" => $idg, "nome" => $anag[$idg]["nome"] ?? "Giocatore $idg",
                                       "ruolo" => $anag[$idg]["ruolo"] ?? 0, "crediti" => $prezzo, "tribuna" => 0, "in_rosa" => 0];
            }
            $perGiocatore[$idg]["tribuna"]++;
        }
        foreach ($periodi[$idSquadra] as $idg => $per) {
            if (rs_in_rosa($per, $g) && isset($perGiocatore[$idg])) $perGiocatore[$idg]["in_rosa"]++;
        }
        $titSV = 0;
        foreach ($titolari[$g] ?? [] as $idg) if (!fs_ha_voto($stat[$g][$idg] ?? null)) $titSV++;

        // Media delle altre squadre nella stessa giornata
        $altri = [];
        foreach ($ctx["squadre"] as $idSq => $_) {
            if ($idSq === $idSquadra) continue;
            $r = 0; $t = 0;
            foreach ($periodi[$idSq] as $idg => $per) {
                if (!rs_in_rosa($per, $g)) continue;
                $r++;
                if (!fs_ha_voto($stat[$g][$idg] ?? null)) $t++;
            }
            if ($r > 0) $altri[] = $t;
        }
        $perGiornata[] = [
            "giornata" => $g, "in_rosa" => $rosa, "tribuna" => $trib, "non_in_distinta" => $assenti, "senza_voto" => $sv,
            "perc" => fs_pct($trib, max(1, $rosa)), "crediti_dormienti" => round($dorm, 0),
            "per_ruolo" => $ruoli, "titolari_senza_voto" => $titSV,
            "lega_media" => fs_arr(fs_media($altri), 2),
        ];
        $sommaRosa += $rosa; $sommaTrib += $trib; $sommaDorm += $dorm; $sommaCr += $crRosa;
        foreach ($ruoli as $k => $v) $perRuolo[$k] += $v;
    }
    $n = max(1, count($perGiornata));
    $gioc = array_values($perGiocatore);
    foreach ($gioc as &$p) $p["perc"] = fs_pct($p["tribuna"], max(1, $p["in_rosa"]));
    unset($p);
    usort($gioc, fn($a, $b) => ($b["tribuna"] * max(1, $b["crediti"])) <=> ($a["tribuna"] * max(1, $a["crediti"])));

    return [
        "media_tribuna" => round($sommaTrib / $n, 2),
        "media_lega" => fs_arr(fs_media(array_column($perGiornata, "lega_media")), 2),
        "perc_rosa" => fs_pct($sommaTrib, max(1, $sommaRosa)),
        "crediti_dormienti_medi" => round($sommaDorm / $n, 1),
        "crediti_dormienti_pct" => fs_pct($sommaDorm, max(1.0, $sommaCr)),
        "titolari_senza_voto_medi" => round(array_sum(array_column($perGiornata, "titolari_senza_voto")) / $n, 2),
        "per_ruolo_medio" => array_map(fn($v) => round($v / $n, 2), $perRuolo),
        "giocatori" => array_slice($gioc, 0, 8),
        "per_giornata" => $perGiornata,
        "nota" => "Senza voto = in rosa ma non entrato in campo (o entrato senza voto): i dati non distinguono infortunio, squalifica e scelta tecnica.",
    ];
}

// ════════════════════════════════════════════════════════════
// 3. AVVERSARI DI GIORNATA — catalogo eventi rari e scarti minimi
//
// CATALOGO EVENTI (da popolare: basta aggiungere una voce con fs_def_evento)
//   Ogni evento è definito su UNA presenza (giocatore schierato in una giornata) da:
//     ruoli      ruoli a cui si applica (null = tutti)
//     cond       condizione che lo rende vero
//     impatto    punti che l'evento vale per la squadra del giocatore (regole di stagione)
//   Rarità = frequenza empirica nella lega: occorrenze / presenze dei ruoli interessati,
//   su tutti i giocatori schierati nelle giornate chiuse. Un evento è "raro" se la sua
//   frequenza è <= soglia (default 10%, parametro).
//   L'effetto sulla squadra analizzata è: +impatto per gli eventi dei propri giocatori,
//   -impatto per quelli dei giocatori dell'avversario di giornata.
// ════════════════════════════════════════════════════════════

const FS_SOGLIA_RARITA_DEFAULT = 0.10;
const FS_DIGIUNO_MIN = 5;            // presenze consecutive senza gol per "attaccante a digiuno"
const FS_MIN_PRESENZE_TASSO = 30;    // sotto questo numero di presenze la frequenza non è affidabile

function fs_def_evento(string $key, string $label, string $gruppo, ?array $ruoli,
                       callable $cond, callable $impatto, string $descr = ""): array
{
    return ["key" => $key, "label" => $label, "gruppo" => $gruppo, "ruoli" => $ruoli,
            "cond" => $cond, "impatto" => $impatto, "descr" => $descr];
}

/**
 * Catalogo degli eventi. $b = bonus/malus di stagione (codice => valore), $lega = dati empirici di lega
 * (gs_medio_p = gol subiti medi per portiere schierato).
 */
function fs_catalogo_eventi(array $b, array $lega): array
{
    $v = fn(string $k) => (float) ($b[$k] ?? 0);
    return [
        fs_def_evento("P_CLEAN", "Portiere imbattuto", "Portiere", [1],
            fn($p) => $p["gs"] === 0,
            fn($p) => -$v("GOL_SUBITO") * (float) ($lega["gs_medio_p"] ?? 1.0),
            "Nessun gol subito: vale il malus evitato di un numero medio di gol subiti"),
        fs_def_evento("P_RIG_PARATO", "Rigore parato", "Portiere", [1],
            fn($p) => $p["rp"] >= 1, fn($p) => $v("RIGORE_PARATO") * $p["rp"]),
        fs_def_evento("P_PIOGGIA", "Portiere con 3 o più gol subiti", "Portiere", [1],
            fn($p) => $p["gs"] >= 3, fn($p) => $v("GOL_SUBITO") * $p["gs"]),
        fs_def_evento("D_GOL", "Difensore a segno", "Difesa", [2],
            fn($p) => $p["gf"] >= 1, fn($p) => $v("GOL_FATTO") * $p["gf"]),
        fs_def_evento("D_AMM", "Difensore ammonito", "Difesa", [2],
            fn($p) => $p["amm"] >= 1, fn($p) => $v("AMMONIZIONE") * $p["amm"]),
        fs_def_evento("C_GOL", "Centrocampista a segno", "Centrocampo", [3],
            fn($p) => $p["gf"] >= 1, fn($p) => $v("GOL_FATTO") * $p["gf"]),
        fs_def_evento("A_DIGIUNO", "Attaccante a digiuno da " . FS_DIGIUNO_MIN . "+ presenze che segna", "Attacco", [4],
            fn($p) => ($p["digiuno"] ?? 0) >= FS_DIGIUNO_MIN && $p["gf"] >= 1,
            fn($p) => $v("GOL_FATTO") * $p["gf"],
            "Presenze consecutive precedenti senza gol (con voto)"),
        fs_def_evento("A_DOPPIETTA", "Attaccante con doppietta o più", "Attacco", [4],
            fn($p) => $p["gf"] >= 2, fn($p) => $v("GOL_FATTO") * $p["gf"]),
        fs_def_evento("AUTOGOL", "Autogol", "Tutti i ruoli", null,
            fn($p) => $p["au"] >= 1, fn($p) => $v("AUTOGOL") * $p["au"]),
        fs_def_evento("ESPULSIONE", "Espulsione", "Tutti i ruoli", null,
            fn($p) => $p["esp"] >= 1, fn($p) => $v("ESPULSIONE") * $p["esp"]),
        fs_def_evento("RIG_SBAGLIATO", "Rigore sbagliato", "Tutti i ruoli", null,
            fn($p) => $p["rs"] >= 1, fn($p) => $v("RIGORE_SBAGLIATO") * $p["rs"]),
        fs_def_evento("RIG_REALIZZATO", "Rigore realizzato", "Tutti i ruoli", null,
            fn($p) => $p["rf"] >= 1, fn($p) => $v("RIGORE_REALIZZATO") * $p["rf"]),
    ];
}

/**
 * Presenze (giocatori schierati, riserve d'ufficio escluse) di tutta la lega nelle giornate
 * indicate, con le statistiche e la serie di "digiuno" (presenze consecutive senza gol, attaccanti).
 *
 * @return array [presenze (elenco), anagrafica]
 */
function fs_presenze_lega(int $stagione, array $giornate): array
{
    if (!$giornate) return [[], []];
    $gl = implode(",", array_map("intval", $giornate));
    $rows = query_all("SELECT v.giornata, v.id_squadra, v.id_giocatore, v.voto, v.totale,
                              COALESCE(a.gf, v.reti, 0) AS gf, COALESCE(a.gs, v.retis, 0) AS gs,
                              COALESCE(a.rp, 0) AS rp, COALESCE(a.rf, 0) AS rf, COALESCE(a.rs, 0) AS rs,
                              COALESCE(a.au, v.autogol, 0) AS au, COALESCE(a.amm, v.ammonizioni, 0) AS amm,
                              COALESCE(a.esp, v.espulsioni, 0) AS esp
                       FROM NEW_VOTI v
                       LEFT JOIN NEW_VOTI_SERIE_A a ON a.stagione = v.stagione AND a.giornata = v.giornata
                                                   AND a.id_giocatore = v.id_giocatore
                       WHERE v.stagione = $stagione AND v.giocata = 1 AND v.id_giocatore > 0 AND v.giornata IN ($gl)");
    $anag = am_anagrafica($stagione, array_map(fn($r) => (int) $r["id_giocatore"], $rows));

    // Serie di digiuno degli attaccanti: presenze con voto precedenti senza gol
    $att = array_keys(array_filter($anag, fn($a) => $a["ruolo"] === 4));
    $storia = [];
    if ($att) {
        foreach (query_all("SELECT id_giocatore, giornata, gf FROM NEW_VOTI_SERIE_A
                            WHERE stagione = $stagione AND giornata IN ($gl) AND sv <> 'Y' AND voto IS NOT NULL
                              AND id_giocatore IN (" . implode(",", array_map("intval", $att)) . ")
                            ORDER BY id_giocatore, giornata") as $r) {
            $storia[(int) $r["id_giocatore"]][] = [(int) $r["giornata"], (int) $r["gf"]];
        }
    }
    $digiuno = [];
    foreach ($storia as $id => $lista) {
        $serie = 0;
        foreach ($lista as [$g, $gf]) {
            $digiuno["$id:$g"] = $serie;
            $serie = $gf > 0 ? 0 : $serie + 1;
        }
    }

    $out = [];
    foreach ($rows as $r) {
        $id = (int) $r["id_giocatore"];
        if (!isset($anag[$id])) continue;
        $g = (int) $r["giornata"];
        $out[] = [
            "giornata" => $g, "id_squadra" => (int) $r["id_squadra"], "id" => $id, "ruolo" => $anag[$id]["ruolo"],
            "voto" => (float) $r["voto"], "gf" => (int) $r["gf"], "gs" => (int) $r["gs"], "rp" => (int) $r["rp"],
            "rf" => (int) $r["rf"], "rs" => (int) $r["rs"], "au" => (int) $r["au"], "amm" => (int) $r["amm"],
            "esp" => (int) $r["esp"], "digiuno" => $digiuno["$id:$g"] ?? 0,
        ];
    }
    return [$out, $anag];
}

/** Gol subiti medi per portiere schierato. */
function fs_gs_medio_portieri(array $presenze): float
{
    $gs = array_map(fn($p) => $p["gs"], array_filter($presenze, fn($p) => $p["ruolo"] === 1));
    return $gs ? array_sum($gs) / count($gs) : 1.0;
}

/** Frequenza empirica di ogni evento nella lega: key => [presenze, occorrenze, tasso]. */
function fs_tassi_eventi(array $catalogo, array $presenze): array
{
    $out = [];
    foreach ($catalogo as $e) {
        $pres = 0; $occ = 0;
        foreach ($presenze as $p) {
            if ($e["ruoli"] !== null && !in_array($p["ruolo"], $e["ruoli"], true)) continue;
            $pres++;
            if ($e["cond"]($p)) $occ++;
        }
        $out[$e["key"]] = ["presenze" => $pres, "occorrenze" => $occ, "tasso" => $pres > 0 ? $occ / $pres : null];
    }
    return $out;
}

function fs_evento_raro(array $tasso, float $soglia): bool
{
    return $tasso["tasso"] !== null && $tasso["presenze"] >= FS_MIN_PRESENZE_TASSO
        && $tasso["occorrenze"] > 0 && $tasso["tasso"] <= $soglia;
}

/**
 * Eventi rari di una giornata. $lato: "mia" (giocatori della squadra analizzata) oppure
 * "avversaria". Ritorna le istanze con l'effetto (in punti) sulla squadra analizzata.
 */
function fs_istanze_giornata(array $catalogo, array $tassi, float $soglia, array $presenzeSquadra, string $lato, array $nomi): array
{
    $out = [];
    foreach ($presenzeSquadra as $p) {
        foreach ($catalogo as $e) {
            if ($e["ruoli"] !== null && !in_array($p["ruolo"], $e["ruoli"], true)) continue;
            if (!fs_evento_raro($tassi[$e["key"]], $soglia) || !$e["cond"]($p)) continue;
            $imp = round((float) $e["impatto"]($p), 2);
            $out[] = [
                "evento" => $e["key"], "label" => $e["label"], "lato" => $lato,
                "id_giocatore" => $p["id"], "giocatore" => $nomi[$p["id"]]["nome"] ?? "Giocatore {$p["id"]}",
                "ruolo" => $p["ruolo"], "impatto" => $imp,
                "effetto" => $lato === "mia" ? $imp : -$imp,
            ];
        }
    }
    return $out;
}

/**
 * Sintesi degli eventi rari della stagione.
 * @param array $partite  elenco di ['giornata','ftotale','ftotale_a','segno','avversario','istanze'=>[...]]
 */
function fs_sintesi_eventi(array $partite, array $cfg): array
{
    $aFavore = 0; $contro = 0; $saldo = 0.0; $quadrati = 0.0; $decisivi = 0; $puntiEventi = 0;
    $perGiornata = [];
    foreach ($partite as $p) {
        $s = 0.0; $propri = 0.0; $avv = 0.0;
        foreach ($p["istanze"] as $i) {
            $s += $i["effetto"]; $quadrati += $i["impatto"] ** 2;
            if ($i["effetto"] > 0) $aFavore++; elseif ($i["effetto"] < 0) $contro++;
            if ($i["lato"] === "mia") $propri += $i["impatto"]; else $avv += $i["impatto"];
        }
        $saldo += $s;
        // Esito che si sarebbe avuto senza gli eventi rari (punteggio modello: gli stessi due totali meno gli eventi)
        $base = fs_segno_da_gol(...am_gol_partita($p["ftotale"], $p["ftotale_a"], $cfg));
        $cf   = fs_segno_da_gol(...am_gol_partita($p["ftotale"] - $propri, $p["ftotale_a"] - $avv, $cfg));
        $delta = fs_punti_segno($base) - fs_punti_segno($cf);
        if ($delta !== 0) $decisivi++;
        $puntiEventi += $delta;
        $perGiornata[] = [
            "giornata" => $p["giornata"], "avversario" => $p["avversario"], "saldo" => round($s, 2),
            "eventi" => count($p["istanze"]), "esito_senza" => $cf, "esito" => $base, "decisivo" => $delta !== 0,
            "punti_da_eventi" => $delta,
        ];
    }
    $anomale = array_values(array_filter($perGiornata, fn($g) => $g["eventi"] > 0));
    usort($anomale, fn($a, $b) => abs($b["saldo"]) <=> abs($a["saldo"]));
    $z = $quadrati > 0 ? $saldo / sqrt($quadrati) : null;
    return [
        "a_favore" => $aFavore, "contro" => $contro, "saldo_punti" => round($saldo, 2),
        "partite_decise" => $decisivi, "punti_classifica_da_eventi" => $puntiEventi,
        "giornate_anomale" => array_slice($anomale, 0, 5),
        "per_giornata" => $perGiornata,
        "verdetto" => fs_livello($z) + ["z" => fs_arr($z, 2)],
    ];
}

// ── Scarti minimi ────────────────────────────────────────────

const FS_SOGLIE_SCARTO = [0.5, 1.0, 1.5, 2.0];
const FS_SHIFT_PUNTI = 1.0;          // variazione di fantapunteggio con cui si prova a "ribaltare" l'esito

/** Segno V/N/P della squadra A contro B ai punteggi dati (fasce + regole correttive). */
function fs_esito_punteggi(float $a, float $b, array $cfg): string
{
    [$ga, $gb] = am_gol_partita($a, $b, $cfg);
    return fs_segno_da_gol($ga, $gb);
}

/** Soglie di punteggio (inizio di ogni fascia gol) della stagione. */
function fs_soglie_gol(array $fasce): array
{
    $t = [];
    foreach ($fasce as $f) if (($f["da"] ?? null) !== null) $t[] = (float) $f["da"];
    sort($t);
    return $t;
}

function fs_vicino_soglia(float $x, array $soglie, float $raggio): bool
{
    foreach ($soglie as $t) if (abs($x - $t) <= $raggio + 1e-9) return true;
    return false;
}

/**
 * @param array $mie    partite della squadra: ['giornata','ftotale','ftotale_a','punti','segno','avversario']
 * @param array $lega   una riga per partita di tutta la lega: ['ftotale','ftotale_a','segno']
 */
function fs_scarti_minimi(array $mie, array $lega, array $cfg): array
{
    $fasce = [];
    foreach ($mie as $p) {
        $d = abs($p["ftotale"] - $p["ftotale_a"]);
        foreach (FS_SOGLIE_SCARTO as $s) {
            if ($d <= $s + 1e-9) {
                $fasce[(string) $s]["n"] = ($fasce[(string) $s]["n"] ?? 0) + 1;
                $fasce[(string) $s][$p["segno"]] = ($fasce[(string) $s][$p["segno"]] ?? 0) + 1;
                $fasce[(string) $s]["punti"] = ($fasce[(string) $s]["punti"] ?? 0) + $p["punti"];
            }
        }
    }
    $righe = [];
    foreach (FS_SOGLIE_SCARTO as $s) {
        $k = (string) $s;
        $nL = 0; $pareggi = 0;
        foreach ($lega as $m) {
            if (abs($m["ftotale"] - $m["ftotale_a"]) <= $s + 1e-9) { $nL++; if ($m["segno"] === "N") $pareggi++; }
        }
        // Punti attesi di una squadra in una partita così: 1,5 senza pareggi; con pareggi (1 punto a testa) 1,5 - 0,5 x quota
        $quota = $nL >= 3 ? $pareggi / $nL : 0.0;
        $atteso = 1.5 - 0.5 * $quota;
        $n = $fasce[$k]["n"] ?? 0;
        $v = $fasce[$k]["V"] ?? 0; $nn = $fasce[$k]["N"] ?? 0; $pp = $fasce[$k]["P"] ?? 0;
        $punti = $fasce[$k]["punti"] ?? 0;
        $righe[] = [
            "soglia" => $s, "partite" => $n, "vinte" => $v, "pareggiate" => $nn, "perse" => $pp,
            "vinte_pct" => ($v + $pp) > 0 ? round($v / ($v + $pp) * 100, 1) : null,       // sulle sole partite non pari
            "punti" => $punti, "punti_attesi" => round($atteso * $n, 2),
            "scarto_punti" => round($punti - $atteso * $n, 2),
            "partite_lega" => $nL, "pareggi_lega_pct" => $nL ? round($quota * 100, 1) : null,
        ];
    }

    // Sensibilità del risultato a +-1 fantapunto (copre anche le fasce gol e le regole a/b/c)
    $soglie = fs_soglie_gol($cfg["fasce"]);
    $guad = 0.0; $pers = 0.0; $nVicine = 0; $nSensibili = 0; $nScost = 0; $dett = [];
    foreach ($mie as $p) {
        $s = $p["ftotale"]; $o = $p["ftotale_a"];
        $base = fs_esito_punteggi($s, $o, $cfg);
        if ($base !== $p["segno"]) $nScost++;
        $b = fs_punti_segno($base);
        $gain = max(0, $b - fs_punti_segno(fs_esito_punteggi($s - FS_SHIFT_PUNTI, $o, $cfg)),
                        $b - fs_punti_segno(fs_esito_punteggi($s, $o + FS_SHIFT_PUNTI, $cfg)));
        $loss = max(0, fs_punti_segno(fs_esito_punteggi($s + FS_SHIFT_PUNTI, $o, $cfg)) - $b,
                        fs_punti_segno(fs_esito_punteggi($s, $o - FS_SHIFT_PUNTI, $cfg)) - $b);
        $vicina = fs_vicino_soglia($s, $soglie, FS_SHIFT_PUNTI) || fs_vicino_soglia($o, $soglie, FS_SHIFT_PUNTI);
        if ($vicina) $nVicine++;
        if ($gain > 0 || $loss > 0) {
            $nSensibili++;
            $dett[] = ["giornata" => $p["giornata"], "avversario" => $p["avversario"], "ftotale" => $s, "ftotale_a" => $o,
                       "segno" => $p["segno"], "guadagnati" => $gain, "persi" => $loss];
        }
        $guad += $gain; $pers += $loss;
    }
    $saldo = $guad - $pers;
    $z = $nSensibili > 0 ? $saldo / (1.5 * sqrt($nSensibili)) : ($mie ? 0.0 : null);
    return [
        "per_scarto" => $righe,
        "soglie_gol" => $soglie,
        "sensibilita" => [
            "shift" => FS_SHIFT_PUNTI, "partite_vicine_soglia" => $nVicine, "partite_sensibili" => $nSensibili,
            "punti_guadagnati" => $guad, "punti_persi" => $pers, "saldo_punti" => $saldo,
            "dettaglio" => $dett, "scostamento_modello" => $nScost,
        ],
        "verdetto" => fs_livello($z) + ["z" => fs_arr($z, 2)],
    ];
}

function fs_avversari(int $stagione, int $idSquadra, float $soglia = FS_SOGLIA_RARITA_DEFAULT): array
{
    @set_time_limit(60);
    $soglia = max(0.01, min(0.5, $soglia));
    $ctx = fs_contesto($stagione);
    if (!isset($ctx["squadre"][$idSquadra])) throw new RuntimeException("Squadra non trovata");
    $cfg = am_config($stagione);
    if ($cfg === null) return ["disponibile" => false, "motivo" => "Regole di calcolo non configurate per la stagione $stagione."];

    $mie = [];
    foreach ($ctx["risultati"] as $g => $righe) if (isset($righe[$idSquadra])) $mie[] = $g;
    if (!$mie) return ["disponibile" => false, "motivo" => "Nessuna giornata di campionato chiusa."];

    // Partite: della squadra e di tutta la lega (una riga per partita)
    $partite = []; $lega = [];
    foreach ($ctx["risultati"] as $g => $righe) {
        foreach ($righe as $id => $r) {
            if ($id < (int) $r["id_squadra_a"]) {
                $lega[] = ["ftotale" => (float) $r["ftotale"], "ftotale_a" => (float) $r["ftotale_a"], "segno" => $r["segno"]];
            }
            if ($id !== $idSquadra) continue;
            $partite[$g] = [
                "giornata" => $g, "id_avv" => (int) $r["id_squadra_a"],
                "avversario" => $ctx["squadre"][(int) $r["id_squadra_a"]]["nome"] ?? "#{$r["id_squadra_a"]}",
                "ftotale" => (float) $r["ftotale"], "ftotale_a" => (float) $r["ftotale_a"],
                "punti" => (int) $r["punti"], "segno" => $r["segno"],
            ];
        }
    }

    // Eventi rari
    [$presenze, $anag] = fs_presenze_lega($stagione, $ctx["giornate"]);
    $catalogo = fs_catalogo_eventi($cfg["calc"]["bonus"], ["gs_medio_p" => fs_gs_medio_portieri($presenze)]);
    $tassi = fs_tassi_eventi($catalogo, $presenze);
    $perSquadraGiornata = [];
    foreach ($presenze as $p) $perSquadraGiornata[$p["giornata"]][$p["id_squadra"]][] = $p;

    foreach ($partite as $g => &$p) {
        $p["istanze"] = array_merge(
            fs_istanze_giornata($catalogo, $tassi, $soglia, $perSquadraGiornata[$g][$idSquadra] ?? [], "mia", $anag),
            fs_istanze_giornata($catalogo, $tassi, $soglia, $perSquadraGiornata[$g][$p["id_avv"]] ?? [], "avversaria", $anag)
        );
    }
    unset($p);
    $partite = array_values($partite);
    $sint = fs_sintesi_eventi($partite, $cfg);

    $istanze = [];
    foreach ($partite as $p) foreach ($p["istanze"] as $i) $istanze[] = ["giornata" => $p["giornata"], "avversario" => $p["avversario"]] + $i;

    $cat = [];
    foreach ($catalogo as $e) {
        $t = $tassi[$e["key"]];
        $mieN = count(array_filter($istanze, fn($i) => $i["evento"] === $e["key"] && $i["lato"] === "mia"));
        $avvN = count(array_filter($istanze, fn($i) => $i["evento"] === $e["key"] && $i["lato"] === "avversaria"));
        $cat[] = [
            "key" => $e["key"], "label" => $e["label"], "gruppo" => $e["gruppo"], "descr" => $e["descr"],
            "ruoli" => $e["ruoli"], "presenze" => $t["presenze"], "occorrenze" => $t["occorrenze"],
            "tasso_pct" => $t["tasso"] === null ? null : round($t["tasso"] * 100, 2),
            "raro" => fs_evento_raro($t, $soglia),
            "miei" => $mieN, "avversari" => $avvN,
            "saldo_punti" => round(array_sum(array_map(fn($i) => $i["evento"] === $e["key"] ? $i["effetto"] : 0, $istanze)), 2),
        ];
    }

    return [
        "disponibile" => true,
        "soglia_rarita_pct" => round($soglia * 100, 1),
        "giornate" => count($partite),
        "eventi" => ["catalogo" => $cat, "istanze" => $istanze, "sintesi" => $sint],
        "scarti" => fs_scarti_minimi(array_values($partite), $lega, $cfg),
    ];
}

// ════════════════════════════════════════════════════════════
// 4. CALENDARIO GLOBALE
//
// Fortuna del calendario: STESSA misura della pagina "Fortuna del calendario"
// (fortuna_calendario(): permutazioni delle avversarie + Monte Carlo, stesso seme),
// quindi i numeri coincidono con quelli della pagina. In più:
//   - andamento cumulato all-play (punti reali - punti attesi giornata per giornata);
//   - forza degli avversari "in giornata": fantapunti dell'avversaria quando l'ha
//     incontrata rispetto alla sua media stagionale;
//   - calendario residuo: forza media (fantapunti medi di stagione) degli avversari che restano.
// ============================================================

/** Calendario non ancora giocato: g => elenco di [id casa, id ospite]. */
function fs_calendario_residuo(int $stagione, array $chiuse): array
{
    $per = [];
    foreach (query_all("SELECT giornata, posizione, squadra FROM NEW_CALENDARIO
                        WHERE stagione = $stagione ORDER BY giornata, posizione") as $r) {
        $g = (int) $r["giornata"];
        if (isset($chiuse[$g])) continue;
        $i = (int) (((int) $r["posizione"] - 1) / 2);
        $k = ((int) $r["posizione"] % 2 === 1) ? "h" : "a";
        $per[$g][$i][$k] = (int) $r["squadra"];
    }
    $out = [];
    foreach ($per as $g => $match) {
        foreach ($match as $m) if (isset($m["h"], $m["a"])) $out[$g][] = [$m["h"], $m["a"]];
    }
    ksort($out);
    return $out;
}

/** Deviazione standard campionaria. */
function fs_sd(array $x): float
{
    $n = count($x);
    if ($n < 2) return 0.0;
    $m = array_sum($x) / $n;
    $q = 0.0;
    foreach ($x as $v) $q += ($v - $m) ** 2;
    return sqrt($q / ($n - 1));
}

function fs_calendario(int $stagione, int $idSquadra): array
{
    global $conn;
    @set_time_limit(120);
    $ctx = fs_contesto($stagione);
    if (!isset($ctx["squadre"][$idSquadra])) throw new RuntimeException("Squadra non trovata");

    $f = fortuna_calendario($conn, $stagione);       // simulazioni di default, come la pagina dedicata
    if (empty($f["disponibile"])) return ["disponibile" => false, "motivo" => "Servono almeno 3 squadre con giornate chiuse."];
    $row = null;
    foreach ($f["squadre"] as $s) if ((int) $s["id_squadra"] === $idSquadra) $row = $s;
    if ($row === null) return ["disponibile" => false, "motivo" => "Almeno 2 partite giocate per misurare il calendario."];

    // Andamento cumulato (all-play) ----------------------------------------
    $cum = []; $cr = 0; $ca = 0.0;
    foreach ($row["dettaglio"] as $d) {
        $cr += $d["punti"];
        $ca += (float) ($d["punti_medi"] ?? 0);
        $cum[] = [
            "giornata" => (int) $d["giornata"], "avversario" => $ctx["squadre"][(int) $d["avversaria"]]["nome"] ?? "#{$d["avversaria"]}",
            "casa" => (bool) $d["casa"], "punti" => (int) $d["punti"], "attesi" => $d["punti_medi"],
            "vittorie_pct" => $d["vittorie_pct"],
            "cum_reali" => $cr, "cum_attesi" => round($ca, 2), "cum_scarto" => round($cr - $ca, 2),
        ];
    }

    // Forza degli avversari in giornata -------------------------------------
    $medie = fs_medie_fantapunti($ctx);
    $scost = [];     // fantapunti di ogni squadra rispetto alla propria media (per la dev. standard)
    $perSquadra = [];
    foreach ($ctx["risultati"] as $g => $righe) {
        foreach ($righe as $id => $r) {
            $opp = (int) $r["id_squadra_a"];
            if (!isset($medie[$opp], $medie[$id])) continue;
            $scost[] = (float) $r["ftotale"] - $medie[$id];
            $perSquadra[$id][] = (float) $r["ftotale_a"] - $medie[$opp];
        }
    }
    $sd = fs_sd($scost);
    $mediaDelta = [];
    foreach ($perSquadra as $id => $d) $mediaDelta[$id] = array_sum($d) / count($d);
    $dettForza = [];
    foreach ($ctx["risultati"] as $g => $righe) {
        $r = $righe[$idSquadra] ?? null;
        if (!$r) continue;
        $opp = (int) $r["id_squadra_a"];
        if (!isset($medie[$opp])) continue;
        $dettForza[] = [
            "giornata" => $g, "avversario" => $ctx["squadre"][$opp]["nome"] ?? "#$opp",
            "ftotale_a" => round((float) $r["ftotale_a"], 1), "media_avversaria" => round($medie[$opp], 2),
            "delta" => round((float) $r["ftotale_a"] - $medie[$opp], 2),
        ];
    }
    $nF = count($dettForza);
    $mioDelta = $nF ? array_sum(array_column($dettForza, "delta")) / $nF : null;
    $zForza = ($mioDelta !== null && $sd > 0) ? -$mioDelta / ($sd / sqrt($nF)) : null;
    arsort($mediaDelta);                                  // il delta più alto = avversari più forti = più sfortuna
    $posForza = array_search($idSquadra, array_keys($mediaDelta), true);
    $forza = [
        "giornate" => $nF,
        "delta_medio" => fs_arr($mioDelta, 2),
        "avversari_sopra_media" => count(array_filter($dettForza, fn($d) => $d["delta"] > 0)),
        "avversari_sotto_media" => count(array_filter($dettForza, fn($d) => $d["delta"] < 0)),
        "posizione_avversari_piu_in_forma" => $posForza === false ? null : $posForza + 1,
        "squadre" => count($mediaDelta),
        "dev_std_fantapunti" => round($sd, 2),
        "verdetto" => fs_livello($zForza) + ["z" => fs_arr($zForza, 2)],
        "per_giornata" => $dettForza,
    ];

    // Calendario residuo ------------------------------------------------------
    $residuo = ["disponibile" => false];
    $chiuse = array_flip($ctx["giornate"]);
    $cal = $ctx["storica"] ? [] : fs_calendario_residuo($stagione, $chiuse);
    if ($cal && $medie) {
        $forzaTeam = []; $partiteMie = [];
        foreach ($cal as $g => $match) {
            foreach ($match as [$h, $a]) {
                foreach ([[$h, $a, true], [$a, $h, false]] as [$x, $o, $casa]) {
                    if (!isset($medie[$o])) continue;
                    $forzaTeam[$x][] = $medie[$o];
                    if ($x === $idSquadra) $partiteMie[] = [
                        "giornata" => $g, "avversario" => $ctx["squadre"][$o]["nome"] ?? "#$o", "id_avv" => $o,
                        "casa" => $casa, "forza" => round($medie[$o], 2),
                    ];
                }
            }
        }
        if (isset($forzaTeam[$idSquadra])) {
            $medieRes = array_map(fn($v) => array_sum($v) / count($v), $forzaTeam);
            $miaRes = $medieRes[$idSquadra];
            $mediaLega = array_sum($medieRes) / count($medieRes);
            $sdRes = fs_sd(array_values($medieRes));
            arsort($medieRes);                            // 1 = calendario più duro
            $pos = array_search($idSquadra, array_keys($medieRes), true) + 1;
            $zRes = $sdRes > 0 ? ($mediaLega - $miaRes) / $sdRes : null;     // positivo = calendario favorevole
            $liv = fs_livello($zRes);
            $residuo = [
                "disponibile" => true,
                "partite" => count($partiteMie),
                "forza_media" => round($miaRes, 2), "forza_media_lega" => round($mediaLega, 2),
                "delta" => round($miaRes - $mediaLega, 2),
                "posizione_difficolta" => $pos, "squadre" => count($medieRes),
                "giudizio" => $zRes === null ? null : ($zRes >= 0.5 ? "favorevole" : ($zRes <= -0.5 ? "sfavorevole" : "equilibrato")),
                "verdetto" => $liv + ["z" => fs_arr($zRes, 2)],
                "partite_residue" => $partiteMie,
            ];
        }
    }

    // Verdetto sul calendario giocato: stessa regola cromatica della pagina (neutro entro +-0,5 punti)
    $liv = abs($row["fortuna"]) <= 0.5 ? ["livello" => "in_media", "etichetta" => "Nella media"] : fs_livello((float) $row["z"]);
    $verdetto = $liv + [
        "fortuna" => $row["fortuna"], "z" => $row["z"],
        "motivazione" => sprintf(
            "Con il calendario reale hai %d punti; media su tutti i calendari possibili %.1f (%+.1f). Posizione reale %d°, senza fortuna %d°.",
            $row["punti_reali"], $row["punti_attesi"], $row["fortuna"], $row["posizione_reale"], $row["posizione_senza_fortuna"]),
    ];

    return [
        "disponibile" => true,
        "giornate" => $row["partite"],
        "fortuna" => [
            "punti_reali" => $row["punti_reali"], "punti_attesi" => $row["punti_attesi"], "fortuna" => $row["fortuna"],
            "dev_std" => $row["dev_std"], "z" => $row["z"], "percentile" => $row["percentile"] ?? null,
            "posizione_reale" => $row["posizione_reale"], "posizione_media" => $row["posizione_media"] ?? null,
            "posizione_senza_fortuna" => $row["posizione_senza_fortuna"],
            "prob_titolo" => $row["prob_titolo"] ?? null, "prob_ultimo" => $row["prob_ultimo"] ?? null,
            "sim_punti_medi" => $row["sim_punti_medi"] ?? null,
            "simulazioni" => $f["simulazioni"] ?? null, "squadre" => $f["squadre_n"] ?? null,
            "verifica" => $f["verifica"] ?? null,
            "fortuna_all_play" => round($cr - $ca, 2), "attesi_all_play" => round($ca, 2),
        ],
        "andamento" => $cum,
        "forza_avversari" => $forza,
        "residuo" => $residuo,
        "verdetto" => $verdetto,
    ];
}
