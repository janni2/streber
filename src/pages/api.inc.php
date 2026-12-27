<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**\file
* Pages for programs, which answer with json. They are opened with an access token, see std/access_token.inc.php,
* and show only what the person of the token can see.
*/

require_once(confGet('DIR_STREBER') . 'std/access_token.inc.php');
require_once(confGet('DIR_STREBER') . 'std/plan.inc.php');
require_once(confGet('DIR_STREBER') . 'std/layers.inc.php');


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


/**
* @ingroup pages
*/
function apiProjects()
{
    $projects= array();
    foreach(Project::getAll() as $project) {
        $projects[]= array(
            'id'        => intval($project->id),
            'name'      => (string)$project->name,
            'summary'   => (string)$project->status_summary,
        );
    }
    sendJson(array('projects' => $projects));
}


/**
* tasks of a project, or a search in all projects @ingroup pages
*
* - prj, q      at least one of them
* - closed      1 to include approved and closed tasks
*/
function apiTasks()
{
    $query= trim((string)get('q'));
    $project_id= intval(get('prj'));
    if(!$project_id && $query === '') {
        abortApi(400, 'a project or a search text is needed');
    }
    if($project_id) {
        getProjectForApi($project_id);
    }

    $args= array(
        'visible_only'  => true,
        'status_min'    => STATUS_UPCOMING,
        'status_max'    => get('closed') ? STATUS_CLOSED : STATUS_COMPLETED,
        'order_by'      => 'prio, name',
    );
    if($project_id) {
        $args['project']= $project_id;
    }
    if($query !== '') {
        $args['search']= $query;
    }
    $tasks= array();
    $limit= 200;
    foreach(Task::getAll($args) as $task) {
        $project= Project::getVisibleById($task->project);
        if($project && $project->state == ITEM_STATE_OK) {
            $tasks[]= buildTaskForApi($task, $project);
        }
    }
    sendJson(array('tasks' => array_slice($tasks, 0, $limit), 'complete' => count($tasks) <= $limit));
}


/**
* a task with its description and comments @ingroup pages
*/
function apiTask()
{
    $task= getTaskForApi();
    $data= buildTaskForApi($task, Project::getVisibleById($task->project));
    $data['description']= (string)$task->description;
    $data['comments']= array();
    foreach(getReadableComments($task) as list($comment, $author)) {
        $data['comments'][]= array(
            'id'        => intval($comment->id),
            'author'    => $author ? (string)$author->name : NULL,
            'created'   => (string)$comment->created,
            'title'     => (string)$comment->name,
            'text'      => (string)$comment->description,
        ) + (isLayerShown($comment) ? array('layer' => getLayerForApi($comment)) : array());
    }
    sendJson($data);
}


/**
* suggest a new task. Whatever the rights of the person are, a human decides about it. @ingroup pages
*/
function apiSuggestTask()
{
    requirePostForApi();
    $project= getProjectForApi(intval(get('prj')));
    $types= array('task' => TCATEGORY_TASK, 'bug' => TCATEGORY_BUG);
    $type= (string)get('type', 'task');
    $name= trim((string)get('name'));
    if($name === '' || mb_strlen($name) > 200) {
        abortApi(400, 'a name with at most 200 characters is needed');
    }
    if(!isset($types[$type])) {
        abortApi(400, 'the type has to be task or bug');
    }
    if($type == 'bug' && !($project->settings & PROJECT_SETTING_ENABLE_BUGS)) {
        abortApi(400, 'this project does not use bugs, suggest a task instead');
    }
    requireMemberForApi($project);
    checkSuggestionLimitForApi($project);

    $task= new Task(array(
        'id'            => 0,
        'name'          => $name,
        'description'   => (string)get('description'),
        'project'       => $project->id,
        'status'        => STATUS_NEW,
        'prio'          => PRIO_NORMAL,
        'category'      => $types[$type],
        'pub_level'     => PUB_LEVEL_SUGGESTED,
    ));
    $task->insert();
    sendJson(buildTaskForApi(Task::getVisibleById($task->id), $project), 201);
}


/**
* suggest a comment. It answers a question somebody asked about the task. @ingroup pages
*/
function apiSuggestComment()
{
    requirePostForApi();
    $task= getTaskForApi();
    $text= trim((string)get('text'));
    if($text === '') {
        abortApi(400, 'a text is needed');
    }
    $project= Project::getVisibleById($task->project);
    requireMemberForApi($project);
    checkSuggestionLimitForApi($project);

    $comment= new Comment(array(
        'id'            => 0,
        'name'          => mb_substr(trim((string)get('title')), 0, 200),
        'description'   => $text,
        'project'       => $task->project,
        'task'          => $task->id,
        'pub_level'     => PUB_LEVEL_SUGGESTED,
    ));
    $comment->insert();
    $task->removeFeedbackRequest();
    sendJson(array('id' => intval($comment->id), 'task' => intval($task->id), 'layer' => getLayerForApi($comment)), 201);
}


