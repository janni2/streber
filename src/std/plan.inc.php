<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**\file
* What waits for the current user, in the order in which to do it
*
* Only uses items the user can see, so everybody gets the part of the plan that is meant for them.
*/

require_once(confGet('DIR_STREBER') . 'db/class_task.inc.php');
require_once(confGet('DIR_STREBER') . 'db/class_project.inc.php');
require_once(confGet('DIR_STREBER') . 'db/class_comment.inc.php');
require_once(confGet('DIR_STREBER') . 'db/db_itemperson.inc.php');
require_once(confGet('DIR_STREBER') . 'std/layers.inc.php');

### reasons why something waits for a person, sorted by urgency ###
define('PLAN_FEEDBACK', 1);         # somebody asked for an answer
define('PLAN_SUGGESTION', 2);       # somebody suggested something, only for project managers
define('PLAN_APPROVAL', 3);         # a task is completed, only for project managers
define('PLAN_TASK', 4);             # an assigned task
define('PLAN_BLOCKED', 5);          # an assigned task that has to wait
define('PLAN_REJECTED', 6);         # an own suggestion has been rejected, until the person has read it


/**
* returns a sorted list of arrays with
* - reason    one of the constants above
* - item      task, comment, file or effort
* - task      the task the item belongs to or NULL
* - project
* - due       date like "2026-12-31" or ''
* - prio
*/
function getPlan(): array
{
    global $auth;

    $entries= array();
    $projects= array();
    foreach(Project::getAll() as $project) {
        $projects[$project->id]= $project;
    }
    $me= $auth->cur_user->id;

    ### questions ###
    foreach(ItemPerson::getAll(array('person' => $me, 'feedback_requested_by' => true)) as $ip) {
        if($task= Task::getVisibleById($ip->item)) {
            addToPlan($entries, $projects, PLAN_FEEDBACK, $task, $task);
        }
    }

    ### decisions of project managers ###
    if($managed_projects= getProjectsWithDecisions()) {
        $suggestions= getSuggestionsForProjects($managed_projects);
        $task_ids= array();         # by the id of what belongs to them
        foreach($suggestions as $item) {
            $task_ids[$item->id]= $item->type == ITEM_TASK ? 0 : intval($item->type == ITEM_FILE ? $item->parent_item : $item->task);
        }
        $tasks= DbProjectItem::getVisibleObjects(array_fill_keys(array_filter($task_ids), ITEM_TASK));
        foreach($suggestions as $item) {
            if($item->type == ITEM_TASK) {
                if($item->status < STATUS_APPROVED) {
                    addToPlan($entries, $projects, PLAN_SUGGESTION, $item, $item);
                }
            }
            else {
                addToPlan($entries, $projects, PLAN_SUGGESTION, $item, $tasks[$task_ids[$item->id]] ?? NULL);
            }
        }
        foreach(Task::getAll(array(
            'status_min'    => STATUS_COMPLETED,
            'status_max'    => STATUS_COMPLETED,
            'category_in'   => array(TCATEGORY_TASK, TCATEGORY_BUG),
            'visible_only'  => true,
        )) as $task) {
            if(in_array($task->project, $managed_projects)) {
                addToPlan($entries, $projects, PLAN_APPROVAL, $task, $task);
            }
        }
    }

    ### tasks ###
    foreach(Task::getAll(array(
        'assigned_to_person' => $me,
        'status_min'    => STATUS_NEW,
        'status_max'    => STATUS_BLOCKED,
        'category_in'   => array(TCATEGORY_TASK, TCATEGORY_BUG),
        'visible_only'  => true,
    )) as $task) {
        addToPlan($entries, $projects, $task->status == STATUS_BLOCKED ? PLAN_BLOCKED : PLAN_TASK, $task, $task);
    }

    ### answers to own suggestions ###
    foreach(getRejectedSuggestions() as $task) {
        addToPlan($entries, $projects, PLAN_REJECTED, $task, $task);
    }

    $entries= array_values($entries);
    usort($entries, 'comparePlanEntries');
    return $entries;
}


/**
* returns the ids of the projects in which the current user sees and edits suggestions
*/
function getProjectsWithDecisions(): array
{
    global $auth;
    $prefix= confGet('DB_TABLE_PREFIX');
    $dbh= new DB_Mysql;
    $sth= $dbh->prepare(
        "SELECT pp.project from {$prefix}projectperson pp, {$prefix}item i
        WHERE pp.person = " . intval($auth->cur_user->id) . "
            AND pp.state = 1
            AND pp.level_edit <= " . PUB_LEVEL_SUGGESTED . "
            AND pp.level_view <= " . PUB_LEVEL_SUGGESTED . "
            AND i.id = pp.id
            AND i.state = " . ITEM_STATE_OK
    );
    $sth->execute();
    return array_column($sth->fetchall_assoc(), 'project');
}


