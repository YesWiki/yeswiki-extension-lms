<?php

/**
 * Handler called after the 'update' handler. Check if the different parts of the LMS module exists, and install the
 * needed ones.
 *
 * @category YesWiki
 * @package  lms-sso
 * @author   Adrien Cheype <adrien.cheype@gmail.com>
 * @license  https://www.gnu.org/licenses/agpl-3.0.en.html AGPL 3.0
 * @link     https://yeswiki.net
 */

namespace YesWiki;

use YesWiki\Bazar\Service\EntryManager;
use YesWiki\Bazar\Service\FormManager;
use YesWiki\Core\Service\AclService;
use YesWiki\Core\Service\RequestGuard;
use YesWiki\Lms\Service\LearnerManager;

if (!defined("WIKINI_VERSION")) {
    die("acc&egrave;s direct interdit");
}

/**
 * Constants to define the OuiNon Lms list
 */
!defined('OUINON_LIST_JSON') && define(
    'OUINON_LIST_JSON',
    '{"label":{"oui":"Oui","non":"Non"},"titre_liste":"OuiNon Lms"}'
);

/**
 * Constants to define the contents of the LMS forms
 */
!defined('ACTIVITY_FORM_NAME') && define('ACTIVITY_FORM_NAME', 'LMS Activité');
!defined('ACTIVITY_FORM_DESCRIPTION') && define(
    'ACTIVITY_FORM_DESCRIPTION',
    'Activité (fiche de cours, exercice, vidéo, fiche pdf...) utilisée pour le module d\'apprentissage en ligne'
);
!defined('ACTIVITY_FORM_TEMPLATE') && define('ACTIVITY_FORM_TEMPLATE', 'texte***bf_titre***Titre de l\'activité***255***255*** *** ***text***1*** *** *** *** *** *** ***
texte***bf_titre_affiche***Titre affiché (optionnel)*** *** *** *** ***text***0*** ***Si un titre de remplacement est renseigné, c\'est ce titre qui sera affiché en début d\'activité ou dans le menu*** * *** * *** *** ***
tags***bf_autrices***Auteur·ice·s*** *** *** *** *** ***0*** ***Appuyer sur la touche « Entrée » pour séparer les auteur·ice·s
texte***bf_duree***Durée estimée de l\'activité en minutes*** *** *** *** ***number***0*** *** *** *** *** *** ***
texte***bf_licence***Licence*** *** *** *** ***text***0*** *** *** *** *** *** ***
textelong***bf_contenu***Contenu***80***40*** *** ***wiki***1*** *** *** *** *** *** ***
tags***bf_tags***Tags de description*** *** *** *** *** ***0*** ***Appuyer sur la touche « Entrée » pour séparer les mots-clés
reactions***reactions*** *** *** ***oui*** *** *** *** ***
navigationactivite***bf_navigation*** *** *** *** *** *** *** *** ***
acls*** + ***@admins*** + *** ***oui***bf_commentaires***1*** *** *** ***');

!defined('MODULE_FORM_NAME') && define('MODULE_FORM_NAME', 'LMS Module');
!defined('MODULE_FORM_DESCRIPTION') && define(
    'MODULE_FORM_DESCRIPTION',
    'Module (enchaînement d\'activités) utilisé pour le module d\'apprentissage en ligne'
);
!defined('MODULE_FORM_TEMPLATE') && define('MODULE_FORM_TEMPLATE', 'texte***bf_titre***Titre du module***255***255*** *** ***text***1*** *** *** *** *** *** ***
textelong***bf_description***Description***80***4*** *** ***wiki***0*** *** *** *** *** *** ***
image***bf_image***Image***300***300***600***600***left***0*** ***
jour***bf_date_ouverture***Date d\'ouverture*** *** *** *** *** ***0*** ***Les apprenants pourront accéder au module qu\'à partir de cette date*** * *** * *** *** *** ***
liste***ListeOuinonLms***Activé*** *** ***oui***bf_actif*** ***0*** ***Vous pouvez fermer le module afin d\'interdire l\'accès aux apprenants. Ce paramétrage est prioritaire sur « Date d\'ouverture ».*** * *** * *** *** *** ***
checkboxfiche***' . $GLOBALS['wiki']->config['lms_config']['activity_form_id'] . '***Activités*** *** *** ***bf_activites***dragndrop***0*** ***L\'ordre des activités définit la séquence d\'apprentissage du module*** *** *** *** ***
navigationmodule***bf_navigation*** *** *** *** *** *** *** *** ***
acls*** + ***@admins***comments-closed*** *** *** *** *** *** ***');

!defined('COURSE_FORM_NAME') && define('COURSE_FORM_NAME', 'LMS Parcours');
!defined('COURSE_FORM_DESCRIPTION') && define(
    'COURSE_FORM_DESCRIPTION',
    'Parcours (enchaînement de modules) utilisé pour le module d\'apprentissage en ligne'
);
!defined('COURSE_FORM_TEMPLATE') && define('COURSE_FORM_TEMPLATE', 'texte***bf_titre***Titre du parcours***255***255*** *** ***text***1*** *** *** *** *** *** ***
textelong***bf_description***Description***80***4*** *** ***wiki***0*** *** *** *** *** *** ***
image***bf_image***Image***300***300***600***600***right***0*** *** *** * *** * *** *** *** ***
checkboxfiche***' . $GLOBALS['wiki']->config['lms_config']['module_form_id'] . '***Modules*** *** *** ***bf_modules***dragndrop***0*** ***L\'ordre des modules définit le parcours de l\'apprenant*** *** *** *** ***
liste***ListeOuinonLms***Scénarisation des activités*** *** ***non***bf_scenarisation_activites*** ***1*** ***Si « oui », les apprenants doivent avoir consulté l\'activité précédente pour accéder à la suivante*** *** *** *** ***
liste***ListeOuinonLms***Scénarisation des modules*** *** ***non***bf_scenarisation_modules*** ***1*** ***Si « oui », les apprenants doivent avoir consulté toutes les activités du module précédent pour accéder au module suivant*** *** *** *** ***
acls*** + ***@admins***comments-closed*** *** *** *** *** *** ***');

!defined('ATTENDANCE_SHEET_FORM_NAME') && define('ATTENDANCE_SHEET_FORM_NAME', 'LMS Feuille d\'émargement');
!defined('ATTENDANCE_SHEET_FORM_DESCRIPTION') && define(
    'ATTENDANCE_SHEET_FORM_DESCRIPTION',
    'Feuille d\'émargement pour une activité supplémentaire'
);
!defined('ATTENDANCE_SHEET_FORM_TEMPLATE') && define('ATTENDANCE_SHEET_FORM_TEMPLATE', 'texte***bf_titre***Titre de l\'activité supplémentaire***255***255*** *** ***text***1*** *** *** * ***@admins*** *** *** ***
texte***bf_type***Type d\'activité*** *** *** *** ***text***0*** ***atelier, webinaire, sortie, ...*** * ***@admins*** *** *** ***
tags***bf_formateurs***Formateur·ice·s*** *** *** *** *** ***0*** ***Appuyer sur la touche « Entrée » pour séparer les formateur·ice·s*** * ***@admins*** *** *** ***
texte***bf_localization***Lieu*** *** *** *** ***text***0*** *** *** * *** * *** *** *** ***
textelong***bf_contenu***Description***80***4*** *** ***wiki***0*** *** *** * ***@admins*** *** *** ***
extraactivity***bf_extraactivity*** *** *** *** *** *** *** *** *** *** *** *** *** *** ***
tags***bf_tags***Tags de description*** *** *** *** *** ***0*** ***Appuyer sur la touche « Entrée » pour séparer les mots-clés*** * *** * *** *** *** ***
acls*** + ***@admins***comments-closed***');

/**
 * Creates the form when the wiki does not have it, and reports it in $plugin_output_new.
 */
function checkAndAddForm(&$plugin_output_new, $formId, $formName, $formeDescription, $formTemplate)
{
    $formManager = $GLOBALS['wiki']->services->get(FormManager::class);
    if (empty($formManager->getOne($formId))) {
        $plugin_output_new .= 'ℹ️ Adding the <em>' . $formName . '</em> form.<br />';
        $formManager->create([
            'bn_id_nature' => $formId,
            'bn_label_nature' => $formName,
            'bn_template' => $formTemplate,
            'bn_description' => $formeDescription,
            'bn_condition' => '',
        ]);
        $plugin_output_new .= '✅ Done !<br />';
    } else {
        $plugin_output_new .= '✅ The <em>' . $formName . '</em> form already exists.<br />';
    }
}

/**
 * The template of the activity form in its current shape: reactions and comments are on by default, no longer asked by a list.
 */
function currentActivityTemplate(string $template): string
{
    $lines = [];
    foreach (preg_split('/\r?\n/', $template) as $line) {
        $cells = array_map('trim', explode('***', $line));
        $filled = array_filter($cells, fn ($cell) => $cell !== '');
        if ($cells[0] === 'liste' && ($cells[1] ?? '') === 'ListeOuinonLms' && in_array($cells[6] ?? '', ['bf_reactions', 'bf_commentaires'], true)) {
            continue;
        }
        if ($filled === ['reactions', 'reactions']) {
            $line = 'reactions***reactions*** *** *** ***oui*** *** *** *** ***';
        } elseif ($filled === ['acls', '+', '@admins', 'comments-closed']) {
            $line = 'acls*** + ***@admins*** + *** ***oui***bf_commentaires***1*** *** *** ***';
        }
        $lines[] = $line;
    }

    return implode("\r\n", $lines);
}

/**
 * update comments acl
 * @param $formId
 */
function updateCommentAcl($formId, $wiki)
{
    if (!is_scalar($formId) || intval($formId) < 1) {
        return null;
    }
    $formId = strval(intval($formId));
    $aclService = $wiki->services->get(AclService::class);
    $entryManager = $wiki->services->get(EntryManager::class);
    $formManager = $wiki->services->get(FormManager::class);
    $form = $formManager->getOne($formId);
    if (!empty($form['bn_template'])) {
        $count = 0;
        $template = preg_replace('/^acls\*\*\* ?\+ ?\*\*\*@admins\*\*\*@admins\*\*\*/m', 'acls***+***@admins***comments-closed***', $form['bn_template'], -1, $count);
        if ($count > 0) {
            $form['bn_template'] = $template;
            $formManager->update($form);
            $entries = $entryManager->search([
                'formsIds' => [$formId]
            ]);
            foreach ($entries as $entry) {
                $commentAcl = $aclService->load($entry['id_fiche'], 'comment', false);
                if (!empty($commentAcl['list']) && $commentAcl['list'] == "@admins") {
                    $aclService->save($entry['id_fiche'], 'comment', 'comments-closed');
                }
            }
        }
    }
}

/**
 * Puts the LMS report into the update page, after the handler's output when its marker is there, or before the body's end.
 */
function addToUpdateOutput(&$plugin_output_new, $content)
{
    $marker = '<!-- end handler /update -->';
    if (str_contains($plugin_output_new, $marker)) {
        $plugin_output_new = str_replace($marker, $content . $marker, $plugin_output_new);
    } elseif (($position = strripos($plugin_output_new, '</body>')) !== false) {
        $plugin_output_new = substr_replace($plugin_output_new, $content, $position, 0);
    } else {
        $plugin_output_new .= $content;
    }
}

$learnerManager = $GLOBALS['wiki']->services->get(LearnerManager::class);
$learner = $learnerManager->getLearner();
$requestGuard = $this->services->get(RequestGuard::class);

if (!$requestGuard->linkIsSigned($this->request)) {
    if ($learner && $learner->isAdmin()) {
        addToUpdateOutput(
            $plugin_output_new,
            '<div class="alert alert-info"><strong>Extension LMS</strong><br/>' . _t('LMS_UPDATE_CONFIRM')
            . ' <a class="btn btn-primary btn-sm" href="'
            . htmlspecialchars($requestGuard->sign($this->Href('update', '', null, false)), ENT_QUOTES)
            . '">' . _t('LMS_UPDATE_CONFIRM_BUTTON') . '</a></div>'
        );
    }

    return;
}

$output = '';
if ($learner && $learner->isAdmin()) {
    $output .= '<strong>Extension LMS</strong><br/>';

    if (!$this->LoadPage('ListeOuinonLms')) {
        $output .= 'ℹ️ Adding the <em>OuiNon Lms</em> list<br />';
        $this->SavePage('ListeOuinonLms', OUINON_LIST_JSON);
        $this->DeleteTriple('ListeOuinonLms', 'http://outils-reseaux.org/_vocabulary/type', null);
        $this->InsertTriple('ListeOuinonLms', 'http://outils-reseaux.org/_vocabulary/type', 'liste', '', '');
        $output .= '✅ Done !<br />';
    } else {
        $output .= '✅ The <em>Ouinon Lms</em> list already exists.<br />';
    }

    checkAndAddForm(
        $output,
        $GLOBALS['wiki']->config['lms_config']['activity_form_id'],
        ACTIVITY_FORM_NAME,
        ACTIVITY_FORM_DESCRIPTION,
        ACTIVITY_FORM_TEMPLATE
    );
    updateCommentAcl(
        $GLOBALS['wiki']->config['lms_config']['activity_form_id'],
        $this
    );
    checkAndAddForm(
        $output,
        $GLOBALS['wiki']->config['lms_config']['module_form_id'],
        MODULE_FORM_NAME,
        MODULE_FORM_DESCRIPTION,
        MODULE_FORM_TEMPLATE
    );
    updateCommentAcl(
        $GLOBALS['wiki']->config['lms_config']['module_form_id'],
        $this
    );
    checkAndAddForm(
        $output,
        $GLOBALS['wiki']->config['lms_config']['course_form_id'],
        COURSE_FORM_NAME,
        COURSE_FORM_DESCRIPTION,
        COURSE_FORM_TEMPLATE
    );
    updateCommentAcl(
        $GLOBALS['wiki']->config['lms_config']['course_form_id'],
        $this
    );
    if ($GLOBALS['wiki']->config['lms_config']['extra_activity_enabled'] ?? false) {
        checkAndAddForm(
            $output,
            $GLOBALS['wiki']->config['lms_config']['attendance_sheet_form_id'],
            ATTENDANCE_SHEET_FORM_NAME,
            ATTENDANCE_SHEET_FORM_DESCRIPTION,
            ATTENDANCE_SHEET_FORM_TEMPLATE
        );
        updateCommentAcl(
            $GLOBALS['wiki']->config['lms_config']['attendance_sheet_form_id'],
            $this
        );
    }
    $formManager = $this->services->get(FormManager::class);
    $activityForm = $formManager->getOne($GLOBALS['wiki']->config['lms_config']['activity_form_id']);
    if (!empty($activityForm)) {
        $output .= 'ℹ️ Removing lists for reactions and comments activation in activities from 1201<br/>';
        $template = currentActivityTemplate($activityForm['bn_template']);
        if ($template !== preg_replace('/\r?\n/', "\r\n", $activityForm['bn_template'])) {
            $formManager->update(['bn_template' => $template] + $activityForm);
        }
        $this->Query(<<<SQL
        UPDATE `{$this->config['table_prefix']}pages` 
            SET `body`=REPLACE( `body` , '"listeListeOuinonLmsbf_reactions":"non"', '"reactions":"non"') 
            WHERE `body` LIKE '%"id_typeannonce":"{$GLOBALS['wiki']->config['lms_config']['activity_form_id']}"%'
               AND `body` LIKE '%"listeListeOuinonLmsbf_reactions":"non"%'
        SQL);
        $this->Query(<<<SQL
        UPDATE `{$this->config['table_prefix']}pages` 
            SET `body`=REPLACE( `body` , '"listeListeOuinonLmsbf_reactions":"oui"', '"reactions":"oui"') 
            WHERE `body` LIKE '%"id_typeannonce":"{$GLOBALS['wiki']->config['lms_config']['activity_form_id']}"%'
               AND `body` LIKE '%"listeListeOuinonLmsbf_reactions":"oui"%'
        SQL);
        $this->Query(<<<SQL
        UPDATE `{$this->config['table_prefix']}pages` 
            SET `body`=REPLACE( `body` , '"listeListeOuinonLmsbf_commentaires":"non"', '"bf_commentaires":"non"') 
            WHERE `body` LIKE '%"id_typeannonce":"{$GLOBALS['wiki']->config['lms_config']['activity_form_id']}"%'
               AND `body` LIKE '%"listeListeOuinonLmsbf_commentaires":"non"%'
        SQL);
        $this->Query(<<<SQL
        UPDATE `{$this->config['table_prefix']}pages` 
            SET `body`=REPLACE( `body` , '"listeListeOuinonLmsbf_commentaires":"oui"', '"bf_commentaires":"oui"') 
            WHERE `body` LIKE '%"id_typeannonce":"{$GLOBALS['wiki']->config['lms_config']['activity_form_id']}"%'
               AND `body` LIKE '%"listeListeOuinonLmsbf_commentaires":"oui"%'
        SQL);
        $output .= '✅ Done !<br />';
    }
}

$activities = $this->LoadAll('SELECT * FROM `'.$this->config['table_prefix'].'pages` WHERE body LIKE \'%"id_typeannonce":"5001"%\'');
if ($GLOBALS['wiki']->config['lms_config']['course_form_id'] != '5001' && !empty($activities)) {
    $output .= 'ℹ️ Updating activities id from 5001 to 1201<br/>';
    $this->Query('UPDATE `'.$this->config['table_prefix'].'pages` SET BODY=REPLACE( `body` , \'"id_typeannonce":"5001"\', \'"id_typeannonce":"1201"\') WHERE body LIKE \'%"id_typeannonce":"5001"%\'');
    $this->services->get(FormManager::class)->delete('5001');
    $output .= '✅ Done !<br />';
}
$modules = $this->LoadAll('SELECT * FROM `'.$this->config['table_prefix'].'pages` WHERE body LIKE \'%"id_typeannonce":"5002"%\'');
if ($GLOBALS['wiki']->config['lms_config']['course_form_id'] != '5002' && !empty($modules)) {
    $output .= 'ℹ️ Updating modules id from 5002 to 1202 and updating \'bf_active\' to \'bf_actif\' field<br/>';
    $this->Query('UPDATE `'.$this->config['table_prefix'].'pages` SET BODY=REPLACE( `body` , \'checkboxfiche5001\', \'checkboxfiche1201bf_activites\') WHERE body LIKE \'%"id_typeannonce":"5002"%\'');
    $this->Query('UPDATE `'.$this->config['table_prefix'].'pages` SET BODY=REPLACE( `body` , \'listeListeOuinonLmsbf_active\', \'listeListeOuinonLmsbf_actif\') WHERE body LIKE \'%"id_typeannonce":"5002"%\'');
    $this->Query('UPDATE `'.$this->config['table_prefix'].'pages` SET BODY=REPLACE( `body` , \'"id_typeannonce":"5002"\', \'"id_typeannonce":"1202"\') WHERE body LIKE \'%"id_typeannonce":"5002"%\'');
    $this->services->get(FormManager::class)->delete('5002');
    $output .= '✅ Done !<br />';
}
$courses = $this->LoadAll('SELECT * FROM `'.$this->config['table_prefix'].'pages` WHERE body LIKE \'%"id_typeannonce":"5003"%\'');
if ($GLOBALS['wiki']->config['lms_config']['course_form_id'] != '5003' && !empty($courses)) {
    $output .= 'ℹ️ Updating courses id from 5003 to 1203 and updating \'bf_modules_libres\' to \'bf_scenarisation_modules\' field<br/>';
    $this->Query('UPDATE `'.$this->config['table_prefix'].'pages` SET BODY=REPLACE( `body` , \'checkboxfiche5002\', \'checkboxfiche1202bf_modules\') WHERE body LIKE \'%"id_typeannonce":"5003"%\'');
    $this->Query('UPDATE `'.$this->config['table_prefix'].'pages` SET BODY=REPLACE( `body` , \'listeListeOuinonLmsbf_modules_libres\', \'listeListeOuinonLmsbf_scenarisation_modules\') WHERE body LIKE \'%"id_typeannonce":"5003"%\'');
    $this->Query('UPDATE `'.$this->config['table_prefix'].'pages` SET BODY=REPLACE( `body` , \'"id_typeannonce":"5003"\', \'"id_typeannonce":"1203"\') WHERE body LIKE \'%"id_typeannonce":"5003"%\'');
    $this->services->get(FormManager::class)->delete('5003');
    $output .= '✅ Done !<br />';
}
$oldaction = $this->LoadAll('SELECT * FROM `'.$this->config['table_prefix'].'pages` WHERE latest = \'Y\' AND comment_on=\'\' AND body not LIKE \'{"%\' AND body LIKE \'%{{menuparcours%\'');
if (!empty($oldaction)) {
    $output .= 'ℹ️ Updating {{menuparcours}} action to its successor {{coursemenu}}<br/>';
    $this->Query('UPDATE `'.$this->config['table_prefix'].'pages` SET BODY=REPLACE( `body`, \'{{menuparcours\', \'{{coursemenu\') WHERE latest = \'Y\' AND comment_on=\'\' AND body not LIKE \'{"%\' AND body LIKE \'%{{menuparcours%\'');
    $output .= '✅ Done !<br />';
}

$output .= '<hr />';

addToUpdateOutput($plugin_output_new, $output);
