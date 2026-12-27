<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**\file
* Pages for programs, which answer with json. They are opened with an access token, see std/access_token.inc.php,
* and show only what the person of the token can see. The MCP server in mcp.inc.php uses the same functions.
*/

require_once(confGet('DIR_STREBER') . 'std/access_token.inc.php');
require_once(confGet('DIR_STREBER') . 'std/plan.inc.php');
require_once(confGet('DIR_STREBER') . 'std/layers.inc.php');
require_once(confGet('DIR_STREBER') . 'std/planner.inc.php');
require_once(confGet('DIR_STREBER') . 'pages/decision.inc.php');


/**
* the answer of a page, if it has been called by callApi()
*/
class ApiAnswer extends Exception
{
    public $data;

    public function __construct($data, $status)
    {
        parent::__construct('', $status);
        $this->data= $data;
    }
}


/**
* ends the page with this answer
*/
function answerApi($data, $status= 200)
{
    global $g_catches_api_answer;
    if($g_catches_api_answer) {
        throw new ApiAnswer($data, $status);
    }
    sendJson($data, $status);
    exit();
}


/**
* calls one of the functions below without sending anything, returns the data and the http status
*/
function callApi($function, $params)
{
    global $g_catches_api_answer;
    clearRequestVars();
    addRequestVars($params);
    $g_catches_api_answer= true;
    try {
        $function();
        trigger_error("$function() did not answer", E_USER_ERROR);
    }
    catch(ApiAnswer $answer) {
        return array($answer->data, $answer->getCode());
    }
    finally {
        $g_catches_api_answer= false;
    }
}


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
        ### the planner gets only what it can decide, the rest waits for a human ###
        if(isCurrentUserPlanner($e['project']) && ($e['reason'] == PLAN_APPROVAL || $e['reason'] == PLAN_SUGGESTION && !canPlannerDecide($e['item']))) {
            continue;
        }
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
    answerApi(array('person' => (string)$auth->cur_user->name, 'plan' => $plan));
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
    answerApi(array('projects' => $projects));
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
    answerApi(array('tasks' => array_slice($tasks, 0, $limit), 'complete' => count($tasks) <= $limit));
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
    answerApi($data);
}


/**
* suggest a new task. Whatever the rights of the person are, a human decides about it. @ingroup pages
*/
function apiSuggestTask()
{
    requirePostForApi();
    $project= getProjectForApi(intval(get('prj')));
    $task= getNewTaskForApi($project, PUB_LEVEL_SUGGESTED);
    requireMemberForApi($project);
    checkSuggestionLimitForApi($project);
    $task->insert();
    answerApi(buildTaskForApi(Task::getVisibleById($task->id), $project), 201);
}


/**
* the name, description and type somebody sent, not saved yet
*/
function getNewTaskForApi($project, $pub_level)
{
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
    return new Task(array(
        'id'            => 0,
        'name'          => $name,
        'description'   => (string)get('description'),
        'project'       => $project->id,
        'status'        => STATUS_NEW,
        'prio'          => PRIO_NORMAL,
        'category'      => $types[$type],
        'pub_level'     => $pub_level,
    ));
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

    ### the planner answers questions of the team, but not in public below something the team can't see ###
    $pub_level= PUB_LEVEL_SUGGESTED;
    if(isCurrentUserPlanner($project)) {
        checkPlannerLimitForApi($project);
        $pub_level= $task->pub_level >= PUB_LEVEL_OPEN ? PUB_LEVEL_OPEN : PUB_LEVEL_SUGGESTED;
    }
    else {
        checkSuggestionLimitForApi($project);
    }

    $comment= new Comment(array(
        'id'            => 0,
        'name'          => mb_substr(trim((string)get('title')), 0, 200),
        'description'   => $text,
        'project'       => $task->project,
        'task'          => $task->id,
        'pub_level'     => $pub_level,
    ));
    $comment->insert();
    $task->removeFeedbackRequest();
    answerApi(array('id' => intval($comment->id), 'task' => intval($task->id), 'layer' => getLayerForApi($comment)), 201);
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
    answerApi(buildTaskForApi(Task::getVisibleById($task->id), $project));
}


/**
* members of a project, for the planner @ingroup pages
*/
function apiPeople()
{
    $project= getProjectForApi(intval(get('prj')));
    requirePlannerForApi($project);
    global $g_user_profile_names;
    $people= array();
    foreach($project->getProjectPeople() as $pp) {
        if($person= $pp->getPerson()) {
            $people[]= array(
                'id'            => intval($person->id),
                'name'          => (string)$person->name,
                'role'          => (string)($g_user_profile_names[$pp->role] ?? $pp->name),
                'can_be_assigned' => canPlannerAssignTo($pp),
            );
        }
    }
    answerApi(array('people' => $people));
}


