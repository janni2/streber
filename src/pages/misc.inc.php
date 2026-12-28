<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Copyright (c) 2005 Thomas Mann - thomas@pixtur.de
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**\file
 * miscellenious functions (sorting, toggling etc.)
 *
 * @author         Thomas Mann
 */


/**
* resolve mapping for clean SEF Urls @ingroup pages
*
* This page is only been requested by .htaccess file if mod_rewrite option is enabled
*/
function globalView()
{
    $id=get('id');
    foreach(PageHandler::$hash as $phandle) {
        if($phandle->cleanurl === $id) {
            
            if( (! $phandle->valid_for_anonymous) 
                &&
                ( 
                    (!Auth::userOrNull()) 
                    || 
                    (Auth::user()->id == 0) 
                ) 
             ) {
                PageHandler::show('loginForm');
                return;
            }
            PageHandler::validateRequestToken($phandle->id);
            PageHandler::show($phandle->id);
            return;
        }
    }

    if($id === "submit") {
        if($go= get('go')) {

            /**
            * if submit is directly been called, this might be an page refresh without
            * any real data to submit. To fix recursion, we better jump to 'home'.
            */
            if($go == "globalView") {
                PageHandler::show('home');
            }
            else {
                PageHandler::validateRequestToken($go);
                PageHandler::show($go);
            }
            return;
        }
    }

    PageHandler::abortWarning(sprintf(__("Could not find requested page `%s`"), $id));
}



/**
* Change the sorting of a table @ingroup pages
*/
function changeSort()
{
    ### get sort-order for table-def ###
    $pageid=get('page_id');
    $tableid=get('table_id');
    $col=get('column');
    $list_style=get('list_style');


    if(isset($pageid) && isset($tableid) && isset($col)) {
        $id="sort_".$pageid."_".$tableid;
        if(isset($list_style) && $list_style != "") {
            $id.= '_'. $list_style;
        }

        ### get sorting from cookie ###
        if($tmp=get($id)) {
            $list_old=explode(",",$tmp);


            ### just reverse sort order? ###
            if($list_old[0] == "$col ASC") {
                $list_old[0] ="$col DESC";
            }
            else if($list_old[0] == "$col DESC") {
                $list_old[0] ="$col ASC";
            }
            else {
                $new_sort = "$col ASC";
                $list_new=array();

                foreach($list_old as $c) {

                    ### remove inside list ###
                    if($c == "$col ASC") {
                        $new_sort= "$col DESC";
                    }
                    else if($c == "$col DESC") {
                        $new_sort= "$col ASC";
                    }
                    else {
                        $list_new[]= $c;
                    }
                }
                array_unshift($list_new, $new_sort);
                $list_old= $list_new;
            }
            $str=join(",",$list_old);
        }
        else {
            $str="$col ASC";
        }
        setcookie(
            $id,
            $str,
            time()+60*60*24*30,
            '',
            '',
            0);

        ### keep for current page ###
        $ref= array($id => $str);
        addRequestVars($ref);


    }

    ### set up page ####
    if(!PageHandler::showFromPage()) {
        PageHandler::show('home',array());
    }
}


/**
* change current task-list-view (tree, list, grouped, etc.) @ingroup pages
*/
function changeBlockStyle()
{
    $block_id= get('block_id');
    $page_id=get('page_id');

    $style=get('style');


    if(!$block_id || !$style){
        PageHandler::abortWarning("ChangeBlockStyle() missed parameters",ERROR_BUG);
    }


    $id="blockstyle_". $page_id ."_". $block_id;

    setcookie(
        $id,
        $style,
        time()+60*60*24*30,
        '',
        '',
        0);

    ### keep for current page ###
    $ref= array($id => $style);
    addRequestVars($ref);

    ### return to from-page ###
    if(!PageHandler::showFromPage()) {
        PageHandler::show($page_id);
    }
}

