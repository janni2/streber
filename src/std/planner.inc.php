<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**\file
* What a program may do with the profile "Agent: Planner"
*
* It is the only one that can do more than suggest: create tasks for the team, assign them, and decide about suggestions of
* the team and of other agents. Somebody has to give this role to the person in each project. The token of a human project
* manager can not do this.
*
* These stay with humans: deleting, everything clients and other people from outside get to see, what clients want, and the
* approval of completed tasks.
*/

require_once(confGet('DIR_STREBER') . 'std/plan.inc.php');


/**
* has the current user the role in this project?
*/
function isCurrentUserPlanner(Project $project): bool
{
    $pp= $project->getCurrentProjectPerson();
    return $pp && intval($pp->role) == PROFILE_AGENT_PLANNER && $pp->level_create >= PUB_LEVEL_OPEN;
}


/**
* agents with less rights than the planner
*/
function isAgentRole(ProjectPerson $project_person): bool
{
    return in_array(intval($project_person->role), array(PROFILE_AGENT, PROFILE_AGENT_DEVELOPER, PROFILE_AGENT_USER));
}


/**
* only suggestions of the team and of agents. What clients want is decided by a human.
*/
function canPlannerDecide(DbProjectItem $item): bool
{
    $project= Project::getVisibleById($item->project);
    if(!$project || !isCurrentUserPlanner($project) || getDecision($item) != PLAN_SUGGESTION) {
        return false;
    }
    foreach($project->getProjectPeople() as $pp) {
        if($pp->person == $item->created_by) {
            return isAgentRole($pp) || $pp->level_create >= PUB_LEVEL_OPEN;
        }
    }
    return false;
}


/**
* Assigning a task shows it to those who see only assigned tasks. For people from outside this is a publication, so a human
* has to do it.
*/
function canPlannerAssignTo(ProjectPerson $project_person): bool
{
    return $project_person->level_view <= PUB_LEVEL_OPEN && $project_person->level_create >= PUB_LEVEL_OPEN
        || in_array(intval($project_person->role), array(PROFILE_AGENT, PROFILE_AGENT_DEVELOPER));
}


/**
* how many items of a project the current user has created or changed within a day
*/
function countChangesOfToday(Project $project): int
{
    global $auth;
    $prefix= confGet('DB_TABLE_PREFIX');
    $me= intval($auth->cur_user->id);
    $project_id= intval($project->id);
    $since= gmdate('Y-m-d H:i:s', time() - 24 * 60 * 60);
    $dbh= new DB_Mysql;

    $count= 0;
    foreach(array(
        "SELECT COUNT(*) from {$prefix}item i
            WHERE i.project = $project_id AND i.created_by = $me AND i.created >= :since",
        "SELECT COUNT(DISTINCT c.item) from {$prefix}itemchange c, {$prefix}item i
            WHERE i.id = c.item AND i.project = $project_id AND i.created_by != $me AND c.modified_by = $me AND c.modified >= :since",
    ) as $query) {
        $sth= $dbh->prepare($query);
        $sth->execute(array('since' => $since));
        $row= $sth->fetch_row();
        $count+= intval($row[0]);
    }
    return $count;
}
