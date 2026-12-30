<?php
// ============================================================
// backend/config_ai.example.php
//
// MODELLO di configurazione per l'integrazione con le API Anthropic.
//
// ISTRUZIONI:
//   1. copiare questo file in "config_ai.php" (stessa cartella);
//   2. inserire la chiave API al posto di "INSERISCI_QUI_LA_CHIAVE";
//   3. caricare "config_ai.php" A MANO via FTP nella cartella del
//      backend su Altervista (accanto a connect.php).
//
// "config_ai.php" NON è versionato (vedi .gitignore) e il suo accesso
// diretto da browser è bloccato da .htaccess: così la chiave non finisce
// mai su GitHub né nel deploy automatico, che non lo sovrascrive.
// ============================================================

return [
    // Chiave API creata su console.anthropic.com (inizia con "sk-ant-")
    "api_key" => "INSERISCI_QUI_LA_CHIAVE",

    // Versione del protocollo API (valore fisso richiesto da Anthropic)
    "anthropic_version" => "2023-06-01",

    // Timeout in secondi per le chiamate verso Anthropic
    "timeout" => 25,

    // Proxy per le chiamate in uscita (cURL):
    //   "auto"              comportamento predefinito dell'hosting (default)
    //   "nessuno"           connessione diretta, ignora il proxy dell'hosting
    //   "http://host:porta" proxy esplicito
    // Usare "nessuno" solo se "Verifica rete" indica che funziona solo in diretta.
    "proxy" => "auto",

    // Modello usato dal test di connessione (il più economico)
    "modello_test" => "claude-haiku-5-5",

    // Listino in USD per milione di token. Verificare periodicamente su
    // https://platform.claude.com/docs/en/about-claude/pricing
    "modelli" => [
        "claude-sonnet-5-5" => ["etichetta" => "Sonnet 5.5", "input" => 2.00, "output" => 10.00],
        "claude-haiku-5-5"  => ["etichetta" => "Haiku 5.5",  "input" => 0.10, "output" => 0.50],
    ],

    // Articoli AI di commento alla giornata (tutti i valori sono opzionali:
    // se mancano valgono i default indicati).
    "articolo" => [
        // Lunghezza indicativa dell'articolo, in parole (default 700)
        "parole_target" => 700,
        // Tetto di token di output: è il limite che rende garantito il
        // "costo massimo" mostrato nell'anteprima (default 2400). Se gli
        // articoli risultano troncati, alzalo (es. 3000) e porta di
        // conseguenza anche "token_output_tipico".
        "max_token" => 2400,
        // Token di output ipotizzati per il "costo tipico" (default 1500):
        // tienilo vicino alla lunghezza reale degli articoli generati
        "token_output_tipico" => 1500,
        // Quanti episodi storici della lega richiamare al massimo (default 3)
        "max_episodi" => 3,
        // --- Narrazione dal DB (lib/ArticoloNarrativa.php): tutti i parametri sono facoltativi ---
        // Interruttore generale: false = prompt di base, senza schede partita/andamento/puntate precedenti
        "narrativa_avanzata" => true,
        // Puntate precedenti passate all'AI (continuità): quante, caratteri di sintesi e di pagelle per puntata
        "memoria_articoli" => 3,
        "memoria_caratteri" => 1800,
        "memoria_pagelle_caratteri" => 450,
        // Su quante ultime puntate cercare i richiami già usati (tormentoni, episodi) per non riproporli
        "memoria_rilevamento" => 4,
        // Usa solo gli articoli pubblicati (true) o anche le bozze (false)
        "memoria_solo_pubblicati" => true,
        // Un episodio storico usato in una delle ultime N puntate viene messo in pausa (0 = nessuna pausa)
        "episodi_pausa_articoli" => 2,
        // Ammetti episodi senza allenatori collegati (al massimo uno, in coda)
        "episodi_generici" => true,
        // Tormentoni proposti per profilo (scelti a rotazione) e lunghezza massima del campo carattere
        "tormentoni_per_profilo" => 2,
        "profilo_carattere_max" => 240,
        // Scontri diretti elencati per partita; ultime partite mostrate nell'andamento delle squadre
        "scontri_diretti_ultimi" => 3,
        "forma_ultime" => 5,
        // "Big": crediti >= percentile del proprio ruolo (e almeno big_crediti_min)
        "big_percentile" => 80,
        "big_crediti_min" => 20,
        // Fantavoto massimo per considerare "flop" un big titolare, minimo per considerarlo "top"
        "soglia_big_flop" => 5.5,
        "soglia_big_top" => 8.5,
        // Assenti illustri (costosi non schierati) per squadra, e momenti della sequenza mostrati per partita
        "assenti_illustri_max" => 2,
        // Apertura delle partite: assenti di rilievo (big non titolari) citati per squadra e quota minima di
        // giornate con lo stesso modulo perché sia considerato "abituale" (0.3-0.9, default 0.5)
        "assenti_apertura_max" => 3,
        "modulo_abituale_quota" => 0.5,
        "sequenza_max_slot" => 8,
        // Tetto di caratteri delle schede partita: oltre, la sequenza viene compattata
        "max_caratteri_schede" => 18000,
        // Tetto di spesa mensile in USD sugli articoli generati; 0 = nessun tetto
        "tetto_mensile_usd" => 0,
        // Euro per 1 USD, solo per mostrare anche l'importo in euro (null = non mostrare)
        "cambio_eur_per_usd" => null,
        // Timeout in secondi della chiamata di generazione (default 120)
        "timeout_generazione" => 120,
        // Generazione in streaming (default true): i dati arrivano di continuo,
        // così proxy/firewall dell'hosting non chiudono una connessione rimasta
        // muta per decine di secondi. Mettere false solo per diagnosi.
        "streaming" => true,

        // ── Contesto fisso e note di giornata ─────────────────────
        // Tetto di caratteri dei blocchi di "contesto fisso" attivi (gestiti da
        // Impostazioni articoli → Contesto fisso). Ogni carattere finisce nel prompt
        // di ogni articolo: più è lungo, più costa.
        "max_caratteri_contesto_fisso" => 12000,
        // Tetto di caratteri dei blocchi di "struttura" attivi (indicazioni su come devono
        // essere fatti gli articoli: rubriche fisse, ordine delle sezioni...) e margine di
        // token di output aggiunto al limite quando ce n'è almeno uno attivo, perché le
        // rubriche richieste allungano il testo (default 4000 caratteri e 300 token).
        "max_caratteri_struttura" => 4000,
        "token_struttura"         => 300,

        // ── Immagini negli articoli ───────────────────────────────
        // Quante immagini della libreria proporre all'AI (le più pertinenti e le
        // meno usate di recente) e quante ne può inserire nel testo di un articolo.
        "max_immagini_catalogo" => 60,
        // Ritratti dei giocatori (tipo 'giocatore'): entrano nel catalogo solo se il giocatore
        // è protagonista della giornata (gol, assist, espulsione, rigore, miglior/peggior voto).
        // Posti massimi riservati ai ritratti e immagini massime per ogni giocatore.
        "max_immagini_giocatori"    => 20,
        "max_immagini_per_giocatore" => 1,
        "max_immagini_inline"   => 2,

        // ── Edizione sfogliabile ──────────────────────────────────
        // Lunghezza target (parole) di ogni pagina partita e del commento finale.
        "parole_per_pagina" => 140,
        "parole_commento"   => 200,
        // Limite di token di output = base + pagine × token_per_pagina + commento
        // + fantallenatori × token_per_pagella, con tetto max_token_edizione.
        "token_base_edizione" => 450,
        "token_per_pagina"    => 420,
        "token_commento"      => 450,
        "token_per_pagella"   => 45,
        "max_token_edizione"  => 8000,
        // Costo "tipico" mostrato in anteprima (0 = 75% del limite)
        "token_output_tipico_edizione" => 0,
        // Timeout (secondi) della generazione di un'edizione (default 200)
        "timeout_edizione" => 200,
        // Generazione a fasi (default true): l'edizione è scritta con più chiamate
        // brevi (poche pagine ciascuna) invece di una sola lunga, che l'hosting
        // interrompe dopo ~26 s (errore cURL 18 "Transferred a partial file").
        // Se compare ancora, abbassa "pagine_per_chiamata" (es. 2) o usa Haiku.
        "edizione_a_fasi"     => true,
        "pagine_per_chiamata" => 3,
        // Tentativi aggiuntivi per una fase caduta senza aver ricevuto nulla
        "retry_chiamata"      => 1,
        // Includere nell'edizione anche le partite di Champions (una pagina ciascuna)
        "champions_in_edizione" => true,
    ],

    // Generazione DIFFERITA (Message Batches di Anthropic): l'ordine parte con una
    // richiesta breve e il risultato si scarica a elaborazione finita, quindi nessuna
    // connessione lunga (immune al taglio dell'hosting). Costa meno; tempi: di solito
    // qualche minuto, al massimo 24 ore. Richiede Script DB/migrazione_ai_jobs.sql.
    "batch" => [
        "abilitato" => true,
        // Moltiplicatore di costo (0.5 = -50%, listino delle Message Batches)
        "sconto"    => 0.5,
        // Timeout (secondi) delle richieste brevi di invio, stato e download
        "timeout"   => 30,
    ],

    // Libreria immagini della Gazzetta (tutti i parametri sono opzionali)
    "immagini" => [
        // Lato lungo massimo (px) e peso massimo (byte) dell'immagine salvata
        "max_lato" => 1400,
        "max_byte" => 650000,
        // Lato lungo (px) dell'immagine inviata all'AI per la descrizione
        // automatica: più è piccola, meno token (e quindi meno costo)
        "max_lato_ai" => 1000,
        // Numero massimo di immagini in libreria
        "max_totale" => 5000,
        // Stima del costo di una descrizione automatica (token di input e output)
        "token_input_stimati"   => 1500,
        "token_output_stimati"  => 220,
        // Tetto di output (massimo garantito del costo) e timeout della chiamata
        "max_token_descrizione" => 500,
        "timeout"               => 60,
    ],
];
