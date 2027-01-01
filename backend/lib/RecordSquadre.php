<?php
// ============================================================
// backend/lib/RecordSquadre.php
//
// RECORD DELLE SQUADRE della lega, su tutte le stagioni
// (Dashboard lega > Record Squadre).
//
// Fonti:
//   NEW_RISULTATI / NEW_RISULTATI_CHAMP   record sulla singola partita e serie
//   NEW_GENERALE                          record sulla stagione (solo campionato)
//
// Regole:
//   - contano solo i risultati pubblici (giornate chiuse; stagioni storiche);
//   - fantarisultato = punteggio totale della squadra (ftotale: modificatori e
//     fattore campo compresi); fantamedia = media dei fantarisultati in una stagione;
//   - vittoria più larga / peggior sconfitta: scarto reti; a parità decide lo
//     scarto di fantapunti;
//   - la stagione IN CORSO è esclusa dai record "minor numero di..." e dalle
//     fantamedie (numeri parziali: li falserebbe); concorre invece ai "maggior
//     numero di...", che possono solo crescere;
//   - serie: ogni striscia vale una riga (una squadra può comparire più volte) e
//     prosegue da una stagione alla successiva; si interrompe se la squadra salta
//     una stagione o se i suoi risultati mancano nel DB. La squadra è riconosciuta
//     nel tempo con lib/IdentitaSquadre.php;
//   - pari merito: stessa posizione (1, 2, 2, 4...);
//   - BONUS ASSIST: introdotto dalla stagione 2017/2018 (RSQ_STAGIONE_ASSIST), alza i
//     fantapunti e quindi i gol. I record che ne risentono (partita, reti, fantamedia)
//     hanno anche le classifiche separate "pre" (senza assist) e "post" (con assist).
//     Punti, vittorie, sconfitte e serie no: il bonus vale per entrambe le squadre.
//
// Va incluso DOPO connect.php.
// ============================================================

require_once __DIR__ . "/StatoGiornata.php";
require_once __DIR__ . "/IdentitaSquadre.php";

const RSQ_POSIZIONI = 10;               // si restituiscono le posizioni 1..10 (pari merito compresi)
const RSQ_MAX_RIGHE = 60;               // tetto alle righe, con molti pari merito
const RSQ_MIN_PARTITE_CHAMP = 4;        // partite minime per la fantamedia di Champions
const RSQ_SERIE_MINIMA = 2;
const RSQ_STAGIONE_ASSIST = 2017;       // prima stagione con il bonus assist (2017/2018)

/** Esito V/N/P (i dati storici possono avere W/L). */
function rsq_segno(array $r): string
{
    $s = strtoupper(trim((string) $r["segno"]));
    $s = ["W" => "V", "L" => "P"][$s] ?? $s;
    if (in_array($s, ["V", "N", "P"], true)) return $s;
    return ["P", "N", "V"][((int) $r["golf"] <=> (int) $r["gols"]) + 1];
}

/** Ordina per $criterio (array, dal più importante; decrescente se $desc) e assegna le posizioni. */
function rsq_ordina(array $righe, callable $criterio, bool $desc): array
{
    $righe = array_map(fn($r) => ["_o" => $criterio($r)] + $r, $righe);
    usort($righe, fn($a, $b) => ($desc ? $b["_o"] <=> $a["_o"] : $a["_o"] <=> $b["_o"])
                                ?: [$b["stagione"], $a["squadra"]] <=> [$a["stagione"], $b["squadra"]]);
    $out = []; $pos = 0; $prec = null;
    foreach ($righe as $i => $r) {
        if ($prec === null || $r["_o"] != $prec) { $pos = $i + 1; $prec = $r["_o"]; }
        if ($pos > RSQ_POSIZIONI || count($out) >= RSQ_MAX_RIGHE) break;
        unset($r["_o"]);
        $out[] = ["pos" => $pos] + $r;
    }
    return $out;
}

