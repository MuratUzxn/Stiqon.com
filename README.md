# Stiqon.com

Onlineshop für Werbemittel – von Sticker und Visitenkarte über Plakat und Kalender bis Roll-up, T-Shirt und Tasse – auf WordPress und WooCommerce, im Aufbau.

Dieses Repository enthält, was den Shop von einer Standard-Installation unterscheidet:

| Verzeichnis | Inhalt |
|---|---|
| `wp-content/themes/stiqon` | das Theme: Aussehen aller Seiten, Vorlagen für die Shop-Seiten |
| `wp-content/plugins/stiqon-shop` | das Plugin „Stiqon Shop-Funktionen“: gezeichnete Produktansichten, Motiv-Vorschau und weitere Funktionen |
| `tools/dev` | Skripte, die eine lokale WordPress-Umgebung aufbauen |
| `tools/brand` | Logo-Original und das Skript, das daraus die Logo-Dateien des Themes erzeugt |
| `tools/release` | das Skript, das die Installationspakete für Theme und Plugin baut |
| `docs` | Anleitungen für den Betrieb: Installation, Eröffnung |
| `tests` | Browser-Tests (`e2e`), Unit-Tests des Plugins (`php`), Prüfungen in der Installation (`integration`) |

WordPress selbst, WooCommerce, Germanized, Mollie und Two Factor gehören nicht ins Repository. Welche Versionen
verwendet und getestet werden, steht in `tools/dev/versions.env`.

Die frühere Fassung des Shops als eigene Laravel-Anwendung liegt in der Git-Historie (bis Commit
`3cde78a`).

## Entwicklung

Voraussetzungen: PHP ≥ 8.1 mit `mysqli`, ein laufender MariaDB- oder MySQL-Server, Node.js 22,
Composer, `curl`, `unzip` sowie Bash ≥ 4.4 und die GNU-Werkzeuge `sha256sum`, `sha512sum` und
`sed` (unter Linux vorhanden; auf macOS über Homebrew: `bash`, `coreutils`, `gnu-sed`).

```bash
npm ci
```

```bash
npm run build
```

```bash
tools/dev/setup-wordpress.sh
```

```bash
tools/dev/serve.sh
```

Das Einrichtungsskript baut unter `~/.stiqon-wp` (als root: `/srv/stiqon-wp`) eine vollständige
Installation auf: WordPress, WooCommerce, Germanized, Mollie und Two Factor in den festgelegten Versionen, auf Deutsch,
mit Theme und Plugin aus diesem Repository als Verknüpfung. Der Shop läuft danach unter
`http://127.0.0.1:8200`. Benutzer und Passwort der lokalen Verwaltung stehen in
`sites/dev.env` neben der Installation – nie im Repository.

Gut zu wissen:

- WordPress, WooCommerce, Germanized, Mollie, Two Factor und WP-CLI kommen von festen Adressen und werden gegen die
  Prüfsummen in `tools/dev/versions.env` geprüft; ein Paket, das nicht passt, wird gelöscht und
  abgelehnt. Nicht festlegbar sind die Sprachpakete: Sie werden ohne neue Versionsnummer
  überarbeitet.
- WP-CLI läuft nie als root. Wo das Skript als root gestartet wird (Container), legt es dafür den
  Benutzer `wpdev` an. Ihm gehören nur die Installationen selbst; die Datei mit Adresse und
  Passwörtern (`sites/<name>.env`) und die heruntergeladenen Pakete gehören root, und die Skripte
  lesen die Datei als Daten ein, statt sie auszuführen.
- Ein zweiter Aufruf ohne `--fresh` behält Inhalte und Passwörter, bringt WordPress und Plugins auf
  die festgelegten Versionen und setzt Adresse, Sprache, Theme und die Grundeinstellungen des
  Shops erneut.
- Die lokale Installation ruft nichts von außen ab (`WP_HTTP_BLOCK_EXTERNAL`) und aktualisiert
  sich nicht selbst.
- Datum und Uhrzeit stellt das Skript auf die deutschen Formate („30. November 2026“, „14:30“).
  Eine Installation im Browser übernimmt sie aus der gewählten Sprache; die von der Kommandozeile
  lässt WordPress' englische Vorgaben stehen, und die Bestellbestätigung nannte ihr Datum als
  „November 30, 2026“. Auf dem echten Shop stehen sie unter Einstellungen › Allgemein.
- Sie verschickt auch keine E-Mails: Was WordPress senden würde, liegt als je eine JSON-Datei in
  `sites/<name>.mails` neben der Installation (`tools/dev/mu-plugins/stiqon-dev-mail.php`). Dort
  lesen die Tests – und wer sehen will, was eine Kundin bekäme.
- `tools/dev/shop-settings.php` richtet den Shop zum Kaufen ein: Lieferung innerhalb Deutschlands
  zu einem Preis, Vorkasse, Kundenkonto auf Wunsch, die klassischen Seiten für Warenkorb und
  Kasse, Rechtsseiten. Beträge, Bankverbindung, Adresse und Rechtstexte darin sind Beispiele und
  als solche beschriftet. Auf dem echten Shop sind das Einstellungen des Inhabers.
- `tools/dev/wp.sh` führt WP-CLI in der lokalen Installation aus, zum Beispiel
  `tools/dev/wp.sh plugin list`.
- Nach Änderungen an Styles oder Skripten: `npm run build` (oder `npm run watch`).
- Datenbank: Ohne weitere Angaben meldet sich das Skript als `root` über den lokalen Socket an –
  das funktioniert, wenn es selbst als root läuft (üblich in Containern unter Debian/Ubuntu).
  Sonst den Zugang angeben: `STIQON_DB_HOST`, `STIQON_DB_ADMIN_USER`, `STIQON_DB_ADMIN_PASSWORD`.

## Tests

```bash
composer install
```

```bash
composer test
```

```bash
npm run e2e
```

```bash
tests/integration/run.sh
```

- **Unit-Tests** (`tests/php`) prüfen die Logik des Plugins ohne WordPress.
- **Browser-Tests** (`tests/e2e`, Playwright) bauen für jeden Lauf eine frische Installation
  („e2e“, Port 8123) und prüfen sie am Desktop und am Handy. Ist der Port schon belegt, bricht der
  Lauf ab, statt eine alte Installation mitzubenutzen. Jeder Test schlägt fehl, wenn eine Seite
  Konsolenfehler meldet oder Anfragen an fremde Server stellt.
- **Prüfungen in der Installation** (`tests/integration`) laufen über WP-CLI in der Installation
  „e2e“, also nach den Browser-Tests. Danach wird ihr Fehlerprotokoll gelesen: Jede Zeile, die
  nicht in `tests/integration/log-noise.txt` als bekannte Meldung von WordPress, WooCommerce oder
  Germanized begründet ist, lässt den Lauf scheitern.
- **PHP-Versionen:** Die CI prüft den Shop auf PHP 8.1 – der ältesten Version, die Theme und
  Plugin zusagen – und auf PHP 8.3, jeweils so, wie PHP ausgeliefert wird: ohne den
  JIT-Übersetzer (`opcache.jit_buffer_size=0`). Mit eingeschaltetem JIT stürzt PHP 8.1.34 ab,
  während es den Shop ausliefert („Segmentation fault“ im übersetzten Code); das ist ein Fehler
  in PHP 8.1, das keine Korrekturen mehr bekommt. Auf PHP 8.3 lief derselbe Testlauf im
  November 2026 auch mit JIT durch. Für den Betrieb heißt das: den JIT ausgeschaltet lassen
  (PHPs Voreinstellung und die der meisten Hoster) – und PHP 8.3 nehmen, wo es zur Wahl steht.

## Ladezeit

Eine Seite liest Einstellungen, Seiten und Produkte samt Metadaten gesammelt, statt einmal je
Eintrag. Ohne Objekt-Cache kostet jede Abfrage einen Weg zur Datenbank und zurück; steht die
Datenbank beim Hoster auf einem anderen Rechner, führt er über das Netz, geschätzt bis zu einer
Millisekunde – hundert Abfragen zu viel kosten dann bis zu eine Zehntelsekunde.

| Seite (ohne Objekt-Cache) | Abfragen vorher | nachher |
| --- | ---: | ---: |
| Startseite | 192 | 26 |
| Bereich (`/sticker/`) | 187 | 56 |
| Produkt (`/produkt/runde-sticker/`) | 235 | 78 |
| Suche (`/?s=sticker`) | 194 | 46 |
| Warenkorb, leer | 141 | 18 |
| Warenkorb mit Artikel | 181 | 53 |
| Kasse mit Artikel | 184 | 49 |
| Warenkorb über WooCommerces Store-API, leer | 99 | 9 |
| Warenkorb über WooCommerces Store-API, mit Artikel | 126 | 31 |
| Impressum | 137 | 17 |
| Unbekannte Adresse | 137 | 16 |
| Verwaltung: Übersicht | 244 | 78 |
| Verwaltung: Produkte | 275 | 92 |
| Verwaltung: ein Produkt bearbeiten | 271 | 104 |
| Verwaltung: Bestellungen | 261 | 97 |
| Verwaltung: WooCommerce-Einstellungen | 233 | 69 |
| Verwaltung: Go-Live-Prüfung | 200 | 45 |
| Verwaltung: Plugins | 228 | 63 |

