# Extension LMS (plateforme d'apprentissage)

Une extension [YesWiki](https://yeswiki.net) qui fait de YesWiki une plateforme d'apprentissage (LMS : Learning Management System).

::: warning
Ceci est une extension de YesWiki. Elle ne fait pas partie du cœur officiellement maintenu de YesWiki.
:::

## Installation

Installez l'extension `lms` depuis l'écran [`/admin/updates`](?admin/updates ':ignore') : l'installer l'active, et les migrations qui suivent créent ce dont elle a besoin. En ligne de commande :

```sh
./yeswicli extension:enable lms
./yeswicli migrate
```

La migration crée, seulement quand ils manquent :

- la liste `ListeOuiNonLms` (oui / non) ;
- les formulaires « LMS Activité » (1201), « LMS Module » (1202), « LMS Parcours » (1203) et « LMS Feuille d'émargement » (1204) ;
- les pages `PageMenuLms` (le menu affiché à gauche des activités), `ProgressDashboard` et `LearnerDashboard`.

## Utilisation

1. Ajoutez des activités en ajoutant des fiches au formulaire « LMS Activité ».
2. Ajoutez des modules au formulaire « LMS Module », en y choisissant leurs activités dans l'ordre.
3. Ajoutez un parcours au formulaire « LMS Parcours », en y choisissant ses modules dans l'ordre.
4. La fiche du parcours présente ses modules ; on y entre par le bouton « Commencer ».

Les activités, modules et parcours sont affichés par les vues de fiche `fiche-1201.twig`, `fiche-1202.twig` et `fiche-1203.twig` de l'extension. Pour en changer la présentation, recopiez-en une dans `custom/templates/core/`. Si vous changez les identifiants des formulaires dans la configuration, renommez ces fichiers en conséquence.

### Composants

| Composant | Ce qu'il affiche |
|:-|:-|
| `{{coursemenu}}` | les modules du parcours, celui de la page déplié en activités (paramètres `moduledebut`, `modulefin`) |
| `{{learnerdashboard}}` | la progression d'un·e apprenant·e dans chaque parcours ; les admins choisissent qui (`selectuser="false"` pour voir le sien) |
| `{{progressdashboard}}` | pour les admins : qui a terminé chaque module et chaque activité d'un parcours (`?course=…`, `?module=…`) |
| `{{quizresults}}` | pour les admins : les résultats des quiz (`course`, `module`, `activity`, `quizId`, `learner`, `onlybest`, `noadmins`, `rawdata`) |

Les handlers `/exportdashboardcsv` (le tableau de bord d'un·e apprenant·e en CSV), `/updateelapsedtime` (corriger le temps passé) et `/lmsraw` (le contenu d'une activité en texte brut) complètent les tableaux de bord.

### Où est enregistrée la progression

Chaque module ou activité ouvert par un·e apprenant·e est un triple `https://yeswiki.net/vocabulary/progress` dont la valeur est un JSON (`course`, `module`, `activity`, `log_time`, éventuellement `elapsed_time`). Les résultats de quiz sont des triples `https://yeswiki.net/vocabulary/lms-quiz-results`, les activités supplémentaires des triples `https://yeswiki.net/vocabulary/lms-extra-activity`. Ce sont les mêmes que sous Doryphore : un wiki mis à jour garde ses progressions.

### API

`/api/lms` décrit les routes : lire, enregistrer et supprimer des résultats de quiz, et savoir si l'apprenant·e connecté·e remplit les conditions de passage d'une activité.

## Configuration

Les paramètres sont dans `lms_config`, modifiables depuis l'écran de configuration :

| Paramètre | Défaut | Rôle |
|:-|:-|:-|
| `activity_form_id`, `module_form_id`, `course_form_id`, `attendance_sheet_form_id` | 1201, 1202, 1203, 1204 | identifiants des formulaires |
| `extra_activity_enabled` | false | activités supplémentaires (ateliers, webinaires) dans les tableaux de bord |
| `activity_navigation_conditions_enabled` | false | conditions de passage (réaction, quiz, fiche remplie) |
| `save_progress_for_admins` | false | enregistrer aussi la progression des admins |
| `display_activity_title` | true | afficher le titre en tête de chaque activité |
| `tabs_enabled` | false | `MonActivite2`, `MonActivite3` comptent comme `MonActivite` |
| `module_image_size_in_course` | 400 | taille des images des modules sur la fiche du parcours |
| `use_only_custom_elapsed_time`, `display_activity_elapsed_time` | false, true | temps affichés dans le tableau de bord de l'apprenant·e |
| `show_activities_without_context_or_learner` | true | afficher une activité hors de tout parcours |
| `learner_form_id`, `learner_mail_field` | 1000, bf_mail | fiche de profil des apprenant·es, quand il y en a une |
| `progress_dashboard_filters` | | champs de la fiche de profil proposés comme filtres du tableau de bord des progressions, séparés par des virgules |

## Import depuis un autre wiki (administrateurices système)

L'extension importe des parcours, avec leurs modules et leurs activités, depuis un autre YesWiki qui a l'extension LMS. Il faut un accès en ligne de commande au serveur, l'URL du wiki distant et, si son API n'est pas publique, un de ses tokens d'API (`api_allowed_keys` dans sa configuration).

```sh
./yeswicli lms:import-courses URL-DISTANTE TOKEN
./yeswicli lms:import-courses -h
```

La commande vous guide ensuite. Les vidéos peuvent être recopiées sur une instance PeerTube si `peertube_url`, `peertube_user`, `peertube_password` et `peertube_channel` sont renseignés dans `yeswiki.config.php`.