/** Partite pubbliche di tutte le stagioni, dal punto di vista di ogni squadra, in ordine cronologico. */
function rsq_partite(bool $champ, array $squadre): array
{
    $ultima = sg_ultima_stagione();
    $chiuse = [];
    foreach (query_all("SELECT giornata FROM NEW_CALENDARIO_CK
                        WHERE stagione = $ultima AND ck_giocata = 'S'") as $r) $chiuse[(int) $r["giornata"]] = true;

    [$tab, $col] = $champ ? ["NEW_RISULTATI_CHAMP", "squadra"] : ["NEW_RISULTATI", "id_squadra"];
    $out = [];
    foreach (query_all("SELECT stagione, giornata, $col AS id_squadra, id_squadra_a, ftotale, ftotale_a, golf, gols, segno
                        FROM $tab ORDER BY stagione, giornata") as $r) {
        $st = (int) $r["stagione"]; $g = (int) $r["giornata"];
        if ($st === $ultima && !isset($chiuse[$g])) continue;
        if ((float) $r["ftotale"] <= 0 && (float) $r["ftotale_a"] <= 0) continue;   // partita non giocata
        $s = $squadre["$st-" . (int) $r["id_squadra"]] ?? null;
        if ($s === null) continue;
        $a = $squadre["$st-" . (int) $r["id_squadra_a"]] ?? null;
        $out[] = [
            "chiave" => $s["chiave"], "squadra" => $s["nome"], "logo" => $s["logo"], "stagione" => $st, "giornata" => $g,
            "avversario" => $a["nome"] ?? null, "segno" => rsq_segno($r),
            "golf" => (int) $r["golf"], "gols" => (int) $r["gols"],
            "ftotale" => round((float) $r["ftotale"], 2), "ftotale_a" => round((float) $r["ftotale_a"], 2),
        ];
    }
    return $out;
}

/** Tutte le strisce di partite con esito in $segni, anche a cavallo di più stagioni. */
function rsq_serie(array $partite, array $segni): array
{
    $perSquadra = [];
    foreach ($partite as $p) $perSquadra[$p["chiave"]][] = $p;

    $out = [];
    foreach ($perSquadra as $lista) {
        $cur = null; $prec = null;
        $chiudi = function (bool $aperta) use (&$cur, &$out) {
            if ($cur !== null && $cur["valore"] >= RSQ_SERIE_MINIMA) $out[] = $cur + ["in_corso" => $aperta];
            $cur = null;
        };
        foreach ($lista as $p) {
            if ($prec !== null && $p["stagione"] > $prec["stagione"] + 1) $chiudi(false);   // stagione saltata
            if (in_array($p["segno"], $segni, true)) {
                $qui = ["stagione" => $p["stagione"], "giornata" => $p["giornata"]];
                $cur = ["valore" => ($cur["valore"] ?? 0) + 1, "chiave" => $p["chiave"],
                        "squadra" => $p["squadra"], "logo" => $p["logo"], "stagione" => $p["stagione"],
                        "da" => $cur["da"] ?? $qui, "a" => $qui];
            } else {
                $chiudi(false);
            }
            $prec = $p;
        }
        // Ancora aperta solo se la squadra gioca nell'ultima stagione
        $chiudi($prec !== null && $prec["stagione"] === sg_ultima_stagione());
    }
    return $out;
}

/**
 * Tutte le classifiche dei record.
 * @return array { stagioni_partite, stagioni_classifica, stagione_in_corso, stagione_assist, record[] }
 */
function rsq_record(bool $champ): array
{
    $squadre = is_squadre();
    $partite = rsq_partite($champ, $squadre);
    $ultima  = sg_ultima_stagione();
    $inCorso = sg_stato_corrente($ultima)["in_corso"] ? $ultima : null;

    $record = [];
    $add = function (string $chiave, string $gruppo, string $tipo, string $titolo, string $descr, int $dec,
                     array $righe, callable $criterio, bool $desc) use (&$record) {
        $r = ["chiave" => $chiave, "gruppo" => $gruppo, "tipo" => $tipo, "titolo" => $titolo,
              "descrizione" => $descr, "decimali" => $dec, "righe" => rsq_ordina($righe, $criterio, $desc), "periodi" => null];
        // Record influenzati dal bonus assist: classifica anche per periodo
        if (in_array($gruppo, ["partita", "fantamedia"], true) || preg_match('/^gol[fs]_/', $chiave)) {
            $r["periodi"] = [
                "pre"  => rsq_ordina(array_values(array_filter($righe, fn($x) => $x["stagione"] < RSQ_STAGIONE_ASSIST)), $criterio, $desc),
                "post" => rsq_ordina(array_values(array_filter($righe, fn($x) => $x["stagione"] >= RSQ_STAGIONE_ASSIST)), $criterio, $desc),
            ];
        }
        $record[] = $r;
    };
    $val = fn($r) => [$r["valore"]];

    // ── Singola partita ──
    $fanta = array_map(fn($p) => $p + ["valore" => $p["ftotale"]], $partite);
    $add("fanta_max", "partita", "fanta", "Miglior fantarisultato", "Punteggio più alto in una partita", 1, $fanta, $val, true);
    $add("fanta_min", "partita", "fanta", "Peggior fantarisultato", "Punteggio più basso in una partita", 1,
         array_values(array_filter($fanta, fn($p) => $p["valore"] > 0)), $val, false);
    $scarto = fn(string $segno) => array_values(array_map(fn($p) => $p + ["valore" => abs($p["golf"] - $p["gols"])],
        array_filter($partite, fn($p) => $p["segno"] === $segno && $p["golf"] !== $p["gols"])));
    $criterioScarto = fn($r) => [$r["valore"], round(abs($r["ftotale"] - $r["ftotale_a"]), 2)];
    $add("vittoria_larga", "partita", "risultato", "Vittoria più larga",
         "Maggior scarto reti; a parità, scarto di fantapunti", 0, $scarto("V"), $criterioScarto, true);
    $add("sconfitta_peggiore", "partita", "risultato", "Peggior sconfitta",
         "Maggior scarto reti subito; a parità, scarto di fantapunti", 0, $scarto("P"), $criterioScarto, true);

    // ── Stagione (classifica di campionato) ──
    $stagioniClassifica = [];
    if (!$champ) {
        $gen = [];
        foreach (query_all("SELECT stagione, id_squadra, partiteg, punti, vinte, perse, golf, gols, media
                            FROM NEW_GENERALE WHERE partiteg > 0") as $r) {
            $st = (int) $r["stagione"];
            $s = $squadre["$st-" . (int) $r["id_squadra"]];
            $stagioniClassifica[$st] = true;
            $gen[] = ["chiave" => $s["chiave"], "squadra" => $s["nome"], "logo" => $s["logo"], "stagione" => $st,
                      "partite" => (int) $r["partiteg"], "in_corso" => $st === $inCorso, "_r" => $r];
        }
        $righe = function (string $campo, bool $conInCorso) use ($gen): array {
            $out = [];
            foreach ($gen as $x) {
                if ($x["in_corso"] && !$conInCorso) continue;
                $v = $campo === "media" ? (float) $x["_r"]["media"] : (int) $x["_r"][$campo];
                if ($campo === "media" && $v <= 0) continue;
                unset($x["_r"]);
                $out[] = $x + ["valore" => $v];
            }
            return $out;
        };
        foreach ([["punti", "punti", "Punti in classifica"], ["golf", "reti realizzate", "Gol fatti"], ["gols", "reti subite", "Gol subiti"],
                  ["vinte", "vittorie", "Partite vinte"], ["perse", "sconfitte", "Partite perse"]] as [$campo, $nome, $descr]) {
            $di = $campo === "punti" ? "di punti" : "di $nome";
            $add("{$campo}_max", "campionato", "stagione", "Maggior numero $di", "$descr in un campionato", 0, $righe($campo, true), $val, true);
            $add("{$campo}_min", "campionato", "stagione", "Minor numero $di", "$descr in un campionato concluso", 0, $righe($campo, false), $val, false);
        }
        $medie = $righe("media", false);
        $descrMedia = "di fantapunti a partita in un campionato concluso";
    } else {
        $acc = [];
        foreach ($partite as $p) {
            if ($p["stagione"] === $inCorso) continue;
            $k = $p["chiave"] . "|" . $p["stagione"];
            $acc[$k] ??= ["chiave" => $p["chiave"], "squadra" => $p["squadra"], "logo" => $p["logo"], "stagione" => $p["stagione"], "_f" => []];
            $acc[$k]["_f"][] = $p["ftotale"];
        }
        $medie = [];
        foreach ($acc as $x) {
            $n = count($x["_f"]);
            if ($n < RSQ_MIN_PARTITE_CHAMP) continue;
            $medie[] = array_diff_key($x, ["_f" => 1]) + ["partite" => $n, "in_corso" => false, "valore" => round(array_sum($x["_f"]) / $n, 2)];
        }
        $descrMedia = "di fantapunti a partita in una edizione, minimo " . RSQ_MIN_PARTITE_CHAMP . " partite";
    }

    // ── Serie ──
    $add("serie_utili", "serie", "serie", "Risultati utili consecutivi", "Vittorie e pareggi di fila, anche su più stagioni", 0,
         rsq_serie($partite, ["V", "N"]), $val, true);
    $add("serie_vittorie", "serie", "serie", "Vittorie consecutive", "Anche su più stagioni", 0, rsq_serie($partite, ["V"]), $val, true);
    $add("serie_sconfitte", "serie", "serie", "Sconfitte consecutive", "Anche su più stagioni", 0, rsq_serie($partite, ["P"]), $val, true);

    // ── Fantamedia ──
    $add("media_max", "fantamedia", "stagione", "Miglior fantamedia", "Media più alta $descrMedia", 2, $medie, $val, true);
    $add("media_min", "fantamedia", "stagione", "Peggior fantamedia", "Media più bassa $descrMedia", 2, $medie, $val, false);

    $stagioniPartite = array_values(array_unique(array_column($partite, "stagione")));
    $stagioniClassifica = array_keys($stagioniClassifica);
    sort($stagioniClassifica);
    return [
        "stagioni_partite"    => $stagioniPartite,
        "stagioni_classifica" => $stagioniClassifica,
        "stagione_in_corso"   => $inCorso,
        "stagione_assist"     => RSQ_STAGIONE_ASSIST,
        "record"              => $record,
    ];
}
