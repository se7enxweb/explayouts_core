# Der Inhaltsdienst: Inhalte für Layouts, zuerst als Entwurf

`expLayoutsCoreContentService` legt die Inhaltsobjekte an, die Layouts zeigen (eine Landingpage, ihre Artikel, die
Ordner einer neuen Website), und ändert sie, und zwar als **Entwürfe**; veröffentlicht wird in einem eigenen Schritt,
und gelesen wird in derselben Form. Der Website-Aufbau der Konsole, das tron-Programm "layouts" und eigener Code
nutzen ihn; keiner davon braucht einen KI-Anbieter.

- **Zuerst der Entwurf.** `put()` schreibt eine Entwurfsversion; veröffentlicht wird nur mit `publish()` (oder
  `put()` mit `publish`). `publish()` führt die Kernel-Operation content/publish als der Benutzer aus; ein
  Freigabe-Workflow hält die Version an (`status: pending`) wie jede Veröffentlichung im Editor.
- **Richtlinien des Benutzers:** Anlegen braucht content/create im Elternknoten für Klasse und Sprache, Ändern und
  Veröffentlichen content/edit, Lesen content/read; den Entwurf eines anderen Benutzers veröffentlicht der Dienst
  nicht.
- **Idempotent über die Remote-ID.** Werte, die das Objekt schon hat, schreiben nichts (`action: unchanged`); ein
  offener Entwurf desselben Benutzers wird geändert, nicht gestapelt.
- **Geprüfte Eingaben** (`expLayoutsCoreContentFields`, ohne Datenbank): unbekannte und Pflichtfelder, Längen,
  Auswahloptionen, Klartext ohne Markup, sichere Links, Zahlen, Datumsangaben. Rich Text (ezxmltext) ist HTML, über
  eine Positivliste bereinigt und mit `expLayoutsCoreSiteSpecXmlText` umgewandelt.
- **Probeläufe** prüfen alles und liefern den Diff; nichts wird geschrieben, kein Link registriert.
- **Alles oder nichts** (eine Transaktion je Entwurf), **protokolliert** (`data.explayouts_core.content.change`).

Felder, Antworten, Fehlercodes und Tests: siehe [CONTENT_SERVICE.md](CONTENT_SERVICE.md); die Namen sind in beiden
Sprachen dieselben.

---

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved. Licensed under the GNU General Public
License v2.0 (or any later version).
