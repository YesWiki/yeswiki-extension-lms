# LMS extension (learning platform)

A [YesWiki](https://yeswiki.net) extension that turns YesWiki into a learning management system.

::: warning
This is a YesWiki extension. It is not part of the officially maintained YesWiki core.
:::

## Install

Install the `lms` extension from the [`/admin/updates`](?admin/updates ':ignore') screen: installing it switches it on, and the migrations that follow create what it needs. From a shell:

```sh
./yeswicli extension:enable lms
./yeswicli migrate
```

The migration creates, only when they are missing:

- the `ListeOuiNonLms` value list (oui / non);
- the "LMS Activité" (1201), "LMS Module" (1202), "LMS Parcours" (1203) and "LMS Feuille d'émargement" (1204) forms;
- the `PageMenuLms` (the menu shown beside activities), `ProgressDashboard` and `LearnerDashboard` pages.

## Usage

1. Add activities as entries of the "LMS Activité" form.
2. Add modules to the "LMS Module" form, picking their activities in order.
3. Add a course to the "LMS Parcours" form, picking its modules in order.
4. The course entry lists its modules; learners enter one with its "Begin" button.

Activities, modules and courses are shown through the extension's `fiche-1201.twig`, `fiche-1202.twig` and `fiche-1203.twig` entry views. To change how they look, copy one into `custom/templates/core/`. If you change the form ids in the configuration, rename these files to match.

### Components

| Component | What it shows |
|:-|:-|
| `{{coursemenu}}` | the course's modules, the page's own unfolded into its activities (`moduledebut`, `modulefin`) |
| `{{learnerdashboard}}` | a learner's progress in every course; admins pick whose (`selectuser="false"` to see their own) |
| `{{progressdashboard}}` | for admins: who finished each module and activity of a course (`?course=…`, `?module=…`) |
| `{{quizresults}}` | for admins: quiz results (`course`, `module`, `activity`, `quizId`, `learner`, `onlybest`, `noadmins`, `rawdata`) |

The `/exportdashboardcsv` (a learner dashboard as CSV), `/updateelapsedtime` (correct the time spent) and `/lmsraw` (an activity's content as plain text) handlers go with the dashboards.

### Where progress is kept

Each module or activity a learner opens is a `https://yeswiki.net/vocabulary/progress` triple holding JSON (`course`, `module`, `activity`, `log_time`, maybe `elapsed_time`). Quiz results are `https://yeswiki.net/vocabulary/lms-quiz-results` triples and extra activities `https://yeswiki.net/vocabulary/lms-extra-activity` triples. They are the same as under Doryphore, so an upgraded wiki keeps its learners' progress.

### API

`/api/lms` describes the routes: read, save and delete quiz results, and ask whether the signed-in learner meets an activity's conditions to go on.

## Configuration

The settings live in `lms_config` and can be changed from the configuration screen:

| Setting | Default | Purpose |
|:-|:-|:-|
| `activity_form_id`, `module_form_id`, `course_form_id`, `attendance_sheet_form_id` | 1201, 1202, 1203, 1204 | form ids |
| `extra_activity_enabled` | false | extra activities (workshops, webinars) in the dashboards |
| `activity_navigation_conditions_enabled` | false | conditions to go on (a reaction, a quiz, a filled-in form) |
| `save_progress_for_admins` | false | record admins' progress too |
| `display_activity_title` | true | show the title at the top of each activity |
| `tabs_enabled` | false | `MyActivity2`, `MyActivity3` count as `MyActivity` |
| `module_image_size_in_course` | 400 | size of module images on the course entry |
| `use_only_custom_elapsed_time`, `display_activity_elapsed_time` | false, true | times shown in the learner dashboard |
| `show_activities_without_context_or_learner` | true | show an activity outside any course |
| `learner_form_id`, `learner_mail_field` | 1000, bf_mail | learners' profile entry, when there is one |
| `progress_dashboard_filters` | | profile fields offered as filters on the progress dashboard, comma separated |

## Import from another wiki (system administrators)

The extension imports courses, with their modules and activities, from another YesWiki running the LMS extension. You need shell access to the server, the remote wiki's URL and, unless its API is public, one of its API tokens (`api_allowed_keys` in its configuration).

```sh
./yeswicli lms:import-courses REMOTE-URL TOKEN
./yeswicli lms:import-courses -h
```

The command then guides you. Videos can be copied to a PeerTube instance when `peertube_url`, `peertube_user`, `peertube_password` and `peertube_channel` are set in `yeswiki.config.php`.
