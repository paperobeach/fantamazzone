<?php
// ============================================================
// backend/lib/CalcolatoreVoti.php
//
// Motore di calcolo dei punteggi fantacalcio: bonus/malus del singolo
// giocatore e modificatori di squadra (difesa, centrocampo, attacco).
//
// Progettazione: la classe è VOLUTAMENTE priva di accesso al database
// e di conoscenza di "giornata", "stagione" o richieste HTTP. Riceve
// solo dati (statistiche dei giocatori, formazioni, moduli) e la
// configurazione (bonus/malus + parametri degli algoritmi, così come
// letta da NEW_REGOLE_BONUS / NEW_REGOLE_ALGORITMI). In questo modo può
// essere richiamata:
//   - da backend/admin/calcolo_giornata.php (fase 2 di "Gestione voti",
//     con i voti realmente inseriti per una giornata);
//   - da un'ipotetica funzione di simulazione, passando voti e
//     formazioni ipotetici, senza che nulla in questa classe debba
//     cambiare.
//
// Chi chiama la classe è responsabile di:
//   - leggere la configurazione della stagione da NEW_REGOLE_BONUS e
//     NEW_REGOLE_ALGORITMI (vedi RegoleCalcolo::carica() in
//     regole_calcolo.php) e passarla qui già pronta;
//   - salvare il risultato dove serve (NEW_VOTI, NEW_RISULTATI, o
//     nessun posto se è solo una simulazione).
// ============================================================

final class CalcolatoreVoti
{
    // ------------------------------------------------------------
    // Configurazione di default del "calcolo supplementari"
    // (NEW_REGOLE_ALGORITMI, tipo SUPPLEMENTARI). Usata per seminare la
    // configurazione e come riserva quando la stagione non la ha ancora.
    //   fasce       conversione somma punti -> gol: [da, a] estremi inclusi,
    //               sotto la prima fascia 0 gol
    //   ogni_punti  oltre l'ultima fascia, un ulteriore gol ogni N punti
    //   gol_ogni    gol aggiunti ogni "ogni_punti" punti (default 1)
    // Default: da 18 a 23,99 punti 1 gol, poi 1 gol ogni 6 punti.
    // ------------------------------------------------------------
    public const ALGORITMO_SUPPLEMENTARI_DEFAULT = [
        'algoritmo'   => 'fasce_somma_v1',
        'descrizione' => 'Gol dei supplementari dalla somma dei punti dei primi panchinari di difesa, centrocampo e attacco',
        'parametri'   => [
            'fasce'      => [
                ['da' => 18, 'a' => 23.99, 'gol' => 1],
            ],
            'ogni_punti' => 6,
            'gol_ogni'   => 1,
        ],
    ];

    // ------------------------------------------------------------
    // 1) Punteggio del singolo giocatore (bonus/malus a voci fisse)
    // ------------------------------------------------------------
    //
    // $statistiche (int se non specificato altrimenti):
    //   voto      float|null  voto base (null se $sv = true)
    //   sv        bool        true se "senza voto" (entrato ma non
    //                         valutato): in questo caso il giocatore
    //                         non concorre al calcolo della squadra
    //   gf, gs    gol fatti, gol subiti (portiere/difensore)
    //   rp        rigori parati
    //   rf        rigori realizzati
    //   rs        rigori sbagliati
    //   au        autogol
    //   amm       ammonizioni
    //   esp       espulsioni
    //   ass       assist
    //
    // $bonusConfig: mappa codice => valore, come da NEW_REGOLE_BONUS
    // per la stagione (solo voci con attivo = 1), es.
    //   ['GOL_FATTO' => 3.0, 'AMMONIZIONE' => -0.5, ...]
    //
    // Ritorna null se il giocatore è "senza voto" (il chiamante decide
    // come trattarlo: escluso dal calcolo della media reparto, oppure
    // sostituito da un titolare in panchina, a seconda delle regole di
    // formazione, che esulano da questa classe).
    public static function puntiGiocatore(array $statistiche, array $bonusConfig): ?float
    {
        if (!empty($statistiche['sv']) || $statistiche['voto'] === null) {
            return null;
        }

        $mappaEventi = [
            'gf'  => 'GOL_FATTO',
            'gs'  => 'GOL_SUBITO',
            'rp'  => 'RIGORE_PARATO',
            'rf'  => 'RIGORE_REALIZZATO',
            'rs'  => 'RIGORE_SBAGLIATO',
            'au'  => 'AUTOGOL',
            'amm' => 'AMMONIZIONE',
            'esp' => 'ESPULSIONE',
            'ass' => 'ASSIST',
        ];

        $totale = (float) $statistiche['voto'];
        foreach ($mappaEventi as $campo => $codiceBonus) {
            $occorrenze = (int) ($statistiche[$campo] ?? 0);
            if ($occorrenze === 0) continue;
            $valoreBonus = (float) ($bonusConfig[$codiceBonus] ?? 0);
            $totale += $occorrenze * $valoreBonus;
        }

        return round($totale, 2);
    }

