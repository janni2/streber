<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**\file
* Project managers accept or reject what waits for their decision, see getDecision()
*/

require_once(confGet('DIR_STREBER') . 'std/plan.inc.php');
require_once(confGet('DIR_STREBER') . 'std/layers.inc.php');
require_once(confGet('DIR_STREBER') . 'db/class_task.inc.php');
require_once(confGet('DIR_STREBER') . 'db/class_comment.inc.php');
require_once(confGet('DIR_STREBER') . 'db/class_effort.inc.php');
require_once(confGet('DIR_STREBER') . 'db/class_file.inc.php');


/**
* accept a suggestion or approve a completed task @ingroup pages
*/
function decisionAccept()
{
    global $PH;

    list($item, $decision)= getItemToDecide();
    $name= '<b>' . asHtml(getNameToDecide($item)) . '</b>';

    acceptItem($item, $decision);
    if($decision == PLAN_APPROVAL) {
        new FeedbackMessage(sprintf(__('Approved: %s.'), $name));
    }
    else {
        $edit= $item->type == ITEM_TASK
            ? ' ' . $PH->getLink('taskEdit', __('Assign and plan it'), array('tsk' => $item->id))
            : '';
        new FeedbackMessage(sprintf(__('Accepted: %s. Now %s.'), $name, getLayerDescription(PUB_LEVEL_OPEN)) . $edit);
    }

    if(!$PH->showFromPage()) {
        $PH->show('home');
    }
}


/**
* the decision itself, without any check
*/
function acceptItem($item, $decision)
{
    if($decision == PLAN_APPROVAL) {
        $item->status= STATUS_APPROVED;
        $item->date_closed= gmdate("Y-m-d", time());
        $item->completion= 100;
    }
    else {
        $item->pub_level= PUB_LEVEL_OPEN;
    }
    $item->update();
    $item->nowChangedByUser();
}


/**
* ask for the reason of a rejection @ingroup pages
*/
function decisionReject()
{
    global $PH;
    require_once(confGet('DIR_STREBER') . 'render/render_block.inc.php');
    require_once(confGet('DIR_STREBER') . 'render/render_form.inc.php');

    list($item, $decision)= getItemToDecide();
    $project= Project::getVisibleById($item->project);

    $page= new Page(array('autofocus_field' => 'decision_reason'));
    $page->cur_tab= 'projects';
    $page->crumbs= build_project_crumbs($project);
    $page->options= build_projView_options($project);
    $page->type= $decision == PLAN_APPROVAL ? __('Completed task') : __('Suggestion');
    $page->title= getNameToDecide($item);
    $page->title_minor= $decision == PLAN_APPROVAL ? __('Send back') : __('Reject');
    echo(new PageHeader);
    echo (new PageContentOpen);

    $block= new PageBlock(array('id' => 'decision'));
    $block->render_blockStart();

    $form= new PageForm();
    $form->button_cancel= true;
    $names= array();
    foreach(getRecipientsOfDecision($item, $decision) as $pp) {
        $names[]= asHtml($pp->getPerson()->name);
    }
    $form->add(new Form_CustomHTML('<p>' . ($decision == PLAN_APPROVAL
        ? __('The task will be open again. The reason is added as a comment.')
        : __('The task will be closed. The reason is added as a comment.'))
        . ($names ? ' ' . sprintf(__('It can be read by: %s, and by everybody who sees as much.'), join(', ', $names)) : '')
        . '</p>'));
    $e= new Form_Edit('decision_reason', __('Reason'), '');
    $e->rows= 6;
    $form->add($e);
    $form->add(new Form_HiddenField('item', '', $item->id));
    echo ($form);

    $block->render_blockEnd();
    $PH->go_submit= 'decisionRejectSubmit';
    echo (new PageContentClose);
    echo (new PageHtmlEnd);
}


/**
* @ingroup pages
*/
function decisionRejectSubmit()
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

    list($item, $decision)= getItemToDecide();
    $reason= trim((string)get('decision_reason'));
    if($reason === '') {
        new FeedbackWarning(__('Please give a reason, so others know what to do.'));
        $PH->show('decisionReject', array('item' => $item->id));
        exit();
    }

    rejectItem($item, $decision, $reason);
    new FeedbackMessage(sprintf($decision == PLAN_APPROVAL ? __('Sent back: %s.') : __('Rejected: %s.'), '<b>' . asHtml($item->name) . '</b>'));

    if(!$PH->showFromPage()) {
        $PH->show('home');
    }
}


