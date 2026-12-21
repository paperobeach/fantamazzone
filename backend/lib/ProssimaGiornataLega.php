<?php
// ============================================================
// backend/lib/ProssimaGiornataLega.php
//
// Dati della scheda "Prossima giornata" della Dashboard lega, per UNA
// competizione (campionato / Champions) e per TUTTE le squadre che giocano
// il prossimo turno. Le formule sono quelle dell'area "Prepara la prossima
// partita" della Dashboard squadra (dashboard_prepara.php) e dell'andamento
// dei reparti (lib/MetricheSquadra.php), applicate a ogni squadra della lega:
//
//   turno             prossimo turno della competizione (come "match" di
//                     dashboard_prepara.php): campionato = giornata in corso,
//                     Champions = primo turno da giocare
//   ultimi risultati  ultime PGL_ULTIME_PARTITE partite di ogni squadra
//                     (ds_partite_camp / ds_partite_champ, solo giornate chiuse)
//   storico           scontri diretti di ogni partita del turno, campionato E
//                     Champions, tutte le stagioni (ds_storico*)
//   giocatori forma   per ogni giocatore delle squadre del turno: medie delle
//                     ultime PGL_GIORNATE_FORMA giornate giocate dalla sua squadra
//                     (forma = solo schierati, forma_rosa = tutta la rosa)
//   reparti           media voto / fantavoto di ogni reparto giornata per giornata
//                     (ms_voti_reparti / ms_voti_reparti_rosa)
//   serie A           formazioni INSERITE (11 titolari) delle squadre del turno,
//                     mappate sugli incontri di Serie A della giornata
//
// Formazioni nascoste: valgono le regole di dashboard_prepara.php
// (fb_formazione_nascosta_a): una formazione "nascosta" non è visibile agli altri
// fino all'inizio della prima partita di Serie A della giornata.
//
// Va incluso DOPO connect.php, lib/StatoGiornata.php, lib/ChampionsCalendario.php
// e lib/DashboardSquadra.php.
// ============================================================

require_once __DIR__ . "/FormazioniChampions.php";
require_once __DIR__ . "/FormazioniBlocco.php";
require_once __DIR__ . "/MetricheSquadra.php";
require_once __DIR__ . "/StatisticheRosa.php";
require_once __DIR__ . "/StatisticheLegaReparti.php";
require_once __DIR__ . "/ListaGiocatori.php";

const PGL_ULTIME_PARTITE    = 10;   // la UI mostra le ultime 5 o 10
const PGL_GIORNATE_FORMA    = 5;    // perimetro del widget "giocatori più in forma" (come DP_GIORNATE_FORMA)
const PGL_GIORNATE_REPARTO  = 10;   // la UI mostra le ultime 5 o 10
// Come FORMAZIONE_AVVERSARIO_VISIBILE di dashboard_prepara.php: con true le formazioni già
// inserite sono visibili anche prima della scadenza (salvo quelle nascoste).
const PGL_FORMAZIONI_VISIBILI_PRIMA_SCADENZA = true;

// ── Helper ───────────────────────────────────────────────────

function pgl_norm(?string $s): string
{
    $s = trim((string) $s);
    return function_exists("mb_strtoupper") ? mb_strtoupper($s, "UTF-8") : strtoupper($s);
}

/** id_giocatore => squadra di Serie A (stessa regola di dp_squadre_serie_a in dashboard_prepara.php). */
function pgl_squadre_serie_a(int $stagione): array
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

/** Ultime $n giornate (ordine crescente) tra le partite giocate e pubbliche di una squadra. */
function pgl_ultime_giornate(array $partite, int $n): array
{
    $g = array_values(array_unique(array_map(fn($p) => (int) $p["giornata"], $partite)));
    sort($g);
    return array_slice($g, -$n);
}

/** Presenze e medie dei soli schierati (giocata = 1) nelle giornate indicate (come dp_medie_schierati). */
function pgl_medie_schierati(string $tabVoti, int $stagione, int $idSquadra, array $giornate): array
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

/** Riga {presenze, media_voto, media_fantavoto} dalle medie degli schierati (come dp_riga_forma). */
function pgl_riga_forma(?array $m): array
{
    return [
        "presenze"        => $m ? (int) $m["presenze"] : 0,
        "media_voto"      => $m ? round((float) $m["voto"], 2) : null,
        "media_fantavoto" => $m ? round((float) $m["fantavoto"], 2) : null,
    ];
}

// ── Prossimo turno ───────────────────────────────────────────

/**
 * Prossimo turno della competizione a partire dalla giornata di fantacampionato $giornataF.
 *   campionato: le partite della giornata (NEW_CALENDARIO, posizioni 1-2, 3-4, ...);
 *   Champions:  la prima giornata da $giornataF con partite (come ds_prossima_champions).
 *
 * @return array{giornata:int, partite:array, riposa:int[]}
 *   partite: [["casa" => id, "ospite" => id, "turno" => ?string], ...]
 */
