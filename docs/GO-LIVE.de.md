# Den Shop eröffnen

Was vor dem ersten echten Kunden stehen muss. Die Einrichtung selbst beschreibt
[INSTALL.de.md](INSTALL.de.md).

## 1. Die Go-Live-Prüfung

**Verwaltung → Stiqon → Go-Live-Prüfung.** Sie prüft bei jedem Aufruf neu und verlinkt zu jedem
Punkt die Stelle, an der er sich erledigen lässt.

- **Pflichtpunkte** – ohne sie lässt sich der Shop dort nicht eröffnen:
  - Rechtstexte ohne Platzhalter,
  - Angaben zum Unternehmen und Bankverbindung ohne Beispielwerte,
  - echte Versandkosten und Lieferzeit,
  - keine veröffentlichten Beispielprodukte,
  - eine Zahlungsart, und Mollie im Live-Modus mit Schlüssel,
  - der zweite Faktor für jedes Verwaltungskonto,
  - HTTPS,
  - keine Spuren der Entwicklung.
- **Empfehlungen:** Suchmaschinen zulassen, keine robots.txt, die Google oder Bing aussperrt oder
  die Sitemap des Shops verschweigt, lesbare Adressen, WordPress' Beispielbeitrag und
  Beispielseite nicht mehr veröffentlicht, automatische Sicherheitsupdates, PHP-Version,
  geplante Aufgaben, Datenschutz-Voreinstellungen.

## 2. Was keine Prüfung sehen kann

- [ ] **Rechtstexte** von einer Anwältin, einem Anwalt oder einem Rechtstext-Dienst. Die
      Datenschutzerklärung nennt Mollie als Zahlungsdienstleister. An der Kasse lädt Mollie seine
      Kartenfelder von `js.mollie.com`, PayPal und Klarna leiten auf ihre Seiten weiter. Dazu
      gehören die Cookies, die WooCommerce für Warenkorb und Sitzung setzt.
- [ ] **Mit Ihrem Berater klären:** Verpackungsregister (LUCID), Herstellerangaben,
      Barrierefreiheitspflicht.
- [ ] **Eine echte Bestellung je Zahlart**, mit kleinem Betrag:
  - Die Bestellung erscheint in der Verwaltung.
  - Kunde und Shop bekommen ihre E-Mails, nicht im Spam.
  - Eine Erstattung über die Bestellung in WooCommerce kommt bei Mollie an.
- [ ] **Mollie meldet Zahlungen an den Shop** (Webhook): Eine bezahlte Bestellung wechselt auf
      „In Bearbeitung“, auch wenn der Kunde das Fenster nach dem Bezahlen schließt.
- [ ] **Apple Pay:** Ihre Domain ist im Mollie-Dashboard bestätigt.
- [ ] **Sicherungen** beim Hoster: täglich, Dateien und Datenbank. Eine Rücksicherung einmal
      ausprobiert.
- [ ] **Geplante Aufgaben:** Beim Hoster einen Cronjob einrichten, der alle fünf Minuten
      `https://<Ihre Domain>/wp-cron.php` aufruft. Danach in `wp-config.php`
      `define('DISABLE_WP_CRON', true);` setzen. Sonst laufen E-Mails, Aufräumen und Updates nur,
      wenn gerade jemand den Shop besucht.
- [ ] **Hinter einem Proxy oder CDN:** WordPress erkennt HTTPS (sonst klappt keine Anmeldung). Die
      Anmeldebremse sieht die Adresse der Besucher, nicht die des Proxys (README, „Sicherheit“).
- [ ] **Seiten-Cache des Hosters**, falls einer läuft: Er darf Seiten für Besucher ohne Warenkorb
      zwischenspeichern – der Zähler im Kopf holt die Zahl neu, wenn sie nicht passt (README,
      „Kaufen“). Ausgenommen sind Warenkorb, Kasse, „Mein Konto“ und „Vertrag widerrufen“ und
      jeder, der ein Cookie `woocommerce_items_in_cart`, `wp_woocommerce_session_…`,
      `wordpress_logged_in_…` oder `wp-postpass_…` (Produkt mit Passwort) mitschickt. WordPress,
      WooCommerce und das Theme verbieten dort das Zwischenspeichern, aber nicht jeder Cache hält
      sich daran. Ein Objekt-Cache ist nicht nötig.
- [ ] **Schlüssel für Germanized:** In `wp-config.php` steht
      `define( 'WC_GZD_ENCRYPTION_KEY', '…' );`. Germanized schlägt den Wert in seinem Hinweis
      in der Verwaltung vor und bietet an, ihn selbst einzutragen. Ohne ihn leitet es seinen
      Schlüssel aus `LOGGED_IN_KEY` ab; ändert sich der, kann es Daten, die es verschlüsselt
      gespeichert hat, nicht mehr lesen.
- [ ] **Konten:** Nur, wer den Shop wirklich betreut, hat ein Verwaltungskonto. Jedes davon meldet
      sich mit zweitem Faktor an und hat seine Wiederherstellungscodes.
- [ ] **Texte für Suchergebnisse:** Jedes Produkt hat eine Kurzbeschreibung, und Seiten, die
      gefunden werden sollen, haben einen Textauszug – sie sind ihre Beschreibung in den
      Suchergebnissen (README, „Suchmaschinen“).
- [ ] **Bei den Suchmaschinen anmelden:** Nach der Eröffnung die Domain in der Google Search
      Console und in den Bing Webmaster Tools bestätigen und dort die Sitemap
      `https://<Ihre Domain>/wp-sitemap.xml` einreichen.

## 3. Eröffnen

Auf der Go-Live-Seite **„Shop eröffnen“**. Die Schaltfläche schaltet die Ankündigung
„Demnächst verfügbar“ erst ab, wenn alle Pflichtpunkte erfüllt sind. WooCommerces eigener
Schalter (Einstellungen → Sichtbarkeit der Website) öffnet den Shop ohne diese Prüfung.

## 4. Danach

- **Suchmaschinen zulassen**, falls noch nicht geschehen: Einstellungen → Lesen.
- **Die ersten Bestellungen** von der Bestellung bis zur Zahlung und zum Versand verfolgen.
- **Updates:** Einmal in der Woche unter Dashboard → Aktualisierungen nachsehen. Die Go-Live-Seite
  vor und nach größeren Änderungen erneut aufrufen.
