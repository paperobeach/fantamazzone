<?php
// ============================================================
// backend/lib/Segnalazioni.php
//
// Segnalazioni di problemi inviate dagli utenti (pulsante "Segnala un problema").
// Tabelle: NEW_SEGNALAZIONI e NEW_SEGNALAZIONI_ALLEGATI
// (Script DB/my_marighettia.sql oppure Script DB/migrazione_segnalazioni.sql).
//
// Funzioni:
//   segn_tabelle_presenti()               → le due tabelle esistono?
//   segn_utente_valido($stagione,$id)     → utenza esistente (+ nome utenza e squadra)
//   segn_limite_superato($idUt,$stagione,$ipHash)
//                                         → true se l'utente (o l'IP) ha superato il limite orario
//   segn_pulisci_contesto($grezzo)        → JSON tecnico ripulito (whitelist, testi troncati)
//   segn_salva_immagine($file,$tipo)      → valida e salva un'immagine caricata
//   segn_percorso_file($nome)             → percorso fisico di un allegato
//   segn_elimina_file($nome)              → rimuove un file
//   segn_notifica_gestori(...)            → email a tutti gli amministratori con un indirizzo
//   segn_pulisci_allegati($giorni)        → retention degli allegati (file + righe)
//
// I file stanno in backend/segnalazioni_files/ (nome casuale, cartella chiusa al web da
// .htaccess): si leggono SOLO tramite admin/segnalazioni.php, che verifica le credenziali
// dell'amministratore. La cartella non e' toccata dal deploy FTP (il deploy rimuove solo
// i file che aveva caricato lui).
// ============================================================

require_once __DIR__ . "/../mailer.php";

const SEGN_TABELLA            = "NEW_SEGNALAZIONI";
const SEGN_TABELLA_ALLEGATI   = "NEW_SEGNALAZIONI_ALLEGATI";
const SEGN_CARTELLA           = "segnalazioni_files";
const SEGN_MAX_BYTES_IMMAGINE = 5 * 1024 * 1024;   // 5 MB per immagine
const SEGN_MAX_ALLEGATI       = 3;                 // oltre allo screenshot
const SEGN_MAX_LATO_PX        = 8000;
const SEGN_LIMITE_UTENTE_ORA  = 5;                 // segnalazioni/ora per utente
const SEGN_LIMITE_IP_ORA      = 15;                // segnalazioni/ora per indirizzo IP
const SEGN_CONSERVA_GIORNI    = 90;                // retention degli allegati
const SEGN_MAX_DESCRIZIONE    = 2000;
const SEGN_MIN_DESCRIZIONE    = 10;
const SEGN_MAX_CONTESTO_BYTES = 61440;             // 60 KB di JSON tecnico
// Indirizzo pubblico dell'app (base '/nuovo/' di vite.config.js), usato nei link delle email
const SEGN_URL_APP            = "https://marighettia.altervista.org/nuovo";

const SEGN_CATEGORIE = [
    "DATI_GIOCATORE"     => "Dati giocatore errati",
    "PUNTEGGI"           => "Punteggi / bonus",
    "FORMAZIONE_MERCATO" => "Formazione / mercato",
    "GRAFICA"            => "Grafica / layout",
    "ALTRO"              => "Altro",
];
const SEGN_STATI = ["NUOVA", "IN_CARICO", "RISOLTA", "RIFIUTATA"];
const SEGN_MIME_AMMESSI = [
    "image/jpeg" => "jpg",
    "image/png"  => "png",
    "image/webp" => "webp",
];

function segn_tabelle_presenti(): bool
{
    static $presenti = null;
    if ($presenti !== null) return $presenti;
    try {
        $conn = $GLOBALS["conn"] ?? null;
        if (!($conn instanceof mysqli)) return $presenti = false;
        $n = 0;
        foreach ([SEGN_TABELLA, SEGN_TABELLA_ALLEGATI] as $t) {
            $res = mysqli_query($conn, "SHOW TABLES LIKE '" . $t . "'");
            if ($res && mysqli_num_rows($res) > 0) $n++;
            if ($res) mysqli_free_result($res);
        }
        $presenti = ($n === 2);
    } catch (\Throwable $e) {
        $presenti = false;
    }
    return $presenti;
}