/**
* closes a suggestion or opens a completed task again, without any check
*/
function rejectItem($item, $decision, $reason)
{
    ### everybody concerned has to be able to read the reason ###
    $level= $decision == PLAN_APPROVAL ? PUB_LEVEL_OPEN : PUB_LEVEL_INTERNAL;
    foreach(getRecipientsOfDecision($item, $decision) as $pp) {
        ### whoever sees only assigned tasks can read what is open ###
        $level= max($level, $pp->level_view <= PUB_LEVEL_CLIENTEDIT ? $pp->level_view : PUB_LEVEL_OPEN);
    }
    $comment= new Comment(array(
        'id'            => 0,
        'name'          => $decision == PLAN_APPROVAL ? __('Not finished yet') : __('Rejected'),
        'description'   => $reason,
        'project'       => $item->project,
        'task'          => $item->id,
        'pub_level'     => $level,
    ));
    $comment->insert();

    if($decision == PLAN_APPROVAL) {
        $item->status= STATUS_OPEN;
        $item->completion= min(intval($item->completion), 90);
    }
    else {
        $item->status= STATUS_CLOSED;
        $item->resolve_reason= RESOLVED_REJECTED;
        $item->date_closed= gmdate("Y-m-d", time());
    }
    $item->update();
    $item->nowChangedByUser();
}


/**
* keep a suggested comment, file or effort inside the project management @ingroup pages
*/
function decisionKeepInternal()
{
    global $PH;

    list($item, $decision)= getItemToDecide();
    if($decision != PLAN_SUGGESTION || $item->type == ITEM_TASK) {
        $PH->abortWarning(__('This does not wait for a decision.'), ERROR_NOTE);
        exit();
    }
    $item->pub_level= PUB_LEVEL_INTERNAL;
    $item->update();
    $item->nowChangedByUser();
    new FeedbackMessage(sprintf(__('Kept internal: %s.'), '<b>' . asHtml(getNameToDecide($item)) . '</b>'));

    if(!$PH->showFromPage()) {
        $PH->show('home');
    }
}


/**
* somebody who can't edit an assigned task tells that it is done @ingroup pages
*/
function taskReportDone()
{
    global $PH;
    $task= Task::getVisibleById(intval(getOnePassedId('tsk')));
    if(!$task || !canReportDone($task)) {
        $PH->abortWarning(__('Only those who work on an open task can do this.'), ERROR_RIGHTS);
        exit();
    }
    reportDone($task);
    new FeedbackMessage(sprintf(__('Reported as done: %s. The project management will have a look.'), '<b>' . asHtml($task->name) . '</b>'));
    if(!$PH->showFromPage()) {
        $PH->show('home');
    }
}


/**
* returns the passed item and what has to be decided. Aborts if there is nothing to decide, or not by this person.
*/
function getItemToDecide()
{
    global $PH;
    $item= DbProjectItem::getObjectById(intval(getOnePassedId('item')));
    if(!$item || !($decision= getDecision($item))) {
        $PH->abortWarning(__('This does not wait for a decision.'), ERROR_NOTE);
        exit();
    }
    if(in_array($PH->cur_page->id, array('decisionReject', 'decisionRejectSubmit')) && $item->type != ITEM_TASK) {
        $PH->abortWarning(__('This does not wait for a decision.'), ERROR_NOTE);
        exit();
    }
    return array($item, $decision);
}


function getNameToDecide($item)
{
    $name= trim((string)$item->name);
    return $name !== '' ? $name : '#' . $item->id;
}


/**
* the author of a suggestion, or those who work on the task
*/
function getRecipientsOfDecision($item, $decision)
{
    global $auth;
    $ids= array($item->created_by);
    if($decision == PLAN_APPROVAL) {
        $ids= array_map(function($person) { return $person->id; }, $item->getAssignedPeople(false)) ?: $ids;
    }
    $people= array();
    foreach(Project::getById($item->project)->getProjectPeople() as $pp) {
        if(in_array($pp->person, $ids) && $pp->person != $auth->cur_user->id && $pp->getPerson()) {
            $people[]= $pp;
        }
    }
    return $people;
}
