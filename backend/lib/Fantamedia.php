<?php
// ============================================================
// backend/lib/Fantamedia.php
//
// FANTAMEDIA stagionale dei giocatori: media dei fantavoti (voto + bonus/malus
// della stagione) nelle giornate chiuse in cui il giocatore ha preso voto in
// Serie A, che fosse schierato o no. I "senza voto" non contano.
// Stessa definizione della pagina Svincolati (lib/MercatoRiparazione.php): vale
// quindi anche per chi è arrivato dal mercato o non è mai stato schierato.
//
// Va incluso DOPO connect.php (usa query_all / $conn).
// ============================================================

require_once __DIR__ . "/RegoleCalcolo.php";

/**
 * @param int[] $ids giocatori
 * @return array<int, array{presenze:int, fantamedia:float}> solo chi ha almeno un voto;
 *         vuoto se le regole di calcolo della stagione non sono configurate.
 */
function fm_fantamedie(int $stagione, array $ids): array
{
    global $conn;
    $ids = array_values(array_unique(array_map("intval", $ids)));
    if (!$ids) return [];
    try {
        $bonus = caricaConfigurazioneCalcolo($conn, $stagione)["bonus"];
    } catch (Throwable $e) {
        return [];   // senza bonus/malus la media non sarebbe una fantamedia
    }

    $chiuse = [];
    foreach (query_all("SELECT giornata FROM NEW_CALENDARIO_CK
                        WHERE stagione = $stagione AND ck_giocata = 'S'") as $r) $chiuse[(int) $r["giornata"]] = true;

    $acc = [];
    foreach (query_all("SELECT id_giocatore, giornata, voto, gf, gs, rp, rs, rf, au, amm, esp, ass
                        FROM NEW_VOTI_SERIE_A
                        WHERE stagione = $stagione AND sv <> 'Y' AND voto IS NOT NULL
                          AND id_giocatore IN (" . implode(",", $ids) . ")") as $v) {
        if ($chiuse && !isset($chiuse[(int) $v["giornata"]])) continue;
        $id = (int) $v["id_giocatore"];
        $acc[$id][] = CalcolatoreVoti::puntiGiocatore(["sv" => false, "voto" => (float) $v["voto"]] + $v, $bonus);
    }
    return array_map(fn($x) => ["presenze" => count($x), "fantamedia" => round(array_sum($x) / count($x), 2)], $acc);
}
