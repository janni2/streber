<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**\file
* Pages for programs, which answer with json. They are opened with an access token, see std/access_token.inc.php,
* and show only what the person of the token can see.
*/

require_once(confGet('DIR_STREBER') . 'std/access_token.inc.php');
require_once(confGet('DIR_STREBER') . 'std/plan.inc.php');


/**
* the same plan the person sees at home @ingroup pages
*/
function apiPlan()
{
    global $auth;
    $reasons= array(
        PLAN_FEEDBACK   => 'answer',
        PLAN_SUGGESTION => 'decide',
        PLAN_APPROVAL   => 'approve',
        PLAN_TASK       => 'task',
        PLAN_BLOCKED    => 'blocked',
        PLAN_REJECTED   => 'rejected',
    );
    $types= array(ITEM_TASK => 'task', ITEM_COMMENT => 'comment', ITEM_FILE => 'file', ITEM_EFFORT => 'effort');

    $plan= array();
    foreach(getPlan() as $e) {
        $row= array(
            'todo'      => $reasons[$e['reason']],
            'type'      => $types[$e['item']->type],
            'id'        => intval($e['item']->id),
            'name'      => (string)$e['item']->name,
            'task'      => $e['task'] ? array('id' => intval($e['task']->id), 'name' => (string)$e['task']->name) : NULL,
            'project'   => array('id' => intval($e['project']->id), 'name' => (string)$e['project']->name),
            'due'       => $e['due'] ?: NULL,
        );
        if($e['reason'] == PLAN_FEEDBACK && ($question= getOpenQuestion($e['task']))) {
            $row['question']= trim($question->name . "\n" . $question->description);
        }
        $plan[]= $row;
    }
    sendJson(array('person' => (string)$auth->cur_user->name, 'plan' => $plan));
}