Gemessen im Dezember 2026 mit WordPress 7.1, WooCommerce 11.3, Germanized 4.1 und Mollie 8.2: die
Seiten des Shops als Besucher ohne Konto, die der Verwaltung als Administrator. Lokal, mit der
Datenbank auf derselben Maschine und PHP 8.3 mit OPcache, wurden die Seiten des Shops dabei 19 bis 43
Prozent schneller, die der Verwaltung 18 bis 23 Prozent (Median aus 30 Aufrufen je Seite). Steht
die Datenbank beim Hoster auf einem anderen Rechner, spart dort jede Abfrage, die wegfällt, mehr.

- **Einstellungen** (`Performance\Options` im Plugin): Gut hundert Einstellungen von WordPress,
  WooCommerce, Germanized und Mollie, die WordPress nicht mit seinen eigenen lädt, liest das
  Plugin beim Laden mit einer Abfrage – die meisten gibt es gar nicht, und jede Seite fragte
  einzeln nach. In der Verwaltung kommen gut fünfzig dazu, die nur sie liest. Liest ein Update
  oder ein neues Plugin weitere Einstellungen einzeln, gehören ihre Namen in die Listen der
  Klasse; bis dahin werden sie wie bisher gelesen.
- **Seiten:** Die Seiten von Shop und Rechtstexten (`Performance\Pages`) und die der Bereiche
  (`stiqon_page()` im Theme) werden zusammen gelesen. `stiqon_page()` findet dieselbe Seite wie
  `get_page_by_path()`.
- **Produkte** (`Performance\Products`): Bereiche, Suche, die weiteren Produkte unter einem
  Produkt und die Produktliste der Verwaltung lesen ihre Produkte samt Metadaten zusammen,
  ebenso die Varianten einer Produktseite, solange WooCommerce sie in die Seite schreibt (bis 30
  Varianten). Die Kacheln der Startseite zählen die Produkte aller Bereiche auf einmal, ohne sie
  zu laden (`Catalog\Gallery::count()`).
- **Widerrufsbutton** (`Performance\WithdrawalScript`): Germanized richtete für die Daten seines
  Skripts auf jeder Seite alle E-Mails von WooCommerce ein; jetzt nur noch dort, wo das Formular
  steht.
- **Schriften:** Wo das Theme seine Stile selbst mitbringt, rechnet WordPress nicht mehr aus,
  welche Schriften aus dem Editor es einbinden müsste.
- **Mollie** (`Performance\MollieCampaign`): Mollie 8.2 prüft jeden übersetzten Text auf eine
  Werbeaktion, die am 10. Dezember 2025 endete – zweitausend Texte auf einer Seite, elftausend in
  einer Anfrage an die Store-API. Das Plugin nimmt diesen Filter wieder heraus: Der Warenkorb
  antwortet rund 10 ms schneller, die Store-API rund 14 ms.

Manches davon stützt sich auf Stellen in WooCommerce, Germanized und Mollie, die keine
zugesagte Schnittstelle sind: wo WooCommerce seine Kopie der Metadaten ablegt
(`WC_Data::generate_meta_cache_key()`), die Namen seiner Zwischenspeicher für Produkte mit
Varianten, wann es Varianten in die Seite schreibt (`woocommerce_ajax_variation_threshold`), wo
Germanized die Daten seines Widerrufsbuttons übergibt, und der Code von Mollies Filter.
`tests/integration/performance.php` hält jeden dieser Wege gegen den, den er ersetzt – gleiche
Seiten, gleiche Zahlen, gleiche Ausgabe – und zählt die Abfragen; wer die Versionen in
`tools/dev/versions.env` anhebt, sieht dort, ob das noch gilt.

Ein Objekt-Cache des Hosters (Redis, Memcached) ist nicht nötig; mit ihm liest WordPress noch
weniger aus der Datenbank. Zwischenspeicher mit Ablaufzeit (Transients) liegen dann dort, das
Plugin liest sie nicht mit vor.

## Installationspakete

```bash
tools/release/build-packages.sh
```

- Das Skript baut `dist/stiqon-theme.zip` und `dist/stiqon-shop.zip` samt `SHA256SUMS`. Das Theme
  kommt mit seinem Build, aber ohne die Quellen der Styles und Skripte.
- Gepackt wird nur, was committet ist: Gibt es in Theme, Plugin oder Build-Konfiguration
  Änderungen oder neue Dateien, bricht das Skript ab und nennt sie. Danach gleicht es den Inhalt
  jedes Pakets mit den Dateien ab, die git verwaltet.
- Dieselbe Version ergibt auf jedem Rechner Byte für Byte dieselben Pakete: feste Reihenfolge,
  Datum des Commits, Dateirechte 644 unabhängig von der `umask` des Checkouts, die Bibliotheken
  genau in den Versionen aus `package-lock.json` (sonst bricht das Skript ab: `npm ci`).
- Die Version beider Pakete nennt ihren Stand: `0.1.0+<Datum>.<Uhrzeit UTC>.<Commit>`, in den
  Köpfen von Theme und Plugin und in `Plugin::VERSION`. So zeigt WordPress beim Ersetzen eines
  installierten Pakets, welches das neuere ist.
- Erst wenn alle Prüfungen bestanden sind, kommen Pakete und Prüfsummen ins Zielverzeichnis; ein
  abgelehnter Build lässt dort stehen, was vorher da war.
- Der CI-Job **„Packages“** baut die Pakete bei jedem Lauf und richtet daraus eine frische Seite
  ein (`tools/dev/setup-wordpress.sh --from-packages dist`). Theme und Plugin installiert dabei
  WordPress' eigener Installer, derselbe wie hinter den Upload-Formularen der Verwaltung.
- Diese Seite wird im Browser geprüft: die Seiten im Theme, die Go-Live-Prüfung, die
  Datenschutzhinweise und eine Bestellung mit Vorkasse. Dazu prüft
  `tests/integration/packages.php dist`, dass die installierten Kopien Datei für Datei den Paketen
  entsprechen und jede Datei da ist, die der Build nennt.
- Erst wenn alles grün ist, bietet der Job die Pakete zum Herunterladen an (Artefakt
  `stiqon-packages`, 30 Tage). Frische Pakete ohne neuen Commit: Actions → CI → „Run workflow“
  auf `main`.
- Lokal geht dasselbe mit `STIQON_E2E_PACKAGES=$PWD/dist npm run e2e`. Ein späterer Lauf von
  `setup-wordpress.sh` ohne `--from-packages` ersetzt die Kopien wieder durch Links ins Repository.
- Installation auf einem Webspace: [docs/INSTALL.de.md](docs/INSTALL.de.md); vor der Eröffnung:
  [docs/GO-LIVE.de.md](docs/GO-LIVE.de.md).

## Seiten

Das Theme bringt Vorlagen für Seiten mit festen Adressen mit. Das Einrichtungsskript legt die
Seiten an; auf einer echten Installation legt man sie in WordPress unter „Seiten“ mit genau dieser
Adresse an.

| Adresse | Vorlage | Hinweis |
|---|---|---|
| `/` | `front-page.php` | Startseite |
| `/sticker/`, `/flyer/`, `/visitenkarten/`, `/karten/`, `/briefpapier/`, `/broschueren/`, `/plakate/`, `/kalender/`, `/werbetechnik/`, `/verpackungen/`, `/textilien/`, `/werbeartikel/` | `page-bereich.php` | Bereiche mit Galerie: je Produkt und je Wert der Option, die man in der Zeichnung sieht (Material, Papier, Farbe …), eine Karte. Die Filter sind Links und funktionieren ohne Skript; am Desktop öffnet eine Karte groß über der Galerie. Welche Bereiche es gibt, steht an einer Stelle: `stiqon_area_definitions()` in `inc/site.php` |
| `/produkt/…` | `woocommerce/…` | Produktseite auf den Vorlagen von WooCommerce, damit sich Germanized und weitere Plugins einhängen können |
| `/?s=…` | `search.php` | Ergebnisseite der Suche |
| `/warenkorb/`, `/kasse/`, `/mein-konto/` | `page.php` | Die Seiten, die WooCommerce zeichnet – siehe „Kaufen“ |
| `/agb/`, `/impressum/` … | `page.php` | Geschriebene Seiten aus dem Editor. Welche davon AGB, Widerruf, Versand, Datenschutz und Impressum sind, steht in den Einstellungen von WooCommerce und Germanized; der Fuß verlinkt sie von dort |
| `/referenzen/` | `archive-stiqon_referenz.php` | Referenzen: gelieferte Arbeiten mit Foto, Name und ein, zwei Sätzen (Inhaltstyp des Plugins, in der Verwaltung unter „Referenzen“). Die Seite und alle Links darauf gibt es erst, wenn eine Referenz veröffentlicht ist und ein Foto hat |
| `/musterbogen/` | `page-musterbogen.php` | Logo, Schrift, Farben und Mockups auf einer Seite. Nur wer das Erscheinungsbild der Website verwalten darf, sieht sie; alle anderen bekommen „nicht gefunden“ – auch wenn die Seite versehentlich veröffentlicht wurde |