/**
* every item is listed once, with the first reason. $projects remembers the visible projects by id.
*/
function addToPlan(array &$entries, array &$projects, int $reason, DbProjectItem $item, ?Task $task): void
{
    if(isset($entries[$item->id])) {
        return;
    }
    if(!array_key_exists($item->project, $projects)) {
        $projects[$item->project]= Project::getVisibleById($item->project);
    }
    $project= $projects[$item->project];
    if(!$project || $project->state != ITEM_STATE_OK || $project->status < STATUS_UPCOMING || $project->status >= STATUS_COMPLETED) {
        return;
    }
    $entries[$item->id]= array(
        'reason'    => $reason,
        'item'      => $item,
        'task'      => $task,
        'project'   => $project,
        'due'       => $task ? getDueDateOfTask($task) : '',
        'prio'      => $task ? intval($task->prio) : PRIO_NORMAL,
    );
}


/**
* the date of the task or of its milestone
*/
function getDueDateOfTask(Task $task): string
{
    if($date= getPlannedDate($task)) {
        return $date;
    }
    if($task->for_milestone && ($milestone= Task::getVisibleById($task->for_milestone)) && $milestone->status < STATUS_COMPLETED) {
        return getPlannedDate($milestone);
    }
    return '';
}


function getPlannedDate(Task $task): string
{
    $date= substr((string)$task->planned_end, 0, 10);
    return $date == '0000-00-00' ? '' : $date;
}


/**
* first what others wait for, then by date and priority. Tasks without date come after those with date.
*/
function comparePlanEntries(array $a, array $b): int
{
    $key= function($e) {
        return array(
            $e['reason'],
            $e['due'] === '' ? '9999' : $e['due'],
            $e['prio'] ? $e['prio'] : PRIO_NORMAL,
            intval($e['item']->id),
        );
    };
    return $key($a) <=> $key($b);
}


/**
* what has to be decided about this item by the current user: PLAN_SUGGESTION, PLAN_APPROVAL or NULL
*/
function getDecision(DbProjectItem $item): ?int
{
    global $auth;
    if($item->state != ITEM_STATE_OK || !in_array($item->type, array(ITEM_TASK, ITEM_COMMENT, ITEM_FILE, ITEM_EFFORT))) {
        return NULL;
    }
    $project= Project::getVisibleById($item->project);
    if(!$project || !$project->isCurrentUserManager() || !$item->isEditable()) {
        return NULL;
    }
    if($item->pub_level == PUB_LEVEL_SUGGESTED && $item->created_by != $auth->cur_user->id && $item->canSetPubLevel(PUB_LEVEL_OPEN)
        && ($item->type != ITEM_TASK || $item->status < STATUS_APPROVED)) {
        return PLAN_SUGGESTION;
    }
    if($item->type == ITEM_TASK && $item->status == STATUS_COMPLETED && in_array($item->category, array(TCATEGORY_TASK, TCATEGORY_BUG))) {
        return PLAN_APPROVAL;
    }
    return NULL;
}


/**
* links to decide about an item
*/
function buildDecisionLinks(DbProjectItem $item): array
{
    global $PH;
    $params= array('item' => $item->id);
    switch(getDecision($item)) {
        case PLAN_APPROVAL:
            return array($PH->getLink('decisionAccept', __('Approve','What to do in the plan'), $params), $PH->getLink('decisionReject', __('Send back'), $params));
        case PLAN_SUGGESTION:
            return array($PH->getLink('decisionAccept', __('Accept'), $params), $item->type == ITEM_TASK
                ? $PH->getLink('decisionReject', __('Reject'), $params)
                : $PH->getLink('decisionKeepInternal', __('Keep internal'), $params));
    }
    return array();
}


/**
* can the current user tell that the task is done? For people who work on it, but are not allowed to edit it.
*/
function canReportDone(Task $task): bool
{
    global $auth;
    if($task->state != ITEM_STATE_OK || $task->status < STATUS_NEW || $task->status >= STATUS_COMPLETED
        || !in_array($task->category, array(TCATEGORY_TASK, TCATEGORY_BUG)) || Auth::isAnonymousUser()) {
        return false;
    }
    $project= Project::getVisibleById($task->project);
    if(!$project || !$project->validateViewItem($task)) {
        return false;
    }
    foreach($task->getAssignedPeople(false) as $person) {
        if($person->id == $auth->cur_user->id) {
            return true;
        }
    }
    return false;
}


/**
* changes only the status, so the project manager can approve the task
*/
function reportDone(Task $task): void
{
    $task->status= STATUS_COMPLETED;
    $task->completion= 100;
    $task->date_closed= gmdate("Y-m-d", time());
    $task->update(array('status', 'completion', 'date_closed', 'modified', 'modified_by'));
    $task->removeFeedbackRequest();
}


