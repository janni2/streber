<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html


define('MAX_PAGE_RECURSIONS', 10);

/**
 * Representation of an internal page (like 'home') or form ('taskEdit')
 *
 * read more at: http://www.streber-pm.org/3392
 *
 */
class PageHandle extends BaseObject
{
    #--- members ----
    public  $id                 = NULL;
    public  $title              = '';
    public  $req                = NULL;
    public  $type               = 'norm';
    public  $rights_required    = 0;
    public  $valid_for_anonymous= false;
    public  $valid_for_tuid     = false;
    public  $valid_for_token    = false;    # can only be opened by programs with an access token
    public  $requires_token     = NULL;     # protection against forged requests, by default for 'func' and 'subm'
    public  $http_auth          = false;    # enables http authentication e.g. for RSS feeds

    public  $ignore_from_handles=0;         # this blocks invalid from-handle-warnings
    public  $valid_params       =NULL;
    public  $test_params        =NULL;      # params required for unit-tests
    public  $test               =NULL;      # params required for unit-tests
    public  $called_with_from_handle=false; # links to this pageHandle will NOT include a from-handle
    public  $valid_for_crawlers = true;

    public  $cleanurl           =NULL;      # construction string for usage of clean urls like "123/files"
    public  $cleanurl_mapping   =NULL;      # array with variable mapping to build clean urls



    public function __construct($args=NULL)
    {
        if(!$args) {
            trigger_error("can't create page-handle without params", E_USER_ERROR);
        }
        foreach($args as $key=>$value) {
            is_null($this->$key);           # cause a notice-message if undefined member used
            $this->$key= $value;
        }

        if(is_null($this->requires_token)) {
            $this->requires_token= ($this->type == 'func' || $this->type == 'subm') && !$this->valid_for_anonymous;
        }

        if(!$this->id || !$this->req) {
            trigger_error("A PageHandle needs at lest 'id' and 'required' as params", E_USER_ERROR);
        }
        PageHandler::addPage($this);
    }
}


/**
* pages containing forms (e.g. taskEdit). Pass from-handle
*/
class PageHandleForm extends PageHandle
{
    public  $type='form';
    public  $valid_for_crawlers     = false;
    public  $called_with_from_handle=true; # links to this pageHandle will include a from-handle

}

/**
* pages for submitting data, instantly rendering another page, Pass from-handle
*/
class PageHandleSubm extends PageHandle
{
    public  $type                   ='subm';
    public  $valid_for_crawlers     = false;
    public  $called_with_from_handle=true; # links to this pageHandle will include a from-handle
}

/**
* pages for function processing, instantly rendering another pages, Pass from-handle
*
* e.g. tasksDelete
*/
class PageHandleFunc extends PageHandle
{
    public  $type                   ='func';
    public  $valid_for_crawlers     = false;
    public  $called_with_from_handle=true; # links to this pageHandle will include a from-handle
}


/**
* feedback for user
*
* Examples e.g.
*  NOTE: "Updated task xyz".
*  WARNING: "Unsufficient rights to do XYZ"
*  ERROR: "A database error occured".
*
* - FeedbackMessages are collected in PageHandler::$messages[]
* - FeedbackMessages have different types and can be overwritten by styles
*/

define('MESSAGE_NOTE',  __('Note'));
define('MESSAGE_WARNING', __('Warning'));
define('MESSAGE_ERROR', __('Error'));
define('MESSAGE_HINT',  __('Hint'));

class FeedbackMessage extends BaseObject
{
    private $html_text;
    private $type= MESSAGE_NOTE;  # also used as css-class

    /**
    * NOTE:
    * the $html_text must already be cleaned with asHtml()!
    */
    public function __construct($html_text, $type= MESSAGE_NOTE)
    {
        $this->html_text= $html_text;
        $this->type= $type;

        ### add to message-list ###
        PageHandler::$messages[]= $this;
    }

    public function render() {
        return "<p class=". strtolower($this->type) ."><span class=type>".__($this->type) .": </span>$this->html_text</p>";
    }
}

class FeedbackWarning extends FeedbackMessage
{
    public function __construct($html_text)
    {
        parent::__construct($html_text, MESSAGE_WARNING);
    }
}

class FeedbackError extends FeedbackMessage
{
    public function __construct($html_text)
    {
        parent::__construct($html_text, MESSAGE_ERROR);
    }
}

