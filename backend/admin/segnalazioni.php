<?php
// ============================================================
// api/admin/segnalazioni.php
//
// Gestione delle segnalazioni di problemi inviate dagli utenti
// (NEW_SEGNALAZIONI, vedi lib/Segnalazioni.php e segnalazioni.php). Solo amministratori.
//
// Solo POST JSON. Body comune: { stagione, utenza, password, azione, ... }
// ACCESSO: utenza con NEW_UTENZE.amministratore = 'Y', password verificata lato server.
//
// azione "elenco"      Body: stato (NUOVA|IN_CARICO|RISOLTA|RIFIUTATA, vuoto = tutti),
//                            categoria (vuoto = tutte), cerca (testo in descrizione/utente/pagina),
//                            pagina (default 1), per_pagina (10-100, default 30)
//      → { righe[{id, data_ora, utente, squadra, categoria, categoria_label, stato, pagina,
//                 anteprima, n_allegati, ha_contesto}], totale, pagina, per_pagina,
//          per_stato{NUOVA, IN_CARICO, RISOLTA, RIFIUTATA}, categorie{codice: etichetta} }
//
// azione "dettaglio"   Body: id
//      → { segnalazione{... descrizione, contesto (oggetto), note_gestore, email_esito},
//          allegati[{id, tipo, nome_originale, mime, dimensione}] }
//
// azione "allegato"    Body: id_allegato
//      → { mime, dimensione, data_uri }   (l'immagine si legge solo da qui: la cartella dei
//        file e' chiusa al web)
//
// azione "aggiorna"    Body: id, stato, note_gestore
//      → { ok: true }
//
// azione "elimina"     Body: id → elimina la segnalazione e i suoi allegati → { ok: true }
//
// Le date sono in UTC.
// ============================================================
require_once __DIR__ . "/../connect.php";
require_once __DIR__ . "/../lib/LogErrori.php";      // logerr_verifica_admin()
require_once __DIR__ . "/../lib/Segnalazioni.php";

mysqli_set_charset($conn, "utf8mb4");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    api_error("Metodo non consentito. Usare POST.", 405);
}

$input    = json_decode(file_get_contents("php://input"), true) ?? $_POST;
$stagione = (int) ($input["stagione"] ?? 0);
$utenza   = trim((string) ($input["utenza"] ?? ""));
$password = (string) ($input["password"] ?? "");
$azione   = strtolower(trim((string) ($input["azione"] ?? "")));

if ($stagione < 2000 || $stagione > 2100) {
    api_error("Parametro 'stagione' obbligatorio e deve essere un anno a 4 cifre plausibile (2000-2100)", 400);
}
if (!logerr_verifica_admin($conn, $stagione, $utenza, $password)) {
    api_error("Credenziali non valide oppure utenza non amministratore", 403);
}
if (!segn_tabelle_presenti()) {
    api_error("Tabelle delle segnalazioni mancanti: eseguire Script DB/migrazione_segnalazioni.sql", 500);
}
if (!in_array($azione, ["elenco", "dettaglio", "allegato", "aggiorna", "elimina"], true)) {
    api_error("Azione non valida: usare elenco, dettaglio, allegato, aggiorna o elimina", 400);
}

$S = SEGN_TABELLA;
$A = SEGN_TABELLA_ALLEGATI;

