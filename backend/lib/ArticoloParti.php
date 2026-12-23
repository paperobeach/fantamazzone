<?php
// ============================================================
// backend/lib/ArticoloParti.php
//
// Struttura in 4 parti del racconto di ogni partita (presentazione,
// svolgimento, conclusioni, prossima partita):
//   - indicazioni di base di ogni parte;
//   - ulteriori istruzioni della redazione (NEW_AI_ISTRUZIONI_PARTI,
//     gestite da "Profili ed episodi" → "Parti dell'articolo");
//   - dati aggiuntivi delle schede partita calcolati dal DB.
//
// Sola lettura e deterministico (il prompt ha un hash). Incluso da
// ArticoloNarrativa.php: usa query_all, art_tabella_presente, arn_*.
// ============================================================

const ARP_MAX_CARATTERI = 1500;

/** Le 4 parti, nell'ordine di scrittura: codice → titolo (solo per la gestione) e indicazioni di base. */
function arp_parti(): array
{
    return [
        "presentazione" => [
            "titolo" => "Presentazione della partita",
            "base" =>
                "- Inventa il meteo e le condizioni del campo, coerenti con il periodo indicato in «DATE DI SERIE A»; l'ironia è ammessa ma non obbligatoria.\n"
              . "- Le due formazioni: modulo adottato, se è abituale o no per la squadra, giocatori di rilievo assenti.\n"
              . "- Stato delle due squadre: classifica, ultimo risultato in campionato, forma, ultima partita tra le due e storico degli incontri.\n"
              . "- Il totale dei crediti degli 11 titolari che scendono in campo.\n"
              . "- Aneddoti tra le due squadre solo se presenti nei dati (facoltativi).",
        ],
        "svolgimento" => [
            "titolo" => "Svolgimento della partita",
            "base" =>
                "- Segui il calendario di Serie A e metti in evidenza quando una delle due squadre ottiene bonus o malus rilevanti (gol, rigori sbagliati o parati, espulsioni, autogol).\n"
              . "- NON ripetere il costo dei giocatori: citalo, con ironia, solo per due o più gol, espulsioni e rigori sbagliati (righe con «CITA IL COSTO»).\n"
              . "- NON ripetere il fantavoto dei giocatori né i punteggi parziali o totali delle squadre.\n"
              . "- Individua il momento cruciale (riga «MOMENTO CRUCIALE»): il bonus/malus che ha deciso un risultato in bilico oppure, a risultato netto, quando il divario è cresciuto.\n"
              . "- Mercato di riparazione: se la scheda ha righe «MERCATO», dai risalto ai bonus/malus di chi è stato acquistato o ceduto, con ironia (un ceduto che segna altrove, un nuovo arrivo che fa danni).",
        ],
        "conclusioni" => [
            "titolo" => "Conclusioni della partita",
            "base" =>
                "- Risultato finale, in breve e con ironia.\n"
              . "- Possibili errori tattici alla luce dei bonus rimasti in panchina, con ironia.\n"
              . "- Colpi di fortuna (es. subentri dalla panchina), se determinanti per la vittoria, con ironia.\n"
              . "- Come si muove la classifica per le due squadre.\n"
              . "- Se una squadra è prima o ultima, cita la stagione in cui era già stata in quella posizione alla stessa giornata (riga «PRECEDENTE IN CLASSIFICA»).",
        ],
        "prossima" => [
            "titolo" => "Prossima partita",
            "base" =>
                "- In sintesi: il prossimo avversario di ciascuna squadra e la sua posizione in classifica.\n"
              . "- Con ironia, i possibili scenari (es. una sconfitta contro una concorrente diretta per il primo posto o in coda).\n"
              . "- Aneddoti e precedenti con il prossimo avversario solo se presenti (facoltativi).",
        ],
    ];
}

/** Ulteriori istruzioni salvate, per parte (vuoto se la tabella non esiste). */
function arp_istruzioni($conn): array
{
    if (!art_tabella_presente($conn, "NEW_AI_ISTRUZIONI_PARTI")) return [];
    $out = [];
    foreach (query_all("SELECT parte, testo FROM NEW_AI_ISTRUZIONI_PARTI") as $r) {
        $t = trim(str_replace(["\r\n", "\r"], "\n", (string) $r["testo"]));
        if ($t !== "") $out[$r["parte"]] = mb_substr($t, 0, ARP_MAX_CARATTERI);
    }
    return $out;
}