class FeedbackHint extends FeedbackMessage
{
    public function __construct($html_text)
    {
        parent::__construct($html_text, MESSAGE_HINT);
    }
}

/**
* knows all pages, shows them and builds links to them
*
* read more on pagehandler:
*
*  - http://www.streber-pm.org/3648
*
*/
class PageHandler
{
    /** @var array<string, PageHandle> */
    public static array $hash= array();
    /** @var array<FeedbackMessage|string> */
    public static array $messages= array();
    public static ?PageHandle $cur_page= NULL;
    public static ?string $cur_page_id= NULL;
    public static ?string $cur_page_md5= NULL;
    public static string|false|null $go_submit= false;  # this is put into go-hidden-field
    public static ?array $page_params= NULL;            # params of the currently rendered page (used for client-view-url)
    private static array $recursions= array();
    private static array $valid_global_params= array(
                        'from'      =>'*.',
                        'id'        =>'[\w\d_]*]',
                        'show_client_view'=>'1',
                        );

    public static function addPage(PageHandle $phandle): void
    {
        if(isset(self::$hash[$phandle->id])) {
            trigger_error("Pagehandle '$phandle->id' has already been added", E_USER_WARNING);
            return;
        }
        self::$hash[$phandle->id]=$phandle;
    }

    /**
    * return valid url to this page, checks rights & parameters
    *
    * for directly referring to a URL overwrite the amp-parameter to "&"
    */
    public static function getUrl(?string $id, ?array $params=NULL, string $amp= "&amp;"): ?string
    {
        

        if(!$id || !isset(self::$hash[$id]) ) {
            trigger_error("id '$id' is not valid ".confGet('LINK_REPORT_BUGS'),E_USER_WARNING);
        }
        $phandle= self::$hash[$id];

        ### enough rights? ###
        if($phandle->rights_required) {

            /**
            * auth could not be defined, if unit-tests running...
            */
            if( !Auth::userOrNull() 
                || !($phandle->rights_required & Auth::user()->user_rights)
                
            
            ) {
                return NULL;
            }
        }
        
        /*
        * Hide modifications links from guest user.
        * Accessing this links directly will be prevented in index.php
        */        
        if( Auth::isAnonymousUser() 
            && (Auth::isAnonymousUser() && $phandle->type == 'form' || $phandle->type == 'subm' || $phandle->type == 'func')
        ) {
            return NULL;
        }
        
        ### valid user? ###
        if(!$phandle->valid_for_crawlers && Auth::isCrawler()) {
            return NULL;            
        }

        $str_params='';
        if($params) {
            ### get valid params ###
            $valid_params=NULL;
            if(!is_null($phandle->valid_params)) {
                $valid_params =& $phandle->valid_params;

                ### make global params like from handle and id valid ###
                foreach(self::$valid_global_params as $key=>$value) {

                    $valid_params[$key]= $value;
                }
            }

            foreach($params as $key=>$value) {
                if(is_null($value) || is_object($value)) {
                    /**
                    * this is common
                    */
                    #trigger_error("getUrl() ignored invalid parameter value for $key",E_USER_WARNING);
                    $value="";
                }

                ### check for valid params ###
                if(!is_null($valid_params) && !isset($valid_params[$key]) && $key!='q') {
                    trigger_error("Undefined paramater for page-handle '$id': '$key'='$value' ", E_USER_WARNING);
                }

                $str_params.= $amp . $key . '=' . $value;
            }
        }


        if(!$phandle->ignore_from_handles && $phandle->called_with_from_handle) {
            if(self::$cur_page_md5) {
                $str_params.= $amp . 'from=' . self::$cur_page_md5;
            }
            else {
                /**
                * enable this warning only for debugging...
                * - there are a lot of reasons, why this could happen:
                *   - TriggerSentNotifications
                *   - Activation
                *   - displaying a page after relogin
                */
                #trigger_error("missing from-handle for '{$id}'", E_USER_WARNING);
            }
        }

        if($phandle->requires_token && Auth::userOrNull()) {
            $str_params.= $amp . 'csrf_token=' . getCsrfToken(Auth::user()->cookie_string);
        }

        $buffer= "index.php?go={$id}{$str_params}";

        if(confGet('USE_MOD_REWRITE')) {
            /*
            $clean_urls= array(
                'taskView'=>array('tsk'=>'item_id'),
                'commentView'=>array('tsk'=>'item_id'),
                'effortView'=>array('tsk'=>'item_id'),
                'projView'=>array('tsk'=>'item_id'),
                'projView'=>array('tsk'=>'item_id'),


            );
            if(isset($clean_urls[$id])) {

                foreach($clean_urls[$id] as $old => $new) {
                    if(isset($params[$old])) {
                        if($new == 'item_id') {
                            $item_id= $params[$old];
                        }
                    }
                }
                $buffer= $item_id;

            }
            */

            if(($url= $phandle->cleanurl) && !$phandle->requires_token) {
                if($phandle->cleanurl_mapping) {
                    foreach($phandle->cleanurl_mapping as $old => $new) {
                        if(isset($params[$old])) {
                            $var= $params[$old];
                        }
                        else {
                            $var= '';
                        }
                        $url= str_replace($new, $var, $url);
                    }
                }
                $buffer= $url;
            }
        }
        return $buffer;
    }



