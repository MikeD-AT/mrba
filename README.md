# mrba
Mike's Role Based Access - Wordpress Plugin für die rollenbasierte Zugriffsverwaltung

Dieses Plugin erstellt die Seite "Einstellungen > MRBA" im Backend. Hier können Regeln der Form

    Rolle    Benutzer    Slug    "erlaubt | verboten"

eingetragen werden. Diese Regeln
- machen Menüpunkte sichtbar/unsichtbar, die zu den konfigurierten Slugs führen
- erlauben/verbieten den direkten Zugriff auf die konfigurierten Slugs

Die Abarbeitung der Regeln erfolgt in der Reihenfolge wie angezeigt und wird nach dem ersten Fund von Rolle, Benutzername und slug beendet.

Beispiel:

    Gast    0    anmelden    erlaubt
    *       *    anmelden    verboten
    Gast    0    abmelden    verboten

- Nur unangemeldete "Benutzer" sehen die Seite "..../anmelden" und den dazu gehörenden Menü-Eintrag
- Unangemeldete "Benutzer" sehen die Seite "..../abmelden" und den dazu gehörenden Menü-Eintrag nicht