/** Testo ripulito da caratteri di controllo (a capo e tab ammessi se $multilinea) e troncato. */
function segn_testo($v, int $max, bool $multilinea = false): string
{
    $v = (string) $v;
    $v = $multilinea
        ? (preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', " ", str_replace("\r\n", "\n", $v)) ?? "")
        : (preg_replace('/[\x00-\x1F\x7F]+/u', " ", $v) ?? "");
    return mb_substr(trim($v), 0, $max, "UTF-8");
}

/**
 * L'utenza esiste per quella stagione? Restituisce [utenza, squadra] oppure null.
 * Come nel resto dell'applicazione (l'accesso non ha una sessione lato server) il browser
 * dichiara l'utente collegato: qui si verifica che esista davvero; l'abuso e' limitato
 * dai limiti orari (segn_limite_superato).
 */
function segn_utente_valido(int $stagione, int $idUtente): ?array
{
    if ($stagione < 2000 || $stagione > 2100 || $idUtente <= 0) return null;
    $u = query_one("SELECT u.utenza, COALESCE(s.nome, u.descrizione) AS squadra
                    FROM NEW_UTENZE u
                    LEFT JOIN NEW_SQUADRE s ON s.id = u.id AND s.stagione = u.stagione
                    WHERE u.stagione = $stagione AND u.id = $idUtente
                    LIMIT 1");
    if (!$u) return null;
    return ["utenza" => (string) $u["utenza"], "squadra" => (string) ($u["squadra"] ?? "")];
}

/** Hash (non reversibile) dell'IP del chiamante: serve solo al limite di invii. */
function segn_ip_hash(): string
{
    $ip = (string) ($_SERVER["REMOTE_ADDR"] ?? "");
    return substr(hash("sha256", "segn|" . $ip), 0, 32);
}

/** true se l'utente o l'IP hanno gia' raggiunto il numero massimo di segnalazioni nell'ultima ora. */
function segn_limite_superato(int $idUtente, int $stagione, string $ipHash): bool
{
    $conn = $GLOBALS["conn"];
    $st = mysqli_prepare($conn,
        "SELECT SUM(id_utente = ? AND stagione = ?) AS per_utente, SUM(ip_hash = ?) AS per_ip
         FROM " . SEGN_TABELLA . " WHERE data_ora >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)");
    mysqli_stmt_bind_param($st, "iis", $idUtente, $stagione, $ipHash);
    mysqli_stmt_execute($st);
    $r = mysqli_fetch_assoc(mysqli_stmt_get_result($st)) ?: [];
    mysqli_stmt_close($st);
    return (int) ($r["per_utente"] ?? 0) >= SEGN_LIMITE_UTENTE_ORA
        || (int) ($r["per_ip"] ?? 0) >= SEGN_LIMITE_IP_ORA;
}

/**
 * Ripulisce i dati tecnici ricevuti dal browser: tiene solo le chiavi previste, tronca i testi,
 * toglie i parametri dalle URL/endpoint e limita il numero di voci. Restituisce il JSON da
 * salvare (stringa) oppure null se vuoto/non valido.
 */
function segn_pulisci_contesto(?string $grezzo): ?string
{
    if ($grezzo === null || $grezzo === "" || strlen($grezzo) > SEGN_MAX_CONTESTO_BYTES) return null;
    $d = json_decode($grezzo, true);
    if (!is_array($d)) return null;

    $t = fn($v, int $max) => segn_testo(is_scalar($v) ? $v : "", $max);
    $senzaParametri = fn($v, int $max) => segn_testo(explode("#", explode("?", (string) (is_scalar($v) ? $v : ""))[0])[0], $max);

    $out = [];

    // Ambiente (solo valori scalari, chiavi previste)
    $amb = is_array($d["ambiente"] ?? null) ? $d["ambiente"] : [];
    $chiaviAmb = ["browser", "sistema", "dispositivo", "viewport", "schermo", "pixel_ratio", "lingua",
                  "fuso_orario", "online", "connessione", "touch", "modalita_installata"];
    foreach ($chiaviAmb as $k) {
        if (array_key_exists($k, $amb) && (is_scalar($amb[$k]) || $amb[$k] === null)) {
            $out["ambiente"][$k] = is_string($amb[$k]) ? $t($amb[$k], 200) : $amb[$k];
        }
    }

    foreach (["versione" => 40, "route" => 255, "url" => 255, "orario_locale" => 40, "stagione_vista" => 10] as $k => $max) {
        if (isset($d[$k]) && is_scalar($d[$k])) {
            $out[$k] = in_array($k, ["route", "url"], true) ? $senzaParametri($d[$k], $max) : $t($d[$k], $max);
        }
    }
    // La route puo' avere parametri utili (es. ?stagione=2025): si tiene la versione completa in "route_completa"
    if (isset($d["route"]) && is_scalar($d["route"])) $out["route_completa"] = $t(explode("#", (string) $d["route"])[0], 255);

    // Ultimi errori JavaScript
    $errori = [];
    foreach (array_slice(is_array($d["errori_js"] ?? null) ? $d["errori_js"] : [], -20) as $e) {
        if (!is_array($e)) continue;
        $errori[] = [
            "tipo"      => $t($e["tipo"] ?? "", 30),
            "messaggio" => segn_testo($e["messaggio"] ?? "", 500, true),
            "origine"   => $senzaParametri($e["origine"] ?? "", 200),
            "stack"     => segn_testo($e["stack"] ?? "", 1200, true),
            "ora"       => $t($e["ora"] ?? "", 30),
        ];
    }
    if ($errori) $out["errori_js"] = $errori;

    // Ultime chiamate API (mai body, parametri o token)
    $chiamate = [];
    foreach (array_slice(is_array($d["chiamate_api"] ?? null) ? $d["chiamate_api"] : [], -20) as $c) {
        if (!is_array($c)) continue;
        $chiamate[] = [
            "metodo"    => strtoupper($t($c["metodo"] ?? "", 6)),
            "endpoint"  => $senzaParametri($c["endpoint"] ?? "", 100),
            "stato"     => max(0, min(999, (int) ($c["stato"] ?? 0))),
            "durata_ms" => isset($c["durata_ms"]) && is_numeric($c["durata_ms"]) ? max(0, (int) $c["durata_ms"]) : null,
            "esito"     => $t($c["esito"] ?? "", 30),
            "ora"       => $t($c["ora"] ?? "", 30),
        ];
    }
    if ($chiamate) $out["chiamate_api"] = $chiamate;

    return $out ? json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
}

// ----------------------------------------------------------------
// File
// ----------------------------------------------------------------

/** Cartella degli allegati (creata e protetta al primo utilizzo). Null se non scrivibile. */
function segn_cartella(): ?string
{
    $dir = __DIR__ . "/../" . SEGN_CARTELLA;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return null;
    // Nega l'accesso diretto dal web (Apache 2.4 e 2.2) e impedisce l'esecuzione di script
    $ht = $dir . "/.htaccess";
    if (!is_file($ht)) {
        @file_put_contents($ht,
            "Options -Indexes -ExecCGI\n"
          . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
          . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n"
          . "RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .phps\n"
          . "<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n");
    }
    $idx = $dir . "/index.html";
    if (!is_file($idx)) @file_put_contents($idx, "");
    return is_writable($dir) ? $dir : null;
}

/** Percorso fisico di un allegato (il nome e' validato: niente separatori di percorso). */
function segn_percorso_file(string $nome): ?string
{
    if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $nome)) return null;
    return __DIR__ . "/../" . SEGN_CARTELLA . "/" . $nome;
}