    // true se il giocatore ha ottenuto un bonus per aver segnato, su
    // azione ('gf') o su rigore ('rf', contati a parte e non compresi
    // in 'gf'): in tal caso non concorre al modificatore attacco.
    public static function haBonusGolFatto(array $statistiche): bool
    {
        return (int) ($statistiche['gf'] ?? 0) > 0
            || (int) ($statistiche['rf'] ?? 0) > 0;
    }

    // ------------------------------------------------------------
    // 2) Modificatore DIFESA
    // ------------------------------------------------------------
    //
    // Si applica alla squadra AVVERSARIA di quella che schiera questi
    // difensori: la media voto dei difensori titolari, corretta da un
    // aggiustamento in base al modulo schierato, determina il
    // bonus/malus che l'avversaria somma al proprio punteggio (una
    // difesa debole regala punti all'attacco avversario).
    //
    // $mediaVotoDifensori: media dei voti (bonus/malus esclusi, cioè i
    //   voti "puri") dei difensori titolari della squadra
    // $numeroDifensoriModulo: numero di difensori del modulo schierato
    //   dalla squadra (es. 3, 4, 5)
    // $parametri: dalla riga NEW_REGOLE_ALGORITMI (tipo=DIFESA), campo
    //   "parametri" già decodificato da JSON
    //
    // Ritorna il modificatore (intero o decimale) da sommare al
    // punteggio della squadra AVVERSARIA (vedi calcolaPartita()).
    public static function modificatoreDifesa(
        float $mediaVotoDifensori,
        int $numeroDifensoriModulo,
        array $parametri
    ): float {
        $base = self::valoreFasciaPerSoglia($mediaVotoDifensori, $parametri['fasce'] ?? []);
        $aggiustamento = (float) ($parametri['aggiustamento_modulo'][(string) $numeroDifensoriModulo] ?? 0);
        return round($base + $aggiustamento, 2);
    }

    // ------------------------------------------------------------
    // 3) Modificatore CENTROCAMPO
    // ------------------------------------------------------------
    //
    // Confronta la somma dei voti (puri) dei centrocampisti titolari
    // delle due squadre, A PARITÀ DI NUMERO: se una squadra ne schiera
    // meno dell'altra, ai soli fini di questo calcolo le si aggiungono
    // centrocampisti "fittizi" con un voto convenzionale
    // ($parametri['voto_fittizio'], parametrizzabile) fino a pareggiare
    // il numero della squadra con più centrocampisti. In base a fasce
    // sulla differenza assoluta fra le due somme (dopo l'eventuale
    // pareggio), assegna un bonus alla squadra con centrocampo migliore
    // e un malus di pari entità all'altra.
    //
    // $numCasa / $numOspite: numero di centrocampisti titolari con voto
    //   effettivamente considerati in $sommaVotiCasa / $sommaVotiOspite
    //   (vedi calcolaSquadra() → numero_centrocampisti)
    //
    // Ritorna ['casa' => modCasa, 'ospite' => modOspite], dove uno dei
    // due è sempre >= 0 e l'altro <= 0 (0/0 in caso di parità).
    public static function modificatoreCentrocampo(
        float $sommaVotiCasa,
        int $numCasa,
        float $sommaVotiOspite,
        int $numOspite,
        array $parametri
    ): array {
        $votoFittizio = (float) ($parametri['voto_fittizio'] ?? 5);
        $numeroTarget = max($numCasa, $numOspite);
        $sommaCasaEq   = $sommaVotiCasa   + max(0, $numeroTarget - $numCasa)   * $votoFittizio;
        $sommaOspiteEq = $sommaVotiOspite + max(0, $numeroTarget - $numOspite) * $votoFittizio;

        $differenza = abs($sommaCasaEq - $sommaOspiteEq);
        $bonus = self::valoreFasciaPerSoglia($differenza, $parametri['fasce'] ?? []);

        if ($sommaCasaEq === $sommaOspiteEq) {
            return ['casa' => 0.0, 'ospite' => 0.0];
        }
        return $sommaCasaEq > $sommaOspiteEq
            ? ['casa' => round($bonus, 2), 'ospite' => round(-$bonus, 2)]
            : ['casa' => round(-$bonus, 2), 'ospite' => round($bonus, 2)];
    }

