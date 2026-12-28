<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}

# streber - a php based project management system
# Copyright (c) 2005 Thomas Mann - thomas@pixtur.de
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**\file
 * pages to searching
 *
 * @author Thomas Mann
 */

define('RATE_TYPE_PROJECT', 10);
define('RATE_TYPE_PERSON', 10);
define('RATE_TYPE_COMPANY', 5);
define('RATE_TYPE_TASK', 2);
define('RATE_TYPE_COMMENT', 1);
define('RATE_TYPE_FILE', 1);
define('RATE_TYPE_EFFORT', 1);

define('RATE_LABEL_WIKI',3);
define('RATE_TASK_STATUS_CLOSED', 0.02);
define('RATE_TASK_STATUS_COMPLETED', 0.05);
define('RATE_TASK_IS_FOLDER',5);
define('RATE_PROJECT_IS_OPEN',3);
define('RATE_PROJECT_IS_CLOSED',0.5);
define('RATE_PROJECT_IS_TEMPLATE',0);

define('RATE_MATCHES_NAME',10);
define('RATE_IN_NAME_START',5);
define('RATE_NAME_START',3);
define('RATE_MATCHES_NAME_WORD',3);
define('RATE_IN_DETAILS',2);

define('RATE_DELETED',0.01);
define('RATE_MODIFIED_20_DAYS_AGO',3);
define('RATE_MODIFIED_2_MONTHS_AGO',2);






/**
* Class for handling information about a search result.
*
* The primary purpose is the rating of the relevance
*/
class SearchResult extends BaseObject
{
    public $type;
    public $status;
    public $name;
    public $project;
    public $html_location;
    public $item;
    public $rating;
    public $extract;
    public $is_done;
    public $jump_id;
    public $jump_params;                                    # parameter-list for PageHandler::show()

    public function __construct($args)
    {
        parent::__construct($args);
    }


    static function cmp($a, $b)
    {
       if ($a->rating == $b->rating) {
           return 0;
       }
       return ($a->rating < $b->rating) ? -1 : 1;
    }


    static function RateItem($item)
    {
        $rate=1;
        $age= time() - strToGMTime($item->modified);
        if($age < 24*60*60*20) {
            $rate *= RATE_MODIFIED_20_DAYS_AGO;
        }
        else if($age < 62 *60*60*20) {
            $rate *= RATE_MODIFIED_2_MONTHS_AGO;
        }
        if($item->state != 1) {
            $rate *= RATE_DELETED;
        }
        if($item->project && $project= Project::getById($item->project)) {
            if($project->status == STATUS_TEMPLATE) {
                $rate *= RATE_PROJECT_IS_TEMPLATE;
            }
            else if($project->status <= STATUS_OPEN) {
                $rate *= RATE_PROJECT_IS_OPEN;
            }
            else if($project->status > STATUS_COMPLETED) {
                $rate *= RATE_PROJECT_IS_CLOSED;
            }
        }
        return $rate;
    }

    static function GetExtract($item,$search)
    {
        $strings=array();
        foreach(explode(" ",$search) as $s) {
            if($s=trim($s)) {
                $s=str_replace('+','',$s);
                $s=str_replace('*','',$s);
                $strings[]= $s;
            }
        }
        $extract='';

        $s= implode('.*?',$strings);
        if(isset($item->description)) {
            $diz=$item->description;
            if(preg_match("/(.{0,90}$s.{0,120})/i",$diz, $matches)) {
                $extract= $matches[1];
            }
            else if(preg_match("/(.{0,90}".$strings[0].".{0,120})/i",$diz, $matches)) {
                $extract= $matches[1];
            }

        }
        $foo= asHtml($extract);
        return $foo;
    }

