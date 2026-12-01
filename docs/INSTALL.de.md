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
- **Die beiden Pakete** `stiqon-theme.zip` und `stiqon-shop.zip`: aus einem Lauf der CI auf GitHub
  (Job „Packages“, unten unter „Artifacts“: `stiqon-packages`) oder selbst gebaut mit
  `tools/release/build-packages.sh`. Die Datei `SHA256SUMS` daneben nennt ihre Prüfsummen.
- **Ein Mollie-Konto** für Kreditkarte, PayPal, Apple Pay / Google Pay und Klarna, und die
  Bankverbindung, auf die Kunden bei Vorkasse überweisen.

## 1. WordPress

1. WordPress beim Hoster installieren (meist ein Klick), Sprache **Deutsch (Sie)**.
2. Als Benutzernamen für die Verwaltung nicht „admin“ wählen, dazu ein langes Passwort.
3. **Einstellungen → Allgemein:** Titel, Adresse mit `https://`, Zeitzone „Berlin“.
4. **Einstellungen → Permalinks:** „Beitragsname“.

## 2. Plugins von wordpress.org

Unter **Plugins → Neues Plugin hinzufügen** jeweils suchen, installieren und aktivieren. In
Klammern die geprüfte Version; neuere sind in der Regel in Ordnung.

1. **WooCommerce** (11.3.1). Seinen Einrichtungsassistenten können Sie überspringen; was er
   fragt, folgt unten.
2. **Germanized for WooCommerce** (4.1.10). Sein Assistent legt die Rechtsseiten an.
3. **Mollie Payments for WooCommerce** (8.2.0).
4. **Two Factor** (0.17.0).

## 3. Theme und Plugin des Shops

1. **Design → Themes → Neues Theme hinzufügen → Theme hochladen:** `stiqon-theme.zip`
   auswählen, „Jetzt installieren“, dann „Aktivieren“.
2. **Plugins → Neues Plugin hinzufügen → Plugin hochladen:** `stiqon-shop.zip` auswählen,
   „Jetzt installieren“, dann „Plugin aktivieren“.

Beim ersten Aktivieren stellt das Plugin einige Datenschutz-Voreinstellungen ein: keine
Profilbilder von Gravatar, keine Herkunftsmessung von Bestellungen, keine Nutzungsdaten an
WooCommerce, keine Kommentare. Sie bleiben änderbar.

## 4. Zweiter Faktor

Nach dem Aktivieren führt jede Seite der Verwaltung zu Ihrem Profil. Richten Sie dort, unter
„Zwei-Faktor-Optionen“, eine **Authenticator-App** ein (etwa Google Authenticator, Microsoft
Authenticator oder 2FAS) und erzeugen Sie gleich danach die **Wiederherstellungscodes**. Bewahren
Sie diese getrennt vom Handy auf. Das gilt für jedes Konto, das mehr darf als ein Kunde – legen
Sie Konten für Mitarbeiter erst an, wenn die Person sich gleich anmeldet und den Faktor
einrichtet.

## 5. Seiten

- **Bereiche:** Der Shop braucht eine Seite je Bereich (Sticker, Flyer, Visitenkarten …). Fehlt
  eine, nennt die Verwaltung oben ihren Titel und ihre Adresse; legen Sie sie unter
  **Seiten → Seite hinzufügen** an – mit genau diesem Titel und dieser Adresse, ohne Inhalt – und
  veröffentlichen Sie sie.
- **Warenkorb und Kasse:** WooCommerce legt sie aus Blöcken an. Ersetzen Sie den Inhalt jeweils
  durch einen Block „Kurzbefehl“ mit `[woocommerce_cart]` beziehungsweise
  `[woocommerce_checkout]`. Die Verwaltung erinnert daran, solange es nicht so ist.
- **Rechtsseiten:** AGB, Widerrufsbelehrung, Datenschutzerklärung, Impressum, Versand und
  Zahlung. Unter **WooCommerce → Einstellungen → Germanized** den Seiten zuordnen; die Texte
  liefert eine Anwältin, ein Anwalt oder ein Rechtstext-Dienst.

## 6. Shop einstellen

- **WooCommerce → Einstellungen → Allgemein:** Anschrift des Unternehmens, Verkauf und Lieferung
  nach Deutschland, Währung Euro, Steuern aktiviert.
- **Steuer:** Normalsatz 19 %, ermäßigt 7 % für Produkte, die ihn haben.
- **Versand:** eine Zone „Deutschland“ mit Ihrer Versandart und Ihren Kosten.
- **Zahlungen:**
  - **Vorkasse:** einschalten und Ihre Bankverbindung eintragen.
  - **Mollie:** den API-Schlüssel eintragen (zum Testen den Test-Schlüssel), im
    Mollie-Dashboard die Zahlarten freischalten und die Kartenfelder im Shop („Mollie Components“)
    einschalten. Apple Pay braucht eine Bestätigung Ihrer Domain bei Mollie.
- **Germanized:**
  - eine **Lieferzeit** für alle Produkte, die keine eigene haben,
  - die **Checkboxen** an der Kasse,
  - die **Rechtstexte in E-Mails**.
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
  fragt, ob es die installierte Fassung ersetzen soll: „Aktuelle Version durch hochgeladene
  ersetzen“.

## Wenn etwas klemmt

- **Anmeldung gesperrt** („Zu viele fehlgeschlagene Anmeldungen“): Die Sperre endet nach der
  genannten Zeit, höchstens 15 Minuten. „Passwort vergessen“ funktioniert auch währenddessen.
- **Zweiter Faktor verloren:**
  - Melden Sie sich mit einem Wiederherstellungscode an.
  - Ohne Codes setzt ein anderer Administrator den Faktor zurück (Benutzer → Konto bearbeiten →
    Zwei-Faktor-Optionen).
  - Wo der Hoster WP-CLI anbietet, geht es mit `wp two-factor disable <Benutzername> --yes`.
  - Gibt es weder einen anderen Administrator noch WP-CLI: in der Datenbank (phpMyAdmin beim
    Hoster) in der Tabelle `wp_usermeta` beim betroffenen Konto die Einträge
    `_two_factor_enabled_providers` und `_two_factor_provider` löschen.

  Danach meldet sich das Konto mit dem Passwort an und richtet einen neuen Faktor ein.
- **Eine Seite zeigt einen Fehler, nachdem ein Plugin aktualisiert wurde:** beim Hoster
  (Dateimanager oder FTP) den Ordner des Plugins unter `wp-content/plugins` umbenennen. WordPress
  schaltet es dann aus, und die übrigen Seiten laufen weiter. Danach die vorherige Fassung
  einspielen oder auf eine Korrektur warten.
