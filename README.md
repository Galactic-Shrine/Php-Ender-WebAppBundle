# WebAppBundle

Part of Galactic-Shrine Ender Framework alpha.7. See `../Php-Ender-Documentation/WEBAPP-ODYSSEY.md` in the Documentation project.

Composer charge les classes de `GalacticShrine\Ender\WebAppBundle\` depuis `src/`. Les vues Odyssey (`Templates/`), les catalogues (`Translate/`) et les ressources du sélecteur (`resources/language-selector/`) restent à la racine du package, que celui-ci soit installé depuis une archive ou lié par Composer.

## Pages d’erreur publiques

`WebKernel` rend en production les erreurs natives 4xx et 5xx négociées en HTML. Il utilise d’abord la vue `Errors/<statut>.odyssey` sous la racine Odyssey de l’application, puis la vue dédiée du package, `Default.odyssey` et enfin le HTML minimal. Les vues Odyssey du package partagent `Templates/Errors/Layout.odyssey` et utilisent les libellés publics des catalogues Ender. Une application qui utilise directement `WebAppFactory` peut appeler `EnablePublicErrorPages()` lors de son démarrage en production. [Configuration et exemple Odyssey](../Php-Ender-Documentation/WEBAPP-ODYSSEY.md#pages-derreur-publiques)

Les 37 vues dédiées couvrent les statuts attribués et en usage au 13 décembre 2026. [Registre IANA des statuts HTTP](https://www.iana.org/assignments/http-status-codes/http-status-codes.xhtml)

| Série | Vues dédiées | Statuts pris en charge par la vue générique en l’absence de vue du projet |
|---|---|---|
| 4xx | 400, 401, 403–417, 421–426, 428, 429, 431, 451 | 402 réservé, 418 inutilisé et réservé, 419–420, 427, 430, 432–450 et 452–499 non attribués |
| 5xx | 500–508, 511 | 510 obsolète, 509 et 512–599 non attribués |

La vue générique reprend le code HTTP réel de la réponse. Le 402 reste réservé à un usage futur d’après sa définition, et le 418 est réservé avec le libellé `(Unused)`. [RFC 9110, sections 15.5.3 et 15.5.19](https://www.rfc-editor.org/rfc/rfc9110.html#section-15.5.3)

## Choix de la langue dans une session Web

`LocaleSelector` reçoit la liste des langues activées et une fabrique de `SessionManager`. La variante `Local()` utilise le stockage de sessions sur fichiers, hors de la racine publique. Choisir un nom de cookie distinct par application et un cookie `__Host-` sécurisé en HTTPS.

Appeler `Handle()` avant le noyau Web et résoudre la locale à partir de `LocaleSelector::ATTRIBUTE`, puis de la préférence applicative et du défaut configuré. Le template Odyssey appelle `{{ locale | language_selector }}`. Le thème actif peut définir `--locale-accent`, `--locale-surface` et `--locale-text`. La politique CSP de la page autorise ses ressources locales (`style-src`, `script-src`, `img-src`) et `form-action 'self'`.

Le composant réserve `POST /_locale` et les ressources fixes sous `/_locale/`. La sélection exige une requête de même origine et redirige vers un chemin local. La session ne contient que la préférence de langue, et le composant ne crée de session qu’après une sélection valide. Le HTML est servi en cache privé sans stockage. Les API sans état utilisent leur noyau habituel.

Les notices Bootstrap Icons et flag-icons sont fournies dans `resources/language-selector/`, avec les SVG de la liste de langues d’origine.

Chaque choix affiche le nom traduit dans la langue de l’interface, suivi du libellé natif de l’application entre parenthèses. Le sélecteur charge les catalogues JSON `Translate/LocaleName.<langue>.json`. Pour une autre langue, le composant utilise Intl si disponible, puis le nom fourni par l’application.

Le JSON est la source de référence du domaine `LocaleName`. Le package livre aussi les mêmes catalogues en `.yaml`, `.xml` et `.xlf` (XLIFF 1.2). Pour charger une représentation séparément, utiliser `TextManager::loadDirectory()` avec le domaine `LocaleName` et l’extension choisie. Les appels utilisant le domaine historique `locale-name` peuvent passer `domainAliases: ['LocaleName' => 'locale-name']`. YAML utilise `ext-yaml`, et XML et XLIFF utilisent `ext-dom`.

Après une modification du JSON, régénérer les trois formats depuis la racine du dépôt.

```sh
php tools/generate-locale-catalogues.php
```
