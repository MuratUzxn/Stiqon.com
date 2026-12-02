# Stiqon-Shop installieren

Diese Anleitung führt von einem leeren Webspace zu einem Shop, der Bestellungen annehmen kann.
Alles geschieht in der WordPress-Oberfläche – SSH ist nicht nötig. Für den Tag der Eröffnung gibt
es eine eigene Liste: [GO-LIVE.de.md](GO-LIVE.de.md).

## Was Sie brauchen

- **Webspace oder Server** mit PHP 8.1 oder neuer (empfohlen: 8.3), MySQL 8.0 oder MariaDB 10.6
  oder neuer und HTTPS mit gültigem Zertifikat. Unter PHP 8.1 muss der JIT-Übersetzer
  ausgeschaltet bleiben, wie es PHP und die meisten Hoster vorgeben – mit ihm stürzt PHP 8.1 ab
  (siehe README, „Tests“).
- **WordPress** 7.0 oder neuer (geprüft mit 7.1.5).
- **Die beiden Pakete** `stiqon-theme.zip` und `stiqon-shop.zip`. Sie kommen von GitHub:
  1. Bei GitHub anmelden, mit einem Konto, das das Repository sehen darf.
  2. Unter **Actions** den neuesten Lauf auf dem Branch `main` öffnen, der grün abgeschlossen hat
     (Haken). Nur dort haben die Pakete alle Tests bestanden.
  3. Unten unter **Artifacts** `stiqon-packages` herunterladen und diese Datei entpacken.
  4. Darin liegen `stiqon-theme.zip`, `stiqon-shop.zip` und `SHA256SUMS` mit ihren Prüfsummen.
     Die beiden ZIP-Dateien laden Sie so hoch, wie sie sind – nicht weiter entpacken.

  GitHub hält die Pakete 30 Tage lang bereit. Ist der letzte grüne Lauf älter, hat er keine mehr –
  und neu starten lässt er sich dann auch nicht mehr. Dann startet jemand mit Schreibrecht auf das
  Repository einen neuen Lauf: **Actions → CI → „Run workflow“**, Branch `main`. Ist er grün,
  liegen dort frische Pakete. Oder wer das Repository hat, baut dieselben Pakete mit
  `tools/release/build-packages.sh`. Jedes Paket
  nennt in seiner Version Datum, Uhrzeit (UTC) und Kennung seines Stands, etwa
  `0.1.0+20261201.1755.f795e4d`.
- **Ein Mollie-Konto** für Kreditkarte, PayPal, Apple Pay / Google Pay und Klarna, und die
  Bankverbindung, auf die Kunden bei Vorkasse überweisen.

## 1. WordPress

1. WordPress beim Hoster installieren (meist ein Klick), Sprache **Deutsch (Sie)**.
2. Als Benutzernamen für die Verwaltung nicht „admin“ wählen, dazu ein langes Passwort.
3. **Einstellungen → Allgemein:** Titel, Adresse mit `https://`, Zeitzone „Berlin“.
4. **Einstellungen → Permalinks:** „Beitragsname“.

## 2. Plugins von wordpress.org

Unter **Plugins → Plugin hinzufügen** jeweils suchen, installieren und aktivieren. In Klammern
die geprüfte Version; neuere sind in der Regel in Ordnung.

1. **WooCommerce** (11.3.1). Seinen Einrichtungsassistenten können Sie überspringen; was er
   fragt, folgt unten.
2. **Germanized for WooCommerce** (4.1.10). Sein Assistent legt die Rechtsseiten an.
3. **Mollie Payments for WooCommerce** (8.2.0).
4. **Two Factor** (0.17.0).

## 3. Theme und Plugin des Shops

1. **Design → Themes → Theme hinzufügen → Theme hochladen:** `stiqon-theme.zip` auswählen,
   „Jetzt installieren“, dann „Aktivieren“.
2. **Plugins → Plugin hinzufügen → Plugin hochladen:** `stiqon-shop.zip` auswählen,
   „Jetzt installieren“, dann „Plugin aktivieren“.

Beim ersten Aktivieren stellt das Plugin einige Datenschutz-Voreinstellungen ein: keine
Profilbilder von Gravatar, keine Herkunftsmessung von Bestellungen, keine Nutzungsdaten an
WooCommerce, keine Kommentare. Sie bleiben änderbar.

## 4. Zweiter Faktor

Nach dem Aktivieren führt jede Seite der Verwaltung zu Ihrem Profil. Dort, unter
„Two-Factor-Optionen“:

