<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**\file
* The view "only what is assigned to me", for people with level_view PUB_LEVEL_ASSIGNED
*
* They see:
* - tasks which are assigned to them, and the milestones of these tasks
* - comments and files of these tasks, and of tasks they have created
* - like everybody what they have created themselves
*
* The layers still count: nothing below PUB_LEVEL_OPEN is shown. Other things, like a topic, can be assigned as well.
*
* This is the only place with this rule. It is used by all queries, by Project::validateViewItem() and canMemberSeeItem().
*/

/**
* condition for items "i", without the check of level_view. Uses only integers.
*/
function buildAssignedCondition(int|string $person_id): string
{
    $prefix= confGet('DB_TABLE_PREFIX');
    $person= intval($person_id);

    $assigned= "SELECT atp.task FROM {$prefix}taskperson atp, {$prefix}item aitp, {$prefix}item ait
        WHERE atp.person = $person
            AND aitp.id = atp.id
            AND aitp.state = " . ITEM_STATE_OK . "
            AND ait.id = atp.task
            AND ait.state = " . ITEM_STATE_OK . "
            AND ait.pub_level >= " . PUB_LEVEL_OPEN;
    $own= "SELECT aio.id FROM {$prefix}item aio
        WHERE aio.type = " . ITEM_TASK . "
            AND aio.state = " . ITEM_STATE_OK . "
            AND aio.created_by = $person";

    return "i.pub_level >= " . PUB_LEVEL_OPEN . " AND (
        i.id IN ($assigned)
        OR i.id IN (SELECT atm.for_milestone FROM {$prefix}task atm WHERE atm.for_milestone != 0 AND atm.id IN ($assigned))
        OR i.id IN (SELECT ac.id FROM {$prefix}comment ac WHERE ac.task IN ($assigned) OR ac.task IN ($own))
        OR i.id IN (SELECT af.id FROM {$prefix}file af WHERE af.parent_item IN ($assigned) OR af.parent_item IN ($own))
    )";
}


/**
* extends "i.pub_level >= upp.level_view" in queries. Empty for everybody who does not use this view in any project.
*/
function getSqlForAssigned(int|string|null $person_id): string
{
    static $conditions= array();
    $id= intval($person_id);
    if(!isset($conditions[$id])) {
        $prefix= confGet('DB_TABLE_PREFIX');
        $dbh= new DB_Mysql;
        $sth= $dbh->prepare("SELECT id from {$prefix}projectperson WHERE person = $id AND level_view = " . PUB_LEVEL_ASSIGNED);
        $sth->execute();
        $conditions[$id]= $sth->fetchall_assoc()
            ? "OR (upp.level_view = " . PUB_LEVEL_ASSIGNED . " AND " . buildAssignedCondition($id) . ")"
            : '';
    }
    return $conditions[$id];
}


/**
* does a member with this view see the item? Always false for members with other views.
*/
function isVisibleAsAssigned(ProjectPerson $project_person, DbProjectItem $item): bool
{
    if($project_person->level_view != PUB_LEVEL_ASSIGNED || !$item->id) {
        return false;
    }
    $prefix= confGet('DB_TABLE_PREFIX');
    $dbh= new DB_Mysql;
    $sth= $dbh->prepare("SELECT i.id from {$prefix}item i WHERE i.id = " . intval($item->id) . " AND " . buildAssignedCondition($project_person->person));
    $sth->execute();
    return (bool)$sth->fetchall_assoc();
}
