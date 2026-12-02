-- ============================================================
-- Migrazione: avvisi periodici agli amministratori (email).
--
-- Da eseguire una tantum sul database esistente (es. da phpMyAdmin).
-- La stessa tabella e' gia' presente in Script DB/my_marighettia.sql
-- per le nuove installazioni.
-- ============================================================

--
-- Struttura della tabella `NEW_AVVISI_ADMIN`
--
-- Registro degli avvisi email inviati agli amministratori dal cron
-- cron_avvisi_admin.php (lib/AvvisiAdmin.php). Una riga per evento
-- (tipo + chiave, es. ORARI_SERIE_A_MANCANTI + "2026:G12"): serve a non
-- rinviare la stessa mail a ogni esecuzione del cron e a calcolare i
-- promemoria. Le date sono in UTC.
--

CREATE TABLE IF NOT EXISTS `NEW_AVVISI_ADMIN` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `tipo` varchar(30) NOT NULL COMMENT 'ORARI_SERIE_A_MANCANTI | SEGNALAZIONI_DA_ANALIZZARE | ...',
  `chiave` varchar(100) NOT NULL COMMENT 'Identifica l evento (es. stagione:G<giornata>, NUOVE)',
  `stagione` int NOT NULL DEFAULT '0',
  `primo_rilevamento` datetime NOT NULL COMMENT 'UTC, prima volta che l evento e stato notificato',
  `ultimo_invio` datetime DEFAULT NULL COMMENT 'UTC, ultima email inviata (base dei promemoria)',
  `n_invii` int NOT NULL DEFAULT '0' COMMENT 'Email di avviso + promemoria inviate',
  `n_destinatari` int NOT NULL DEFAULT '0' COMMENT 'Amministratori raggiunti nell ultimo invio',
  `esito` varchar(30) NOT NULL DEFAULT '' COMMENT 'ok | ok_parziale',
  `riepilogo` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_evento` (`tipo`,`chiave`),
  KEY `idx_ultimo_invio` (`ultimo_invio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