    static function RateTitle($item, $search)
    {
        $rate=1;

        $strings=array();
        foreach(explode(" ",$search) as $s) {
            if($s=trim($s)) {
                $s=str_replace('+','',$s);
                $s=str_replace('*','',$s);
                $s= asMatchString($s);
                $strings[]= $s;
            }
        }

        if(isset($item->name)) {
            foreach($strings as $s) {
                if(preg_match("/\A$s\b/i",$item->name)) {
                    $rate*= RATE_MATCHES_NAME;
                }
                else if(preg_match("/\A$s/i",$item->name)) {
                    $rate*= RATE_IN_NAME_START;
                }
                else if(preg_match("/\b$s\b/i",$item->name)) {
                    $rate*= RATE_MATCHES_NAME_WORD;

                }
            }
        }
        if(isset($item->short)) {
            foreach($strings as $s){
                if(preg_match("/\A$s\b/i",$item->short)) {
                    $rate*= RATE_MATCHES_NAME;
                }
                else if(preg_match("/\A$s/i",$item->short)) {
                    $rate*= RATE_IN_NAME_START;
                }
                else if(preg_match("/\b$s\b/i",$item->short)) {
                    $rate*= RATE_MATCHES_NAME_WORD;
                }
            }
        }
        return $rate;
    }



