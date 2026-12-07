# Todo – Interessenten Aporta Stiftung

Abgeleitet aus dem Kundeninput (`.install/instructions.md`). Verweise auf den aktuellen
Code-Stand sind in Klammern angegeben, wo relevant.

Stack: Laravel 13 API + Vue 3 SPA (vue-router, pinia). Hauptansichten unter
`resources/js/app/views/applications/` (`Index.vue`, `Show.vue`, `Filter.vue`, `panels/`).

---

## 1. Anpassungen Filter & Suche

- [x] **Suche erweitern: auch Notizen + Personenanzahl durchsuchen**
      Erledigt in `app/Actions/Application/Get.php` (`applySearch`): numerische Suche
      matcht jetzt zusätzlich `total_persons`, und es wird über die `notes`-Relation
      im `body` gesucht (zusätzlich zu Referenznummer + Name/Ort des Hauptbewerbers).

- [x] **Kein Default-Filter**
      Erledigt: Das `onMounted`-Default (`status=opened` bei leerem Query) in
      `Filter.vue` entfernt. Frische Landung zeigt jetzt alle Bewerbungen (677 statt
      666). `useListQuery` + `GetApplications` filtern ohnehin nur auf gesetzte Werte.

- [x] **Statusfilter kombinieren (Mehrfachauswahl)**
      Erledigt. Status ist jetzt eine Mehrfachauswahl (analog zu Stadtkreis/Zimmer):
      - `Filter.vue`: `statusFilter` als `array`, `toggleStatus` fügt hinzu/entfernt,
        `:active` via `.includes()`. URL-Encoding kommagetrennt über `filterRef`.
      - `ApplicationController`: `status` als kommagetrennter String validiert und über
        neuen `splitStatuses()`-Helper auf gültige Enum-Werte gefiltert (bogus Werte
        werden verworfen).
      - `Get.php`: `whereIn('status', $statuses)` statt `where`.

- [x] **Filter Einkommen (Brackets)**
      Erledigt. Einkommen ist als Bracket (`IncomeBracket`-Enum, 12 geordnete
      Stufen) am Arbeitgeber des Bewerbers gespeichert. Filter als Von–Bis-Bereich
      über zwei Dropdowns, gematcht auf **nur den Hauptmieter** (Entscheid Kunde):
      - `IncomeBracket::slugsInRange()` löst die Von/Bis-Slugs über `sortOrder()`
        in die konkrete Slug-Menge auf.
      - `GetRequest`: `income_min`/`income_max` → `incomeBracketSlugs()`.
      - `Get.php`: `whereHas('mainApplicant.employer', whereIn(...))`.
      - `Filter.vue`: zwei `Select` (von/bis) aus `lookups.options('income_brackets')`.
      - Tests: Bereich, offene Grenze, „nur Hauptmieter" (Mitmieter ignoriert).

## 2. Darstellung

- [x] **Telefonnummer mit Abständen formatieren**
      Erledigt. Neuer `fmtPhone()` in `utils/format.js`: gruppiert in E.164
      gespeicherte CH-Nummern zu `+41 79 409 49 27`; Nicht-CH/unparsbare Werte
      werden unverändert angezeigt. Eingesetzt in der Anzeige von `ApplicantPanel`
      (mobile_phone) und `HousingPanel` (landlord_phone). Edit-Felder bleiben auf
      dem rohen Wert (Backend-Normalizer macht beim Speichern wieder E.164).

## 3. Listenansicht & Multiedit

