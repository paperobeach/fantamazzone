<?php
// ============================================================
// api/dashboard_fortuna.php
// GET ?stagione=2026&id_squadra=3&sezione=formazione|mercato|avversari|calendario
//     [&soglia_rarita=10]      (solo avversari: % di frequenza sotto cui un evento è "raro", 1-50)
//
// Area "Analizza fortuna/sfortuna" della Dashboard squadra. Perimetro: tutte le
// giornate chiuse del campionato della stagione. Ogni sezione ha una risposta propria
// (la pagina le richiede in parallelo):
//
//   formazione   scelte di formazione: bonus persi, fantapunteggio migliore vs reale ed
//                effetto sul risultato, medie per reparto, percentili, verdetto.
//                Il calcolo di tutte le formazioni possibili è pesante: il risultato di
//                ogni giornata viene salvato in NEW_FORTUNA_CACHE. Se il tempo a disposizione
//                non basta la risposta è parziale ("completo": false, con giornate_calcolate
//                e giornate_totali) e va richiamata finché "completo" è true.
//   mercato      indice di rendimento (bonus vs crediti), vista per ruolo, giocatori in tribuna.
//   avversari    catalogo di eventi rari (rarità empirica di lega) e scarti minimi.
//   calendario   fortuna del calendario (stessa misura della pagina "Fortuna del calendario"),
//                forza degli avversari, calendario residuo.
//
// Metodo e definizioni: backend/lib/FortunaSquadra.php.
// Sola lettura (salvo la cache dei calcoli). Solo giornate chiuse (o stagioni storiche):
// nessuna formazione di una giornata aperta viene mai esposta.
// ============================================================
require_once __DIR__ . "/connect.php";
require_once __DIR__ . "/lib/StatoGiornata.php";
require_once __DIR__ . "/lib/ChampionsCalendario.php";
require_once __DIR__ . "/lib/FormazioniChampions.php";
require_once __DIR__ . "/lib/DashboardSquadra.php";
require_once __DIR__ . "/lib/FortunaSquadra.php";

$stagione  = param_int("stagione");
$idSquadra = param_int("id_squadra");
$sezione   = strtolower(trim((string) (param_str("sezione", false) ?: "")));
if (!in_array($sezione, ["formazione", "mercato", "avversari", "calendario"], true)) {
    api_error("Sezione non valida (formazione, mercato, avversari, calendario)", 400);
}

$sq = query_one("SELECT id FROM NEW_SQUADRE WHERE id = $idSquadra AND stagione = $stagione");
if (!$sq) api_error("Squadra non trovata", 404);

try {
    switch ($sezione) {
        case "formazione":
            $dati = fs_formazione($stagione, $idSquadra);
            break;
        case "mercato":
            $dati = fs_mercato($stagione, $idSquadra);
            break;
        case "avversari":
            $soglia = param_int("soglia_rarita", false);
            $dati = fs_avversari($stagione, $idSquadra, $soglia !== null ? $soglia / 100 : FS_SOGLIA_RARITA_DEFAULT);
            break;
        default:
            $dati = fs_calendario($stagione, $idSquadra);
    }
} catch (Throwable $e) {
    error_log("dashboard_fortuna [$sezione]: " . $e->getMessage());
    api_error($e->getMessage(), 400);
}

api_success(["stagione" => $stagione, "id_squadra" => $idSquadra, "sezione" => $sezione] + $dati);