Fehlt eine der Bereichsseiten oder fehlen dem Theme seine gebauten Dateien, weist die
Verwaltung darauf hin (`inc/checks.php`).

Alle Produktansichten zeichnet das Plugin (`src/Mockup`, Vorlagen unter `templates`) – Fotos gibt es
nur auf der Startseite. Jede Art von Produkt ist eine Klasse, die `Mockup\Kind` erfüllt: Sticker,
Flyer, Faltblatt, Karte (Visiten-, Post-, Klappkarte), Briefbogen, Briefumschlag, Notizblock,
Präsentationsmappe, Broschüre, Plakat, Kalender, Roll-up, Banner, Kundenstopper, Versandkarton,
Papiertragetasche, Baumwolltasche, Textil (T-Shirt, Hoodie), Tasse, Trinkflasche und Bierdeckel.
`Mockup\Kinds` listet sie mit den Wörtern, an denen man sie erkennt; die Reihenfolge zählt, weil
das Deutsche Wörter aus Wörtern baut („Plakatständer“ ist ein Kundenstopper, kein Plakat). Was ein
Produkt ist, welche Form oder welches Format es hat und wie seine Optionen aussehen, liest das
Plugin aus Namen und Kategorie (`src/Catalog`): zuerst aus dem Namen des Produkts, dann aus seinen
Kategorien. In der Verwaltung zeigt der Reiter „Vorschau“ am Produkt, was dabei herauskommt, und lässt
Art, Form bzw. Format und Beispielmotiv festlegen (`src/Admin/ProductPreview.php`).
Die Arten ab der Karte drucken über `templates/mockup/parts/motif.php`, Sticker und Flyer über eine
eigene, gleich gebaute Ebene; so erscheint das Motiv der Kundschaft auf allen Arten gleich. Flächige
Beispielmotive füllen die Druckfläche (Plakat, Karte, Bierdeckel), Logos stehen ganz darauf (Tasse,
T-Shirt, Briefbogen). Ein eigenes Motiv bleibt auf Bannern und Roll-ups ganz sichtbar, statt zu einem
Streifen beschnitten zu werden (`ownFit`). Auf Briefpapier, Stoff, Karton, Papier, Keramik und Metall
drucken die Beispielmotive ohne eigenen Grund (`bare`), in einer Farbe, die sich vom Material abhebt
(`ink`): `dark` auf hellem, `deep` auf Kraftkarton und grau meliertem Stoff (Gold wird dort zu Bronze),
`light` auf dunklem; ohne Angabe wie auf Stickern. Die Kontur-Motive (Stern, Sprechblase) bieten diese
Arten nicht an: ohne die Form des Stickers blieben nur ein paar Wörter.
`php tools/dev/mockup-sheet.php > /tmp/blatt.html` zeigt alle Zeichnungen auf einer Seite, ohne
WordPress (`--own` mit einem Kundenmotiv, Arten als Argumente: `card mug`).
Eine neue Art braucht eine Klasse und eine Vorlage, einen Eintrag in `Mockup\Kinds` und einen
Unit-Test wie die vorhandenen (`tests/php/Mockup`).
Ist das Plugin abgeschaltet, erscheinen die Seiten ohne Ansichten, und die Verwaltung weist darauf hin.
Theme und Plugin lassen sich in beliebiger Reihenfolge aktivieren. Kennt das Plugin eine verlangte
Form, ein Motiv oder eine Kartenfarbe nicht, bleibt in der Entwicklung die Seite stehen, damit der
Fehler auffällt; im Live-Betrieb fehlt nur diese eine Ansicht, und der Grund steht im
Fehlerprotokoll.

Angeboten wird, was sich kaufen lässt: Ein Material, das am Produkt angehakt ist, aber keine
Variante mit Preis hat, bekommt keine Karte, keine Ansicht und keinen Auswahlknopf. Nicht jede
Kombination von Optionen muss es geben. Passt eine gewählte Option nicht zum Rest der Auswahl,
wandert der Rest zur nächsten Kombination, die es gibt – die Seite sagt das unter den Optionen –,
und auch eine Adresse mit nur einer Option öffnet eine vorhandene Kombination. Server und Browser
folgen dabei derselben Regel (`Catalog\Choice::closest()` im Plugin, `variation-match.js` im
Theme; gemeinsame Fälle in `tests/fixtures/choice-cases.json`).

Ein Bereich ist eine Produktkategorie der obersten Ebene, für die das Theme eine Seite hat; ein
Produkt gehört zum Bereich über seinen Kategorien. Welche Seite das ist, sagt das Theme dem Plugin
über den Filter `stiqon_shop_area_url` (leer für Kategorien ohne Seite). Ein Produkt mit Passwort
erscheint weder in der Galerie noch in der Suche – es ist für die gedacht, die seine Adresse
bekommen haben.

Solange die Seite eines Bereichs nicht veröffentlicht ist, ist er keiner: Wie die Navigation führen
dann auch die Suche, der Pfad einer Produktseite und „Passend dazu“ nicht dorthin, und seine Produkte
zählen zu ihrem nächsten Bereich, falls sie einen haben.

Auf welcher Fläche die Suche die Treffer eines Bereichs zeigt, sagt das Theme über den Filter
`stiqon_shop_area_tone` (leer: neutral). Ein Produkt aus zwei Bereichen führt die Suche unter dem,
den das Theme über `stiqon_shop_product_area` nennt – demselben, den der Pfad seiner Seite nennt
und dessen Fläche es im Warenkorb trägt; ohne Antwort unter dem ersten nach Namen. Auf einer
Bereichsseite liegen alle Karten auf der Fläche dieser Seite.

Beim ersten Aktivieren setzt das Plugin Datenschutz-Voreinstellungen (`src/Setup/Defaults.php`):
keine Profilbilder von Gravatar, neue Inhalte ohne Kommentare, keine Herkunftsmessung von
Bestellungen per Cookie, keine Nutzungsdaten an WooCommerce, keine Vorschläge für Erweiterungen in
der Verwaltung. Solange diese aus sind, unterdrückt das Plugin auch die Werbung von WooCommerces
Marktplatz (Filter `woocommerce_marketplace_suppress_promotions`), die WooCommerce sonst zweimal am
Tag mit Adresse und Land des Shops bei woocommerce.com abholt – ohne das Plugin auch dann, wenn die
Vorschläge aus sind. Jede
Voreinstellung wird genau einmal gesetzt;
was die Inhaberin oder der Inhaber später ändert, bleibt auch nach erneutem Aktivieren bestehen –
und nachdem das Plugin gelöscht und wieder hinzugefügt wurde.

## Sortiment

Der Shop hat zwölf Bereiche, nach dem Vorbild der Online-Druckerei printworld.com (November 2026):
Sticker, Flyer (mit Faltblättern), Visitenkarten, Karten, Briefpapier (mit Umschlägen, Notizblöcken
und Präsentationsmappen), Broschüren, Plakate, Kalender, Werbetechnik (Roll-ups, Banner,
Kundenstopper), Verpackungen, Textilien und Werbeartikel. Kopf, Fuß, Startseite und Einrichtung lesen
sie aus `stiqon_area_definitions()`; ein Bereich braucht dort einen Eintrag, eine Seite mit derselben
Adresse und eine Produktkategorie mit demselben Slug. Die Startseite zeigt jeden Bereich mit dem Foto,
das Stiqon geliefert hat, oder – wo keins da ist – mit einer Zeichnung.

Das Beispielsortiment (`tools/dev/example-assortment.php`, angelegt von
`tools/dev/example-catalogue.php`) hat 43 Produkte mit 641 Varianten: Optionen wie bei printworld
(Format, Papier, Veredelung, Umfang, Farbe, Größe, Auflage), aber weniger davon, damit jede
Kombination eine Variante sein kann. Die Preise sind erfunden und als Beispiele beschriftet; die echten
kommen vom Lieferanten oder vom Inhaber. Kein Lieferant wird im Shop genannt.

## Kaufen

Warenkorb, Kasse, Bestellbestätigung und Kundenkonto sind die klassischen Seiten von WooCommerce
(Shortcodes `[woocommerce_cart]`, `[woocommerce_checkout]`, `[woocommerce_my_account]`), nicht
die aus Blöcken: Die wogen je rund 1,5 MB und bringen ihr eigenes Aussehen mit. Nutzt eine der
Seiten doch den Block, weist die Verwaltung darauf hin.

- **Markup bleibt, Aussehen kommt vom Theme.** Das Theme überschreibt hier keine Vorlagen:
  Zahlungs-Plugins und das Plugin des Lieferanten erwarten WooCommerces Markup und seine Skripte.
  Die Vorlage `page.php` ruft für diese Seiten `stiqon_declare_shop_page()` auf – WooCommerces
  Skripte bleiben, seine Stylesheets und die von Germanized entfallen, und
  `assets/src/css/shop.css` gestaltet das Markup über dessen Klassennamen.
