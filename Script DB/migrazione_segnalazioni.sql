-- ============================================================
-- Migrazione: segnalazioni di problemi degli utenti
-- (pulsante "Segnala un problema" + pagina admin "Segnalazioni").
--
-- Da eseguire una tantum sul database esistente (es. da phpMyAdmin).
-- Le stesse tabelle sono gia' presenti in Script DB/my_marighettia.sql
-- per le nuove installazioni.
-- ============================================================

--
-- Struttura della tabella `NEW_SEGNALAZIONI`
--
-- Segnalazioni di problemi inviate dagli utenti con il pulsante "Segnala un
-- problema" (barra in alto). Ogni segnalazione porta con se' descrizione,
-- pagina, dati tecnici raccolti dal browser (contesto_json: ambiente, ultimi
-- errori JavaScript, ultime chiamate API) e uno o piu' allegati (screenshot
-- compreso: tabella NEW_SEGNALAZIONI_ALLEGATI). Gestione da "Segnalazioni"
-- (area amministratori). Le date sono in UTC.
--

CREATE TABLE `NEW_SEGNALAZIONI` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `data_ora` datetime NOT NULL COMMENT 'UTC',
  `data_agg` datetime DEFAULT NULL COMMENT 'UTC, ultima modifica dello stato/note',
  `stagione` int NOT NULL DEFAULT '0' COMMENT 'Stagione di accesso dell utente (NEW_UTENZE.stagione)',
  `id_utente` int NOT NULL DEFAULT '0' COMMENT 'NEW_UTENZE.id (= id squadra)',
  `utente` varchar(50) NOT NULL DEFAULT '' COMMENT 'Utenza al momento della segnalazione',
  `squadra` varchar(50) NOT NULL DEFAULT '' COMMENT 'Nome squadra al momento della segnalazione',
  `categoria` varchar(20) NOT NULL DEFAULT 'ALTRO' COMMENT 'DATI_GIOCATORE | PUNTEGGI | FORMAZIONE_MERCATO | GRAFICA | ALTRO',
  `descrizione` text NOT NULL,
  `pagina` varchar(255) NOT NULL DEFAULT '' COMMENT 'Percorso della pagina del sito (con eventuali parametri)',
  `contesto_json` mediumtext COMMENT 'Dati tecnici: ambiente, errori JS, chiamate API (senza token ne body)',
  `stato` varchar(12) NOT NULL DEFAULT 'NUOVA' COMMENT 'NUOVA | IN_CARICO | RISOLTA | RIFIUTATA',
  `note_gestore` text,
  `email_esito` varchar(30) DEFAULT NULL COMMENT 'ok | email_non_configurata | invio_fallito | ...',
  `ip_hash` char(32) NOT NULL DEFAULT '' COMMENT 'Hash dell IP: solo per il limite di invii',
  PRIMARY KEY (`id`),
  KEY `idx_stato` (`stato`,`data_ora`),
  KEY `idx_utente` (`id_utente`,`data_ora`),
  KEY `idx_ip` (`ip_hash`,`data_ora`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_SEGNALAZIONI_ALLEGATI`
--
-- Immagini allegate alle segnalazioni. Il file e' sul filesystem del server
-- (cartella segnalazioni_files/ dell'API, non accessibile direttamente dal web)
-- con nome casuale; qui restano solo i metadati. Retention: 90 giorni (file e
-- righe vengono rimossi in automatico; la segnalazione resta).
--

CREATE TABLE `NEW_SEGNALAZIONI_ALLEGATI` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `id_segnalazione` bigint NOT NULL,
  `tipo` varchar(10) NOT NULL DEFAULT 'ALLEGATO' COMMENT 'SCREENSHOT | ALLEGATO',
  `nome_file` varchar(40) NOT NULL COMMENT 'Nome casuale sul filesystem',
  `nome_originale` varchar(100) NOT NULL DEFAULT '',
  `mime` varchar(20) NOT NULL DEFAULT '' COMMENT 'image/jpeg | image/png | image/webp',
  `dimensione` int NOT NULL DEFAULT '0' COMMENT 'Byte',
  `data_ora` datetime NOT NULL COMMENT 'UTC',
  PRIMARY KEY (`id`),
  KEY `idx_segnalazione` (`id_segnalazione`),
  KEY `idx_data` (`data_ora`),
  CONSTRAINT `fk_segn_allegati` FOREIGN KEY (`id_segnalazione`) REFERENCES `NEW_SEGNALAZIONI` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