1. Eine **Authentifizierungs-App** einrichten (etwa Google Authenticator, Microsoft Authenticator
   oder 2FAS): den QR-Code mit dem Handy scannen, den Code eingeben, bestätigen.
2. **Wiederherstellungscodes** erzeugen („Wiederherstellungscodes generieren“) und getrennt vom
   Handy aufbewahren.
3. Das Häkchen bei **„Wiederherstellungscodes aktivieren“** setzen und unten auf **„Profil
   aktualisieren“** klicken. Erst dann gelten die Codes – erzeugt allein, lehnt die Anmeldung sie
   ab.

Das gilt für jedes Konto, das mehr darf als ein Kunde – legen Sie Konten für Mitarbeiter erst an,
wenn die Person sich gleich anmeldet und den Faktor einrichtet.

## 5. Seiten

- **Bereiche:** Der Shop braucht eine Seite je Bereich (Sticker, Flyer, Visitenkarten …). Fehlt
  eine, nennt die Verwaltung oben ihren Titel und ihre Adresse; legen Sie sie unter
  **Seiten → Seite hinzufügen** an – mit genau diesem Titel und dieser Adresse, ohne Inhalt – und
  veröffentlichen Sie sie.
- **Warenkorb und Kasse:** WooCommerce legt sie aus Blöcken an. Ersetzen Sie den Inhalt jeweils
  durch einen Block „Shortcode“ mit `[woocommerce_cart]` beziehungsweise
  `[woocommerce_checkout]`. Die Verwaltung erinnert daran, solange es nicht so ist.
- **Rechtsseiten:** AGB, Widerrufsbelehrung, Datenschutzerklärung, Impressum, Versand und
  Zahlung. Unter **WooCommerce → Einstellungen → Germanized → Allgemein** („Rechtlich relevante
  Seiten“) den Seiten zuordnen; die Texte liefert eine Anwältin, ein Anwalt oder ein
  Rechtstext-Dienst.

## 6. Shop einstellen

- **WooCommerce → Einstellungen → Allgemein:** Anschrift des Unternehmens, Verkauf und Lieferung
  nach Deutschland, Währung Euro, Steuern aktiviert.
- **Steuer:** Normalsatz 19 %, ermäßigt 7 % für Produkte, die ihn haben.
- **Versand:** eine Zone „Deutschland“ mit Ihrer Versandart und Ihren Kosten.
- **Zahlungen:**
  - **Vorkasse:** unter „Offline-Zahlungen nutzen“ die **Überweisung** einschalten und Ihre
    Bankverbindung eintragen. Im Shop heißt die Zahlart so, wie ihr Titel lautet – etwa
    „Vorkasse (Überweisung)“.
  - **Mollie:** den API-Schlüssel eintragen (zum Testen den Test-Schlüssel), im
    Mollie-Dashboard die Zahlarten freischalten und die Kartenfelder im Shop („Mollie Components“)
    einschalten. Apple Pay braucht eine Bestätigung Ihrer Domain bei Mollie.
- **Germanized:**
  - eine **Lieferzeit** für alle Produkte, die keine eigene haben (Preisauszeichnung →
    Lieferzeiten → „Fallback“),
  - die **Checkboxen** an der Kasse (Checkboxen),
  - die **Rechtstexte in E-Mails** (E-Mails).
- **Konten & Datenschutz:** der Satz, der an Registrierung und Kasse sagt, wofür Kundendaten
  verwendet werden – im Wortlaut Ihres Rechtsberaters.
- **E-Mails:** Absendername und -adresse. Damit Bestellmails sicher ankommen, über den Mailserver
  Ihres Hosters versenden (viele Hoster bieten dafür ein Plugin oder eine Einstellung).

## 7. Produkte

Bis die Produkte vom Druckanbieter kommen, werden sie in WooCommerce angelegt: variable Produkte,
deren Merkmale (Material, Papier, Format, Auflage …) die Varianten bilden. Am Produkt zeigt der
Reiter **„Vorschau“**, wie der Shop es zeichnet, und lässt die erkannten Angaben überschreiben.

## 8. Vor der Eröffnung

Solange Sie einrichten, sollten Besucher den Shop noch nicht sehen: **WooCommerce →
Einstellungen → Sichtbarkeit der Website → „Demnächst verfügbar“**. Wenn alles steht, geht es mit
[GO-LIVE.de.md](GO-LIVE.de.md) weiter.

## Aktualisieren

- **WordPress und die Plugins von wordpress.org:** unter **Dashboard → Aktualisierungen**.
  Sicherheitsupdates von WordPress kommen von selbst; vor größeren Updates eine Sicherung
  anlegen.