- **Zeichnung statt Produktfoto:** Im Warenkorb und in der Übersicht der Kasse steht die Zeichnung
  genau der gewählten Variante. In der Kasse druckt WooCommerce den Produktnamen durch einen
  Filter, der Zeichnungen zerlegt; dort hängt sie deshalb an der Stelle der Anzahl
  (`inc/shop.php`).
- **Meldungen:** Die Fehlerliste bleibt die Liste, die WooCommerce druckt
  (`woocommerce/notices/error.php`) – sein Skript macht aus jeder Zeile einen Link zum Feld und
  wiederholt die Meldung dort.
- **Leerer Warenkorb:** WooCommerces Satz steht als Aussage auf der Seite statt als Zeile in einem
  grauen Balken. Darunter nennt der Shop seine Bereiche, wie es die Suche tut, wo sie nichts findet,
  dann folgt WooCommerces Knopf zum Sortiment. Die Bereiche hängen an WooCommerces eigener Stelle
  (`woocommerce_cart_is_empty`, `inc/shop.php`) und damit in seinem Block: Sie erscheinen auch,
  wenn sein Skript den letzten Artikel herausnimmt, ohne die Seite neu zu laden.
- **Vorkasse:** Die Bankverbindung ist eine Karte mit einer Zeile je Angabe. Zu Bank, IBAN und BIC
  kommen der Betrag und der Verwendungszweck („Bestellung 123“) – alles, was eine Überweisung
  verlangt, an einer Stelle statt über die Seite verteilt. Die beiden Zeilen stehen überall, wo
  WooCommerce die Bankverbindung druckt: auf der Bestätigung, im Kundenkonto und in der E-Mail
  (`woocommerce_bacs_account_fields`, `inc/shop.php`). Wer Zahlungen nach etwas anderem als der
  Bestellnummer zuordnet, ändert den Verwendungszweck dort. Die Nummer steht da, wie sie ist –
  WordPress setzte sonst „2026x0042“ als „2026×0042“. Ist kein Konto hinterlegt, weil die Bank im
  Satz darüber steht, bleibt die Liste ganz weg, wie bei WooCommerce selbst.
- **Kasse und Anmeldung:** Die Fragen nach Kundenkonto und Gutschein sind zwei schlichte Zeilen
  über dem Formular – die meisten brauchen keine von beiden. Anmelden und Registrieren stehen als
  zwei Karten nebeneinander, jede mit ihrem einen Knopf über die ganze Breite.
- **Recht:** Bestellknopf, Pflichtangaben, Checkboxen, Widerruf und die Rechtstexte in E-Mails
  kommen von Germanized. Der Fuß jeder Seite verlinkt die Rechtsseiten und trägt den Knopf
  „Vertrag widerrufen“; den zweiten, den Germanized selbst anhängen würde, lässt das Theme weg.
  Die Rechtsseiten der lokalen Installation sind Platzhalter – die echten Texte liefert der
  Inhaber, geprüft von Anwältin, Anwalt oder Rechtstext-Dienst.
- **E-Mails** nutzen WooCommerces Gestaltung mit dem Logo des Themes im Kopf
  (`assets/brand/logo-mail-320.png`), solange unter WooCommerce › Einstellungen › E-Mails kein
  eigenes Kopfbild gewählt ist. Produktbilder zeigen sie nicht: Eine Zeichnung lässt sich nicht
  verschicken, und übrig bliebe WooCommerces grauer Platzhalter.
- **Vor der Eröffnung** kündigt WooCommerce den Shop an („Demnächst verfügbar“), auf der ganzen
  Website oder nur auf den Seiten des Shops. Wer die Ankündigung sieht, entscheidet WooCommerce;
  wie sie aussieht, das Theme (`inc/announcement.php`): im eigenen Look statt mit WooCommerces
  Platzhalter-Seite. Zu den Seiten des Shops zählen hier auch die Bereichsseiten. Impressum und
  Datenschutzerklärung bleiben immer erreichbar. WooCommerces privater Link („Mit Link
  teilen“) lässt seinen Inhaber auch dann herein, wenn nur die Shop-Seiten angekündigt sind: Er
  führt auf WooCommerces Shop-Seite, und das Theme reicht den Schlüssel von dort an eine
  Bereichsseite weiter (`inc/shop.php`).
- **Was die Ankündigung nicht verbirgt:** Sie ersetzt Seiten, nicht Schnittstellen. WooCommerce
  beantwortet auch während der Ankündigung Anfragen an seine Programmierschnittstellen
  (`/wp-json/wc/store/v1/products`, `/wp-json/wp/v2/product`) mit Sortiment und Preisen, legt per
  Adresse (`?add-to-cart=…`) in den Warenkorb und nimmt über die Store-API Bestellungen an. Das
  ist WooCommerces Verhalten, nicht das des Themes. Wer Sortiment und Preise bis zur Eröffnung
  wirklich zurückhalten will, lässt die Produkte bis dahin unveröffentlicht. Ebenso offen bleiben
  WordPress' Suche (`/wp-json/wp/v2/search`), Kategorien, Merkmale und Preisspanne
  (`/wp-json/wp/v2/product_cat`, `/wp-json/wc/store/v1/products/collection-data` und
  Verwandte), oEmbed einzelner Produkte und die Weiterleitung von `/?p=<id>`; wenn nur die
  Shop-Seiten angekündigt sind, außerdem Kundenkonto und „Vertrag widerrufen“. Was das Theme
  schließen kann, schließt es: Eine Seite, an deren Stelle die Ankündigung steht, bittet
  Suchmaschinen, sie nicht aufzunehmen, und heißt „Stiqon öffnet bald“; WordPress' Sitemap ist
  bis zur Eröffnung geschlossen, auch für die Seiten, die nicht angekündigt sind; sind nur die
  Shop-Seiten angekündigt, bieten die übrigen Seiten keinen Warenkorb an, und die Suche sagt,
  dass der Shop bald öffnet.
- **Anmeldung:** Eine fehlgeschlagene Anmeldung sagt nicht, ob es zu Adresse oder Name ein Konto
  gibt (`src/Security/LoginMessages.php` im Plugin). Registrierung und „Passwort vergessen“
  verraten es weiterhin – so arbeitet WooCommerce. Meldet sich ein Kunde an, während schon
  Artikel im Warenkorb liegen, und kommen dabei Artikel eines früheren Besuchs dazu, sagt der
  Shop es ihm.
- **„Vertrag widerrufen“** füllt Name und E-Mail-Adresse aus, wenn die Seite mit dem Link aus
  einer Bestellmail geöffnet wird (Germanized; der Schlüssel der Bestellung genügt). Das Theme
  hält die Seite deshalb aus Caches und Suchmaschinen heraus.
- **Einstellungen ohne Wirkung:** Germanizeds Darstellungsoptionen (etwa „Produkttabelle
  Farbe“) wirken mit diesem Theme nicht – Germanizeds Stylesheet entfällt. WooCommerces Wahl,
  Pflichtfelder nicht mit Sternchen zu markieren, gilt dagegen. Bewertungen zeigt das Theme
  nicht; unter WooCommerce › Einstellungen › Produkte sollten sie aus sein (die Einrichtung
  der lokalen Seiten schaltet sie ab).
- **Zähler im Kopf:** Die Zahl der Artikel schreibt der Server in jede Seite. Eine Seite kann
  älter sein als der Warenkorb – von der Zurück-Taste aus dem Speicher des Browsers geholt oder
  von einem Seiten-Cache ausgeliefert. Jede Seite trägt deshalb WooCommerces Prüfsumme des
  Warenkorbs, mit dem sie entstand; weicht die des Browsers ab, holt das Skript die Zahl neu
  (`assets/src/js/app.js`).
- **Solange die ganze Website angekündigt ist,** stehen Impressum und Datenschutzerklärung im
  schmalen Rahmen der Ankündigung (`header-announcement.php`, `footer-announcement.php`): Der
  Kopf des Shops böte Bereiche, Suche und Warenkorb an, die alle zur Ankündigung zurückführen.
- **Geschriebene Seiten** – die Rechtstexte – laden nichts von WooCommerce, solange ihr Text
  keinen Shortcode und keinen Block von WooCommerce oder Germanized enthält
  (`stiqon_declare_written_page()` in `inc/cleanup.php`). Die Ankündigung der ganzen Website
  ebenso. Auf den Seiten des Shops lädt die Ankündigung dagegen weiter, was WooCommerce dort
  lädt: Ihr Kopf ist schon gedruckt, wenn feststeht, dass sie erscheint.
