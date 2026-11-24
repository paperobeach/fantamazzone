-- ============================================================
-- Tabella NEW_FORTUNA_CACHE
-- Cache dell'analisi per giornata dell'area "Analizza fortuna/sfortuna"
-- (Dashboard squadra, sezione "Scelte di formazione").
--
-- Per ogni squadra e giornata chiusa l'analisi valuta TUTTE le formazioni
-- possibili della rosa (calcolo pesante). Il risultato non cambia finché
-- non cambiano risultati, voti o formazioni, quindi viene salvato qui.
--   firma    hash dei dati di input: se cambia (correzione voti, riapertura e
--            nuova chiusura della giornata...) la riga viene ricalcolata
--   versione numero di versione del formato (FS_CACHE_VERSIONE in
--            backend/lib/FortunaSquadra.php): le righe di altre versioni
--            vengono ignorate
--   payload  JSON dell'analisi della giornata
-- Scritta e letta da backend/lib/FortunaSquadra.php. Se la tabella non esiste
-- l'analisi funziona comunque, ma ricalcola tutto a ogni richiesta.
-- Può essere svuotata in qualsiasi momento senza conseguenze.
-- ============================================================
CREATE TABLE IF NOT EXISTS `NEW_FORTUNA_CACHE` (
  `stagione`     int         NOT NULL,
  `id_squadra`   int         NOT NULL,
  `giornata`     int         NOT NULL,
  `versione`     int         NOT NULL DEFAULT '1',
  `firma`        char(32)    NOT NULL,
  `payload`      mediumtext  NOT NULL,
  `calcolato_il` datetime    NOT NULL,
  PRIMARY KEY (`stagione`,`id_squadra`,`giornata`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
