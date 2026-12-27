<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

require_once(confGet('DIR_STREBER') . 'render/render_page.inc.php');
require_once(confGet('DIR_STREBER') . 'std/plan.inc.php');

/**
* "Your plan" at home: what waits for the current user
*/
class PlanBlock extends PageBlock
{
    const MAX_ENTRIES = 20;

    public function __construct($args=NULL)
    {
        parent::__construct(array(
            'title' => __('Your plan'),
            'id'    => 'plan',
        ));
    }

    public function __toString()
    {
        return "";
    }

    public function render($args=NULL)
    {
        global $PH;

        $this->render_blockStart();

        $plan= getPlan();
        if(!$plan) {
            $this->renderEmptyPlan();
        }
        else {
            $show_all= get('plan') == 'all';
            echo "<table class='list plan'>";
            echo "<tr><th>" . __('To do','Column header of the plan') . "</th><th>" . __('Until','Column header of the plan') . "</th><th class=plan_item>" . __('Item') . "</th><th class=plan_project>" . __('Project') . "</th></tr>";
            foreach($show_all ? $plan : array_slice($plan, 0, self::MAX_ENTRIES) as $entry) {
                $this->renderEntry($entry);
            }
            echo "</table>";
            if(!$show_all && count($plan) > self::MAX_ENTRIES) {
                echo "<p class=more>" . $PH->getLink('home', sprintf(__('Show all %s'), count($plan)), array('plan' => 'all')) . "</p>";
            }
        }
        $this->render_blockEnd();
    }


    private function renderEntry($entry)
    {
        global $PH;
        global $g_prio_names;
        $reasons= array(
            PLAN_FEEDBACK   => __('Answer','What to do in the plan'),
            PLAN_SUGGESTION => __('Decide','What to do in the plan'),
            PLAN_APPROVAL   => __('Approve','What to do in the plan'),
            PLAN_TASK       => __('Task','What to do in the plan'),
            PLAN_BLOCKED    => __('Blocked','What to do in the plan'),
            PLAN_REJECTED   => __('Rejected','What to do in the plan'),
        );
        $item= $entry['item'];
        $task= $entry['task'];

        ### item ###
        $notes= array();
        if($item->type == ITEM_TASK) {
            $link= $task->getLink(false, false);
            if($entry['reason'] != PLAN_APPROVAL && $task->prio && $task->prio < PRIO_NORMAL) {
                $notes[]= asHtml($g_prio_names[$task->prio]);
            }
            if($entry['reason'] != PLAN_SUGGESTION && ($question= getOpenQuestion($task))) {
                $notes[]= $this->buildComment($question);
            }
        }
        else {
            ### files don't have a getLink() ###
            $item_link= $item->type == ITEM_FILE
                    ? $PH->getLink('fileView', $item->name, array('file' => $item->id))
                    : $item->getLink(false);
            $link= $task ? $task->getLink(false, false) : $item_link;
            if($item->type == ITEM_COMMENT) {
                $notes[]= $this->buildComment($item);
            }
            else {
                $notes[]= ($task ? $item_link : __('suggested')) . $this->buildAuthor($item);
            }
        }
        if($entry['reason'] == PLAN_SUGGESTION && $item->type == ITEM_TASK) {
            $notes[]= __('suggested') . $this->buildAuthor($item);
        }

        ### date ###
        $due= '';
        if($entry['due'] !== '') {
            $late= $entry['due'] < gmdate('Y-m-d', strToClientTime(getGMTString()));
            $due= '<span' . ($late ? ' class=overdue title="' . asHtml(__('overdue')) . '"' : '') . '>' . asHtml(renderDate($entry['due'])) . '</span>';
        }

        echo "<tr class='plan_reason_{$entry['reason']}'>"
            . "<td><nobr>" . $reasons[$entry['reason']] . "</nobr></td>"
            . "<td><nobr>$due</nobr></td>"
            . "<td class=plan_item><b>$link</b>" . $this->buildDecisionLinks($item, $entry['reason']) . ($notes ? "<div class=sub>" . join(' &middot; ', $notes) . "</div>" : '') . "</td>"
            . "<td class=plan_project>" . $PH->getLink('projView', $entry['project']->getShort(), array('prj' => $entry['project']->id)) . "</td>"
            . "</tr>\n";
    }


    private function buildDecisionLinks($item, $reason)
    {
        global $PH;
        $links= $reason == PLAN_SUGGESTION || $reason == PLAN_APPROVAL ? buildDecisionLinks($item) : array();
        if($reason == PLAN_TASK && !$item->isEditable() && canReportDone($item)) {
            $links[]= $PH->getLink('taskReportDone', __('Report as done'), array('tsk' => $item->id));
        }
        return $links ? "<span class=plan_decision>" . join(' ', $links) . "</span>" : '';
    }


    private function buildComment($comment)
    {
        $text= trim($comment->name) !== '' ? $comment->name : preg_replace('/\s+/', ' ', trim($comment->description));
        if(mb_strlen($text, 'UTF-8') > 80) {
            $text= mb_substr($text, 0, 80, 'UTF-8') . '…';
        }
        return '&ldquo;' . asHtml($text) . '&rdquo;' . $this->buildAuthor($comment);
    }


    private function buildAuthor($item)
    {
        $person= Person::getVisibleById($item->created_by);
        return $person ? ' ' . __('by') . ' ' . asHtml($person->name) : '';
    }


    private function renderEmptyPlan()
    {
        echo "<div class=text>" . __('Nothing waits for you.');
        if($milestone= getNextPlannedMilestone()) {
            echo ' ' . __('Next milestone') . ': ' . $milestone->getLink(false) . ', ' . asHtml(renderDate(getPlannedDate($milestone)));
        }
        echo "</div>";
    }
}
