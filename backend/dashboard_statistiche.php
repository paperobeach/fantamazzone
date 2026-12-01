<?php
// ============================================================
// api/dashboard_statistiche.php
// GET ?stagione=2026&id_squadra=3&competizione=CAMP|CHAMP
//
// Area "Statistiche" della Dashboard squadra, sezione "Risultati e
// classifica", per UNA competizione (campionato = default, Champions).
//
//   competizione   "CAMP" | "CHAMP"
//   riepilogo      giocate, V/N/P, punti, punti per partita, gol fatti e
//                  subiti, differenza reti, medie gol
//   posizione      posizione in classifica (campionato: generale; Champions:
//                  girone dell'ultima fase in cui la squadra compare)
//   casa_trasferta rendimento in casa e in trasferta
//   forma          ultime 10 partite (la UI mostra le ultime 5 o 10)
//   gol            clean sheet, partite senza segnare, con gol segnato e/o
//                  subito
//   matrice        risultati contro ogni altra squadra
//   punteggi       distribuzione dei risultati per punteggio finale
//   voti           widget "Voti": voto puro (base, senza bonus/malus) dei
//                  giocatori della squadra e degli avversari affrontati,
//                  per entrambi i filtri giocatori: {schierati, rosa,
//                  rosa_non_disponibile}; la UI sceglie in base alla rotellina
//                  (vedi dst_voti)
//
// Regole: i risultati sono pubblici solo a giornata chiusa (o stagioni
// storiche). In Champions i gol sono quelli dei 90' (supplementari e
// rigori non rientrano nel punteggio). Vedi lib/DashboardSquadra.php.
// ============================================================
require_once __DIR__ . "/connect.php";
require_once __DIR__ . "/lib/StatoGiornata.php";
require_once __DIR__ . "/lib/ChampionsCalendario.php";
require_once __DIR__ . "/lib/DashboardSquadra.php";
require_once __DIR__ . "/lib/StatisticheRosa.php";

$stagione  = param_int("stagione");
$idSquadra = param_int("id_squadra");
$comp      = strtoupper(trim((string) (param_str("competizione", false) ?: "CAMP")));
if (!in_array($comp, ["CAMP", "CHAMP"], true)) api_error("Competizione non valida (CAMP o CHAMP)", 400);
$champ = $comp === "CHAMP";

// ── Contesto: giornate pubbliche ─────────────────────────────

