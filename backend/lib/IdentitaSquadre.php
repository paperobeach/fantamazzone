<?php
// ============================================================
// backend/lib/IdentitaSquadre.php
//
// IDENTITÀ di una squadra ATTRAVERSO LE STAGIONI (record di squadra, analisi
// finanziaria). L'id squadra vale solo dentro la stagione e nessun altro dato è
// stabile da solo: il login può cambiare o mancare in NEW_UTENZE nelle stagioni
// storiche, una squadra può avere più login, il nome può cambiare.
// Due squadre di stagioni diverse sono quindi la stessa se hanno, in ordine:
//   1. lo stesso nome (senza maiuscole, spazi, accenti e punteggiatura);
//   2. lo stesso login principale (il primo in ordine alfabetico);
//   3. un altro login in comune.
// Il collegamento si propaga (A = B e B = C => A = C), ma due squadre presenti
// nella STESSA stagione non vengono mai unite.
// Per i casi che restano fuori (cambio sia di nome sia di login) c'è IS_ALIAS.
//
// Va incluso DOPO connect.php (usa query_all).
// ============================================================

/** Login cambiati nel tempo: vecchia utenza => utenza attuale (vedi Script DB/migrazione_albo_champions.sql). */
const IS_ALIAS = ["longobarda" => "longo"];   // Longobarda: 'longobarda' fino al 2013, 'longo' dal 2014

/** Login confrontabile: senza maiuscole/spazi, con gli alias. */
function is_norm_utenza(string $utenza): string
{
    $u = strtolower(trim($utenza));
    return IS_ALIAS[$u] ?? $u;
}

/** Nome confrontabile: solo lettere (senza accenti) e cifre, minuscole. */
function is_norm_nome(string $nome): string
{
    $n = html_entity_decode($nome, ENT_QUOTES | ENT_HTML5, "UTF-8");
    $n = strtr($n, ["à" => "a", "á" => "a", "è" => "e", "é" => "e", "ì" => "i", "í" => "i", "ò" => "o", "ó" => "o", "ù" => "u", "ú" => "u",
                    "À" => "a", "Á" => "a", "È" => "e", "É" => "e", "Ì" => "i", "Í" => "i", "Ò" => "o", "Ó" => "o", "Ù" => "u", "Ú" => "u"]);
    return preg_replace('/[^a-z0-9]/', '', strtolower($n));
}

/**
 * Tutte le squadre di tutte le stagioni.
 * @return array "stagione-id" => { chiave, stagione, id, nome, logo, utenze[] }
 *         chiave = "stagione-id" dell'ultima stagione della squadra, uguale in tutte le sue stagioni
 */