/** Blocco del prompt di sistema con la struttura in 4 parti e le istruzioni della redazione. */
function arp_prompt(array $extra): string
{
    $t = "STRUTTURA DEL RACCONTO DI OGNI PARTITA (obbligatoria)\n"
       . "Ogni partita si racconta in quattro momenti consecutivi, nell'ordine qui sotto, come un unico testo scorrevole: "
       . "NON scrivere i titoli delle parti, né numeri, etichette o intertitoli che le separino. Passa dall'una all'altra con frasi di raccordo. "
       . "Usa solo i dati disponibili: ciò che manca si salta.\n";
    $n = 0;
    foreach (arp_parti() as $codice => $p) {
        $n++;
        $t .= "\nParte $n - " . $p["titolo"] . "\n" . $p["base"] . "\n";
        if (!empty($extra[$codice])) {
            $t .= "Ulteriori istruzioni della redazione per questa parte (prevalgono sulle indicazioni qui sopra, non sulle regole sui dati):\n" . $extra[$codice] . "\n";
        }
    }
    return $t . "\n";
}

/** Periodo delle partite di Serie A della giornata, per meteo e campo. */
function arp_periodo(array $slots): string
{
    $date = [];
    foreach ($slots as $s) {
        $ts = strtotime(substr((string) $s["key"], 0, 10));
        if ($ts) $date[] = $ts;
    }
    if (!$date) return "";
    $da = date("d/m/Y", min($date));
    $a  = date("d/m/Y", max($date));
    return "DATE DI SERIE A: " . ($da === $a ? $da : "dal $da al $a");
}

/**
 * Momento cruciale: i bonus/malus senza i quali (a parità del resto) l'esito
 * sarebbe cambiato; altrimenti lo slot di Serie A in cui il divario è cresciuto di più.
 * Ritorna le righe di testo per la scheda.
 */
function arp_momento_cruciale(array $inc, array $giocatori, array $slotsOrd, array $nomi, ?array $cfg): array
{
    [$idA, $idB] = array_keys($nomi);
    $gA = (int) $inc["ga"]; $gB = (int) $inc["gb"];
    $esito = $gA <=> $gB;
    $righe = [];

    if ($cfg !== null) {
        $trovati = [];
        foreach ([$idA, $idB] as $id) {
            foreach ($giocatori[$id] as $p) {
                if ($p["ufficio"] || !$p["giocata"] || arn_bonus_importanti($p) === "") continue;
                $delta = $p["totale"] - $p["voto"];
                if (abs($delta) < 0.5) continue;
                $fa = (float) $inc["fa"] - ($id === $idA ? $delta : 0);
                $fb = (float) $inc["fb"] - ($id === $idB ? $delta : 0);
                $e = CalcolatoreVoti::applicaRegoleGolPartita($fa, $fb,
                        arn_gol_fascia($fa, $cfg["fasce"]), arn_gol_fascia($fb, $cfg["fasce"]), $cfg["regole"]);
                $na = (int) $e["golf_casa"]; $nb = (int) $e["golf_ospite"];
                if (($na <=> $nb) === $esito) continue;
                $trovati[] = [
                    "key" => $p["slot"]["key"] ?? "9999",
                    "testo" => "MOMENTO CRUCIALE: " . $p["nome"] . " (" . $nomi[$id] . "), " . arn_bonus_importanti($p)
                             . ($p["slot"] ? " in " . $p["slot"]["partita"] . " (" . $p["slot"]["label"] . ")" : "")
                             . ($p["subentrato"] ? ", da SUBENTRATO" : "")
                             . ": senza, a parità del resto, sarebbe finita $na-$nb invece di $gA-$gB.",
                ];
            }
        }
        usort($trovati, fn($x, $y) => strcmp($y["key"], $x["key"]));   // il più tardivo per primo
        foreach (array_slice($trovati, 0, 3) as $t) $righe[] = $t["testo"];
        if ($righe) return $righe;
    }

    // Nessun bonus decisivo da solo: quando il divario è cresciuto di più a favore di chi ha vinto
    $verso = $esito !== 0 ? $esito : ((float) $inc["fa"] <=> (float) $inc["fb"]);
    $best = null; $max = 0.0;
    foreach ($slotsOrd as $s) {
        $cresce = ((float) $s["diff"] - (float) $s["prima"]) * ($verso ?: 1);
        if ($cresce > $max) { $max = $cresce; $best = $s; }
    }
    if ($best !== null) {
        $righe[] = "MOMENTO CRUCIALE: " . (abs($gA - $gB) >= 2 ? "risultato netto; " : "nessun singolo bonus decisivo da solo; ")
                 . "lo strappo più grande arriva con " . ($best["partita"] !== "" ? $best["partita"] . " (" . $best["label"] . ")" : $best["label"]) . ".";
    }
    return $righe;
}