/**
* change current task-list-view (tree, list, grouped, etc.) @ingroup pages
*/
function changeBlockGrouping()
{
    $block_id= get('block_id');
    $page_id=get('page_id');

    $grouping=get('grouping');


    if(!$block_id || !$grouping){
        PageHandler::abortWarning("ChangeBlockGrouping() missed parameters",ERROR_BUG);
    }

    $id="blockstyle_". $page_id ."_". $block_id ."_grouping";

    setcookie(
        $id,
        $grouping,
        time()+60*60*24*30,
        '',
        '',
        0);

    ### keep for current page ###
    $ref= array($id => $grouping);
    addRequestVars($ref);


    ### return to from-page ###
    if(!PageHandler::showFromPage()) {
        PageHandler::show('home');
    }
}


/**
* Restoring (i.e. undelete) items @ingroup pages
*/
function itemsRestore()
{
    ### get effort ####
    $ids= getPassedIds('item','items_*');

    if(!$ids) {
        PageHandler::abortWarning(__("Select some items to restore"));
        return;
    }

    $counter=0;
    $errors=0;
    foreach($ids as $id) {
        $i= DbProjectItem::getEditableById($id);
        if(!$i) {
            PageHandler::abortWarning("Invalid item-id!");
        }
        if($i->state != -1) {
            new FeedbackMessage(sprintf(__('Item %s does not need to be restored'), $i->id));
            $errors++;
            continue;
        }
        $i->state=1;
        if($i->update()) {
            $counter++;
        }
        else {
            $errors++;
        }
    }
    if($errors) {
        new FeedbackWarning(sprintf(__("Failed to restore %s items"), $errors));
    }
    else {
        new FeedbackMessage(sprintf(__("Restored %s items"),$counter));
    }

    if(!PageHandler::showFromPage()) {
        PageHandler::show('home');
    }
}



/**
* show system information @ingroup pages
*/
function systemInfo()
{
    $system_info = getSysInfo();

    ### set up page ####
    {
        $page= new Page();

        $page->tabs['admin']=  array('target'=>"index.php?go=systemInfo",     'title'=>__('Admin','top navigation tab'), 'bg'=>"misc");
    	$page->cur_tab='admin';
    	$page->crumbs[]=new NaviCrumb(array(
    	    'target_id'=>'systemInfo'
    	));

        $page->title=__("System information");
        $page->type=__("Admin");
        #$page->title_minor=get('go');
        echo(new PageHeader);
    }
    echo (new PageContentOpen);

    $block=new PageBlock(array('title'=>__('Overview'),'id'=>'overview'));
    $block->render_blockStart();


    echo "<div class=text>";
    foreach($system_info as $label=>$value) {
        echo "<div class=labeled><label>$label:</label> <span>$value</span></div>";
    }
    echo "</div>";

    echo "<br>";
    echo "<h2>Timezone detection</h2>";
    echo "<div class=text>";
    echo "<ul>";
    echo "<li> time-offset for user: " . Auth::user()->time_offset ."sec";
    echo "<li> renderDateHtml(): " . (renderDateHtml(Auth::user()->last_login)) ."";
    echo "<li> original db-string (should be GMT): " . (Auth::user()->last_login);

    echo "<li> strToClienttime(): " .  strToClientTime(Auth::user()->last_login);
    echo "<li> gmdate:(strToClientTime) ". gmdate("H:i:s", strToClientTime(Auth::user()->last_login));
    echo "<li> strToTime(): " .  strToTime(Auth::user()->last_login);
    echo "<li> date(strToTime): ". date("H:i:s", strToTime(Auth::user()->last_login));
    echo "</ul>";
    echo "</div>";

    $block->render_blockEnd();

    echo (new PageContentClose);
	echo (new PageHtmlEnd);

}