function is_squadre(): array
{
    $utenze = [];
    foreach (query_all("SELECT DISTINCT stagione, id, utenza FROM NEW_UTENZE ORDER BY stagione, id, utenza") as $u) {
        $n = is_norm_utenza((string) $u["utenza"]);
        if ($n !== "") $utenze[(int) $u["stagione"] . "-" . (int) $u["id"]][$n] = true;
    }
    $out = [];
    // NEW_GENERALE copre le stagioni storiche prive di righe in NEW_SQUADRE; nome e logo di NEW_SQUADRE prevalgono
    foreach (["SELECT stagione, id_squadra AS id, squadra AS nome, logo FROM NEW_GENERALE",
              "SELECT stagione, id, nome, logo FROM NEW_SQUADRE"] as $sql) {
        foreach (query_all($sql) as $r) {
            $k = (int) $r["stagione"] . "-" . (int) $r["id"];
            $nome = trim((string) $r["nome"]);
            $logo = trim((string) $r["logo"]);
            $out[$k] = [
                "stagione" => (int) $r["stagione"], "id" => (int) $r["id"],
                "nome"     => $nome !== "" ? $nome : ($out[$k]["nome"] ?? "Squadra " . (int) $r["id"]),
                "logo"     => $logo !== "" ? $logo : ($out[$k]["logo"] ?? null),
                "utenze"   => array_map("strval", array_keys($utenze[$k] ?? [])),
            ];
        }
    }
    // Dalla stagione più recente: il collegamento parte dai dati attuali
    uasort($out, fn($a, $b) => [$b["stagione"], $a["id"]] <=> [$a["stagione"], $b["id"]]);

    $gruppoDi = []; $gruppi = [];   // k => gruppo; gruppo => stagione => k
    foreach ($out as $k => $s) { $gruppoDi[$k] = $k; $gruppi[$k] = [$s["stagione"] => $k]; }

    $collega = function (callable $chiavi) use ($out, &$gruppoDi, &$gruppi) {
        $visti = [];   // valore => squadre che lo hanno, una per gruppo
        foreach ($out as $k => $s) {
            foreach ($chiavi($s) as $v) {
                if ($v === "") continue;
                foreach ($visti[$v] ?? [] as $altro) {
                    $a = $gruppoDi[$altro]; $b = $gruppoDi[$k];
                    if ($a === $b) continue 2;
                    if (array_intersect_key($gruppi[$a], $gruppi[$b])) continue;   // insieme nella stessa stagione: diverse
                    foreach ($gruppi[$b] as $st => $x) { $gruppi[$a][$st] = $x; $gruppoDi[$x] = $a; }
                    unset($gruppi[$b]);
                    continue 2;
                }
                $visti[$v][] = $k;
            }
        }
    };
    $collega(fn($s) => [is_norm_nome($s["nome"])]);
    $collega(fn($s) => array_slice($s["utenze"], 0, 1));
    $collega(fn($s) => array_slice($s["utenze"], 1));
    $collega(fn($s) => $s["utenze"]);

    foreach ($gruppi as $membri) {
        $chiave = $membri[max(array_keys($membri))];
        foreach ($membri as $k) $out[$k]["chiave"] = $chiave;
    }
    return $out;
}

/**
 * Squadra a cui appartiene un login citato in una stagione (albo d'oro).
 * Nell'ordine: login della stagione; squadra della stagione il cui nome lo contiene
 * (login assente in NEW_UTENZE, es. 'lucky' => "Lucky Luciano"); stesso login in
 * un'altra stagione, la più vicina. Se non c'è nulla restituisce "u:<login>".
 */
function is_chiave_utenza(array $squadre, int $stagione, string $utenza): string
{
    $u = is_norm_utenza($utenza);
    $perNome = []; $vicina = null;
    foreach ($squadre as $s) {
        $suo = in_array($u, $s["utenze"], true);
        if ($s["stagione"] === $stagione) {
            if ($suo) return $s["chiave"];
            if (!$s["utenze"] && strlen($u) >= 3 && str_contains(is_norm_nome($s["nome"]), is_norm_nome($u))) $perNome[] = $s["chiave"];
        } elseif ($suo && ($vicina === null || abs($s["stagione"] - $stagione) < abs($vicina["stagione"] - $stagione))) {
            $vicina = $s;
        }
    }
    if (count($perNome) === 1) return $perNome[0];
    return $vicina["chiave"] ?? "u:$u";
}

/** Nome e logo più recenti di ogni squadra e tutti i suoi login: chiave => { nome, logo, ultima_stagione, utenze[] }. */
function is_ultimi_nomi(array $squadre): array
{
    usort($squadre, fn($a, $b) => $a["stagione"] <=> $b["stagione"]);
    $out = [];
    foreach ($squadre as $s) {
        $prec = $out[$s["chiave"]] ?? ["logo" => null, "utenze" => []];
        $out[$s["chiave"]] = [
            "nome" => $s["nome"],
            "logo" => $s["logo"] ?? $prec["logo"],
            "ultima_stagione" => $s["stagione"],
            "utenze" => array_values(array_unique(array_merge($prec["utenze"], $s["utenze"]))),
        ];
    }
    return $out;
}