- **Ohne das Plugin „Stiqon Shop-Funktionen“** zeigen Warenkorb und Kasse ihre Zeilen ohne
  Zeichnung; **ohne WooCommerce** nennt der Fuß weiter Impressum, Datenschutzerklärung und die
  übrigen Rechtsseiten, und die Bereichsseiten zeigen keine Karten statt eines Fehlers – auch
  wenn das Plugin dabei eingeschaltet bleibt, wie WordPress es nach einem misslungenen Update
  von WooCommerce lässt. Beides prüft `tests/integration/plugins-off.php`.
- **Vorlagen aktuell halten:** Jede Vorlage unter `woocommerce/` nennt im Kopf (`@version`) die
  Fassung von WooCommerces Vorlage, aus der sie entstand. `tests/integration/templates.php`
  meldet, wenn WooCommerce eine davon geändert hat.

## Sicherheit

Was das Plugin „Stiqon Shop-Funktionen“ von sich aus schützt (`src/Security/` im Plugin; geprüft
von `tests/e2e/security.spec.js` und `tests/integration/security.php`):

- **Zweiter Faktor für alle, die mehr dürfen als ein Kunde** – Administrator, Shop-Manager,
  Redakteur, Autor, Mitarbeiter –, über das Plugin „Two Factor“ von wordpress.org. Ein solches
  Konto landet nach der Anmeldung auf seinem Profil und richtet dort zuerst den zweiten Faktor
  ein: eine Authentifizierungs-App (empfohlen) oder Codes per E-Mail, dazu Wiederherstellungscodes. Die übrigen
  Seiten der Verwaltung sind bis dahin gesperrt; danach fragt jede Anmeldung nach dem Code.
  Kundenkonten bleiben unberührt. Bis zur Einrichtung schützt allein das Passwort – neue
  Mitarbeiterkonten richten den Faktor deshalb gleich bei der ersten Anmeldung ein. Sobald ein
  Konto seinen ersten Faktor hat, enden alle anderen Sitzungen des Kontos (ein vorher
  gestohlenes Passwort behält kein Cookie), und die Sitzung, die ihn eingerichtet hat, darf gleich
  die Wiederherstellungscodes erzeugen. Two Factor tut beides selbst nur, wenn der Faktor über das
  Profil-Formular eingeschaltet wird, nicht beim Knopf „Bestätigen“ der App. Two Factors
  Testverfahren (ein Knopf statt eines Codes, angeboten, sobald `WP_DEBUG` an ist) ist immer
  abgeschaltet. Fehlt Two Factor, sagt die Verwaltung es jedem Administrator; erzwungen wird dann
  nichts, und der Shop läuft weiter.
- **Wiederherstellungscodes** gelten erst, wenn sie nach dem Erzeugen aktiviert sind (Häkchen
  „Wiederherstellungscodes aktivieren“, dann „Profil aktualisieren“) – so ist Two Factor gebaut;
  der Hinweis auf dem Profil sagt es.
- **Zweiter Faktor verloren:** mit einem Wiederherstellungscode anmelden, dann die App
  zurücksetzen und neu einrichten und „Überall sonst abmelden“. Ohne Codes setzt ein anderer
  Administrator den Faktor im Profil des Kontos zurück – „Authentifizierungs-App zurücksetzen“,
  nicht nur das Häkchen entfernen, das das Geheimnis des verlorenen Handys stehen ließe –, oder,
  wo der Hoster WP-CLI anbietet, `wp two-factor disable <name> --yes`. Verliert ein Konto so
  seinen letzten zweiten Faktor, beendet das Plugin alle seine Sitzungen, die des verlorenen
  Handys eingeschlossen; nur eine Sitzung des Kontos selbst, in der es den Faktor entfernt,
  bleibt. Den Weg über die Datenbank – dort gehören die Sitzungen mit zu den gelöschten
  Einträgen – beschreibt [docs/INSTALL.de.md](docs/INSTALL.de.md). Danach richtet das Konto bei
  der nächsten Anmeldung einen neuen Faktor ein.
- **Anmeldebremse:** Fünf Fehlversuche mit demselben Namen vom selben Anschluss innerhalb von
  15 Minuten sperren diesen Namen dort für 15 Minuten, auch für das richtige Passwort; 30
  Fehlversuche von einem Anschluss sperren ihn für alle Namen. Das gilt für WordPress' Anmeldung,
  die des Kundenkontos und die Codes des zweiten Faktors – auch wo Two Factor ein angemeldetes
  Konto erneut nach dem Code fragt. Two Factors Antwort, dass Codes zu schnell kommen, prüft
  keinen Code und zählt nicht. Ein Name ist ein Name, wie immer er geschrieben ist: Was die
  Datenbank bei der Anmeldung als denselben Namen findet (Groß und klein, Akzente, unsichtbare und
  kombinierende Zeichen, Vollbreite-Buchstaben, Ziffern anderer Schriften, Leerzeichen jeder Art
  am Ende), zählt als einer – die Bremse fragt die Datenbank selbst. Unterscheidet die Datenbank
  Namen nach Akzenten oder Groß und klein (eine eigens eingestellte Sortierung), zählt die Bremse
  sie trotzdem als einen. Eine erfolgreiche Anmeldung hebt dort, anders als sonst, keine
  Fehlversuche auf – sie höbe sonst auch die eines anderen Kontos auf. Ebenso, wo die Datenbank
  Namen gar nicht wiegen kann (weder MySQL noch MariaDB) und die Bremse nach eigenen
  Schreibregeln zählt. Beides macht die Bremse an diesem Anschluss nur strenger. Anmeldename und
  E-Mail-Adresse eines Kontos zählen dagegen als zwei Namen: Wer beide kennt, hat zehn Versuche
  statt fünf; die Grenze von 30 je Anschluss gilt für alle zusammen. Ein Anschluss ist bei IPv6
  sein ganzes /64-Netz. Anmeldungen vom selben Anschluss werden unter
  einer Sperre der Datenbank nacheinander geprüft, damit gleichzeitige Anfragen die Zählung nicht
  überholen. Eine gesperrte Anmeldung wird abgewiesen, bevor WordPress das Passwort prüft: Sie
  kostet nichts, und an der Antwortzeit lässt sich nicht ablesen, ob es das Konto gibt. Ein Name
  ohne Konto wird genauso gebremst wie einer mit, und die Meldung sagt nur, wie lange es dauert.
  Ein Name von mehr als 200 Zeichen – länger als jeder Anmeldename und jede E-Mail-Adresse – wird
  wie ein Fehlversuch beantwortet, ohne dass WordPress das Passwort prüft, und zählt für den
  Anschluss. Ebenso ein Name, den WordPress bei der Suche nach dem Konto ein zweites Mal
  bereinigen würde, etwa „kunde%%4141“: Die erste Bereinigung macht daraus „kunde%41“, die zweite
  „kunde“. Gespeichert wird je Anschluss ein Eintrag ohne Adresse und ohne Namen – nur Schlüssel daraus –,
  der mit der letzten Sperre verfällt. „Passwort vergessen“ bleibt erreichbar.
- **Hinter einem Proxy oder CDN**, der alle Besucher unter seiner eigenen Adresse zeigt, sperrte
  die Bremse alle zugleich. Dann nennt ein kleines Plugin der Bremse die Adresse des Besuchers
  aus dem Kopf, den nur dieser Proxy setzt (Filter `stiqon_login_client_address`) – nie aus
  einem Kopf, den jeder Besucher selbst schicken kann.