    // ------------------------------------------------------------
    // 4) Modificatore ATTACCO
    // ------------------------------------------------------------
    //
    // A differenza di come inizialmente impostato, questo modificatore
    // NON viene sommato al punteggio del singolo attaccante: resta una
    // voce separata a livello di SQUADRA (come difesa e centrocampo),
    // ottenuta sommando il contributo di ciascun attaccante idoneo. Il
    // punteggio del singolo giocatore (vedi puntiGiocatore()) resta
    // quindi "puro", senza alcuna quota di modificatore attacco.
    //
    // Il contributo del singolo attaccante si applica solo a chi NON ha
    // già un bonus da gol fatto o rigore realizzato, in funzione del suo VOTO PURO (voto
    // base, senza alcun bonus/malus: né assist, né ammonizioni, ecc.),
    // coerentemente con difesa e centrocampo che usano anch'essi voti
    // puri.
    //
    // $votoPuro: voto base dell'attaccante (campo 'voto' delle statistiche)
    public static function bonusAttaccoSenzaGol(float $votoPuro, array $parametri): float
    {
        return round(self::valoreFasciaPerSoglia($votoPuro, $parametri['fasce'] ?? []), 2);
    }

    // Somma, per l'intera squadra, i contributi bonusAttaccoSenzaGol()
    // di tutti gli attaccanti titolari idonei (con voto, senza gol
    // fatto né rigore realizzato). È questo il valore che diventa la voce "attacco" dei
    // modificatori di squadra in calcolaPartita()/calcolaSquadra().
    // Il parametro $bonusConfig non è più usato per il calcolo (il voto
    // è puro) ed è mantenuto per compatibilità con i chiamanti.
    public static function modificatoreAttacco(array $attaccanti, array $bonusConfig, array $parametri): float
    {
        $totale = 0.0;
        foreach ($attaccanti as $stat) {
            if (!empty($stat['sv']) || $stat['voto'] === null) continue;
            if (self::haBonusGolFatto($stat)) continue;
            $totale += self::bonusAttaccoSenzaGol((float) $stat['voto'], $parametri);
        }
        return round($totale, 2);
    }