$storica = $stagione !== sg_ultima_stagione();
$chiuse  = [];
foreach (query_all("SELECT giornata FROM NEW_CALENDARIO_CK
                    WHERE stagione = $stagione AND ck_giocata = 'S'") as $c) {
    $chiuse[(int) $c["giornata"]] = true;
}
$pub = fn(int $g): bool => $storica || isset($chiuse[$g]);

if (!query_one("SELECT id FROM NEW_SQUADRE WHERE id = $idSquadra AND stagione = $stagione")) {
    api_error("Squadra non trovata", 404);
}
$tutteSquadre = query_all("SELECT id, nome, logo FROM NEW_SQUADRE WHERE stagione = $stagione ORDER BY nome");

// ── Partite ──────────────────────────────────────────────────

$partite = $champ
    ? ds_partite_champ($stagione, $idSquadra, $pub)
    : ds_partite_camp($stagione, $idSquadra, $pub);

/** Riepilogo di un insieme di partite. */
function dst_riepilogo(array $partite): array
{
    $r = ["giocate" => 0, "vinte" => 0, "nulle" => 0, "perse" => 0,
          "punti" => 0, "golf" => 0, "gols" => 0];
    foreach ($partite as $p) {
        $r["giocate"]++;
        if ($p["segno"] === "V") $r["vinte"]++;
        elseif ($p["segno"] === "N") $r["nulle"]++;
        else $r["perse"]++;
        $r["punti"] += $p["punti"];
        $r["golf"]  += $p["golf"];
        $r["gols"]  += $p["gols"];
    }
    $n = $r["giocate"];
    $r["diff_reti"]         = $r["golf"] - $r["gols"];
    $r["punti_per_partita"] = $n > 0 ? round($r["punti"] / $n, 2) : null;
    $r["media_golf"]        = $n > 0 ? round($r["golf"] / $n, 2) : null;
    $r["media_gols"]        = $n > 0 ? round($r["gols"] / $n, 2) : null;
    return $r;
}

// ── Posizione in classifica ──────────────────────────────────

$posizione = null;
if (!$champ) {
    // stesso ordinamento di generale.php / dashboard_squadra.php
    $gen = query_all("SELECT id_squadra FROM NEW_GENERALE WHERE stagione = $stagione
                      ORDER BY punti DESC, golf DESC, gols DESC");
    foreach ($gen as $i => $g) {
        if ((int) $g["id_squadra"] === $idSquadra) {
            $posizione = ["posizione" => $i + 1, "squadre" => count($gen), "etichetta" => "Classifica generale"];
            break;
        }
    }
} else {
    // Classifica del girone: si prende il girone della squadra (se ne ha più
    // d'uno, l'ultimo nell'ordine alfabetico = fase più avanzata)
    $mioG = query_all("SELECT girone FROM NEW_GENERALE_CHAMP
                       WHERE stagione = $stagione AND squadra = $idSquadra ORDER BY girone DESC LIMIT 1");
    if ($mioG) {
        $gir = ds_esc((string) $mioG[0]["girone"]);
        $rows = query_all("SELECT squadra FROM NEW_GENERALE_CHAMP
                           WHERE stagione = $stagione AND girone = '$gir'
                           ORDER BY punti DESC, golf DESC, gols ASC");
        foreach ($rows as $i => $g) {
            if ((int) $g["squadra"] === $idSquadra) {
                $posizione = ["posizione" => $i + 1, "squadre" => count($rows),
                              "etichetta" => "Girone " . $mioG[0]["girone"]];
                break;
            }
        }
    }
}

// ── Casa / trasferta ─────────────────────────────────────────

$inCasa = array_values(array_filter($partite, fn($p) => $p["casa"] === true));
$inTras = array_values(array_filter($partite, fn($p) => $p["casa"] === false));

// ── Forma, gol, Over/Under, punteggi ─────────────────────────

$forma = array_map(fn($p) => [
    "giornata" => $p["giornata"], "segno" => $p["segno"], "golf" => $p["golf"], "gols" => $p["gols"],
    "avversario" => $p["avversario"], "logo_avv" => $p["logo_avv"], "casa" => $p["casa"], "turno" => $p["turno"],
], array_slice(array_reverse($partite), 0, 10));

$gol = ["clean_sheet" => 0, "senza_segnare" => 0, "con_gol_segnato" => 0,
        "con_gol_subito" => 0, "segnato_e_subito" => 0];
$punteggi = [];
foreach ($partite as $p) {
    if ($p["gols"] === 0) $gol["clean_sheet"]++;
    if ($p["golf"] === 0) $gol["senza_segnare"]++;
    if ($p["golf"] > 0)   $gol["con_gol_segnato"]++;
    if ($p["gols"] > 0)   $gol["con_gol_subito"]++;
    if ($p["golf"] > 0 && $p["gols"] > 0) $gol["segnato_e_subito"]++;

    $k = $p["golf"] . "-" . $p["gols"];
    if (!isset($punteggi[$k])) $punteggi[$k] = ["golf" => $p["golf"], "gols" => $p["gols"], "n" => 0, "segno" => $p["segno"]];
    $punteggi[$k]["n"]++;
}
$punteggi = array_values($punteggi);
usort($punteggi, fn($a, $b) => [$b["n"], $b["golf"] - $b["gols"]] <=> [$a["n"], $a["golf"] - $a["gols"]]);

// ── Voti (voto puro, senza bonus/malus) ──────────────────────

/** Soglia di sufficienza del voto puro: >= soglia sufficiente, < soglia insufficiente. */
const DST_SOGLIA_SUFFICIENZA = 6.0;

/**
 * Distribuzione dei voti per fasce di ampiezza 1: [da, da+1), a partire dal
 * numero intero che contiene il voto minimo. Include le fasce vuote
 * intermedie, così il grafico non ha "buchi".
 */
function dst_fasce_voti(array $voti): array
{
    if (!$voti) return [];
    $da  = (int) floor(min($voti));
    $max = max($voti);
    $out = [];
    for ($a = $da; $a <= $max + 1e-9; $a++) {
        $n = 0;
        foreach ($voti as $v) if ($v >= $a - 1e-9 && $v < $a + 1 - 1e-9) $n++;
        $out[] = ["da" => $a, "a" => $a + 1, "n" => $n];
    }
    return $out;
}

/**
 * Statistiche dai voti puri (voto base, senza bonus/malus) dei giocatori della
 * squadra ($miei) e degli avversari ($avversari): liste di float, un voto per
 * giocatore per partita. Medie su tutti i voti; percentuali e fasce riguardano
 * i giocatori della squadra. Null se non c'è alcun voto.
 */
function dst_voti_stat(array $miei, array $avversari): ?array
{
    $n = count($miei);
    $nAvv = count($avversari);
    if ($n === 0 && $nAvv === 0) return null;

    $suff = count(array_filter($miei, fn($v) => $v >= DST_SOGLIA_SUFFICIENZA - 1e-9));
    $insu = $n - $suff;
    return [
        "soglia"       => DST_SOGLIA_SUFFICIENZA,
        "giocatori"    => ["n" => $n,    "media" => $n    ? round(array_sum($miei) / $n, 2) : null],
        "avversari"    => ["n" => $nAvv, "media" => $nAvv ? round(array_sum($avversari) / $nAvv, 2) : null],
        "sufficienti"   => ["n" => $suff, "perc" => $n ? round($suff / $n * 100, 1) : null],
        "insufficienti" => ["n" => $insu, "perc" => $n ? round($insu / $n * 100, 1) : null],
        "fasce"        => dst_fasce_voti($miei),
    ];
}

/**
 * Widget "Voti" della sezione Risultati, per i due filtri giocatori.
 *
 * Voto = voto base del giocatore senza bonus/malus. Sono considerate le sole
 * partite giocate e pubbliche della competizione:
 *   - giocatori: quelli della squadra, in tutte le sue partite;
 *   - avversari: quelli di ciascun avversario, nella partita contro la squadra.
 * Filtro giocatori:
 *   schierati  chi ha concorso al punteggio (NEW_VOTI[_CHAMP].giocata = 1);
 *   rosa       tutti i giocatori in rosa con un voto reale, schierati o no
 *              (lib/StatisticheRosa.php), come la vista ROSA delle altre statistiche.
 * Le riserve d'ufficio (fittizie) sono escluse in entrambe le viste.
 *
 * Ritorna {schierati, rosa, rosa_non_disponibile}: rosa è null (con il
 * messaggio in rosa_non_disponibile) se la vista non è calcolabile.
 */
function dst_voti(int $stagione, int $idSquadra, bool $champ, array $partite): array
{
    $vuoto = ["schierati" => null, "rosa" => null, "rosa_non_disponibile" => null];
    if (!$partite) return $vuoto;

    $tab = $champ ? "NEW_VOTI_CHAMP" : "NEW_VOTI";
    $giornate = array_values(array_unique(array_map(fn($p) => (int) $p["giornata"], $partite)));
    $listaG = implode(",", $giornate);

    // Giornate in cui si è affrontato ciascun avversario: id_avv => [giornate]
    $giornatePerAvv = [];
    foreach ($partite as $p) {
        if (empty($p["id_avv"])) continue;
        $giornatePerAvv[(int) $p["id_avv"]][(int) $p["giornata"]] = true;
    }

    // ── Vista schierati ──
    $miei = [];
    foreach (query_all("SELECT voto FROM $tab
                        WHERE stagione = $stagione AND id_squadra = $idSquadra AND giocata = 1
                          AND id_giocatore > 0 AND giornata IN ($listaG)") as $r) {
        $miei[] = (float) $r["voto"];
    }
    $avversari = [];
    if ($giornatePerAvv) {
        $listaA = implode(",", array_keys($giornatePerAvv));
        foreach (query_all("SELECT id_squadra, giornata, voto FROM $tab
                            WHERE stagione = $stagione AND giocata = 1 AND id_giocatore > 0
                              AND id_squadra IN ($listaA) AND giornata IN ($listaG)") as $r) {
            if (isset($giornatePerAvv[(int) $r["id_squadra"]][(int) $r["giornata"]])) {
                $avversari[] = (float) $r["voto"];
            }
        }
    }
    $out = $vuoto;
    $out["schierati"] = dst_voti_stat($miei, $avversari);

    // ── Vista rosa ──
    try {
        $mieiR = array_map(fn($r) => (float) $r["voto"], sr_voti_rosa($stagione, $idSquadra, $champ, $giornate));
        $avvR = [];
        foreach ($giornatePerAvv as $idAvv => $gAvv) {
            foreach (sr_voti_rosa($stagione, $idAvv, $champ, array_keys($gAvv)) as $r) {
                $avvR[] = (float) $r["voto"];
            }
        }
        $out["rosa"] = dst_voti_stat($mieiR, $avvR);
    } catch (StatisticheRosaNonDisponibili $e) {
        $out["rosa_non_disponibile"] = $e->getMessage();
    }
    return $out;
}

api_success([
    "stagione"       => $stagione,
    "competizione"   => $comp,
    "riepilogo"      => dst_riepilogo($partite),
    "posizione"      => $posizione,
    "casa_trasferta" => [
        "casa"      => dst_riepilogo($inCasa),
        "trasferta" => dst_riepilogo($inTras),
        "non_definite" => count($partite) - count($inCasa) - count($inTras),
    ],
    "forma"          => $forma,
    "gol"            => $gol,
    "matrice"        => ds_matrice($tutteSquadre, $idSquadra, $partite),
    "punteggi"       => $punteggi,
    "voti"           => dst_voti($stagione, $idSquadra, $champ, $partite),
]);