- **Schutz-Header** auf jeder Seite, der Anmeldung und der Verwaltung: `X-Content-Type-Options:
  nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, Einbetten nur durch den Shop
  selbst (`X-Frame-Options: SAMEORIGIN`, `Content-Security-Policy: frame-ancestors 'self'`),
  `Permissions-Policy` ohne Kamera, Mikrofon und Standort; über HTTPS zusätzlich
  `Strict-Transport-Security` für ein Jahr, ohne Subdomains. Eine Richtlinie für Skripte gibt es
  bewusst nicht: WooCommerce, Germanized und die Zahlungs-Plugins schreiben eigene Skripte in
  die Seiten, eine solche Richtlinie bräche Kasse und Zahlung. Was WordPress oder ein Plugin für
  eine Antwort schon gesetzt hat, bleibt (etwa WooCommerces strengere Referrer-Regel beim
  Zurücksetzen eines Passworts). Bilder, Stylesheets und Skripte
  liefert der Webserver ohne WordPress aus; dieselben Header setzt dort, wer möchte, in der
  Konfiguration des Servers.
- **Geschlossen:** XML-RPC (alte Schnittstelle für Blog-Programme und Pingbacks – Anmeldungen an
  Bremse und zweitem Faktor vorbei); der Datei-Editor der Verwaltung (der kürzeste Weg von einer
  gestohlenen Sitzung zu Code auf dem Server – Plugins installieren können Administratoren
  weiterhin; ihre Sitzungen schützt der zweite Faktor); Anwendungspasswörter
  (Anmeldungen für Programme ohne zweiten Faktor; WooCommerces REST-Schlüssel sind davon
  getrennt und funktionieren weiter). Und alles, was die Namen der Konten zeigt, also die Hälfte
  einer Anmeldung: Autorenseiten (auch `/?author=1`, das WordPress sonst auf den Namen
  weiterleitet, und mit einem leeren `rest_route` dahinter), Feeds (sie nennen den Autor jedes Eintrags; der Shop hat kein Blog), die
  Benutzerliste der REST-Schnittstelle (nur für Mitarbeiter, die sie im Editor brauchen),
  WordPress' Sitemap der Benutzer und der Autor in Einbettungen (oEmbed).
- **Lokale Seiten:** Das Verwaltungskonto der Entwicklung meldet sich ohne zweiten Faktor an, und
  Tests dürfen sagen, von welcher Adresse eine Anmeldung kommt (`tools/dev/mu-plugins/
  stiqon-dev-login.php`, nur in der Umgebung `local` wirksam). Die Datei gehört nie auf einen
  echten Server.

## Vor dem Start

- **Go-Live-Prüfung** (Verwaltung → Stiqon; `src/Launch/` im Plugin): zehn Pflichtpunkte, ohne die
  der Shop nicht eröffnen sollte – Rechtstexte ohne Platzhalter, Angaben zum Unternehmen und
  Bankverbindung ohne Beispielwerte, echte Versandkosten und Lieferzeit, keine veröffentlichten
  Beispielprodukte, eine Zahlungsart (Mollie, falls aktiv, im Live-Modus mit Schlüssel), der zweite
  Faktor für jedes Verwaltungskonto, HTTPS, keine Spuren der Entwicklung – und acht Empfehlungen:
  Suchmaschinen, eine eigene robots.txt, lesbare Adressen, WordPress' Beispielinhalte,
  automatische Sicherheitsupdates, PHP-Version, geplante Aufgaben, Datenschutz-Voreinstellungen.
  Jeder Punkt nennt, was er gefunden hat, und verlinkt die Stelle, an der es sich ändern lässt –
  sofern das Konto sie öffnen darf; sonst steht dort „nur für Administratoren“. Sie läuft bei
  jedem Aufruf der Seite neu. Im Einzelnen:
  - **Beispielwerte** erkennt die Prüfung an den Markierungen der lokalen Einrichtung: Wörter, die
    mit „Beispiel“ beginnen, Adressen bei `example.…`, eine BIC aus „XXXX“. Eine IBAN muss ihre
    Prüfziffer bestehen.
  - **Rechtstexte** gelten als Platzhalter, solange sie leer sind oder mit „Platzhalter.“
    beginnen. Was Germanizeds Assistent auf seine Seiten setzt (der Hinweis zur
    Streitschlichtung im Impressum, die Liste der Zahlarten), zählt dabei nicht als Text. Eine
    Seite hinter einem Passwort zählt als fehlend.
  - **Spuren der Entwicklung** sind die Dateien der lokalen Einrichtung, Fehlermeldungen auf den
    Seiten und ein Fehlerprotokoll im Web-Verzeichnis (`WP_DEBUG_LOG`), das jeder abrufen kann –
    auch ein liegengebliebenes, eines in einem Ordner, der direkt in die Installation, in
    `wp-content` oder in den Wurzelordner der Website verlinkt ist, und eines mit relativem Pfad,
    das PHP je nach Anfrage in der Installation, in `wp-admin/` oder im Wurzelordner der Website
    ablegt. Ein Pfad mit `..` gilt dort, wohin das System ihn auflöst, auch wenn sein Ordner noch
    fehlt. Als Wurzelordner zählen der des Servers, der eines Alias oder Benutzerordners (Apache)
    und, wo WordPress in einem eigenen Ordner liegt, der darüber. `WP_DEBUG_LOG = 'syslog'`
    schreibt in keine Datei, und ein Protokoll, das auf ein Gerät wie `/dev/null` zeigt, kann
    niemand abrufen: Beides zählt nicht. Ein Verweis auf `/dev/stderr` zählt, wo die
    Fehlerausgabe des Webservers in eine Datei geht – dann liefert er sie aus.
  - **Eine eigene robots.txt** steht an Stelle der, die WordPress schreibt. Die Prüfung sucht sie
    dort, wo die Domain ihre Dateien hat: in der Installation, wenn der Shop die Domain ist, im
    Ordner darüber, wenn WordPress in einem eigenen Ordner liegt, und im Wurzelordner des
    Servers. Sie liest die Datei für Google und Bing, wie deren Crawler sie lesen
    (`src/Launch/RobotsFile.php`): nach den Regeln, die sie beim Namen nennen, sonst nach denen
    für `*`. Verbietet die Datei einem von beiden die Startseite des Shops, oder nennt sie nicht
    dessen Sitemap, ist der Punkt offen. Liegt der Shop in einem Ordner seiner Domain (etwa
    `/laden/`), schreibt WordPress keine robots.txt; dann zählt nur die im Wurzelordner des
    Servers, und ohne sie ist der Punkt offen, denn nichts nennt die Sitemap.
  - **WordPress' Beispielinhalte** sind Beispielbeitrag und Beispielseite einer neuen
    Installation, erkannt an Adresse und Titel – auf Englisch, in der Sprache der Website oder in
    der des eigenen Kontos.
  - **Sicherheitsupdates** gelten als aus, wenn WordPress sie nicht selbst einspielt:
    `AUTOMATIC_UPDATER_DISABLED`, `DISALLOW_FILE_MODS`, `WP_AUTO_UPDATE_CORE` auf `false`, ein
    Plugin, oder eine Installation aus einer Versionsverwaltung.
- **„Shop eröffnen“** steht dort, solange WooCommerce den Shop als „Demnächst verfügbar“
  ankündigt, und schaltet die Ankündigung erst ab, wenn alle Pflichtpunkte erfüllt sind – nur
  für Konten, die den Shop verwalten, und nur aus dem Formular der Seite. „Eröffnet“ meldet die
  Seite erst, wenn der Shop wirklich offen ist. WooCommerces eigener Schalter (Einstellungen →
  Sichtbarkeit der Website) öffnet den Shop ohne diese Prüfung; die Seite sagt es.
- **Datenschutzhinweis:** An der Registrierung, an der Kasse und auf der Seite, auf der eine
  Bestellung später bezahlt wird, steht, wofür die Angaben verwendet werden, mit Link zur
  Datenschutzerklärung (`src/Legal/PrivacyNotes.php`). Es sind WooCommerces eigene Sätze:
  Germanized nimmt sie heraus, das Plugin setzt sie wieder ein – vor Germanizeds Checkbox für die
  AGB, und wo die ausgeschaltet ist, direkt vor dem Bestellknopf. Den Wortlaut ändert man unter
  WooCommerce → Einstellungen → Konten & Datenschutz – so, wie der Rechtsberater es vorgibt. Wer
  Germanizeds eigene Checkbox für die Registrierung einschaltet, bekommt dort diese statt des
  Satzes.
- **Plugin ausschalten** nimmt die Adresse `/referenzen/` aus WordPress' Liste der Adressen; sie
  und alles darunter antworten dann mit „nicht gefunden“. **Plugin löschen** entfernt außerdem
  seine Einstellungen, das Suchverzeichnis und die Zähler der Anmeldebremse (`uninstall.php`).
  Produkte mit ihren Einstellungen für die Zeichnung, Referenzen und Bestellungen bleiben – und der
  Vermerk, welche Voreinstellungen schon gesetzt wurden: Wer das Plugin löscht und wieder
  hinzufügt, behält, was er seitdem geändert hat.

## Suche

Die Suche durchsucht nicht Beiträge und Seiten, sondern ein eigenes Verzeichnis des Sortiments:
Bereiche, Produkte und deren sichtbare Varianten (`src/Search` im Plugin). Ein Produkt steht für
alle seine Varianten; eine Variante erscheint, wenn nach ihr gefragt ist („kraftpapier“).

- Das Suchfeld im Kopf ist ein Link auf die Ergebnisseite. Mit Skript öffnet es die Suche über der
  Seite (auch mit Strg + K bzw. ⌘ K) und zeigt Treffer schon beim Tippen. Skript und Verzeichnis
  werden erst geladen, wenn jemand die Suche öffnet (`/wp-json/stiqon/v1/suchindex`).
- Die Ergebnisseite rechnet auf dem Server, die Soforttreffer im Browser – nach denselben Regeln.
  Dass beide Seiten übereinstimmen, prüfen gemeinsame Fälle in `tests/fixtures/search-cases.json`
  (PHP: `tests/php/Search`, Skript: `tests/e2e/search-logic.spec.js`). Wer die Regeln ändert,
  ändert `Search\Text`/`Search\Matcher` im Plugin und `assets/src/js/search-match.js` im Theme
  zusammen.
- Das Verzeichnis wird zwischengespeichert und verworfen, sobald sich ein Produkt, ein Begriff
  oder eine Adresse ändert – auch wenn ein Produkt in den Papierkorb wandert oder ein geplantes
  erscheint. Es gilt für alle: Seine Preise sind die, die ein Besucher ohne Konto sieht, gleich
  in wessen Anfrage es entsteht.
- Eine Suche nur nach Produkten (`/?s=…&post_type=product`, das Suchfeld von WooCommerce) führt auf
  dieselbe Ergebnisseite.
- Solange WooCommerce den Shop als „Demnächst verfügbar“ ankündigt, findet die Suche für Besucher
  nichts; wer den Shop verwaltet, sucht normal.

## Suchmaschinen

Was eine Seite Suchmaschinen sagt und den Seiten, auf denen ein Link zu ihr geteilt wird, ergänzt
das Theme dort, wo WordPress und WooCommerce nichts sagen (`inc/seo.php`).

- **Beschreibung in Suchergebnissen:** Die Startseite hat ihren festen Satz. Ein Produkt nimmt
  seine Kurzbeschreibung, eine Seite oder ein Beitrag den Textauszug – Seiten haben dafür im
  Editor das Feld „Textauszug“ –, eine Bereichsseite ohne Textauszug ihren Einleitungssatz
  (`lead` in `stiqon_area_definitions()`). Wo nichts davon da ist, gibt es keine Beschreibung,
  und die Suchmaschine wählt selbst eine Stelle der Seite; die lange Beschreibung eines Produkts
  wird dafür nicht gekürzt.
- **Nur, was aufgenommen werden darf:** Seiten, die Suchmaschinen bitten, sie nicht aufzunehmen,
  bekommen keine Beschreibung und keine Vorschau: Warenkorb, Kasse, Konto, Suche, „Vertrag
  widerrufen“, die Ankündigung – und alle, solange unter Einstellungen → Lesen Suchmaschinen
  ausgeschlossen sind.
- **Adresse der Startseite:** Für eine Startseite, die auflistet, nennt WordPress keine
  kanonische Adresse; das Theme nennt `/`. So zählen `/?orderby=…` oder Adressen mit
  Kampagnenparametern nicht als eigene Seiten.
- **Vorschau beim Teilen** (Open Graph, auch von X gelesen): Titel, Adresse, Beschreibung,
  Sprache und ein Bild, für die Startseite und jede einzelne Seite. Das Bild ist das
  Beitragsbild der Seite – bei Produkten ein Produktfoto, sobald eines gesetzt ist –, sonst das
  Foto ihres Bereichs (bei Produkten das des Bereichs, zu dem sie gehören), sonst das
  Website-Icon, sonst das Icon des Themes. Flyer, Werbeartikel und die Textseiten zeigen damit
  das quadratische Icon; ein eigenes Vorschaubild (etwa 1200 × 630 Pixel) wäre besser.
- **Strukturierte Daten:** Die Startseite nennt den Shop (`OnlineStore`, mit Website-Icon oder
  Theme-Icon als Logo) und die Website. Eine Anschrift steht nicht darin: Ob und welche dort
  stehen soll, entscheidet der Inhaber. Produktseiten geben ihren Pfad (Start › Bereich ›
  Produkt) als `BreadcrumbList` an WooCommerce, das ihn mit den Produktdaten ausgibt. Ein Bild
  haben die Produktdaten erst, wenn das Produkt ein Produktfoto hat.
- **Sitemap** (`/wp-sitemap.xml`, von WordPress): Sie nennt nur Seiten, die Suchmaschinen
  aufnehmen dürfen. Es fehlen die Shop-Seite (sie führt zur Startseite), Warenkorb, Kasse,
  Konto, „Vertrag widerrufen“, der Musterbogen, alles hinter einem Passwort, Produkte mit der
  Sichtbarkeit „Versteckt“ und WooCommerces Listen von Kategorien, Schlagwörtern und Merkmalen.
  Solange WooCommerce den Shop ankündigt, ist sie geschlossen, und robots.txt nennt sie nicht.
- **Weiterleitungen:** Die Shop-Seite, `/?post_type=product` und WooCommerces Listen führen
  dauerhaft (301) zur Startseite bzw. zum Bereich. Nur der private Link der Ankündigung
  (`?woo-share=…`) führt vorläufig (302) weiter, in den ersten Bereich: Diesen Weg sollen sich
  Browser und Suchmaschinen nicht merken. `/page/2/` und weiter hinter einer einzelnen Seite oder
  einem Produkt führen dauerhaft auf die Seite selbst.
- **Mit einem SEO-Plugin** (Yoast SEO, Rank Math, SEOPress, All in One SEO, The SEO Framework)
  gibt das Theme Beschreibung, kanonische Adresse der Startseite, Vorschau und strukturierte
  Daten nicht aus: Das Plugin tut es selbst. Ein anderes Plugin lässt sich über den Filter
  `stiqon_seo_plugin_active` melden. Die Regeln des Themes, die Seiten aus Suchmaschinen
  heraushalten, bleiben bestehen, doch solche Plugins setzen oft eigene Angaben und eine eigene
  Sitemap. Nach dem Einrichten daher prüfen, ob Warenkorb, Kasse, Konto, Suche und „Vertrag
  widerrufen“ weiterhin „noindex“ tragen und die Sitemap des Plugins sie auslässt.
- **Was nur der Inhaber kann:** Kurzbeschreibungen der Produkte und Textauszüge der Seiten
  schreiben, Produktfotos setzen, die Sitemap bei den Suchmaschinen einreichen
  ([GO-LIVE.de.md](docs/GO-LIVE.de.md)).

## Druckanbieter

Unter **Produkte → Druckanbieter** stehen die Produktfamilien von elf Lieferanten mit Links
zum jeweiligen Anbieter und, soweit verfügbar, zur Schnittstelle. „Entwürfe anlegen“ legt
je Familie einen ausgeblendeten WooCommerce-Entwurf an. Erneutes Anlegen überspringt bereits
vorhandene Produkte. Lieferantenartikelnummern, Preise und Varianten werden beim Import nicht
gesetzt. Der Import nutzt die im Plugin hinterlegte Übersicht der öffentlichen Sortimente.
Ein Live-Abgleich und die Auftragsübergabe brauchen eine separate Anbindung.

Die Übersicht ist für die Verwaltung gedacht. Auf den Seiten des Shops steht sie nicht: Kunden
sollen nicht erfahren, bei welchen Druckereien eingekauft wird (`tests/e2e/home.spec.js` hält
das für die Startseite fest).

## Gestaltung

- Der Shop hat einen eigenen Look, den eines Druckshops – nach Websites aus Mobbins Sammlung, die
  Papier und Gedrucktes verkaufen (gesichtet im Dezember 2026): warmes Papier statt Weiß, Produkte
  auf Farbfeldern und ein gelber Hauptbutton wie bei Kalstore
  ([1](https://mobbin.com/sites/sections/ebd881f0-19d0-4472-902b-368227ecfb81?utm_source=claude&utm_medium=ai-assistant&utm_source_platform=mcp),
  [2](https://mobbin.com/sites/sections/099df36a-7747-4b0f-8fbe-b92ecaee1603?utm_source=claude&utm_medium=ai-assistant&utm_source_platform=mcp)),
  Creme mit kräftigen Farben wie bei
  [Maxima Therapy](https://mobbin.com/sites/sections/1d564838-eb9e-4628-af28-f9593fd3f68b?utm_source=claude&utm_medium=ai-assistant&utm_source_platform=mcp),
  eine Bühne in Pfirsich wie bei
  [Faire](https://mobbin.com/sites/sections/bb9d6f0e-3c16-49fd-b872-332a0e46261a?utm_source=claude&utm_medium=ai-assistant&utm_source_platform=mcp),
  Überschriften mit Gewicht wie bei
  [Yellowbird](https://mobbin.com/sites/sections/52ad00dc-133b-4d95-8b9a-c3c7bde88887?utm_source=claude&utm_medium=ai-assistant&utm_source_platform=mcp)
  und [Mailchimp](https://mobbin.com/sites/sections/406a32a0-f61e-4f4c-b976-63e4a99fccdd?utm_source=claude&utm_medium=ai-assistant&utm_source_platform=mcp).
  Übernommen sind Muster, nicht das Aussehen eines anderen Shops. Geblieben sind die großen
  Rundungen, die Pill-Buttons, der dunkle Fuß und die Oberfläche ohne Rahmen und ohne Schatten.
  Bis Dezember 2026 trug der Shop den Look von mobbin.com selbst: Weiß, eine Grotesk, Grau, Schwarz.
- Die Tokens tragen den Look, sodass jede Seite ihm folgt, auch die, die WooCommerce zeichnet:
  - Papier (`#fcf9f3`), Tinte (`#1a1613`) und die Grautöne sind warm. Jedes Paar aus Text und
    Grund ist gegen WCAG AA gemessen; die Werte stehen bei den Tokens in `app.css`. Gedämpfter
    Text gehört nicht auf einen durchscheinenden grauen Button, der auf einem Farbfeld liegt.
  - Die drei größten Typo-Stile (`text-display`, `text-cta`, `text-title`) stehen in Fraunces, in
    einer fetten Stärke, dazu der Preis eines Produkts unter seinem Namen (`text-price`) und der
    Satz des leeren Warenkorbs; alles andere in Instrument Sans. Beide Schriften werden vor dem
    Stylesheet geholt (`inc/site.php`). Instrument Serif erscheint nur in Beispielmotiven.
  - Gelb (`sun`, das Gold der Linie im Logo, aufgehellt) gehört dem einen Button, um den es auf
    einer Seite geht: der Variante `primary` von `stiqon_button()`, den Kauf- und Kassenbuttons,
    die WooCommerce druckt (`shop.css`), dem Button einer grauen Meldung. In der dunklen Karte der
    Produktseite ist der Haken gelb und ihr Button Papier: ein Gelb in der Karte genügt. Wo der
    Grund selbst gelb ist, steht `strong` (Tinte) dafür. Eine getroffene Wahl – ein Filter, eine
    Option – bleibt dunkel.
  - Jeder Bereich hat eine von sechs Flächen (Butter, Pfirsich, Himmel, Rosé, Minze, Flieder),
    und was zu ihm gehört, liegt darauf: seine Karten in Galerie und Suche, sein Produkt groß
    gezeichnet, die Karte der Schnellansicht. Die Zuordnung steht an einer Stelle,
    `stiqon_area_tint()` in `inc/look.php`; die Bühne des Plugins (`Mockup\Stage`) kennt die sechs
    Namen. Der Musterbogen zeigt, welcher Bereich welche Fläche trägt.
  - Die Startseite stellt ihren Titel auf eine Bühne in Himmelblau, aus deren Unterkante drei
    Produktarten ragen; die drei Schritte stehen auf Butter, Pfirsich und Minze, der Abschluss auf
    Pfirsich. Die Fotos der Bereiche werden auf ihre Kachel multipliziert (`mix-blend-multiply`):
    Ihr kühles Studiograu nimmt so die Wärme der Seite an.
  - Die Bereiche stellen Pfad, Titel und Satz auf eine Bühne in ihrer Fläche; auf Butter (Sticker,
    Plakate) ist „Motiv wählen“ dunkel (`strong`), weil Gelb auf Gelb nicht trägt. Filter, Zählzeile
    und Karten folgen auf dem Papier darunter, und am Ende steht der verwandte Bereich auf seiner
    eigenen Fläche („Passend dazu: Flyer“). In den Karten hat der Preis eine eigene Zeile, in Tinte.
  - Auf der Produktseite meldet „… wurde Ihrem Warenkorb hinzugefügt“ sich auf einer dunklen Karte
    mit gelbem Haken, wie die Leiste, die ein Motiv meldet; anderswo sind Meldungen grau. Der Preis
    steht unter dem Titel in Fraunces (`text-price`, eine Stufe unter `text-title`), die Angaben zu
    MwSt., Versand und der Nettopreis in einer Zeile darunter; Zahlen im Konfigurator bleiben in
    Instrument Sans. Die Schnellansicht füllt ihre linke Hälfte bis an die Ränder mit der Fläche.
  - Warenkorb, Kasse, Bestätigung, eine Bestellung im Konto und die Kontoübersicht („Ihre letzte
    Bestellung“, `inc/orders.php`) zeigen die Produkte auf der Fläche ihres Bereichs; Formulare,
    Summen und Zahlung bleiben auf Papier und Nebel. Der leere Warenkorb ist eine Bühne, die
    Bereiche darauf sind Pillen in ihren Flächen (`stiqon_area_pill()`). Im Kontomenü ist die
    offene Seite dunkel, wie eine gewählte Option.
  - Die Suche legt das kleine Bild jeder Zeile auf die Fläche ihres Bereichs: Die Liste des Plugins
    trägt sie im Feld `c`, das Theme nennt sie über den Filter `stiqon_shop_area_tone`. Die Zeile,
    auf der die Pfeiltasten stehen, ist Nebel mit einem Ring in Tinte. Findet die Suche nichts,
    zeigt sie darunter die Vorschläge des leeren Felds; auf einem niedrigen Fenster rollt das Blatt. Die Seite für eine unbekannte Adresse steht
    auf Pfirsich, mit einem Sticker als 0 und den Bereichen darunter. Rechtstexte stehen in den
    warmen Tinten des Looks statt im kühlen Grau des Typografie-Plugins.
