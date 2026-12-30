# Wedding Manager

Applicazione Laravel per la gestione di eventi e matrimoni. Il progetto usa Docker Compose per eseguire backend PHP, web server, database, Adminer e toolchain frontend.

## Stack

- Backend: Laravel 11 su PHP 8.2 FPM.
- Admin: Filament 5 esposto su `/admin`.
- Frontend: React 18, Inertia, Vite 5, Tailwind CSS 4.
- Database: MySQL 8 compatibile, via immagine `ciuster/laravel_db`.
- Web server: Nginx Alpine.
- Tooling: Composer 2 nel container PHP, Node 20 Alpine per asset Vite.
- Utility: Adminer per ispezionare il database.

## Struttura

- `app/`: applicazione Laravel.
- `docker-compose.yml`: orchestrazione dei servizi.
- `docker/php/Dockerfile`: immagine PHP con estensioni Laravel, MySQL, GD, Intl, Zip e MongoDB PHP extension.
- `docker/nginx/default.conf`: virtual host Nginx che serve `app/public` e inoltra PHP a `app:9000`.
- `.env.example`: variabili usate da Docker Compose.
- `app/.env.example`: variabili applicative Laravel.
- `Makefile`: comandi operativi per installazione, amministrazione e manutenzione.

## Docker Compose

Servizi definiti:

- `app`: container PHP-FPM, buildato da `docker/php/Dockerfile`, monta `./app` in `/var/www/html`.
- `webserver`: Nginx su porta host configurabile con `WEB_PORT`, default `8080`, serve Laravel da `app/public`.
- `moodboard-worker`: elabora le richieste di generazione e modifica dei visual.
- `db`: MySQL con volume persistente `db-store`.
- `adminer`: interfaccia database su porta configurabile `ADMINER_PORT`, default consigliato `8081`.
- `node`: Node 20 per sviluppo Vite, espone `5173` e avvia `npm run dev`.

La porta HTTP pubblica si configura in `.env` con `WEB_PORT`. Se non viene valorizzata, Docker Compose usa `8080`.

## Moodboard AI in locale

Apri **Moodboard AI** dalla scheda evento o dalla pagina **Proposal** di un lead.
La funzione è sperimentale ed è abilitata di default in ambiente `local`.
Imposta `MOODBOARD_STUDIO_ENABLED` in `app/.env` per forzarne lo stato.

```sh
docker compose exec -T app php artisan migrate
```

Puoi caricare foto, comporre collage con la palette, salvare una mise en place
ed esportare la selezione in PDF anche senza un provider di immagini. Per
generazione e modifiche tramite chat, configura `OPENAI_API_KEY` in `app/.env`.
Il servizio `moodboard-worker` si avvia con `docker compose up -d` e con
`make up-prod`. Per aggiungerlo a un ambiente già in esecuzione, usa

```sh
docker compose up -d --build moodboard-worker
```

Le richieste di generazione inviano a OpenAI il brief, i riferimenti e le foto
prodotto selezionate per il visual. Le richieste di modifica inviano l'immagine
di partenza e le istruzioni. Le immagini dello studio sono accessibili all'azienda
che le ha create e il PDF è scaricabile dal planner.

## Mittente delle email

In produzione imposta `MAIL_MAILER=notify` in `app/.env` e configura la casella
`notify@aurily.app` con le variabili `NOTIFY_MAIL_*`. Questo mittente è usato
per le email di piattaforma e per le aziende che usano l'SMTP di Aurily.

Per un'azienda Agency, aggiungi il suo slug ad `AGENCY_SMTP_COMPANIES`. Copia
il profilo SMTP illustrato in `app/.env.example`, sostituendo `MY_AGENCY` con
lo slug in maiuscolo e con i trattini convertiti in underscore. Lo staff di
Aurily custodisce le credenziali nel file sul server. Dopo la modifica,
ricarica la configurazione con `docker compose exec -T --user www-data app sh -c 'umask 027; php artisan config:cache'`.