function segn_elimina_file(string $nome): void
{
    $p = segn_percorso_file($nome);
    if ($p !== null && is_file($p)) @unlink($p);
}

/** Messaggio per un codice di errore di upload di PHP. */
function segn_errore_upload(int $e): string
{
    switch ($e) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE: return "immagine troppo grande per il server";
        case UPLOAD_ERR_PARTIAL:   return "caricamento interrotto";
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
        case UPLOAD_ERR_EXTENSION: return "il server non riesce a salvare il file";
        default:                   return "caricamento non riuscito (codice $e)";
    }
}

/**
 * Valida e salva un'immagine caricata ($file = elemento di $_FILES per un singolo file).
 * Controlli: errore di upload, dimensione, tipo REALE del contenuto (finfo + getimagesize,
 * non l'estensione dichiarata), dimensioni in pixel. Il nome sul disco e' casuale.
 * @return array ["nome_file","nome_originale","mime","dimensione"]
 * @throws RuntimeException con un messaggio adatto all'utente
 */
function segn_salva_immagine(array $file, string $etichetta): array
{
    $err = (int) ($file["error"] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) throw new RuntimeException("$etichetta: " . segn_errore_upload($err));

    $tmp = (string) ($file["tmp_name"] ?? "");
    if ($tmp === "" || !is_uploaded_file($tmp)) throw new RuntimeException("$etichetta: file non valido");

    $dim = (int) ($file["size"] ?? 0);
    if ($dim <= 0) throw new RuntimeException("$etichetta: file vuoto");
    if ($dim > SEGN_MAX_BYTES_IMMAGINE) throw new RuntimeException("$etichetta: supera il limite di 5 MB");

    $mime = "";
    if (function_exists("finfo_open")) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = (string) finfo_file($fi, $tmp);
        finfo_close($fi);
    }
    $info = @getimagesize($tmp);
    if ($info === false) throw new RuntimeException("$etichetta: non e' un'immagine valida");
    if ($mime === "") $mime = (string) ($info["mime"] ?? "");
    if (!isset(SEGN_MIME_AMMESSI[$mime]) || ($info["mime"] ?? "") !== $mime) {
        throw new RuntimeException("$etichetta: formato non ammesso (usare PNG, JPG o WebP)");
    }
    if ($info[0] < 1 || $info[1] < 1 || $info[0] > SEGN_MAX_LATO_PX || $info[1] > SEGN_MAX_LATO_PX) {
        throw new RuntimeException("$etichetta: dimensioni in pixel non ammesse");
    }

    $dir = segn_cartella();
    if ($dir === null) throw new RuntimeException("Cartella degli allegati non scrivibile sul server");

    $nome = bin2hex(random_bytes(16)) . "." . SEGN_MIME_AMMESSI[$mime];
    if (!move_uploaded_file($tmp, $dir . "/" . $nome)) {
        throw new RuntimeException("$etichetta: salvataggio non riuscito");
    }
    @chmod($dir . "/" . $nome, 0644);

    return [
        "nome_file"      => $nome,
        "nome_originale" => segn_testo(basename((string) ($file["name"] ?? "")), 100),
        "mime"           => $mime,
        "dimensione"     => $dim,
    ];
}