    /**
    * does this page change data and must only be requested by links and forms of streber itself?
    */
    public static function requiresToken(?string $id): bool
    {
        return isset(self::$hash[$id]) && self::$hash[$id]->requires_token;
    }


    /**
    * Aborts if the request might have been forged by another site.
    *
    * Has to be called for each page-id that comes from the request, before showing it. Posted data always needs a
    * token, even if the page does not change anything.
    */
    public static function validateRequestToken(?string $id): void
    {

        $is_post= getServerVar('REQUEST_METHOD') == 'POST';

        if($is_post && !isRequestFromSameSite($_SERVER)) {
            self::abortForgedRequest($id);
        }

        ### without login there is nothing to protect ###
        if(!Auth::userOrNull() || Auth::isAnonymousUser() || !isset(self::$hash[$id])) {
            return;
        }
        if(self::$hash[$id]->valid_for_anonymous && !self::requiresToken($id)) {
            return;
        }
        if(!$is_post && !self::requiresToken($id)) {
            return;
        }
        $token= getServerVar('HTTP_X_CSRF_TOKEN') ?: get('csrf_token');
        if(!isValidCsrfToken($token, Auth::user()->cookie_string)) {
            self::abortForgedRequest($id);
        }
    }


    private static function abortForgedRequest(?string $id): never
    {
        log_message("request without valid token for '" . asAlphaNumeric($id) . "' from " . getServerVar('REMOTE_ADDR', true), LOG_MESSAGE_HACKING_ALERT);
        http_response_code(403);

        $message= __("Your request could not be verified. Please go back, reload the page and try again.");
        if(getServerVar('HTTP_X_REQUESTED_WITH')) {
            echo asHtml($message);
            exit();
        }
        new FeedbackWarning($message);
        self::show(Auth::userOrNull() ? 'home' : 'loginForm');
        exit();
    }


    /**
    * getLink (return nothing, if not enough user-rights)
    * - link name will be converted to html
    */
    public static function getLink(?string $id, ?string $name=NULL, ?array $params=NULL, ?string $style=NULL, bool $allow_html=false): ?string
    {
        ### try to get url ###
        if($url=self::getUrl($id,$params)) {
            if(!$name && self::$hash[$id]->title) {
                $name= self::$hash[$id]->title;
            }
            else if(!$allow_html) {
                $name= asHtml($name);
            }
            $class  = $style
                    ? "class='$style'"
                    : '';

            $buffer= '<a '.$class.' href="'. $url. '">'. $name .'</a>';
            return $buffer;
        }
        ### probably not enough rights ###
        else {
            return NULL;
        }
    }


    #--------------------------------------------------------------------
    # getPage / checks the id and returns valid page, DOES NOT CHECK FOR RIGHTS
    #--------------------------------------------------------------------
    public static function getPage(?string $id): ?PageHandle
    {

        if(!$id || !isset(self::$hash[$id]) ) {
            trigger_error("PageHandle::getPage id '$id' is not valid. Please report this bug.",E_USER_WARNING);
            return NULL;
        }
        return self::$hash[$id];
    }

    #--------------------------------------------------------------------
    # getValidPage / checks the id and returns valid page, CHECK FOR RIGHTS
    #--------------------------------------------------------------------
    public static function getValidPage(?string $id): ?PageHandle
    {

        if(!$id || !isset(self::$hash[$id]) ) {
            trigger_error("PageHandle::getPage id '$id' is not valid", E_USER_WARNING);
            return NULL;
        }

        ### check sufficient user-rights ###
        $handle=self::$hash[$id];
        if($handle->rights_required && !($handle->rights_required & Auth::user()->user_rights)) {
            return NULL;
        }
        return self::$hash[$id];
    }

