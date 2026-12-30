<?php
// ============================================================
// api/dettaglio_partita.php
// (già "incontri.php": rinominato perché la pagina "Incontri" del
//  front end è stata rimossa — il dettaglio partita è ora
//  consultabile dalla pagina "Calendario")
//
// GET ?stagione=2024&giornata=5
// GET ?stagione=2024&giornata=5&id_squadra=3  (singola partita)
// GET ?stagione=2024&giornata=5&id_squadra=3&competizione=CHAMP
//     (singola partita di Champions: id_squadra = squadra di casa;
//      legge NEW_RISULTATI_CHAMP / NEW_VOTI_CHAMP)
//
// Risposta: dettaglio voti giocatori per ogni partita.
// Ogni giocatore ha il flag "subentrato" (true se è entrato dalla
// panchina al posto di un titolare senza voto). Ogni squadra ha anche
// "panchina": panchinari (subentrati / non entrati) e titolari sostituiti
// (vedi lib/PanchinaDettaglio.php); il front end la mostra a richiesta.
//
// FALLBACK "SOLO FORMAZIONE": se i risultati della partita non sono
// disponibili (giornata non chiusa, oppure partita senza righe in
// NEW_RISULTATI / NEW_RISULTATI_CHAMP) e il chiamante passa
// id_squadra (casa) + id_ospite, la risposta contiene la sola
// formazione inserita (NEW_FORMAZIONI, o quella effettiva di Champions):
// casa/ospite con "solo_formazione": true, titolari (maglia 1..11) e
// panchina (12+), senza voti né modificatori.
//
// FORMAZIONE NASCOSTA: se una squadra ha scelto "nascondi formazione"
// (parametro NASCONDI_FORMAZIONE_CONSENTITO, vedi lib/FormazioniBlocco.php)
// e la prima partita di Serie A della giornata non è ancora iniziata, nel
// fallback "solo formazione" il suo lato ha giocatori = [] e
// "formazione_nascosta": true, a meno che id_richiedente (id della squadra
// di chi guarda) coincida con la squadra stessa.
// ============================================================
require_once __DIR__ . "/connect.php";
require_once __DIR__ . "/lib/StatoGiornata.php";
require_once __DIR__ . "/lib/FormazioniBlocco.php";
require_once __DIR__ . "/lib/FormazioniChampions.php";
require_once __DIR__ . "/lib/PanchinaDettaglio.php";
require_once __DIR__ . "/lib/RosaStorico.php";
require_once __DIR__ . "/lib/FormazioniAutomatiche.php";

$stagione    = param_int("stagione");
$giornata    = param_int("giornata");
$id_squadra  = param_int("id_squadra", false);
$id_ospite_req = param_int("id_ospite", false);
$id_richiedente = param_int("id_richiedente", false);
$comp        = strtoupper(trim((string) (param_str("competizione", false) ?: "CAMP")));
if (!in_array($comp, ["CAMP", "CHAMP"], true)) api_error("Parametro competizione non valido (CAMP o CHAMP)", 400);
$champ       = $comp === "CHAMP";
if ($champ && $id_squadra === null) api_error("Parametro id_squadra obbligatorio per la Champions", 400);

