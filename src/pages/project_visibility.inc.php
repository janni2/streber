<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

require_once(confGet('DIR_STREBER') . 'std/layers.inc.php');
require_once(confGet('DIR_STREBER') . 'db/class_task.inc.php');
require_once(confGet('DIR_STREBER') . 'db/class_comment.inc.php');
require_once(confGet('DIR_STREBER') . 'db/class_file.inc.php');
require_once(confGet('DIR_STREBER') . 'db/class_effort.inc.php');

/**
* who can see which items of a project, or only what one team member sees @ingroup pages
*
* The page is only for project managers and never shows more than they can see themselves.
*/
function projViewVisibility()
{
    global $PH;

    if(!$project= Project::getVisibleById(getOnePassedId('prj', 'projects_*'))) {
        $PH->abortWarning("invalid project-id");
        return;
    }
    if(!$project->isCurrentUserManager()) {
        $PH->abortWarning(__("insufficient rights"), ERROR_RIGHTS);
        return;
    }

    $team= array();
    foreach($project->getProjectPeople() as $pp) {
        if($pp->getPerson()) {
            $team[$pp->person]= $pp;
        }
    }
    $viewer= $team[intval(get('person'))] ?? NULL;

    $PH->defineFromHandle(array('prj' => $project->id, 'person' => $viewer ? $viewer->person : ''));

    ### set up page ####
    {
        $page= new Page();
        $page->cur_tab= 'projects';
        $page->crumbs= build_project_crumbs($project);
        $page->options= build_projView_options($project);
        $page->title= $project->name;
        $page->title_minor= $viewer
            ? sprintf(__('As seen by %s'), $viewer->getPerson()->name)
            : __('Who sees what');
        $page->type= __("Project", "Page Type");
        echo(new PageHeader);
    }
    echo (new PageContentOpen);

    ### choose a person ###
    $links= array($viewer
        ? $PH->getLink('projViewVisibility', __('Everybody'), array('prj' => $project->id))
        : '<b>' . __('Everybody') . '</b>');
    foreach($team as $person_id => $pp) {
        $links[]= $viewer && $viewer->person == $person_id
            ? '<b>' . asHtml($pp->getPerson()->name) . '</b>'
            : $PH->getLink('projViewVisibility', $pp->getPerson()->name, array('prj' => $project->id, 'person' => $person_id));
    }
    echo "<div class=layer_people>" . __('View as') . ": " . join(' ', $links) . "</div>";

    ### items ###
    $tasks= Task::getAll(array(
        'project'       => $project->id,
        'status_min'    => STATUS_UNDEFINED,
        'status_max'    => STATUS_APPROVED,
        'order_by'      => 'name',
    ));
    $children= array();
    foreach(Comment::getAll(array('project' => $project->id)) as $comment) {
        $children[$comment->task][]= $comment;
    }
    foreach(File::getAll(array('project' => $project->id)) as $file) {
        $children[$file->parent_item][]= $file;
    }

    $groups= array(
        __('Milestones')    => array(TCATEGORY_MILESTONE, TCATEGORY_VERSION),
        __('Tasks')         => array(TCATEGORY_TASK, TCATEGORY_BUG, TCATEGORY_FOLDER),
        __('Topics')        => array(TCATEGORY_DOCU),
    );
    foreach($groups as $title => $categories) {
        $rows= array();
        foreach($tasks as $task) {
            if(in_array($task->category, $categories)) {
                $rows[]= array($task, $task->getLink(false, false), 0);
                foreach($children[$task->id] ?? array() as $child) {
                    $rows[]= array($child, buildVisibilityChild($child), 1);
                }
            }
        }
        renderVisibilityTable($title, $rows, $team, $viewer);
    }

    ### files of the project itself ###
    $rows= array();
    foreach(array_merge($children[0] ?? array(), $children[$project->id] ?? array()) as $child) {
        $rows[]= array($child, buildVisibilityChild($child), 0);
    }
    renderVisibilityTable(__('Files'), $rows, $team, $viewer);

    ### there can be many efforts, so only count them ###
    $efforts= Effort::getAll(array('project' => $project->id));
    if($efforts) {
        $counts= array();
        foreach($viewer ? array($viewer) : $team as $pp) {
            $seen= array_filter($efforts, function($effort) use ($pp) { return canMemberSeeItem($pp, $effort); });
            $counts[]= asHtml($pp->getPerson()->name) . ': ' . sprintf(__('%s of %s'), count($seen), count($efforts));
        }
        echo "<p class=layer_efforts><b>" . __('Efforts') . "</b> " . join(', ', $counts) . "</p>";
    }
    echo "<p class=layer_hint>" . __('Closed tasks and things which others keep private are not listed.') . "</p>";

    echo (new PageContentClose);
    echo (new PageHtmlEnd());
}