Aufgeteilt in zwei Teile (Entscheid): Teil A = Bulk-Bar + In-Place-Aktionen,
Teil B = Resultatansicht/Browse. Die Auswahl (angehakte Zeilen) ist die
gemeinsame Basis für die Bulk-Aktionen (Abwählen, Öffnen, Export, Löschen bzw.
Wiederherstellen in der „Gelöscht"-Ansicht).

**Stand:** Bulk-Bar, Auswahl-Modell, Löschen, Wiederherstellen und
Resultatansicht/Browse erledigt. Offen nur noch **Export** (§4).

**Auswahl-Modell (Entscheid):** Sammelaktionen sind **filter-gebunden** — es
gibt kein globales „alle 677 auswählen". Ablauf:
- Bulk-Bar erscheint **nur wenn ein Filter ODER eine Suche aktiv ist**
  (sonst ausgeblendet, ggf. Hinweis „Filter setzen").
- Checkboxen sind **Opt-in innerhalb des Filters**: Bar zeigt „5 von 213
  ausgewählt".
- Auswahl **bleibt über Seitenwechsel bestehen** (5 von 213 geht über Seiten),
  wird aber **bei Filter-/Suchwechsel geleert** (Scope geändert).
- „Alle auswählen" = **select-all-matching**: keine 213 IDs zum Client; ein
  Flag trägt den aktuellen Filter. Backend-Endpoints akzeptieren
  `{ ids }` ODER `{ filters, exclude: [ids] }`, serverseitig aufgelöst
  (Filter-Parsing aus `GetRequest`/`Get.php` wiederverwenden).

### Teil A – Bulk-Bar + Aktionen

- [x] **Listenansicht mit Checkbox-Multiedit erweitern**
      Erledigt. In `Index.vue` Auswahl-Checkboxen pro Zeile + „Seite auswählen"
      (`RowCheckbox`), schwebende `BulkActionBar` (Abwählen/Öffnen/Export/Löschen,
      kanonische `Button`-Komponente mit On-Dark-Varianten).
  - [x] Auswahl seitenübergreifend halten; bei Filter-/Suchwechsel leeren.
  - [x] Bar (und Checkbox-Spalte) nur bei aktivem Filter/Suche zeigen; Zähler
        „X von N".
  - [x] „Alle N auswählen" (select-all-matching) inkl. Ausnahmen (`exclude`).
  - [x] **Aktion: Alle (ausgewählten) löschen**
        Erledigt. `POST applications/bulk-delete` (`ApplicationBulkController`),
        Payload `{ ids }` ODER Filter-Parameter (+`exclude`) für all-matching.
        `Application\BulkDelete` löst die IDs über das geteilte
        `BuildsApplicationListQuery`-Trait auf (gleiche Logik wie die Liste),
        löscht je Zeile via `Application\Delete` (Soft-Delete, Aktivitätslog).
        Filter-Parsing in Request-Trait `ParsesApplicationFilters` (geteilt mit
        `GetRequest`). Request lehnt „weder ids noch Filter" ab (422). Frontend:
        ConfirmDialog mit echter Anzahl → API → Auswahl leeren → Liste neu laden.
        Tests: `BulkDeleteEndpointTest` (ids, all-matching, exclude, Guard, schon
        gelöscht, Auth).
  - [x] **Aktion: Alle (ausgewählten) wiederherstellen**
        Erledigt. `POST applications/bulk-restore` (gleicher Controller). Nur in
        der „Gelöscht"-Ansicht (`status=deleted`): die Bar tauscht Löschen gegen
        Wiederherstellen (nicht-destruktiv, kein ConfirmDialog). `Application\
        BulkRestore` spiegelt BulkDelete; IDs-Pfad scoped `onlyTrashed()`, Filter-
        Pfad über `trashed` im geteilten Query-Trait. Shared Request-Basis
        `BulkSelectionRequest` (Delete/Restore erben nur die Fehlermeldung).
        Tests: `BulkRestoreEndpointTest` (ids, all-matching, exclude, Guard, nicht-
        gelöscht übersprungen, Auth).
  - [x] **Aktion: Alle (ausgewählten) exportieren**
        Erledigt (synchroner Download, siehe §4). `POST applications/bulk-export`
        (`ApplicationBulkController@export`) löst die Auswahl wie die anderen
        Bulk-Aktionen auf, rendert das PDF und streamt es zurück; Frontend
        `bulkExport()` löst den Browser-Download aus.

### Teil B – Resultatansicht / Browse (Folge-Task)

- [x] **Resultatansicht: angehakte Bewerbungen durchblättern**
      Erledigt. „Öffnen" in der Bulk-Bar löst die Auswahl serverseitig in die
      **geordnete ID-Liste** auf (`POST applications/bulk-resolve` →
      `Application\ResolveIds`, gleiche Reihenfolge wie die Liste über
      `applyListOrder` im Query-Trait; ungescopt = leer), öffnet die erste
      Bewerbung im Detail. Tests: `BulkResolveEndpointTest` (Reihenfolge,
      all-matching, exclude, trashed, leere Auswahl, Auth).
  - [x] Auswahl bleibt über die Navigation bestehen — **Pinia-`browse`-Store**
        (`start/clear/position/prevId/nextId`, hält nur IDs, In-Session). Einzel-
        Öffnen einer Zeile leert den Browse-Set.
  - [x] Prev/Next-UI in eigener Komponente `Browse.vue`, zentriert im
        `Show.vue`-Header (geteilter `pagination/Button`, Position „3 / 12",
        Grenzen via disabled). `Show.vue` lädt bei `:id`-Wechsel neu (watch, da
        Komponente wiederverwendet wird).
  - PDF-Export der Resultate: siehe §4 (eigener Async-Flow, nutzt dieselbe
    Auswahl-Auflösung).

## 4. Export

**Stand PDF-Export:** **Funktioniert end-to-end als synchroner Download**
(Entscheid Kunde 15.06.: einfacher als der Async-Flow, der die UI stark
verkompliziert). Rendering-Pipeline (`Application\Pdf\Generate` + `Present` +
`Assets` + Blade-Views `pdf.applications`/`_application`/`_styles`/`footer`),
Endpoint `POST applications/bulk-export` (capped) und Frontend-Anbindung sind
erledigt; CLI `app:export-pdf` zum lokalen Prüfen vorhanden.

**Async-Flow entfernt:** Der ursprünglich geplante Async-Weg (Queue-Job
`GeneratePdf` + Tabelle `application_exports`) wurde wieder **entfernt** — die
Code-Artefakte sind gelöscht. Begründung und Referenz-Design für eine spätere
Ausbaustufe (falls der Cap `aporta.exports.max_sync` je stört) stehen im Anhang
am Ende dieser Datei. Die Spatie/Browsershot/Sidecar-Infrastruktur bleibt (der
synchrone Export nutzt sie via `->onLambda()` in Prod).

- [x] **PDF-Export (kompletter Datensatz, 1..n Bewerbungen) — SYNCHRON umgesetzt**
      Erledigt als synchroner Download (Entscheid 15.06., s. „Stand" oben):
  - **Rendering** `Application\Pdf\Generate` (`build()` teilt View/Format/Margins/
    Footer zwischen Disk-Save und Download), `Present` (Model → Anzeige-Array),
    `Assets::fonts()` (base64), Blade `pdf.applications` + `_application` +
    `_styles` + `footer`. `->onLambda()` nur in Prod.
  - **Endpoint** `POST applications/bulk-export` (`ExportRequest`,
    `ApplicationBulkController@export`): Auswahl wie die übrigen Bulk-Aktionen
    auflösen (gescopt, in Listen-Reihenfolge), Cap `aporta.exports.max_sync`
    (Default 100) → sonst 422; leere Auswahl → 422; PDF streamen.
  - **Frontend** `bulkExport()` in `Index.vue` (Blob-Download + Dateiname aus
    `Content-Disposition`; 422-Meldung aus dem Blob lesen). Axios-Interceptor
    überlässt Blob-Fehler dem Aufrufer. API `bulkExport` (`responseType: blob`).
  - **CLI** `app:export-pdf` für lokales Prüfen; **Tests**
    `BulkExportEndpointTest` (ids, all-matching, Cap, leer, ungescopt, Auth).

      Datenumfang = voller Detail-Datensatz wie im `Show`-Action-Eager-Load
      (Haupt-/Mitmieter inkl. Arbeitgeber + aktuelle Wohnsituation, Kinder,
      Wohnungswunsch, Haushalt, Notizen, Status-Verlauf). Auswahl-Auflösung
      wiederverwendet wie bei Bulk-Löschen (`BuildsApplicationListQuery` +
      `ParsesApplicationFilters`).

  - [x] **Setup: Spatie Laravel PDF + Browsershot/Sidecar**
        Erledigt. `spatie/laravel-pdf`, `hammerstone/sidecar`,
        `wnx/sidecar-browsershot` installiert; `puppeteer` als Dev-Dependency
        (lokales Rendering). `config/sidecar.php` + `config/sidecar-browsershot.php`
        publiziert, `BrowsershotFunction` in `config/sidecar.php` registriert.
        Lokaler Browsershot-Render verifiziert. **Cron-taugliches Worker-Modell:**
        Scheduler in `routes/console.php` startet jede Minute einen kurzlebigen
        `queue:work --stop-when-empty` (kein Daemon — passend zur Crontab-only-
        Prod). **AWS/Sidecar end-to-end verifiziert:** Lambda deployed
        (`sidecar:deploy --activate`) und rendert ein echtes PDF (~4.3s Cold-Start).
        AWS-Einrichtung dokumentiert in `.install/sidecar-aws-runbook.md`
        (inkl. zwingender Execution-Role — wird *nicht* automatisch angelegt).
        Prod-Deploy mit `APP_ENV=production` erzeugt eine separate Prod-Funktion.
        **Lokal (Herd/Valet):** PHP-FPM hat nvm nicht im PATH → Browsershot
        findet `node`/`npm` nicht (Exit 127). In `.env` daher
        `LARAVEL_PDF_NODE_BINARY` + `LARAVEL_PDF_NPM_BINARY` auf die absoluten
        nvm-Pfade setzen (`which node`/`which npm`), dann `php artisan
        config:clear`. Nur Dev — in Prod rendert `->onLambda()`.
      **OFFEN/Klärung Kunde:** PDF-Layout/Branding (Logo, Schrift, Reihenfolge
      der Felder).

- [ ] **Excel-Export (Datensätze)**
      Mehrere Datensätze als Excel exportieren.
  - [ ] **OFFEN/Klärung: Welche Felder sollen exportiert werden?**

## 5. Copy to Clipboard

- [ ] **Felder in die Zwischenablage kopieren**
  - [ ] **OFFEN/Klärung: Welche Felder werden kopiert?** (Definition durch Kunde)

## 6. Automatisierung / Lifecycle

- [x] **Automatisches Archivieren**
      Erledigt. Regel: Stichtag + 6 Monate + 3 Monate Kulanz → automatisch
      archivieren (= 9 Monate). Stichtag ist `extended_at` wenn gesetzt (eine
      Verlängerung setzt die Uhr neu), sonst `opened_at`. Nur `Opened`/`Extended`
      sind Kandidaten; `Archived`/`Knif` terminal. Action `Application\ArchiveStale`
      (gefilterte Query + `whereRaw('COALESCE(extended_at, opened_at) <= ?')`),
      Transition via `Status\Transition` → schreibt `StatusEvent` (Actor null =
      System, Reason „Automatisch archiviert (Frist abgelaufen)") und stempelt
      `archived_at`. Command `app:archive-stale`, täglich 03:00 (`routes/console.php`).
      Frist konfigurierbar über `aporta.lifecycle.archive_after_months` (Default 9).

- [x] **Automatisches Löschen**
      Erledigt. Frist = **3 Monate** nach `archived_at` (Entscheid Kunde). Löschen
      = **Soft-Delete** (wie Bulk-Delete → „Gelöscht"-Ansicht, wiederherstellbar),
      kein forceDelete. Action `Application\DeleteArchived` (Status `Archived` +
      `archived_at` gesetzt + älter als Frist → `Application\Delete`); Zeilen ohne
      `archived_at` werden übersprungen (keine berechenbare Frist). Command
      `app:delete-archived`, täglich 03:10 (läuft nach dem Archivieren, damit frisch
      archivierte erst nach ihrer eigenen 3-Monats-Frist gelöscht werden). Frist
      konfigurierbar über `aporta.lifecycle.delete_after_months` (Default 3).
      Tests: `LifecycleAutomationTest` (Archiv-Frist, extended_at-Stichtag, terminale
      Status, System-StatusEvent, Lösch-Frist, ohne archived_at, offene unangetastet).

- [x] **Lifecycle in Prod eingeschaltet (03.12.2026)**
      OK Kundin 19.11.2026 („Punkt 5 … passt so"). Vorschau 03.12.: 45 → archivieren,
      1285 → Gelöscht. DB-Backup vorher, Crontab umgestellt auf `schedule:run` (alte
      `queue:work`-Zeile entfernt, Backup `~/crontab-backup-2026-12-03.txt`). App läuft
      in UTC → Läufe um 04:00/04:10 Schweizer Zeit (Winter). **Am 04.12. prüfen:**
      `app:lifecycle-preview` = 0 / 0.

      Historie:
      Archivieren + Löschen sind gebaut, liefen in Prod aber **nie**: der Prod-Crontab
      ruft `queue:work` direkt auf statt `schedule:run` (Queue/E-Mails laufen also,
      die Nacht-Jobs nicht). Der erste Lauf holt den ganzen Rückstand auf einmal nach.
      - Vorschau (read-only): `php artisan app:lifecycle-preview [--list]
        [--csv=$HOME/lifecycle-export]` → Zahlen bzw. `archivieren.csv` /
        `loeschen.csv` (Excel: UTF-8-BOM, Semikolon). CSV ausserhalb `~/www`
        schreiben, nach Gebrauch löschen (Personendaten).
      - Prod 06.11.2026: 2965 aktiv, **42** würden archiviert (alle Verlängert),
        **1282** Archivierte → Gelöscht (wegen `archived_at` = Juli aus der
        Datenübernahme).
      - Mail an Corinna (Kundin) mit Zahlen + `archivieren.csv` / `loeschen.csv`
        (06.11.2026), am 17.11.2026 nochmals nachgefragt. **Wartet auf Einverständnis
        + Startdatum.** Vor dem Einschalten Vorschau nochmals laufen lassen.
      - Danach Crontab-Zeile für Interessenten ersetzen durch
        `* * * * * cd /home/wibicuke/www/interessenten.aporta-stiftung.ch &&
        /usr/local/php83/bin/php artisan schedule:run >> storage/logs/scheduler.log 2>&1`
        (startet auch den Queue-Worker).

- [x] **Verlängerung per E-Mail (Link auf Anfrage + Self-Service)**
      Erledigt (Interessenten-Teil; Formular-Teil auf der Website, Branch
      `feature/renewal-reminders` in beiden Repos). Entscheide Kunde: **keine
      automatischen Erinnerungen** (Team-Entscheid 11/2026: sonst bleiben Leute in der
      Wartedatei, die gar nicht aktiv suchen). Meldet sich jemand per Mail oder Telefon,
      sendet das Büro den Link aus dem Dashboard. Nur an die **Hauptperson**, Löschen =
      **endgültig** (forceDelete), beim Aktualisieren ist **alles ausser der E-Mail** der
      Hauptperson änderbar (Schutz vor Tippfehlern, sonst kommen keine Mails mehr an).
      3 Monate Kulanz nach Ablauf bleiben.
      - Dashboard: Panel „Verlängerung" (Gültig bis, Link gesendet am, Button
        „Verlängerungslink senden" mit Bestätigung) → `POST
        /api/dashboard/applications/{id}/renewal-link` → Action
        `Application\SendRenewalLink`, Job `SendRenewalLink`, Mail `RenewalLink`.
        Stempel `renewal_link_sent_at` (Activity-Log hält fest, wer); wird bei jeder
        Änderung von `extended_at` geleert (`Application::booted`). Mehrfach sendbar.
      - Links: Token `{id}.{zyklus}.{hmac}` (`Support\RenewalToken`), Zyklus = Stichtag.
        Gültig solange Eröffnet/Verlängert/Archiviert und nicht gelöscht; nach Bestätigen/
        Aktualisieren automatisch verbraucht (neuer Stichtag).
      - Landingpages `/verlaengerung/{token}/bestaetigen|loeschen`: GET zeigt nur an,
        die Aktion läuft erst per POST-Button (Mail-Scanner öffnen Links).
      - Bestätigen/Aktualisieren → `Application\Renew`: Status Verlängert,
        `extended_at = now`, StatusEvent ohne Actor mit Grund („Vom Interessenten per
        E-Mail bestätigt" / „… aktualisiert"), Bestätigungsmail.
      - Löschen → `Application\Erase`: forceDelete + Activity-Log-Einträge des ganzen
        Aggregats (enthalten Personendaten), Bestätigungsmail (ohne Referenznummer).
      - API für die Website (Intake-Key + Token): `GET/PUT /api/v1/renewals/{token}`
        (Payload im Intake-Format, `Application\RenewalPayload`).
      - Texte (Eingangsbestätigung, Formular-Hinweis): „melden Sie sich per E-Mail oder
        telefonisch, Sie erhalten dann einen Link".
      - Tests: `RenewalTest`.
      - **Auch archivierte Bewerbungen** können den Link erhalten (Entscheid Kunde
        11/2026): Bestätigen/Aktualisieren setzt sie wieder auf Verlängert. Kein Link bei
        KNIF oder gelöschten Bewerbungen (`Application::isRenewable`).
      - **Rückmeldung Kunde 17.11.2026, umgesetzt** (beide Repos auf master):
        Link-Mail mit Text der Kundin und **einem** Link auf die Landingpage
        (dort Bestätigen = primär, Aktualisieren = outline, Löschen als Textlink).
        **Referenznummer für Bewerbende überall ausgeblendet** (Mails, Landingpages,
        Formular), damit sie nicht als Wartelisten-Position verstanden wird; nur
        noch im Dashboard und im internen Eingangs-Mail. Gemeinsame Signatur
        (`mail/partials/signature`) mit Telefon + Website in allen Bewerbenden-Mails.
      - Alle Texte des Ablaufs an Corinna geschickt (19.11.2026) für das **finale OK
        des Teams**. Noch nicht in Prod deployt.
      - Rückmeldung Kunde 20.11.2026: Löschen, Bestätigungsmail weg, E-Mail änderbar
        (umgesetzt in `ad14a99` / Website `b7d4741`). Nach Rückfrage **zurückgenommen**
        (Kundin 24.11.2026: Bestätigungsmail bleibt, „in Ruhe nachlesen"; Löschen darf
        bleiben; E-Mail bleibt gesperrt). Übrig bleibt nur: Wiederholung auf der
        Landingpage gestrichen.
      - Textkorrekturen Kundin 24.11.2026 (umgesetzt 25.11., `ea746ee`): Löschseite
        „Alle Ihre Angaben werden somit endgültig gelöscht." (Satz „Das kann nicht
        rückgängig gemacht werden." gestrichen, Lesart ihres Vermerks „löschen");
        Löschbestätigungsmail ohne „erneut bei uns bewerben". Texte erneut als
        `aporta-verlaengerung-texte.txt` zusammengestellt; Kundin prüft mit dem
        Bewirtschaftungsteam.
      - **OK des Teams 03.12.2026, in Prod deployt (03.12.2026)** — beide Repos,
        End-to-End mit eigenem Eintrag getestet (Aktualisieren, Bestätigen,
        abgelaufener Link).

## 7. Zimmer-/Wohnungsgrösse

- [x] **Zimmerzuteilung: Anzahl Personen ± 1**
      Erledigt (Backend; Statamic-Teil delegiert). Die Zimmer sind **keine freie
      Auswahl** mehr, sondern ein **abgeleiteter Bereich** aus der Personenzahl:
      `rooms = {Personen−1, Personen, Personen+1} ∩ ganze Zimmer 2–6`
      (1 → [2], 3 → [2,3,4], 5 → [4,5,6]). Regel zentral in
      `Room::rangeForPersons()`; Materialisierung via `Housing\SyncRooms`.
  - [x] Muss **vor der Datenübergabe** erfolgen.
        Das Backend leitet die Zimmer **bei der Aufnahme** aus `total_persons` ab
        und **rechnet sie bei jeder Änderung der Haushaltsgrösse neu** (Store +
        Update), sodass sie nie driften. Das Formular sendet **kein** `rooms`-Feld
        mehr (wird ignoriert). Contract in `docs/Statamic-Integration.md`
        §2.2/§3.4/§4.1/§5.2 aktualisiert (für Delegation des Statamic-Teils).
  - [x] **1/2-Zimmer-Schritte fallen weg** (nur ganze Zimmer).
        `Room`-Enum auf `rooms_2_0..rooms_6_0` reduziert (Halbschritte entfernt,
        `rooms_6_0` ergänzt). `rooms` aus der Eingabe-Validierung entfernt (abgeleitet,
        nicht gesendet). Im Backoffice **read-only** (`HousingWishPanel`, Hinweis
        „automatisch aus der Personenzahl"). Filter/PDF/Resources übernehmen die
        Enum-Werte automatisch (Pivot bleibt). **Migration**
        `…collapse_application_rooms_to_whole` rechnet alle 677 Bestands-Bewerbungen
        auf den abgeleiteten Bereich um. Domain-Model §2.5/§3.9/§4.3 angepasst.

## 8. Design

- [x] **Logogrösse prüfen** (ggf. anpassen)
      Erledigt. Logo `h-36` → `h-48`, Header-Padding `py-30` → `py-20`
      (`components/ui/layout/Header.vue`).
- [x] **Rot anpassen** auf den Jam'on-Farbwert (CSS-Variable / Tailwind-Farbe;
      vgl. `text-red` in `Index.vue`)
- [x] **Benutzer-Formular: Button anpassen** (`views/users/`)
      Erledigt. Der „Abbrechen"-Button in `Form.vue` nutzte als einziger
      `variant="outline"`; auf `variant="ghost"` umgestellt, analog zu allen
      anderen „Abbrechen"-Buttons (`Editable.vue`, `NotesPanel.vue`).

---

## Offene Punkte / Rückfragen an Kunde

- Excel-Export: Welche Felder?
- Copy to Clipboard: Welche Felder?
- [x] Lifecycle in Prod eingeschaltet (03.12.2026, §6).
- [x] Verlängerung: OK des Teams 03.12.2026, beide Repos in Prod deployt (03.12.2026).
  (Gesuchsformulare: online seit 24.11., 48h-Fenster.)
- [x] Anmeldeformular: Frage nach dem **Auto** umgesetzt und deployt (03.12.2026; Felder
  `has_car`, `car_count`, `needs_parking`, Panel + PDF). Bestehende Bewerbungen bleiben
  ohne Angabe, bis sie beim Verlängern aktualisiert werden. Rückmeldung an Corinna/Laura.
- [x] Anmeldeformular (Website): **Zugangscodes wieder einmalig** (07.12.2026, Website
  `e69c888`). Seit der Backend-Migration (`6d02a18`) wurde der Code aus
  `storage/app/key.json` nie als benutzt markiert → weitergeleitete Codes gingen
  beliebig oft. Jetzt verbraucht der erste gültige Submit den Code (`FormKeys`,
  Dateilock); Master-Passwort und Public-Modus unverändert. Nachträglich die 14 von der
  Kundin gemeldeten, bereits benutzten Codes in Prod gesperrt mit
  `php artisan form-keys:mark-used <datei> [--dry-run]` (Website `7bed81f`; ein
  Passwort pro Zeile, Datei ausserhalb des Webroots ablegen und danach löschen).
  Backup: `storage/app/key.json.bak-20261207-140410` (kann nach ein paar Tagen weg).

### Setup Prod: Crontab (zwingend für Queue + Lifecycle)

> **Stand 03.12.2026: Crontab auf `schedule:run` umgestellt (s. §6).** Früherer
> **Ist-Zustand Prod (06.11.2026):** Hostpoint, `wibicuke@s128`, App unter
> `/home/wibicuke/www/interessenten.aporta-stiftung.ch`. CLI-Default ist PHP 8.2 →
> immer `/usr/local/php83/bin/php` verwenden. Der Crontab ruft aktuell nur
> `queue:work --stop-when-empty` auf, **nicht** `schedule:run` → Lifecycle läuft
> nicht (siehe §6 „Lifecycle in Prod einschalten"). Deploy: SSH, `git pull`,
> `php artisan migrate --force`, `optimize:clear`.

Prod hat **keinen dauerhaften Worker-Prozess**. Der gesamte Scheduler
(`routes/console.php`) hängt an **einem** Crontab-Eintrag, der jede Minute
`schedule:run` aufruft:

```
* * * * * cd /pfad/zur/app && php artisan schedule:run >> /dev/null 2>&1
```

Damit laufen automatisch:
- `queue:work --stop-when-empty` (jede Minute, kurzlebiger Worker — leert die
  DB-Queue und beendet sich; u.a. `NotifyNewApplication`, PDF-Rendering).
- `app:archive-stale` — täglich **03:00**, Auto-Archivieren (9 Mt.).
- `app:delete-archived` — täglich **03:10**, Auto-Löschen (Soft-Delete, 3 Mt.
  nach `archived_at`; läuft 10 Min. nach dem Archivieren, damit frisch
  Archivierte erst nach ihrer eigenen Frist gelöscht werden).

Ohne diesen Crontab-Eintrag läuft **weder** die Queue **noch** die
Lifecycle-Automatisierung. Der Cron-Prozess braucht dieselbe Umgebung wie der
Web-Prozess (inkl. AWS-Credentials für `->onLambda()`-PDF-Rendering).

---

## Anhang: Async-PDF-Export (verworfen, Referenz-Design)

Der PDF-Export war ursprünglich als **asynchroner Flow** geplant (Queue-Job +
Tracking-Tabelle + Polling + globaler Store + Toast). Umgesetzt wurde stattdessen
ein **synchroner Download** (siehe §4), weil die Async-Maschinerie die UI für den
Normalfall (eine Handvoll angehakter Zeilen) stark verkompliziert hätte.

**Entfernt** (2026-06-15, Code gelöscht):

- `app/Jobs/GeneratePdf.php` — Queue-Job (Auflösung → `Show::loadMany()` →
  `Pdf\Generate` → Disk-Save → Status-Update; `tries`/`backoff`/`failed()`).
- Tabelle `application_exports` (Migration) + Model `ApplicationExport` +
  Enum `ExportStatus` + Factory + Unit-Test.
- Test `GeneratePdfTest`.
- Config-Keys `aporta.exports.disk` / `aporta.exports.ttl_hours`.

**Bleibt bestehen** (auch vom synchronen Export genutzt): die Rendering-Pipeline
(`Application\Pdf\Generate`/`Present`/`Assets`, Blade-Views), `Show::loadMany()` +
`Show::relations()` + `attachPreferenceSlugs()`, die Spatie/Browsershot/Sidecar-
Infrastruktur (Prod-Rendering via `->onLambda()`) und der kurzlebige
`queue:work`-Scheduler (weiterhin für `NotifyNewApplication` nötig).

**Wann reaktivieren:** Falls eine sehr grosse Auswahl (über dem Cap
`aporta.exports.max_sync`, Default 100) synchron zu langsam wird / Timeouts
verursacht. Dann den `Exportieren`-Button auf einen Async-Flow umstellen:

1. Tracking-Tabelle/Model/Enum wieder anlegen (war: `status`, `disk`, `path`,
   `application_count`, `failure_reason`, `expires_at`, `user_id`).
2. Queue-Job, der die Auswahl auflöst, rendert und per `Pdf\Generate::execute()`
   auf einen Disk speichert + Status setzt.
3. Endpoints: `POST bulk-export` (Auftrag anlegen, Job dispatchen, `export_id`
   202 zurück), `GET exports/{export}` (Status-Polling), `GET
   exports/{export}/download` (signiert/temporär).
4. Cleanup-Command (Scheduled): abgelaufene Dateien/Einträge nach ~24h
   (`expires_at`) entfernen.
5. Frontend: app-weiter Export-Store (Polling unabhängig von der Ansicht),
   `bulkExport()` startet den Lauf und übergibt die `export_id` an den Store,
   globales UI-Feedback (Ladehinweis → Toast mit Download-Link bzw. Fehler).