    #--------------------------------------------------------------------
    # getPage / checks the id and returns valid page-id
    #--------------------------------------------------------------------
    public static function getValidPageId(?string $id): ?string
    {

        if(!$id || !isset(self::$hash[$id]) ) {
            trigger_error("PageHandle::getPage id '$id' is not valid", E_USER_WARNING);
        }


        ### check sufficient user-rights ###
        $handle=self::$hash[$id];
        if($handle->rights_required) {
            if( !($handle->rights_required & Auth::user()->user_rights)) {
                return NULL;
            }
        }
        return $id;
    }


    /**
    * getHandle for the current page
    *
    * A FromHandle links an intern url (including a parameter-list) to an MD5-checksum. Those
    * pairs are stored server sided in './tmp/from_pages.lst'. The from_handle is stored by
    * the page-handler and is appended as GET-parameter to all urls created afterwards.
    *  Additionally it's automatically added as hidden-field at the beginning of PageContentOpen()
    * to pass it on form-submit.
    * For all start-pages (pages with lists), the from-handle should be set by this function before
    * creating a page-object.
    *
    */
    public static function defineFromHandle(?array $params=NULL): ?string
    {
        if(!Auth::userOrNull()) {
            return NULL;
        }


        #--- create new md5-handle and store page-id and params in local file
        if(!$params) {
            $params=array();
        }
        $params['go']=self::$cur_page_id;
        $from= http_build_query($params);
        $from=str_replace("&amp;",'&',$from);

        $md5= md5($from);

        self::$cur_page_md5= $md5;

        $flag_already_stored=false;
        $stored_handles=array();

        ### pages requested at the same time must not drop the handles of each other ###
        if($lock= fopen(confGet('DIR_TEMP') . 'from_handles.lock', 'c')) {
            flock($lock, LOCK_EX);
        }

        ### use modified version of user-cookie as filename ###
        $filename= confGet('DIR_TEMP').hash('sha256', 'from' . Auth::user()->id . Auth::user()->cookie_string);


        ### read current from-handles ###
        if(is_readable($filename)) {
            if (!($FH = fopen ( $filename, 'r'))) {
                die ('could not open page-history. This might be cause by insufficient directory rights.');
            }
            $data = fread ($FH, 64000);
            fclose ($FH);

            $arr= preg_split("/\n/",$data);

            ### convert to assoc. array and look for md5 ###
            foreach($arr as $line) {
                $tmp_arr=preg_split("/\|/",$line);
                if(count($tmp_arr)==2) {
                    ### store as assoc. array. ###
                    $stored_handles[$tmp_arr[0]]=$line;
                }
                if(count($stored_handles) > MAX_STORED_FROM_HANDLES) {
                    break;
                }
            }
            ### current from-handle already in there ###
            if(isset($stored_handles[$md5])) {
                $flag_already_stored= true;
            }

        }
        else {
            $arr=array();
        }

        ### add handle and write to file ###
        if(!$flag_already_stored) {

            ### if full remove last ###
            array_unshift($stored_handles, $md5.'|'.$from);

            ### several pages might be requested at once, so replace the file in one step ###
            $tmp_filename= tempnam(confGet('DIR_TEMP'), 'from');
            file_put_contents($tmp_filename, join("\n", $stored_handles));
            rename($tmp_filename, $filename);
        }
        if($lock) {
            fclose($lock);      # releases the lock, too
        }
        #--- write to file --
        #$result=chmod ("$tmp_dir/$filename", 0777);
        #$result=unlink("$tmp_dir/$filename");
        #$result=chmod ("$tmp_dir/$filename", 0664);

        self::$page_params=$params;     # keep for client-view-url
        return $md5;
    }