/**
* the planner creates a task for the team @ingroup pages
*
* - prj, name, description, type    like apiSuggestTask
* - priority, milestone, person     optional
*/
function apiCreateTask()
{
    requirePostForApi();
    $project= getProjectForApi(intval(get('prj')));
    requirePlannerForApi($project);
    checkPlannerLimitForApi($project);

    $task= getNewTaskForApi($project, PUB_LEVEL_OPEN);
    $prios= array('urgent' => PRIO_URGENT, 'high' => PRIO_HIGH, 'normal' => PRIO_NORMAL, 'lower' => PRIO_LOWER, 'lowest' => PRIO_LOWEST);
    $prio= (string)get('priority', 'normal');
    if(!isset($prios[$prio])) {
        abortApi(400, 'the priority has to be one of ' . join(', ', array_keys($prios)));
    }
    $task->prio= $prios[$prio];
    if($milestone_id= intval(get('milestone'))) {
        $milestone= Task::getVisibleById($milestone_id);
        if(!$milestone || $milestone->state != ITEM_STATE_OK || $milestone->project != $project->id || $milestone->category != TCATEGORY_MILESTONE) {
            abortApi(400, 'there is no such milestone in this project');
        }
        $task->for_milestone= $milestone->id;
    }
    $person_id= intval(get('person'));
    if($person_id) {
        getAssigneeForApi($project, $person_id);
    }
    $task->insert();
    if($person_id) {
        assignForApi($task, $person_id);
    }
    answerApi(buildTaskForApi(Task::getVisibleById($task->id), $project), 201);
}


/**
* the planner assigns an open task to one more person @ingroup pages
*/
function apiAssignTask()
{
    requirePostForApi();
    $task= getTaskForApi();
    $project= getProjectForApi($task->project);
    requirePlannerForApi($project);
    checkPlannerLimitForApi($project);
    if($task->pub_level < PUB_LEVEL_OPEN || $task->status < STATUS_NEW || $task->status >= STATUS_COMPLETED
        || !in_array($task->category, array(TCATEGORY_TASK, TCATEGORY_BUG))) {
        abortApi(400, 'only tasks which are open for the team and not done can be assigned. Suggestions have to be accepted first');
    }
    $person= getAssigneeForApi($project, intval(get('person')));
    if(!$task->isAssignedToPerson($person)) {
        assignForApi($task, $person->id);
    }
    answerApi(buildTaskForApi(Task::getVisibleById($task->id), $project));
}


/**
* the planner accepts or rejects a suggestion @ingroup pages
*
* - item        task, comment, file or effort
* - decision    accept or reject, reject only for tasks
* - reason      needed to reject
*/
function apiDecide()
{
    requirePostForApi();
    $item= DbProjectItem::getVisibleById(intval(get('item')));
    $project= $item && $item->state == ITEM_STATE_OK ? Project::getVisibleById($item->project) : NULL;
    if(!$project || $project->state != ITEM_STATE_OK || !($item= DbProjectItem::getObjectById($item->id))) {
        abortApi(404, 'there is no such item, or you can not see it');
    }
    requirePlannerForApi($project);
    checkPlannerLimitForApi($project);
    if(!canPlannerDecide($item)) {
        abortApi(403, 'this does not wait for your decision. Suggestions of clients and completed tasks are decided by a human');
    }
    $decision= (string)get('decision');
    $reason= trim((string)get('reason'));
    if($decision == 'accept') {
        acceptItem($item, PLAN_SUGGESTION);
    }
    else if($decision == 'reject') {
        if($item->type != ITEM_TASK) {
            abortApi(400, 'only tasks can be rejected. Leave this for a human');
        }
        if($reason === '') {
            abortApi(400, 'a reason is needed, so others know what to do');
        }
        rejectItem($item, PLAN_SUGGESTION, $reason);
    }
    else {
        abortApi(400, 'the decision has to be accept or reject');
    }
    answerApi(array('id' => intval($item->id), 'decision' => $decision, 'layer' => getLayerForApi($item)));
}


function requirePlannerForApi($project)
{
    if(!isCurrentUserPlanner($project)) {
        abortApi(403, 'this needs the role "Agent: Planner" in the project. You can suggest tasks instead');
    }
}


function getAssigneeForApi($project, $person_id)
{
    foreach($project->getProjectPeople() as $pp) {
        if($pp->person == $person_id && ($person= $pp->getPerson())) {
            if(!canPlannerAssignTo($pp)) {
                abortApi(403, 'tasks for clients and people from outside have to be assigned by a human');
            }
            return $person;
        }
    }
    abortApi(400, 'this person is not a member of the project');
}


function assignForApi($task, $person_id)
{
    require_once(confGet('DIR_STREBER') . 'db/class_taskperson.inc.php');
    $assignment= new TaskPerson(array(
        'id'        => 0,
        'person'    => intval($person_id),
        'task'      => $task->id,
        'project'   => $task->project,
        'comment'   => '',
    ));
    $assignment->insert();
    $task->nowChangedByUser();
}


/**
* the brake for the planner, because nobody has to decide about its tasks
*/
function checkPlannerLimitForApi($project)
{
    if(countChangesOfToday($project) >= confGet('MAX_PLANNER_CHANGES')) {
        abortApi(429, 'you have changed enough in this project for today. Stop here and tell your user, that a human should have a look first');
    }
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
    foreach(getSuggestionsForProjects(array($project->id), $auth->cur_user->id) as $item) {
        $count+= $item->type != ITEM_TASK || $item->status < STATUS_APPROVED ? 1 : 0;
    }
    if($count >= $limit) {
        abortApi(429, "$count of your suggestions in this project wait for a decision. Stop here and tell your user, that the project manager has to decide first");
    }
}


function abortApi($status, $message)
{
    answerApi(array('error' => $message), $status);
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