    // ------------------------------------------------------------
    // Regole correttive sui gol di squadra, applicate DOPO la
    // conversione punteggio -> gol tramite le fasce (FASCE_GOL_PUNTEGGIO).
    //
    // $ptCasa/$ptOspite: punteggi totali finali (fattore casa incluso)
    // $golCasa/$golOspite: gol derivati dalle sole fasce
    // $regole: soglie, tutte facoltative (default tra parentesi)
    //   diff_min         (3)  distacco minimo in punti per "staccare"
    //   soglia_pareggio  (66) sotto questa quota la regola (a) diventa 0-0
    //   soglia_omaggio   (59) quota per il gol omaggio della regola (c)
    //
    // Regole:
    //  a. due squadre in fasce di gol diverse ma con distacco < diff_min:
    //     la squadra in svantaggio ottiene il gol che serve a pareggiare
    //     (con fasce adiacenti è esattamente +1 gol);
    //  b. se in (a) una delle due squadre è sotto soglia_pareggio la
    //     partita finisce 0-0 anziché in parità;
    //  c. se una squadra ha meno di soglia_omaggio punti, l'avversaria
    //     riceve un gol omaggio, purché abbia raggiunto soglia_omaggio e
    //     stacchi di almeno diff_min punti.
    // (a/b e c sono mutuamente esclusive: distacco < diff_min vs >= diff_min)
    //
    // Ritorna ['golf_casa', 'golf_ospite', 'regola' => null|'a'|'b'|'c',
    //          'nota' => string]
    // ------------------------------------------------------------
    public static function applicaRegoleGolPartita(
        float $ptCasa, float $ptOspite, int $golCasa, int $golOspite, array $regole = []
    ): array {
        $diffMin   = (float) ($regole['diff_min']        ?? 3);
        $sogliaPar = (float) ($regole['soglia_pareggio'] ?? 66);
        $sogliaOmg = (float) ($regole['soglia_omaggio']  ?? 59);

        $esito = ['golf_casa' => $golCasa, 'golf_ospite' => $golOspite, 'regola' => null, 'nota' => ''];

        // tolleranza per gli errori di arrotondamento sui punteggi decimali
        $stacca = (abs($ptCasa - $ptOspite) + 1e-9) >= $diffMin;

        if (!$stacca) {
            // a./b. fasce diverse ma distacco insufficiente
            if ($golCasa !== $golOspite) {
                if (min($ptCasa, $ptOspite) < $sogliaPar) {
                    $esito['golf_casa'] = 0;
                    $esito['golf_ospite'] = 0;
                    $esito['regola'] = 'b';
                    $esito['nota'] = "fasce diverse con distacco < $diffMin e una squadra sotto $sogliaPar punti: 0-0";
                } else {
                    $max = max($golCasa, $golOspite);
                    $esito['golf_casa'] = $max;
                    $esito['golf_ospite'] = $max;
                    $esito['regola'] = 'a';
                    $esito['nota'] = "fasce diverse con distacco < $diffMin: gol aggiuntivo alla squadra in svantaggio, pareggio $max-$max";
                }
            }
            return $esito;
        }

        // c. gol omaggio: la squadra sotto soglia_omaggio regala un gol
        //    all'avversaria che ha raggiunto soglia_omaggio e stacca >= diff_min
        $casaAlta = $ptCasa > $ptOspite;
        $ptBasso  = $casaAlta ? $ptOspite : $ptCasa;
        $ptAlto   = $casaAlta ? $ptCasa : $ptOspite;
        if ($ptBasso < $sogliaOmg && $ptAlto >= $sogliaOmg) {
            if ($casaAlta) $esito['golf_casa']++; else $esito['golf_ospite']++;
            $esito['regola'] = 'c';
            $esito['nota'] = "gol omaggio alla squadra " . ($casaAlta ? 'di casa' : 'ospite')
                           . ": avversaria sotto $sogliaOmg punti";
        }
        return $esito;
    }

    // ------------------------------------------------------------
    // 6) Supplementari: gol dalla somma dei punti
    // ------------------------------------------------------------
    //
    // $punti: somma di voti + bonus dei panchinari dei supplementari
    // $parametri: dalla riga NEW_REGOLE_ALGORITMI (tipo=SUPPLEMENTARI)
    //   - sotto la prima fascia: 0 gol;
    //   - dentro una fascia [da, a]: i gol della fascia;
    //   - oltre l'ultima fascia (a < $punti): i gol dell'ultima fascia
    //     più "gol_ogni" ulteriori gol ogni "ogni_punti" punti, contati a
    //     partire dal "da" dell'ultima fascia (es. 18 → 1 gol, 24 → 2,
    //     30 → 3...).
    public static function golSupplementari(float $punti, array $parametri): int
    {
        $fasce = array_values(array_filter($parametri['fasce'] ?? [], 'is_array'));
        if (!$fasce) return 0;
        usort($fasce, fn($x, $y) => (float) ($x['da'] ?? -INF) <=> (float) ($y['da'] ?? -INF));

        $ultima = null;
        foreach ($fasce as $f) {
            $da = $f['da'] ?? null;
            $a  = $f['a']  ?? null;
            if ($da !== null && $punti < (float) $da) continue;
            if ($a  !== null && $punti > (float) $a)  { $ultima = $f; continue; }
            return (int) ($f['gol'] ?? 0);
        }

        // Oltre l'ultima fascia (oppure in un "buco" fra due fasce)
        $ogni = (float) ($parametri['ogni_punti'] ?? 0);
        if ($ultima === null || $ogni <= 0) return $ultima ? (int) ($ultima['gol'] ?? 0) : 0;
        $ultimaFascia = end($fasce);
        $base = (float) ($ultimaFascia['da'] ?? 0);
        $passi = (int) floor((($punti - $base) + 1e-9) / $ogni);
        return (int) ($ultimaFascia['gol'] ?? 0) + max(0, $passi) * (int) ($parametri['gol_ogni'] ?? 1);
    }

