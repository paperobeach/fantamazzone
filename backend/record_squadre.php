<?php
// ============================================================
// api/record_squadre.php
// GET ?competizione=CAMP|CHAMP  (default CAMP)
//
// Record delle squadre su tutte le stagioni (Dashboard lega > Record Squadre).
// Risposta:
// {
//   competizione, stagioni_partite: [..], stagioni_classifica: [..], stagione_in_corso,
//   stagione_assist,
//   record: [ { chiave, gruppo: partita|campionato|serie|fantamedia,
//               tipo: fanta|risultato|stagione|serie, titolo, descrizione, decimali,
//               righe: [ { pos, squadra, logo, stagione, valore, ... } ],
//               periodi: { pre: righe, post: righe } | null } ]
// }
// Campi in più per tipo: fanta/risultato { giornata, avversario, golf, gols, ftotale,
// ftotale_a }, stagione { partite, in_corso }, serie { da, a: {stagione, giornata}, in_corso }.
// periodi: classifiche senza (pre) e con (post) il bonus assist, solo per i record che ne
// risentono; stagione_assist = prima stagione con il bonus.
// Le righe coprono le posizioni 1..10, pari merito compresi. In Champions il gruppo
// "campionato" non è presente. Regole di calcolo in lib/RecordSquadre.php.
// ============================================================
require_once __DIR__ . "/connect.php";
require_once __DIR__ . "/lib/RecordSquadre.php";

$comp = strtoupper((string) param_str("competizione", false)) === "CHAMP" ? "CHAMP" : "CAMP";

api_success(["competizione" => $comp] + rsq_record($comp === "CHAMP"));