- Einzelne Seiten folgen außerdem Mustern aus Mobbins Sammlung von Shop-Oberflächen (gesichtet am
  30.11.2026): ein leerer Warenkorb als Aussage mit Wegen weiter; die Bankverbindung als eine Liste
  aus Bezeichnung und Wert, Betrag und Verwendungszweck eingeschlossen; der Preis der Auswahl
  direkt am Kaufknopf, der die Spalte füllt; die Beschreibung in der Spalte neben der Zeichnung;
  Filter am Handy als Zeile zum Wischen.
- Auf der Produktseite steht der Preis der Auswahl ein zweites Mal direkt über dem Knopf
  (`data-choice-price`): Am Handy ist der Preis unter dem Titel längst aus dem Bild, wenn die
  letzte Option gewählt wird. `product.js` hält ihn mit dem Preis unter dem Titel gleich, wer
  auch immer den ändert – WooCommerces Skript oder das von Germanized.
- Am Handy steht jede Filtergruppe eines Bereichs in einer Zeile, die sich seitlich wischen lässt,
  bis an beide Ränder des Bildschirms; die gewählte Pille rückt in die Mitte ihrer Zeile
  (`gallery.js`). Umbrochen füllten die Pillen den ersten Bildschirm, bevor ein Produkt zu sehen
  war. Ab 40rem Breite, wo eine Maus im Spiel sein kann, brechen sie um wie bisher.
