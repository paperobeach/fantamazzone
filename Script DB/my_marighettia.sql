-- phpMyAdmin SQL Dump
-- version 5.2.0
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Creato il: Ott 05, 2026 alle 15:09
-- Versione del server: 8.0.45
-- Versione PHP: 8.0.22

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `my_marighettia`
--

-- --------------------------------------------------------

--
-- Struttura della tabella `ACCESSI`
--

CREATE TABLE `ACCESSI` (
  `stagione` int NOT NULL DEFAULT '0',
  `allenatore` varchar(50) NOT NULL DEFAULT '',
  `time` text
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `ALLENATORI`
--

CREATE TABLE `ALLENATORI` (
  `id` int NOT NULL DEFAULT '0',
  `descrizione` varchar(50) NOT NULL DEFAULT '',
  `id_squadra` int NOT NULL DEFAULT '0',
  `logo` varchar(20) NOT NULL DEFAULT '',
  `stagione` int NOT NULL DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `CALENDARIO`
--

CREATE TABLE `CALENDARIO` (
  `giornata` int NOT NULL DEFAULT '0',
  `posizione` int NOT NULL DEFAULT '0',
  `squadra` int NOT NULL DEFAULT '0',
  `stagione` int NOT NULL DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `CALENDARIO_CHAMP`
--

CREATE TABLE `CALENDARIO_CHAMP` (
  `stagione` int NOT NULL DEFAULT '0',
  `giornata` int NOT NULL DEFAULT '0',
  `giornata_camp` int NOT NULL DEFAULT '0',
  `posizione` int NOT NULL DEFAULT '0',
  `squadra` int NOT NULL DEFAULT '0',
  `girone` char(2) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `CALENDARIO_CK`
--

CREATE TABLE `CALENDARIO_CK` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `CK_GIOCATA` char(1) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `FLOP11`
--

CREATE TABLE `FLOP11` (
  `stagione` int NOT NULL DEFAULT '0',
  `id_giocatore` int NOT NULL DEFAULT '0',
  `giocatore` varchar(50) NOT NULL DEFAULT '',
  `media` decimal(6,2) NOT NULL DEFAULT '0.00',
  `ruolo` int NOT NULL DEFAULT '0',
  `giocate` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `squadra` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `FORMAZIONI`
--

CREATE TABLE `FORMAZIONI` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `ID_SQUADRA` int NOT NULL DEFAULT '0',
  `ID_GIOCATORE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `MAGLIA` int NOT NULL DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `FORMAZIONI_CK`
--

CREATE TABLE `FORMAZIONI_CK` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `ID_SQUADRA` int NOT NULL DEFAULT '0',
  `CK_INSERITA` char(1) NOT NULL DEFAULT '',
  `TIME` text NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `GENERALE`
--

CREATE TABLE `GENERALE` (
  `stagione` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `squadra` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT '',
  `punti` int NOT NULL DEFAULT '0',
  `partiteg` int NOT NULL DEFAULT '0',
  `vinte` int NOT NULL DEFAULT '0',
  `nulle` int NOT NULL DEFAULT '0',
  `perse` int NOT NULL DEFAULT '0',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `maxp` decimal(6,2) NOT NULL DEFAULT '0.00',
  `minp` decimal(6,2) NOT NULL DEFAULT '0.00',
  `media` decimal(6,2) NOT NULL DEFAULT '0.00',
  `media_a` decimal(6,2) NOT NULL DEFAULT '0.00',
  `segno` char(1) NOT NULL DEFAULT '',
  `media_mod_dif` decimal(3,2) DEFAULT '0.00',
  `media_mod_cc` decimal(3,2) DEFAULT '0.00',
  `media_mod_att` decimal(3,2) DEFAULT '0.00'
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `GENERALE_CHAMP`
--

CREATE TABLE `GENERALE_CHAMP` (
  `stagione` int NOT NULL DEFAULT '0',
  `squadra` int NOT NULL DEFAULT '0',
  `nome` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT '',
  `punti` int NOT NULL DEFAULT '0',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `girone` char(1) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `GIOCATORI`
--

CREATE TABLE `GIOCATORI` (
  `id` int NOT NULL DEFAULT '0',
  `stagione` int NOT NULL DEFAULT '0',
  `descrizione` varchar(50) NOT NULL DEFAULT '',
  `squadra` int NOT NULL DEFAULT '0',
  `flag` int NOT NULL DEFAULT '0',
  `ruolo` int NOT NULL DEFAULT '0',
  `nazione` varchar(50) NOT NULL DEFAULT '',
  `crediti` int NOT NULL DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `KULOVIC`
--

CREATE TABLE `KULOVIC` (
  `STAGIONE` int NOT NULL,
  `ID_SQUADRA` int NOT NULL,
  `SQUADRA` varchar(50) NOT NULL,
  `LOGO` varchar(20) NOT NULL,
  `PRIMO_RANGE` int NOT NULL,
  `SECONDO_RANGE` int NOT NULL,
  `TERZO_RANGE` int NOT NULL,
  `QUARTO_RANGE` int NOT NULL,
  `QUINTO_RANGE` int NOT NULL,
  `PRIMO_RANGE_A` int NOT NULL,
  `SECONDO_RANGE_A` int NOT NULL,
  `TERZO_RANGE_A` int NOT NULL,
  `QUARTO_RANGE_A` int NOT NULL,
  `QUINTO_RANGE_A` int NOT NULL,
  `PIUTRE` int NOT NULL,
  `PIUDUECINQUE` int NOT NULL,
  `MENOTRE` int NOT NULL,
  `MENODUECINQUE` int NOT NULL,
  `CULO` int NOT NULL,
  `SFIGA` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `MESSAGGI`
--

CREATE TABLE `MESSAGGI` (
  `id` int NOT NULL DEFAULT '0',
  `stagione` int NOT NULL DEFAULT '0',
  `mittente` int NOT NULL DEFAULT '0',
  `destinatario` int NOT NULL DEFAULT '0',
  `messaggio` varchar(100) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NAZIONI`
--

CREATE TABLE `NAZIONI` (
  `nazione` varchar(50) NOT NULL DEFAULT '',
  `bandiera` varchar(50) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_ACCESSI`
--

CREATE TABLE `NEW_ACCESSI` (
  `stagione` int NOT NULL DEFAULT '0',
  `allenatore` varchar(50) NOT NULL DEFAULT '',
  `time` text
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_ALBO_ORO`
--
-- Albo d'oro storico per la "Dashboard squadra": una riga per ogni
-- piazzamento di rilievo. La squadra e' identificata da NEW_UTENZE.utenza
-- (stabile tra le stagioni, a differenza dell'id squadra).
--   competizione: 'CAMP' (campionato) | 'CHAMP' (Champions)
--   posizione:    1 = vincitore, 2 = secondo posto (CAMP) / finale persa (CHAMP),
--                 99 = ultimo posto (solo CAMP, maglia nera)
-- Usata anche dalla pagina "Albo d'oro" (api/albo_oro.php).
--

CREATE TABLE `NEW_ALBO_ORO` (
  `stagione` int NOT NULL,
  `competizione` varchar(5) NOT NULL COMMENT 'CAMP | CHAMP',
  `posizione` tinyint NOT NULL COMMENT '1 = vincitore, 2 = secondo posto / finale persa, 99 = ultimo (solo CAMP)',
  `utenza` varchar(50) NOT NULL COMMENT 'NEW_UTENZE.utenza',
  PRIMARY KEY (`stagione`,`competizione`,`posizione`),
  KEY `idx_albo_utenza` (`utenza`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_ALLENATORI`
--

CREATE TABLE `NEW_ALLENATORI` (
  `id` int NOT NULL DEFAULT '0',
  `descrizione` varchar(50) NOT NULL DEFAULT '',
  `id_squadra` int NOT NULL DEFAULT '0',
  `logo` varchar(20) NOT NULL DEFAULT '',
  `stagione` int NOT NULL DEFAULT '0',
  `email` varchar(120) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_API_LOG`
--

CREATE TABLE `NEW_API_LOG` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `data_ora` datetime NOT NULL COMMENT 'UTC (il contatore giornaliero di API-Football riparte a mezzanotte UTC)',
  `stagione` int NOT NULL DEFAULT '0',
  `endpoint` varchar(80) NOT NULL,
  `parametri` varchar(255) NOT NULL DEFAULT '',
  `http` smallint NOT NULL DEFAULT '0',
  `ms` int NOT NULL DEFAULT '0',
  `ok` char(1) NOT NULL DEFAULT 'N' COMMENT 'Y = risposta valida senza errori',
  `richieste_rimaste` int DEFAULT NULL COMMENT 'Richieste giornaliere residue (header x-ratelimit-requests-remaining)',
  `errore` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_data` (`data_ora`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_API_MAPPING_GIOCATORI`
--

CREATE TABLE `NEW_API_MAPPING_GIOCATORI` (
  `stagione` int NOT NULL,
  `api_player_id` int NOT NULL COMMENT 'ID giocatore in API-Football',
  `api_team_id` int DEFAULT NULL,
  `api_nome` varchar(80) NOT NULL DEFAULT '',
  `api_ruolo` varchar(20) NOT NULL DEFAULT '' COMMENT 'Goalkeeper, Defender, Midfielder, Attacker',
  `numero` smallint DEFAULT NULL,
  `id_giocatore` int DEFAULT NULL COMMENT 'NEW_GIOCATORI_BASE_ASTA.id_giocatore (NULL = non ancora associato)',
  `metodo` varchar(10) DEFAULT NULL COMMENT 'AUTO | MANUALE',
  `punteggio` smallint DEFAULT NULL COMMENT 'Affidabilità dell''abbinamento automatico (0-100)',
  `aggiornato_il` datetime NOT NULL,
  PRIMARY KEY (`stagione`,`api_player_id`),
  KEY `idx_giocatore` (`stagione`,`id_giocatore`),
  KEY `idx_team` (`stagione`,`api_team_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_API_MAPPING_SQUADRE`
--

CREATE TABLE `NEW_API_MAPPING_SQUADRE` (
  `stagione` int NOT NULL,
  `api_team_id` int NOT NULL COMMENT 'ID squadra in API-Football',
  `api_nome` varchar(80) NOT NULL DEFAULT '',
  `squadra_serie_a` varchar(50) DEFAULT NULL COMMENT 'Nome come in NEW_CALENDARIO_SERIE_A / NEW_GIOCATORI_BASE_ASTA (NULL = non associata)',
  `metodo` varchar(10) DEFAULT NULL COMMENT 'AUTO | MANUALE',
  `aggiornato_il` datetime NOT NULL,
  PRIMARY KEY (`stagione`,`api_team_id`),
  KEY `idx_squadra` (`stagione`,`squadra_serie_a`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_API_PARTITE`
--

CREATE TABLE `NEW_API_PARTITE` (
  `stagione` int NOT NULL,
  `giornata` int NOT NULL COMMENT 'Giornata di SERIE A (come NEW_CALENDARIO_SERIE_A)',
  `n_partita` int NOT NULL COMMENT 'N° partita nella giornata (come NEW_CALENDARIO_SERIE_A)',
  `api_fixture_id` int DEFAULT NULL,
  `api_stato` varchar(10) NOT NULL DEFAULT '' COMMENT 'Stato API-Football: NS, 1H, HT, 2H, ET, P, FT, AET, PEN, PST, CANC, ABD, SUSP, INT, AWD, WO',
  `gol_casa` smallint DEFAULT NULL,
  `gol_ospite` smallint DEFAULT NULL,
  `ultimo_controllo` datetime DEFAULT NULL COMMENT 'Ultima chiamata API su questa partita (ora di Roma)',
  `ultimo_sync` datetime DEFAULT NULL COMMENT 'Ultimo salvataggio delle statistiche giocatore (ora di Roma)',
  `n_controlli` int NOT NULL DEFAULT '0',
  `dettaglio_finale` char(1) NOT NULL DEFAULT 'N' COMMENT 'Y = statistiche a partita conclusa già salvate: nessuna ulteriore chiamata',
  `n_giocatori` int NOT NULL DEFAULT '0' COMMENT 'Giocatori con statistiche salvate',
  `n_non_mappati` int NOT NULL DEFAULT '0' COMMENT 'Giocatori della partita senza associazione a NEW_GIOCATORI_BASE_ASTA',
  `errore` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`stagione`,`giornata`,`n_partita`),
  KEY `idx_fixture` (`stagione`,`api_fixture_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_API_STATISTICHE`
--

CREATE TABLE `NEW_API_STATISTICHE` (
  `stagione` int NOT NULL,
  `api_fixture_id` int NOT NULL,
  `api_player_id` int NOT NULL,
  `api_team_id` int DEFAULT NULL,
  `presente` char(1) NOT NULL DEFAULT 'N' COMMENT 'Y = ha giocato (minuti > 0), N = in distinta ma non entrato',
  `minuti` smallint NOT NULL DEFAULT '0',
  `titolare` char(1) NOT NULL DEFAULT 'N',
  `voto_api` decimal(3,1) DEFAULT NULL COMMENT 'Rating di API-Football (NON è il fantavoto)',
  `gf` int NOT NULL DEFAULT '0',
  `gs` int NOT NULL DEFAULT '0',
  `rp` int NOT NULL DEFAULT '0',
  `rs` int NOT NULL DEFAULT '0',
  `rf` int NOT NULL DEFAULT '0',
  `au` int NOT NULL DEFAULT '0',
  `amm` int NOT NULL DEFAULT '0',
  `esp` int NOT NULL DEFAULT '0',
  `ass` int NOT NULL DEFAULT '0',
  `aggiornato_il` datetime NOT NULL,
  PRIMARY KEY (`stagione`,`api_fixture_id`,`api_player_id`),
  KEY `idx_player` (`stagione`,`api_player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_ARTICOLI`
--

CREATE TABLE `NEW_ARTICOLI` (
  `id` int NOT NULL AUTO_INCREMENT,
  `stagione` int NOT NULL,
  `giornata` int NOT NULL,
  `titolo` varchar(250) NOT NULL DEFAULT '',
  `sommario` text,
  `testo` mediumtext,
  `stato` varchar(10) NOT NULL DEFAULT 'bozza' COMMENT 'bozza | pubblicato',
  `modello` varchar(60) NOT NULL DEFAULT '',
  `troncato` char(1) NOT NULL DEFAULT 'N' COMMENT 'Y = risposta interrotta per limite di token',
  `token_input_stimati` int DEFAULT NULL,
  `costo_stimato_usd` decimal(10,6) DEFAULT NULL,
  `token_input` int DEFAULT NULL,
  `token_output` int DEFAULT NULL,
  `costo_usd` decimal(10,6) DEFAULT NULL,
  `creato_da` varchar(50) NOT NULL DEFAULT '',
  `episodi_usati` varchar(200) NOT NULL DEFAULT '' COMMENT 'id NEW_EPISODI_LEGA separati da virgola',
  `data_generazione` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `data_pubblicazione` datetime DEFAULT NULL,
  `formato` varchar(10) NOT NULL DEFAULT 'articolo' COMMENT 'articolo | edizione',
  `contesto_giornata` text COMMENT 'Note di giornata inserite da chi genera l''articolo',
  `id_immagine_copertina` int DEFAULT NULL COMMENT 'NEW_IMMAGINI_GAZZETTA.id',
  `immagini_usate` varchar(300) NOT NULL DEFAULT '' COMMENT 'id NEW_IMMAGINI_GAZZETTA separati da virgola',
  PRIMARY KEY (`id`),
  KEY `idx_stagione_giornata` (`stagione`,`giornata`),
  KEY `idx_data_generazione` (`data_generazione`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_ARTICOLI_PAGINE`
--

CREATE TABLE `NEW_ARTICOLI_PAGINE` (
  `id` int NOT NULL AUTO_INCREMENT,
  `id_articolo` int NOT NULL,
  `ordine` int NOT NULL,
  `tipo` varchar(12) NOT NULL DEFAULT 'partita' COMMENT 'partita | commento',
  `competizione` varchar(12) NOT NULL DEFAULT '' COMMENT 'campionato | champions',
  `titolo` varchar(250) NOT NULL DEFAULT '',
  `testo` mediumtext,
  `id_immagine` int DEFAULT NULL COMMENT 'NEW_IMMAGINI_GAZZETTA.id',
  `didascalia` varchar(300) NOT NULL DEFAULT '',
  `dati` mediumtext COMMENT 'JSON: fatti della pagina',
  PRIMARY KEY (`id`),
  KEY `idx_articolo_ordine` (`id_articolo`,`ordine`),
  CONSTRAINT `fk_pagine_articolo` FOREIGN KEY (`id_articolo`) REFERENCES `NEW_ARTICOLI` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_AI_ISTRUZIONI_PARTI`
-- Sezioni del racconto di ogni partita negli articoli AI (parametriche:
-- gestite da "Impostazioni articoli" -> "Sezioni dell'articolo").
--

CREATE TABLE `NEW_AI_ISTRUZIONI_PARTI` (
  `parte` varchar(20) NOT NULL COMMENT 'Codice della sezione (assegnato dal sistema per le nuove)',
  `titolo` varchar(100) NOT NULL DEFAULT '' COMMENT 'Nome della sezione, usato nel prompt',
  `istruzioni` text NOT NULL COMMENT 'Istruzioni della sezione',
  `testo` text NOT NULL COMMENT 'Ulteriori istruzioni (facoltative): prevalgono su istruzioni',
  `ordine` int NOT NULL DEFAULT '0' COMMENT 'Ordine di scrittura nel racconto',
  `attivo` char(1) NOT NULL DEFAULT 'Y' COMMENT 'Y = inclusa nel prompt',
  `data_aggiornamento` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`parte`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dati iniziali per la tabella `NEW_AI_ISTRUZIONI_PARTI`
-- (senza sezioni attive gli articoli AI non si possono generare)
--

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
'', 40, 'Y');

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_AI_JOBS`
--

CREATE TABLE `NEW_AI_JOBS` (
  `id` int NOT NULL AUTO_INCREMENT,
  `stagione` int NOT NULL,
  `giornata` int NOT NULL,
  `formato` varchar(10) NOT NULL DEFAULT 'articolo' COMMENT 'articolo | edizione',
  `modello` varchar(60) NOT NULL DEFAULT '',
  `batch_id` varchar(80) NOT NULL DEFAULT '' COMMENT 'id del Message Batch di Anthropic',
  `stato` varchar(14) NOT NULL DEFAULT 'in_corso' COMMENT 'in_corso | in_salvataggio | completato | errore',
  `prompt_hash` varchar(64) NOT NULL DEFAULT '',
  `contesto_giornata` text COMMENT 'Note di giornata inserite da chi genera',
  `creato_da` varchar(50) NOT NULL DEFAULT '',
  `token_input_stimati` int DEFAULT NULL,
  `costo_stimato_usd` decimal(10,6) DEFAULT NULL,
  `costo_massimo_usd` decimal(10,6) DEFAULT NULL,
  `id_articolo` int DEFAULT NULL COMMENT 'NEW_ARTICOLI.id della bozza salvata',
  `errore` text,
  `data_creazione` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `data_aggiornamento` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `data_fine` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_stagione_giornata` (`stagione`,`giornata`,`formato`),
  KEY `idx_stato` (`stato`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_ASG_OK`
-- All Star Game: ok registrato da ciascun fantallenatore sulla formazione della propria
-- compagine (Est/Ovest). Si azzera a ogni modifica della formazione.
--

CREATE TABLE `NEW_ASG_OK` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `ID_SQUADRA` int NOT NULL DEFAULT '0' COMMENT 'Fantallenatore (id squadra reale) che ha dato l''ok',
  `ID_LATO` int NOT NULL DEFAULT '0' COMMENT 'Compagine: 901 = Est, 902 = Ovest',
  `OK_IL` datetime NOT NULL,
  PRIMARY KEY (`STAGIONE`,`GIORNATA`,`ID_SQUADRA`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_ASG_STATO`
-- All Star Game: stato della formazione di ciascuna compagine (bozza / inviata)
--

CREATE TABLE `NEW_ASG_STATO` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `ID_SQUADRA` int NOT NULL DEFAULT '0' COMMENT 'Compagine: 901 = Est, 902 = Ovest',
  `INVIATA` tinyint NOT NULL DEFAULT '0' COMMENT '1 = formazione inviata (definitiva)',
  `INVIATA_DA` int DEFAULT NULL COMMENT 'Fantallenatore (id squadra reale) che ha eseguito l''invio',
  `INVIATA_IL` datetime DEFAULT NULL,
  `AGGIORNATA_DA` int DEFAULT NULL COMMENT 'Ultimo fantallenatore che ha modificato la bozza',
  `AGGIORNATA_IL` datetime DEFAULT NULL,
  PRIMARY KEY (`STAGIONE`,`GIORNATA`,`ID_SQUADRA`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_AVVISI_ADMIN`
--
-- Registro degli avvisi email inviati agli amministratori dal cron
-- cron_avvisi_admin.php (lib/AvvisiAdmin.php). Una riga per evento
-- (tipo + chiave, es. ORARI_SERIE_A_MANCANTI + "2026:G12"): serve a non
-- rinviare la stessa mail a ogni esecuzione del cron e a calcolare i
-- promemoria. Le date sono in UTC.
--

CREATE TABLE `NEW_AVVISI_ADMIN` (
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

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_FORMAZIONI_ASG`
-- All Star Game: formazione della compagine (ID_SQUADRA 901 = Est, 902 = Ovest).
-- Stessa codifica di NEW_FORMAZIONI: MAGLIA 1..11 titolari, 12+ panchina.
--

CREATE TABLE `NEW_FORMAZIONI_ASG` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `ID_SQUADRA` int NOT NULL DEFAULT '0' COMMENT 'Compagine: 901 = Est, 902 = Ovest',
  `ID_GIOCATORE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `MAGLIA` int NOT NULL DEFAULT '0',
  KEY `idx_formazioni_asg` (`STAGIONE`,`GIORNATA`,`ID_SQUADRA`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_RIGORISTI_ASG`
-- All Star Game: ordine dei rigoristi (come NEW_RIGORISTI_CHAMP)
--

CREATE TABLE `NEW_RIGORISTI_ASG` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `ID_SQUADRA` int NOT NULL DEFAULT '0' COMMENT 'Compagine: 901 = Est, 902 = Ovest',
  `ID_GIOCATORE` int NOT NULL DEFAULT '0',
  `ORDINE` int NOT NULL DEFAULT '0' COMMENT 'Ordine di tiro: 1..11 titolari, poi i panchinari'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_RISULTATI_ASG`
-- All Star Game: risultato (due righe, una per compagine; id_squadra 901 = Est, 902 = Ovest)
--

CREATE TABLE `NEW_RISULTATI_ASG` (
  `giornata` int NOT NULL DEFAULT '0',
  `stagione` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0' COMMENT 'Compagine: 901 = Est, 902 = Ovest',
  `id_squadra_a` int NOT NULL DEFAULT '0',
  `ftotale` decimal(6,2) NOT NULL DEFAULT '0.00',
  `ftotale_a` decimal(6,2) NOT NULL DEFAULT '0.00',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `modificatore` int NOT NULL DEFAULT '0',
  `modificatore_a` int NOT NULL DEFAULT '0',
  `punti` int NOT NULL DEFAULT '0',
  `fattore_campo` int NOT NULL DEFAULT '0',
  `segno` char(1) NOT NULL DEFAULT '',
  `mod_att` decimal(5,2) NOT NULL DEFAULT '0.00',
  `num_cc` int NOT NULL DEFAULT '0',
  `tot_cc` decimal(6,2) NOT NULL DEFAULT '0.00',
  `mod_cc` decimal(5,2) NOT NULL DEFAULT '0.00',
  `supp_giocati` tinyint NOT NULL DEFAULT '0' COMMENT '1 = la partita ha avuto i supplementari',
  `supp_ftotale` decimal(6,2) NOT NULL DEFAULT '0.00' COMMENT 'Punti dei 3 panchinari dei supplementari (squadra)',
  `supp_golf` int NOT NULL DEFAULT '0' COMMENT 'Gol segnati ai supplementari',
  `supp_gols` int NOT NULL DEFAULT '0' COMMENT 'Gol subiti ai supplementari',
  `rig_giocati` tinyint NOT NULL DEFAULT '0' COMMENT '1 = la partita e'' stata decisa ai calci di rigore',
  `rig_golf` int NOT NULL DEFAULT '0' COMMENT 'Rigori realizzati',
  `rig_gols` int NOT NULL DEFAULT '0' COMMENT 'Rigori realizzati dall''avversaria',
  `passa` tinyint NOT NULL DEFAULT '0' COMMENT '1 = la compagine vince la sfida',
  `dett_extra` text COMMENT 'JSON con il dettaglio di supplementari e rigori',
  PRIMARY KEY (`stagione`,`giornata`,`id_squadra`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_SIMULAZIONE_RISULTATI_ASG`
--

CREATE TABLE `NEW_SIMULAZIONE_RISULTATI_ASG` (
  `giornata` int NOT NULL,
  `stagione` int NOT NULL,
  `id_squadra` int NOT NULL COMMENT 'Compagine: 901 = Est, 902 = Ovest',
  `id_squadra_a` int NOT NULL,
  `ftotale` decimal(6,2) NOT NULL DEFAULT '0.00',
  `ftotale_a` decimal(6,2) NOT NULL DEFAULT '0.00',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `modificatore` int NOT NULL DEFAULT '0',
  `modificatore_a` int NOT NULL DEFAULT '0',
  `punti` int NOT NULL DEFAULT '0',
  `fattore_campo` int NOT NULL DEFAULT '0',
  `segno` char(1) NOT NULL DEFAULT '',
  `mod_att` decimal(5,2) NOT NULL DEFAULT '0.00',
  `num_cc` int NOT NULL DEFAULT '0',
  `tot_cc` decimal(6,2) NOT NULL DEFAULT '0.00',
  `mod_cc` decimal(5,2) NOT NULL DEFAULT '0.00',
  `calcolato_il` datetime(3) NOT NULL,
  `simulato_da` varchar(50) DEFAULT NULL COMMENT 'Utente che ha eseguito la simulazione',
  `supp_giocati` tinyint NOT NULL DEFAULT '0' COMMENT '1 = la partita ha avuto i supplementari',
  `supp_ftotale` decimal(6,2) NOT NULL DEFAULT '0.00' COMMENT 'Punti dei 3 panchinari dei supplementari (squadra)',
  `supp_golf` int NOT NULL DEFAULT '0' COMMENT 'Gol segnati ai supplementari',
  `supp_gols` int NOT NULL DEFAULT '0' COMMENT 'Gol subiti ai supplementari',
  `rig_giocati` tinyint NOT NULL DEFAULT '0' COMMENT '1 = la partita e'' stata decisa ai calci di rigore',
  `rig_golf` int NOT NULL DEFAULT '0' COMMENT 'Rigori realizzati',
  `rig_gols` int NOT NULL DEFAULT '0' COMMENT 'Rigori realizzati dall''avversaria',
  `passa` tinyint NOT NULL DEFAULT '0' COMMENT '1 = la compagine vince la sfida',
  `dett_extra` text COMMENT 'JSON con il dettaglio di supplementari e rigori'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_SIMULAZIONE_VOTI_ASG`
--

CREATE TABLE `NEW_SIMULAZIONE_VOTI_ASG` (
  `stagione` int NOT NULL,
  `giornata` int NOT NULL,
  `id_squadra` int NOT NULL COMMENT 'Compagine: 901 = Est, 902 = Ovest',
  `id_giocatore` int NOT NULL COMMENT 'Negativo = riserva d''ufficio fittizia (come NEW_VOTI)',
  `voto` decimal(3,1) NOT NULL DEFAULT '0.0',
  `reti` int NOT NULL DEFAULT '0',
  `ammonizioni` int NOT NULL DEFAULT '0',
  `espulsioni` int NOT NULL DEFAULT '0',
  `autogol` int NOT NULL DEFAULT '0',
  `retis` int NOT NULL DEFAULT '0',
  `rigores` int NOT NULL DEFAULT '0' COMMENT 'Rp + Rf (come NEW_VOTI)',
  `rigorep` int NOT NULL DEFAULT '0' COMMENT 'Rs (come NEW_VOTI)',
  `rufficio` int NOT NULL DEFAULT '0',
  `giocata` int NOT NULL DEFAULT '0',
  `totale` decimal(6,2) NOT NULL DEFAULT '0.00',
  `assist` int NOT NULL DEFAULT '0',
  `provvisorio` tinyint NOT NULL DEFAULT '0',
  `manuale` tinyint NOT NULL DEFAULT '0',
  `api` tinyint NOT NULL DEFAULT '0' COMMENT '1 = dato delle statistiche API',
  `parziale` tinyint NOT NULL DEFAULT '0' COMMENT '1 = partita di Serie A ancora in corso (dato parziale)',
  `fantacalcio` tinyint NOT NULL DEFAULT '0' COMMENT '1 = dato dei voti Fantacalcio (fonte parziale, sheet Fantacalcio)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_VOTI_ASG`
--

CREATE TABLE `NEW_VOTI_ASG` (
  `id_squadra` int NOT NULL DEFAULT '0' COMMENT 'Compagine: 901 = Est, 902 = Ovest',
  `id_giocatore` int NOT NULL DEFAULT '0' COMMENT 'Negativo = riserva d''ufficio fittizia (come NEW_VOTI)',
  `stagione` int NOT NULL DEFAULT '0',
  `voto` decimal(3,1) NOT NULL DEFAULT '0.0',
  `giornata` int NOT NULL DEFAULT '0',
  `reti` int DEFAULT '0',
  `ammonizioni` int DEFAULT '0',
  `espulsioni` int DEFAULT '0',
  `autogol` int DEFAULT '0',
  `retis` int DEFAULT '0',
  `rigores` int DEFAULT '0',
  `rigorep` int DEFAULT '0',
  `rufficio` int DEFAULT '0',
  `giocata` int NOT NULL DEFAULT '0',
  `totale` decimal(6,2) NOT NULL DEFAULT '0.00',
  `assist` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_CALENDARIO`
--

CREATE TABLE `NEW_CALENDARIO` (
  `giornata` int NOT NULL DEFAULT '0',
  `posizione` int NOT NULL DEFAULT '0',
  `squadra` int NOT NULL DEFAULT '0',
  `stagione` int NOT NULL DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_CALENDARIO_CHAMP`
--

CREATE TABLE `NEW_CALENDARIO_CHAMP` (
  `stagione` int NOT NULL DEFAULT '0',
  `giornata` int NOT NULL DEFAULT '0',
  `giornata_camp` int NOT NULL DEFAULT '0',
  `posizione` int NOT NULL DEFAULT '0',
  `squadra` int NOT NULL DEFAULT '0',
  `girone` char(2) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_CALENDARIO_CK`
--

CREATE TABLE `NEW_CALENDARIO_CK` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `CK_GIOCATA` char(1) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_CALENDARIO_SERIE_A`
--

CREATE TABLE `NEW_CALENDARIO_SERIE_A` (
  `stagione` int NOT NULL,
  `giornata` int NOT NULL,
  `n_partita` int NOT NULL COMMENT 'N° partita nella giornata',
  `data_partita` date NOT NULL,
  `ora_partita` time DEFAULT NULL COMMENT 'NULL se orario da definire (TBD)',
  `squadra_casa` varchar(50) NOT NULL,
  `squadra_ospite` varchar(50) NOT NULL,
  `prima_partita` char(1) NOT NULL DEFAULT 'N' COMMENT 'S = prima partita della giornata',
  `stato_orario` varchar(30) NOT NULL DEFAULT '' COMMENT 'Es. Ufficiale, Orario da definire'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_CONTESTO_FISSO`
--

CREATE TABLE `NEW_CONTESTO_FISSO` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tipo` varchar(10) NOT NULL DEFAULT 'contesto' COMMENT 'contesto | stile',
  `titolo` varchar(100) NOT NULL,
  `testo` text NOT NULL,
  `ordine` int NOT NULL DEFAULT '0',
  `attivo` char(1) NOT NULL DEFAULT 'Y',
  `data_aggiornamento` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tipo_ordine` (`tipo`,`ordine`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_EPISODI_LEGA`
--

CREATE TABLE `NEW_EPISODI_LEGA` (
  `id` int NOT NULL AUTO_INCREMENT,
  `data_episodio` date DEFAULT NULL,
  `titolo` varchar(150) NOT NULL,
  `descrizione` text NOT NULL,
  `tag` varchar(200) NOT NULL DEFAULT '',
  `utenze` varchar(500) NOT NULL DEFAULT '' COMMENT 'NEW_UTENZE.utenza separate da virgola',
  `attivo` char(1) NOT NULL DEFAULT 'Y',
  `ultimo_utilizzo` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_FLOP11`
--

CREATE TABLE `NEW_FLOP11` (
  `stagione` int NOT NULL DEFAULT '0',
  `id_giocatore` int NOT NULL DEFAULT '0',
  `giocatore` varchar(50) NOT NULL DEFAULT '',
  `media` decimal(6,2) NOT NULL DEFAULT '0.00',
  `ruolo` int NOT NULL DEFAULT '0',
  `giocate` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `squadra` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------
--
-- Struttura della tabella `NEW_FLOP11_CHAMP`
--

CREATE TABLE `NEW_FLOP11_CHAMP` (
  `stagione` int NOT NULL DEFAULT '0',
  `id_giocatore` int NOT NULL DEFAULT '0',
  `giocatore` varchar(50) NOT NULL DEFAULT '',
  `media` decimal(6,2) NOT NULL DEFAULT '0.00',
  `ruolo` int NOT NULL DEFAULT '0',
  `giocate` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `squadra` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_FORMAZIONI`
--

CREATE TABLE `NEW_FORMAZIONI` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `ID_SQUADRA` int NOT NULL DEFAULT '0',
  `ID_GIOCATORE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `MAGLIA` int NOT NULL DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_FORMAZIONI_BCK2026`
--

CREATE TABLE `NEW_FORMAZIONI_BCK2026` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `ID_SQUADRA` int NOT NULL DEFAULT '0',
  `ID_GIOCATORE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `MAGLIA` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_FORMAZIONI_CHAMP`
--

CREATE TABLE `NEW_FORMAZIONI_CHAMP` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `ID_SQUADRA` int NOT NULL DEFAULT '0',
  `ID_GIOCATORE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `MAGLIA` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_FORMAZIONI_NASCOSTE`
--

CREATE TABLE `NEW_FORMAZIONI_NASCOSTE` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `ID_SQUADRA` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_FORMAZIONI_CK`
--

CREATE TABLE `NEW_FORMAZIONI_CK` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `ID_SQUADRA` int NOT NULL DEFAULT '0',
  `CK_INSERITA` char(1) NOT NULL DEFAULT '',
  `TIME` text NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_FORTUNA_CACHE`
--
-- Cache dell'analisi per giornata di "Analizza fortuna/sfortuna" (Dashboard squadra).
-- Vedi Script DB/NEW_FORTUNA_CACHE.sql.
--

CREATE TABLE `NEW_FORTUNA_CACHE` (
  `stagione`     int         NOT NULL,
  `id_squadra`   int         NOT NULL,
  `giornata`     int         NOT NULL,
  `versione`     int         NOT NULL DEFAULT '1',
  `firma`        char(32)    NOT NULL,
  `payload`      mediumtext  NOT NULL,
  `calcolato_il` datetime    NOT NULL,
  PRIMARY KEY (`stagione`,`id_squadra`,`giornata`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_GENERALE`
--

CREATE TABLE `NEW_GENERALE` (
  `stagione` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `squadra` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT '',
  `punti` int NOT NULL DEFAULT '0',
  `partiteg` int NOT NULL DEFAULT '0',
  `vinte` int NOT NULL DEFAULT '0',
  `nulle` int NOT NULL DEFAULT '0',
  `perse` int NOT NULL DEFAULT '0',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `maxp` decimal(6,2) NOT NULL DEFAULT '0.00',
  `minp` decimal(6,2) NOT NULL DEFAULT '0.00',
  `media` decimal(6,2) NOT NULL DEFAULT '0.00',
  `media_a` decimal(6,2) NOT NULL DEFAULT '0.00',
  `segno` char(1) NOT NULL DEFAULT '',
  `media_mod_dif` decimal(3,2) DEFAULT '0.00',
  `media_mod_cc` decimal(3,2) DEFAULT '0.00',
  `media_mod_att` decimal(3,2) DEFAULT '0.00',
  `media_pura` decimal(6,2) NOT NULL DEFAULT '0.00',
  `media_a_pura` decimal(6,2) NOT NULL DEFAULT '0.00'
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_GENERALE_CHAMP`
--

CREATE TABLE `NEW_GENERALE_CHAMP` (
  `stagione` int NOT NULL DEFAULT '0',
  `squadra` int NOT NULL DEFAULT '0',
  `nome` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT '',
  `punti` int NOT NULL DEFAULT '0',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `girone` char(1) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_GIOCATORI`
--

CREATE TABLE `NEW_GIOCATORI` (
  `id` int NOT NULL DEFAULT '0',
  `stagione` int NOT NULL DEFAULT '0',
  `descrizione` varchar(50) NOT NULL DEFAULT '',
  `squadra` int NOT NULL DEFAULT '0',
  `flag` int NOT NULL DEFAULT '0',
  `ruolo` int NOT NULL DEFAULT '0',
  `nazione` varchar(50) NOT NULL DEFAULT '',
  `crediti` int NOT NULL DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_GIOCATORI_ANAGRAFICA`
--

CREATE TABLE `NEW_GIOCATORI_ANAGRAFICA` (
  `id_anagrafica` int NOT NULL AUTO_INCREMENT COMMENT 'Persona reale, stabile tra le stagioni',
  `nome` varchar(50) NOT NULL DEFAULT '' COMMENT 'Nome canonico',
  `creato_il` datetime NOT NULL,
  PRIMARY KEY (`id_anagrafica`),
  KEY `idx_nome` (`nome`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_GIOCATORI_BASE_ASTA`
--

CREATE TABLE `NEW_GIOCATORI_BASE_ASTA` (
  `id_giocatore` int NOT NULL,
  `stagione` int NOT NULL,
  `nome` varchar(50) NOT NULL DEFAULT '',
  `ruolo` int NOT NULL DEFAULT '0',
  `squadra_serie_a` varchar(50) NOT NULL DEFAULT '',
  `nazione` varchar(50) NOT NULL DEFAULT '',
  `id_squadra_lega` int DEFAULT NULL,
  `crediti` int NOT NULL DEFAULT '0',
  `in_lista` char(1) NOT NULL DEFAULT 'Y' COMMENT 'Y = nel listone; N = non piu'' in lista (giocatore ceduto)',
  KEY `idx_base_asta_stagione_id` (`stagione`,`id_giocatore`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_GIOCATORI_RACCORDO`
--

CREATE TABLE `NEW_GIOCATORI_RACCORDO` (
  `stagione` int NOT NULL,
  `id_giocatore` int NOT NULL COMMENT 'NEW_GIOCATORI.id (valido solo nella stagione)',
  `id_anagrafica` int NOT NULL COMMENT 'NEW_GIOCATORI_ANAGRAFICA.id_anagrafica',
  `metodo` varchar(10) NOT NULL DEFAULT 'AUTO' COMMENT 'AUTO | MANUALE',
  `da_verificare` char(1) NOT NULL DEFAULT 'N' COMMENT 'Y = collegamento incerto o omonimia',
  `nota` varchar(100) DEFAULT NULL,
  `aggiornato_il` datetime NOT NULL,
  PRIMARY KEY (`stagione`,`id_giocatore`),
  KEY `idx_anagrafica` (`id_anagrafica`,`stagione`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_GIOCATORI_SVINCOLATI`
--

CREATE TABLE `NEW_GIOCATORI_SVINCOLATI` (
  `id` int NOT NULL,
  `stagione` int NOT NULL,
  `descrizione` varchar(50) NOT NULL DEFAULT '',
  `ruolo` int NOT NULL DEFAULT '0',
  `nazione` varchar(50) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_IMMAGINI_GAZZETTA`
--

CREATE TABLE `NEW_IMMAGINI_GAZZETTA` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nome_file` varchar(200) NOT NULL DEFAULT '',
  `mime` varchar(30) NOT NULL DEFAULT 'image/jpeg',
  `larghezza` int NOT NULL DEFAULT '0',
  `altezza` int NOT NULL DEFAULT '0',
  `hash_file` char(40) NOT NULL DEFAULT '' COMMENT 'sha1 del file salvato: evita i doppioni',
  `dati` mediumblob NOT NULL,
  `miniatura` mediumblob,
  `descrizione` text,
  `tag` varchar(300) NOT NULL DEFAULT '',
  `tono` varchar(60) NOT NULL DEFAULT '',
  `utenze` varchar(500) NOT NULL DEFAULT '' COMMENT 'NEW_UTENZE.utenza di chi compare, separate da virgola',
  `origine_descrizione` varchar(10) NOT NULL DEFAULT 'manuale' COMMENT 'manuale | ai',
  `modello` varchar(60) NOT NULL DEFAULT '',
  `token_input` int DEFAULT NULL,
  `token_output` int DEFAULT NULL,
  `costo_usd` decimal(10,6) DEFAULT NULL,
  `data_descrizione` datetime DEFAULT NULL COMMENT 'ultima descrizione AI',
  `attivo` char(1) NOT NULL DEFAULT 'Y',
  `ultimo_utilizzo` datetime DEFAULT NULL,
  `caricata_da` varchar(50) NOT NULL DEFAULT '',
  `data_caricamento` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tipo` varchar(12) NOT NULL DEFAULT 'gazzetta' COMMENT 'gazzetta | giocatore',
  `id_giocatore` int DEFAULT NULL COMMENT 'NEW_GIOCATORI_BASE_ASTA.id_giocatore (solo tipo giocatore)',
  `stagione_giocatore` int DEFAULT NULL COMMENT 'NEW_GIOCATORI_BASE_ASTA.stagione (2026 = 2026/27)',
  `nome_giocatore` varchar(80) NOT NULL DEFAULT '' COMMENT 'nome letto dal nome file',
  `squadra_giocatore` varchar(60) NOT NULL DEFAULT '' COMMENT 'squadra di Serie A letta dal nome file',
  `stato_abbinamento` varchar(14) NOT NULL DEFAULT '' COMMENT 'abbinata | da_verificare | non_trovata',
  PRIMARY KEY (`id`),
  KEY `idx_hash` (`hash_file`),
  KEY `idx_attivo_utilizzo` (`attivo`,`ultimo_utilizzo`),
  KEY `idx_giocatore` (`stagione_giocatore`,`id_giocatore`),
  KEY `idx_tipo_stato` (`tipo`,`stato_abbinamento`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_KULOVIC`
--

CREATE TABLE `NEW_KULOVIC` (
  `STAGIONE` int NOT NULL,
  `ID_SQUADRA` int NOT NULL,
  `SQUADRA` varchar(50) NOT NULL,
  `LOGO` varchar(20) NOT NULL,
  `PRIMO_RANGE` int NOT NULL,
  `SECONDO_RANGE` int NOT NULL,
  `TERZO_RANGE` int NOT NULL,
  `QUARTO_RANGE` int NOT NULL,
  `QUINTO_RANGE` int NOT NULL,
  `PRIMO_RANGE_A` int NOT NULL,
  `SECONDO_RANGE_A` int NOT NULL,
  `TERZO_RANGE_A` int NOT NULL,
  `QUARTO_RANGE_A` int NOT NULL,
  `QUINTO_RANGE_A` int NOT NULL,
  `PIUTRE` int NOT NULL,
  `PIUDUECINQUE` int NOT NULL,
  `MENOTRE` int NOT NULL,
  `MENODUECINQUE` int NOT NULL,
  `CULO` int NOT NULL,
  `SFIGA` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_LOG_ERRORI`
--
-- Archivio degli errori di comunicazione per l'analisi (pagina admin
-- "Log errori"). Due origini:
--   CLIENT  rilevato dal browser (api/client.js): rete caduta ("Failed to
--           fetch"), timeout, risposta non valida, HTTP 5xx. Vale anche per
--           le richieste poi andate a buon fine con un nuovo tentativo
--           automatico (recuperato = 'Y'). Scritto da log_errori.php.
--   SERVER  rilevato da PHP (lib/LogErrori.php): fatal error e risposte 5xx.
-- Le date sono in UTC. Pulizia automatica dei record piu' vecchi di 60 giorni.
--

CREATE TABLE `NEW_LOG_ERRORI` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `data_ora` datetime NOT NULL COMMENT 'UTC',
  `origine` varchar(6) NOT NULL DEFAULT 'CLIENT' COMMENT 'CLIENT | SERVER',
  `stagione` int NOT NULL DEFAULT '0',
  `id_utente` int DEFAULT NULL COMMENT 'NEW_UTENZE.id se l utente era connesso',
  `pagina` varchar(120) NOT NULL DEFAULT '' COMMENT 'Pagina del sito in cui e avvenuto (solo client)',
  `metodo` varchar(6) NOT NULL DEFAULT '',
  `endpoint` varchar(100) NOT NULL DEFAULT '',
  `codice` varchar(30) NOT NULL DEFAULT '' COMMENT 'NETWORK_ERROR, OFFLINE, TIMEOUT, BAD_RESPONSE, SERVER_ERROR, PHP_FATAL, ...',
  `http` smallint NOT NULL DEFAULT '0' COMMENT '0 = nessuna risposta ricevuta',
  `messaggio` varchar(255) NOT NULL DEFAULT '' COMMENT 'Messaggio mostrato all utente / errore PHP',
  `tecnico` varchar(255) DEFAULT NULL COMMENT 'Messaggio grezzo del browser (es. Failed to fetch)',
  `durata_ms` int DEFAULT NULL COMMENT 'Durata della richiesta',
  `tentativi` tinyint NOT NULL DEFAULT '1',
  `recuperato` char(1) NOT NULL DEFAULT 'N' COMMENT 'Y = un nuovo tentativo automatico e riuscito',
  `online` char(1) DEFAULT NULL COMMENT 'navigator.onLine al momento dell errore',
  `connessione` varchar(12) DEFAULT NULL COMMENT 'Tipo di rete dichiarato dal browser (4g, 3g, ...)',
  `browser` varchar(150) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_data` (`data_ora`),
  KEY `idx_codice` (`codice`,`data_ora`),
  KEY `idx_endpoint` (`endpoint`,`data_ora`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_MERCATO_SESSIONI`
--

CREATE TABLE `NEW_MERCATO_SESSIONI` (
  `stagione`          int         NOT NULL,
  `finestra`          int         NOT NULL DEFAULT '1',
  `sessione`          int         NOT NULL,
  `giornata_apertura` int         NOT NULL COMMENT 'Giornata chiusa la quale la sessione si apre',
  `stato`             varchar(10) NOT NULL DEFAULT 'APERTA' COMMENT 'APERTA | CHIUSA',
  `aperta_il`         datetime    NOT NULL,
  `chiusa_il`         datetime    DEFAULT NULL,
  `riepilogo_inviato` tinyint     NOT NULL DEFAULT '0',
  PRIMARY KEY (`stagione`,`finestra`,`sessione`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_MERCATO_CLASSIFICA`
--

CREATE TABLE `NEW_MERCATO_CLASSIFICA` (
  `stagione`   int NOT NULL,
  `finestra`   int NOT NULL DEFAULT '1',
  `posizione`  int NOT NULL,
  `id_squadra` int NOT NULL,
  `punti`      int NOT NULL DEFAULT '0',
  `golf`       int NOT NULL DEFAULT '0',
  `gols`       int NOT NULL DEFAULT '0',
  PRIMARY KEY (`stagione`,`finestra`,`posizione`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_MERCATO_ORDINE`
--

CREATE TABLE `NEW_MERCATO_ORDINE` (
  `stagione`         int         NOT NULL,
  `finestra`         int         NOT NULL DEFAULT '1',
  `sessione`         int         NOT NULL,
  `posizione`        int         NOT NULL COMMENT 'Ordine di chiamata (1 = primo a muoversi)',
  `id_squadra`       int         NOT NULL,
  `stato`            varchar(10) NOT NULL DEFAULT 'ATTESA' COMMENT 'ATTESA | FATTO | PASSATO',
  `turno_inizio`     datetime    DEFAULT NULL,
  `solleciti`        int         NOT NULL DEFAULT '0',
  `ultimo_sollecito` datetime    DEFAULT NULL,
  PRIMARY KEY (`stagione`,`finestra`,`sessione`,`posizione`),
  KEY `idx_mercato_ordine_squadra` (`stagione`,`finestra`,`sessione`,`id_squadra`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_MERCATO_TRANSAZIONI`
--

CREATE TABLE `NEW_MERCATO_TRANSAZIONI` (
  `id`                    int         NOT NULL AUTO_INCREMENT,
  `stagione`              int         NOT NULL,
  `finestra`              int         NOT NULL DEFAULT '1',
  `sessione`              int         NOT NULL,
  `id_squadra`            int         NOT NULL,
  `tipo`                  varchar(10) NOT NULL DEFAULT 'SCAMBIO' COMMENT 'SCAMBIO | PASSO',
  `id_giocatore_acquistato` int       DEFAULT NULL,
  `giocatore_acquistato`  varchar(50) DEFAULT NULL,
  `ruolo`                 int         DEFAULT NULL,
  `crediti_acquisto`      int         NOT NULL DEFAULT '0',
  `id_giocatore_ceduto`   int         DEFAULT NULL,
  `giocatore_ceduto`      varchar(50) DEFAULT NULL,
  `crediti_recuperati`    int         NOT NULL DEFAULT '0',
  `creato_il`             datetime    NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mercato_trans_sessione` (`stagione`,`finestra`,`sessione`),
  KEY `idx_mercato_trans_ceduto` (`stagione`,`finestra`,`id_giocatore_ceduto`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_MERCATO2_FINESTRA`
--

CREATE TABLE `NEW_MERCATO2_FINESTRA` (
  `stagione`        int         NOT NULL,
  `stato`           varchar(10) NOT NULL DEFAULT 'ATTIVA' COMMENT 'ATTIVA | CHIUSA',
  `avviata_il`      datetime    NOT NULL,
  `avviata_da`      int         DEFAULT NULL COMMENT 'Id utente amministratore che ha avviato la finestra',
  `chiusa_il`       datetime    DEFAULT NULL,
  `turno_posizione` int         DEFAULT NULL COMMENT 'Posizione (NEW_MERCATO2_ORDINE) della squadra di turno',
  `giro`            int         NOT NULL DEFAULT '1',
  PRIMARY KEY (`stagione`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_MERCATO2_ORDINE`
--

CREATE TABLE `NEW_MERCATO2_ORDINE` (
  `stagione`        int         NOT NULL,
  `posizione`       int         NOT NULL COMMENT 'Ordine di chiamata (1 = primo a chiamare)',
  `id_squadra`      int         NOT NULL,
  `pos_classifica`  int         NOT NULL DEFAULT '0' COMMENT 'Posizione in classifica all''avvio',
  `punti`           int         NOT NULL DEFAULT '0',
  `stato`           varchar(10) NOT NULL DEFAULT 'ATTIVA' COMMENT 'ATTIVA | PASSATO',
  PRIMARY KEY (`stagione`,`posizione`),
  KEY `idx_mercato2_ordine_squadra` (`stagione`,`id_squadra`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_MERCATO2_TRANSAZIONI`
--

CREATE TABLE `NEW_MERCATO2_TRANSAZIONI` (
  `id`                      int         NOT NULL AUTO_INCREMENT,
  `stagione`                int         NOT NULL,
  `giro`                    int         NOT NULL DEFAULT '1',
  `posizione`               int         NOT NULL COMMENT 'Posizione in ordine della squadra che ha chiamato',
  `id_squadra_chiamante`    int         NOT NULL,
  `tipo`                    varchar(10) NOT NULL DEFAULT 'ASTA' COMMENT 'ASTA | PASSO',
  `id_squadra_aggiudicataria` int       DEFAULT NULL,
  `id_giocatore`            int         DEFAULT NULL,
  `giocatore`               varchar(50) DEFAULT NULL,
  `ruolo`                   int         DEFAULT NULL,
  `nazione`                 varchar(50) DEFAULT NULL,
  `crediti`                 int         NOT NULL DEFAULT '0',
  `creato_il`               datetime    NOT NULL,
  `creato_da`               int         DEFAULT NULL COMMENT 'Id utente che ha registrato l''operazione',
  PRIMARY KEY (`id`),
  KEY `idx_mercato2_trans_stagione` (`stagione`),
  KEY `idx_mercato2_trans_giocatore` (`stagione`,`id_giocatore`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_ROSA_STORICO`
--
-- Periodi in cui un giocatore e' nella rosa di una squadra (le rose cambiano
-- solo durante il mercato). Vedi Script DB/NEW_ROSA_STORICO.sql per il backfill.
--

CREATE TABLE `NEW_ROSA_STORICO` (
  `stagione`     int NOT NULL,
  `id_giocatore` int NOT NULL,
  `id_squadra`   int NOT NULL,
  `da_giornata`  int NOT NULL DEFAULT '1' COMMENT 'Prima giornata in cui il giocatore e'' in rosa',
  `a_giornata`   int DEFAULT NULL COMMENT 'Ultima giornata in rosa; NULL = ancora in rosa',
  PRIMARY KEY (`stagione`,`id_giocatore`,`id_squadra`,`da_giornata`),
  KEY `idx_rosa_storico_squadra` (`stagione`,`id_squadra`),
  KEY `idx_rosa_storico_giocatore` (`stagione`,`id_giocatore`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_NAZIONI`
--

CREATE TABLE `NEW_NAZIONI` (
  `nazione` varchar(50) NOT NULL DEFAULT '',
  `bandiera` varchar(50) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_NOTE_CHAMPIONS`
--

CREATE TABLE `NEW_NOTE_CHAMPIONS` (
  `STAGIONE` int NOT NULL,
  `LABEL` varchar(250) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_PARAMETRI_STAGIONE`
--

CREATE TABLE `NEW_PARAMETRI_STAGIONE` (
  `stagione` int NOT NULL,
  `codice` varchar(50) NOT NULL,
  `etichetta` varchar(150) NOT NULL,
  `valore` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_PROFILI_FANTALLENATORE`
--

CREATE TABLE `NEW_PROFILI_FANTALLENATORE` (
  `utenza` varchar(50) NOT NULL COMMENT 'NEW_UTENZE.utenza',
  `soprannome` varchar(100) NOT NULL DEFAULT '',
  `carattere` text COMMENT 'Carattere, manie, modo di giocare',
  `squadra_cuore` varchar(100) NOT NULL DEFAULT '',
  `tormentoni` text COMMENT 'Frasi o abitudini ricorrenti',
  `rivalita` text COMMENT 'Rivalità con altri fantallenatori',
  `note` text COMMENT 'Altre informazioni utili',
  `data_aggiornamento` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`utenza`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_REGOLE_ALGORITMI`
--

CREATE TABLE `NEW_REGOLE_ALGORITMI` (
  `stagione` int NOT NULL,
  `tipo` enum('DIFESA','CENTROCAMPO','ATTACCO','SUPPLEMENTARI') NOT NULL,
  `algoritmo` varchar(40) NOT NULL COMMENT 'Codice del modello di calcolo implementato in CalcolatoreVoti.php',
  `parametri` json NOT NULL COMMENT 'Variabili parametrizzabili del modello (fasce, aggiustamenti, ecc.)',
  `descrizione` varchar(150) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_REGOLE_BONUS`
--

CREATE TABLE `NEW_REGOLE_BONUS` (
  `stagione` int NOT NULL,
  `codice` varchar(30) NOT NULL COMMENT 'Identificativo stabile della voce, usato dal motore di calcolo',
  `etichetta` varchar(80) NOT NULL COMMENT 'Descrizione mostrata in "Gestisci regole di calcolo"',
  `valore` decimal(4,2) NOT NULL COMMENT 'Punti applicati per occorrenza (positivo = bonus, negativo = malus)',
  `ordine` int NOT NULL DEFAULT '0' COMMENT 'Ordine di visualizzazione nella pagina admin',
  `attivo` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'Se 0 la voce non viene applicata (ma resta a storico)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_RIGORISTI_CHAMP`
--

CREATE TABLE `NEW_RIGORISTI_CHAMP` (
  `STAGIONE` int NOT NULL DEFAULT '0',
  `GIORNATA` int NOT NULL DEFAULT '0',
  `ID_SQUADRA` int NOT NULL DEFAULT '0',
  `ID_GIOCATORE` int NOT NULL DEFAULT '0',
  `ORDINE` int NOT NULL DEFAULT '0' COMMENT 'Ordine di tiro: 1..11 titolari, poi i panchinari'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_RISULTATI`
--

CREATE TABLE `NEW_RISULTATI` (
  `giornata` int NOT NULL DEFAULT '0',
  `stagione` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `id_squadra_a` int NOT NULL DEFAULT '0',
  `ftotale` decimal(4,1) NOT NULL DEFAULT '0.0',
  `ftotale_a` decimal(4,1) NOT NULL DEFAULT '0.0',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `modificatore` int NOT NULL DEFAULT '0',
  `modificatore_a` int NOT NULL DEFAULT '0',
  `punti` int NOT NULL DEFAULT '0',
  `fattore_campo` int NOT NULL DEFAULT '0',
  `segno` char(1) NOT NULL DEFAULT '',
  `mod_att` decimal(2,1) NOT NULL DEFAULT '0.0',
  `num_cc` int NOT NULL DEFAULT '0',
  `tot_cc` decimal(3,1) NOT NULL DEFAULT '0.0',
  `mod_cc` decimal(3,1) NOT NULL DEFAULT '0.0',
  `ptotale` decimal(6,2) DEFAULT NULL,
  `ptotale_a` decimal(6,2) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_RISULTATI_CHAMP`
--

CREATE TABLE `NEW_RISULTATI_CHAMP` (
  `stagione` int NOT NULL DEFAULT '0',
  `giornata` int NOT NULL DEFAULT '0',
  `squadra` int NOT NULL DEFAULT '0',
  `ftotale` decimal(4,1) NOT NULL DEFAULT '0.0',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `punti` int NOT NULL DEFAULT '0',
  `segno` char(1) NOT NULL DEFAULT '',
  `girone` varchar(2) NOT NULL DEFAULT '',
  `id_squadra_a` int NOT NULL DEFAULT '0',
  `ftotale_a` decimal(6,2) NOT NULL DEFAULT '0.00',
  `modificatore` int NOT NULL DEFAULT '0',
  `modificatore_a` int NOT NULL DEFAULT '0',
  `fattore_campo` int NOT NULL DEFAULT '0',
  `mod_att` decimal(5,2) NOT NULL DEFAULT '0.00',
  `num_cc` int NOT NULL DEFAULT '0',
  `tot_cc` decimal(6,2) NOT NULL DEFAULT '0.00',
  `mod_cc` decimal(5,2) NOT NULL DEFAULT '0.00',
  `supp_giocati` tinyint NOT NULL DEFAULT '0' COMMENT '1 = la partita ha avuto i supplementari',
  `supp_ftotale` decimal(6,2) NOT NULL DEFAULT '0.00' COMMENT 'Punti dei 3 panchinari dei supplementari (squadra)',
  `supp_golf` int NOT NULL DEFAULT '0' COMMENT 'Gol segnati ai supplementari',
  `supp_gols` int NOT NULL DEFAULT '0' COMMENT 'Gol subiti ai supplementari',
  `rig_giocati` tinyint NOT NULL DEFAULT '0' COMMENT '1 = la partita e'' stata decisa ai calci di rigore',
  `rig_golf` int NOT NULL DEFAULT '0' COMMENT 'Rigori realizzati',
  `rig_gols` int NOT NULL DEFAULT '0' COMMENT 'Rigori realizzati dall''avversaria',
  `passa` tinyint NOT NULL DEFAULT '0' COMMENT '1 = la squadra vince la sfida (solo turni con supplementari/rigori)',
  `dett_extra` text COMMENT 'JSON con il dettaglio di supplementari e rigori',
  `ptotale` decimal(6,2) DEFAULT NULL,
  `ptotale_a` decimal(6,2) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_SIMULAZIONE_EDIT`
--

CREATE TABLE `NEW_SIMULAZIONE_EDIT` (
  `stagione` int NOT NULL,
  `giornata` int NOT NULL,
  `id_giocatore` int NOT NULL,
  `voto` decimal(3,1) NOT NULL,
  `gf` int NOT NULL DEFAULT '0',
  `gs` int NOT NULL DEFAULT '0',
  `rp` int NOT NULL DEFAULT '0',
  `rs` int NOT NULL DEFAULT '0',
  `rf` int NOT NULL DEFAULT '0',
  `au` int NOT NULL DEFAULT '0',
  `amm` int NOT NULL DEFAULT '0',
  `esp` int NOT NULL DEFAULT '0',
  `ass` int NOT NULL DEFAULT '0',
  `aggiornato_il` datetime(3) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_SIMULAZIONE_RISULTATI`
--

CREATE TABLE `NEW_SIMULAZIONE_RISULTATI` (
  `giornata` int NOT NULL,
  `stagione` int NOT NULL,
  `id_squadra` int NOT NULL,
  `id_squadra_a` int NOT NULL,
  `ftotale` decimal(6,2) NOT NULL DEFAULT '0.00',
  `ftotale_a` decimal(6,2) NOT NULL DEFAULT '0.00',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `modificatore` int NOT NULL DEFAULT '0',
  `modificatore_a` int NOT NULL DEFAULT '0',
  `punti` int NOT NULL DEFAULT '0',
  `fattore_campo` int NOT NULL DEFAULT '0',
  `segno` char(1) NOT NULL DEFAULT '',
  `mod_att` decimal(5,2) NOT NULL DEFAULT '0.00',
  `num_cc` int NOT NULL DEFAULT '0',
  `tot_cc` decimal(6,2) NOT NULL DEFAULT '0.00',
  `mod_cc` decimal(5,2) NOT NULL DEFAULT '0.00',
  `calcolato_il` datetime(3) NOT NULL,
  `simulato_da` varchar(50) DEFAULT NULL COMMENT 'Utente che ha eseguito la simulazione'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_SIMULAZIONE_RISULTATI_CHAMP`
--

CREATE TABLE `NEW_SIMULAZIONE_RISULTATI_CHAMP` (
  `giornata` int NOT NULL,
  `stagione` int NOT NULL,
  `id_squadra` int NOT NULL,
  `id_squadra_a` int NOT NULL,
  `ftotale` decimal(6,2) NOT NULL DEFAULT '0.00',
  `ftotale_a` decimal(6,2) NOT NULL DEFAULT '0.00',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `modificatore` int NOT NULL DEFAULT '0',
  `modificatore_a` int NOT NULL DEFAULT '0',
  `punti` int NOT NULL DEFAULT '0',
  `fattore_campo` int NOT NULL DEFAULT '0',
  `segno` char(1) NOT NULL DEFAULT '',
  `mod_att` decimal(5,2) NOT NULL DEFAULT '0.00',
  `num_cc` int NOT NULL DEFAULT '0',
  `tot_cc` decimal(6,2) NOT NULL DEFAULT '0.00',
  `mod_cc` decimal(5,2) NOT NULL DEFAULT '0.00',
  `calcolato_il` datetime(3) NOT NULL,
  `simulato_da` varchar(50) DEFAULT NULL COMMENT 'Utente che ha eseguito la simulazione',
  `supp_giocati` tinyint NOT NULL DEFAULT '0' COMMENT '1 = la partita ha avuto i supplementari',
  `supp_ftotale` decimal(6,2) NOT NULL DEFAULT '0.00' COMMENT 'Punti dei 3 panchinari dei supplementari (squadra)',
  `supp_golf` int NOT NULL DEFAULT '0' COMMENT 'Gol segnati ai supplementari',
  `supp_gols` int NOT NULL DEFAULT '0' COMMENT 'Gol subiti ai supplementari',
  `rig_giocati` tinyint NOT NULL DEFAULT '0' COMMENT '1 = la partita e'' stata decisa ai calci di rigore',
  `rig_golf` int NOT NULL DEFAULT '0' COMMENT 'Rigori realizzati',
  `rig_gols` int NOT NULL DEFAULT '0' COMMENT 'Rigori realizzati dall''avversaria',
  `passa` tinyint NOT NULL DEFAULT '0' COMMENT '1 = la squadra vince la sfida (solo turni con supplementari/rigori)',
  `dett_extra` text COMMENT 'JSON con il dettaglio di supplementari e rigori'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_SIMULAZIONE_VOTI`
--

CREATE TABLE `NEW_SIMULAZIONE_VOTI` (
  `stagione` int NOT NULL,
  `giornata` int NOT NULL,
  `id_squadra` int NOT NULL,
  `id_giocatore` int NOT NULL COMMENT 'Negativo = riserva d''ufficio fittizia (come NEW_VOTI)',
  `voto` decimal(3,1) NOT NULL DEFAULT '0.0',
  `reti` int NOT NULL DEFAULT '0',
  `ammonizioni` int NOT NULL DEFAULT '0',
  `espulsioni` int NOT NULL DEFAULT '0',
  `autogol` int NOT NULL DEFAULT '0',
  `retis` int NOT NULL DEFAULT '0',
  `rigores` int NOT NULL DEFAULT '0' COMMENT 'Rp + Rf (come NEW_VOTI)',
  `rigorep` int NOT NULL DEFAULT '0' COMMENT 'Rs (come NEW_VOTI)',
  `rufficio` int NOT NULL DEFAULT '0',
  `giocata` int NOT NULL DEFAULT '0',
  `totale` decimal(6,2) NOT NULL DEFAULT '0.00',
  `assist` int NOT NULL DEFAULT '0',
  `provvisorio` tinyint NOT NULL DEFAULT '0',
  `manuale` tinyint NOT NULL DEFAULT '0',
  `api` tinyint NOT NULL DEFAULT '0' COMMENT '1 = dato delle statistiche API',
  `parziale` tinyint NOT NULL DEFAULT '0' COMMENT '1 = partita di Serie A ancora in corso (dato parziale)',
  `fantacalcio` tinyint NOT NULL DEFAULT '0' COMMENT '1 = dato dei voti Fantacalcio (fonte parziale, sheet Fantacalcio)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_SIMULAZIONE_VOTI_CHAMP`
--

CREATE TABLE `NEW_SIMULAZIONE_VOTI_CHAMP` (
  `stagione` int NOT NULL,
  `giornata` int NOT NULL,
  `id_squadra` int NOT NULL,
  `id_giocatore` int NOT NULL COMMENT 'Negativo = riserva d''ufficio fittizia (come NEW_VOTI)',
  `voto` decimal(3,1) NOT NULL DEFAULT '0.0',
  `reti` int NOT NULL DEFAULT '0',
  `ammonizioni` int NOT NULL DEFAULT '0',
  `espulsioni` int NOT NULL DEFAULT '0',
  `autogol` int NOT NULL DEFAULT '0',
  `retis` int NOT NULL DEFAULT '0',
  `rigores` int NOT NULL DEFAULT '0' COMMENT 'Rp + Rf (come NEW_VOTI)',
  `rigorep` int NOT NULL DEFAULT '0' COMMENT 'Rs (come NEW_VOTI)',
  `rufficio` int NOT NULL DEFAULT '0',
  `giocata` int NOT NULL DEFAULT '0',
  `totale` decimal(6,2) NOT NULL DEFAULT '0.00',
  `assist` int NOT NULL DEFAULT '0',
  `provvisorio` tinyint NOT NULL DEFAULT '0',
  `manuale` tinyint NOT NULL DEFAULT '0',
  `api` tinyint NOT NULL DEFAULT '0' COMMENT '1 = dato delle statistiche API',
  `parziale` tinyint NOT NULL DEFAULT '0' COMMENT '1 = partita di Serie A ancora in corso (dato parziale)',
  `fantacalcio` tinyint NOT NULL DEFAULT '0' COMMENT '1 = dato dei voti Fantacalcio (fonte parziale, sheet Fantacalcio)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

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

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_SISTEMA`
--

CREATE TABLE `NEW_SISTEMA` (
  `stagione` int NOT NULL DEFAULT '0',
  `label` varchar(50) NOT NULL DEFAULT '',
  `valore` varchar(10) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_SQUADRE`
--

CREATE TABLE `NEW_SQUADRE` (
  `id` int NOT NULL DEFAULT '0',
  `nome` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT '',
  `stagione` int NOT NULL DEFAULT '0',
  `albo` char(2) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_STATISTICHE`
--

CREATE TABLE `NEW_STATISTICHE` (
  `stagione` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `squadra` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT '',
  `id_giocatore` int NOT NULL DEFAULT '0',
  `giocatore` varchar(50) NOT NULL DEFAULT '',
  `giocate` int NOT NULL DEFAULT '0',
  `media` decimal(6,2) NOT NULL DEFAULT '0.00',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `ammonizioni` int NOT NULL DEFAULT '0',
  `espulsioni` int NOT NULL DEFAULT '0',
  `rigores` int NOT NULL DEFAULT '0',
  `rigorep` int NOT NULL DEFAULT '0',
  `autogol` int NOT NULL DEFAULT '0',
  `ruolo` int NOT NULL DEFAULT '0',
  `assist` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------
--
-- Struttura della tabella `NEW_STATISTICHE_CHAMP`
--

CREATE TABLE `NEW_STATISTICHE_CHAMP` (
  `stagione` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `squadra` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT '',
  `id_giocatore` int NOT NULL DEFAULT '0',
  `giocatore` varchar(50) NOT NULL DEFAULT '',
  `giocate` int NOT NULL DEFAULT '0',
  `media` decimal(6,2) NOT NULL DEFAULT '0.00',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `ammonizioni` int NOT NULL DEFAULT '0',
  `espulsioni` int NOT NULL DEFAULT '0',
  `rigores` int NOT NULL DEFAULT '0',
  `rigorep` int NOT NULL DEFAULT '0',
  `autogol` int NOT NULL DEFAULT '0',
  `ruolo` int NOT NULL DEFAULT '0',
  `assist` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_STAT_RANGE`
--

CREATE TABLE `NEW_STAT_RANGE` (
  `STAGIONE` int NOT NULL,
  `GIORNATA` int NOT NULL,
  `ID_SQUADRA` int NOT NULL,
  `SQUADRA` varchar(50) NOT NULL,
  `LOGO` varchar(20) NOT NULL,
  `ID_SQUADRA_A` int NOT NULL,
  `PRIMO_RANGE` int NOT NULL,
  `SECONDO_RANGE` int NOT NULL,
  `TERZO_RANGE` int NOT NULL,
  `QUARTO_RANGE` int NOT NULL,
  `QUINTO_RANGE` int NOT NULL,
  `PRIMO_RANGE_A` int NOT NULL,
  `SECONDO_RANGE_A` int NOT NULL,
  `TERZO_RANGE_A` int NOT NULL,
  `QUARTO_RANGE_A` int NOT NULL,
  `QUINTO_RANGE_A` int NOT NULL,
  `PIUTRE` int NOT NULL,
  `PIUDUECINQUE` int NOT NULL,
  `MENOTRE` int NOT NULL,
  `MENODUECINQUE` int NOT NULL,
  `CULO` int NOT NULL,
  `SFIGA` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_TOP11`
--

CREATE TABLE `NEW_TOP11` (
  `stagione` int NOT NULL DEFAULT '0',
  `id_giocatore` int NOT NULL DEFAULT '0',
  `giocatore` varchar(50) NOT NULL DEFAULT '',
  `media` decimal(6,2) NOT NULL DEFAULT '0.00',
  `ruolo` int NOT NULL DEFAULT '0',
  `giocate` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `squadra` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------
--
-- Struttura della tabella `NEW_TOP11_CHAMP`
--

CREATE TABLE `NEW_TOP11_CHAMP` (
  `stagione` int NOT NULL DEFAULT '0',
  `id_giocatore` int NOT NULL DEFAULT '0',
  `giocatore` varchar(50) NOT NULL DEFAULT '',
  `media` decimal(6,2) NOT NULL DEFAULT '0.00',
  `ruolo` int NOT NULL DEFAULT '0',
  `giocate` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `squadra` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_UTENZE`
--

CREATE TABLE `NEW_UTENZE` (
  `id` int NOT NULL DEFAULT '0',
  `utenza` varchar(50) NOT NULL DEFAULT '',
  `PASSWORD` varchar(8) NOT NULL DEFAULT '',
  `descrizione` varchar(50) NOT NULL DEFAULT '',
  `stagione` int NOT NULL DEFAULT '0',
  `abilitazione` char(1) NOT NULL DEFAULT '',
  `amministratore` char(1) NOT NULL DEFAULT 'N',
  `abilita_ai` char(1) NOT NULL DEFAULT 'N'
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_VOTI`
--

CREATE TABLE `NEW_VOTI` (
  `id_squadra` int NOT NULL DEFAULT '0',
  `id_giocatore` int NOT NULL DEFAULT '0',
  `stagione` int NOT NULL DEFAULT '0',
  `voto` decimal(3,1) NOT NULL DEFAULT '0.0',
  `giornata` int NOT NULL DEFAULT '0',
  `reti` int DEFAULT '0',
  `ammonizioni` int DEFAULT '0',
  `espulsioni` int DEFAULT '0',
  `autogol` int DEFAULT '0',
  `retis` int DEFAULT '0',
  `rigores` int DEFAULT '0',
  `rigorep` int DEFAULT '0',
  `rufficio` int DEFAULT '0',
  `giocata` int NOT NULL DEFAULT '0',
  `totale` decimal(6,2) NOT NULL DEFAULT '0.00',
  `assist` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_VOTI_CHAMP`
--

CREATE TABLE `NEW_VOTI_CHAMP` (
  `id_squadra` int NOT NULL DEFAULT '0',
  `id_giocatore` int NOT NULL DEFAULT '0' COMMENT 'Negativo = riserva d''ufficio fittizia (come NEW_VOTI)',
  `stagione` int NOT NULL DEFAULT '0',
  `voto` decimal(3,1) NOT NULL DEFAULT '0.0',
  `giornata` int NOT NULL DEFAULT '0',
  `reti` int DEFAULT '0',
  `ammonizioni` int DEFAULT '0',
  `espulsioni` int DEFAULT '0',
  `autogol` int DEFAULT '0',
  `retis` int DEFAULT '0',
  `rigores` int DEFAULT '0',
  `rigorep` int DEFAULT '0',
  `rufficio` int DEFAULT '0',
  `giocata` int NOT NULL DEFAULT '0',
  `totale` decimal(6,2) NOT NULL DEFAULT '0.00',
  `assist` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_VOTI_SERIE_A`
--

CREATE TABLE `NEW_VOTI_SERIE_A` (
  `stagione` int NOT NULL,
  `giornata` int NOT NULL,
  `id_giocatore` int NOT NULL COMMENT 'Colonna "Cod." del file',
  `squadra` varchar(50) NOT NULL COMMENT 'Squadra di Serie A (intestazione del blocco)',
  `ruolo` varchar(3) NOT NULL COMMENT 'P, D, C, A oppure ALL (allenatore)',
  `nome` varchar(60) NOT NULL,
  `voto` decimal(3,1) DEFAULT NULL COMMENT 'NULL se il giocatore è entrato ma senza voto (SV = Y)',
  `sv` char(1) NOT NULL DEFAULT 'N' COMMENT 'Y = entrato ma senza voto (nel file voto con asterisco, es. 6*), N altrimenti',
  `gf` int NOT NULL DEFAULT '0',
  `gs` int NOT NULL DEFAULT '0',
  `rp` int NOT NULL DEFAULT '0',
  `rs` int NOT NULL DEFAULT '0',
  `rf` int NOT NULL DEFAULT '0',
  `au` int NOT NULL DEFAULT '0',
  `amm` int NOT NULL DEFAULT '0',
  `esp` int NOT NULL DEFAULT '0',
  `ass` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Struttura della tabella `NEW_VOTI_FANTACALCIO`
--

CREATE TABLE `NEW_VOTI_FANTACALCIO` (
  `stagione` int NOT NULL,
  `giornata` int NOT NULL,
  `id_giocatore` int NOT NULL COMMENT 'Colonna "Cod." del file',
  `squadra` varchar(50) NOT NULL COMMENT 'Squadra di Serie A (intestazione del blocco)',
  `ruolo` varchar(3) NOT NULL COMMENT 'P, D, C, A oppure ALL (allenatore)',
  `nome` varchar(60) NOT NULL,
  `voto` decimal(3,1) DEFAULT NULL COMMENT 'NULL se il giocatore è entrato ma senza voto (SV = Y)',
  `sv` char(1) NOT NULL DEFAULT 'N' COMMENT 'Y = entrato ma senza voto (nel file voto con asterisco, es. 6*), N altrimenti',
  `gf` int NOT NULL DEFAULT '0',
  `gs` int NOT NULL DEFAULT '0',
  `rp` int NOT NULL DEFAULT '0',
  `rs` int NOT NULL DEFAULT '0',
  `rf` int NOT NULL DEFAULT '0',
  `au` int NOT NULL DEFAULT '0',
  `amm` int NOT NULL DEFAULT '0',
  `esp` int NOT NULL DEFAULT '0',
  `ass` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='Voti parziali dello sheet Fantacalcio (disponibili a fine partita, prima dei voti Italia)';

-- --------------------------------------------------------

--
-- Struttura della tabella `NOTE_CHAMPIONS`
--

CREATE TABLE `NOTE_CHAMPIONS` (
  `STAGIONE` int NOT NULL,
  `LABEL` varchar(250) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `PERMUTAZIONI`
--

CREATE TABLE `PERMUTAZIONI` (
  `GIORNATA` int NOT NULL,
  `STAGIONE` varchar(4) NOT NULL,
  `ID_SQUADRA` int NOT NULL,
  `TOT_PUNTI` decimal(6,2) NOT NULL,
  `TOT_GOLF` int NOT NULL,
  `TOT_GOLS` int NOT NULL,
  `TOT_V` int NOT NULL,
  `TOT_N` int NOT NULL,
  `TOT_P` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `RISULTATI`
--

CREATE TABLE `RISULTATI` (
  `giornata` int NOT NULL DEFAULT '0',
  `stagione` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `id_squadra_a` int NOT NULL DEFAULT '0',
  `ftotale` decimal(4,1) NOT NULL DEFAULT '0.0',
  `ftotale_a` decimal(4,1) NOT NULL DEFAULT '0.0',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `modificatore` int NOT NULL DEFAULT '0',
  `modificatore_a` int NOT NULL DEFAULT '0',
  `punti` int NOT NULL DEFAULT '0',
  `fattore_campo` int NOT NULL DEFAULT '0',
  `segno` char(1) NOT NULL DEFAULT '',
  `mod_att` decimal(2,1) NOT NULL DEFAULT '0.0',
  `num_cc` int NOT NULL DEFAULT '0',
  `tot_cc` decimal(3,1) NOT NULL DEFAULT '0.0',
  `mod_cc` decimal(3,1) NOT NULL DEFAULT '0.0'
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `RISULTATI_CHAMP`
--

CREATE TABLE `RISULTATI_CHAMP` (
  `stagione` int NOT NULL DEFAULT '0',
  `giornata` int NOT NULL DEFAULT '0',
  `squadra` int NOT NULL DEFAULT '0',
  `ftotale` decimal(4,1) NOT NULL DEFAULT '0.0',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `punti` int NOT NULL DEFAULT '0',
  `segno` char(1) NOT NULL DEFAULT '',
  `girone` varchar(2) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `risultati_old`
--

CREATE TABLE `risultati_old` (
  `giornata` int NOT NULL DEFAULT '0',
  `stagione` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `id_squadra_a` int NOT NULL DEFAULT '0',
  `ftotale` decimal(4,1) NOT NULL DEFAULT '0.0',
  `ftotale_a` decimal(4,1) NOT NULL DEFAULT '0.0',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `modificatore` int NOT NULL DEFAULT '0',
  `modificatore_a` int NOT NULL DEFAULT '0',
  `punti` int NOT NULL DEFAULT '0',
  `fattore_campo` int NOT NULL DEFAULT '0',
  `segno` char(1) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `SCHEDINA`
--

CREATE TABLE `SCHEDINA` (
  `STAGIONE` int NOT NULL,
  `GIORNATA` int NOT NULL,
  `ID` int NOT NULL,
  `SQUADRA_1` int NOT NULL,
  `SQUADRA_2` int NOT NULL,
  `PRONOSTICO` char(1) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `SCHEDINA_CK`
--

CREATE TABLE `SCHEDINA_CK` (
  `STAGIONE` int NOT NULL,
  `GIORNATA` int NOT NULL,
  `ID_SQUADRA` int NOT NULL,
  `CK_INSERITA` char(1) NOT NULL,
  `TIME` text NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `SCHEDINA_CLASSIFICA`
--

CREATE TABLE `SCHEDINA_CLASSIFICA` (
  `STAGIONE` int NOT NULL,
  `ID` int NOT NULL,
  `PUNTI` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `SCHEDINA_RISULTATI`
--

CREATE TABLE `SCHEDINA_RISULTATI` (
  `STAGIONE` int NOT NULL,
  `GIORNATA` int NOT NULL,
  `ID` int NOT NULL,
  `PUNTI` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `SISTEMA`
--

CREATE TABLE `SISTEMA` (
  `stagione` int NOT NULL DEFAULT '0',
  `label` varchar(50) NOT NULL DEFAULT '',
  `valore` varchar(10) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `SQUADRE`
--

CREATE TABLE `SQUADRE` (
  `id` int NOT NULL DEFAULT '0',
  `nome` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT '',
  `stagione` int NOT NULL DEFAULT '0',
  `albo` char(2) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `STATISTICHE`
--

CREATE TABLE `STATISTICHE` (
  `stagione` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `squadra` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT '',
  `id_giocatore` int NOT NULL DEFAULT '0',
  `giocatore` varchar(50) NOT NULL DEFAULT '',
  `giocate` int NOT NULL DEFAULT '0',
  `media` decimal(6,2) NOT NULL DEFAULT '0.00',
  `golf` int NOT NULL DEFAULT '0',
  `gols` int NOT NULL DEFAULT '0',
  `ammonizioni` int NOT NULL DEFAULT '0',
  `espulsioni` int NOT NULL DEFAULT '0',
  `rigores` int NOT NULL DEFAULT '0',
  `rigorep` int NOT NULL DEFAULT '0',
  `autogol` int NOT NULL DEFAULT '0',
  `ruolo` int NOT NULL DEFAULT '0',
  `assist` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `STAT_RANGE`
--

CREATE TABLE `STAT_RANGE` (
  `STAGIONE` int NOT NULL,
  `GIORNATA` int NOT NULL,
  `ID_SQUADRA` int NOT NULL,
  `SQUADRA` varchar(50) NOT NULL,
  `LOGO` varchar(20) NOT NULL,
  `ID_SQUADRA_A` int NOT NULL,
  `PRIMO_RANGE` int NOT NULL,
  `SECONDO_RANGE` int NOT NULL,
  `TERZO_RANGE` int NOT NULL,
  `QUARTO_RANGE` int NOT NULL,
  `QUINTO_RANGE` int NOT NULL,
  `PRIMO_RANGE_A` int NOT NULL,
  `SECONDO_RANGE_A` int NOT NULL,
  `TERZO_RANGE_A` int NOT NULL,
  `QUARTO_RANGE_A` int NOT NULL,
  `QUINTO_RANGE_A` int NOT NULL,
  `PIUTRE` int NOT NULL,
  `PIUDUECINQUE` int NOT NULL,
  `MENOTRE` int NOT NULL,
  `MENODUECINQUE` int NOT NULL,
  `CULO` int NOT NULL,
  `SFIGA` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `TOP11`
--

CREATE TABLE `TOP11` (
  `stagione` int NOT NULL DEFAULT '0',
  `id_giocatore` int NOT NULL DEFAULT '0',
  `giocatore` varchar(50) NOT NULL DEFAULT '',
  `media` decimal(6,2) NOT NULL DEFAULT '0.00',
  `ruolo` int NOT NULL DEFAULT '0',
  `giocate` int NOT NULL DEFAULT '0',
  `id_squadra` int NOT NULL DEFAULT '0',
  `squadra` varchar(50) NOT NULL DEFAULT '',
  `logo` varchar(20) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `UTENZE`
--

CREATE TABLE `UTENZE` (
  `id` int NOT NULL DEFAULT '0',
  `utenza` varchar(50) NOT NULL DEFAULT '',
  `PASSWORD` varchar(8) NOT NULL DEFAULT '',
  `descrizione` varchar(50) NOT NULL DEFAULT '',
  `stagione` int NOT NULL DEFAULT '0',
  `abilitazione` char(1) NOT NULL DEFAULT ''
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
-- Struttura della tabella `VOTI`
--

CREATE TABLE `VOTI` (
  `id_squadra` int NOT NULL DEFAULT '0',
  `id_giocatore` int NOT NULL DEFAULT '0',
  `stagione` int NOT NULL DEFAULT '0',
  `voto` decimal(3,1) NOT NULL DEFAULT '0.0',
  `giornata` int NOT NULL DEFAULT '0',
  `reti` int DEFAULT '0',
  `ammonizioni` int DEFAULT '0',
  `espulsioni` int DEFAULT '0',
  `autogol` int DEFAULT '0',
  `retis` int DEFAULT '0',
  `rigores` int DEFAULT '0',
  `rigorep` int DEFAULT '0',
  `rufficio` int DEFAULT '0',
  `giocata` int NOT NULL DEFAULT '0',
  `totale` decimal(6,2) NOT NULL DEFAULT '0.00',
  `assist` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

--
-- Indici per le tabelle scaricate
--

--
-- Indici per le tabelle `ALLENATORI`
--
ALTER TABLE `ALLENATORI`
  ADD PRIMARY KEY (`id`,`stagione`);

--
-- Indici per le tabelle `CALENDARIO_CHAMP`
--
ALTER TABLE `CALENDARIO_CHAMP`
  ADD PRIMARY KEY (`stagione`,`giornata`,`giornata_camp`,`posizione`,`girone`);

--
-- Indici per le tabelle `CALENDARIO_CK`
--
ALTER TABLE `CALENDARIO_CK`
  ADD PRIMARY KEY (`STAGIONE`,`GIORNATA`);

--
-- Indici per le tabelle `FLOP11`
--
ALTER TABLE `FLOP11`
  ADD KEY `stagione` (`stagione`),
  ADD KEY `id_squadra` (`id_squadra`),
  ADD KEY `id_giocatore` (`id_giocatore`),
  ADD KEY `id_giocatore_2` (`id_giocatore`);

--
-- Indici per le tabelle `FORMAZIONI`
--
ALTER TABLE `FORMAZIONI`
  ADD PRIMARY KEY (`STAGIONE`,`ID_SQUADRA`,`ID_GIOCATORE`,`GIORNATA`);

--
-- Indici per le tabelle `GENERALE`
--
ALTER TABLE `GENERALE`
  ADD PRIMARY KEY (`id_squadra`,`stagione`);

--
-- Indici per le tabelle `GENERALE_CHAMP`
--
ALTER TABLE `GENERALE_CHAMP`
  ADD PRIMARY KEY (`stagione`,`squadra`,`girone`);

--
-- Indici per le tabelle `GIOCATORI`
--
ALTER TABLE `GIOCATORI`
  ADD PRIMARY KEY (`id`,`stagione`);

--
-- Indici per le tabelle `KULOVIC`
--
ALTER TABLE `KULOVIC`
  ADD PRIMARY KEY (`STAGIONE`,`ID_SQUADRA`);

--
-- Indici per le tabelle `NAZIONI`
--
ALTER TABLE `NAZIONI`
  ADD PRIMARY KEY (`nazione`);

--
-- Indici per le tabelle `NEW_ALLENATORI`
--
ALTER TABLE `NEW_ALLENATORI`
  ADD PRIMARY KEY (`id`,`stagione`);

--
-- Indici per le tabelle `NEW_CALENDARIO_CHAMP`
--
ALTER TABLE `NEW_CALENDARIO_CHAMP`
  ADD PRIMARY KEY (`stagione`,`giornata`,`giornata_camp`,`posizione`,`girone`);

--
-- Indici per le tabelle `NEW_CALENDARIO_CK`
--
ALTER TABLE `NEW_CALENDARIO_CK`
  ADD PRIMARY KEY (`STAGIONE`,`GIORNATA`);

--
-- Indici per le tabelle `NEW_CALENDARIO_SERIE_A`
--
ALTER TABLE `NEW_CALENDARIO_SERIE_A`
  ADD PRIMARY KEY (`stagione`,`giornata`,`n_partita`),
  ADD KEY `idx_data` (`stagione`,`data_partita`);

--
-- Indici per le tabelle `NEW_FLOP11`
--
ALTER TABLE `NEW_FLOP11`
  ADD KEY `stagione` (`stagione`),
  ADD KEY `id_squadra` (`id_squadra`),
  ADD KEY `id_giocatore` (`id_giocatore`),
  ADD KEY `id_giocatore_2` (`id_giocatore`);

--
-- Indici per le tabelle `NEW_FLOP11_CHAMP`
--
ALTER TABLE `NEW_FLOP11_CHAMP`
  ADD KEY `stagione` (`stagione`),
  ADD KEY `id_squadra` (`id_squadra`),
  ADD KEY `id_giocatore` (`id_giocatore`);

--
-- Indici per le tabelle `NEW_TOP11_CHAMP`
--
ALTER TABLE `NEW_TOP11_CHAMP`
  ADD KEY `stagione` (`stagione`),
  ADD KEY `id_squadra` (`id_squadra`),
  ADD KEY `id_giocatore` (`id_giocatore`);

--
-- Indici per le tabelle `NEW_STATISTICHE_CHAMP`
--
ALTER TABLE `NEW_STATISTICHE_CHAMP`
  ADD KEY `stagione` (`stagione`),
  ADD KEY `id_giocatore` (`id_giocatore`);

--
-- Indici per le tabelle `NEW_FORMAZIONI`
--
ALTER TABLE `NEW_FORMAZIONI`
  ADD PRIMARY KEY (`STAGIONE`,`ID_SQUADRA`,`ID_GIOCATORE`,`GIORNATA`);

--
-- Indici per le tabelle `NEW_FORMAZIONI_CHAMP`
--
ALTER TABLE `NEW_FORMAZIONI_CHAMP`
  ADD PRIMARY KEY (`STAGIONE`,`ID_SQUADRA`,`GIORNATA`,`ID_GIOCATORE`);

--
-- Indici per le tabelle `NEW_GENERALE`
--
ALTER TABLE `NEW_GENERALE`
  ADD PRIMARY KEY (`id_squadra`,`stagione`);

--
-- Indici per le tabelle `NEW_GENERALE_CHAMP`
--
ALTER TABLE `NEW_GENERALE_CHAMP`
  ADD PRIMARY KEY (`stagione`,`squadra`,`girone`);

--
-- Indici per le tabelle `NEW_GIOCATORI`
--
ALTER TABLE `NEW_GIOCATORI`
  ADD PRIMARY KEY (`id`,`stagione`,`squadra`) USING BTREE;

--
-- Indici per le tabelle `NEW_GIOCATORI_BASE_ASTA`
--
ALTER TABLE `NEW_GIOCATORI_BASE_ASTA`
  ADD PRIMARY KEY (`id_giocatore`,`stagione`);

--
-- Indici per le tabelle `NEW_GIOCATORI_SVINCOLATI`
--
ALTER TABLE `NEW_GIOCATORI_SVINCOLATI`
  ADD PRIMARY KEY (`id`,`stagione`);

--
-- Indici per le tabelle `NEW_KULOVIC`
--
ALTER TABLE `NEW_KULOVIC`
  ADD PRIMARY KEY (`STAGIONE`,`ID_SQUADRA`);

--
-- Indici per le tabelle `NEW_NAZIONI`
--
ALTER TABLE `NEW_NAZIONI`
  ADD PRIMARY KEY (`nazione`);

--
-- Indici per le tabelle `NEW_FORMAZIONI_NASCOSTE`
--
ALTER TABLE `NEW_FORMAZIONI_NASCOSTE`
  ADD PRIMARY KEY (`STAGIONE`,`GIORNATA`,`ID_SQUADRA`);

--
-- Indici per le tabelle `NEW_PARAMETRI_STAGIONE`
--
ALTER TABLE `NEW_PARAMETRI_STAGIONE`
  ADD PRIMARY KEY (`stagione`,`codice`);

--
-- Indici per le tabelle `NEW_REGOLE_ALGORITMI`
--
ALTER TABLE `NEW_REGOLE_ALGORITMI`
  ADD PRIMARY KEY (`stagione`,`tipo`);

--
-- Indici per le tabelle `NEW_REGOLE_BONUS`
--
ALTER TABLE `NEW_REGOLE_BONUS`
  ADD PRIMARY KEY (`stagione`,`codice`);

--
-- Indici per le tabelle `NEW_RIGORISTI_CHAMP`
--
ALTER TABLE `NEW_RIGORISTI_CHAMP`
  ADD PRIMARY KEY (`STAGIONE`,`GIORNATA`,`ID_SQUADRA`,`ID_GIOCATORE`);

--
-- Indici per le tabelle `NEW_RISULTATI`
--
ALTER TABLE `NEW_RISULTATI`
  ADD PRIMARY KEY (`giornata`,`stagione`,`id_squadra`,`id_squadra_a`),
  ADD KEY `gior_stag_id` (`giornata`,`stagione`,`id_squadra`);

--
-- Indici per le tabelle `NEW_RISULTATI_CHAMP`
--
ALTER TABLE `NEW_RISULTATI_CHAMP`
  ADD PRIMARY KEY (`stagione`,`giornata`,`squadra`);

--
-- Indici per le tabelle `NEW_SIMULAZIONE_EDIT`
--
ALTER TABLE `NEW_SIMULAZIONE_EDIT`
  ADD PRIMARY KEY (`stagione`,`giornata`,`id_giocatore`);

--
-- Indici per le tabelle `NEW_SIMULAZIONE_RISULTATI`
--
ALTER TABLE `NEW_SIMULAZIONE_RISULTATI`
  ADD PRIMARY KEY (`stagione`,`giornata`,`id_squadra`,`id_squadra_a`);

--
-- Indici per le tabelle `NEW_SIMULAZIONE_RISULTATI_CHAMP`
--
ALTER TABLE `NEW_SIMULAZIONE_RISULTATI_CHAMP`
  ADD PRIMARY KEY (`stagione`,`giornata`,`id_squadra`,`id_squadra_a`);

--
-- Indici per le tabelle `NEW_SIMULAZIONE_VOTI`
--
ALTER TABLE `NEW_SIMULAZIONE_VOTI`
  ADD PRIMARY KEY (`stagione`,`giornata`,`id_squadra`,`id_giocatore`);

--
-- Indici per le tabelle `NEW_SIMULAZIONE_VOTI_CHAMP`
--
ALTER TABLE `NEW_SIMULAZIONE_VOTI_CHAMP`
  ADD PRIMARY KEY (`stagione`,`giornata`,`id_squadra`,`id_giocatore`);

--
-- Indici per le tabelle `NEW_SQUADRE`
--
ALTER TABLE `NEW_SQUADRE`
  ADD PRIMARY KEY (`id`,`stagione`);

--
-- Indici per le tabelle `NEW_STAT_RANGE`
--
ALTER TABLE `NEW_STAT_RANGE`
  ADD PRIMARY KEY (`STAGIONE`,`GIORNATA`,`ID_SQUADRA`);

--
-- Indici per le tabelle `NEW_UTENZE`
--
ALTER TABLE `NEW_UTENZE`
  ADD PRIMARY KEY (`utenza`,`PASSWORD`,`stagione`);

--
-- Indici per le tabelle `NEW_VOTI`
--
ALTER TABLE `NEW_VOTI`
  ADD PRIMARY KEY (`id_giocatore`,`stagione`,`giornata`,`id_squadra`) USING BTREE;

--
-- Indici per le tabelle `NEW_VOTI_CHAMP`
--
ALTER TABLE `NEW_VOTI_CHAMP`
  ADD PRIMARY KEY (`stagione`,`giornata`,`id_squadra`,`id_giocatore`);

--
-- Indici per le tabelle `NEW_VOTI_SERIE_A`
--
ALTER TABLE `NEW_VOTI_SERIE_A`
  ADD PRIMARY KEY (`stagione`,`giornata`,`id_giocatore`);

--
-- Indici per le tabelle `NEW_VOTI_FANTACALCIO`
--
ALTER TABLE `NEW_VOTI_FANTACALCIO`
  ADD PRIMARY KEY (`stagione`,`giornata`,`id_giocatore`);

--
-- Indici per le tabelle `RISULTATI`
--
ALTER TABLE `RISULTATI`
  ADD PRIMARY KEY (`giornata`,`stagione`,`id_squadra`,`id_squadra_a`),
  ADD KEY `gior_stag_id` (`giornata`,`stagione`,`id_squadra`);

--
-- Indici per le tabelle `RISULTATI_CHAMP`
--
ALTER TABLE `RISULTATI_CHAMP`
  ADD PRIMARY KEY (`stagione`,`giornata`,`squadra`);

--
-- Indici per le tabelle `risultati_old`
--
ALTER TABLE `risultati_old`
  ADD PRIMARY KEY (`giornata`,`stagione`,`id_squadra`,`id_squadra_a`);

--
-- Indici per le tabelle `SQUADRE`
--
ALTER TABLE `SQUADRE`
  ADD PRIMARY KEY (`id`,`stagione`);

--
-- Indici per le tabelle `STAT_RANGE`
--
ALTER TABLE `STAT_RANGE`
  ADD PRIMARY KEY (`STAGIONE`,`GIORNATA`,`ID_SQUADRA`);

--
-- Indici per le tabelle `UTENZE`
--
ALTER TABLE `UTENZE`
  ADD PRIMARY KEY (`utenza`,`PASSWORD`,`stagione`);

--
-- Indici per le tabelle `VOTI`
--
ALTER TABLE `VOTI`
  ADD PRIMARY KEY (`id_giocatore`,`stagione`,`giornata`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
