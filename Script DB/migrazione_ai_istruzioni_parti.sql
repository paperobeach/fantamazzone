-- ============================================================
-- Ulteriori istruzioni per le 4 parti degli articoli AI.
-- Da eseguire una tantum (es. da phpMyAdmin). Non dipende dalla
-- stagione e non è toccata da "Reset stagione".
-- ============================================================
CREATE TABLE IF NOT EXISTS `NEW_AI_ISTRUZIONI_PARTI` (
  `parte` varchar(20) NOT NULL COMMENT 'presentazione | svolgimento | conclusioni | prossima',
  `testo` text NOT NULL,
  `data_aggiornamento` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`parte`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