Il profilo SMTP si applica alle email operative dell'azienda, anche quando
partono da un comando pianificato. Ogni invio verifica che l'abbonamento
Agency sia attivo. Se il profilo manca, è incompleto o il piano non è attivo,
le email usano il mittente di Aurily.

## Installazione Da Zero Su Ubuntu

Prerequisiti già presenti sul server:

- Docker installato.
- Docker Compose installato come comando `docker-compose`.
- Repository già clonato o appena scaricato con `git pull`.

Entra nella directory del progetto:

```sh
cd /percorso/del/repo/wedding-manager
```

Crea e configura gli environment file:

```sh
cp .env.example .env
cp app/.env.example app/.env
```

Modifica almeno questi valori:

```dotenv
# .env
WEB_PORT=8080
ADMINER_PORT=8081
DB_DATABASE=laravel
DB_USERNAME=laravel
DB_PASSWORD=scegli-una-password-sicura
```

```dotenv
# app/.env
APP_NAME="Wedding Manager"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tuo-dominio.it
DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
```

Nome database, utente e password si configurano solo nel `.env` principale. `docker-compose.yml` li passa sia al container MySQL sia al container Laravel.

Esegui l'installazione completa:

```sh
make install-prod
```

Questo comando esegue:

- creazione degli `.env` mancanti senza sovrascrivere quelli esistenti;
- build delle immagini Docker;
- avvio di PHP, del worker Moodboard, di Nginx, MySQL e Adminer;
- `composer install --no-dev --no-interaction --optimize-autoloader`;
- `npm ci` e `npm run build`;
- generazione `APP_KEY`;
- `storage:link`;
- permessi su `storage` e `bootstrap/cache`;
- attesa del database;
- migrazioni e seed;
- cache applicative Laravel.

A fine installazione:

- Applicazione: `http://IP_SERVER:8080` oppure la porta scelta in `WEB_PORT`
- Admin Filament: `http://IP_SERVER:8080/admin` oppure la porta scelta in `WEB_PORT`
- Adminer: `http://IP_SERVER:8081`

Credenziali seed iniziali, se non cambiate nel codice:

- Email: `test@example.com`
- Password: `password`

Cambiale subito dopo il primo accesso.

## Comandi Principali

Mostra i comandi disponibili:

```sh
make help
```

Avvia ambiente server senza Vite:

```sh
make up-prod
```

Avvia ambiente sviluppo con Vite:

```sh
make up-dev
```

Ferma e rimuove i container:

```sh
make down
```

Ricostruisce e riavvia:

```sh
make build
make restart
```

Log:

```sh
make logs-watch
make log-app
make log-web
make log-db
make log-node
```

Shell nei container:

```sh
make app
make node
make web
make db
```

Artisan:

```sh
make artisan cmd='route:list'
make migrate
make migrate-fresh
make seed
make tinker
```

Frontend:

```sh
make npm-install
make npm-build
make npm-dev
```

Cache Laravel:

```sh
make optimize
make optimize-clear
make cache-clear
```

Test:

```sh
make test
```

## Aggiornamento Sul Server

### Aggiornamenti Di Sicurezza PHP