/** Bonus di Serie A rimasti in panchina (non entrati nel punteggio). */
function arp_panchina(array $form, array $giocatori, array $vsa, array $nomi): array
{
    $righe = [];
    foreach ($nomi as $id => $nome) {
        $contati = [];
        foreach ($giocatori[$id] as $p) if ($p["giocata"] || $p["ufficio"]) $contati[$p["id"]] = true;
        $voci = [];
        foreach (($form[$id] ?? []) as $f) {
            $gid = (int) $f["id_giocatore"];
            $v = $vsa[$gid] ?? null;
            if ((int) $f["maglia"] <= 11 || isset($contati[$gid]) || $v === null) continue;
            $b = arn_bonus_testo(["reti" => (int) $v["gf"], "assist" => (int) $v["ass"], "rig_par" => (int) $v["rp"],
                                  "rig_seg" => (int) $v["rf"], "rig_sba" => 0, "autogol" => 0, "esp" => 0, "amm" => 0]);
            $voto = $v["voto"] !== null ? (float) $v["voto"] : null;
            if ($b === "" && ($voto === null || $voto < 7)) continue;
            $voci[] = trim((string) $f["giocatore"]) . " (" . ($b !== "" ? $b : "voto " . arn_n($voto, 1)) . ")";
        }
        if ($voci) $righe[] = "BONUS RIMASTI IN PANCHINA di $nome: " . implode(", ", array_slice($voci, 0, 4));
    }
    return $righe;
}