    static function getForQuery($search_query, $project=NULL)
    {
        $count_overall=0;
        $results=array();


        /**
        * search companies
        */
        {
			$args = array('order_str'=>NULL,
						  'has_id'=>NULL,
						  'search'=>$search_query);

            foreach($companies= Company::getAll($args) as $company) {
                $rate= RATE_TYPE_COMPANY;
                $rate*= SearchResult::RateItem($company);
                $rate*= SearchResult::RateTitle($company, $search_query);

                $results[]= new SearchResult(array(
                            'name'  => $company->name,
                            'rating'=> $rate,
                            'type'=> __('Company'),
                            'jump_id'=>'companyView',
                            'jump_params'=> array('company'=>$company->id,'q'=>$search_query),
                            'item' => $company,

                            ));
            }
        }

        /**
        * search people
        */
        {
            foreach($people= Person::getPeople(array(
                            'search'=>$search_query   #$search=NULL
                            ))
            as $person) {
                $rate= RATE_TYPE_PERSON;
                $rate*= SearchResult::RateItem($person);
                $rate*= SearchResult::RateTitle($person, $search_query);

                $results[]= new SearchResult(array(
                            'name'  => $person->name,
                            'rating'=> $rate,
                            'type'=> __('Person'),
                            'jump_id'=>'personView',
                            'jump_params'=> array('person'=>$person->id,'q'=> $search_query),
                            'item' => $person,

                            ));
            }
        }

        /**
        * search projects
        */
        {
            $projects= Project::getAll(array(
                                   'status_min'=>0,   #$status_min=2,
                                   'status_max'=>10,  #$status_max=5,
                                   'search'=>$search_query #$search=NULL

                                   ));
            if($projects)
            {
                foreach($projects as $project) {
                    $rate= RATE_TYPE_PROJECT;
                    if($project->status == STATUS_TEMPLATE) {
                        $rate*= RATE_PROJECT_IS_TEMPLATE;

                    }
                    else if($project->status < STATUS_COMPLETED) {
                        $rate*= RATE_PROJECT_IS_OPEN;
                    }
                    else{
                        $rate*= RATE_PROJECT_IS_CLOSED;
                    }
                    if($diz=SearchResult::getExtract($project,$search_query)) {
                        $rate*= RATE_IN_DETAILS;
                    }

                    ### status ###
                    $status= isset(Names::status()[$project->status])
                           ? Names::status()[$project->status]
                           : '';
                    if($project->status > STATUS_COMPLETED) {
                        $rate*=RATE_TASK_STATUS_CLOSED;
                    }
                    else if($project->status >= STATUS_COMPLETED) {
                        $rate*=RATE_TASK_STATUS_COMPLETED;
                    }

                    ### for company ###
                    $html_location='';
                    if($company = Company::getVisibleById($project->company)) {
                        $html_location=  __('for'). ' ' . $company->getLink();
                    }

                    $rate*= SearchResult::RateItem($project);
                    $rate*= SearchResult::RateTitle($project, $search_query);

                    $results[]= new SearchResult(array(
                                'name'  => $project->name,
                                'rating'=> $rate,
                                'item'=> $project,
                                'type'=> __('Project'),
                                'jump_id'=>'projView',
                                'jump_params'=> array('prj'=>$project->id,'q' => $search_query),
                                'extract' => $diz,
                                'status' => $status,
                                'html_location' => $html_location,

                                ));
                }
            }
        }

        /**
        * search tasks
        */
        {
            $order_str=get('sort_'.PageHandler::$cur_page->id."_tasks");
            $tasks= Task::getAll(array(
                                'order_by'=>$order_str,     #$order_by=NULL,
                                'search'=>$search_query,   #$search=NULL
                                'status_min'=>STATUS_UPCOMING,
                                'status_max'=>STATUS_CLOSED,
                                ));

            if($tasks) {
                foreach($tasks as $task) {
                    $rate= RATE_TYPE_TASK;
                    $rate*= SearchResult::RateItem($task);
                    $rate*= SearchResult::RateTitle($task, $search_query);
                    if($task->category == TCATEGORY_FOLDER) {
                        $rate*= RATE_TASK_IS_FOLDER;
                    }

                    if($diz=SearchResult::getExtract($task,$search_query)) {
                        $rate*= RATE_IN_DETAILS;
                    }


                    $status= isset(Names::status()[$task->status])
                           ? Names::status()[$task->status]
                           : '';
                    if($task->status > STATUS_COMPLETED) {
                        $rate*=RATE_TASK_STATUS_CLOSED;
                    }
                    else if($task->status >= STATUS_COMPLETED) {
                        $rate*=RATE_TASK_STATUS_COMPLETED;
                    }



                    if($project= Project::getVisibleById($task->project)) {
                        $prj= $project->getLink();
                    }
                    else {
                        $prj= '';
                    }
                    $html_location= __('in') . " <b>$prj</b> &gt; ". $task->getFolderLinks();

                    $is_done= $task->status < STATUS_COMPLETED
                            ? false
                            : true;

                    $results[]= new SearchResult(array(
                                'name'  => $task->name,
                                'rating'=> $rate,
                                'extract'=> $diz,
                                'item'=> $task,
                                'type'=> $task->getLabel(),
                                'status'=> $status,
                                'html_location' => $html_location,
                                'is_done'=> $is_done,
                                'jump_id'=>'taskView',
                                'jump_params'=> array('tsk'=>$task->id, 'q'=> $search_query),

                                ));

                }
            }
        }


        /**
        * search comments
        */
        {
            $comments= Comment::getAll(array(
                                'search'=>$search_query   #$search=NULL
                                ));

            if($comments) {
                foreach($comments as $comment) {
                    $rate= RATE_TYPE_COMMENT;
                    $rate*= SearchResult::RateItem($comment);
                    $rate*= SearchResult::RateTitle($comment, $search_query);

                    if($diz=SearchResult::getExtract($comment,$search_query)) {
                        $rate*= RATE_IN_DETAILS;
                    }

                    if($project= Project::getVisibleById($comment->project)) {
                        $prj= $project->getLink();
                    }
                    else {
                        $prj= '';
                    }
                    $html_location= __('on') ." <b>$prj</b>";

                    $is_done=false;
                    if($task= Task::getVisibleById($comment->task)) {

                        if($folders=$task->getFolderLinks()) {
                              $html_location .= ' &gt; '. $folders;
                        }
                        $html_location.=' &gt; '. $task->getLink(false);
                        if($task->status >= STATUS_COMPLETED) {
                            $is_done= true;
                        }
                    }
                    else {
                        $html_location='';
                    }


                    $results[]= new SearchResult(array(
                                'name'  => $comment->name,
                                'rating'=> $rate,
                                'extract'=> $diz,
                                'type'=> __('Comment'),
                                'html_location' => $html_location,
                                'jump_id'=>'commentView',
                                'jump_params'=> array('comment'=>$comment->id,'q'=>$search_query),
                                'item' => $comment,
                                'is_done' => $is_done,
                                ));
                }
            }

            $count_overall+= count($comments);
        }


        /**
        * search efforts
        */
        /*
        {
            require_once(confGet('DIR_STREBER') . "db/class_effort.inc.php");
            $efforts= Effort::getAll(array(
                                'search'=>$search_query   #$search=NULL
                                ));

            if($efforts) {
                foreach($efforts as $effort) {
                    $rate= RATE_TYPE_EFFORT;
                    $rate*= SearchResult::RateItem($effort);
                    $rate*= SearchResult::RateTitle($effort, $search_query);

                    if($diz=SearchResult::getExtract($effort,$search_query)) {
                        $rate*= RATE_IN_DETAILS;
                    }

                    if($project= Project::getVisibleById($effort->project)) {
                        $prj= $project->getLink();
                    }
                    else {
                        $prj= '';
                    }
                    $html_location= __('on') ." <b>$prj</b>";

                    $is_done=false;
                    if($task= Task::getVisibleById($effort->task)) {

                        if($folders=$task->getFolderLinks()) {
                              $html_location .= ' &gt; '. $folders;
                        }
                        $html_location.=' &gt; '. $task->getLink(false);
                        if($task->status >= STATUS_COMPLETED) {
                            $is_done= true;
                        }
                    }
                    else {
                        $html_location='';
                    }


                    $results[]= new SearchResult(array(
                                'name'  => $effort->name,
                                'rating'=> $rate,
                                'extract'=> $diz,
                                'type'=> __('Effort'),
                                'html_location' => $html_location,
                                'jump_id'=>'effortView',
                                'jump_params'=> array('effort'=>$effort->id,'q'=>$search_query),
                                'item' => $effort,
                                'is_done' => $is_done,
                                ));
                }
            }

            $count_overall+= count($efforts);
        }
        */

        return $results;
    }
}



