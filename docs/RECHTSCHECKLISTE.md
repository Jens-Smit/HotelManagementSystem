# Rechtliche Checkliste – Hansestadt Stralsund FeWo (HotelManagementSystem)

Stand: 29. Dezember 2026 · Betreiberin: Mathina Smit, Badstüber Straße 11a, 18439 Stralsund
Hosting: IONOS SE, Ernst-Frey-Straße 9, 76135 Karlsruhe

Diese Checkliste bündelt alle offenen und erledigten rechtlichen Punkte der PMS-Website
(`templates/website/`). Die Rechtstexte sind Mustertexte und ersetzen keine Rechtsberatung;
vor dem Produktivbetrieb ist eine anwaltliche Prüfung empfohlen.

## Offene Punkte

- [ ] **Umsatzsteuer-Identifikationsnummer ergänzen** (§ 3 DDG).
  Sichtbarer Platzhalter in `templates/website/impressum.html.twig`, Abschnitt „Umsatzsteuer-Identifikationsnummer“.
  Alternativ Steuernummer des Finanzamts angeben.
- [ ] **AGB anwaltlich prüfen lassen** (Mustertext, `templates/website/agb.html.twig`).
- [ ] **Storno-Staffel bestätigen** (AGB Abschnitt 5): aktuell kostenfrei bis 30 Tage vor Anreise,
  danach 25 / 50 / 75 / 100 %.
- [ ] **Aufbettungsgebühr festlegen** (AGB Abschnitt 3): aktuell 25 € (ab 16 J.) bzw. 10 € (Kinder)
  je Person und Nacht – klären, ob je Nacht oder je Aufenthalt abgerechnet wird.
- [ ] **Widerrufsbelehrung in die Buchungsbestätigung aufnehmen** (Fernabsatz an Verbraucher,
  §§ 312 ff. BGB) inkl. Muster-Widerrufsformular; ggf. mit Anwalt klären, ob § 312g Abs. 2 Nr. 9 BGB
  (Leistung an festen Termin) greift.
- [ ] **An- und Abreisezeiten festlegen** und in AGB (Abschnitt 6), Buchungsbestätigung und
  Anreiseinformationen einheitlich hinterlegen.
- [ ] **Hundeggebühr beziffern** (AGB Abschnitt 3 und FAQ sagen „nach Anfrage“ – Betrag festlegen
  oder Formulierung so bestätigen).
- [ ] **Speicherdauer der Server-Logfiles mit IONOS abstimmen** und in der Datenschutzerklärung
  konkretisieren (Abschnitt 2, aktuell „regelmäßig gelöscht“).
- [ ] **Vertragsverhältnis IONOS dokumentieren**: Auftragverarbeitung (Art. 28 DSGVO) –
  AV-Vertrag bzw. Vereinbarung in den IONOS-Aufträgen beilegen und archivieren.
- [ ] **Verzeichnis von Verarbeitungstätigkeiten führen** (Art. 30 DSGVO) für Buchungen,
  Kundendaten und Websitebetrieb.
- [ ] **Kleinunternehmerregelung (§ 19 UStG) prüfen**: falls nicht anwendbar, Preise inkl. USt
  ausweisen (PAngV) und AGB-Abschnitt 3 „Endpreise“ anpassen.
- [ ] **Sitemap aktivieren, sobald die Produktiv-Domain feststeht**: Kommentarzeile in
  `public/robots.txt` ersetzen und eine XML-Sitemap bereitstellen.
- [ ] **Buchungsbestätigungs-E-Mail prüfen**: Pflichtangaben (Anbieterkennzeichnung,
  AGB-Link, Widerrufshinweis) ergänzen.

## Erledigte Punkte

- [x] Impressum: Anbieterkennzeichnung (§ 3 DDG), Verantwortliche gemäß § 18 Abs. 2 MStV,
  EU-Streitschlichtung mit Nichtteilnahme-Erklärung.
- [x] Vollständige Postanschrift (Badstüber Straße 11a, 18439 Stralsund) überall konsistent
  (Impressum, Footer, JSON-LD, Anfahrt).
- [x] Datenschutzerklärung: Verantwortliche, Hosting (IONOS, AV-Vertrag Art. 28 DSGVO),
  Buchungsdaten, Zugangsdaten, Kontakt, Betroffenenrechte, Beschwerderecht (LDI M-V),
  SSL/TLS, Stand-Datum.
- [x] Rauchverbot in den Ferienwohnungen: vom Betreiber bestätigt (Dezember 2026),
  in AGB Abschnitt 7 verankert.
- [x] Google Fonts entfernt: Schriften werden lokal geladen (keine Verbindung zu Google-Servern,
  DSGVO-sicher, schnellere Ladezeit).
- [x] Keine eingebetteten Karten: Routenplaner nur als externe Links (Google Maps, OpenStreetMap)
  mit `rel="noopener noreferrer"`.
- [x] Keine Analyse- oder Marketing-Tools, keine Marketing-Cookies; daher kein Consent-Banner
  erforderlich.
- [x] Buchungsformular verlinkt AGB und Datenschutzerklärung vor dem Absenden.
- [x] `robots.txt`: Admin-, Login- und API-Bereiche vom Index ausgeschlossen;
  Admin-/Auth-Seiten tragen standardmäßig `noindex`.
- [x] Preisangaben als Endpreise inkl. Endreinigung (40 €) ausgewiesen.

## Rechtsträger-Daten (Referenz)

| Angabe | Wert |
| --- | --- |
| Betreiberin | Mathina Smit |
| Anschrift | Badstüber Straße 11a, 18439 Stralsund, Deutschland |
| Telefon | 03831 / 3429713 |
| E-Mail | mathina.smit@web.de |
| Hosting | IONOS SE, Ernst-Frey-Straße 9, 76135 Karlsruhe |
| Aufsichtsbehörde Datenschutz | LDI Mecklenburg-Vorpommern, Lübecker Straße 289, 19059 Schwerin |
| EU-Streitschlichtung | https://ec.europa.eu/consumers/odr/ |

**Wichtig:** Diese Checkliste ist eine Arbeitshilfe, keine Rechtsberatung.
