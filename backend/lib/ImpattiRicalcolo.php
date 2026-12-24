<?php
// ============================================================
// backend/lib/ImpattiRicalcolo.php
//
// Supporto al RICALCOLO CORRETTIVO di una giornata già chiusa
// (backend/admin/calcolo_giornata.php, modalita = "anteprima" |
// "ricalcolo_chiusa").
//
// Il ricalcolo correttivo riguarda SOLO il campionato della giornata
// selezionata (NEW_VOTI + NEW_RISULTATI) e, per coerenza, le tabelle
// aggregate (statistiche, classifica generale, Top/Flop 11).
// Le altre competizioni (Champions League, All Star Game, mercati, ...)
// NON vengono modificate: la loro gestione applicativa è demandata a
// release successive. In compenso l'anteprima (e la risposta
// dell'applicazione) espone i POTENZIALI IMPATTI su di esse, calcolati
// qui in sola lettura.
//
// Funzioni principali:
//   rc_confronto_partite()      risultati del campionato prima/dopo
//   rc_confronto_giocatori()    voti/punteggi dei giocatori prima/dopo
//   rc_confronto_classifica()   classifica generale prima/dopo
//   rc_impatti_altre_competizioni()  elenco impatti sulle altre competizioni
//
// Tutte le funzioni leggono dal DB tramite query_all()/query_one()
// (definite in connect.php) e non scrivono nulla.
// ============================================================

require_once __DIR__ . "/ChampionsCalendario.php";
require_once __DIR__ . "/FormazioniChampions.php";
require_once __DIR__ . "/AllStarGame.php";
require_once __DIR__ . "/RosaStorico.php";

/** Numero massimo di righe di dettaglio giocatori restituite dall'anteprima. */
const RC_MAX_DETTAGLIO_GIOCATORI = 300;

/** Differenza minima per considerare cambiato un punteggio (colonne decimal con 1-2 decimali). */
const RC_TOLLERANZA_PUNTEGGIO = 0.009;
const RC_TOLLERANZA_PUNTEGGIO_1DEC = 0.049;

// ------------------------------------------------------------
// Utilità
// ------------------------------------------------------------

/** Punti in classifica (3/1/0) a partire dai gol. */
function rc_punti_da_gol(int $golf, int $gols): int
{
    if ($golf > $gols)  return 3;
    if ($golf === $gols) return 1;
    return 0;
}

/** Segno della partita dal punto di vista di chi ha segnato $golf. */
function rc_segno(int $golf, int $gols): string
{
    return $golf > $gols ? "V" : ($golf === $gols ? "N" : "P");
}

/** id squadra => nome (con le compagini dell'All Star Game). */
function rc_nomi_squadre(int $stagione): array
{
    $out = [];
    foreach (query_all("SELECT id, nome FROM NEW_SQUADRE WHERE stagione = $stagione") as $r) {
        $out[(int) $r["id"]] = trim((string) $r["nome"]);
    }
    $out[ASG_ID_EST]   = "All Star Game - Est";
    $out[ASG_ID_OVEST] = "All Star Game - Ovest";
    return $out;
}

