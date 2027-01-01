<?php
// ============================================================
// api/analisi_finanziaria.php
// GET (nessun parametro)
//
// Bilancio di ogni squadra su tutte le stagioni (Dashboard lega > Analisi
// finanziaria). Importi in euro. Risposta:
// {
//   importi: { quota, primo, secondo, champions },
//   stagioni: [..], stagione_in_corso, stagioni_escluse: [..],
//   premi_mancanti: [ { stagione, premi: [..] } ], totali: { quote, premi },
//   squadre: [ { chiave, nome, logo, utenze: [..], attiva, stagioni, uscite, entrate, saldo,
//                premi: { primo, secondo, champions },
//                andamento: [ { stagione, iscritta, quota, premi: [..], entrate,
//                               netto, saldo } ] } ]    // saldo = cumulato
// }
// Regole in lib/AnalisiFinanziaria.php.
// ============================================================
require_once __DIR__ . "/connect.php";
require_once __DIR__ . "/lib/AnalisiFinanziaria.php";

api_success(fin_bilancio());