L'immagine applicativa usa PHP **8.2.35 FPM**, versione corretta per
[CVE-2026-109618](https://github.com/php/php-src/security/advisories/GHSA-w8hw-w9fx-j79w) e
[CVE-2026-109619](https://github.com/php/php-src/security/advisories/GHSA-6wmf-4rv5-p3rp).
`docker/php/security.ini` disabilita `session.upload_progress.enabled` e abilita
`session.use_only_cookies`. Sono misure aggiuntive: non sostituiscono la patch PHP.
Gli upload applicativi e di Filament/Livewire restano abilitati; non usano il
monitoraggio degli upload tramite sessioni native PHP.

**Il normale `make deploy-update` non ricostruisce l'immagine PHP.** Dopo il pull
di questa modifica eseguire sul server:

```sh
docker compose build --pull app
docker compose up -d --no-deps --force-recreate app
docker compose restart webserver
docker compose exec -T app php -v
docker compose exec -T app sh -c 'php-fpm -i | grep -E "PHP Version|session.upload_progress.enabled|session.use_only_cookies"'
```

Proseguire con la ricreazione solo se la build è riuscita. Verificare PHP 8.2.35
(o una successiva patch 8.2 esplicitamente adottata), upload progress `Off` e
only cookies `On`. La ricreazione sostituisce tutti i worker FPM; il restart di
Nginx aggiorna la risoluzione del container applicativo. Prevedere una breve
interruzione e verificare login e caricamento immagini dopo l'aggiornamento.
Se si distribuisce l'immagine precompilata `ciuster/wedding-manager-app`, occorre
anche pubblicare l'immagine ricostruita e ricreare i container su ogni server.
Un semplice restart o aggiornamento Composer non aggiorna PHP.

Adminer è un runtime PHP separato, esposto da Nginx su
`/adminer_aurily_2026/`: la patch di `app` non lo aggiorna. Limitare l'accesso a
VPN/rete amministrativa o rimuovere il proxy pubblico se non necessario;
aggiornare l'immagine e verificare anche il suo PHP prima di considerarlo corretto:

```sh
docker compose pull adminer
docker compose up -d --no-deps --force-recreate adminer
docker compose restart webserver
docker compose exec -T adminer php -v
```

Per Adminer verificare la soglia della relativa serie: 8.2.35, 8.3.36, 8.4.27
o 8.5.12. Il tag mobile `adminer` da solo non garantisce una versione corretta.
PHP 8.2 termina il supporto di sicurezza il 31 dicembre 2026: pianificare
separatamente la migrazione a una serie supportata.

### Aggiornamento Applicativo

#### Rilascio multiazienda sul gestionale operativo

Provare prima il passaggio su una copia isolata del database e degli allegati.
Verificare il login del planner, un progetto assegnato a un cliente, i link
già inviati per sito degli sposi, RSVP e questionario, e il download dei PDF.
Concordare la finestra con chi usa il gestionale.

La modalità di manutenzione usa il driver Laravel `file`. La configurazione
Nginx controlla lo stesso stato e mostra una pagina bilingue con risposta
HTTP 503 anche per i file serviti direttamente. Per il primo rilascio
predisporre la vista `app/resources/views/errors/503.blade.php` e la regola
in `docker/nginx/default.conf` prima di attivare lo stato. Validare la
configurazione con `docker compose exec -T webserver nginx -t` e ricaricare
Nginx con `docker compose exec -T webserver nginx -s reload`.

```sh
make maintenance-on DOCKER_COMPOSE="docker compose"
```

Controllare dal dominio pubblico che il login e un file statico rispondano
503. Attendere la fine dei processi già in corso e acquisire un backup
verificato del database, degli allegati pubblici e dei file privati in
`storage/app/private`. Conservare separatamente il commit in uso e la
configurazione, inclusa la chiave applicativa.

Con la manutenzione attiva, aggiornare il checkout alla revisione verificata
ed eseguire `make deploy-update DOCKER_COMPOSE="docker compose"`. Dopo il
riavvio dei servizi controllare lo stato delle migrazioni e la risposta 503
dal dominio pubblico. Riattivare gli accessi a controlli conclusi e
verificare di nuovo il login, il portale clienti e i link pubblici.

```sh
make maintenance-off DOCKER_COMPOSE="docker compose"
```

In caso di errore durante la migrazione, mantenere la manutenzione attiva.
Per tornare alla versione precedente ripristinare insieme commit, database
e file del backup della finestra, quindi ricostruire cache e asset della
versione ripristinata. Le migrazioni multiazienda aggiungono aziende e
vincoli, quindi il ripristino di riferimento è il backup verificato.

Per aggiornare il server dopo modifiche al codice puoi usare un comando unico.

Se hai già fatto `git pull`:

```sh
make deploy-update
```

Se vuoi che il Makefile faccia anche il pull:

```sh
make deploy-pull
```

`make deploy-update` esegue:

- avvio dei servizi di produzione se non sono già attivi;
- `composer install --no-dev --no-interaction --optimize-autoloader`;
- `npm ci`;
- `npm run build`;
- pubblicazione asset Filament e Livewire in `public/`;
- migrazioni database con `php artisan migrate --force`;
- `php artisan storage:link`;
- permessi su `storage` e `bootstrap/cache`;
- rimozione di `app/public/hot` per evitare Vite dev server in produzione;
- pulizia e rigenerazione cache Laravel;
- riavvio di `app`, `webserver` e `moodboard-worker`.

La generazione delle cache in `make optimize` usa `www-data`, lo stesso utente
dei processi PHP-FPM, e ripristina prima la proprietà di `storage` e
`bootstrap/cache`. Eseguire `optimize` o `view:cache` come root può creare file
che il processo web non riesce ad aggiornare, causando errori 500.
Per rigenerare manualmente le viste sul server:

```sh
docker compose exec -T app chown -R www-data:www-data storage bootstrap/cache
docker compose exec -T --user www-data app php artisan view:clear
docker compose exec -T --user www-data app php artisan view:cache
```

Comandi manuali equivalenti:

```sh
git pull
make deploy-update
```

Se cambi solo file statici in `public/images`, Blade o PHP, il comando resta sicuro: ricompila anche gli asset frontend per evitare differenze tra codice sorgente e `public/build`.

### Asset Admin Non Caricati

Se la pagina admin appare senza stile ma gli URL degli asset si aprono singolarmente, controlla prima la colonna `Status` nel tab Network del browser.

Se vedi `blocked:mixed-content`, la pagina è in HTTPS ma Laravel sta generando asset in HTTP. Sul server imposta in `app/.env`:

```dotenv
APP_URL=https://tuo-dominio.it
```

poi esegui:

```sh
make deploy-update
```

Se invece gli asset rispondono 404 o 500, di solito mancano o sono vecchi gli asset pubblicati da Filament/Livewire. Risolvi con:

```sh
make publish-assets
make optimize-clear
make optimize
```

Oppure usa direttamente il comando completo:

```sh
make deploy-update
```

Verifica anche che in produzione non esista `app/public/hot`:

```sh
rm -f app/public/hot
```

## Backup E Restore Database

Crea un dump SQL nella directory del progetto:

```sh
make backup-db
```

Ripristina un dump:

```sh
make restore-db file=backup-YYYYMMDD-HHMMSS.sql
```

## Note Operative

### Prima organizzazione SaaS

Le migrazioni creano l’organizzazione Fairytale Italy Weddings e le assegnano le
configurazioni, i template, i lead e i progetti esistenti. Il profilo aziendale si
modifica da **Setup → Configs → Company information**. Le altre impostazioni
importate, inclusi i valori predefiniti delle proposte legacy, sono nell’elenco
**Configs**. La firma predefinita viene salvata nello storage privato.

Il SuperAdmin può creare le schede azienda e modificare nome, sito, dati legali
e contatti da **Setup → Organizations**. La creazione della scheda non abilita
gli accessi all’azienda.

Ogni utente ha un’azienda di appartenenza. Il pannello la attiva al login e la
mostra nel footer. Il SuperAdmin può cambiare azienda per la durata della
sessione e il cambio viene registrato nei log. **Setup → Users** elenca gli
utenti dell’azienda attiva e assegna automaticamente a quell’azienda i nuovi
utenti. I record storici e gli account esistenti sono assegnati a Fairytale.
L’attivazione degli account su invito e la protezione dei file già pubblici
richiedono ancora interventi dedicati.

### Proposal Templates e proposte visuali

La nuova sezione **Setup → Proposal Templates** permette di creare, duplicare e
disattivare i modelli. Aprendo un modello si visualizzano le quattro pagine in
sequenza: i testi e le foto si modificano dai pulsanti a matita. Lo stesso
contenuto alimenta il PDF scaricabile. L'anteprima del modello usa dati di esempio;
gli importi delle proposte effettive continuano a provenire dal Budget composition.

Dopo le migrazioni, importare i due modelli iniziali con:

```sh
docker compose exec -T app php artisan proposal-templates:import-defaults
```

Il comando non modifica i lead e non sovrascrive modelli già importati. I testi di
partenza sono letti dai template correnti `proposal` e
`proposal-wedding-planning-service`. Questi ultimi rimangono utilizzati dal percorso
legacy; i nuovi modelli hanno invece contenuti indipendenti.

I lead senza alcun dato di proposta mostrano direttamente la creazione visuale:
la scelta del template deve essere confermata prima di salvare qualsiasi contenuto.
Testi, configurazioni immagini, invii, risposte e note già presenti mantengono
invece il percorso legacy e il download originale. Per una bozza non inviata,
**Switch to visual proposal editor** copia un modello conservando testi e foto già
personalizzati. La conversione è bloccata anche lato server per le proposte legacy
già inviate. **Use another template** sostituisce esplicitamente i contenuti della
proposta visuale; non cambia il budget. I servizi e le condizioni rimangono nei
campi del lead già esistenti, senza una seconda copia attiva degli stessi testi.

Condizioni e validità sono un unico blocco HTML, mostrato integralmente sia
nell'editor sia in anteprima/PDF. Per aggiornare modelli e proposte visuali creati
prima di questa gestione, eseguire `proposal-templates:normalize-conditions`
(anteporre `docker compose exec -T app php artisan`). Senza opzioni mostra soltanto
i conteggi; `--apply` salva prima i valori originali in
`storage/app/private/proposal-conditions-backups/`, poi mantiene solo il testo
stampato dal vecchio layout. Esclude sempre i lead legacy e non elabora nuovamente
i record già aggiornati. I nuovi testi personalizzati non vengono ripuliti.

Le due colonne Wedding planning service sono campi indipendenti. La sinistra usa
il campo servizio esistente del lead, la destra il layout visuale; non esiste una
copia completa aggiuntiva. Per i record visuali precedenti eseguire
`docker compose exec -T app php artisan proposal-templates:split-service --apply`:
salva gli originali in `storage/app/private/proposal-service-backups/` e mantiene
il punto di separazione precedentemente stampato. Esclude i lead legacy e non
ridivide i record già convertiti. Senza `--apply` mostra soltanto i conteggi.

Le variabili `[MONTH]` e `[YYYY]` usano la data dell'evento (prima quella del lead,
poi quella del progetto), con mese in inglese. In assenza di data, un periodo come
`September 2027` viene riconosciuto; altrimenti le variabili mancanti rimangono
visibili da completare. Sono disponibili anche `[REGION]`, `[VENUE]` e `[COUPLE]`.
I file sostituiti non vengono eliminati automaticamente, perché potrebbero essere
ancora utilizzati da altre proposte o modelli.

### Profilo aziendale e PDF appuntamenti

In **Setup → Configs → Company information** sono modificabili ragione sociale,
indirizzo, logo PNG/JPEG, email, telefono, WhatsApp, note di contatto e canali social
(nome e URL). Le note usano `[WHATSAPP]` per riportare automaticamente il numero
configurato. Le impostazioni sono salvate come record `company-*` nella tabella
`configs`, senza modificare i valori già esistenti come la firma dei contratti.

La sezione **PDF style** gestisce la palette (Olive & champagne, Dusty rose,
Coastal blue, Tuscan terracotta, Plum & lavender oppure colori personalizzati), l'header illustrato degli appuntamenti
e la frase introduttiva. I colori sono salvati centralmente e applicati a testi,
titoli, sfondi, separatori e contatti dei PDF appuntamenti. L'illustrazione iniziale
è in `public/images/pdf/events-header-watercolor.png`; il prompt di generazione è
in `resources/artwork/events-header-watercolor.prompt.txt`. Il seeder ne copia una
versione in `storage/app/public/configs` senza sostituire header già personalizzati.
I font Great Vibes, Cinzel e Halant sono incorporati dai file locali in
`public/fonts/pdf`, con le relative licenze; non dipendono dal caricamento di font
esterni durante il download del PDF. I PDF legacy delle proposte rimangono esclusi
da questa nuova grafica per preservare i documenti già inviati.

La risorsa Configs supporta i tipi **Text**, **Image**, **Color** e **Palette**.
Color usa un picker RGB esadecimale; Palette propone cinque schede con campioni
visivi, definiti una sola volta in `PdfPalettes`. Anche la tabella mostra i colori
al posto del JSON. I valori restano nella colonna `text`: un esadecimale per Color,
la palette con preset e ruoli colore per Palette. La migrazione converte soltanto
il tipo della configurazione `company-pdf-palette`, mantenendone intatti i valori.
Eventuali palette personalizzate preesistenti si possono conservare senza dover
scegliere uno dei nuovi preset.

Per inizializzare i valori esistenti e il logo già usato nelle proposte:

```sh
docker compose exec -T app php artisan db:seed --class=CompanyProfileSeeder --force
```

Il seeder è idempotente e non sovrascrive personalizzazioni. I due PDF del calendario
(evento singolo e programma consecutivo) leggono questi dati ad ogni download:
intestazione e contatti si ripetono sulle pagine, con collegamento WhatsApp e social.
I dati degli appuntamenti e le proposte/contratti esistenti non vengono modificati.

`CompanyProfile::forProject()` è il punto unico di risoluzione per i documenti:
attualmente usa il profilo globale; la futura associazione progetto–azienda e
l'isolamento dei dati richiederanno una modifica dedicata, senza dover distribuire
informazioni aziendali fisse nei template PDF. Le proposte mantengono per ora il
proprio branding, come previsto per la successiva integrazione dei social.

### Backup automatici (Spatie Laravel Backup 9)

Il backup comprende MySQL e gli allegati in `storage/app/public`. Codice, dipendenze,
cache e file `.env` sono esclusi. Conservare separatamente le configurazioni e
l'`APP_KEY`: il solo archivio non sostituisce queste informazioni per un ripristino completo.

In `.env` alla radice impostare `BACKUP_VOLUME_PATH` a una directory privata esterna
al checkout (in produzione `/home/crm/backups/automatic`). Ricostruire e ricreare
il servizio `app` dopo questa configurazione:

```sh
docker compose build app
docker compose up -d --no-deps app
docker compose exec -T app sh -c 'chown www-data:www-data /var/backups/aurily && chmod 700 /var/backups/aurily'
```

In `app/.env` impostare `BACKUP_ENABLED=true` e `BACKUP_NOTIFICATION_EMAIL` all'indirizzo
tecnico. Dopo ogni modifica della configurazione rigenerare la cache come utente
`www-data`. In sviluppo i backup programmati restano disabilitati per default.

Lo scheduler Laravel, da eseguire ogni minuto come `www-data`
(`docker compose exec -T --user www-data app php artisan schedule:run`), avvia backup alle 02:15, pulizia alle
03:15 e controllo alle 08:30 (Europe/Rome). Vengono inviate email solo in caso di
errore o backup non sano, inclusa un'età superiore a due giorni. Il controllo usa
lo stesso server: un guasto totale del server richiede un monitor esterno.

Conservazione: tutti gli archivi per 7 giorni, poi giornalieri per altri 7 giorni,
settimanali per 4 settimane e mensili per 3 mesi. La pulizia limita inoltre lo
spazio a circa 8 GB, mantenendo sempre l'ultimo archivio. Non modifica i vecchi
dump manuali esterni alla directory dedicata.

```sh
docker compose exec -T --user www-data app php artisan backup:run
docker compose exec -T --user www-data app php artisan backup:list
docker compose exec -T --user www-data app php artisan backup:monitor
```

Per il ripristino, verificare prima l'integrità ZIP, estrarre il dump `.sql.gz` e
provarlo in un database separato. Solo dopo la verifica, mettere l'applicazione in
manutenzione, conservare un backup dello stato corrente, importare il dump nel
database scelto e ripristinare gli allegati sotto `storage/app/public`, rispettando
i permessi di `www-data`. Il ripristino sovrascrive dati: non importare direttamente
in produzione per una prova.

`BACKUP_DISKS` accetta nomi di dischi Laravel separati da virgole. Per una copia
esterna configurare prima disco, credenziali e relativo adapter Flysystem, quindi
aggiungerlo anche alla lista. Il solo disco locale non protegge dalla perdita del
server. `BACKUP_ARCHIVE_PASSWORD` abilita la cifratura ZIP: custodire la password
separatamente e verificarla con un ripristino di prova.

Il disco dedicato `backups_s3` usa `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`,
`AWS_DEFAULT_REGION` e `AWS_BUCKET`. Per conservare entrambe le copie impostare
`BACKUP_DISKS=backups,backups_s3`, quindi rigenerare la cache come `www-data`.
Con `BACKUP_NAME=aurily` gli oggetti sono salvati direttamente sotto `aurily/`,
senza un secondo prefisso. Le credenziali IAM devono consentire lista del prefisso,
lettura, scrittura, cancellazione e annullamento degli upload multipart solo su
`aurily/*`. L'ACL `bucket-owner-full-control` è compatibile con i bucket che hanno
le ACL disabilitate e non concede accesso pubblico. Per bucket con cifratura SSE-KMS
servono anche le autorizzazioni sulla chiave KMS. Verificare prima il ciclo di
scrittura/lettura/cancellazione di un oggetto di prova, poi eseguire un backup
completo e confrontare l'hash dell'archivio scaricato con quello locale.
Monitoraggio e conservazione si applicano a entrambe le destinazioni; il disco S3
del backup non usa le impostazioni del disco generico `s3` dell'applicazione.

Il client MariaDB incluso nell'immagine usa TLS con il certificato autofirmato del
MySQL Docker. Per un database esterno con CA verificata adeguare
`BACKUP_MYSQL_OPTIONS`, rimuovendo `--skip-ssl-verify-server-cert` e configurando la CA.

- Il volume `db-store` contiene i dati MySQL. `make down` non lo cancella.
- `make destroy-volumes` cancella anche il database: usalo solo se vuoi perdere i dati locali.
- Il servizio `node` serve per sviluppo. In produzione è preferibile usare `make npm-build` e avviare con `make up-prod`.
- Se metti il progetto dietro reverse proxy HTTPS, imposta `APP_URL` con `https://...` e configura il proxy verso `http://127.0.0.1:8080`.
- Le credenziali database non vanno committate: `.env` e `app/.env` sono ignorati da Git.

## Design delle proposte venue

Nella scheda della venue, il tab **Proposal Design** permette di scegliere tra
tre foto orizzontali, due orizzontali grandi, quattro verticali in griglia 2×2
oppure due orizzontali e due verticali sfalsate. Trascinare le foto dalla galleria
nei riquadri dell'anteprima, oppure selezionare un riquadro e cliccare una foto.
Trascinando una foto in un riquadro già occupato le due foto vengono scambiate.
Ogni modifica viene salvata automaticamente e applicata ai successivi PDF della venue.
In ogni riquadro **Cover** (predefinito) riempie lo spazio con un ritaglio centrale;
**Fit** mostra la foto intera. Lo sfondo si sceglie con il radio sotto una foto o
trascinandola nella zona **Drop background here** dell'anteprima.

Layout, ID delle foto, modalità Fit/Cover e sfondo sono salvati nel campo JSON nullable
`suppliers.loc_proposal_design`. Le immagini originali e il loro ordine nella
fotogallery non cambiano. Le venue senza design salvato mantengono la disposizione
automatica. L'anteprima usa gli stessi riquadri e lo stesso adattamento delle foto
del PDF; note e importi specifici della coppia vengono aggiunti durante l'export.
