<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**\file
* Create and revoke the access tokens of a person
*/

require_once(confGet('DIR_STREBER') . 'db/class_person.inc.php');
require_once(confGet('DIR_STREBER') . 'std/access_token.inc.php');
require_once(confGet('DIR_STREBER') . 'render/render_misc.inc.php');
require_once(confGet('DIR_STREBER') . 'render/render_block.inc.php');


/**
* people manage their own tokens, those of others need the right to edit user rights
*/
function canEditAccessTokens($person)
{
    global $auth;
    if($person->id == $auth->cur_user->id) {
        return !Auth::isAnonymousUser() && $auth->cur_user->user_rights & RIGHT_PERSON_EDIT_SELF;
    }
    return ($auth->cur_user->user_rights & RIGHT_PERSON_EDIT_RIGHTS) && Person::getEditableById($person->id);
}


function getPersonForAccessTokens()
{
    global $PH;
    $person= Person::getVisibleById(intval(getOnePassedId('person', 'people_*')));
    if(!$person || !canEditAccessTokens($person)) {
        $PH->abortWarning(__('insufficient rights'), ERROR_RIGHTS);
        exit();
    }
    return $person;
}


/**
* list the tokens @ingroup pages
*
* @param $new_token   shown once, after it has been created
*/
function personAccessTokens($new_token= NULL)
{
    global $PH;
    require_once(confGet('DIR_STREBER') . 'render/render_form.inc.php');

    $person= getPersonForAccessTokens();

    $page= new Page(array('autofocus_field' => 'token_name'));
    $page->cur_tab= 'people';
    $page->crumbs= build_person_crumbs($person);
    $page->options= build_person_options($person);
    $page->type= __('Person');
    $page->title= $person->name;
    $page->title_minor= __('Access tokens');
    echo(new PageHeader);
    echo (new PageContentOpen);

    if($new_token) {
        $block= new PageBlock(array('id' => 'new_token', 'title' => __('New access token')));
        $block->render_blockStart();
        echo '<div class=access_token_text><p>' . __('Copy the token now. It is shown only once.') . '</p>'
            . '<p><code class=access_token>' . asHtml($new_token) . '</code></p></div>';
        $block->render_blockEnd();
    }

    $block= new PageBlock(array('id' => 'access_tokens', 'title' => __('Access tokens')));
    $block->render_blockStart();
    echo '<div class=access_token_text><p>' . sprintf(__('With an access token a program can read what %s can read, and suggest tasks and comments. Whoever has the token has this access, so treat it like a password.'), asHtml($person->name)) . '</p></div>';
    if($tokens= getAccessTokensOfPerson($person->id)) {
        echo '<table class="list access_tokens"><thead><tr><th>' . join('</th><th>', array(__('Name'), __('Created'), __('Last used'), __('Valid until'), '')) . '</th></tr></thead><tbody>';
        foreach($tokens as $t) {
            $expired= $t['expires'] && $t['expires'] < time();
            echo '<tr><td><b>' . asHtml($t['name']) . '</b></td>'
                . '<td>' . renderDate(gmdate('Y-m-d', $t['created']), false) . '</td>'
                . '<td>' . ($t['last_used'] ? renderDate(gmdate('Y-m-d', $t['last_used']), false) : __('never', 'access token')) . '</td>'
                . '<td>' . ($t['expires'] ? renderDate(gmdate('Y-m-d', $t['expires']), false) : __('unlimited', 'access token')) . ($expired ? ' (' . __('expired', 'access token') . ')' : '') . '</td>'
                . '<td>' . $PH->getLink('accessTokenRevoke', __('Revoke'), array('person' => $person->id, 'token' => $t['id'])) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    $block->render_blockEnd();

    $block= new PageBlock(array('id' => 'create_token', 'title' => __('Create a token')));
    $block->render_blockStart();
    $form= new PageForm();
    $form->button_cancel= true;
    $form->add(new Form_Input('token_name', __('Name'), '', __('e.g. the program which uses it')));
    $form->add(new Form_Dropdown('token_days', __('Valid for'), array(
        __('30 days')   => 30,
        __('90 days')   => 90,
        __('one year')  => 365,
        __('unlimited', 'access token') => 0,
    ), 90));
    $form->add(new Form_HiddenField('person', '', $person->id));
    echo ($form);
    $block->render_blockEnd();

    $PH->go_submit= 'accessTokenCreateSubmit';
    echo (new PageContentClose);
    echo (new PageHtmlEnd);
}


/**
* @ingroup pages
*/
function accessTokenCreateSubmit()
{
    global $PH;

    if(get('form_do_cancel')) {
        if(!$PH->showFromPage()) {
            $PH->show('home');
        }
        exit();
    }
    if(!validateFormCrc()) {
        $PH->abortWarning(__('Invalid checksum for hidden form elements'));
        exit();
    }

    $person= getPersonForAccessTokens();
    $name= trim((string)get('token_name'));
    $days= intval(get('token_days'));
    if($name === '' || !in_array($days, array(0, 30, 90, 365))) {
        new FeedbackWarning(__('Please enter a name, so you know later which token to revoke.'));
        $PH->show('personAccessTokens', array('person' => $person->id));
        exit();
    }
    if(!$person->can_login) {
        new FeedbackWarning(__('This person can not log in, so the token does not work yet.'));
    }
    $token= createAccessTokenForPerson($person->id, $name, $days);
    header('Cache-Control: no-store');
    $PH->show('personAccessTokens', array('person' => $person->id), $token);
}


/**
* @ingroup pages
*/
function accessTokenRevoke()
{
    global $PH;
    $person= getPersonForAccessTokens();
    revokeAccessToken($person->id, get('token'));
    new FeedbackMessage(__('The token has been revoked.'));
    $PH->show('personAccessTokens', array('person' => $person->id));
}
