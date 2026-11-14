# Format des fichiers de contenu

Les cours, exercices, questions de QCM et le référentiel sont des fichiers Markdown et YAML dans un dépôt
Git (EC1). L'application ne propose aucun éditeur : on modifie les fichiers, la CI du dépôt de contenus
les valide, puis l'enseignant publie depuis l'espace enseignant (page **Contenus**) ou en ligne de commande.

```bash
php bin/console callisto:content:import /chemin/du/depot --check   # valider sans base (CI du dépôt de contenus)
php bin/console callisto:content:import /chemin/du/depot           # rapport, confirmation, publication
```

Un exemple complet se trouve dans `content/`.

## Arborescence

```
niveaux.yaml
<niveau>/                     # dossier nommé comme le code du niveau (snt, premiere, terminale)
  <dossier-du-theme>/
    theme.yaml
    <dossier-du-chapitre>/
      chapitre.yaml           # chapitre + ses savoirs, savoir-faire et compétences
      cours/*.md
      exercices/*.md          # énoncé ; corrigé facultatif dans <nom>.corrige.md
      qcm/*.yaml              # une banque de questions par fichier, rattachée à un savoir
      fichiers/**             # pièces jointes et images
```

Les noms de dossiers ne servent qu'au rangement (préfixez-les par un numéro pour l'ordre). Seuls les
**codes** comptent : ce sont des identifiants stables. Renommer un titre ou réécrire un cours ne fait
jamais perdre une validation. Un code : minuscules, chiffres, `.`, `-` ou `_`, unique dans tout le dépôt.

## niveaux.yaml

```yaml
niveaux:
  - code: snt
    titre: SNT (Seconde)
  - code: premiere
    titre: NSI Première
```

## theme.yaml

```yaml
code: snt-internet
titre: Internet
description: Comment les données circulent d'une machine à l'autre.   # facultatif
ordre: 1                                                               # facultatif
```

## chapitre.yaml

```yaml
code: snt-internet-protocoles
titre: Adresses et protocoles
ordre: 1
elements:
  - code: snt-int-adresse-ip
    type: savoir                 # savoir | savoir-faire | competence
    titre: Connaître le rôle d'une adresse IP
    description: ...             # facultatif
    seuil: 100                   # savoirs : % de bonnes réponses pour valider (défaut 100)
    questions_par_tentative: 10  # savoirs : questions tirées à chaque tentative (défaut 10)
    prerequis: []                # codes d'éléments, éventuellement d'autres chapitres ou thèmes
    position: { x: 0, y: 1 }     # facultatif : force la place de l'étoile (colonne, ligne)
```

Règles vérifiées à l'import :

- les prérequis existent et le graphe ne contient **aucun cycle** ;
- ne mettre que les dépendances certaines, fondées sur le programme officiel ;
- la position est calculée automatiquement de gauche à droite à partir du graphe ; `position` n'est jamais obligatoire.

## Cours (`cours/*.md`)

```markdown
---
code: snt-cours-adresses-paquets
titre: Adresses IP et paquets
ordre: 1
savoirs: [snt-int-adresse-ip, snt-int-paquets]   # savoirs travaillés : lien vers leur QCM
---
## Une adresse pour chaque machine

Texte, **gras**, listes, tableaux, citations...
```

Rendu pris en charge : titres (le titre du cours est en en-tête, commencer à `##`), listes, tableaux,
citations, images, code avec coloration (` ```python `).

**L'HTML brut est interdit** : toute balise est signalée comme erreur à l'import.

### Liens internes

| Lien | Cible |
|---|---|
| `[texte](cours:CODE)` | un cours |
| `[texte](exercice:CODE)` | un exercice |
| `[texte](qcm:CODE_DU_SAVOIR)` | le QCM d'un savoir |
| `[texte](fichier:tp.pdf)` | une pièce jointe du dossier `fichiers/` du chapitre |
| `![description](fichier:schema.svg)` | une image du dossier `fichiers/` du chapitre |

Un lien interne vers une cible absente est une erreur. Les liens externes doivent être en `https://`.

### Pièces jointes

Extensions acceptées : images (`png`, `jpg`, `gif`, `svg`, `webp`), `pdf`, `py`, `txt`, `csv`, `zip`,
`odt`, `ods`, `odp`, `md`, `json`, `html`, `css`, `js`, `sql`, `db` ; 20 Mo au plus.
Les images sont publiques (elles illustrent les cours) ; les autres fichiers exigent une connexion et
sont toujours téléchargés, jamais affichés dans la page.

## Exercices (`exercices/*.md`)

```markdown
---
code: snt-ex-decoupage
titre: Découper un message
ordre: 1
corrige_publie: true          # le corrigé n'est visible que si true
elements: [snt-int-paquets]   # facultatif
---
Énoncé en Markdown.
```

Le corrigé, facultatif, est dans le fichier voisin `<même nom>.corrige.md` (Markdown sans en-tête).
L'élève le dévoile volontairement avec le bouton « Afficher le corrigé ».

## Banques de QCM (`qcm/*.yaml`)

```yaml
savoir: snt-int-tcp           # un savoir (pas un savoir-faire ni une compétence)
questions:
  - code: snt-tcp-q1          # identifiant stable de la question
    type: unique              # unique | multiple | courte
    enonce: Quel est le rôle principal du protocole TCP ?
    choix:
      - texte: Garantir que tous les paquets arrivent
        juste: true
      - texte: Donner une adresse à chaque machine
    explication: Affichée avec la correction.

  - code: snt-paq-q2
    type: unique
    enonce: "Combien de paquets sont créés ?"
    code_source: |            # extrait de code affiché sous l'énoncé (facultatif)
      message = "BONJOUR"
      print(len([message[i:i + 3] for i in range(0, len(message), 3)]))
    langage: python           # défaut : python
    choix: [...]

  - code: snt-tcp-q3
    type: courte
    enonce: Quel sigle désigne ce protocole ?
    reponses_acceptees: ["TCP", "Transmission Control Protocol"]
```

Règles : `unique` a exactement une bonne réponse et au moins deux choix ; `multiple` au moins une bonne
réponse ; `courte` au moins une réponse acceptée. Les réponses courtes sont comparées sans tenir compte
de la casse ni des espaces en trop (EQ7). L'énoncé, les choix et l'explication sont en Markdown.

À chaque tentative, l'application tire `questions_par_tentative` questions au hasard et mélange l'ordre
des questions et des réponses. Un savoir sans question n'a pas de QCM (avertissement à l'import).