- Farben, Schrift, Radien und Typo-Stile stehen als Tokens in
  `wp-content/themes/stiqon/assets/src/css/app.css`. Schriften sind gebündelt; weder der Build noch
  der Browser fragt ein Schrift-CDN.
- Eigene Typo-Klassen (`text-display`, `text-title`, `text-action` …) dürfen nicht wie eine Farbe
  heißen: `text-control` wäre zugleich die Textfarbe des Tokens `control`.
- Die Texte der Oberfläche stehen auf Deutsch direkt in den Vorlagen. Für eine zweite Sprache
  müssten sie durch Übersetzungsfunktionen ersetzt werden.
- Verhalten im Browser liegt in `assets/src/js` als benannte Alpine-Komponenten; Vorlagen
  verweisen nur auf deren Eigenschaften und Methoden. `app.js` lädt jede Seite; was nur eine
  Seitenart braucht (Galerie, Produktseite) oder erst auf Wunsch (Suche), liegt in eigenen Dateien
  und wird nur dort geholt. Das Menü für kleine Bildschirme kommt ohne Skript aus.
- Die Hilfsklasse für den Seitenrand heißt `wrap`, nicht `page`: WordPress setzt die Klasse `page`
  auf den `body` jeder Seite.
- Vorlagen, die ganz aus eigenem Markup bestehen (Startseite, Bereiche, 404, Musterbogen), rufen
  vor dem Kopf `stiqon_declare_lean_page()` auf. Nur solche Seiten lassen die Stylesheets für
  Editor-Inhalte und die Skripte von WooCommerce weg. Die Entscheidung hängt bewusst an der Vorlage
  und nicht an der Adresse: WooCommerce zeigt im Modus „Demnächst verfügbar“ unter denselben
  Adressen seine Ankündigung. Die Seiten, die WooCommerce zeichnet, erklären sich mit
  `stiqon_declare_shop_page()` (siehe „Kaufen“).
- Links in Karten und Kacheln umschließen nur den Titel und sind über die ganze Fläche gespannt.
  Um die Zeichnung herumgelegt, würde die Beschriftung des Beispielmotivs zum Linktext. Ein
  zusammengesetzter Titel einer Kachel der Startseite trägt an der Wortfuge ein weiches
  Trennzeichen (`"Baumwoll\u{AD}taschen"`): Wo die Kachel zu schmal ist, bricht er dort – die
  Silbentrennung des Browsers machte „Baumwollta-schen“ daraus. Ist schon ein Teil allein breiter
  als die Kachel innen – auf 320 px mit den Abständen nach WCAG 1.4.12 „Baumwoll-“, mit größerer
  Schrift auch andere –, bricht `wrap-break-word` ihn mitten im Wort; mit größerer Schrift schnitte
  die Kachel ihn sonst ab. Ebenso bricht das erste Wort der Überschrift (`Werbe&shy;mittel,`) an der
  Fuge, wo es breiter ist als sie. Die Namen der Sortimentsliste trennt der Browser nach Silben, wie
  die Titel der Produktkarten, wo sie breiter sind als ihre Karte: Mit den Abständen nach WCAG 1.4.12
  lief auf 320 px „Verpackungen“ über den Rand der Seite.
- Die Logo-Dateien unter `wp-content/themes/stiqon/assets/brand` entstehen aus
  `tools/brand/logo-original.webp` mit `python3 tools/brand/make-logo-assets.py` (nur nach einem
  Logo-Wechsel nötig). Darunter ist eine Fassung für E-Mails: als PNG und auf Weiß, weil nicht
  jedes Mailprogramm WebP zeigt und ein freigestelltes schwarzes Logo auf dunklem Grund
  verschwindet.
