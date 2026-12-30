<?php
// ============================================================
// backend/lib/IdentitaSquadre.php
//
// IDENTITÀ di una squadra ATTRAVERSO LE STAGIONI (record di squadra, analisi
// finanziaria). L'id squadra vale solo dentro la stagione: la squadra è
// riconosciuta da NEW_UTENZE.utenza, stabile nel tempo, con gli alias di
// IS_ALIAS per chi ha cambiato login. Senza utenza si ripiega sul nome.
//
// Va incluso DOPO connect.php (usa query_all).
// ============================================================

/** Login cambiati nel tempo: vecchia utenza => utenza attuale (vedi Script DB/migrazione_albo_champions.sql). */
const IS_ALIAS = ["longobarda" => "longo"];   // Longobarda: 'longobarda' fino al 2013, 'longo' dal 2014

/** Chiave stabile da una utenza (senza maiuscole/spazi, con gli alias). */
function is_chiave_utenza(string $utenza): string
{
    $u = strtolower(trim($utenza));
    return "u:" . (IS_ALIAS[$u] ?? $u);
}

/**
 * Tutte le squadre di tutte le stagioni.
 * @return array "stagione-id" => { chiave, stagione, id, nome, logo }
 */
function is_squadre(): array
{
    $utenze = [];
    foreach (query_all("SELECT stagione, id, MIN(utenza) AS utenza FROM NEW_UTENZE GROUP BY stagione, id") as $u) {
        if (trim((string) $u["utenza"]) !== "") $utenze[(int) $u["stagione"] . "-" . (int) $u["id"]] = $u["utenza"];
    }
    $out = [];
    // NEW_GENERALE copre le stagioni storiche prive di righe in NEW_SQUADRE; nome e logo di NEW_SQUADRE prevalgono
    foreach (["SELECT stagione, id_squadra AS id, squadra AS nome, logo FROM NEW_GENERALE",
              "SELECT stagione, id, nome, logo FROM NEW_SQUADRE"] as $sql) {
        foreach (query_all($sql) as $r) {
            $k = (int) $r["stagione"] . "-" . (int) $r["id"];
            $nome = trim((string) $r["nome"]);
            $logo = trim((string) $r["logo"]);
            $out[$k] = [
                "chiave"   => isset($utenze[$k]) ? is_chiave_utenza($utenze[$k]) : "n:" . strtolower($nome),
                "stagione" => (int) $r["stagione"], "id" => (int) $r["id"],
                "nome"     => $nome !== "" ? $nome : ($out[$k]["nome"] ?? "Squadra " . (int) $r["id"]),
                "logo"     => $logo !== "" ? $logo : ($out[$k]["logo"] ?? null),
            ];
        }
    }
    return $out;
}

/** Nome e logo più recenti di ogni squadra: chiave => { nome, logo, ultima_stagione }. */
function is_ultimi_nomi(array $squadre): array
{
    usort($squadre, fn($a, $b) => $a["stagione"] <=> $b["stagione"]);
    $out = [];
    foreach ($squadre as $s) {
        $out[$s["chiave"]] = [
            "nome" => $s["nome"],
            "logo" => $s["logo"] ?? ($out[$s["chiave"]]["logo"] ?? null),
            "ultima_stagione" => $s["stagione"],
        ];
    }
    return $out;
}
