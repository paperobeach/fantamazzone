<?php
// ============================================================
// api/segnalazioni.php
//
// Riceve le segnalazioni di problemi inviate dagli utenti con il pulsante
// "Segnala un problema" (vedi frontend/src/components/SegnalaProblema.jsx).
// Solo utenti collegati. La consultazione e' in admin/segnalazioni.php.
//
// POST multipart/form-data
//   stagione      stagione con cui l'utente ha fatto l'accesso (NEW_UTENZE.stagione)
//   id_utente     NEW_UTENZE.id dell'utente collegato
//   categoria     DATI_GIOCATORE | PUNTEGGI | FORMAZIONE_MERCATO | GRAFICA | ALTRO
//   descrizione   testo libero, da 10 a 2000 caratteri
//   pagina        percorso della pagina in cui si trovava (max 255)
//   contesto      (facoltativo) JSON dei dati tecnici: ambiente, errori JS, chiamate API
//   screenshot    (facoltativo) immagine PNG/JPG/WebP, max 5 MB
//   allegati[]    (facoltativo) fino a 3 immagini PNG/JPG/WebP, max 5 MB ciascuna
//
// Risposta: { ok: true, id, email }   (email: esito della notifica al gestore)
//
// DIFESE: utente verificato su NEW_UTENZE; massimo 5 segnalazioni/ora per utente e
// 15/ora per indirizzo IP; tipo REALE delle immagini controllato sul contenuto; file
// salvati con nome casuale in una cartella chiusa al web; dati tecnici filtrati
// (whitelist, niente body ne' parametri delle richieste); query parametrizzate.
// ============================================================
require_once __DIR__ . "/connect.php";
require_once __DIR__ . "/lib/Segnalazioni.php";

mysqli_set_charset($conn, "utf8mb4");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    api_error("Metodo non consentito. Usare POST.", 405);
}

// Un corpo oltre post_max_size svuota $_POST e $_FILES: lo si riconosce qui
if (empty($_POST) && empty($_FILES) && (int) ($_SERVER["CONTENT_LENGTH"] ?? 0) > 0) {
    api_error("Gli allegati superano il limite del server (post_max_size = " . ini_get("post_max_size") . "): riduci le immagini e riprova.", 413);
}

if (!segn_tabelle_presenti()) {
    api_error("Tabelle delle segnalazioni mancanti: eseguire Script DB/migrazione_segnalazioni.sql", 500);
}

// ---- Utente ----
$stagione = (int) ($_POST["stagione"] ?? 0);
$idUtente = (int) ($_POST["id_utente"] ?? 0);
$utente   = segn_utente_valido($stagione, $idUtente);
if ($utente === null) {
    api_error("Per inviare una segnalazione devi aver effettuato l'accesso.", 403);
}

// ---- Campi ----
$categoria = strtoupper(trim((string) ($_POST["categoria"] ?? "")));
if (!isset(SEGN_CATEGORIE[$categoria])) {
    api_error("Categoria non valida.", 400);
}
$descrizione = segn_testo($_POST["descrizione"] ?? "", SEGN_MAX_DESCRIZIONE, true);
if (mb_strlen($descrizione, "UTF-8") < SEGN_MIN_DESCRIZIONE) {
    api_error("Descrivi il problema in almeno " . SEGN_MIN_DESCRIZIONE . " caratteri.", 400);
}
$pagina   = segn_testo(explode("#", (string) ($_POST["pagina"] ?? ""))[0], 255);
$contesto = segn_pulisci_contesto(isset($_POST["contesto"]) ? (string) $_POST["contesto"] : null);

// ---- Limite orario ----
$ipHash = segn_ip_hash();
if (segn_limite_superato($idUtente, $stagione, $ipHash)) {
    api_error("Hai inviato troppe segnalazioni in poco tempo: riprova tra un'ora.", 429);
}