/** id giocatore => descrizione (le riserve d'ufficio hanno id negativo). */
function rc_nomi_giocatori(int $stagione, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map("intval", $ids), fn($i) => $i > 0)));
    $out = [];
    if (!$ids) return $out;
    $lista = implode(",", $ids);
    // Prima il listone d'asta, poi l'anagrafica storica (rosa + svincolati), che prevale
    foreach (query_all("SELECT id_giocatore AS id, nome AS descrizione FROM NEW_GIOCATORI_BASE_ASTA
                        WHERE stagione = $stagione AND id_giocatore IN ($lista)") as $r) {
        $out[(int) $r["id"]] = trim((string) $r["descrizione"]);
    }
    foreach (query_all("SELECT g.id, g.descrizione FROM " . rs_sql_anagrafica($stagione) . " g
                        WHERE g.id IN ($lista)") as $r) {
        $out[(int) $r["id"]] = trim((string) $r["descrizione"]);
    }
    return $out;
}

// ------------------------------------------------------------
// Composizione del punteggio di squadra (giocatori + modificatori)
// ------------------------------------------------------------

const RC_VOCI_PUNTEGGIO = [
    "giocatori"    => "Punti giocatori",
    "difesa"       => "Mod. difesa (avversaria)",
    "centrocampo"  => "Mod. centrocampo",
    "attacco"      => "Mod. attacco",
    "fattore_casa" => "Fattore casa",
];

/** Valori ricalcolati, arrotondati come vengono salvati a DB. */
function rc_modificatori_nuovi(array $r, int $fattoreCampo): array
{
    return [
        "giocatori"    => round((float) $r["totale_giocatori"], 2),
        "difesa"       => -(int) round(-$r["modificatori"]["difesa"]),
        "centrocampo"  => round((float) $r["modificatori"]["centrocampo"], 1),
        "attacco"      => round((float) $r["modificatori"]["attacco"], 1),
        "fattore_casa" => $fattoreCampo,
    ];
}

/**
 * Confronta una riga risultati a DB con i valori ricalcolati.
 * @return array ['voci' => [...], 'mod_cambiati' => bool]
 */
function rc_confronto_modificatori(array $vecchia, array $nuovo): array
{
    $prima = [
        "giocatori"    => isset($vecchia["ptotale"]) ? (float) $vecchia["ptotale"] : null,
        "difesa"       => -(int) ($vecchia["modificatore_a"] ?? 0),
        "centrocampo"  => (float) ($vecchia["mod_cc"] ?? 0),
        "attacco"      => (float) ($vecchia["mod_att"] ?? 0),
        "fattore_casa" => (int) ($vecchia["fattore_campo"] ?? 0),
    ];
    $voci = [];
    $modCambiati = false;
    foreach (RC_VOCI_PUNTEGGIO as $k => $etichetta) {
        $cambiato = $prima[$k] !== null && abs($prima[$k] - $nuovo[$k]) > RC_TOLLERANZA_PUNTEGGIO_1DEC;
        if ($cambiato && $k !== "giocatori") $modCambiati = true;
        $voci[] = ["voce" => $k, "etichetta" => $etichetta, "prima" => $prima[$k], "dopo" => $nuovo[$k], "cambiato" => $cambiato];
    }
    return ["voci" => $voci, "mod_cambiati" => $modCambiati];
}

// ------------------------------------------------------------
// Risultati del campionato: confronto prima/dopo per partita
// ------------------------------------------------------------

/**
 * @param array $nuove  elenco di partite ricalcolate: ['casa','ospite','ft_casa','ft_ospite','golf_casa','golf_ospite']
 * @return array ['partite' => [...], 'cambiate' => n, 'cambiano_esito' => n]
 */
function rc_confronto_partite(int $stagione, int $giornata, array $nuove): array
{
    $nomi = rc_nomi_squadre($stagione);
    $vecchi = [];
    foreach (query_all("SELECT * FROM NEW_RISULTATI
                        WHERE stagione = $stagione AND giornata = $giornata") as $r) {
        $vecchi[(int) $r["id_squadra"]] = $r;
    }

    $out = [];
    $cambiate = 0;
    $cambianoEsito = 0;
    $modificatoriCambiati = 0;
    foreach ($nuove as $p) {
        $c = $p["casa"];
        $o = $p["ospite"];
        $dopo = [
            "ft_casa"    => round((float) $p["ft_casa"], 1),
            "ft_ospite"  => round((float) $p["ft_ospite"], 1),
            "golf_casa"  => (int) $p["golf_casa"],
            "golf_ospite" => (int) $p["golf_ospite"],
        ];
        $prima = null;
        if (isset($vecchi[$c]) && isset($vecchi[$o])) {
            $prima = [
                "ft_casa"    => round((float) $vecchi[$c]["ftotale"], 1),
                "ft_ospite"  => round((float) $vecchi[$o]["ftotale"], 1),
                "golf_casa"  => (int) $vecchi[$c]["golf"],
                "golf_ospite" => (int) $vecchi[$o]["golf"],
            ];
        }

        $cambiata = $prima === null
            || abs($prima["ft_casa"] - $dopo["ft_casa"]) > RC_TOLLERANZA_PUNTEGGIO_1DEC
            || abs($prima["ft_ospite"] - $dopo["ft_ospite"]) > RC_TOLLERANZA_PUNTEGGIO_1DEC
            || $prima["golf_casa"] !== $dopo["golf_casa"]
            || $prima["golf_ospite"] !== $dopo["golf_ospite"];
        $cambiaEsito = $prima !== null
            && rc_segno($prima["golf_casa"], $prima["golf_ospite"]) !== rc_segno($dopo["golf_casa"], $dopo["golf_ospite"]);

        $dettaglio = [];
        $modPartita = false;
        foreach ([[$c, "mod_casa"], [$o, "mod_ospite"]] as [$id, $chiave]) {
            if (!isset($vecchi[$id])) continue;
            $cm = rc_confronto_modificatori($vecchi[$id], $p[$chiave]);
            if ($cm["mod_cambiati"]) { $modPartita = true; $modificatoriCambiati++; }
            if (array_filter($cm["voci"], fn($v) => $v["cambiato"])) $cambiata = true;
            $dettaglio[] = ["squadra" => $nomi[$id] ?? "Squadra $id", "voci" => $cm["voci"],
                            "mod_cambiati" => $cm["mod_cambiati"]];
        }

        if ($cambiata) $cambiate++;
        if ($cambiaEsito) $cambianoEsito++;
        $out[] = [
            "id_casa"      => $c,
            "id_ospite"    => $o,
            "casa"         => $nomi[$c] ?? "Squadra $c",
            "ospite"       => $nomi[$o] ?? "Squadra $o",
            "prima"        => $prima,
            "dopo"         => $dopo,
            "cambiata"     => $cambiata,
            "cambia_esito" => $cambiaEsito,
            "cambia_modificatori"  => $modPartita,
            "dettaglio_punteggio"  => $dettaglio,
        ];
    }
    return ["partite" => $out, "cambiate" => $cambiate, "cambiano_esito" => $cambianoEsito,
            "modificatori_cambiati" => $modificatoriCambiati];
}

// ------------------------------------------------------------
// Voti dei giocatori: confronto prima/dopo
// ------------------------------------------------------------

/**
 * @param array $righeNuove righe NEW_VOTI ricalcolate (id_squadra, id_giocatore, voto, giocata, totale, rufficio)
 * @return array ['riepilogo' => [...], 'elenco' => [...], 'variazioni_presenza' => [id => +1|-1]]
 */
function rc_confronto_giocatori(int $stagione, int $giornata, array $righeNuove): array
{
    $vecchie = [];
    foreach (query_all("SELECT id_squadra, id_giocatore, voto, giocata, totale, rufficio FROM NEW_VOTI
                        WHERE stagione = $stagione AND giornata = $giornata") as $r) {
        $vecchie[(int) $r["id_squadra"] . ":" . (int) $r["id_giocatore"]] = $r;
    }
    $nuove = [];
    foreach ($righeNuove as $r) {
        $nuove[(int) $r["id_squadra"] . ":" . (int) $r["id_giocatore"]] = $r;
    }

    $nomiSquadre = rc_nomi_squadre($stagione);
    $elenco = [];
    $variazioniPresenza = [];
    $nMod = 0; $nNuovi = 0; $nRimossi = 0;

    foreach (array_unique(array_merge(array_keys($vecchie), array_keys($nuove))) as $k) {
        $v = $vecchie[$k] ?? null;
        $n = $nuove[$k] ?? null;
        [$idSq, $idG] = array_map("intval", explode(":", $k));

        $tipo = null;
        if ($v === null)      { $tipo = "nuovo";   $nNuovi++; }
        elseif ($n === null)  { $tipo = "rimosso"; $nRimossi++; }
        else {
            $diverso = abs((float) $v["totale"] - (float) $n["totale"]) > RC_TOLLERANZA_PUNTEGGIO
                    || abs((float) $v["voto"] - (float) $n["voto"]) > RC_TOLLERANZA_PUNTEGGIO_1DEC
                    || (int) $v["giocata"] !== (int) $n["giocata"]
                    || (int) $v["rufficio"] !== (int) $n["rufficio"];
            if ($diverso) { $tipo = "modificato"; $nMod++; }
        }
        if ($tipo === null) continue;

        $gPrima = $v === null ? 0 : (int) $v["giocata"];
        $gDopo  = $n === null ? 0 : (int) $n["giocata"];
        if ($idG > 0 && $gPrima !== $gDopo) {
            $variazioniPresenza[$idG] = ($gDopo - $gPrima);
        }

        $elenco[] = [
            "tipo"          => $tipo,
            "id_squadra"    => $idSq,
            "squadra"       => $nomiSquadre[$idSq] ?? "Squadra $idSq",
            "id_giocatore"  => $idG,
            "voto_prima"    => $v === null ? null : (float) $v["voto"],
            "voto_dopo"     => $n === null ? null : (float) $n["voto"],
            "totale_prima"  => $v === null ? null : (float) $v["totale"],
            "totale_dopo"   => $n === null ? null : (float) $n["totale"],
            "giocata_prima" => $v === null ? null : (int) $v["giocata"],
            "giocata_dopo"  => $n === null ? null : (int) $n["giocata"],
        ];
    }

    // Etichette giocatori (solo per le righe che finiranno nell'elenco)
    usort($elenco, function ($a, $b) {
        if ($a["id_squadra"] !== $b["id_squadra"]) return $a["id_squadra"] <=> $b["id_squadra"];
        return $a["id_giocatore"] <=> $b["id_giocatore"];
    });
    $totaleRighe = count($elenco);
    $elencoLimitato = array_slice($elenco, 0, RC_MAX_DETTAGLIO_GIOCATORI);
    $nomiG = rc_nomi_giocatori($stagione, array_column($elencoLimitato, "id_giocatore"));
    foreach ($elencoLimitato as &$e) {
        $e["giocatore"] = $e["id_giocatore"] < 0
            ? "Riserva d'ufficio"
            : ($nomiG[$e["id_giocatore"]] ?? "Giocatore " . $e["id_giocatore"]);
    }
    unset($e);

    return [
        "riepilogo" => [
            "righe_attuali"  => count($vecchie),
            "righe_ricalcolate" => count($nuove),
            "modificate"     => $nMod,
            "nuove"          => $nNuovi,
            "rimosse"        => $nRimossi,
            "elenco_troncato" => $totaleRighe > RC_MAX_DETTAGLIO_GIOCATORI,
        ],
        "elenco"              => $elencoLimitato,
        "variazioni_presenza" => $variazioniPresenza,
    ];
}

// ------------------------------------------------------------
// Classifica generale: totali per giornata, ordinamento, confronto
// ------------------------------------------------------------

/**
 * Punti/gol di ogni squadra giornata per giornata, dalle righe di NEW_RISULTATI.
 * @return array [giornata => [id_squadra => [punti, golf, gols]]]
 */
function rc_risultati_per_giornata(int $stagione, int $fino): array
{
    $out = [];
    foreach (query_all("SELECT giornata, id_squadra, punti, golf, gols FROM NEW_RISULTATI
                        WHERE stagione = $stagione AND giornata <= $fino") as $r) {
        $out[(int) $r["giornata"]][(int) $r["id_squadra"]] = [(int) $r["punti"], (int) $r["golf"], (int) $r["gols"]];
    }
    return $out;
}

/** Sostituisce le righe di $giornata con quelle delle partite ricalcolate. */
function rc_sostituisci_giornata(array $perGiornata, int $giornata, array $partiteNuove): array
{
    $righe = [];
    foreach ($partiteNuove as $p) {
        $gc = (int) $p["golf_casa"];
        $go = (int) $p["golf_ospite"];
        $righe[(int) $p["casa"]]   = [rc_punti_da_gol($gc, $go), $gc, $go];
        $righe[(int) $p["ospite"]] = [rc_punti_da_gol($go, $gc), $go, $gc];
    }
    $perGiornata[$giornata] = $righe;
    return $perGiornata;
}

/** Totali cumulati fino a $fino: id_squadra => [punti, golf, gols]. */
function rc_cumulato(array $perGiornata, int $fino): array
{
    $cum = [];
    foreach ($perGiornata as $g => $righe) {
        if ($g > $fino) continue;
        foreach ($righe as $id => [$p, $gf, $gs]) {
            if (!isset($cum[$id])) $cum[$id] = [0, 0, 0];
            $cum[$id][0] += $p;
            $cum[$id][1] += $gf;
            $cum[$id][2] += $gs;
        }
    }
    return $cum;
}

/** Ordine di classifica (punti, gol fatti, gol subiti, id: stesso ordinamento del mercato). */
function rc_ordina_classifica(array $cum): array
{
    $ids = array_keys($cum);
    usort($ids, function ($a, $b) use ($cum) {
        if ($cum[$a][0] !== $cum[$b][0]) return $cum[$b][0] <=> $cum[$a][0];
        if ($cum[$a][1] !== $cum[$b][1]) return $cum[$b][1] <=> $cum[$a][1];
        if ($cum[$a][2] !== $cum[$b][2]) return $cum[$b][2] <=> $cum[$a][2];
        return $a <=> $b;
    });
    return array_values($ids);
}

/**
 * Classifica del campionato fino all'ultima giornata chiusa, prima e dopo il ricalcolo.
 * @return array ['righe' => [...], 'ordine_cambia' => bool, 'cambia_prima' => bool, 'cambia_ultima' => bool]
 */
function rc_confronto_classifica(int $stagione, int $giornata, int $ultimaChiusa, array $partiteNuove): array
{
    $nomi = rc_nomi_squadre($stagione);
    $perG = rc_risultati_per_giornata($stagione, $ultimaChiusa);
    $cumPrima = rc_cumulato($perG, $ultimaChiusa);
    $cumDopo  = rc_cumulato(rc_sostituisci_giornata($perG, $giornata, $partiteNuove), $ultimaChiusa);

    $ordPrima = rc_ordina_classifica($cumPrima);
    $ordDopo  = rc_ordina_classifica($cumDopo);
    $posPrima = array_flip($ordPrima);
    $posDopo  = array_flip($ordDopo);

    $righe = [];
    foreach ($ordDopo as $id) {
        $a = $cumPrima[$id] ?? [0, 0, 0];
        $b = $cumDopo[$id];
        $righe[] = [
            "id_squadra"   => $id,
            "squadra"      => $nomi[$id] ?? "Squadra $id",
            "pos_prima"    => isset($posPrima[$id]) ? $posPrima[$id] + 1 : null,
            "pos_dopo"     => $posDopo[$id] + 1,
            "punti_prima"  => $a[0], "punti_dopo" => $b[0],
            "golf_prima"   => $a[1], "golf_dopo"  => $b[1],
            "gols_prima"   => $a[2], "gols_dopo"  => $b[2],
            "variata"      => !isset($posPrima[$id]) || $posPrima[$id] !== $posDopo[$id] || $a !== $b,
        ];
    }

    return [
        "fino_a_giornata" => $ultimaChiusa,
        "righe"           => $righe,
        "ordine_cambia"   => $ordPrima !== $ordDopo,
        "cambia_prima"    => ($ordPrima[0] ?? null) !== ($ordDopo[0] ?? null),
        "cambia_ultima"   => (end($ordPrima) ?: null) !== (end($ordDopo) ?: null),
        // dati grezzi per gli impatti sulle altre competizioni (non serializzati dal chiamante)
        "_per_giornata"   => $perG,
    ];
}

// ------------------------------------------------------------
// Impatti sulle competizioni diverse dal campionato
// ------------------------------------------------------------

/** Una voce dell'elenco impatti. */
function rc_impatto(string $competizione, string $livello, string $titolo, array $dettagli = []): array
{
    // livello: nessuno | info | attenzione | critico
    return [
        "competizione" => $competizione,
        "livello"      => $livello,
        "titolo"       => $titolo,
        "dettagli"     => array_values($dettagli),
    ];
}

/** Righe di una competizione (Champions o ASG) già a DB, per id squadra. */
function rc_righe_competizione(string $tabella, string $colSquadra, int $stagione, int $giornata): array
{
    $out = [];
    foreach (query_all("SELECT *, $colSquadra AS id_squadra
                        FROM $tabella WHERE stagione = $stagione AND giornata = $giornata") as $r) {
        $out[(int) $r["id_squadra"]] = $r;
    }
    return $out;
}

/**
 * Confronta le partite ricalcolate (in memoria) di una competizione con quelle a DB.
 * @param array $nuove ['casa','ospite','ft_casa','ft_ospite','golf_casa','golf_ospite','passa_casa','passa_ospite', ('girone')]
 * @return array ['differenze' => [stringhe], 'cambia_esito' => bool, 'cambia_punteggio' => bool, 'mancanti_a_db' => bool]
 */
function rc_confronta_competizione(array $nuove, array $vecchie, array $nomi): array
{
    $diff = [];
    $cambiaEsito = false;
    $cambiaPunteggio = false;
    $mancanti = false;

    foreach ($nuove as $p) {
        $c = (int) $p["casa"];
        $o = (int) $p["ospite"];
        $et = ($p["girone"] ?? "") !== "" ? " [" . $p["girone"] . "]" : "";
        $nc = $nomi[$c] ?? "Squadra $c";
        $no = $nomi[$o] ?? "Squadra $o";

        if (!isset($vecchie[$c]) || !isset($vecchie[$o])) {
            $mancanti = true;
            $diff[] = "$nc - $no$et: risultato non presente a DB (verrebbe creato)";
            continue;
        }
        $vGc = (int) $vecchie[$c]["golf"];
        $vGo = (int) $vecchie[$o]["golf"];
        $nGc = (int) $p["golf_casa"];
        $nGo = (int) $p["golf_ospite"];
        $vPc = (int) $vecchie[$c]["passa"];
        $vPo = (int) $vecchie[$o]["passa"];
        $nPc = (int) ($p["passa_casa"] ?? 0);
        $nPo = (int) ($p["passa_ospite"] ?? 0);

        $punteggio = abs((float) $vecchie[$c]["ftotale"] - round((float) $p["ft_casa"], 2)) > RC_TOLLERANZA_PUNTEGGIO_1DEC
                  || abs((float) $vecchie[$o]["ftotale"] - round((float) $p["ft_ospite"], 2)) > RC_TOLLERANZA_PUNTEGGIO_1DEC;
        $golCambiano = $vGc !== $nGc || $vGo !== $nGo;
        $esito = rc_segno($vGc, $vGo) !== rc_segno($nGc, $nGo) || $vPc !== $nPc || $vPo !== $nPo;

        $righeMod = [];
        foreach ([[$c, $nc, "mod_casa"], [$o, $no, "mod_ospite"]] as [$id, $nome, $chiave]) {
            $cm = rc_confronto_modificatori($vecchie[$id], $p[$chiave]);
            if (!$cm["mod_cambiati"]) continue;
            $parti = [];
            foreach ($cm["voci"] as $v) {
                if ($v["cambiato"] && $v["voce"] !== "giocatori") $parti[] = "{$v['etichetta']} {$v['prima']} → {$v['dopo']}";
            }
            $righeMod[] = "Modificatori $nome$et: " . implode(", ", $parti);
        }

        if ($punteggio || $golCambiano || $esito || $righeMod) {
            $cambiaPunteggio = true;
            if ($esito) $cambiaEsito = true;
            $s = "$nc - $no$et: risultato $vGc-$vGo → $nGc-$nGo";
            if ($vPc !== $nPc || $vPo !== $nPo) {
                $s .= "; passaggio del turno cambia";
            }
            if (!$golCambiano && !$esito) $s = "$nc - $no$et: cambiano i punteggi, non il risultato ($vGc-$vGo)";
            if (!$punteggio && !$golCambiano && !$esito) $s = "$nc - $no$et: stesso totale, ma cambiano i modificatori";
            $diff[] = $s;
            array_push($diff, ...$righeMod);
        }
    }
    return [
        "differenze"       => $diff,
        "cambia_esito"     => $cambiaEsito,
        "cambia_punteggio" => $cambiaPunteggio,
        "mancanti_a_db"    => $mancanti,
    ];
}

/**
 * Elenco dei potenziali impatti del ricalcolo sulle competizioni diverse dal campionato.
 *
 * @param array $classifica          esito di rc_confronto_classifica()
 * @param array $champNuovi          partite Champions ricalcolate in sola simulazione
 * @param array $champSaltate        messaggi di partite Champions non ricalcolabili
 * @param array $asgNuovi            partita ASG ricalcolata in sola simulazione (0 o 1 elemento)
 * @param array $asgSaltate          messaggi di ASG non ricalcolabile
 * @param array $variazioniPresenza  id giocatore => +1/-1 presenze (giocata) nel fantacampionato
 * @param array $partiteNuove        partite del campionato ricalcolate
 */
function rc_impatti_altre_competizioni(
    int $stagione, int $giornata, int $ultimaChiusa,
    array $classifica, array $champNuovi, array $champSaltate,
    array $asgNuovi, array $asgSaltate, array $variazioniPresenza, array $partiteNuove
): array {
    $nomi = rc_nomi_squadre($stagione);
    $impatti = [];

    // ---------------- Champions League ----------------
    $partiteChamp = champions_partite_giornata($stagione, $giornata)["partite"];
    if (!$partiteChamp) {
        $impatti[] = rc_impatto("Champions League", "nessuno",
            "Nessun turno di Champions League si gioca in questa giornata");
    } else {
        $vecchie = rc_righe_competizione("NEW_RISULTATI_CHAMP", "squadra", $stagione, $giornata);
        $conf = rc_confronta_competizione($champNuovi, $vecchie, $nomi);
        $det = $conf["differenze"];
        foreach ($champSaltate as $s) $det[] = "Non ricalcolabile: $s";

        // Turni successivi già presenti in calendario (costruiti sull'esito di questo turno)
        $succ = query_all("SELECT DISTINCT TRIM(girone) AS girone, giornata_camp FROM NEW_CALENDARIO_CHAMP
                           WHERE stagione = $stagione AND giornata_camp > $giornata
                           ORDER BY giornata_camp, girone");
        $gironiTurno = array_values(array_unique(array_map(fn($p) => $p["girone"], $partiteChamp)));
        $codiciSucc = array_values(array_unique(array_map(
            fn($r) => "girone " . $r["girone"] . " (giornata " . (int) $r["giornata_camp"] . ")", $succ)));

        if ($conf["cambia_esito"]) {
            $det[] = "Gironi/turni coinvolti: " . implode(", ", $gironiTurno)
                   . ". Le classifiche dei gironi sono calcolate dai risultati a DB: restano quelle attuali finché la Champions non viene riallineata.";
            if ($codiciSucc) {
                $det[] = "Turni successivi già presenti in calendario: " . implode(", ", $codiciSucc)
                       . ". Se composti sull'esito attuale (fasi a eliminazione) potrebbero richiedere una rigenerazione.";
            }
            $impatti[] = rc_impatto("Champions League", "critico",
                "Il ricalcolo cambierebbe l'esito di partite di Champions League", $det);
        } elseif ($conf["cambia_punteggio"] || $conf["mancanti_a_db"] || $champSaltate) {
            $impatti[] = rc_impatto("Champions League", "attenzione",
                "Il ricalcolo cambierebbe i punteggi di partite di Champions League, senza cambiare gli esiti", $det);
        } else {
            $impatti[] = rc_impatto("Champions League", "info",
                "Turno di Champions League in questa giornata: il ricalcolo darebbe gli stessi risultati",
                ["Se l'errore riguardava dati modificati dopo la chiusura (voti Serie A, regole di calcolo), "
                 . "la Champions potrebbe comunque richiedere un controllo manuale."]);
        }
    }

    // ---------------- All Star Game ----------------
    $asgGiornata = asg_giornata_config($stagione);
    if (asg_in_giornata($stagione, $giornata)) {
        $vecchie = rc_righe_competizione(ASG_TAB_RISULTATI, "id_squadra", $stagione, $giornata);
        $conf = rc_confronta_competizione($asgNuovi, $vecchie, $nomi);
        $det = $conf["differenze"];
        foreach ($asgSaltate as $s) $det[] = "Non ricalcolabile: $s";
        if ($conf["cambia_esito"]) {
            $impatti[] = rc_impatto("All Star Game", "critico",
                "Il ricalcolo cambierebbe l'esito dell'All Star Game", $det);
        } elseif ($conf["cambia_punteggio"] || $conf["mancanti_a_db"] || $asgSaltate) {
            $impatti[] = rc_impatto("All Star Game", "attenzione",
                "Il ricalcolo cambierebbe i punteggi dell'All Star Game, senza cambiare l'esito", $det);
        } else {
            $impatti[] = rc_impatto("All Star Game", "info",
                "L'All Star Game si gioca in questa giornata: il ricalcolo darebbe gli stessi risultati");
        }
    } elseif ($asgGiornata === null) {
        $impatti[] = rc_impatto("All Star Game", "nessuno", "All Star Game non configurato per la stagione");
    } else {
        // Idoneità/presenze: le presenze nel fantacampionato (NEW_VOTI.giocata) alimentano le rose proposte
        $chiuse = asg_giornate_chiuse($stagione);
        $presenze = asg_presenze($stagione, $chiuse);
        $nChiuse = max(1, count($chiuse));
        $nomiG = rc_nomi_giocatori($stagione, array_keys($variazioniPresenza));
        $det = [];
        $attraversano = 0;
        foreach ($variazioniPresenza as $idG => $delta) {
            $prima = $presenze[$idG] ?? 0;
            $dopo  = max(0, $prima + $delta);
            $pctPrima = 100 * $prima / $nChiuse;
            $pctDopo  = 100 * $dopo / $nChiuse;
            $attraversa = ($pctPrima < ASG_SOGLIA_PRESENZE_TRIBUNA) !== ($pctDopo < ASG_SOGLIA_PRESENZE_TRIBUNA);
            if ($attraversa) {
                $attraversano++;
                $det[] = ($nomiG[$idG] ?? "Giocatore $idG") . ": presenze $prima → $dopo ("
                       . round($pctPrima, 1) . "% → " . round($pctDopo, 1) . "%) rispetto alla soglia del "
                       . ASG_SOGLIA_PRESENZE_TRIBUNA . "% per la tribuna";
            }
        }
        $giocata = $asgGiornata <= $ultimaChiusa;
        if ($variazioniPresenza === []) {
            $impatti[] = rc_impatto("All Star Game", "nessuno",
                "Nessuna variazione nelle presenze dei giocatori: la proposta delle rose dell'All Star Game non cambia");
        } elseif ($attraversano > 0) {
            if ($giocata) {
                array_unshift($det, "L'All Star Game (giornata $asgGiornata) è già stato disputato: le rose proposte con le presenze precedenti non vengono ricalcolate.");
            }
            $impatti[] = rc_impatto("All Star Game", "attenzione",
                "Il ricalcolo modifica le presenze di " . count($variazioniPresenza)
                . " giocatori; $attraversano superano o scendono sotto la soglia di presenze dell'All Star Game", $det);
        } else {
            $impatti[] = rc_impatto("All Star Game", "info",
                "Il ricalcolo modifica le presenze di " . count($variazioniPresenza)
                . " giocatori, nessuno attraversa la soglia di presenze dell'All Star Game");
        }
    }

    // ---------------- Mercati (ordine di chiamata fissato sulla classifica) ----------------
    $perG = $classifica["_per_giornata"];
    $perGDopo = rc_sostituisci_giornata($perG, $giornata, $partiteNuove);

    // Mercato di riparazione: classifica salvata per finestra (NEW_MERCATO_CLASSIFICA)
    $sessioni = query_all("SELECT finestra, MIN(giornata_apertura) AS g0, COUNT(*) AS n
                           FROM NEW_MERCATO_SESSIONI WHERE stagione = $stagione GROUP BY finestra ORDER BY finestra");
    if (!$sessioni) {
        $impatti[] = rc_impatto("Mercato di riparazione", "nessuno", "Nessuna sessione di mercato di riparazione aperta");
    }
    foreach ($sessioni as $s) {
        $finestra = (int) $s["finestra"];
        $g0 = (int) $s["g0"];
        $titolo = "Mercato di riparazione (finestra $finestra)";
        if ($giornata > $g0) {
            $impatti[] = rc_impatto($titolo, "nessuno",
                "L'ordine di chiamata è stato fissato alla giornata $g0, precedente a quella ricalcolata");
            continue;
        }
        $salvata = query_all("SELECT posizione, id_squadra FROM NEW_MERCATO_CLASSIFICA
                              WHERE stagione = $stagione AND finestra = $finestra ORDER BY posizione");
        if (!$salvata) {
            $impatti[] = rc_impatto($titolo, "nessuno", "Nessuna classifica salvata per la finestra: l'ordine verrà calcolato sui dati correnti");
            continue;
        }
        $ordSalvato = array_map(fn($r) => (int) $r["id_squadra"], $salvata);
        $ordDopo = rc_ordina_classifica(rc_cumulato($perGDopo, $g0));
        if ($ordSalvato !== $ordDopo) {
            $det = [];
            foreach ($ordDopo as $i => $id) {
                $pSalv = array_search($id, $ordSalvato, true);
                if ($pSalv === false || $pSalv !== $i) {
                    $det[] = ($nomi[$id] ?? "Squadra $id") . ": posizione salvata " . ($pSalv === false ? "-" : $pSalv + 1) . ", con i dati ricalcolati " . ($i + 1);
                }
            }
            $impatti[] = rc_impatto($titolo, "critico",
                "La classifica alla giornata $g0 con i dati ricalcolati differisce da quella salvata per l'ordine di chiamata", $det);
        } else {
            $impatti[] = rc_impatto($titolo, "info",
                "La classifica alla giornata $g0 con i dati ricalcolati produce lo stesso ordine di chiamata già salvato");
        }
    }

    // Mercato seconda finestra: ordine salvato all'avvio (NEW_MERCATO2_ORDINE)
    $ordine2 = query_all("SELECT id_squadra, pos_classifica, punti FROM NEW_MERCATO2_ORDINE
                          WHERE stagione = $stagione ORDER BY pos_classifica");
    if (!$ordine2) {
        $impatti[] = rc_impatto("Mercato seconda finestra", "nessuno", "Seconda finestra di mercato non avviata");
    } else {
        // La giornata di riferimento non è salvata: si ricava cercando la giornata in cui i punti
        // cumulati (dati attuali) coincidono con quelli salvati all'avvio.
        $puntiSalvati = [];
        foreach ($ordine2 as $r) $puntiSalvati[(int) $r["id_squadra"]] = (int) $r["punti"];
        $g2 = null;
        for ($g = $ultimaChiusa; $g >= 1; $g--) {
            $cum = rc_cumulato($perG, $g);
            $pp = array_map(fn($v) => $v[0], $cum);
            ksort($pp); $ps = $puntiSalvati; ksort($ps);
            if ($pp === $ps) { $g2 = $g; break; }
        }
        $titolo = "Mercato seconda finestra";
        if ($g2 === null) {
            $impatti[] = rc_impatto($titolo, "attenzione",
                "L'ordine di chiamata è stato fissato all'avvio della finestra: non è possibile determinare a quale giornata si riferisca",
                ["Verificare manualmente se la giornata $giornata rientra nei dati usati per l'ordine."]);
        } elseif ($giornata > $g2) {
            $impatti[] = rc_impatto($titolo, "nessuno",
                "L'ordine di chiamata è stato fissato alla giornata $g2, precedente a quella ricalcolata");
        } else {
            $ordSalvato2 = array_map(fn($r) => (int) $r["id_squadra"], $ordine2);
            $ordDopo2 = rc_ordina_classifica(rc_cumulato($perGDopo, $g2));
            if ($ordSalvato2 !== $ordDopo2) {
                $impatti[] = rc_impatto($titolo, "critico",
                    "La classifica alla giornata $g2 con i dati ricalcolati differisce da quella usata per l'ordine di chiamata");
            } else {
                $impatti[] = rc_impatto($titolo, "info",
                    "La classifica alla giornata $g2 con i dati ricalcolati produce lo stesso ordine di chiamata");
            }
        }
    }

    // ---------------- Dati collegati: articoli AI e albo d'oro ----------------
    $articoli = query_all("SELECT titolo, stato FROM NEW_ARTICOLI WHERE stagione = $stagione AND giornata = $giornata");
    if ($articoli) {
        $det = array_map(fn($a) => "«" . trim((string) $a["titolo"]) . "» (" . $a["stato"] . ")", $articoli);
        $impatti[] = rc_impatto("Articoli AI", "attenzione",
            "Esistono articoli generati per la giornata $giornata con i dati precedenti al ricalcolo", $det);
    } else {
        $impatti[] = rc_impatto("Articoli AI", "nessuno", "Nessun articolo generato per la giornata $giornata");
    }

    $albo = query_all("SELECT posizione, utenza FROM NEW_ALBO_ORO
                       WHERE stagione = $stagione AND competizione = 'CAMP'");
    if ($albo) {
        if ($classifica["cambia_prima"] || $classifica["cambia_ultima"]) {
            $det = [];
            if ($classifica["cambia_prima"])  $det[] = "Cambia la squadra al primo posto della classifica del campionato.";
            if ($classifica["cambia_ultima"]) $det[] = "Cambia la squadra all'ultimo posto della classifica del campionato.";
            $impatti[] = rc_impatto("Albo d'oro", "critico",
                "L'albo d'oro del campionato è già compilato per la stagione e il ricalcolo cambia vincitore o ultimo classificato", $det);
        } else {
            $impatti[] = rc_impatto("Albo d'oro", "info",
                "L'albo d'oro è già compilato: vincitore e ultimo classificato restano invariati");
        }
    }

    return $impatti;
}
