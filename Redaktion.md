# KI-Sichtbarkeit – Kurzanleitung für die Redaktion

Die GEO-Ampel zeigt Ihnen beim Bearbeiten einer Seite, wie gut KI-Suchmaschinen und Assistenten (ChatGPT, Perplexity,
Google-KI-Übersichten, Claude) die Seite finden, verstehen und zitieren können – und was Sie verbessern können.
Sie ergänzt die SEO-Ampel: Die SEO-Ampel prüft Titel, Beschreibung und Keyword für Google, die GEO-Ampel prüft, ob die
Seite gute, zitierbare Antworten gibt. Dass ein Assistent eine Seite zitiert, kann niemand versprechen.

## Wo finde ich die Ampel?

1. **Seiteneigenschaften → Reiter „KI-Sichtbarkeit“:** Ampel, Punkte und alle Prüfpunkte. Mit „Erneut prüfen“ wird die
   Seite sofort neu geprüft. Darunter zwei Schalter (siehe unten) und ein Link zur Markdown-Fassung – so liest ein
   KI-Agent Ihre Seite.
2. **Seitenmodul („Page“):** Über den Inhalten steht ein Kasten „KI-Sichtbarkeit“ mit den wichtigsten offenen Punkten.
   Nach Änderungen steht dort kurz „Inhalt geändert – wird neu geprüft …“; der Kasten aktualisiert sich von selbst.
3. **Modul „KI-Sichtbarkeit“** (links unter „Web“): alle Seiten mit Ampel, Besuche von KI-Crawlern und die Crawler-Regeln.

## Was bedeuten die Farben?

| Ampel | Symbol | Bedeutung |
|---|---|---|
| Grün | ✓ | **Gut** – die Seite ist gut zitierbar. |
| Gelb | ! | **Verbesserungswürdig** – brauchbar, aber mit Luft nach oben. |
| Rot | ✕ | **Probleme** – zu wenig Text, gesperrt oder auf noindex. |
| Grau | i | **Hinweis** – zählt nicht mit. |

Kurze Pflichtseiten (Impressum, Datenschutz, Kontakt) werden fast immer rot – das ist in Ordnung, dort zählt die
Ampel nicht.

## So machen Sie eine Seite gut zitierbar

1. **Erst antworten, dann erklären.** Der erste Absatz fasst die Seite in einem bis drei Sätzen zusammen (bis 80 Wörter).
2. **Zwischenüberschriften als Fragen**, wie Studieninteressierte sie stellen: „Wie lange dauert das Studium?“,
   „Was kostet das Studium?“. Direkt darunter steht die kurze Antwort (bis 70 Wörter), danach die Details.
   Ab zwei solchen Fragen erzeugt die Seite automatisch FAQ-Daten für Suchmaschinen.
3. **Konkrete Zahlen:** Dauer, Kosten, Termine, Fristen, ECTS. Konkrete Fakten werden häufiger zitiert als allgemeine Aussagen.
4. **Listen und Tabellen** für Schritte, Kosten oder Vergleiche.
5. **Kurze Absätze** – ein Gedanke pro Absatz.
6. **Quellen verlinken**, wo Sie sich auf Regeln oder Studien beziehen (z. B. Prüfungsordnung, KMK, Akkreditierungsrat).
7. **Aktuell halten:** Nach einer inhaltlichen Prüfung im Reiter „Metadaten“ das Feld „Zuletzt aktualisiert“ setzen.
8. **Artikel** (Neuigkeiten, Ratgeber): Schalter „Als Artikel auszeichnen“ einschalten und im Reiter „Metadaten“ den
   Autor eintragen.

## Die zwei Schalter im Reiter „KI-Sichtbarkeit“

- **Als Artikel auszeichnen:** für Neuigkeiten, Ratgeber, Blogbeiträge. Die Seite bekommt strukturierte Daten
  „Artikel“ mit Autor und Datum.
- **Für KI-Agenten weglassen:** Die Seite erscheint nicht in der llms.txt und hat keine Markdown-Fassung. Sie bleibt
  für Besucher und Google ganz normal sichtbar. Für interne oder unwichtige Seiten.

Versteckte Seiten, Seiten mit Zugriffsbeschränkung und Seiten auf „noindex“ werden ohnehin nie für KI-Agenten aufgeführt.

## Studiengänge, News und andere Detailseiten

Wenn die Web-Administration Detailseiten eingerichtet hat (z. B. alle Studiengänge des Studiengang-Finders), stehen sie
im Modul **KI-Sichtbarkeit → Seiten** unten unter **„Datensatz-Detailseiten“** mit eigener Ampel. Sie werden auch in
der `llms.txt` aufgeführt; nach der Prüfung steht ihr Text in der `llms-full.txt`. Text, Titel und Beschreibung pflegen
Sie im Datensatz (z. B. im Studiengang), nicht in der Plugin-Seite.

## Pro-Funktionen und Lizenz

Einige Teile gehören zu **Mignuti SEO + GEO Pro**: die GEO-Ampel je Seite, die Statistik der KI-Besuche und die Detailseiten
aus Datensätzen. Die KI-Crawler-Regeln, llms.txt, die Markdown-Fassungen und die strukturierten Daten gibt es immer.

- Ohne Lizenz sind die Pro-Teile ausgeblendet; am Ende des Moduls steht in der Karte **„Mignuti SEO + GEO Pro –
  Lizenz“**, was dazukommt. Ihre Daten und Einstellungen bleiben dabei erhalten.
- Den Lizenzschlüssel trägt die Web-Administration ein (System-Maintainer) – ein Schlüssel gilt für SEO und GEO.
- Auf Staging- und Entwicklungssystemen sind die Pro-Funktionen ohne Schlüssel frei.

## Häufige Fragen

**Kann ich eine versteckte Seite vor dem Veröffentlichen prüfen?** Ja – auch versteckte Seiten werden geprüft.

**Muss ich die Seite speichern?** Die Ampel prüft die gespeicherte Seite. Nach dem Speichern „Erneut prüfen“ klicken.

**Was ist die llms.txt?** Ein kurzes Inhaltsverzeichnis der Website für KI-Werkzeuge. Sie entsteht automatisch – Sie
müssen nichts tun.

**Wer legt fest, welche KI-Crawler die Website lesen dürfen?** Das stellt die Administration in den Site-Einstellungen
ein (Kategorie „Mignuti GEO“). Das Modul „KI-Sichtbarkeit“ → Reiter „Crawler“ zeigt den aktuellen Stand.