// ---- elenco ----
if ($azione === "elenco") {
    $cond = ["1 = 1"];
    $stato = strtoupper(trim((string) ($input["stato"] ?? "")));
    if (in_array($stato, SEGN_STATI, true)) $cond[] = "s.stato = '$stato'";
    $categoria = strtoupper(trim((string) ($input["categoria"] ?? "")));
    if (isset(SEGN_CATEGORIE[$categoria])) $cond[] = "s.categoria = '$categoria'";
    $cerca = trim((string) ($input["cerca"] ?? ""));
    if ($cerca !== "") {
        $like = addcslashes(mysqli_real_escape_string($conn, mb_substr($cerca, 0, 80, "UTF-8")), "%_");
        $cond[] = "(s.descrizione LIKE '%$like%' OR s.utente LIKE '%$like%' OR s.squadra LIKE '%$like%' OR s.pagina LIKE '%$like%')";
    }
    $condSql = implode(" AND ", $cond);

    $perPagina = max(10, min(100, (int) ($input["per_pagina"] ?? 30)));
    $pagina    = max(1, (int) ($input["pagina"] ?? 1));
    $offset    = ($pagina - 1) * $perPagina;

    $totale = (int) query_one("SELECT COUNT(*) AS n FROM $S s WHERE $condSql")["n"];
    $righe  = query_all("SELECT s.id, s.data_ora, s.utente, s.squadra, s.categoria, s.stato, s.pagina,
                                LEFT(s.descrizione, 140) AS anteprima,
                                (s.contesto_json IS NOT NULL) AS ha_contesto,
                                (SELECT COUNT(*) FROM $A a WHERE a.id_segnalazione = s.id) AS n_allegati
                         FROM $S s WHERE $condSql
                         ORDER BY s.data_ora DESC, s.id DESC LIMIT $perPagina OFFSET $offset");
    foreach ($righe as &$r) {
        $r["categoria_label"] = SEGN_CATEGORIE[$r["categoria"]] ?? $r["categoria"];
        $r["n_allegati"]      = (int) $r["n_allegati"];
        $r["ha_contesto"]     = (int) $r["ha_contesto"] === 1;
    }
    unset($r);

    $perStato = array_fill_keys(SEGN_STATI, 0);
    foreach (query_all("SELECT stato, COUNT(*) AS n FROM $S GROUP BY stato") as $c) {
        if (isset($perStato[$c["stato"]])) $perStato[$c["stato"]] = (int) $c["n"];
    }

    api_success([
        "righe" => $righe, "totale" => $totale, "pagina" => $pagina, "per_pagina" => $perPagina,
        "per_stato" => $perStato, "categorie" => SEGN_CATEGORIE,
    ]);
}

// ---- le altre azioni lavorano su una segnalazione ----
if ($azione === "allegato") {
    $idAll = (int) ($input["id_allegato"] ?? 0);
    $a = query_one("SELECT nome_file, mime, dimensione FROM $A WHERE id = $idAll");
    if (!$a) api_error("Allegato non trovato", 404);
    $p = segn_percorso_file((string) $a["nome_file"]);
    if ($p === null || !is_file($p)) {
        api_error("Il file non e' piu' disponibile (scaduto o rimosso)", 404);
    }
    $bin = file_get_contents($p);
    if ($bin === false) api_error("Lettura del file non riuscita", 500);
    api_success([
        "mime"       => $a["mime"],
        "dimensione" => (int) $a["dimensione"],
        "data_uri"   => "data:" . $a["mime"] . ";base64," . base64_encode($bin),
    ]);
}

$id = (int) ($input["id"] ?? 0);
if ($id <= 0) api_error("Parametro 'id' obbligatorio", 400);
$s = query_one("SELECT * FROM $S WHERE id = $id");
if (!$s) api_error("Segnalazione non trovata", 404);

if ($azione === "dettaglio") {
    $s["contesto"] = $s["contesto_json"] !== null ? json_decode((string) $s["contesto_json"], true) : null;
    unset($s["contesto_json"], $s["ip_hash"]);
    $s["categoria_label"] = SEGN_CATEGORIE[$s["categoria"]] ?? $s["categoria"];
    $allegati = query_all("SELECT id, tipo, nome_originale, mime, dimensione, data_ora
                           FROM $A WHERE id_segnalazione = $id ORDER BY (tipo = 'SCREENSHOT') DESC, id");
    api_success(["segnalazione" => $s, "allegati" => $allegati]);
}

if ($azione === "aggiorna") {
    $stato = strtoupper(trim((string) ($input["stato"] ?? "")));
    if (!in_array($stato, SEGN_STATI, true)) api_error("Stato non valido", 400);
    $note = segn_testo($input["note_gestore"] ?? "", 4000, true);
    $st = mysqli_prepare($conn, "UPDATE $S SET stato = ?, note_gestore = ?, data_agg = UTC_TIMESTAMP() WHERE id = ?");
    mysqli_stmt_bind_param($st, "ssi", $stato, $note, $id);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    api_success(["ok" => true]);
}

// ---- elimina ----
foreach (query_all("SELECT nome_file FROM $A WHERE id_segnalazione = $id") as $a) {
    segn_elimina_file((string) $a["nome_file"]);
}
mysqli_query($conn, "DELETE FROM $A WHERE id_segnalazione = $id");
mysqli_query($conn, "DELETE FROM $S WHERE id = $id");
api_success(["ok" => true]);