/**
* Search of a work @ingroup pages
*/
function search()
{


    $search_query=get('search_query');
    if(!$search_query) {
        PageHandler::abortWarning("Nothing entered...");
    }

    /**
    * additionally remove slashes and ? because we are gonny using this in a regex
    */
    $search_query= asMatchString($search_query);
    

    ### direct id -jumps
    if($search_query && intval($search_query) == $search_query) {

        $id= intval($search_query);

        ### visibile item?
        if($item = DbProjectItem::getVisibleById($id)) {

            switch($item->type) {
                case ITEM_TASK:
                    PageHandler::show('taskView',array('tsk'=>$id));
                    exit();
                case ITEM_PROJECT:
                    PageHandler::show('projView', array('prj'=>$id));
                    exit();
                case ITEM_COMPANY:
                    PageHandler::show('companyView', array('company'=>$id));
                    exit();
                case ITEM_COMMENT:
                    PageHandler::show('commentView', array('comment'=>$id));
                    exit();
                case ITEM_FILE:
                    PageHandler::show('fileView', array('file'=>$id));
                    exit();
                case ITEM_COMPANY:
                    PageHandler::show('companyView', array('company'=>$id));
                    exit();
                default:
                    new FeedbackMessage(__('cannot jump to this item type'));

            }
        }
    }

    $a= array('q'=>$search_query);
    addRequestVars($a);

    $flag_jump= false;
    if(preg_match("/(.*)!$/", $search_query, $matches)) {
        $flag_jump= true;
        $search_query= $matches[1];
    }


    $search_query = asSearchQuery( $search_query );
    if($results= SearchResult::getForQuery($search_query)) {
        usort($results,  array("SearchResult", "cmp"));
        $results= array_reverse($results);
    }


    if($flag_jump){
        if(count($results) && isset($results[0]->jump_params)) {
            new FeedbackMessage(sprintf(__('jumped to best of %s search results'), count($results)));
            PageHandler::show($results[0]->jump_id, $results[0]->jump_params);

            exit();
        }
    }
    else {
        new FeedbackHint(__('Add an ! to your search request to jump to the best result.'));
    }


    ### set up page ####
    {
        $page= new Page();

        #$page->tabs['search']=  array('target'=>"index.php?go=error",     'title'=>"Error", 'bg'=>"error");
        PageHandler::defineFromHandle(array('search_query'=>$search_query));

    	$page->cur_tab='search';
    	$page->options[]= new NaviOption(array(
    	    'target_id' => 'search',
    	));

        if(count($results)) {
            $page->title= sprintf(__("%s search results for `%s`"), count($results), $search_query."*");
        }
        else {
            $page->title= sprintf(__("No search results for `%s`"), $search_query."*");
        }
        $page->type=__("Searching");
        echo(new PageHeader);
    }
    echo (new PageContentOpen);



    if(!count($results)) {
        echo "<p>".__("Sorry. Could not find anything.")."</p>";
        echo "<p>".__("Due to limitations of MySQL fulltext search, searching will not work for...<br>- words with 3 or less characters<br>- Lists with less than 3 entries<br>- words containing special charaters")."</p>";
    }
    else {

        $list= new ListBlock_searchresults();
        $list->print_automatic($results);
    }

    echo (new PageContentClose);
	echo (new PageHtmlEnd);
}








?>