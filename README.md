# Gute Verpackung Connector

Plugin für Shopware 6.7 (ab 6.7.13). Es verbindet Ihren Shop mit Gute Verpackung:

- **Preise und Bestand** der gewählten Produkte gehen stündlich an Gute Verpackung, mit dem Bestand auch die maximale Abnahme je Produkt (aus dem Shopware-Feld, einem Zusatzfeld oder einer Eigenschaft – einstellbar)
- **Produktbilder** (optional, Einstellung „Produktbilder übertragen“): Gute Verpackung übernimmt sie nur für ausdrücklich freigegebene Artikel
- **Dropshipping-Bestellungen** von Gute Verpackung werden jede Minute abgeholt und bei Ihnen als normale Bestellung angelegt, mit der Lieferadresse des Endkunden
- **Versand** samt Sendungsnummer meldet das Plugin automatisch zurück, sobald Sie die Lieferung auf „Versendet" setzen
- **Rechnungen und Gutschriften** zu Bestellungen von Gute Verpackung überträgt das Plugin automatisch (abschaltbar in der Konfiguration)

Ihr Shop muss dafür nicht von außen erreichbar sein. Das Plugin ruft Gute Verpackung auf, nicht umgekehrt.

## Einrichtung

1. **Installieren:** *Erweiterungen > Meine Erweiterungen > Erweiterung hochladen*, dann `GvSupplierConnector.zip` wählen, installieren und aktivieren.
2. **Kundenkonto anlegen**, falls noch nicht vorhanden: *Kunden > Kunde anlegen*, zum Beispiel „Gute Verpackung GmbH". Es gelten dessen Preise, Rabatte und Zahlungsbedingungen.
3. **Produktgruppe anlegen:** *Kataloge > Dynamische Produktgruppen*. Wählen Sie die Artikel, die Gute Verpackung bei Ihnen bezieht, nach Kategorie, Hersteller, Eigenschaft oder einzeln.
4. **Konfigurieren:** *Erweiterungen > Meine Erweiterungen > Gute Verpackung Connector > Konfigurieren*.
   - Schlüssel eintragen (beginnt mit `gvp_`). Sie erstellen ihn im Lieferantenportal von Gute Verpackung unter „Anbindung“.
   - Produktgruppe, Artikelnummer (die Nummer, unter der Gute Verpackung Ihre Artikel führt), Preisbasis und gegebenenfalls Rabatt wählen
   - Für Bestellungen: Verkaufskanal, das Kundenkonto aus Schritt 2, Zahlungsart (z. B. Rechnung) und Versandart wählen, dann „automatisch übernehmen" einschalten
   - **Speichern**
5. **Prüfen:** Auf derselben Seite der Reihe nach klicken:
   1. *Verbindung testen*: Zeigt, als welcher Lieferant Sie verbunden sind und ob Preise, Bestand und Bestellungen bei Gute Verpackung über Ihr System laufen. Das stellen Sie im Lieferantenportal unter „Anbindung“ ein.
   2. *Probelauf Abgleich*: Nichts wird geändert. Die Antwort nennt Artikelnummern, die Gute Verpackung nicht kennt, und Preissprünge über 10 %.
   3. *Jetzt abgleichen*.

Danach läuft alles von selbst. Voraussetzung ist, dass bei Ihnen die geplanten Aufgaben laufen (Shopware-Standard: Message-Queue-Worker bzw. `scheduled-task:run`).

## Wie Bestellungen ankommen

- Die Bestellung läuft auf das Kundenkonto „Gute Verpackung", geliefert wird an den Endkunden. Im internen Kommentar steht die Bestellnummer von Gute Verpackung.
- Weicht Ihr Preis von dem ab, womit Gute Verpackung rechnet, steht auch das im internen Kommentar. Die Bestellung wird trotzdem angelegt.
- Gibt es eine Artikelnummer bei Ihnen nicht, oder ist der Artikel deaktiviert oder nicht in der Menge bestellbar, lehnt das Plugin die **ganze** Bestellung mit Grund ab. Gute Verpackung sieht das sofort.
- Ist Gute Verpackung kurz nicht erreichbar, wiederholt das Plugin den Vorgang. Eine Bestellung wird dabei nie doppelt angelegt.

## Hilfe

In der Konfiguration zeigt „Antwort von Gute Verpackung anzeigen" den letzten Abgleich und den letzten Bestellabruf im Detail. Für den Support:

```
bin/console gv-connector:run test
bin/console gv-connector:run sync --dry-run
bin/console gv-connector:run fetch
```

---

## Für Entwickler

Shopware selbst kommt aus der Installation, in der das Plugin liegt (`custom/plugins/GvSupplierConnector`), oder aus `SHOPWARE_ROOT`. Im Plugin-Verzeichnis:

```
../../../vendor/bin/phpunit   # Unit-Tests, ohne Shopware-Kernel
phpstan analyse               # Level 8 wie der Shopware-Core
php-cs-fixer check            # Codestil von shopware/shopware
```

- Aufbau: `Api` (Client der Gute-Verpackung-Schnittstelle, Admin-Aktionen), `Config` (typisierte Plugin-Konfiguration), `Sync` (Preise, Bestand, Bilder), `Order` (Bestellungen abholen und anlegen), `Shipment` (Versandmeldungen und Belege über eine Outbox), `ScheduledTask`, `Command`
- Admin-Assets werden vorab mit dem Vite-Build einer Shopware-6.7-Installation gebaut und liegen in `src/Resources/public`
- Paket: `shopware-cli extension zip . --disable-git --output-directory dist`
- Schnittstelle: `https://www.gute-verpackung.de/api/gv-supplier/*`, API-Version 1 (`ConnectorClient::API_VERSION`)

## Lizenz

Der Quellcode ist zur Transparenz öffentlich: Sie sehen genau, was das Plugin tut und welche Daten es überträgt. Nutzung nur zur Anbindung an Gute Verpackung, siehe [LICENSE](LICENSE).