    #--------------------------------------------------------------
    # returns param-array for from-handle
    #--------------------------------------------------------------
    public static function getFromParams(?string $from_handle): ?array
    {
        if(!$from_handle) trigger_error("getFromParams requires a from-string", E_USER_ERROR);



        ### use modified version of user-cookie as filename ###
        $filename= confGet('DIR_TEMP').hash('sha256', 'from' . Auth::user()->id . Auth::user()->cookie_string);


        ### read current from-handles ###
        if(is_readable($filename)) {
            if (!($FH = fopen ( $filename, 'r'))) {
                trigger_error('could not open page-history. This might be caused by insufficient directory rights.', E_USER_WARNING);
                return NULL;
            }
            $data = fread ($FH, 64000);
            fclose ($FH);

            $arr= preg_split("/\n/",$data);

            ### convert to assoc. array and look for md5 ###
            $stored_handles=array();
            foreach($arr as $line) {
                $tmp_arr= preg_split("/\|/",$line);
                if(count($tmp_arr)==2) {
                    $stored_handles[$tmp_arr[0]]=$tmp_arr[1];
                }
                if(count($stored_handles) > MAX_STORED_FROM_HANDLES) {
                    break;
                }
            }
            ### current from-handle already in there ###
            if(isset($stored_handles[$from_handle])) {

                $params= array();
                parse_str($stored_handles[$from_handle], $params);
                return $params;
            }
        }
        return NULL;
    }

    #--------------------------------------------------------------------
    # showFromPage if available
    #--------------------------------------------------------------------#
    # NOTE returns false if $from is not available
    public static function showFromPage(?string $from_handle=NULL): bool
    {
        if(!$from_handle) {
            $from_handle= get('from');
            if(!$from_handle) {
                return false;
            }
        }
        if($params= self::getFromParams($from_handle)) {

            if(isset($params['go'])) {
                $go= self::getPage($params['go'])->id;       # be sure the page-id is value
                unset($params['go']);                       # don't pass the id as param
                self::show($go,$params);
                
                /**
                * Although the following alternative works very nice in theory, 
                * we have to implement a way, to store the flash notices either
                * in a session variable or somewhere in the database.
                * 
                * FlashNotices
                *  uid, timestamp, message
                */
                #header("Location: ".self::getUrl($go, $params, '&'));
            }
            else {
                trigger_error("no page-id in params got by from_handle.".confGet('LINK_REPORT_BUGS'));
            }
        }
        else {
            return false;
        }
        return true;
    }

    #--------------------------------------------------------------------
    # show()
    #--------------------------------------------------------------------
    public static function show(?string $id=NULL, ?array $params=NULL, mixed $fn_argument=NULL): void
    {

        ### echo debug output ###
        if(Auth::userOrNull()) {
            $user_name= Auth::user()->name;
        }
        else {
            $user_name= '__not_logged_in__';
        }
        $crawler= Auth::isCrawler()
                ? 'crawler'
                : '';
                                  
        log_message($user_name . '@' .  getServerVar('REMOTE_ADDR', true) . " -> $id ". getServerVar('REQUEST_URI') . "  (" . getServerVar('HTTP_USER_AGENT') . ") $crawler"  , LOG_MESSAGE_DEBUG);

        if(!$id) {
            self::show('home');
            exit;
        }
        
        else if( $id != asAlphaNumeric($id)) {
            new FeedbackWarning("Ignored invalid page '". asCleanString($id) ."'");
            self::show('home');
            exit;
        }            
        else if(!isset(self::$hash[$id]) ) {
            trigger_error('try to show undefined page-id '.$id, E_USER_WARNING);
            self::show('error');
            return;
        }
        $handle=self::$hash[$id];

        ### not authenticated ###
        if(!Auth::userOrNull()) {
            if(!$handle->valid_for_anonymous)
            {
                new FeedbackWarning("As an anonymous user you have not enough rights to view page '$id'");
                self::show('loginForm');
                exit();
            }
        }

        ### check sufficient user-rights ###
        if($handle->rights_required && !($handle->rights_required & Auth::user()->user_rights)) {
            self::abortWarning("insufficient rights");
        }
        
        ### hide modification pages from guests ###
        if( Auth::isAnonymousUser()
            && !$handle->valid_for_anonymous
            && ($handle->type == 'form' || $handle->type == 'subm' || $handle->type == 'func')
        ) {
            self::abortWarning("insufficient rights");
        }

        require_once(confGet('DIR_STREBER') . $handle->req);


        #--- set page-handler-curpage ---
        $keep_cur_page_id= self::$cur_page_id;  # show() might be called again, so we have to keep the page_id

        self::$cur_page_id= $id;

        $keep_cur_page= self::$cur_page;
        self::$cur_page= $handle;


        if($tmp= get('from')) {
            self::$cur_page_md5= asKey($tmp);
        }

        #--- set params ---        
        if($params) {
#            global $vars;
#            foreach($params as $key=>$value) {
#                $vars[$key]=$value;
#            }
#            $vars['go']=$id;
            $params['go'] = $id;
            addRequestVars($params);

        }

        #--- avoid endless traps ---
        if(count(self::$recursions) > MAX_PAGE_RECURSIONS) {

            trigger_error("maximum page recursions reached! (". implode(",", self::$recursions) .")", E_USER_ERROR);
            return;
        }
        self::$recursions[]= $id;

        #--- use id as function-name ----
        if(function_exists($id)) {
            if($fn_argument) {
                $id($fn_argument);  # pass additional paramenter (eg. non-db-objects to xxxNew()-functions)
            }
            else {
                $id();
            }
        }
        else {

            self::abortWarning("page-call to undefined functions '$id'",ERROR_FATAL);
        }


        self::$cur_page_id= $keep_cur_page_id;
        self::$cur_page= $keep_cur_page;
    }