### Questions paramétrées

Une question peut tirer ses propres valeurs pour chaque élève et chaque tentative : la conversion de 173
pour l'un, de 205 pour l'autre ; un programme dont les noms de variables et les nombres changent. Une
réponse recopiée d'un camarade ne sert donc à rien.

```yaml
  - code: prem-bin-p1
    type: courte
    enonce: Écris {{ n }} en base 2 (sans préfixe).
    parametres:
      n: { entier: [128, 255] }        # entier compris entre 128 et 255 (option : pas: 5)
    calculs:
      b: "base(n, 2)"                  # valeurs dérivées, évaluées dans l'ordre
    reponses_acceptees: ["{{ b }}", "0b{{ b }}"]
    explication: "{{ n }} s'écrit `{{ b }}` en base 2."

  - code: prem-bou-p1
    type: unique
    enonce: Qu'affiche ce programme ?
    code_source: |
      {{ v }} = {{ d }}
      for {{ i }} in range({{ k }}):
          {{ v }} = {{ v }} + {{ a }}
      print({{ v }})
    parametres:
      v: { nom: [total, somme, acc] }               # un identifiant parmi la liste
      i: { nom: [i, j, n], different_de: [v] }      # jamais le même que v
      d: { entier: [1, 5] }
      k: { entier: [3, 7] }
      a: { entier: [2, 9] }
    calculs:
      r: "d + k * a"
    choix:
      - texte: "{{ r }}"
        juste: true
      - texte: "{{ r - a }}"
      - texte: "{{ r + a }}"
```

- Un paramètre se définit par **une** clé : `entier: [min, max]` (avec `pas` facultatif), `choix: [...]`
  (valeurs quelconques) ou `nom: [...]` (identifiants). `different_de` cite des paramètres déclarés avant.
- `{{ expression }}` peut apparaître dans l'énoncé, l'extrait de code, les choix, les réponses acceptées et
  l'explication. Les expressions acceptent `+ - * / % **`, les comparaisons, `and`/`or`/`not`, `~` (mise bout
  à bout de textes), `a ? b : c` et les fonctions : `base(n, b)`, `entier(texte, b)`, `pad(texte, largeur)`,
  `div(a, b)` (division entière), `abs`, `min`, `max`, `str`, `upper`, `lower`, `len`. Elles ne peuvent rien
  exécuter d'autre. Un booléen s'affiche `True`/`False`, comme en Python.
- Les liens internes ne sont pas permis dans une question paramétrée.
- **L'import essaie chaque question paramétrée avec 40 tirages** : une expression invalide, deux choix qui
  deviennent identiques pour certaines valeurs (il donne alors un exemple), une réponse acceptée vide ou une
  erreur de Markdown bloquent la publication. Un avertissement signale des paramètres qui ne changent jamais
  l'énoncé.
- La banque de QCM de l'espace enseignant montre un exemple ; chaque tentative garde les valeurs tirées.

### Reconstitution de ce qu'a vu l'élève

Le tirage des questions, leur ordre, l'ordre des propositions et les valeurs des questions paramétrées
découlent d'une **graine** enregistrée avec la tentative. Avec la même banque, la même graine redonne
exactement la même tentative ; la page de la tentative dans l'espace enseignant indique si c'est encore le
cas. La tentative conserve en plus un instantané complet, qui fait foi si la banque a changé depuis.

## Ce que fait la publication

- Rapprochement par code : un élément modifié garde ses validations.
- Un élément, cours, exercice ou question qui disparaît est **archivé**, jamais supprimé (EC5) : il reste
  visible dans l'historique des élèves.
- Le rapport (compteurs, avertissements, erreurs, éléments archivés) est affiché avant toute publication ;
  rien n'est publié tant qu'il reste une erreur.

## CI du dépôt de contenus (M9)

Exemple de workflow pour le dépôt de contenus, qui réutilise l'image de l'application :

```yaml
name: Contenus
on: [push, pull_request]
jobs:
  valider:
    runs-on: ubuntu-24.04
    steps:
      - uses: actions/checkout@v4
      - run: >
          docker run --rm -v "$PWD:/content:ro" -e APP_SECRET=ci
          -e DATABASE_URL=postgresql://x:x@localhost/x?serverVersion=16
          ghcr.io/lucasdebeve/callisto-app:latest
          php bin/console callisto:content:import /content --check
```