/**
* assemble system information in assoc array @ingroup pages
*/
function getSysInfo() {
    $a=array();

    PageHandler::defineFromHandle(array());


    ### database ###
    #{
    #    $databaseTypeMore = 'MySql';
    #    $MY_DBH = openDatabase();
    #    $local_query = 'SELECT VERSION() as version';
    #    $res = mysql_query($local_query, $MY_DBH);
    #    $databaseVersion = mysql_result($res, 0, 'version');
    #}
    #$a[__('Database Type')]= $databaseTypeMore;

    $filepath= getLogFilePath();
    if(file_exists($filepath)) {
        $fsize= '('. filesize($filepath). ' bytes)';
    }
    else {
        $fsize='';
    }

    ### php version ###
    $a[__('Error-Log')]=   PageHandler::getLink('showLog','Filter') .'|'. PageHandler::getLink('deleteLog','Delete') .' '. $fsize;

    $a[__('PHP Version')]= phpversion() ." (". PageHandler::getLink('showPhpInfo').")";

    ### php extensions ###
    $a[__('extension directory')]= ini_get('extension_dir');

    $a[__('loaded extensions')]= join(", ",get_loaded_extensions());

    $a[__('include path')] =  ini_get('include_path');

    $a[__('register globals')]= ini_get('register_globals') ? "On":"Off";

    $a[__('magic quotes gpc')]= ini_get('magic_quotes_gpc') ? "On":"Off";

    $a[__('magic quotes runtime')]= ini_get('magic_quotes_runtime') ? "On":"Off";

    $a[__('safe mode')]= ini_get('save_mode') ? "On":"Off";

    $a['mail()']= function_exists('mail') ? "Available":"-";

    $a['SMTP']= ini_get('SMTP');
    $a['upload max filesize']= ini_get('upload_max_filesize');
    $a['http host']= $_SERVER['HTTP_HOST'];

    if(isset($_SERVER['PATH_TRANSLATED'])) {
        $a['path translated']= $_SERVER['PATH_TRANSLATED'];
    }

    $a['server name']= $_SERVER['SERVER_NAME'];
    $a['server port']= $_SERVER['SERVER_PORT'];
    $a['server software']= $_SERVER['SERVER_SOFTWARE'];
    $a['server os']= PHP_OS;
    $a['current locale']= getDateLocale();

    return $a;

}


/**
* Render page info @ingroup pages
*
* Because this function is a potential security risk, it is only available for admins
*/
function showPhpInfo()
{
    phpInfo();
}

/**
* Send notification mails to all users @ingroup pages
*
* This page is normally requested by Cron jobs. Read more at http://www.streber-pm.org/2211
*/
function triggerSendNotifications()
{
    log_message('triggerSendNotifications()');
    list($num_notifications_sent, $num_warnings) = Notifier::sendNotifications();
    echo sprintf("Notifications sent: %s\nWarnings: %s\n", $num_notifications_sent, $num_warnings);
    if($num_warnings) {
        echo "# Please check errors.log.php for details\n";
    }
}