/**
* rejected suggestions of the current user which have not been viewed since
*/
function getRejectedSuggestions(): array
{
    global $auth;
    $prefix= confGet('DB_TABLE_PREFIX');
    $dbh= new DB_Mysql;
    $sth= $dbh->prepare(
        "SELECT i.id from {$prefix}item i, {$prefix}task t
        WHERE t.id = i.id
            AND i.state = " . ITEM_STATE_OK . "
            AND i.pub_level = " . PUB_LEVEL_SUGGESTED . "
            AND i.created_by = " . intval($auth->cur_user->id) . "
            AND t.status = " . STATUS_CLOSED . "
            AND t.resolve_reason = " . RESOLVED_REJECTED
    );
    $sth->execute();

    $tasks= array();
    foreach($sth->fetchall_assoc() as $row) {
        if(($task= Task::getVisibleById($row['id'])) && $task->isChangedForUser()) {
            $tasks[]= $task;
        }
    }
    return $tasks;
}


/**
* what others suggested in these projects, or what one person suggested
*/
function getSuggestionsForProjects(array $project_ids, int|string|null $person_id= NULL): array
{
    global $auth;
    $prefix= confGet('DB_TABLE_PREFIX');
    $dbh= new DB_Mysql;
    $sth= $dbh->prepare(
        "SELECT i.id, i.type from {$prefix}item i
        WHERE i.project IN (" . join(',', array_map('intval', $project_ids)) . ")
            AND i.state = " . ITEM_STATE_OK . "
            AND i.pub_level = " . PUB_LEVEL_SUGGESTED . "
            AND i.created_by " . ($person_id ? '= ' . intval($person_id) : '!= ' . intval($auth->cur_user->id)) . "
            AND i.type IN (" . join(',', array(ITEM_TASK, ITEM_COMMENT, ITEM_FILE, ITEM_EFFORT)) . ")
        ORDER BY i.created"
    );
    $sth->execute();

    return array_values(DbProjectItem::getVisibleObjects(array_column($sth->fetchall_assoc(), 'type', 'id')));
}


/**
* asks team members for an answer, so the task becomes part of their plan
*
* $nicknames is a list like "anna, tom", $comment the question
*/
function requestFeedback(Task $task, Project $project, ?string $nicknames, ?Comment $comment=NULL): void
{
    global $auth;

    $team= array();
    foreach($project->getProjectPeople() as $pp) {
        $team[$pp->getPerson()->nickname]= $pp;
    }

    $requested= array();
    foreach(array_filter(array_map('trim', explode(',', (string)$nicknames)), 'strlen') as $nickname) {
        $name= '<b>' . asHtml($nickname) . '</b>';
        if(!isset($team[$nickname])) {
            new FeedbackWarning(sprintf(__("Nickname not known in this project: %s"), $name));
            continue;
        }
        $person= $team[$nickname]->getPerson();
        if(!canMemberSeeItem($team[$nickname], $task)) {
            new FeedbackWarning(sprintf(__("%s can not see this item and will not be asked."), $name));
            continue;
        }

        if($comment && !canMemberSeeItem($team[$nickname], $comment)) {
            new FeedbackWarning(sprintf(__("%s will be asked, but can not see your comment. Please check its publication level."), $name));
        }

        if($views= ItemPerson::getAll(array('person' => $person->id, 'item' => $task->id))) {
            $views[0]->feedback_requested_by= $auth->cur_user->id;
            $views[0]->update();
        }
        else {
            $view= new ItemPerson(array(
                'item'                  => $task->id,
                'person'                => $person->id,
                'feedback_requested_by' => $auth->cur_user->id,
            ));
            $view->insert();
        }
        $requested[]= $name;
    }
    if($requested) {
        new FeedbackMessage(sprintf(__('Requested feedback from: %s.'), join(", ", $requested)));
    }
}


/**
* the last comment, if somebody else wrote it and probably waits for an answer
*/
function getOpenQuestion(Task $task): ?Comment
{
    global $auth;
    $last= NULL;
    foreach(Comment::getAll(array('task' => $task->id)) as $comment) {
        ### several comments may be written within a second ###
        if(!$last || array($comment->created, intval($comment->id)) > array($last->created, intval($last->id))) {
            $last= $comment;
        }
    }
    return $last && $last->created_by != $auth->cur_user->id
        ? $last
        : NULL;
}


/**
* the next date in all projects of the user, NULL if nothing is planned
*/
function getNextPlannedMilestone(): ?Task
{
    $next= NULL;
    $today= gmdate('Y-m-d', strToClientTime(getGMTString()));
    foreach(Task::getAll(array(
        'category'      => TCATEGORY_MILESTONE,
        'status_min'    => STATUS_UPCOMING,
        'status_max'    => STATUS_BLOCKED,
        'visible_only'  => true,
    )) as $milestone) {
        $date= getPlannedDate($milestone);
        if($date >= $today && (!$next || $date < getPlannedDate($next))
            && ($project= Project::getVisibleById($milestone->project)) && $project->status < STATUS_COMPLETED) {
            $next= $milestone;
        }
    }
    return $next;
}