function pgl_prossimo_turno(int $stagione, bool $champ, int $giornataF): array
{
    $vuoto = ["giornata" => $giornataF, "partite" => [], "riposa" => []];

    if (!$champ) {
        $tmp = [];
        foreach (query_all("SELECT posizione, squadra FROM NEW_CALENDARIO
                            WHERE stagione = $stagione AND giornata = $giornataF
                            ORDER BY posizione") as $r) {
            $pos = (int) $r["posizione"];
            $tmp[intdiv($pos - 1, 2)][$pos % 2 === 1 ? "casa" : "ospite"] = (int) $r["squadra"];
        }
        $partite = []; $riposa = [];
        foreach ($tmp as $p) {
            if (isset($p["casa"], $p["ospite"])) {
                $partite[] = ["casa" => $p["casa"], "ospite" => $p["ospite"], "turno" => null];
            } else {
                $riposa[] = $p["casa"] ?? $p["ospite"];
            }
        }
        return ["giornata" => $giornataF, "partite" => $partite, "riposa" => $riposa];
    }

    $g = $giornataF;
    for ($i = 0; $i < 200; $i++) {
        $r = query_one("SELECT MIN(giornata_camp) AS g FROM NEW_CALENDARIO_CHAMP
                        WHERE stagione = $stagione AND giornata_camp >= $g");
        if (!$r || $r["g"] === null) return $vuoto;
        $g = (int) $r["g"];
        $pc = champions_partite_giornata($stagione, $g);
        if ($pc["partite"]) {
            return [
                "giornata" => $g,
                "partite"  => array_map(fn($p) => [
                    "casa" => (int) $p["casa"], "ospite" => (int) $p["ospite"],
                    "turno" => champions_etichetta_gruppo(champions_gruppo_girone($p["girone"])),
                ], $pc["partite"]),
                "riposa"   => array_map(fn($x) => (int) $x["id"], $pc["riposa"]),
            ];
        }
        $g++;
    }
    return $vuoto;
}

// ── Storico incontri ─────────────────────────────────────────

/** Scontri diretti tra due squadre (campionato e Champions, tutte le stagioni), come in dashboard_prepara.php. */
function pgl_storico(int $stagione, int $idCasa, int $idOspite, callable $pub): array
{
    $uC = query_one("SELECT utenza FROM NEW_UTENZE WHERE stagione = $stagione AND id = $idCasa LIMIT 1");
    $uO = query_one("SELECT utenza FROM NEW_UTENZE WHERE stagione = $stagione AND id = $idOspite LIMIT 1");
    if (!$uC || !$uO || $uC["utenza"] === null || $uO["utenza"] === null) {
        return ["campionato" => null, "champions" => null];
    }
    return [
        "campionato" => ds_storico("NEW_RISULTATI", "id_squadra", false, $stagione, $uC["utenza"], $uO["utenza"], $pub),
        "champions"  => ds_storico_champions($stagione, $uC["utenza"], $uO["utenza"], $pub),
    ];
}

// ── Giocatori più in forma ───────────────────────────────────

/**
 * Giocatori delle squadre indicate con le medie delle ultime PGL_GIORNATE_FORMA giornate giocate
 * dalla propria squadra (come rosa[].forma / forma_rosa di dashboard_prepara.php).
 * Sono inclusi i soli giocatori con almeno una presenza con voto nel perimetro.
 *
 * @param int[]  $ids
 * @param array  $partitePerSq id_squadra => partite giocate
 * @param array  $inc          nome Serie A normalizzato => dati della partita della giornata
 * @return array{giocatori:array, giornate:array, rosa_non_disponibile:?string}
 */
function pgl_giocatori_forma(int $stagione, bool $champ, array $ids, array $partitePerSq,
                             array $serieA, array $inc, array $fuoriLista): array
{
    if (!$ids) return ["giocatori" => [], "giornate" => (object) [], "rosa_non_disponibile" => null];
    $tabVoti = $champ ? "NEW_VOTI_CHAMP" : "NEW_VOTI";

    $giornate = []; $schierati = []; $rosa = []; $nonDisp = null;
    foreach ($ids as $id) {
        $giornate[$id]  = pgl_ultime_giornate($partitePerSq[$id] ?? [], PGL_GIORNATE_FORMA);
        $schierati[$id] = pgl_medie_schierati($tabVoti, $stagione, $id, $giornate[$id]);
    }
    try {
        foreach ($ids as $id) {
            $rosa[$id] = sr_medie_per_giocatore(slr_voti_rosa($stagione, $id, $champ, $giornate[$id]));
        }
    } catch (StatisticheRosaNonDisponibili $e) {
        $rosa = [];   // vista "tutta la rosa" non calcolabile per nessuna squadra: si usano i soli schierati
        $nonDisp = $e->getMessage();
    }

    $nullo = ["presenze" => 0, "media_voto" => null, "media_fantavoto" => null];
    $out = [];
    foreach (query_all("SELECT id, descrizione, ruolo, squadra FROM NEW_GIOCATORI
                        WHERE stagione = $stagione AND squadra IN (" . implode(",", array_map("intval", $ids)) . ")
                        ORDER BY ruolo, descrizione") as $g) {
        $id = (int) $g["id"];
        if (isset($fuoriLista[$id])) continue;
        $sq = (int) $g["squadra"];
        $forma     = pgl_riga_forma($schierati[$sq][$id] ?? null);
        $formaRosa = $nonDisp === null ? ($rosa[$sq][$id] ?? $nullo) : null;
        if ($forma["presenze"] === 0 && ($formaRosa === null || $formaRosa["presenze"] === 0)) continue;

        $sa  = $serieA[$id] ?? null;
        $sa  = ($sa !== null && trim($sa) !== "") ? $sa : null;
        $inc1 = $sa !== null ? ($inc[pgl_norm($sa)] ?? null) : null;
        $out[] = [
            "id_giocatore" => $id,
            "nome"         => $g["descrizione"],
            "ruolo"        => (int) $g["ruolo"],
            "id_squadra"   => $sq,
            "serie_a"      => $sa,
            "avversaria"   => $inc1["avversaria"] ?? null,
            "casa"         => $inc1["casa"] ?? null,
            "data"         => $inc1["data"] ?? null,
            "ora"          => $inc1["ora"] ?? null,
            "forma"        => $forma,
            "forma_rosa"   => $formaRosa,
        ];
    }
    return ["giocatori" => $out, "giornate" => (object) $giornate, "rosa_non_disponibile" => $nonDisp];
}

// ── Andamento dei reparti ────────────────────────────────────

/**
 * Serie per giornata dei reparti di ogni squadra: id => ruolo => {media_voto, media_fanta, serie[]}.
 * $perReparto: risultato di ms_voti_reparti / ms_voti_reparti_rosa (id => ruolo => giornata => [voto, fanta]).
 * La media di stagione è la media delle medie di giornata (come il valore di stagione di
 * reparto_N_voto / reparto_N_fantavoto in lib/MetricheSquadra.php); la serie ha le ultime
 * PGL_GIORNATE_REPARTO giornate giocate dalla squadra (valore null = nessun giocatore del reparto con voto).
 */
function pgl_serie_reparti(array $perReparto, array $ids, array $giornatePerSq): array
{
    $out = [];
    foreach ($ids as $id) {
        $g = array_values(array_unique(array_map("intval", $giornatePerSq[$id] ?? [])));
        sort($g);
        $reparti = [];
        foreach ([1, 2, 3, 4] as $r) {
            $serie = []; $voti = []; $fanta = [];
            foreach ($g as $gg) {
                $x = $perReparto[$id][$r][$gg] ?? null;
                $v = $x === null ? null : round((float) $x["voto"], 2);
                $f = $x === null ? null : round((float) $x["fanta"], 2);
                if ($v !== null) $voti[]  = (float) $x["voto"];
                if ($f !== null) $fanta[] = (float) $x["fanta"];
                $serie[] = ["g" => $gg, "voto" => $v, "fanta" => $f];
            }
            $reparti[$r] = [
                "media_voto"  => $voti  ? round(array_sum($voti)  / count($voti), 2)  : null,
                "media_fanta" => $fanta ? round(array_sum($fanta) / count($fanta), 2) : null,
                "serie"       => array_slice($serie, -PGL_GIORNATE_REPARTO),
            ];
        }
        $out[$id] = (object) $reparti;
    }
    return $out;
}

/** Widget "Reparti": andamento per le due viste (schierati / rosa). */
function pgl_reparti(int $stagione, bool $champ, callable $pub, array $squadrePart, array $partitePerSq): array
{
    $ids = array_map(fn($s) => (int) $s["id"], $squadrePart);
    $gPerSq = [];
    foreach ($ids as $id) {
        $gPerSq[$id] = array_values(array_unique(array_map(fn($p) => (int) $p["giornata"], $partitePerSq[$id] ?? [])));
    }
    $res = ["schierati" => null, "rosa" => null, "rosa_non_disponibile" => null];
    $res["schierati"] = (object) pgl_serie_reparti(ms_voti_reparti($stagione, $champ, $pub), $ids, $gPerSq);
    try {
        $res["rosa"] = (object) pgl_serie_reparti(ms_voti_reparti_rosa($stagione, $champ, $squadrePart, $gPerSq), $ids, $gPerSq);
    } catch (StatisticheRosaNonDisponibili $e) {
        $res["rosa_non_disponibile"] = $e->getMessage();
    }
    return $res;
}

// ── Serie A: formazioni inserite sugli incontri della giornata ──

/**
 * @param int[] $ids  squadre che giocano il turno
 * @return array{giornata_serie_a:int, incontri:array, squadre:array}
 */
function pgl_serie_a(int $stagione, bool $champ, int $giornataMatch, int $giornataSerieA, ?string $scadenza,
                     array $ids, ?int $idRichiedente, array $serieA): array
{
    $scaduta = $scadenza !== null && strtotime($scadenza) <= time();

    $partite = query_all("SELECT n_partita, data_partita, ora_partita, squadra_casa, squadra_ospite
                          FROM NEW_CALENDARIO_SERIE_A
                          WHERE stagione = $stagione AND giornata = $giornataSerieA
                          ORDER BY data_partita, COALESCE(ora_partita, '23:59:59'), n_partita");
    $perSq = [];   // nome Serie A normalizzato => dati della sua partita
    foreach ($partite as $p) {
        $base = ["data" => $p["data_partita"], "ora" => $p["ora_partita"]];
        $perSq[pgl_norm($p["squadra_casa"])]   = $base + ["avversaria" => $p["squadra_ospite"], "casa" => true];
        $perSq[pgl_norm($p["squadra_ospite"])] = $base + ["avversaria" => $p["squadra_casa"],   "casa" => false];
    }

    $squadre = [];
    $perNome = [];   // nome Serie A normalizzato => giocatori delle formazioni visibili
    foreach ($ids as $id) {
        $tab = $champ ? formazione_tabella_champions($stagione, $giornataMatch, $id) : FORMAZIONE_TAB_CAMPIONATO;
        $stato = ds_stato_formazione($tab, $stagione, $giornataMatch, $id);
        $riga = ["id" => $id, "stato" => "inserita", "titolari" => $stato["titolari"], "giocatori" => []];

        if (!$stato["inserita"]) {
            $riga["stato"] = "mancante";
            $squadre[] = $riga;
            continue;
        }
        $nascosta = fb_formazione_nascosta_a($stagione, $giornataMatch, $id, $idRichiedente)
            || (!PGL_FORMAZIONI_VISIBILI_PRIMA_SCADENZA && !$scaduta && $id !== $idRichiedente);
        if ($nascosta) {
            $riga["stato"] = "nascosta";
            $squadre[] = $riga;
            continue;
        }

        foreach (ds_formazione($stagione, $giornataMatch, $id, $tab) as $f) {
            $sa  = $serieA[$f["id_giocatore"]] ?? null;
            $sa  = ($sa !== null && trim($sa) !== "") ? $sa : null;
            $inc = $sa !== null ? ($perSq[pgl_norm($sa)] ?? null) : null;
            $riga["giocatori"][] = [
                "id_giocatore" => $f["id_giocatore"],
                "nome"         => $f["giocatore"],
                "ruolo"        => $f["ruolo"],
                "titolare"     => $f["titolare"],
                "serie_a"      => $sa,
                "avversaria"   => $inc["avversaria"] ?? null,
                "casa"         => $inc["casa"] ?? null,
            ];
            if ($sa !== null) {
                $perNome[pgl_norm($sa)][] = [
                    "id_giocatore" => $f["id_giocatore"], "nome" => $f["giocatore"], "ruolo" => $f["ruolo"],
                    "titolare" => $f["titolare"], "id_squadra" => $id,
                ];
            }
        }
        $squadre[] = $riga;
    }

    // Giocatori di ogni lato: per reparto, poi titolari prima delle riserve, poi per nome
    $ordina = function (array $l): array {
        usort($l, fn($a, $b) => [$a["ruolo"], $a["titolare"] ? 0 : 1, $a["nome"]] <=> [$b["ruolo"], $b["titolare"] ? 0 : 1, $b["nome"]]);
        return $l;
    };
    $incontri = array_map(fn($p) => [
        "n_partita"        => (int) $p["n_partita"],
        "data"             => $p["data_partita"],
        "ora"              => $p["ora_partita"],
        "casa"             => $p["squadra_casa"],
        "ospite"           => $p["squadra_ospite"],
        "giocatori_casa"   => $ordina($perNome[pgl_norm($p["squadra_casa"])] ?? []),
        "giocatori_ospite" => $ordina($perNome[pgl_norm($p["squadra_ospite"])] ?? []),
    ], $partite);

    return ["giornata_serie_a" => $giornataSerieA, "incontri" => $incontri, "squadre" => $squadre];
}
