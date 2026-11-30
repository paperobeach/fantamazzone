-- ============================================================
-- Migrazione: media "pura" in classifica (senza modificatori)
--
-- Aggiunge:
--   NEW_RISULTATI.ptotale / ptotale_a
--       punteggio "puro" della squadra / dell'avversaria in una partita
--       = somma dei punti dei soli giocatori, SENZA modificatori di
--       difesa, centrocampo, attacco e SENZA fattore casa.
--       NULL = dato non disponibile (giornata calcolata prima di questa
--       migrazione o risultato inserito a mano).
--   NEW_RISULTATI_CHAMP.ptotale / ptotale_a
--       idem per le partite di Champions (la classifica dei gironi e'
--       calcolata al volo da NEW_RISULTATI_CHAMP: nessuna tabella
--       riepilogativa da aggiungere).
--   NEW_GENERALE.media_pura / media_a_pura
--       media stagionale dei due valori precedenti, mostrata nelle
--       colonne "Media pura" e "Media A pura" della Classifica generale.
--
-- Da eseguire UNA VOLTA sul database esistente (es. da phpMyAdmin)
-- PRIMA di pubblicare il nuovo codice.
-- ============================================================

ALTER TABLE `NEW_RISULTATI`
  ADD COLUMN `ptotale`   decimal(6,2) DEFAULT NULL AFTER `mod_cc`,
  ADD COLUMN `ptotale_a` decimal(6,2) DEFAULT NULL AFTER `ptotale`;

ALTER TABLE `NEW_RISULTATI_CHAMP`
  ADD COLUMN `ptotale`   decimal(6,2) DEFAULT NULL AFTER `dett_extra`,
  ADD COLUMN `ptotale_a` decimal(6,2) DEFAULT NULL AFTER `ptotale`;

ALTER TABLE `NEW_GENERALE`
  ADD COLUMN `media_pura`   decimal(6,2) NOT NULL DEFAULT '0.00' AFTER `media_mod_att`,
  ADD COLUMN `media_a_pura` decimal(6,2) NOT NULL DEFAULT '0.00' AFTER `media_pura`;

-- ------------------------------------------------------------
-- OPZIONALE: valorizza subito media_pura / media_a_pura per le giornate
-- gia' presenti, ricavandole da ftotale meno i modificatori salvati
-- (stessa formula di ripiego usata da agg_generale()). Il modificatore
-- difesa e' salvato come intero in NEW_RISULTATI, quindi il valore puo'
-- essere approssimato finche' le giornate non vengono ricalcolate.
-- Eseguire solo se tutte le giornate calcolate sono anche chiuse;
-- in alternativa basta rilanciare la "Chiusura giornata" (idempotente).
-- ------------------------------------------------------------
UPDATE `NEW_GENERALE` g
JOIN (
  SELECT r.stagione, r.id_squadra,
         ROUND(AVG(COALESCE(r.ptotale,
               r.ftotale - r.fattore_campo - r.mod_att - r.mod_cc + r.modificatore_a)), 2) AS mp,
         ROUND(AVG(COALESCE(r.ptotale_a,
               r.ftotale_a - COALESCE(o.fattore_campo, 0) - COALESCE(o.mod_att, 0)
                           - COALESCE(o.mod_cc, 0) + r.modificatore)), 2) AS mpa
  FROM `NEW_RISULTATI` r
  LEFT JOIN `NEW_RISULTATI` o ON o.stagione = r.stagione AND o.giornata = r.giornata
                              AND o.id_squadra = r.id_squadra_a
  GROUP BY r.stagione, r.id_squadra
) x ON x.stagione = g.stagione AND x.id_squadra = g.id_squadra
SET g.media_pura = x.mp, g.media_a_pura = x.mpa;
