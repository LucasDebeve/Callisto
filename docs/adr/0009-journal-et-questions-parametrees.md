# 0009 — Journal des QCM, graine et questions paramétrées

Date : 2026-11-14 · Statut : accepté

## Contexte
Un QCM passé à la maison ne peut pas empêcher l'entraide ni l'usage d'un outil d'IA. On veut réduire
l'intérêt de la copie et donner à l'enseignant de quoi interpréter un résultat surprenant, sans transformer
l'outil en dispositif de surveillance ni prétendre à une protection.

## Décisions
- **Questions paramétrées** : gabarits évalués par ExpressionLanguage (déjà disponible, n'exécute aucun code
  PHP). L'import les valide par 40 tirages. Une réponse copiée d'un camarade est fausse.
- **Graine** : tout l'aléa d'une tentative provient d'un générateur Xoshiro256** seedé, consommé dans un ordre
  fixe (`AttemptComposer`). Graine et liste de la banque sont conservées ; l'instantané reste la référence.
- **Journal** : les temps viennent du serveur (affichage → réponse), stockés en millisecondes (les colonnes
  TIMESTAMP de Doctrine perdent les fractions de seconde). Le navigateur signale seulement des événements
  d'une liste fermée, bornés en nombre.
- **Navigation sans rechargement** entre les questions (contrôleur Stimulus `quiz`), indispensable pour que
  le plein écran survive au passage d'une question à l'autre ; les mêmes formulaires marchent sans JavaScript.
- **Copie de l'énoncé désactivée** : simple frein, documenté comme tel et jamais présenté comme une protection.
- **Indices, pas verdicts** : visibles par l'enseignant seul, sans effet automatique sur la correction ou les
  validations. L'élève est informé de ce qui est enregistré.

## Conséquences
Données supplémentaires sur des mineurs (IP, navigateur, journal) : même durée de conservation que le compte,
incluses dans l'export RGPD, mentionnées dans les mentions légales — à faire valider avec le DPD.
Les seuils de l'analyse sont des constantes de `AttemptAnalysis`, à ajuster après la classe pilote.