    #--------------------------------------------------------------------
    # abort and show error
    # - tries to display from page first
    # - otherwise shows 'home'
    # - never returns
    #-------------------------------------------------------------------
    public static function abortWarning($warning=NULL ,$type=ERROR_WARNING): never {
        $link_report_bugs= confGet('LINK_REPORT_BUGS');

        if($type == ERROR_WARNING) {
            new FeedbackWarning(sprintf(__("Operation aborted (%s)"), $warning));
        }
        else if($type == ERROR_FATAL) {
            new FeedbackError(sprintf(__("Operation aborted with an fatal error (%s)."), $warning). $link_report_bugs);
        }
        else if($type == ERROR_BUG) {
            new FeedbackError(sprintf(__("Operation aborted with an fatal error which was cause by an programming error (%s)."), $warning). $link_report_bugs);
        }
        else if($type == ERROR_RIGHTS) {
            #trigger_error("Abort Warning Insufficient rights", E_USER_NOTICE);
            log_message("Abort Warning Insufficient rights", LOG_MESSAGE_DEBUG);

            $str_reason= '';
            if($warning) {
                $str_reason= ' ('. $warning. ')';
            }
            new FeedbackWarning(__("insufficient rights"). $str_reason);
        }
        else if($type == ERROR_DATASTRUCTURE) {
            trigger_error("Error data structure", E_USER_WARNING);
            new FeedbackError(sprintf(__("Operation aborted with an fatal data-base structure error (%s). This may have happened do to an inconsistency in your database. We strongly suggest to rewind to a recent back-up."), $warning). $link_report_bugs);
        }
        else if($type == ERROR_NOTE) {
            new FeedbackMessage($warning);
        }
        else {
            new FeedbackWarning($warning);
        }


        /**
        * Warnings might be causes because anonymous user have not enough rights.
        * Best continue with the loginForm to use the go_after settings. This enables
        * links from notification mails and from extern.
        */
        if(!self::showFromPage()) {
            if(confGet('ANONYMOUS_USER') && Auth::user()->id == confGet('ANONYMOUS_USER')) {
                self::show('loginForm');
            }
            else {
                self::show('home');
            }
        }
        exit();
    }

    public static function getWikiLink(?string $page=NULL, ?string $alt_title=NULL): string {
        if(!$page) {
            return "<a href='" . confGet('STREBER_WIKI_URL') . self::$cur_page_id . "' target='_blank'>Wiki+Help</a>";
        }
        else {
            if($page == "WikiSyntax") {
            $page = confGet('STREBER_WIKISYNTAX');
            }        
            if(!$alt_title) {
                $alt_title= $page;
            }
            return "<a href='" . confGet('STREBER_WIKI_URL').  "{$page}' target='_blank'>$alt_title</a>";
        }
    }
    

    public static function getCSVLink(?string $page=NULL, int|string $format= FORMAT_CSV): ?string {
        if(is_null($page)) {
            $page= self::$cur_page_id;
        }
        if(!$page) {
            trigger_error("Can not render format link without page object", E_USER_WARNING);
            return NULL;
        }
        else {
            $str_params =  '?format=' . $format;

            foreach(self::$page_params as $key => $value) {
                $str_params .= "&" . $key ."=". $value;
            }

            return "<a href='index.php{$str_params}'>". __("Export as CSV") ."</a>";
        }


    }
    
    /**
    * return requested pagehandle or loginForm if not valid
    *
    * Does not check for user rights
    */

    public static function getRequestedPage(): PageHandle 
    {  

        if(isset(self::$hash[get('go')])) {
            return self::$hash[get('go')];
        }
        else {
            return self::$hash['loginForm'];
        }       
    }


}

?>
