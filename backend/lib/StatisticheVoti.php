<?php
// ============================================================
// backend/lib/StatisticheVoti.php
//
// Statistiche sui voti puri (voto base, senza bonus/malus) condivise da:
//   dashboard_statistiche.php          widget "Voti" della Dashboard squadra
//   dashboard_lega_statistiche.php     widget "Voti" della Dashboard lega
// Le formule sono definite qui una sola volta, così squadra e lega restano coerenti.
//
// Non richiede connect.php (funzioni pure sui voti).
// ============================================================

/** Soglia di sufficienza del voto puro: >= soglia sufficiente, < soglia insufficiente. */
const DST_SOGLIA_SUFFICIENZA = 6.0;

/**
 * Distribuzione dei voti per fasce di ampiezza 1: [da, da+1), a partire dal
 * numero intero che contiene il voto minimo. Include le fasce vuote
 * intermedie, così il grafico non ha "buchi".
 */
function dst_fasce_voti(array $voti): array
{
    if (!$voti) return [];
    $da  = (int) floor(min($voti));
    $max = max($voti);
    $out = [];
    for ($a = $da; $a <= $max + 1e-9; $a++) {
        $n = 0;
        foreach ($voti as $v) if ($v >= $a - 1e-9 && $v < $a + 1 - 1e-9) $n++;
        $out[] = ["da" => $a, "a" => $a + 1, "n" => $n];
    }
    return $out;
}

/**
 * Statistiche dai voti puri (voto base, senza bonus/malus) dei giocatori della
 * squadra ($miei) e degli avversari ($avversari): liste di float, un voto per
 * giocatore per partita. Medie su tutti i voti; percentuali e fasce riguardano
 * i giocatori della squadra. Null se non c'è alcun voto.
 */
function dst_voti_stat(array $miei, array $avversari): ?array
{
    $n = count($miei);
    $nAvv = count($avversari);
    if ($n === 0 && $nAvv === 0) return null;

    $suff = count(array_filter($miei, fn($v) => $v >= DST_SOGLIA_SUFFICIENZA - 1e-9));
    $insu = $n - $suff;
    return [
        "soglia"       => DST_SOGLIA_SUFFICIENZA,
        "giocatori"    => ["n" => $n,    "media" => $n    ? round(array_sum($miei) / $n, 2) : null],
        "avversari"    => ["n" => $nAvv, "media" => $nAvv ? round(array_sum($avversari) / $nAvv, 2) : null],
        "sufficienti"   => ["n" => $suff, "perc" => $n ? round($suff / $n * 100, 1) : null],
        "insufficienti" => ["n" => $insu, "perc" => $n ? round($insu / $n * 100, 1) : null],
        "fasce"        => dst_fasce_voti($miei),
    ];
}