// ---- Immagini: raccolta dei file ricevuti ----
$daSalvare = [];   // [ [file, tipo, etichetta], ... ]
if (!empty($_FILES["screenshot"]) && (int) $_FILES["screenshot"]["error"] !== UPLOAD_ERR_NO_FILE) {
    $daSalvare[] = [$_FILES["screenshot"], "SCREENSHOT", "Screenshot"];
}
if (!empty($_FILES["allegati"]) && is_array($_FILES["allegati"]["name"])) {
    $n = count($_FILES["allegati"]["name"]);
    $presenti = 0;
    for ($i = 0; $i < $n; $i++) {
        if ((int) $_FILES["allegati"]["error"][$i] === UPLOAD_ERR_NO_FILE) continue;
        if (++$presenti > SEGN_MAX_ALLEGATI) {
            api_error("Puoi allegare al massimo " . SEGN_MAX_ALLEGATI . " immagini oltre allo screenshot.", 400);
        }
        $daSalvare[] = [[
            "name"     => $_FILES["allegati"]["name"][$i],
            "tmp_name" => $_FILES["allegati"]["tmp_name"][$i],
            "error"    => $_FILES["allegati"]["error"][$i],
            "size"     => $_FILES["allegati"]["size"][$i],
        ], "ALLEGATO", "Allegato " . $presenti];
    }
}

// ---- Salvataggio file (annullato per intero se qualcosa non va) ----
$salvati = [];
try {
    foreach ($daSalvare as [$file, $tipo, $etichetta]) {
        $s = segn_salva_immagine($file, $etichetta);
        $s["tipo"] = $tipo;
        $salvati[] = $s;
    }
} catch (RuntimeException $e) {
    foreach ($salvati as $s) segn_elimina_file($s["nome_file"]);
    api_error($e->getMessage(), 400);
}

// ---- Salvataggio nel DB ----
$idNuova = 0;
try {
    $st = mysqli_prepare($conn,
        "INSERT INTO " . SEGN_TABELLA . "
           (data_ora, stagione, id_utente, utente, squadra, categoria, descrizione, pagina,
            contesto_json, stato, ip_hash)
         VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?, ?, 'NUOVA', ?)");
    mysqli_stmt_bind_param($st, "iisssssss",
        $stagione, $idUtente, $utente["utenza"], $utente["squadra"], $categoria,
        $descrizione, $pagina, $contesto, $ipHash);
    mysqli_stmt_execute($st);
    $idNuova = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($st);
    if ($idNuova <= 0) throw new RuntimeException("insert fallita");

    foreach ($salvati as $s) {
        $sa = mysqli_prepare($conn,
            "INSERT INTO " . SEGN_TABELLA_ALLEGATI . "
               (id_segnalazione, tipo, nome_file, nome_originale, mime, dimensione, data_ora)
             VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())");
        mysqli_stmt_bind_param($sa, "issssi",
            $idNuova, $s["tipo"], $s["nome_file"], $s["nome_originale"], $s["mime"], $s["dimensione"]);
        mysqli_stmt_execute($sa);
        mysqli_stmt_close($sa);
    }
} catch (\Throwable $e) {
    foreach ($salvati as $s) segn_elimina_file($s["nome_file"]);
    if ($idNuova > 0) mysqli_query($conn, "DELETE FROM " . SEGN_TABELLA . " WHERE id = $idNuova");
    api_error("Non sono riuscito a salvare la segnalazione: riprova tra qualche istante.", 500);
}

// ---- Notifica email ai gestori (un eventuale errore non annulla la segnalazione) ----
$esitoEmail = segn_notifica_gestori($idNuova, $stagione, [
    "categoria"   => $categoria,
    "utente"      => $utente["utenza"],
    "squadra"     => $utente["squadra"],
    "pagina"      => $pagina,
    "descrizione" => $descrizione,
    "contesto"    => $contesto !== null,
], count($salvati));
mysqli_query($conn, "UPDATE " . SEGN_TABELLA . " SET email_esito = '" . mysqli_real_escape_string($conn, $esitoEmail) . "' WHERE id = $idNuova");

// Pulizia occasionale degli allegati scaduti (circa 1 invio su 20): nessun cron necessario
if (mt_rand(1, 20) === 1) segn_pulisci_allegati(SEGN_CONSERVA_GIORNI);

api_success(["ok" => true, "id" => $idNuova, "email" => $esitoEmail]);