/**
* Show error log @ingroup pages
*/
function showLog()
{
    echo "<pre>";
    
    ### get contents of a file into a string
    $filename = getLogFilePath();
    $handle = fopen($filename, "r");
    $last_error_time= NULL;
    $hide_errors=get('hide_errors');
    $hide_error_hash=array();
    foreach(explode(',', $hide_errors) as $error) {
        if($error) {
            $hide_error_hash[$error]=true;
        }
    }
    if($hide_error_hash) {
        echo "hidden:<br>";
        foreach($hide_error_hash as $key=>$value) {
            $list='';
            foreach($hide_error_hash as $key2=>$value2) {
                if($key2 != $key) {
                    $list.=",".$key2;
                }
            }
            echo "$key (".
            PageHandler::getLink('showLog','show', array('hide_errors'=> $list));
            echo ")<br>";
        }
    }


    echo PageHandler::getLink('systemInfo','back to sysInfo') . " | ";
    echo PageHandler::getLink('showLog','log', array('showlog'=>1)) . " | ";
    echo PageHandler::getLink('showLog','errors', array()) . " | ";
    echo PageHandler::getLink('showLog','newbots', array('newbots'=>1)) . " | ";
    echo "<hr>";

    
    $count_requests= 0;
    $count_requests_by_crawlers= 0;
    $new_bots= array();


    while (!feof($handle)) {
        $line = fgets($handle);
        #echo asHtml($line) . "<br>";

        if(preg_match("/(\w+) (\d+)\s*(.*)/", $line, $matches)) {
            $cat= $matches[1];
            $time= $matches[2];
            $rest= $matches[3];

            if(get('newbots')) {
                if($cat == 'Log') {
                    $count_requests++;
                    if(preg_match("/\((.*)\)/", $rest, $matches_bot)) {    
                        $agent_string= $matches_bot[1];
                        
                        ### skip known crawlers.
                        if(!Auth::agentStringMatchesCrawler($agent_string)) {
                            if(preg_match("/bot|crawler|spider/i", $agent_string )) {
                                if( !isset($new_bots[$agent_string])) {
                                    $new_bots[$agent_string] = 1;
                                    #echo asHtml($agent_string) . "<br>";                            
                                }
                                else {
                                    $new_bots[$agent_string]++;
                                }
                            }
                        }
                        else {
                            $count_requests_by_crawlers++;
                        }
                    }
                }
            }

            else if(get('time')) {
                if($time && $time==get('time')) {
                    echo asHtml($line);
                }
            }
            else if($cat =='Error') {

                if(preg_match("/(\w+):\s*([^\:\s]+)\s*:\s*(\d+)(.*)/", $rest, $matches)) {

                    $type= $matches[1];
                    $file= trim($matches[2]);
                    $line= $matches[3];
                    $rest= $matches[4];
                    if(!isset($hide_error_hash[$file.':'.$line])) {
                        if($time != $last_error_time) {
                            echo PageHandler::getLink('showLog', $time, array('time'=> $time));
                            echo " $type: <b>" . asHtml("$file:$line") . "</b> -  " . asHtml($rest) . " (";
                            echo PageHandler::getLink('showLog',__('hide'), array('hide_errors'=> $hide_errors.','.$file.':'.$line));
                            echo ")<br>";
                            $last_error_time= $time;
                        }
                    }
                }
            }
            else if(get('showlog')) {
                echo asHtml($line);
            }
        }
    }
    fclose($handle);
    if(get('newbots')) {
        foreach($new_bots as $bot=>$count) {
            printf("%6d  %s<br>", $count, asHtml($bot));
        }
    }
}

/**
* Delete error log file @ingroup pages
*/
function deleteLog()
{
    $filepath= getLogFilePath();
    if(file_exists($filepath)) {
        if(unlink($filepath)) {
            if($FO = fopen($filepath, "w")) {
                fputs($FO,'<? header("Location: ../index.php");exit(); ?>');
            }
            new FeedbackMessage('errors.log.php deleted');
        }
        else {
            new FeedbackWarning('Deleting errors.log.php failed');
        }
    }
    else {
        new FeedbackMessage('errors.log.php empty');
    }


    if(!PageHandler::showFromPage()) {
        PageHandler::show('home');
    }
}



/**
* generates an image with a number that is computed as: @ingroup pages
*
*  substr(md5( $key . Auth::user()->identifier ), 0, 5)
*
* With captcha tests, the key is been sent in a CRC-protected hidden field.
*/
function imageRenderCaptcha()
{

    if($key = get('key')) {
        $md5= md5( $key . Auth::userOrNull()?->identifier );
    }
    else {
        $md5= "---";
    }

    $ResultStr = substr($md5,0,5);//trim 5 digit
    $BgImage =imagecreatefrompng(getThemeFile("img/bg_captcha.png"));//image create by existing image and as back ground

    list($width, $height, $type, $attr) = getimagesize(getThemeFile("img/bg_captcha.png"));

    $TextColor = imagecolorallocate($BgImage, 247, 250, 249);//text color-white

    imagestring($BgImage, 3, 50, 9, $ResultStr, $TextColor);

    $NewImage= imagecreatetruecolor($width * 0.5, $height * 0.5);

    #imagecopyresampled($NewImage, $BgImage, 0, 0, 0, 0, $width * 0.5, $height * 0.5, $width, $height);

    #imageantialias($NewImage, true );


    $_SESSION['key'] = $ResultStr;// carry the data through session

    header("Content-type: image/jpeg");// out out the image
    imagejpeg($BgImage);//Output image to browser

}

?>
