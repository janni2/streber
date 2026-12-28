<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**\file
* Shows the layer (publication level) of items, who can see them, and offers to move them
*
* This only decides what is displayed. The rights are checked by DbProjectItem::canSetPubLevel().
*/

require_once(confGet('DIR_STREBER') . 'db/class_project.inc.php');
require_once(confGet('DIR_STREBER') . 'db/class_projectperson.inc.php');


/**
* what a layer means, from the inside to the outside
*/
function getLayerDescription(int|string $pub_level): string
{
    $descriptions= array(
        PUB_LEVEL_PRIVATE   => __('only the author sees it'),
        PUB_LEVEL_SUGGESTED => __('proposed, only the project management sees it'),
        PUB_LEVEL_INTERNAL  => __('only the project management sees it'),
        PUB_LEVEL_OPEN      => __('the team sees it'),
        PUB_LEVEL_CLIENT    => __('the client sees it, too'),
        PUB_LEVEL_CLIENTEDIT=> __('the client sees it and can change it'),
    );
    return $descriptions[intval($pub_level)] ?? '';
}


/**
* The team sees all layers. Others only learn that something they wrote has not been accepted yet.
*/
function isLayerShown(object $item): bool
{
    global $auth;
    static $in_team= array();

    if(!isset($item->pub_level) || !$item->project) {
        return false;
    }
    if($item->created_by == $auth->cur_user->id && $item->pub_level < PUB_LEVEL_OPEN) {
        return true;
    }
    if(!isset($in_team[$item->project])) {
        $project= Project::getById($item->project);
        $in_team[$item->project]= $project && $project->isCurrentUserInTeam();
    }
    return $in_team[$item->project];
}


/**
* did the current user create the item, or is it assigned to them?
*/
function isCurrentUserConcerned(DbProjectItem $item): bool
{
    global $auth;
    return isPersonConcerned($item, $auth->cur_user->id);
}


function isPersonConcerned(DbProjectItem $item, int|string $person_id): bool
{
    if($item->created_by == $person_id) {
        return true;
    }
    if(!$item instanceof Task) {
        return false;
    }
    foreach($item->getAssignedPeople(false) as $person) {
        if($person->id == $person_id) {
            return true;
        }
    }
    return false;
}


/**
* can the current user attach files to an item? Who suggested a task or works on it can do this without the right to edit it.
*/
function canAttachFiles(DbProjectItem $item): bool
{
    if($item->state != ITEM_STATE_OK || Auth::isAnonymousUser() || !($project= Project::getVisibleById($item->project))) {
        return false;
    }
    return $project->validateEditItem($item, false)
        || ($item instanceof Task && $project->validateViewItem($item) && isCurrentUserConcerned($item));
}


/**
* the comments which are shown below an item, as array(comment, author). The author is NULL for people the current
* user can't see. Only those who are concerned get their comments.
*/
function getReadableComments(Task $item): array
{
    $comments= array();
    $is_concerned= isCurrentUserConcerned($item);
    foreach($item->getComments(array('order_by' => 'created')) ?: array() as $comment) {
        $author= Person::getVisibleById($comment->created_by);
        if($author || $is_concerned) {
            $comments[]= array($comment, $author ?: NULL);
        }
    }
    return $comments;
}


/**
* name of the layer, or nothing if it doesn't matter to the current user
*/
function buildLayerBadge(object $item): string
{
    if(!isLayerShown($item)) {
        return '';
    }
    $level= intval($item->pub_level);
    return "<span class='layer layer_$level' title='" . asHtml(getLayerDescription($level)) . "'>" . asHtml(renderPubLevelName($level)) . "</span>";
}


/**
* the layers the current user may move an item to, without its own
*
* Only authors can make something private, for all others it would just vanish.
*/
function getLayersToMove(DbProjectItem $item): array
{
    global $auth;
    $levels= array();
    if($item->isEditable()) {
        for($level= PUB_LEVEL_PRIVATE; $level <= PUB_LEVEL_CLIENTEDIT; $level++) {
            if($level != $item->pub_level
                && ($level != PUB_LEVEL_PRIVATE || $item->created_by == $auth->cur_user->id)
                && $item->canSetPubLevel($level)) {
                $levels[]= $level;
            }
        }
    }
    return $levels;
}


