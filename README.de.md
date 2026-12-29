# Stapleport Collect für Shopware 6

[English](README.md) · [Testzahlung](https://zwjkflc.github.io/collect-checkout/) · [Gateway einrichten](https://github.com/ZWJKFLC/collect-checkout/tree/main/checkout)

Dieses unabhängige MIT-Plugin leitet Käufer zur Zahlungsseite des Händlers weiter. Es unterstützt USDT auf der BNB Smart Chain (56). Voraussetzungen sind ein selbst gehostetes Shopware ab 6.7.17.1 innerhalb der Reihe 6.7, Storefront, PHP cURL und BCMath. Shopware ist nicht der Anbieter. Private Wallet-Schlüssel gehören weder in den Shop noch ins Gateway.

## Installation im Testshop

1. Verwenden Sie einen getrennten Shop mit eigener Datenbank, eigenem Gateway, eigener Empfangsadresse und eigenen Zugangsdaten. Deaktivieren Sie E-Mails, Versand und externe Abläufe. Auch Testbestellungen können Bestand reservieren. Installieren Sie [Collect EPay 0.1.2](https://github.com/ZWJKFLC/collect-downloads/releases/download/2026-12-23.2/stapleport-collect-epay-0.1.2.zip) nach der beiliegenden Anleitung. Für EUR ist der oben verlinkte interaktive Checkout mit /fx/eur erforderlich.
2. Laden Sie das ZIP unter Erweiterungen → Meine Erweiterungen hoch oder entpacken Sie es in `custom/plugins/`. Die Datei composer.json muss direkt unter `custom/plugins/StapleportCollect/` liegen. Führen Sie im Shop-Verzeichnis folgende Befehle aus.

```sh
php bin/console plugin:refresh
php bin/console plugin:install --activate StapleportCollect
php bin/console cache:clear
php bin/console debug:router | grep stapleport
```

3. Setzen Sie die Umgebungsvariablen für PHP. Verwenden Sie HTTPS-Domains ohne Pfad, Port oder abschließenden Schrägstrich. Hinterlegen Sie einen zufälligen Schlüssel mit 32 bis 128 druckbaren ASCII-Zeichen ohne Leerzeichen in der Geheimnisverwaltung. Ein leerer Schlüssel sperrt den Checkout. Starten Sie PHP und Worker neu.

```dotenv
STAPLEPORT_STORE=https://shop.example.org
STAPLEPORT_ORIGIN=https://pay.example.org
STAPLEPORT_PID=1234
STAPLEPORT_NETWORK=sp-testnet
STAPLEPORT_KEY=
```

4. Übernehmen Sie die passenden Werte für EPAY_ORIGIN, EPAY_PID, EPAY_NETWORK und EPAY_KEY im Gateway. Legen Sie dort die folgenden URLs mit Ihrer Shop-Domain fest. Alle drei Pfade müssen ohne Anmeldung, Umleitung oder Cache über HTTPS und IPv4 erreichbar sein. Schützen Sie Schlüssel und Zahlungslinks. Protokollieren Sie keine Abfrageparameter oder Anfrageinhalte.

```dotenv
EPAY_CHECKOUT_URL=https://shop.example.org/stapleport/checkout
EPAY_NOTIFY_URL=https://shop.example.org/stapleport/notify
EPAY_RETURN_URL=https://shop.example.org/stapleport/return
```

Erlauben Sie HTTPS-POST an die Checkout-URL ohne Anmeldung oder Cache. Leiten Sie den unveränderten Formularinhalt und `X-Collect-Checkout: 1` weiter. Ein unsignierter POST liefert HTTP 503. Das Gateway prüft vor der Anzeige der Adresse und vor der Zahlungsbestätigung, ob Betrag, Status und Zahlungsart noch stimmen. Bei Abweichungen ist eine manuelle Prüfung nötig. Bei vorübergehenden Fehlern bleibt die Adresse verborgen. Zahlen Sie nie zweimal.

5. Beschränken Sie die Zahlungsart unter Einstellungen → Zahlungsarten auf USD und EUR. Kennzeichnen Sie das Netzwerk und ordnen Sie die Zahlungsart nur dem vorgesehenen Verkaufskanal zu. Pro Installation wird eine Shop-Domain mit einem Gateway unterstützt.
6. Bezahlen Sie im Stapleport-Testnetz (78756) mit USDSP. EPay meldet test_paid und Status 0. Die Bestellung bleibt unbezahlt und muss manuell storniert werden. Verwenden Sie für echte Zahlungen getrennte Systeme mit bsc auf beiden Seiten. Prüfen Sie HTTPS, Abhängigkeiten und Abläufe vor dem Start. Versenden Sie erst nach bestätigter Zahlung.

## Update auf 1.0.3

Spielen Sie das Update in Shopware ein oder ersetzen Sie die Plugin-Dateien im Wartungsfenster. Führen Sie danach `php bin/console plugin:refresh`, `php bin/console plugin:update StapleportCollect` und `php bin/console cache:clear` aus. Prüfen Sie den Netzwerkhinweis auch bei umbenannter Zahlungsart. Die Anzeige richtet sich nach dem Gateway und erscheint auf Deutsch oder Englisch. Prüfen Sie eigene Themes, die die Zahlungsart oder Bestellbestätigung ersetzen. Fehlt die frühere Konfiguration, erscheint ein Warnhinweis.

Pausieren Sie neue Collect-Käufe. Sichern Sie beide Datenbanken. Aktualisieren Sie das Plugin, leeren Sie den Shop-Cache und installieren Sie EPay 0.1.2 mit der obigen Checkout-URL. Aktualisieren Sie auch den optionalen interaktiven Checkout. Behalten Sie Händlerdaten und Gateway-Datenbank bei. Testen Sie eine Bestellung vor der Freigabe. Ohne `checkout_check=true` im Gateway werden neue Zahlungen gesperrt. Aktualisieren Sie auch Gateways mit alten, offenen Zahlungslinks.

Ändern Sie Zugangsdaten möglichst erst nach Klärung aller offenen Rechnungen. Bei unvermeidbarem Wechsel betreiben Sie das bisherige Gateway mit seinen ursprünglichen Daten weiter. Nutzen Sie ein separates Gateway mit neuer ID und neuem Schlüssel. Hinterlegen Sie die bisherigen vertrauenswürdigen Werte im Shop unter `STAPLEPORT_PREVIOUS_NETWORK`, `STAPLEPORT_PREVIOUS_ORIGIN`, `STAPLEPORT_PREVIOUS_PID` und `STAPLEPORT_PREVIOUS_KEY`. Alte Rechnungen bleiben damit zahlbar und werden weiterhin geprüft. Entfernen Sie diese Werte nach dem Abgleich. Verwenden Sie keine kompromittierten Schlüssel. Klären Sie solche Zahlungen manuell. Trennen Sie Test- und Live-Shops.

## Grenzen und Risiken

Nur positive Beträge mit höchstens zwei Nachkommastellen sind zulässig. Ein USD entspricht einem USDT. Für EUR speichert das Plugin den ersten Kurs und rundet auf den nächsten Cent auf. Der Kurs darf höchstens vier Kalendertage alt sein (UTC). Bei einem abgelaufenen Kurs fragt das Plugin zuerst das Gateway ab. Bestehende Rechnungen behalten den ursprünglichen Betrag. Nur wenn keine Transaktionsnummer vorliegt und EPay 0.1.2 das Fehlen der Rechnung ausdrücklich bestätigt, darf ein neuer Kurs verwendet werden. Prüfen Sie den aktuellen Betrag auf der Zahlungsseite. EPay 0.1.1 bleibt kompatibel. Bei unklarem Status prüft der Händler die ursprüngliche Bestellung vor einem erneuten Versuch. Das Kursrisiko trägt der Händler.

Das Gateway erhält IP-Adresse, Transaktionsnummer, Betrag, Händlernummer und Rückrufadressen. Blockchain-Transaktionen sind öffentlich. Prüfen Sie Netzwerk, Token, Zieladresse, Betrag und Ablaufzeit. Coinbase Wallet hat für Stapleport bereits eine Warnung angezeigt. Brechen Sie bei Warnungen ab und prüfen Sie die Ursache. Gebühren für BNB und die Weiterleitung an die Händleradresse fallen separat an.

Nur ein signierter Rückruf mit erfolgreicher unabhängiger Abfrage kann die einzelne offene oder laufende Transaktion einer offenen Bestellung auf bezahlt setzen. Die Rückkehr im Browser löst keine Zahlung aus. Prüfen Sie verspätete, abgelaufene, geänderte und stornierte Vorgänge manuell. Es gibt keine automatischen Erstattungen, Abonnements, Teilzahlungen, Stornierungen oder Bestandsfreigaben. Bei der Deinstallation bleiben die Zahlungsdaten zum Abgleich erhalten.

Getestet mit Shopware 6.7.17.1, PHP 8.5.13 und MariaDB 10.11.14 mit simuliertem Gateway sowie separat mit 1 USDSP im Testnetz. Die [Prüfanleitung](README.md#verification) beschreibt die Tests. Ein vollständiger Browserkauf, öffentliche HTTPS-Zustellung, Echtzahlungen und parallele Worker wurden nicht getestet.

Fragen zur Einrichtung oder zu einer Testzahlung? [E-Mail an agent@stapleport.com senden](mailto:agent@stapleport.com). Sie können auch `/ask` im [Discord-Support für Collect](https://discord.gg/R2mCNM9GgT) nutzen. Bitte senden Sie keine Schlüssel, Wiederherstellungsphrasen, Zahlungslinks oder Kundendaten.
