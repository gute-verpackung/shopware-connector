# Changelog

Alle nennenswerten Änderungen an diesem Plugin. Format nach [Keep a Changelog](https://keepachangelog.com/de/1.1.0/), Versionen nach [Semantic Versioning](https://semver.org/lang/de/).

## [1.5.0] - 2026-12-10

### Hinzugefügt
- Rechnungen, Gutschriften und Stornorechnungen, die Sie zu einer Bestellung von Gute Verpackung erstellen, werden automatisch übertragen, so wie Ihr Shop sie ablegt (PDF, ZUGFeRD oder XRechnung). Sie laufen über dieselbe Outbox wie die Versandmeldungen; eine kurze Störung bei Gute Verpackung verliert also nichts.
- Neue Einstellung „Rechnungen und Gutschriften an Gute Verpackung senden“ (standardmäßig an). Ausschalten, wenn Sie Rechnungen lieber per E-Mail schicken.
- Aufrufe bei Gute Verpackung nennen sich `GvSupplierConnector/1.5.0 Shopware/<Version>`, damit Gute Verpackung erkennt, wann ein Update fällig ist.

## [1.4.0] - 2026-12-08

### Geändert
- **Benötigt Shopware 6.7.13 oder neuer** (bisher 6.7.0). Die Produktgruppe wird jetzt über `AbstractProductStreamBuilder::enrichCriteria()` gelesen, das die in 6.7 veraltete Schnittstelle ablöst und erst ab 6.7.13 existiert. Erst Shopware aktualisieren, dann das Plugin.
- Code auf die Konventionen von Shopware 6.7 umgestellt: Service- und Routen-Konfiguration in PHP statt im in 6.7 veralteten XML-Format, Domain-Exceptions mit Fehlercodes, Enums für Konfigurationswerte, readonly-Klassen und kleinere, klar abgegrenzte Services.
- Statische Analyse (PHPStan) und der Shopware-Codestil (PHP-CS-Fixer) eingerichtet; mehr Unit-Tests, darunter Tests, die das Datenformat der Schnittstelle zu Gute Verpackung festschreiben.
- Sonst keine funktionale Änderung: Konfiguration, Datenbanktabellen, geplante Aufgaben, der Konsolenbefehl und die mit Gute Verpackung ausgetauschten Daten bleiben gleich.

### Behoben
- Sendungsnummern werden immer als Text übertragen. Bisher gingen rein numerische Nummern mit bis zu 19 Stellen als JSON-Zahl raus.

## [1.3.1] - 2026-11-13

### Behoben
- Der Abgleich lädt nur noch die Staffeln der gewählten Regel. Shops mit vielen Regelpreisen (z. B. je Lieferzone) luden vorher alle; der Speicherbedarf im Worker sank von 464 MB auf 112 MB.

## [1.3.0] - 2026-09-24

### Hinzugefügt
- Neue Einstellung „Produktbilder übertragen“ (standardmäßig aus): Jeder Abgleich überträgt auch die Bildadressen aller Produkte, Titelbild zuerst, mit Alternativtext und Prüfsumme, damit Gute Verpackung ein Bild nur neu lädt, wenn es sich geändert hat.

## [1.2.0] - 2026-09-24

### Hinzugefügt
- Die maximale Abnahme je Bestellung kann aus dem Shopware-Feld, einem Zusatzfeld oder einer Eigenschaft kommen; eine Zahl im Freitext wie „max. 500 Stück“ genügt.

### Behoben
- Die Kundenauswahl in der Konfiguration zeigte leere Einträge; Kunden erscheinen jetzt mit ihrer E-Mail-Adresse.

## [1.1.0] - 2026-09-24

### Hinzugefügt
- Mit dem Bestand wird die maximale Abnahme je Bestellung übertragen, damit Gute Verpackung die Grenze des Lieferanten im eigenen Shop übernimmt.

## [1.0.1] - 2026-09-23

### Behoben
- Läuft in Shops, die den Verkaufskanal-Kontext-Service dekorieren (z. B. Shopware Commercial B2B); dort schlug vorher jede Aktion des Connectors fehl.

## [1.0.0] - 2026-09-23

### Hinzugefügt
- Preise und Bestand einer dynamischen Produktgruppe gehen stündlich und auf Knopfdruck an Gute Verpackung, unter der Artikelnummer, die Gute Verpackung kennt (Produktnummer, EAN, Herstellernummer oder Zusatzfeld), netto, aus dem Standardpreis oder den Staffeln einer Regel, abzüglich eines optionalen Rabatts.
- Dropshipping-Bestellungen werden jede Minute abgeholt und über den Warenkorb für das Kundenkonto „Gute Verpackung“ angelegt, mit der Lieferadresse des Endkunden. Eine Bestellung entsteht nie doppelt; ein unbekannter, deaktivierter oder nicht lieferbarer Artikel lehnt die ganze Bestellung mit Grund ab.
- Der Versand mit Sendungsnummern wird automatisch zurückgemeldet, auch nach einer Störung bei Gute Verpackung.
- Der Schlüssel geht nur über https (unverschlüsselt nur zu localhost oder einem Rechnernamen ohne Punkt für Testumgebungen).