    // ------------------------------------------------------------
    // Helper: individua il bonus della fascia [da, a] (estremi inclusi,
    // null = illimitato) in cui ricade $valore. Le fasce non devono
    // necessariamente essere ordinate nella configurazione: vengono
    // valutate tutte e si usa la prima che contiene il valore.
    // ------------------------------------------------------------
    private static function valoreFasciaPerSoglia(float $valore, array $fasce): float
    {
        foreach ($fasce as $fascia) {
            $da = $fascia['da'] ?? null;
            $a  = $fascia['a']  ?? null;
            if ($da !== null && $valore < (float) $da) continue;
            if ($a  !== null && $valore > (float) $a)  continue;
            return (float) ($fascia['bonus'] ?? 0);
        }
        return 0.0;
    }

    // ------------------------------------------------------------
    // 5) Orchestratore: punteggio completo di una partita
    // ------------------------------------------------------------
    //
    // Calcola in un colpo solo i punteggi dei singoli giocatori e i tre
    // modificatori di squadra per le due squadre di una partita,
    // partendo da dati "grezzi". Pensato per essere l'unico punto
    // d'ingresso usato sia dal calcolo reale di una giornata sia da una
    // simulazione.
    //
    // $formazioneCasa / $formazioneOspite, ciascuna:
    //   [
    //     'modulo_difensori' => int,           // es. 4 per un 4-3-3
    //     'portiere'    => [ ...statistiche... ] | null,
    //     'difensori'   => [ [...statistiche...], ... ],
    //     'centrocampisti' => [ [...statistiche...], ... ],
    //     'attaccanti'  => [ [...statistiche...], ... ],
    //   ]
    //   ogni giocatore è un array di statistiche come da puntiGiocatore()
    //
    // $config:
    //   [
    //     'bonus'      => [...],  // NEW_REGOLE_BONUS della stagione
    //     'difesa'     => [...],  // parametri NEW_REGOLE_ALGORITMI tipo DIFESA
    //     'centrocampo'=> [...],  // idem CENTROCAMPO
    //     'attacco'    => [...],  // idem ATTACCO
    //   ]
    //
    // Ritorna una struttura con il dettaglio giocatore-per-giocatore (con
    // punti "puri", bonus/malus fissi esclusi i modificatori di squadra),
    // i tre modificatori di squadra (difesa, centrocampo, attacco — tutti
    // e tre voci separate, nessuno incorporato nel punteggio di un
    // singolo giocatore) e il totale di squadra che li somma.
    public static function calcolaPartita(array $formazioneCasa, array $formazioneOspite, array $config): array
    {
        $casa   = self::calcolaSquadra($formazioneCasa, $config);
        $ospite = self::calcolaSquadra($formazioneOspite, $config);

        // Modificatore difesa: generato dai difensori di una squadra, ma
        // ricevuto (sommato al punteggio) dalla squadra AVVERSARIA.
        $modDifesaCasa = self::modificatoreDifesa(
            $casa['media_difensori'],
            $formazioneCasa['modulo_difensori'] ?? count($formazioneCasa['difensori'] ?? []),
            $config['difesa'] ?? []
        );
        $modDifesaOspite = self::modificatoreDifesa(
            $ospite['media_difensori'],
            $formazioneOspite['modulo_difensori'] ?? count($formazioneOspite['difensori'] ?? []),
            $config['difesa'] ?? []
        );

        $modCentrocampo = self::modificatoreCentrocampo(
            $casa['somma_centrocampisti'],   $casa['numero_centrocampisti'],
            $ospite['somma_centrocampisti'], $ospite['numero_centrocampisti'],
            $config['centrocampo'] ?? []
        );

        // Attacco: voce di squadra a sé stante (vedi modificatoreAttacco),
        // già calcolata da calcolaSquadra() per ciascuna delle due squadre.
        $modAttaccoCasa   = $casa['modificatore_attacco'];
        $modAttaccoOspite = $ospite['modificatore_attacco'];

        // 'difesa' = modificatore RICEVUTO dalla squadra (generato dalla
        // difesa avversaria): è il valore sommato al suo totale e salvato
        // in NEW_RISULTATI.modificatore / modificatore_a.
        $casa['modificatori']   = [
            'difesa'      => $modDifesaOspite,
            'centrocampo' => $modCentrocampo['casa'],
            'attacco'     => $modAttaccoCasa,
        ];
        $ospite['modificatori'] = [
            'difesa'      => $modDifesaCasa,
            'centrocampo' => $modCentrocampo['ospite'],
            'attacco'     => $modAttaccoOspite,
        ];

        $casa['totale_squadra']   = round($casa['totale_giocatori']   + $modDifesaOspite + $modCentrocampo['casa']   + $modAttaccoCasa,   2);
        $ospite['totale_squadra'] = round($ospite['totale_giocatori'] + $modDifesaCasa   + $modCentrocampo['ospite'] + $modAttaccoOspite, 2);

        return ['casa' => $casa, 'ospite' => $ospite];
    }