/**
* the layer one step further out ($direction 1) or back inside (-1), NULL if there is none
*/
function getNextLayer(DbProjectItem $item, int $direction): ?int
{
    $levels= array_filter(getLayersToMove($item), function($level) use ($item, $direction) {
        return ($level - $item->pub_level) * $direction > 0;
    });
    if(!$levels) {
        return NULL;
    }
    return $direction > 0 ? min($levels) : max($levels);
}


/**
* all layers side by side, those the item can be moved to are links
*/
function buildLayerStrip(DbProjectItem $item, array $link_params= array()): string
{
    global $PH;

    if(!$levels= getLayersToMove($item)) {
        return buildLayerBadge($item);
    }
    $buffer= '';
    for($level= PUB_LEVEL_PRIVATE; $level <= PUB_LEVEL_CLIENTEDIT; $level++) {
        if($level == $item->pub_level) {
            $buffer.= buildLayerBadge($item) ?: "<span class=layer>" . asHtml(renderPubLevelName($level)) . "</span>";
        }
        else if(in_array($level, $levels)) {
            $buffer.= "<span class=layer_link title='" . asHtml(getLayerDescription($level)) . "'>"
                . $PH->getLink('itemsSetPubLevel', renderPubLevelName($level), array('item' => $item->id, 'item_pub_level' => $level) + $link_params)
                . "</span>";
        }
    }
    return "<span class=layers>$buffer</span>";
}


/**
* short links for places with little space, like comments. The keys are 1 (out) and -1 (back).
*/
function buildLayerMoveLinks(DbProjectItem $item, array $link_params= array()): array
{
    global $PH;
    $links= array();
    foreach(array(1 => __('Move out to %s'), -1 => __('Move back to %s')) as $direction => $text) {
        if($level= getNextLayer($item, $direction)) {
            $links[$direction]= "<span class=layer_link title='" . asHtml(getLayerDescription($level)) . "'>"
                . $PH->getLink('itemsSetPubLevel', sprintf($text, renderPubLevelName($level)), array('item' => $item->id, 'item_pub_level' => $level) + $link_params)
                . "</span>";
        }
    }
    return $links;
}


/**
* can this team member see the item? Same rule as Project::validateViewItem() for the current user
*/
function canMemberSeeItem(ProjectPerson $project_person, DbProjectItem $item): bool
{
    $person= $project_person->getPerson();
    return $person && $person->user_rights & (RIGHT_VIEWALL | RIGHT_EDITALL)
        || $item->created_by == $project_person->person
        || $item->pub_level >= $project_person->level_view
        || isVisibleAsAssigned($project_person, $item);
}


/**
* everybody who can see the item, and a warning if somebody is assigned who can't. Only for project managers.
*/
function buildLayerAudience(DbProjectItem $item, Project $project): string
{
    if(!$project->isCurrentUserManager()) {
        return '';
    }
    $names= array();
    $blind= array();
    $assigned= $item->type == ITEM_TASK && $item instanceof Task
        ? array_map(function($person) { return $person->id; }, $item->getAssignedPeople(false))
        : array();
    foreach($project->getProjectPeople() as $pp) {
        if(!$person= $pp->getPerson()) {
            continue;
        }
        if(canMemberSeeItem($pp, $item)) {
            $names[]= asHtml($person->nickname ?: $person->name);
        }
        else if(in_array($person->id, $assigned)) {
            $blind[]= asHtml($person->name);
        }
    }
    $buffer= $names ? join(', ', $names) : '-';
    if($blind) {
        $buffer.= "<br><span class=layer_warning>" . sprintf(__('Assigned to %s, who can not see it'), join(', ', $blind)) . "</span>";
    }
    return $buffer;
}


/**
* layer and audience as fields of a summary
*/
function buildLayerSummary(DbProjectItem $item, ?Project $project): string
{
    $buffer= '';
    if(isLayerShown($item)) {
        $buffer.= "<div class=labeled><label>" . __('Layer') . "</label>" . buildLayerStrip($item) . "</div>";
    }
    if($project && ($audience= buildLayerAudience($item, $project))) {
        $buffer.= "<div class=labeled><label>" . __('Seen by') . "</label><span>$audience</span></div>";
    }
    return $buffer;
}
