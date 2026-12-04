# Buchhaltungsexport für Tualo Office

## Einrichten

1. `tualo/report-export` als Composer-Paket in die Tualo-Anwendung aufnehmen.
2. `./tm install-sql-report-export --client <CLIENT>` aus der Anwendung ausführen. Für andere Mandanten den Client-Namen ersetzen. Die Migration legt das Dateiarchiv sowie die nullable Fremdschlüsselspalte `blg_pos_rechnung.export_datei` an.
3. Das Ext-JS-Classic-Frontend neu kompilieren (`./tm compile --client <CLIENT>`). Die Ansicht ist über `#report-export` erreichbar. Im Menüeditor kann diese Route als **Buchhaltungsexport** für die Buchhaltungsrollen hinterlegt werden.

Vorausgesetzt werden die vorhandenen, in DS registrierten Views `view_rechnungsausgang_buchhaltung_classic_line_dif` und `view_kundenstammdaten_buchhaltung` mit Leserechten und dem Exporter `DIFX`. Die Exportfelder kommen aus der DS-Konfiguration: Rechnungsspalten `01`–`70` ohne `row_id` und `helperperiod`, alle 74 Kundenspalten in der Reihenfolge des Views. Die Kundenspalten benötigen keine numerischen Namenspräfixe. Die bestehenden Views und DS-Routen werden nicht geändert.

## Benutzung

- **Rechnungsausgang:** Die Liste zeigt nur Positionen von Belegen, die noch keiner Exportdatei oder Altbestandsmarkierung zugeordnet sind. Optional nach Buchungsperiode (`JJJJ-MM`, DS-Feld `helperperiod`) filtern und die gewünschten Positionszeilen auf der aktuellen Seite markieren. Jede Auswahl exportiert den vollständigen Beleg. Für die Datei werden Positionen innerhalb des Belegs je Konto und Steuersatz zusammengefasst, sofern auch ihre übrigen Exportfelder übereinstimmen. `RAD40`-Feld 02 kennzeichnet Rechnungen mit `0`, Stornos anhand von `blg_rejected_rechnung.destination` mit `1` und sonstige Belege mit negativem Bruttobetrag als Gutschriften mit `2`. Bei Stornos und Gutschriften werden Beträge für die Ausgabe umgekehrt. Ergibt sich danach eine negative Positionssumme oder ein negativer Kopfbetrag, wird der gesamte Export mit einer Fehlermeldung abgelehnt. Mehrere markierte Positionen desselben Belegs führen nicht zu doppelten Zeilen. Der Export weist weiterhin alle ursprünglichen Positionen des Belegs derselben Datei zu.
- **Kundenstammdaten:** Exportiert die komplette DS-Sicht ohne Periodenfilter. Die Datei wird ebenfalls archiviert, ohne Rechnungspositionen zuzuordnen.
- **Exporthistorie:** Zeigt alle Exporte des aktuellen Mandanten unabhängig davon, wer sie erstellt hat. Für Historie, Download und Kontenbericht ist weiterhin Leserecht für den jeweiligen DS-Datensatz erforderlich. Ein erneuter Download lädt die archivierten Originalbytes und erzeugt keinen neuen Export.
- **Kontenbericht (PDF):** Einen Rechnungsexport in der Historie auswählen und **Kontenbericht (PDF)** anklicken. Der Bericht summiert je Konto die exportierten RAE40-Nettobeträge (Felder 09 und 12: 0 % und 19 %) anhand der archivierten DIFX-Datei; Stornos und Gutschriften werden entsprechend der Belegart negativ berücksichtigt. Der Buchungszeitraum ist die gespeicherte Filterperiode oder, bei Exporten ohne Filter, der früheste bis späteste Buchungsmonat der zugeordneten Belege. Fehlen dafür Daten, weist der Bericht darauf hin. Kundenexporte und Altbestandsmarkierungen haben keinen Kontenbericht. Die Pug-Vorlage wird über RemotePDF mit dem lokal konfigurierten Browsershot/Chromium gerendert.

Datei und Positionszuordnung werden beim Rechnungsexport gemeinsam gespeichert. Wenn ein Beleg bereits (auch teilweise) zugeordnet ist oder im View nicht vollständig vorliegt, wird der gesamte neue Auftrag abgelehnt. Pro Datei sind bis zu 10.000 Zeilen möglich, beim Rechnungsexport einschließlich RAD40-Köpfen.

## Altbestand markieren

Frühere DS-Downloads haben keine Positionszuordnung. Wenn alle Rechnungen bis zu einer bestimmten Buchungsperiode bereits an die Buchhaltung übergeben wurden, können sie ohne neue Exportdatei markiert werden. Beispiel:

```sh
./tm report-export-mark-legacy --client fb_wvd --through 2026-10
./tm report-export-mark-legacy --client fb_wvd --through 2026-10 --apply
```

Der erste Aufruf zeigt die Anzahl der Belege und Positionen, ohne Daten zu ändern. Erst `--apply` markiert vollständige, bisher unzugeordnete Belege bis einschließlich des letzten Tages der angegebenen Periode. Belege ohne Buchungsdatum oder mit mindestens einer bereits zugeordneten Position bleiben unverändert. Wiederholte Aufrufe erzeugen keinen leeren Historieneintrag. Der Eintrag **Altbestand bis …** ist mit Leserecht für den Rechnungsausgang sichtbar, hat aber keine herunterladbare Datei.

Der bisherige generische DS-Download bleibt unverändert und führt kein Exportarchiv. Für die laufende Nachverfolgung ausschließlich die neue Maske verwenden.

## Integrationstest

`php tests/integration.php` verwendet die Composer-Abhängigkeiten des Pakets. Alternativ kann der Autoloader einer installierten Tualo-Anwendung als Argument übergeben werden. Der Test legt auf `127.0.0.1` ein zufällig benanntes, temporäres Schema mit synthetischen Daten an und löscht es danach. Zugang über `REPORT_EXPORT_TEST_USER` und optional `REPORT_EXPORT_TEST_PASSWORD`.
