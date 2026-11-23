-- ============================================================
-- Migrazione: nuova fonte di voti PARZIALI "Fantacalcio"
-- (sheet "Fantacalcio" dello stesso file .xlsx dei voti "Italia").
--
-- I voti Fantacalcio sono disponibili appena finite le partite, i voti
-- Italia il giorno dopo. Servono alla simulazione LIVE della giornata
-- (in alternativa alle statistiche API) e NON entrano nel calcolo
-- ufficiale/chiusura della giornata, che usa solo NEW_VOTI_SERIE_A.
--
-- Priorità dei dati nella simulazione:
--   voto Italia (NEW_VOTI_SERIE_A) > voto Fantacalcio (NEW_VOTI_FANTACALCIO)
--   > editing manuale > dato API > 6 provvisorio
--
-- Da eseguire UNA VOLTA sul database esistente (es. da phpMyAdmin)
-- PRIMA di pubblicare il nuovo codice.
-- ============================================================
CREATE TABLE IF NOT EXISTS `NEW_VOTI_FANTACALCIO` (
  `stagione`     int           NOT NULL,
  `giornata`     int           NOT NULL,
  `id_giocatore` int           NOT NULL COMMENT 'Colonna "Cod." del file',
  `squadra`      varchar(50)   NOT NULL COMMENT 'Squadra di Serie A (intestazione del blocco)',
  `ruolo`        varchar(3)    NOT NULL COMMENT 'P, D, C, A oppure ALL (allenatore)',
  `nome`         varchar(60)   NOT NULL,
  `voto`         decimal(3,1)  NULL COMMENT 'NULL se il giocatore è entrato ma senza voto (SV = Y)',
  `sv`           char(1)       NOT NULL DEFAULT 'N' COMMENT 'Y = entrato ma senza voto (nel file voto con asterisco, es. 6*), N altrimenti',
  `gf`           int           NOT NULL DEFAULT 0,
  `gs`           int           NOT NULL DEFAULT 0,
  `rp`           int           NOT NULL DEFAULT 0,
  `rs`           int           NOT NULL DEFAULT 0,
  `rf`           int           NOT NULL DEFAULT 0,
  `au`           int           NOT NULL DEFAULT 0,
  `amm`          int           NOT NULL DEFAULT 0,
  `esp`          int           NOT NULL DEFAULT 0,
  `ass`          int           NOT NULL DEFAULT 0,
  PRIMARY KEY (`stagione`,`giornata`,`id_giocatore`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='Voti parziali dello sheet Fantacalcio (disponibili a fine partita, prima dei voti Italia)';

-- Flag di origine del dato nei voti simulati (come api / parziale)
ALTER TABLE `NEW_SIMULAZIONE_VOTI`
  ADD COLUMN `fantacalcio` tinyint NOT NULL DEFAULT '0' COMMENT '1 = dato dei voti Fantacalcio (fonte parziale, sheet Fantacalcio)';

ALTER TABLE `NEW_SIMULAZIONE_VOTI_CHAMP`
  ADD COLUMN `fantacalcio` tinyint NOT NULL DEFAULT '0' COMMENT '1 = dato dei voti Fantacalcio (fonte parziale, sheet Fantacalcio)';

ALTER TABLE `NEW_SIMULAZIONE_VOTI_ASG`
  ADD COLUMN `fantacalcio` tinyint NOT NULL DEFAULT '0' COMMENT '1 = dato dei voti Fantacalcio (fonte parziale, sheet Fantacalcio)';