/** Mercato di riparazione: nuovi acquisti con bonus/malus ed ex ceduti che ne producono altrove. */
function arp_mercato(int $stagione, int $giornata, array $giocatori, array $vsa, array $nomi, array $sq): array
{
    if (!rs_tabella_esiste()) return [];
    $periodi = [];
    foreach (query_all("SELECT id_giocatore, id_squadra, da_giornata, a_giornata FROM NEW_ROSA_STORICO
                        WHERE stagione = $stagione") as $r) {
        $periodi[(int) $r["id_giocatore"]][] = [(int) $r["id_squadra"], (int) $r["da_giornata"],
                                                $r["a_giornata"] === null ? null : (int) $r["a_giornata"]];
    }
    $inRosa = function (int $gid) use ($periodi, $giornata): ?int {
        foreach ($periodi[$gid] ?? [] as [$s, $da, $a]) if ($giornata >= $da && ($a === null || $giornata <= $a)) return $s;
        return null;
    };
    $righe = [];
    foreach ($nomi as $id => $nome) {
        // nuovi acquisti
        foreach ($giocatori[$id] as $p) {
            $bm = arn_bonus_importanti($p);
            if ($bm === "") continue;
            foreach ($periodi[$p["id"]] ?? [] as [$s, $da, $a]) {
                if ($s !== $id || $da <= 1 || $giornata < $da || ($a !== null && $giornata > $a)) continue;
                $ex = "";
                foreach ($periodi[$p["id"]] as [$s2, $da2, $a2]) {
                    if ($s2 !== $id && $a2 !== null && $a2 < $da) $ex = ", ceduto in precedenza da " . ($sq[$s2]["nome"] ?? "un'altra squadra");
                }
                $righe[] = "MERCATO - NUOVO ACQUISTO: " . $p["nome"] . " ($nome, in rosa dalla giornata $da$ex): $bm";
            }
        }
        // ceduti da questa squadra che oggi producono bonus/malus in Serie A
        foreach ($periodi as $gid => $lista) {
            $v = $vsa[$gid] ?? null;
            if ($v === null || $inRosa($gid) === $id) continue;
            foreach ($lista as [$s, $da, $a]) {
                if ($s !== $id || $a === null || $a >= $giornata) continue;
                $bm = arn_bonus_importanti(["reti" => (int) $v["gf"], "autogol" => (int) $v["au"], "rig_sba" => (int) $v["rs"],
                                            "rig_seg" => (int) $v["rf"], "rig_par" => (int) $v["rp"], "esp" => (int) $v["esp"]]);
                if ($bm === "") break;
                $nomeG = arn_nomi_giocatori($stagione, [$gid])[$gid]["nome"] ?? "giocatore $gid";
                $ora = $inRosa($gid);
                $righe[] = "MERCATO - CEDUTO: $nomeG (ceduto da $nome, " . ($ora !== null ? "oggi nella rosa di " . ($sq[$ora]["nome"] ?? "un'altra squadra") : "oggi svincolato")
                         . ") in Serie A: $bm";
                break;
            }
        }
    }
    return array_slice($righe, 0, 6);
}

/**
 * Per chi è primo o ultimo dopo la giornata: l'ultima stagione passata in cui lo stesso
 * allenatore (utenza) occupava quella posizione alla stessa giornata.
 */
function arp_precedenti_classifica(int $stagione, int $giornata, array $posDopo, array $nomi, array $sq): array
{
    static $cache = [];
    $n = count($posDopo);
    $righe = [];
    foreach ($nomi as $id => $nome) {
        $pos = $posDopo[$id] ?? null;
        if ($n < 2 || ($pos !== 1 && $pos !== $n)) continue;
        $utenza = mb_strtolower(trim((string) ($sq[$id]["utenza"] ?? "")));
        if ($utenza === "") continue;
        if (!isset($cache["$stagione-$giornata"])) {
            $per = [];
            foreach (query_all("SELECT r.stagione, r.giornata, r.id_squadra, r.golf, r.gols, r.punti, LOWER(u.utenza) AS utenza
                                FROM NEW_RISULTATI r
                                JOIN NEW_UTENZE u ON u.id = r.id_squadra AND u.stagione = r.stagione
                                WHERE r.stagione < $stagione AND r.giornata <= $giornata") as $r) {
                $per[(int) $r["stagione"]][] = $r;
            }
            krsort($per);
            $cache["$stagione-$giornata"] = $per;
        }
        $primo = $pos === 1;
        $trovata = null; $piuVecchia = null;
        foreach ($cache["$stagione-$giornata"] as $anno => $righeAnno) {
            if (max(array_map(fn($r) => (int) $r["giornata"], $righeAnno)) < $giornata) continue;
            $piuVecchia = $anno;
            [$p] = arn_classifica_a($righeAnno, $giornata);
            foreach ($righeAnno as $r) {
                if (trim($r["utenza"]) !== $utenza) continue;
                $suo = $p[(int) $r["id_squadra"]] ?? null;
                if ($suo === ($primo ? 1 : count($p))) $trovata = $anno;
                break;
            }
            if ($trovata !== null) break;
        }
        if ($piuVecchia === null) continue;
        $dove = $primo ? "primo" : "ultimo";
        $righe[] = "PRECEDENTE IN CLASSIFICA: $nome ora è $dove dopo la giornata $giornata; " . ($trovata !== null
            ? "era $dove alla stessa giornata l'ultima volta nella stagione $trovata."
            : "non era mai stato $dove alla stessa giornata nelle stagioni registrate (dal $piuVecchia).");
    }
    return $righe;
}

/** Prossimo turno di campionato delle due squadre, con classifica dopo la giornata e precedenti. */
function arp_prossima($conn, int $stagione, int $giornata, array $posDopo, array $ptDopo, array $nomi, array $sq): array
{
    $g = $giornata + 1;
    $cal = [];
    $diPos = [];
    foreach (query_all("SELECT squadra, posizione FROM NEW_CALENDARIO WHERE stagione = $stagione AND giornata = $g") as $r) {
        $cal[(int) $r["squadra"]] = (int) $r["posizione"];
        $diPos[(int) $r["posizione"]] = (int) $r["squadra"];
    }
    if (!$cal) return ["PROSSIMA PARTITA: nessun turno di campionato successivo in calendario."];
    $n = count($posDopo);
    $vetta = $ptDopo ? max($ptDopo) : 0;
    $fondo = $ptDopo ? min($ptDopo) : 0;
    $stato = fn(int $id) => isset($posDopo[$id])
        ? $posDopo[$id] . "° su $n con " . ($ptDopo[$id] ?? 0) . " pt" : "senza classifica";

    $righe = [];
    $fatte = [];
    foreach ($nomi as $id => $nome) {
        if (!isset($cal[$id]) || isset($fatte[$id])) continue;
        $pos = $cal[$id];
        $avv = $diPos[$pos % 2 === 1 ? $pos + 1 : $pos - 1] ?? null;
        if ($avv === null) continue;
        $fatte[$avv] = true;
        $pt = $ptDopo[$id] ?? 0;
        $t = "PROSSIMA PARTITA (giornata $g): $nome (" . $stato($id) . "; " . ($vetta - $pt) . " pt dalla vetta, " . ($pt - $fondo) . " pt sull'ultima) contro "
           . ($sq[$avv]["nome"] ?? "avversaria") . " (" . $stato($avv) . ")";
        if (abs($pt - ($ptDopo[$avv] ?? 0)) <= 3) $t .= " - SCONTRO DIRETTO";
        // storico fino alla giornata appena giocata compresa
        $sc = arn_scontri($conn, $stagione, $g, $id, $avv, $sq);
        $t .= ". " . arn_testo_scontri($sc, $nome, $sq[$avv]["nome"] ?? "avversaria");
        $righe[] = $t;
    }
    return $righe;
}