- **Theme und Plugin des Shops:** das neue Paket hochladen wie bei der Installation. WordPress
  fragt, ob es die installierte Fassung ersetzen soll, und zeigt beide Versionen: Die mit dem
  späteren Datum (`0.1.0+JJJJMMTT.SSMM.…`) ist die neuere. Dann „Installiertes durch
  Hochgeladenes ersetzen“. Ihre Einstellungen bleiben dabei erhalten.

## Wenn etwas klemmt

- **Anmeldung gesperrt** („Zu viele fehlgeschlagene Anmeldungen“): Die Sperre endet nach der
  genannten Zeit, höchstens 15 Minuten. „Passwort vergessen“ funktioniert auch währenddessen.
- **Zweiter Faktor verloren:** Das verlorene Handy hält zwei Dinge, die nicht weiter gelten
  dürfen: das Geheimnis der Authentifizierungs-App und oft eine angemeldete Sitzung, vielleicht
  auch das gespeicherte Passwort.
  - **Mit einem Wiederherstellungscode:** damit anmelden, dann im eigenen Profil unter
    „Two-Factor-Optionen“ „Authentifizierungs-App zurücksetzen“, die App auf dem neuen Handy
    einrichten, neue Wiederherstellungscodes erzeugen und aktivieren („Profil aktualisieren“),
    und unter „Sitzungen“ „Überall sonst abmelden“. Hatte das Handy das Passwort gespeichert,
    auch das Passwort ändern.
  - **Ohne Codes** gibt es drei Wege. Jeder entfernt das Geheimnis des verlorenen Handys – nur ein
    Häkchen zu entfernen genügt nicht: Wer es später wieder setzt, schaltet das alte Geheimnis
    wieder ein. Hat das Konto danach keinen zweiten Faktor mehr, beendet der Shop alle seine
    Sitzungen, die des Handys eingeschlossen; nur auf dem Weg über die Datenbank sieht er das
    nicht, dort gehören die Sitzungen deshalb mit zu den gelöschten Einträgen.
    - **Ein anderer Administrator:** **Benutzer → Alle Benutzer**, beim Konto „Bearbeiten“, unter
      „Two-Factor-Optionen“ auf „Authentifizierungs-App zurücksetzen“ klicken. Hatte das Konto
      Wiederherstellungscodes, dort „Neue Wiederherstellungscodes generieren“ – das macht die
      alten ungültig. Dann alle Häkchen der Methoden entfernen und „Benutzer aktualisieren“.
    - **Mit WP-CLI**, wo der Hoster es anbietet: `wp two-factor disable <Benutzername> --yes`.
    - **In der Datenbank** (phpMyAdmin beim Hoster), wenn es keinen anderen Administrator und
      kein WP-CLI gibt:
      1. Das Präfix der Tabellen steht in `wp-config.php` in der Zeile `$table_prefix` – `wp_`
         ist nur die Voreinstellung.
      2. In der Tabelle `<Präfix>users` die `ID` des Kontos ablesen (Spalte `user_login`).
      3. In der Tabelle `<Präfix>usermeta` alle Einträge dieses Kontos löschen, deren `meta_key`
         mit `_two_factor_` beginnt, dazu seine Sitzungen (`session_tokens`) – mit Präfix `wp_`
         und der ID 1 etwa so:
         `DELETE FROM wp_usermeta WHERE user_id = 1 AND (meta_key LIKE '\_two\_factor\_%' OR meta_key = 'session_tokens');`
      4. Nutzt Ihr Hoster einen Objekt-Cache (etwa Redis oder Memcached), diesen leeren – sonst
         gelten die alten Einträge weiter.

    Danach meldet sich das Konto mit dem Passwort an – hatte das Handy es gespeichert, gleich ein
    neues setzen – und richtet unter „Two-Factor-Optionen“ einen neuen Faktor ein, mit
    Wiederherstellungscodes wie unter 4. Zeigt das Profil dort „Es ist bereits eine
    Authentifizierungs-App konfiguriert“, zuerst „Authentifizierungs-App zurücksetzen“ – erst
    dann gehört der Faktor dem neuen Handy.
- **Eine Seite zeigt einen Fehler, nachdem ein Plugin aktualisiert wurde:** beim Hoster
  (Dateimanager oder FTP) den Ordner des Plugins unter `wp-content/plugins` umbenennen. WordPress
  schaltet es dann aus, und die übrigen Seiten laufen weiter. Danach die vorherige Fassung
  einspielen oder auf eine Korrektur warten.