/** Elimina allegati (file e righe) piu' vecchi di $giorni. La segnalazione resta. @return int allegati rimossi */
function segn_pulisci_allegati(int $giorni = SEGN_CONSERVA_GIORNI): int
{
    try {
        $conn = $GLOBALS["conn"] ?? null;
        if (!($conn instanceof mysqli) || !segn_tabelle_presenti()) return 0;
        $giorni = max(1, $giorni);
        $righe = query_all("SELECT id, nome_file FROM " . SEGN_TABELLA_ALLEGATI . "
                            WHERE data_ora < DATE_SUB(UTC_TIMESTAMP(), INTERVAL $giorni DAY) LIMIT 200");
        $ids = [];
        foreach ($righe as $r) {
            segn_elimina_file((string) $r["nome_file"]);
            $ids[] = (int) $r["id"];
        }
        if ($ids) mysqli_query($conn, "DELETE FROM " . SEGN_TABELLA_ALLEGATI . " WHERE id IN (" . implode(",", $ids) . ")");
        return count($ids);
    } catch (\Throwable $e) {
        return 0;
    }
}

// ----------------------------------------------------------------
// Notifica al gestore
// ----------------------------------------------------------------

/** Indirizzi email degli amministratori (allenatore associato all'utenza amministratore). */
function segn_email_gestori(int $stagione): array
{
    $righe = query_all("SELECT DISTINCT a.email
                        FROM NEW_UTENZE u
                        JOIN NEW_ALLENATORI a ON a.id_squadra = u.id AND a.stagione = u.stagione
                        WHERE u.stagione = $stagione AND UPPER(TRIM(u.amministratore)) = 'Y'
                          AND a.email <> ''");
    $out = [];
    foreach ($righe as $r) {
        $e = trim((string) $r["email"]);
        if (filter_var($e, FILTER_VALIDATE_EMAIL)) $out[strtolower($e)] = $e;
    }
    return array_values($out);
}

/**
 * Invia a ogni amministratore l'email di nuova segnalazione, con il link al dettaglio.
 * Non solleva mai eccezioni. @return string esito: "ok" | "ok_parziale" | "nessun_destinatario" | "invio_fallito"
 */
function segn_notifica_gestori(int $idSegnalazione, int $stagione, array $dati, int $nAllegati): string
{
    try {
        $dest = segn_email_gestori($stagione);
        if (!$dest) return "nessun_destinatario";

        $categoria = SEGN_CATEGORIE[$dati["categoria"]] ?? $dati["categoria"];
        $oggetto   = "Segnalazione #$idSegnalazione · $categoria · " . $dati["squadra"];
        $descr     = $dati["descrizione"];
        if (mb_strlen($descr, "UTF-8") > 1500) $descr = mb_substr($descr, 0, 1500, "UTF-8") . "…";

        $corpo = implode("\n", [
            "Nuova segnalazione #$idSegnalazione",
            "",
            "Categoria: $categoria",
            "Da: " . $dati["utente"] . " (" . $dati["squadra"] . ")",
            "Pagina: " . ($dati["pagina"] !== "" ? $dati["pagina"] : "n.d."),
            "Allegati: $nAllegati" . ($dati["contesto"] ? " · dati tecnici inclusi" : " · senza dati tecnici"),
            "",
            "Descrizione:",
            $descr,
            "",
            "Apri la segnalazione (serve l'accesso da amministratore):",
            SEGN_URL_APP . "/segnalazioni?id=" . $idSegnalazione,
        ]);

        $ok = 0;
        foreach ($dest as $a) {
            $esito = invia_email($a, $oggetto, $corpo);
            if (!empty($esito["ok"])) $ok++;
        }
        return $ok === count($dest) ? "ok" : ($ok > 0 ? "ok_parziale" : "invio_fallito");
    } catch (\Throwable $e) {
        return "invio_fallito";
    }
}