    // Calcola i punteggi dei giocatori di UNA squadra e i dati intermedi
    // (medie/somme per reparto) necessari ai modificatori. Non applica i
    // modificatori (che richiedono il confronto con l'avversaria): per
    // quello vedi calcolaPartita().
    public static function calcolaSquadra(array $formazione, array $config): array
    {
        $bonusConfig     = $config['bonus'] ?? [];
        $parametriAttacco = $config['attacco'] ?? [];

        $giocatori = [];
        $totaleGiocatori = 0.0;

        // Portiere + difensori: media dei voti PURI (senza bonus/malus)
        // dei soli difensori titolari che hanno effettivamente un voto.
        $votiPuriDifensori = [];
        foreach ($formazione['difensori'] ?? [] as $stat) {
            if (!empty($stat['sv']) || $stat['voto'] === null) continue;
            $votiPuriDifensori[] = (float) $stat['voto'];
        }
        $mediaDifensori = $votiPuriDifensori ? array_sum($votiPuriDifensori) / count($votiPuriDifensori) : 0.0;

        $sommaCentrocampisti  = 0.0;
        $numeroCentrocampisti = 0;
        foreach ($formazione['centrocampisti'] ?? [] as $stat) {
            if (!empty($stat['sv']) || $stat['voto'] === null) continue;
            $sommaCentrocampisti += (float) $stat['voto'];
            $numeroCentrocampisti++;
        }

        $ruoli = [
            'portiere'       => $formazione['portiere'] ? [$formazione['portiere']] : [],
            'difensori'      => $formazione['difensori'] ?? [],
            'centrocampisti' => $formazione['centrocampisti'] ?? [],
            'attaccanti'     => $formazione['attaccanti'] ?? [],
        ];

        // I punti dei singoli giocatori restano "puri": il modificatore
        // attacco NON viene sommato qui (vedi modificatoreAttacco), resta
        // una voce separata calcolata subito sotto.
        foreach ($ruoli as $reparto => $lista) {
            foreach ($lista as $stat) {
                $punti = self::puntiGiocatore($stat, $bonusConfig);

                $giocatori[] = [
                    'id_giocatore' => $stat['id_giocatore'] ?? null,
                    'reparto'      => $reparto,
                    'sv'           => empty($stat['voto']) && ($stat['sv'] ?? false),
                    'punti'        => $punti,
                ];
                if ($punti !== null) $totaleGiocatori += $punti;
            }
        }

        $modificatoreAttacco = self::modificatoreAttacco($formazione['attaccanti'] ?? [], $bonusConfig, $parametriAttacco);

        return [
            'giocatori'              => $giocatori,
            'totale_giocatori'       => round($totaleGiocatori, 2),
            'media_difensori'        => round($mediaDifensori, 2),
            'somma_centrocampisti'   => round($sommaCentrocampisti, 2),
            'numero_centrocampisti'  => $numeroCentrocampisti,
            'modificatore_attacco'   => $modificatoreAttacco,
        ];
    }
}