/**
* a comment or file below its task
*/
function buildVisibilityChild($item)
{
    global $PH;
    if($item->type == ITEM_FILE) {
        return __('File') . ': ' . $PH->getLink('fileView', $item->name, array('file' => $item->id));
    }
    $text= trim($item->name) !== '' ? $item->name : preg_replace('/\s+/', ' ', trim($item->description));
    if(mb_strlen($text, 'UTF-8') > 60) {
        $text= mb_substr($text, 0, 60, 'UTF-8') . '…';
    }
    return __('Comment') . ': ' . $PH->getLink('commentView', $text === '' ? '#' . $item->id : $text, array('comment' => $item->id));
}


/**
* $rows are arrays with item, link and indention. With a $viewer only what this person sees is listed.
*/
function renderVisibilityTable($title, $rows, $team, $viewer)
{
    if(!$rows) {
        return;
    }
    $num_all= count($rows);
    if($viewer) {
        $rows= array_filter($rows, function($row) use ($viewer) { return isItemShownToMember($viewer, $row[0]); });
        $title.= ' (' . sprintf(__('%s of %s'), count($rows), $num_all) . ')';
    }

    echo "<h3>$title</h3>";
    echo "<table class='list visibility'>";
    echo "<tr><th class=visibility_item>" . __('Item') . "</th><th class=visibility_layer>" . __('Layer') . "</th><th class=visibility_move></th><th class=visibility_move></th>";
    if(!$viewer) {
        foreach($team as $pp) {
            echo "<th class=seen title='" . asHtml($pp->getPerson()->name) . "'>" . asHtml($pp->getPerson()->nickname ?: $pp->getPerson()->name) . "</th>";
        }
    }
    echo "</tr>";
    foreach($rows as $row) {
        list($item, $link, $indention)= $row;
        $moves= buildLayerMoveLinks($item);
        echo "<tr><td class='visibility_item" . ($indention ? ' child' : '') . "'>$link</td><td class=visibility_layer>" . buildLayerBadge($item) . "</td><td class=visibility_move>" . ($moves[1] ?? '') . "</td><td class=visibility_move>" . ($moves[-1] ?? '') . "</td>";
        if(!$viewer) {
            foreach($team as $pp) {
                $seen= isItemShownToMember($pp, $item);
                echo "<td class='seen " . ($seen ? 'yes' : 'no') . "' title='" . ($seen ? __('sees it') : __('does not see it')) . "'>" . ($seen ? '&#10003;' : '&ndash;') . "</td>";
            }
        }
        echo "</tr>\n";
    }
    echo "</table>";
}


/**
* comments are also hidden from those who can't see their author, except below their own tasks, see getReadableComments()
*/
function isItemShownToMember($project_person, $item)
{
    static $authors= array();

    if(!canMemberSeeItem($project_person, $item)) {
        return false;
    }
    $viewer= $project_person->getPerson();
    if($item->type != ITEM_COMMENT || $item->created_by == $viewer->id || $viewer->user_rights & (RIGHT_VIEWALL | RIGHT_PERSON_VIEWALL)) {
        return true;
    }
    if($item->task && ($task= Task::getById($item->task)) && isPersonConcerned($task, $viewer->id)) {
        return true;
    }
    if(!isset($authors[$viewer->id])) {
        $prefix= confGet('DB_TABLE_PREFIX');
        $dbh= new DB_Mysql;
        $sth= $dbh->prepare(
            "SELECT DISTINCT pp.person from {$prefix}projectperson upp, {$prefix}projectperson pp, {$prefix}item ipp, {$prefix}project p
            WHERE upp.person = " . intval($viewer->id) . "
                AND upp.state = 1
                AND p.id = upp.project
                AND p.state = 1
                AND p.status > 0
                AND pp.project = p.id
                AND pp.state = 1
                AND ipp.id = pp.id
                AND (ipp.pub_level >= upp.level_view OR ipp.created_by = " . intval($viewer->id) . ")"
        );
        $sth->execute("",1);
        $authors[$viewer->id]= array_column($sth->fetchall_assoc(), 'person');
    }
    return in_array($item->created_by, $authors[$viewer->id]);
}
