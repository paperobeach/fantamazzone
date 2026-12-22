# API Backend — LegaFantaMazzone
## Guida al deploy su Altervista

---

## Struttura cartelle da caricare

```
/                          ← root pubblica Altervista
├── .htaccess              ← copia di htaccess_root.txt (rinomina!)
├── index.html             ← generato da: npm run build
├── assets/                ← generato da: npm run build
└── api/
    ├── .htaccess          ← questo file
    ├── connect.php        ← NON esposto direttamente
    ├── generale.php
    ├── calendario.php
    ├── squadre.php
    ├── dettaglio_partita.php
    ├── top_flop.php
    ├── statistiche.php
    ├── login.php
    ├── champions.php
    ├── formazioni.php
    ├── mailer.php
    ├── sistema.php
    ├── penalita.php
    └── admin/
        ├── chiusura_giornata.php
        ├── riapertura_giornata.php
        ├── risultati.php
        └── voti.php
```

---

## Prima di caricare: configura connect.php

Apri `api/connect.php` e aggiorna:

```php
$allowed_origin = "https://tuonome.altervista.org";  // il tuo dominio esatto
$host     = "localhost";
$username = "tuonome";          // username Altervista = nome sito
$password = "la_tua_password";
$database = "my_tuonome";       // database Altervista = my_ + nome sito
```

---

## Mappa completa degli endpoint

### Lettura (GET)

| Endpoint | Parametri | Descrizione |
|---|---|---|
| `api/sistema.php?tipo=stagioni` | — | Lista stagioni disponibili |
| `api/sistema.php?stagione=` | stagione | Parametri configurazione |
| `api/generale.php?stagione=` | stagione | Classifica generale |
| `api/calendario.php?stagione=` | stagione | Calendario + risultati |
| `api/fortuna_calendario.php?stagione=` | stagione, [simulazioni=200-10000] | Fortuna del calendario (punti reali vs attesi, Monte Carlo) |
| `api/squadre.php?stagione=` | stagione | Tutte le squadre |
| `api/squadre.php?stagione=&id=` | stagione, id | Squadra + rosa |
| `api/dettaglio_partita.php?stagione=&giornata=` | stagione, giornata, [id_squadra] | Dettaglio partite (voti giocatori, modificatori) |
| `api/statistiche.php?stagione=` | stagione, [id_squadra], [ruolo], [ordine] | Statistiche giocatori |
| `api/top_flop.php?stagione=` | stagione, [tipo=top\|flop] | Top11 / Flop11 |
| `api/champions.php?stagione=&sezione=` | stagione, sezione=(classifica\|gironi\|note) | Coppa Champions |
| `api/formazioni.php?stagione=&giornata=&id_squadra=` | stagione, giornata, id_squadra | Formazione inserita |
| `api/penalita.php?stagione=` | stagione | Penalità squadre |

### Autenticazione (POST)

| Endpoint | Body | Descrizione |
|---|---|---|
| `api/login.php` | `stagione, utenza, password` | Login utente |

### Inserimento dati utente (POST)

| Endpoint | Body | Descrizione |
|---|---|---|
| `api/formazioni.php` | `stagione, giornata, id_squadra, giocatori[]` | Inserisce formazione. Se la formazione salvata è completa (11 titolari), invia una email di conferma alla squadra (destinatario letto da `NEW_ALLENATORI.email`) e risponde con `{ ok, email_inviata }` |

### Admin — aggiornamenti (POST)

> ⚠️ Questi endpoint modificano dati aggregati. Chiamarli nell'ordine indicato dopo ogni giornata.

| Ordine | Endpoint | Body | Descrizione |
|---|---|---|---|
| 1 | `api/admin/voti.php` | `stagione, giornata, id_squadra, voti[]` | Inserisce voti giocatori |
| 2 | `api/admin/risultati.php` | `stagione, giornata, id_squadra, id_squadra_a, ...` | Inserisce risultato partita |
| 3 | `api/admin/chiusura_giornata.php` | `stagione, giornata` | **Fase 3 – chiusura**: ricostruisce statistiche, classifica generale e Top/Flop 11, poi scrive il flag di chiusura (GET = stato chiudibilità) |
| 4 | `api/admin/riapertura_giornata.php` | `stagione, giornata` | **Riapertura** dell'ultima giornata chiusa: ricostruisce statistiche, classifica e Top/Flop 11 fino alla giornata precedente, poi rimuove il flag di chiusura (GET = stato) |
| 5 | `api/admin/calcolo_giornata.php` | `stagione, giornata, modalita` | **Ricalcolo correttivo** di una giornata già chiusa. `modalita=anteprima`: sola lettura, confronto prima/dopo (partite, giocatori, classifica) e potenziali impatti su Champions, All Star Game, mercati e dati collegati. `modalita=ricalcolo_chiusa`: ricalcola solo il campionato della giornata e ricostruisce statistiche, classifica e Top/Flop 11 fino all'ultima giornata chiusa (flag di chiusura invariato; Champions e All Star Game non vengono modificati) |

---

## Workflow deploy dopo ogni giornata

```
1. Apri il pannello admin React
2. Inserisci i voti per ogni squadra   → POST admin/voti.php
3. Inserisci i risultati               → POST admin/risultati.php
4. Chiudi la giornata (fase 3)      → POST admin/chiusura_giornata.php
   (aggiorna da sola statistiche, classifica e Top/Flop 11)
```

---

## Build e deploy React

```bash
# In locale
npm run build

# Carica su Altervista via FTP:
# - Cartella dist/* → root pubblica Altervista
# - htaccess_root.txt → rinomina in .htaccess nella root
# - Cartella api/ → /api/ nella root pubblica
```

---

## Nota sicurezza password

Le password nel DB sono attualmente in chiaro.
Quando vuoi migrarle a hash sicuro:

1. Esegui questo script UNA VOLTA per aggiornare il DB:
```php
// migrate_passwords.php (esegui e poi cancella!)
require "api/connect.php";
$utenti = query_all("SELECT id, PASSWORD FROM UTENZE");
foreach ($utenti as $u) {
    $hash = password_hash($u["PASSWORD"], PASSWORD_DEFAULT);
    mysqli_query($conn, "UPDATE UTENZE SET PASSWORD='$hash' WHERE id={$u['id']}");
}
echo "Done";
```

2. In `api/login.php` sostituisci la riga:
```php
$ok = ($utente["PASSWORD"] === $pass);
// con:
$ok = password_verify($pass, $utente["PASSWORD"]);
```

---

## Email di conferma formazione

Quando una squadra salva una formazione completa (11 titolari), `api/formazioni.php`
invia una email di conferma tramite `api/mailer.php` (usa la funzione nativa
`mail()` di PHP, nessuna libreria esterna).

Prima di usarlo in produzione:

1. Eseguire la migrazione `migrazione_email_allenatori.sql` (aggiunge la colonna
   `email` a `NEW_ALLENATORI`) e valorizzare l'email di ciascun allenatore dalla
   pagina "Inizializzazione stagione" (colonna "Email allenatore", sempre
   modificabile, anche a formazioni già presenti).
2. Verificare che l'hosting consenta l'invio con `mail()` (su Altervista può
   richiedere l'attivazione/verifica del dominio); se il destinatario è
   assente o non valido, o se `mail()` fallisce, l'invio viene semplicemente
   saltato — il salvataggio della formazione non viene mai bloccato da questo.