/**
* the person has done an assigned task. The text is optional and becomes a suggested comment. @ingroup pages
*/
function apiReportDone()
{
    requirePostForApi();
    $task= getTaskForApi();
    if(!canReportDone($task)) {
        abortApi(403, 'only those who work on an open task can report it as done');
    }
    $project= Project::getVisibleById($task->project);
    requireMemberForApi($project);
    $text= trim((string)get('text'));
    if($text !== '') {
        $comment= new Comment(array(
            'id'            => 0,
            'name'          => '',
            'description'   => $text,
            'project'       => $task->project,
            'task'          => $task->id,
            'pub_level'     => PUB_LEVEL_SUGGESTED,
        ));
        $comment->insert();
    }
    reportDone($task);
    sendJson(buildTaskForApi(Task::getVisibleById($task->id), $project));
}


/**
* A brake for agents which answer each other or repeat themselves: they have to wait until somebody has decided about
* what they suggested so far.
*/
function checkSuggestionLimitForApi($project)
{
    global $auth;
    $limit= confGet('MAX_OPEN_SUGGESTIONS');
    $count= 0;
    foreach(getSuggestionsForProject($project->id, $auth->cur_user->id) as $item) {
        $count+= $item->type != ITEM_TASK || $item->status < STATUS_APPROVED ? 1 : 0;
    }
    if($count >= $limit) {
        abortApi(429, "$count of your suggestions in this project wait for a decision. Stop here and tell your user, that the project manager has to decide first");
    }
}


function abortApi($status, $message)
{
    sendJson(array('error' => $message), $status);
    exit();
}


function requirePostForApi()
{
    if(getServerVar('REQUEST_METHOD') != 'POST') {
        header('Allow: POST');
        abortApi(405, 'use POST');
    }
}


function getProjectForApi($id)
{
    $project= Project::getVisibleById($id);
    if(!$project || $project->state != ITEM_STATE_OK) {
        abortApi(404, 'there is no such project, or you can not see it');
    }
    return $project;
}


function getTaskForApi()
{
    $task= Task::getVisibleById(intval(get('tsk')));
    if(!$task || $task->state != ITEM_STATE_OK) {
        abortApi(404, 'there is no such task, or you can not see it');
    }
    getProjectForApi($task->project);
    return $task;
}


function requireMemberForApi($project)
{
    if(!$project->getCurrentProjectPerson()) {
        abortApi(403, 'only members of the project can do this');
    }
}


function getLayerForApi($item)
{
    $names= array(
        PUB_LEVEL_PRIVATE => 'private', PUB_LEVEL_SUGGESTED => 'suggested', PUB_LEVEL_INTERNAL => 'internal',
        PUB_LEVEL_OPEN => 'open', PUB_LEVEL_CLIENT => 'client', PUB_LEVEL_CLIENTEDIT => 'client_edit',
    );
    return $names[$item->pub_level] ?? NULL;
}


/**
* names are always english, unlike those on pages
*/
function buildTaskForApi($task, $project)
{
    $types= array(
        TCATEGORY_TASK => 'task', TCATEGORY_BUG => 'bug', TCATEGORY_DOCU => 'topic', TCATEGORY_FOLDER => 'folder',
        TCATEGORY_FOLDER_AND_DOCU => 'folder', TCATEGORY_EVENT => 'event', TCATEGORY_MILESTONE => 'milestone', TCATEGORY_VERSION => 'version',
    );
    $status= array(
        STATUS_UPCOMING => 'upcoming', STATUS_NEW => 'new', STATUS_OPEN => 'open', STATUS_BLOCKED => 'blocked',
        STATUS_COMPLETED => 'done?', STATUS_APPROVED => 'approved', STATUS_CLOSED => 'closed',
    );
    $prios= array(PRIO_URGENT => 'urgent', PRIO_HIGH => 'high', PRIO_NORMAL => 'normal', PRIO_LOWER => 'lower', PRIO_LOWEST => 'lowest');
    $milestone= $task->for_milestone ? Task::getVisibleById($task->for_milestone) : NULL;
    return array(
        'id'        => intval($task->id),
        'type'      => $types[$task->category] ?? 'task',
        'name'      => (string)$task->name,
        'project'   => array('id' => intval($project->id), 'name' => (string)$project->name),
        'status'    => $status[$task->status] ?? NULL,
        'priority'  => $prios[$task->prio] ?? NULL,
        'due'       => getDueDateOfTask($task) ?: NULL,
        'milestone' => $milestone ? (string)$milestone->name : NULL,
        'assigned'  => array_map(function($person) { return (string)$person->name; }, $task->getAssignedPeople()),
    ) + (isLayerShown($task) ? array('layer' => getLayerForApi($task)) : array());
}
