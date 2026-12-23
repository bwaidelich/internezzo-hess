# Neue Site aufsetzen

Alle HESS-Websites laufen in einer gemeinsamen Neos-Installation mit einem Backend.

| Site | Package | Zweck |
|---|---|---|
| Master-Site | `Internezzo.HessMaster` | Zentrale Entitäten (Produkte, Dienstleistungen, Standorte, Firmen, Personen). Nicht öffentlich erreichbar. |
| HESS Nutzfahrzeuge | `Internezzo.HessNutzfahrzeuge` | Website und Vorlage für neue Sites |
| weitere, z. B. HESS Bus | `Internezzo.HessBus` | Eigenes Package pro Website, aus der Vorlage geklont |

Die Beispiele unten legen eine Site «Hess Beispiel» an. Alle Befehle werden im Hauptverzeichnis ausgeführt, lokal
jeweils mit vorangestelltem `ddev exec` (bzw. `ddev composer` für Composer).

## 1. Package aus der Vorlage klonen

```bash
./flow hesssite:clone --package-key Internezzo.HessBeispiel
```

Der Befehl kopiert `Internezzo.HessNutzfahrzeuge` und ersetzt den Package-Namen in allen Dateien. Der Content-Export
der Vorlage (`Resources/Private/Content`) wird nicht übernommen. Das neue Package ist danach eigenständig: Spätere
Änderungen an der Vorlage müssen bei Bedarf von Hand übertragen werden.

## 2. Package installieren

```bash
composer require "internezzo/hessbeispiel:@dev"
```

```bash
./flow flow:cache:flush
```

Das Package-Verzeichnis, `composer.json` und `composer.lock` gehören ins Git-Repository.

## 3. Domain bereitstellen

- **Lokal:** `hessbeispiel.hess` in `.ddev/config.yaml` unter `additional_hostnames` ergänzen und `ddev restart` ausführen.
  Die Site ist dann unter `https://hessbeispiel.hess.ddev.site` erreichbar.
- **Server:** DNS-Eintrag, Zertifikat und Webserver so einrichten, dass die Domain auf dieselbe Neos-Installation zeigt.

## 4. Site, Domain und Seitenstruktur anlegen

```bash
./flow hesssite:setup --package-key Internezzo.HessBeispiel --name "Hess Beispiel" --hostname hessbeispiel.hess.ddev.site --languages de,fr,it
```

Angelegt werden die Site, die Domain und pro Sprache die Startseite mit den Übersichtsseiten für Produkte,
Dienstleistungen, Standorte und Personen. Die Seitentitel sind zunächst in allen Sprachen deutsch und müssen übersetzt werden.
Bei `--languages` nur die Sprachen angeben, die die Website wirklich anbietet. Der Befehl ergänzt nur Fehlendes und
kann deshalb gefahrlos wiederholt werden.

## 5. Zentrale Einträge freigeben

1. In der Master-Site ein Produkt oder eine Dienstleistung öffnen und unter «Freigabe pro Site» die neue Site auswählen.
2. Änderung publizieren. Die Freigabe gilt für alle Sprachen des Eintrags.

**Standorte** werden nicht einzeln freigegeben. Ein Standort erscheint auf jeder Site, für die mindestens eines seiner
verknüpften Produkte oder eine seiner Dienstleistungen freigegeben ist. Verknüpft wird am Standort selbst, unter «Produkte»
und «Dienstleistungen». Seine Seite auf der Site entsteht automatisch. Neue Standorte sind verborgen, bis die Redaktion sie
in der Master-Site sichtbar schaltet.

Ein Eintrag erscheint auf einer Site nur in den Sprachen, in denen er existiert. Es gibt keinen Fallback.

Waren Produkte schon freigegeben, bevor die Standortübersicht der neuen Site existierte, werden die Standortseiten so nachgezogen:

```bash
./flow location:syncreferences
```

```bash
./flow flow:cache:flushone --identifier Neos_Fusion_Content
```

## 6. Kontrolle

- Startseite in jeder angebotenen Sprache aufrufen (`/de`, `/fr`, `/it`).
- Freigegebene Produkte und Dienstleistungen erscheinen auf ihren Übersichtsseiten, nicht freigegebene fehlen.
- Die Standortübersicht zeigt die Standorte, die mit diesen Einträgen verknüpft sind.
- Eine Titeländerung in der Master-Site ist nach dem Publizieren sofort auf der neuen Site sichtbar.

---

# Hintergrund

## Erstinstallation

Auf einer leeren Datenbank zuerst die Master-Site anlegen, danach die übrigen Sites, jeweils mit `hesssite:setup`:

```bash
./flow hesssite:setup --package-key Internezzo.HessMaster --name "Hess Master" --hostname hessmaster.hess.ddev.site
```

Die Domain der Master-Site dient nur dem Backend (`/neos`). Alle öffentlichen Seiten antworten dort mit 404.

## Sprache hinzufügen

1. In `Internezzo.HessMaster/Configuration/Settings.yaml` unter `contentDimensions.language.presets` ein Preset ergänzen.
   `values` enthält nur die Sprache selbst, sonst entsteht ein Fallback.
2. `hesssite:setup` für die Master-Site und für jede Site ausführen, die die Sprache anbietet, mit der vollständigen Liste
   bei `--languages`. Name und Domain wie beim ersten Mal angeben.

## Wer darf was

Zentrale Einträge lassen sich nur in der Master-Site anlegen, bearbeiten und löschen. Die Sites lesen sie nur. Das gilt für
alle Rollen, auch für Administratoren, und ist in `Configuration/Policy.yaml` abgesichert. Die Standortseiten der Sites
(`Document.LocationReference`) entstehen automatisch und können dort weder angelegt noch gelöscht werden.

## Neue zentrale Entität

1. Node Type in `NodeTypes/Document` anlegen, mit `Internezzo.HessMaster:Mixin.SiteRelease` als Supertyp. Ohne Freigabe pro
   Site genügt `Internezzo.HessMaster:Mixin.CentralEntity`.
2. Einen Ordner mit `Internezzo.HessMaster:Mixin.EntityFolder` anlegen und in `Document.Homepage` unter `childNodes` eintragen.
3. Labels in `Resources/Private/Translations/de` und `en` ergänzen.
4. `hesssite:setup` für die Master-Site ausführen, damit der Ordner entsteht.

Felder, die in allen Sprachen gleich sein sollen, erhalten im Node Type `options.languageIndependent: true`. Sie werden
beim Speichern und Publizieren automatisch zwischen den Sprachvarianten abgeglichen.

## Zentrale Einträge auf einer Site ausgeben

```
products = ${Internezzo.HessMaster.CentralEntities.releasedFor(site, 'Internezzo.HessMaster:Document.Product')}
```

Der umgebende Cache-Eintrag braucht den Tag des Typs. Nur so wird er bei Änderungen in der Master-Site auf allen Sites geleert:

```
@cache.entryTags.products = ${Neos.Caching.nodeTypeTag('Internezzo.HessMaster:Document.Product', site)}
```

## Tests

```bash
bin/phpunit -c Build/BuildEssentials/PhpUnit/UnitTests.xml DistributionPackages/Internezzo.HessMaster/Tests/Unit
```

```bash
bin/phpunit -c Build/BuildEssentials/PhpUnit/FunctionalTests.xml DistributionPackages/Internezzo.HessMaster/Tests/Functional
```

Die funktionalen Tests verwenden eine SQLite-Datenbank im Arbeitsspeicher. Die lokale Datenbank bleibt unverändert.
