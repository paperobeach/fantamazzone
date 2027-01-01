<?php
// ============================================================
// backend/lib/AnalisiFinanziaria.php
//
// BILANCIO DELLE SQUADRE su tutte le stagioni (Dashboard lega > Analisi
// finanziaria): quote di iscrizione versate e premi incassati.
//
//   uscite  FIN_QUOTA per ogni stagione disputata
//   entrate premi per 1° e 2° posto in campionato e per la Champions vinta,
//           dall'albo d'oro (NEW_ALBO_ORO: CAMP 1 / CAMP 2 / CHAMP 1)
//
// Gli importi sono unici per tutte le stagioni: per cambiarli basta modificare
// le costanti qui sotto (il front end li legge dalla risposta).
//
// Una stagione concorre al bilancio solo se nel DB c'è l'elenco delle squadre
// partecipanti (NEW_SQUADRE / NEW_GENERALE): senza, si conterebbero i premi ma
// non le quote. Quelle presenti solo nell'albo sono escluse e segnalate, come
// le stagioni concluse a cui manca un premio nell'albo.
//
// Va incluso DOPO connect.php.
// ============================================================

require_once __DIR__ . "/StatoGiornata.php";
require_once __DIR__ . "/IdentitaSquadre.php";

const FIN_QUOTA = 70;
const FIN_PREMI = ["primo" => 270, "secondo" => 70, "champions" => 220];   // euro

function fin_bilancio(): array
{
    global $conn;
    $squadre = is_squadre();
    $nomi    = is_ultimi_nomi($squadre);
    $ultima  = sg_ultima_stagione();
    $inCorso = sg_stato_corrente($ultima)["in_corso"] ? $ultima : null;

    $iscritte = [];   // stagione => chiave => true
    foreach ($squadre as $s) $iscritte[$s["stagione"]][$s["chiave"]] = true;

    $premi = [];      // stagione => tipo => chiave
    $rT = mysqli_query($conn, "SHOW TABLES LIKE 'NEW_ALBO_ORO'");
    if ($rT && mysqli_num_rows($rT) > 0) {
        foreach (query_all("SELECT stagione, UPPER(competizione) AS comp, posizione, utenza FROM NEW_ALBO_ORO
                            WHERE posizione IN (1, 2)") as $a) {
            $tipo = ["CAMP1" => "primo", "CAMP2" => "secondo", "CHAMP1" => "champions"][$a["comp"] . (int) $a["posizione"]] ?? null;
            if ($tipo !== null) $premi[(int) $a["stagione"]][$tipo] = is_chiave_utenza($squadre, (int) $a["stagione"], (string) $a["utenza"]);
        }
    }

    $stagioni = array_keys($iscritte);
    sort($stagioni);
    $escluse = array_values(array_diff(array_keys($premi), $stagioni));
    sort($escluse);

    $mancanti = [];
    foreach ($stagioni as $st) {
        $m = array_values(array_diff(array_keys(FIN_PREMI), array_keys($premi[$st] ?? [])));
        if ($m && $st !== $inCorso) $mancanti[] = ["stagione" => $st, "premi" => $m];
    }

    // Chi ha vinto un premio senza risultare iscritto compare comunque (senza quota)
    $chiavi = [];
    foreach ($stagioni as $st) foreach (array_merge(array_keys($iscritte[$st]), array_values($premi[$st] ?? [])) as $c) $chiavi[$c] = true;

    $out = [];
    foreach (array_keys($chiavi) as $c) {
        $c = (string) $c;
        $r = [
            "chiave" => $c, "nome" => $nomi[$c]["nome"] ?? substr($c, 2), "logo" => $nomi[$c]["logo"] ?? null,
            "utenze" => $nomi[$c]["utenze"] ?? [],
            "attiva" => isset($iscritte[$ultima][$c]), "stagioni" => 0, "uscite" => 0, "entrate" => 0, "saldo" => 0,
            "premi" => ["primo" => 0, "secondo" => 0, "champions" => 0], "andamento" => [],
        ];
        foreach ($stagioni as $st) {
            $quota = isset($iscritte[$st][$c]) ? FIN_QUOTA : 0;
            $vinti = array_values(array_filter(array_keys(FIN_PREMI), fn($t) => ($premi[$st][$t] ?? null) === $c));
            $entrate = array_sum(array_map(fn($t) => FIN_PREMI[$t], $vinti));
            if ($quota > 0) $r["stagioni"]++;
            foreach ($vinti as $t) $r["premi"][$t]++;
            $r["uscite"]  += $quota;
            $r["entrate"] += $entrate;
            $r["saldo"]   += $entrate - $quota;
            $r["andamento"][] = [
                "stagione" => $st, "iscritta" => $quota > 0, "quota" => $quota, "premi" => $vinti,
                "entrate" => $entrate, "netto" => $entrate - $quota, "saldo" => $r["saldo"],
            ];
        }
        $out[] = $r;
    }
    usort($out, fn($a, $b) => [$b["saldo"], $b["entrate"], $a["nome"]] <=> [$a["saldo"], $a["entrate"], $b["nome"]]);

    return [
        "importi"           => ["quota" => FIN_QUOTA] + FIN_PREMI,
        "stagioni"          => $stagioni,
        "stagione_in_corso" => $inCorso,
        "stagioni_escluse"  => $escluse,
        "premi_mancanti"    => $mancanti,
        "totali"            => ["quote" => array_sum(array_column($out, "uscite")), "premi" => array_sum(array_column($out, "entrate"))],
        "squadre"           => $out,
    ];
}
