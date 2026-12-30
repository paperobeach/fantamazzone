-- ============================================================
-- Sezioni del racconto di ogni partita negli articoli AI: tutto su tabella.
--
-- Porta in NEW_AI_ISTRUZIONI_PARTI le istruzioni delle 4 sezioni finora
-- scritte nel codice (lib/ArticoloParti.php) e rende le sezioni
-- parametriche: titolo, istruzioni, ordine e attivazione. Le "ulteriori
-- istruzioni" già salvate (colonna `testo`) NON vengono toccate.
--
-- Da eseguire UNA SOLA VOLTA (es. da phpMyAdmin) PRIMA di pubblicare il
-- nuovo codice: senza, la generazione degli articoli viene bloccata con un
-- messaggio che rimanda a questo file. Non dipende dalla stagione e non è
-- toccata da "Reset stagione".
--
-- Una seconda esecuzione si ferma sull'ALTER ("Duplicate column name"),
-- quindi non può sovrascrivere le modifiche fatte dal sito.
-- ============================================================

SET NAMES utf8mb4;

-- Nel caso non fosse mai stata eseguita migrazione_ai_istruzioni_parti.sql
CREATE TABLE IF NOT EXISTS `NEW_AI_ISTRUZIONI_PARTI` (
  `parte` varchar(20) NOT NULL,
  `testo` text NOT NULL,
  `data_aggiornamento` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`parte`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE `NEW_AI_ISTRUZIONI_PARTI`
  MODIFY COLUMN `parte` varchar(20) NOT NULL COMMENT 'Codice della sezione (assegnato dal sistema per le nuove)',
  ADD COLUMN `titolo` varchar(100) NOT NULL DEFAULT '' COMMENT 'Nome della sezione, usato nel prompt' AFTER `parte`,
  ADD COLUMN `istruzioni` text NOT NULL COMMENT 'Istruzioni della sezione' AFTER `titolo`,
  MODIFY COLUMN `testo` text NOT NULL COMMENT 'Ulteriori istruzioni (facoltative): prevalgono su istruzioni',
  ADD COLUMN `ordine` int NOT NULL DEFAULT 0 COMMENT 'Ordine di scrittura nel racconto' AFTER `testo`,
  ADD COLUMN `attivo` char(1) NOT NULL DEFAULT 'Y' COMMENT 'Y = inclusa nel prompt' AFTER `ordine`;

-- Istruzioni delle 4 sezioni esistenti, identiche a quelle finora nel prompt
INSERT INTO `NEW_AI_ISTRUZIONI_PARTI` (`parte`, `titolo`, `istruzioni`, `testo`, `ordine`, `attivo`) VALUES
('presentazione', 'Presentazione della partita',
'- Inventa il meteo e le condizioni del campo, coerenti con il periodo indicato in «DATE DI SERIE A»; l''ironia è ammessa ma non obbligatoria.
- Le due formazioni: modulo adottato, se è abituale o no per la squadra, giocatori di rilievo assenti.
- Stato delle due squadre: classifica, ultimo risultato in campionato, forma, ultima partita tra le due e storico degli incontri.
- Il totale dei crediti degli 11 titolari che scendono in campo.
- Aneddoti tra le due squadre solo se presenti nei dati (facoltativi).',
'', 10, 'Y'),
('svolgimento', 'Svolgimento della partita',
'- Segui il calendario di Serie A e metti in evidenza quando una delle due squadre ottiene bonus o malus rilevanti (gol, rigori sbagliati o parati, espulsioni, autogol).
- NON ripetere il costo dei giocatori: citalo, con ironia, solo per due o più gol, espulsioni e rigori sbagliati (righe con «CITA IL COSTO»).
- NON ripetere il fantavoto dei giocatori né i punteggi parziali o totali delle squadre.
- Individua il momento cruciale (riga «MOMENTO CRUCIALE»): il bonus/malus che ha deciso un risultato in bilico oppure, a risultato netto, quando il divario è cresciuto.
- Mercato di riparazione: se la scheda ha righe «MERCATO», dai risalto ai bonus/malus di chi è stato acquistato o ceduto, con ironia (un ceduto che segna altrove, un nuovo arrivo che fa danni).',
'', 20, 'Y'),
('conclusioni', 'Conclusioni della partita',
'- Risultato finale, in breve e con ironia.
- Possibili errori tattici alla luce dei bonus rimasti in panchina, con ironia.
- Colpi di fortuna (es. subentri dalla panchina), se determinanti per la vittoria, con ironia.
- Come si muove la classifica per le due squadre.
- Se una squadra è prima o ultima, cita la stagione in cui era già stata in quella posizione alla stessa giornata (riga «PRECEDENTE IN CLASSIFICA»).',
'', 30, 'Y'),
('prossima', 'Prossima partita',
'- In sintesi: il prossimo avversario di ciascuna squadra e la sua posizione in classifica.
- Con ironia, i possibili scenari (es. una sconfitta contro una concorrente diretta per il primo posto o in coda).
- Aneddoti e precedenti con il prossimo avversario solo se presenti (facoltativi).',
'', 40, 'Y')
ON DUPLICATE KEY UPDATE
  `titolo` = VALUES(`titolo`),
  `istruzioni` = VALUES(`istruzioni`),
  `ordine` = VALUES(`ordine`),
  `attivo` = VALUES(`attivo`);
