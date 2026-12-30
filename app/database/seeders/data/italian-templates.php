<?php

return [
    'mail-lead-questionnaire' => ['Invito al questionario', 'Il vostro questionario di matrimonio', <<<'HTML'
<p>Ciao {{ client_names }},</p>
<p>Per conoscere meglio voi e le vostre idee per il matrimonio, vi chiediamo di compilare il nostro questionario.</p>
<p><a href="{{ questionnaire_link }}">Aprite il questionario</a></p>
<p>A presto!</p>
HTML],
    'mail-lead-follow-up' => ['Follow-up della richiesta', 'La vostra richiesta per il matrimonio', <<<'HTML'
<p>Ciao {{ couple_names }},</p>
<p>Avete avuto modo di leggere le informazioni che vi abbiamo inviato? Siamo a disposizione per domande o per fissare un incontro e parlare del vostro matrimonio.</p>
<p>Un caro saluto,</p>
HTML],
    'mail-contratto' => ['Invio del contratto', 'Il vostro contratto di wedding planning', <<<'HTML'
<p>Ciao [NAME],</p>
<p>In allegato trovate il contratto relativo all’organizzazione del vostro matrimonio. Vi invitiamo a leggerlo e a rispondere a questa email per eventuali domande o per restituire la copia firmata.</p>
<p>Un caro saluto,<br>{{ company-display-name }}</p>
HTML],
    'mail-reminder-payment' => ['Promemoria di pagamento', 'Promemoria per il pagamento a {{ supplier_name }}', <<<'HTML'
<p>Ciao {{ couple_names }},</p>
<p>Vi ricordiamo che il pagamento a <strong>{{ supplier_name }}</strong> è previsto entro il <strong>{{ date }}</strong>.</p>
<p>Grazie!</p>
HTML],
    'mail-payment-received' => ['Conferma di pagamento', 'Pagamento registrato per {{ supplier_name }}', <<<'HTML'
<p>Ciao {{ couple_names }},</p>
<p>Abbiamo registrato il pagamento di <strong>{{ amount }}</strong> per {{ supplier_name }} in data {{ paid_date }}.</p>
<p>Causale: {{ reason }}</p>
<p><a href="{{ project_url }}">Aprite il portale</a> per consultare i pagamenti.</p>
HTML],
    'mail-rsvp-invitation' => ['Invito a confermare la partecipazione', 'Conferma di partecipazione al matrimonio di {{ couple_name }}', <<<'HTML'
<p>Ciao {{ guest_names }},</p>
<p>Siamo felici di condividere le informazioni sul matrimonio di {{ couple_name }}, il {{ event_date }} a {{ event_location }}.</p>
<p><a href="{{ website_link }}">Apri il sito del matrimonio</a></p>
<p>Ti chiediamo di rispondere entro il {{ rsvp_deadline_date }}.</p>
<p><a href="{{ rsvp_link }}">Conferma la partecipazione</a></p>
<p>Per domande, contatta {{ contact_name }} ({{ contact_email }}).</p>
HTML],
    'proposal' => ['Proposta', null, <<<'HTML'
<h1>Proposta</h1>
<h2>Condizioni</h2>
<p>Per procedere con la conferma:</p>
<ul>
    <li>Alla conferma del pacchetto di wedding planning è richiesto un primo acconto non rimborsabile di 2.000 euro.</li>
    <li>Il secondo acconto di 4.000 euro è dovuto 6 mesi prima del matrimonio.</li>
    <li>Il saldo è dovuto entro il giorno del matrimonio.</li>
    <li>Accettiamo pagamenti in contanti, tramite Wise o bonifico bancario.</li>
    <li>In caso di rinvio per Covid-19 o forza maggiore, gli acconti versati saranno utilizzati come credito per riprogrammare l’evento.</li>
    <li>Le spese di trasferta sono incluse per un massimo di 2 viaggi nella regione o presso la location designata, di norma per sopralluoghi, incontri con i fornitori e per il matrimonio. Ulteriori viaggi comportano spese aggiuntive.</li>
    <li>Durante gli eventi, vanno forniti pasti e acqua al wedding planner e ai suoi assistenti.</li>
</ul>
<h2>Validità dell’offerta</h2>
<p>L’offerta è valida per 30 giorni da oggi, fino al <strong>{{ proposal_valid_until }}</strong>. Dopo tale data potrebbe essere necessario un nuovo preventivo.</p>
<p><strong>In questa fase nessuna prenotazione è stata effettuata.</strong></p>
HTML],
    'proposal-wedding-planning-service' => ['Servizio di wedding planning', null, <<<'HTML'
<ul>
    <li>Consulenza e incontri durante la pianificazione.</li>
    <li>Definizione del budget stimato e ripartizione dei costi.</li>
    <li>Ricerca e coordinamento dei fornitori per l’evento.</li>
    <li>Organizzazione di sopralluoghi, incontri e degustazioni.</li>
    <li>Supporto per l’allestimento della cerimonia e del ricevimento.</li>
    <li>Preparazione del programma e condivisione con i fornitori.</li>
    <li>Verifica dei servizi e delle scadenze prima del matrimonio.</li>
    <li>Coordinamento e supervisione durante il matrimonio.</li>
</ul>
HTML],
];