// ── Fallback: solo formazione (partita senza risultati) ──────
function dp_solo_formazione(int $stagione, int $giornata, int $id_casa, int $id_ospite, bool $champ): array
{
    $tForm = $champ
        ? formazione_champions_sql_effettiva($stagione, $giornata, [$id_casa, $id_ospite])
        : "NEW_FORMAZIONI";

    $squadre = [];
    foreach (query_all("SELECT id, nome, logo FROM NEW_SQUADRE
                        WHERE stagione = $stagione AND id IN ($id_casa, $id_ospite)") as $q) {
        $squadre[(int)$q["id"]] = $q;
    }
    if (!isset($squadre[$id_casa], $squadre[$id_ospite])) return [];

    $righe = query_all("SELECT
            f.ID_SQUADRA AS id_squadra, f.ID_GIOCATORE AS id_giocatore,
            g.descrizione AS giocatore, g.ruolo, f.MAGLIA AS maglia
        FROM $tForm f
        JOIN " . rs_sql_anagrafica($stagione) . " g ON g.id = f.ID_GIOCATORE AND g.stagione = f.STAGIONE
        WHERE f.STAGIONE = $stagione AND f.GIORNATA = $giornata
          AND f.ID_SQUADRA IN ($id_casa, $id_ospite)
        ORDER BY f.ID_SQUADRA, f.MAGLIA");

    $per = [$id_casa => [], $id_ospite => []];
    foreach ($righe as $r) {
        $r["ruolo"]    = (int)$r["ruolo"];
        $r["maglia"]   = (int)$r["maglia"];
        $r["titolare"] = $r["maglia"] >= 1 && $r["maglia"] <= 11;
        $per[(int)$r["id_squadra"]][] = $r;
    }

    // Formazione nascosta dall'allenatore fino all'inizio della prima partita di Serie A
    global $id_richiedente;
    $nascoste = [];
    foreach ([$id_casa, $id_ospite] as $id) {
        $nascoste[$id] = fb_formazione_nascosta_a($stagione, $giornata, $id, $id_richiedente);
        if ($nascoste[$id]) $per[$id] = [];
    }

    $lato = fn(int $id) => [
        "id" => $id, "nome" => $squadre[$id]["nome"], "logo" => $squadre[$id]["logo"],
        "ftotale" => null, "mod_dif" => null, "mod_cc" => null, "mod_att" => null,
        "num_cc" => null, "tot_cc" => null,
        "solo_formazione" => true,
        "formazione_nascosta" => $nascoste[$id],
        "giocatori" => $per[$id],
    ];
    return [[
        "solo_formazione" => true,
        "casa"   => $lato($id_casa),
        "ospite" => $lato($id_ospite),
        "golf" => null, "gols" => null, "punti_casa" => null, "segno" => null,
    ]];
}

// I dettagli sono visibili solo per le giornate chiuse (la giornata in
// corso è consultabile da "LIVE Giornata in corso", live_dettaglio.php)
if (!sg_risultati_pubblici($stagione, $giornata)) {
    // Giornata non chiusa: niente risultati, ma la formazione sì
    // Squadre senza formazione a giornata iniziata: vale quella della giornata precedente
    fa_inserisci_mancanti($stagione);
    if ($id_squadra !== null && $id_ospite_req !== null) {
        api_success(dp_solo_formazione($stagione, $giornata, $id_squadra, $id_ospite_req, $champ));
    }
    api_success([]);
}

$where_squadra = $id_squadra !== null
    ? "AND (r.id_squadra = $id_squadra OR r.id_squadra_a = $id_squadra)"
    : "";

// Risultati della giornata.
// NEW_RISULTATI contiene una riga per ciascuna delle due squadre di ogni
// partita (una prospettiva "A vs B" e una "B vs A", necessarie per i
// modificatori/statistiche specifici di ciascuna squadra). Per evitare di
// restituire ogni partita due volte, teniamo come riga principale quella
// della squadra di casa, individuata tramite NEW_CALENDARIO (posizione
// dispari = casa), esattamente come fa già calendario.php. La riga
// "gemella" (r2, prospettiva dell'ospite) viene agganciata in JOIN solo
// per recuperare i modificatori attacco/centrocampo specifici dell'ospite,
// che nella riga di casa non sono presenti.
if ($champ) {
    // Champions: NEW_RISULTATI_CHAMP ha la squadra in "squadra" e contiene una
    // riga per prospettiva (casa / ospite); la riga di casa è quella di
    // $id_squadra, la gemella (r2) fornisce i modificatori dell'ospite.
    $risultati = query_all("SELECT
            r.squadra AS id_squadra, r.id_squadra_a,
            s1.nome AS nome_casa,  s1.logo AS logo_casa,
            s2.nome AS nome_ospite, s2.logo AS logo_ospite,
            r.ftotale, r.ftotale_a,
            r.golf, r.gols,
            r.modificatore, r.modificatore_a,
            r.punti, r.segno,
            r.mod_att  AS mod_att_casa,  r.mod_cc  AS mod_cc_casa,
            r.num_cc   AS num_cc_casa,   r.tot_cc  AS tot_cc_casa,
            r2.mod_att AS mod_att_ospite, r2.mod_cc AS mod_cc_ospite,
            r2.num_cc  AS num_cc_ospite,  r2.tot_cc AS tot_cc_ospite,
            r2.modificatore_a AS modificatore_a_ospite,
            r.supp_giocati, r.supp_ftotale AS supp_ftotale_casa, r2.supp_ftotale AS supp_ftotale_ospite,
            r.supp_golf, r.supp_gols,
            r.rig_giocati, r.rig_golf, r.rig_gols, r.passa AS passa_casa, r2.passa AS passa_ospite,
            r.dett_extra
        FROM NEW_RISULTATI_CHAMP r
        JOIN NEW_SQUADRE s1 ON s1.id = r.squadra      AND s1.stagione = r.stagione
        JOIN NEW_SQUADRE s2 ON s2.id = r.id_squadra_a AND s2.stagione = r.stagione
        LEFT JOIN NEW_RISULTATI_CHAMP r2 ON r2.stagione     = r.stagione
                                        AND r2.giornata     = r.giornata
                                        AND r2.squadra      = r.id_squadra_a
                                        AND r2.id_squadra_a = r.squadra
        WHERE r.stagione = $stagione AND r.giornata = $giornata
          AND r.squadra = $id_squadra");
} else {
$risultati = query_all("SELECT
        r.id_squadra, r.id_squadra_a,
        s1.nome AS nome_casa,  s1.logo AS logo_casa,
        s2.nome AS nome_ospite, s2.logo AS logo_ospite,
        r.ftotale, r.ftotale_a,
        r.golf, r.gols,
        r.modificatore, r.modificatore_a,
        r.punti, r.segno,
        r.mod_att  AS mod_att_casa,  r.mod_cc  AS mod_cc_casa,
        r.num_cc   AS num_cc_casa,   r.tot_cc  AS tot_cc_casa,
        r2.mod_att AS mod_att_ospite, r2.mod_cc AS mod_cc_ospite,
        r2.num_cc  AS num_cc_ospite,  r2.tot_cc AS tot_cc_ospite,
        r2.modificatore_a AS modificatore_a_ospite
    FROM NEW_RISULTATI r
    JOIN NEW_CALENDARIO cal ON cal.stagione = r.stagione
                            AND cal.giornata = r.giornata
                            AND cal.squadra  = r.id_squadra
    JOIN NEW_SQUADRE s1 ON s1.id = r.id_squadra   AND s1.stagione = r.stagione
    JOIN NEW_SQUADRE s2 ON s2.id = r.id_squadra_a AND s2.stagione = r.stagione
    LEFT JOIN NEW_RISULTATI r2 ON r2.stagione    = r.stagione
                               AND r2.giornata   = r.giornata
                               AND r2.id_squadra = r.id_squadra_a
                               AND r2.id_squadra_a = r.id_squadra
    WHERE r.stagione = $stagione AND r.giornata = $giornata
      AND cal.posizione % 2 = 1
    $where_squadra
    ORDER BY r.id_squadra");
}

if (empty($risultati)) {
    // Partita senza risultati: si mostra la sola formazione
    if ($id_squadra !== null && $id_ospite_req !== null) {
        api_success(dp_solo_formazione($stagione, $giornata, $id_squadra, $id_ospite_req, $champ));
    }
    api_success([]);
}

// Voti di tutte le squadre coinvolte
$ids = [];
foreach ($risultati as $r) {
    $ids[] = (int)$r["id_squadra"];
    $ids[] = (int)$r["id_squadra_a"];
}
$ids_str = implode(",", array_unique($ids));

// RISERVE D'UFFICIO (v.rufficio = 1): due forme, entrambe gestite.
//  - storica / ammonito senza voto: id_giocatore = ID del calciatore
//    reale (titolare) → nome e ruolo da NEW_GIOCATORI;
//  - ID fittizio NEGATIVO (-(ruolo*1000000 + idSquadra*100 + n)): non
//    esiste in anagrafica (LEFT JOIN su rs_sql_anagrafica: rosa + ceduti) → nome "Riserva d'ufficio" e
//    ruolo ricavato dall'ID stesso.
$tVoti = $champ ? "NEW_VOTI_CHAMP" : "NEW_VOTI";
$tForm = $champ
    ? formazione_champions_sql_effettiva($stagione, $giornata, [$id_squadra, (int)$risultati[0]["id_squadra_a"]])
    : "NEW_FORMAZIONI";

$voti_raw = query_all("SELECT
        v.id_squadra, v.id_giocatore,
        COALESCE(g.descrizione, 'Riserva d''ufficio') AS giocatore,
        COALESCE(g.ruolo, FLOOR(ABS(v.id_giocatore) / 1000000)) AS ruolo,
        f.MAGLIA AS maglia,
        v.rufficio,
        (g.id IS NULL) AS ufficio_fittizio,
        v.voto, v.totale, v.giocata,
        v.reti, v.ammonizioni, v.espulsioni, v.autogol,
        v.retis, v.rigores, v.rigorep, v.assist
    FROM $tVoti v
    LEFT JOIN " . rs_sql_anagrafica($stagione) . " g  ON g.id = v.id_giocatore AND g.stagione = v.stagione
    LEFT JOIN $tForm f ON f.ID_GIOCATORE = v.id_giocatore
                           AND f.ID_SQUADRA  = v.id_squadra
                           AND f.STAGIONE    = v.stagione
                           AND f.GIORNATA    = v.giornata
    WHERE v.stagione = $stagione
      AND v.giornata = $giornata
      AND v.id_squadra IN ($ids_str)
    ORDER BY v.id_squadra, ruolo, v.totale DESC");

// Raggruppo voti per squadra
$voti_per_squadra = [];
foreach ($voti_raw as $v) {
    $v["ruolo"]            = (int)$v["ruolo"];
    $v["riserva_ufficio"]  = (int)$v["rufficio"] === 1;
    $v["ufficio_fittizio"] = (int)$v["ufficio_fittizio"] === 1;
    // Subentrato dalla panchina: in formazione con maglia > 11 (panchina),
    // con voto valido (giocata = 1) e non riserva d'ufficio. Un panchinaro
    // entra a punteggio solo se ha sostituito un titolare senza voto.
    $v["subentrato"]       = (int)($v["maglia"] ?? 0) > 11
                             && (int)$v["giocata"] === 1
                             && !$v["riserva_ufficio"];
    $voti_per_squadra[(int)$v["id_squadra"]][] = $v;
}

// Panchina e sostituzioni (formazione + abbinamento sostituito/sostituto)
$form_per_squadra = pd_carica_formazione($stagione, $giornata, $tForm, $ids);
$panchina_per_squadra = [];
foreach (array_unique($ids) as $idq) {
    $voti_sq = $voti_per_squadra[$idq] ?? [];
    $panchina_per_squadra[$idq] = pd_costruisci_panchina($form_per_squadra[$idq] ?? [], $voti_sq);
    if ($voti_sq) $voti_per_squadra[$idq] = $voti_sq;
}

// Compongo risposta
$output = [];
foreach ($risultati as $r) {
    $id_casa   = (int)$r["id_squadra"];
    $id_ospite = (int)$r["id_squadra_a"];
    $output[] = [
        "casa"   => [
            "id"         => $id_casa,
            "nome"       => $r["nome_casa"],
            "logo"       => $r["logo_casa"],
            "ftotale"    => (float)$r["ftotale"],
            // Modificatori che compongono il punteggio totale della squadra
            // Modificatore difesa = campo modificatore_a della riga della
            // squadra, con segno invertito (in NEW_RISULTATI è salvato
            // con segno opposto rispetto al bonus realmente sommato)
            "mod_dif"    => 0 - (int)$r["modificatore_a"],
            "mod_cc"     => $r["mod_cc_casa"]  !== null ? (float)$r["mod_cc_casa"]  : null,
            "mod_att"    => $r["mod_att_casa"] !== null ? (float)$r["mod_att_casa"] : null,
            "num_cc"     => $r["num_cc_casa"]  !== null ? (int)$r["num_cc_casa"]    : null,
            "tot_cc"     => $r["tot_cc_casa"]  !== null ? (float)$r["tot_cc_casa"]  : null,
            "giocatori"  => $voti_per_squadra[$id_casa] ?? [],
            "panchina"   => $panchina_per_squadra[$id_casa] ?? [],
        ],
        "ospite" => [
            "id"         => $id_ospite,
            "nome"       => $r["nome_ospite"],
            "logo"       => $r["logo_ospite"],
            "ftotale"    => (float)$r["ftotale_a"],
            // Modificatori che compongono il punteggio totale della squadra
            // Come sopra, ma letto dalla riga dell'ospite (r2): se la riga
            // gemella non esiste, ripiego sul campo modificatore di casa
            "mod_dif"    => $r["modificatore_a_ospite"] !== null
                                ? 0 - (int)$r["modificatore_a_ospite"]
                                : 0 - (int)$r["modificatore"],
            "mod_cc"     => $r["mod_cc_ospite"]  !== null ? (float)$r["mod_cc_ospite"]  : null,
            "mod_att"    => $r["mod_att_ospite"] !== null ? (float)$r["mod_att_ospite"] : null,
            "num_cc"     => $r["num_cc_ospite"]  !== null ? (int)$r["num_cc_ospite"]    : null,
            "tot_cc"     => $r["tot_cc_ospite"]  !== null ? (float)$r["tot_cc_ospite"]  : null,
            "giocatori"  => $voti_per_squadra[$id_ospite] ?? [],
            "panchina"   => $panchina_per_squadra[$id_ospite] ?? [],
        ],
        "golf"   => (int)$r["golf"],
        "gols"   => (int)$r["gols"],
        "punti_casa" => (int)$r["punti"],
        "segno"  => $r["segno"],
    ] + ($champ ? ["extra" => dp_extra_champions($r)] : []);
}

api_success($output);

// Supplementari e calci di rigore di una partita di Champions (null se non ce ne
// sono stati). golf/gols della partita sono i gol dei tempi regolamentari.
// "dettaglio" è il JSON salvato dal calcolo (giocatori dei supplementari,
// sequenza dei rigori); "casa"/"ospite" sono riferiti alle due squadre della partita.
function dp_extra_champions(array $r): ?array
{
    $supp = (int)($r["supp_giocati"] ?? 0) === 1;
    $rig  = (int)($r["rig_giocati"] ?? 0) === 1;
    $passa_casa   = (int)($r["passa_casa"] ?? 0) === 1;
    $passa_ospite = (int)($r["passa_ospite"] ?? 0) === 1;
    if (!$supp && !$rig && !$passa_casa && !$passa_ospite) return null;

    $dett = !empty($r["dett_extra"]) ? json_decode($r["dett_extra"], true) : null;
    return [
        "supplementari" => $supp,
        "rigori"        => $rig,
        "supp_golf"     => ["casa" => (int)$r["supp_golf"], "ospite" => (int)$r["supp_gols"]],
        "supp_punti"    => ["casa" => (float)$r["supp_ftotale_casa"], "ospite" => (float)($r["supp_ftotale_ospite"] ?? 0)],
        "rig_golf"      => ["casa" => (int)$r["rig_golf"], "ospite" => (int)$r["rig_gols"]],
        "passa"         => $passa_casa ? "casa" : ($passa_ospite ? "ospite" : null),
        "andata"        => $dett["andata"] ?? null,
        "dettaglio"     => $dett,
    ];
}
