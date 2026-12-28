<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html

/**\file
 * Pages under Home
 *
 * @author Thomas Mann
 */


/**
* display all booked efforts for a month as a TSV list
*
* @NOTE 
* - actually this is an excact copy for personViewEfforts
* - this is of course not a good solution, but otherwise the breadcrumbs would change
*
*/
function homeMonthlyReport()
{
    list($year, $month)= explode('-', getToday());
    $month= sprintf('%04d-%02d', intval(get('year', $year)), min(12, max(1, intval(get('month', $month)))));

    ### a day more on both sides, the time zone of the user decides below ###
    $first_day= strToGMTime("$month-01");
    $efforts = Effort::getAll(array(
        'effort_time_min' => getGMTString($first_day - 24*60*60),
        'effort_time_max' => getGMTString($first_day + 33*24*60*60)
    ));

    $projects_with_efforts = array();
    $people = array();
    
    foreach($efforts as $e) {
        if(substr($e->getDay(), 0, 7) != $month) {
            continue;
        }
        $project_id = $e->project;

        if(!isset($people[$e->person])) {
            $people[$e->person] = Person::getVisibleById($e->person);
        }

        if(!isset($projects_with_efforts[$project_id])) {
            $projects_with_efforts[$project_id] = array();
        }

        if(!isset($projects_with_efforts[$project_id][$e->person] )) {
            $projects_with_efforts[$project_id][$e->person] = 0;
        }

        $projects_with_efforts[$project_id][$e->person] += $e->getRoundedHours();
    }

    #echo json_encode($projects_with_efforts);

    
    ### set up page and write header ####
    {
        $page = new Page();
        $page->cur_tab = 'projects';

        $page->options[] = new NaviOption(array(
            'target_id'  =>'effortEdit',
        ));

        $page->type = __("Edit multiple efforts","Page title");
        $page->title = sprintf(__("Monthly effort report","Page title"), count($efforts));

        echo(new PageHeader);
    }
    echo (new PageContentOpen);
    
    {

        $block = new PageBlock(array('id'=>'functions','reduced_header' => true,));
        $block->render_blockStart();
        

        $sorted_people_ids = array_keys($people);
        asort($sorted_people_ids);

        echo "<textarea style='width:96%; height:300px;'>";

        ### list header with people
        echo "projects\t";
        foreach( $sorted_people_ids as $person_id) {
            $person= $people[$person_id];
            echo asHtml($person->nickname) . "\t";
        
        }
        echo "\n";

        ### list projects with each person's effort
        foreach($projects_with_efforts as $project_id => $project_member_efforts) {

            $project= Project::getById( $project_id);
            echo asHtml($project->name);
            echo "\t";


            foreach($sorted_people_ids as $person_id) {
                if( isset( $project_member_efforts[ $person_id] )) {
                    $hours = $project_member_efforts[ $person_id];
                    echo number_format ( $hours , 2 , $dec_point = ',' ,'' );
                }
                else {
                    echo "";
                }
                echo "\t";
            }
            echo "\n";
        }

        echo "</textarea>";
        
        $block->render_blockEnd();
    }
    
    echo (new PageContentClose);
    echo (new PageHtmlEnd);

    exit();
}
?>
