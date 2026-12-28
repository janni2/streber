<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html

/**\file
 * pages relating login and account-handling
 *
 * @author Thomas Mann
 */


global $g_tabs_login;
$g_tabs_login= array(
            "login" =>array(
                'target'=>"index.php?go=loginForm",
                'title'=>__('Login','tab in top navigation'),
                'bg'=>"misc"       ,
                'tooltip'=>__('Go to your home. Alt-h / Option-h'),
            ),
            "license"   =>array(
                'target'=>"index.php?go=helpLicense",
                'title'=>__('License','tab in top navigation'),
                'tooltip'=>__('Your projects. Alt-P / Option-P'),
                'bg'=>"projects",
                'accesskey'=>'p'
            )
        );


/**
* Specials pages (like a certain task) might be url-requested if the user is not login in yet.
* In this case we have to keep the paramters in this url and keep in during the login page as
* hidden paramter. The following list defines the valid paramters for this.
*/
global $g_valid_login_params;
$g_valid_login_params= array('prj','task','tsk','comment','effort','person','client','item');

/**
* Render login form 
*
* @ingroup pages
*/
function loginForm() {
    global $g_valid_login_params;

    Auth::setUser(NULL);

    /**
    * \TODO this page should not create a from-handle, because
    * the last stored from-handle still contains the recently view site
    */

    ### set up page and write header ###
    {
        $page= new Page(array('autofocus_field'=>'login_name'));
        global $g_tabs_login;
        $page->tabs= $g_tabs_login;

        $page->cur_tab='login';
        $page->type="";
        $page->title= sprintf( __('Welcome to %s', 'Notice after login'), confGet('APP_NAME'));

        echo(new PageHeader);
    }
    echo (new PageContentOpen);

    ### write form ###
    {
        if($msg= confGet('LOGIN_MESSAGE')) {
            echo
            "<div class=text>"
            .$msg
            ."</div>";
        }


        print new LoginBlock();


    }
    echo (new PageContentClose);
    echo (new PageHtmlEnd);

}

/**
* global time offset from gmt to client time in second
* - init by loginFormSubmit() if person->time_zone == 25
* - stored in person->time_offset
*/
global $g_time_offset;  # in seconds
$g_time_offset = 0;

/**
* Submit login data
* @ingroup pages
* - check login / password
* - probably send notification-mail
*/
function loginFormSubmit()
{
    global $g_languages;
    global $g_valid_login_params;

    ### get formdata ####
    $name = get('login_name');
    $password = get('login_password');
    
    /**
    * try to login using ldap
    */
    if(Auth::checkLdapOption($name)){
        if(Auth::tryLoginUserByLdap($name,$password)){
            PageHandler::$messages= array();
    
            Auth::storeUserCookie();
    
            if(isset($g_languages[Auth::user()->language])) {
                setLang(Auth::user()->language);
            }
    
            ### home shows what waits for the person ###
                    
            ### if go-parameter was present before logging in
            if(($go_after= get('go_after')) && !PageHandler::requiresToken($go_after)) {
                $params=array();
                foreach($g_valid_login_params as $var) {
                    if(get($var)) {
                        $params[$var]= get($var);
                    }
                }
                log_message("show(go_after=".get('go_after').")", LOG_MESSAGE_DEBUG);
                PageHandler::show(get('go_after'),$params);
            }
            else {
                PageHandler::$messages[] = sprintf( __("Welcome to %s", "Notice after login"), confGet('APP_NAME'));
                PageHandler::show('home',array());
            }
        }
        else{
            log_message("invalid login. Show loginForm again", LOG_MESSAGE_DEBUG);
            PageHandler::$messages[]= Auth::$is_login_blocked
                ? sprintf(__('Too many failed logins. Please try again in %s minutes.'), confGet('LOGIN_LIMIT_MINUTES'))
                : __('invalid login','message when login failed');
            PageHandler::show('loginForm');
        }
    }
    else{
        /**
        * try to login with nickname / password
        */
        if(
            Auth::tryLoginUser($name, $password)
    
        ) {
            PageHandler::$messages= array();
    
            Auth::storeUserCookie();
    
            if(isset($g_languages[Auth::user()->language])) {
                setLang(Auth::user()->language);
            }
    
            ### home shows what waits for the person ###
                    
            ### if go-parameter was present before logging in
            if(($go_after= get('go_after')) && !PageHandler::requiresToken($go_after)) {
                $params=array();
                foreach($g_valid_login_params as $var) {
                    if(get($var)) {
                        $params[$var]= get($var);
                    }
                }
                log_message("show(go_after=".get('go_after').")", LOG_MESSAGE_DEBUG);
                PageHandler::show(get('go_after'),$params);
            }
            else {
                PageHandler::$messages[] = sprintf( __("Welcome to %s", "Notice after login"), confGet('APP_NAME'));
                PageHandler::show('home',array());
            }
        }
        else {
            log_message("invalid login. Show loginForm again", LOG_MESSAGE_DEBUG);
            PageHandler::$messages[]= Auth::$is_login_blocked
                ? sprintf(__('Too many failed logins. Please try again in %s minutes.'), confGet('LOGIN_LIMIT_MINUTES'))
                : __('invalid login','message when login failed');
            PageHandler::show('loginForm');
        }
    }
}


/**
* Logout the current user and remove cookies @ingroup pages
*/
function logout(){
    ### kill cookie ###
    Auth::removeUserCookie();
    PageHandler::$cur_page_md5=NULL;

    /**
    * keep date of last logout
    * NOTE: the cur_user-object might be no longer up to date (think about person submit).
    * so we get the latest version from the database to update the last_login-field
    */
    $user= Auth::user();                    # the login form resets it
    if($cur_user= Person::getById($user->id)) {
        $cur_user->cookie_string= $user->calcCookieString();
        $cur_user->last_logout= getGMTString();
        $cur_user->update();
    }



    ### go to login-page ####
    PageHandler::$messages[]="Logged out";
    PageHandler::show('loginForm');
    #header("location:index.php");


    log_message("'".$user->nickname."' logged out from:". getServerVar("REMOTE_ADDR", true), LOG_MESSAGE_LOGOUT);

    /**
    * send notifications
    */
    {
        Notifier::sendNotifications();
    }
}





/**
* Display forgot password page @ingroup pages
*/
function loginForgotPassword()
{
    global $g_valid_login_params;

    Auth::setUser(NULL);


    ### set up page and write header ###
    {
        $page= new Page(array('autofocus_field'=>'login_name'));
        global $g_tabs_login;
        $page->tabs= $g_tabs_login;

        $page->cur_tab='login';
        $page->type="";
        $page->title=__('Password reminder','Page title');

        echo(new PageHeader);
    }
    echo (new PageContentOpen);

    ### write form ###
    {
        $block=new PageBlock(array(
            'title' =>__('Please enter your nickname'),
            'id'    =>'functions',
        ));
        $block->render_blockStart();


        $form=new PageForm();
        $form->button_cancel=true;

        $msg= __("We will then sent you an E-mail with a link to adjust your password."). " ";
        if($mail= confGet('EMAIL_ADMINISTRATOR')) {
            $msg.= sprintf(__("If you do not know your nickname, please contact your administrator: %s.") , "<a href='mailto:$mail'>$mail</a>");
        }

        $form->add(new Form_Text($msg));

        $form->add(new Form_Input('login_name',         __('Nickname',    'label in login form'),'') );
        #$form->form_options[]="<span class=option><input name='login_forgot_password' class='checker' type=checkbox>".__("I forgot my password")."</span>";


        echo ($form);
        $block->render_blockEnd();

        PageHandler::$go_submit='loginForgotPasswordSubmit';
    }
    echo (new PageContentClose);
    echo (new PageHtmlEnd);
}




/**
* submit Forgot password data @ingroup pages
*/
function loginForgotPasswordSubmit()
{
    ### cancel? ###
    if(get('form_do_cancel')) {
        if(!PageHandler::showFromPage()) {
            PageHandler::show('loginForm');
        }
        exit();
    }

    if(!$name= get('login_name')) {
        PageHandler::$messages[]=__('If you remember your name, please enter it and try again.');
        PageHandler::show('loginForgotPassword');
        exit();
    }
    else {
        if($person=Person::getByNickname(get('login_name'))) {
            if($person->can_login) {
                if($person->office_email || $person->personal_email) {
                    $email = new EmailPasswordReminder($person);
                    $email->send();

                    $person->settings |= USER_SETTING_NOTIFICATIONS;
                    $person->settings |= USER_SETTING_SEND_ACTIVATION;
                }
            }
        }

        PageHandler::$messages[]=__('A notification mail has been sent.');
        PageHandler::show('loginForm');
        exit();
    }
}




/**
* Activate account from notification mail @ingroup pages
*/
function activateAccount()
{
    Auth::removeUserCookie();
    if($tuid= get('tuid')) {
        $tuid = asKey($tuid);    # clean string
        if($user= Auth::setCurUserByIdentifier($tuid)) {
            Auth::storeUserCookie();
            PageHandler::$messages[]=sprintf(__("Welcome %s. Please adjust your profile and insert a good password to activate your account."), asHtml($user->name));
            global $g_person_fields;
            PageHandler::show('personEdit',array('person'=>$user->id));
            exit();
        }
    }
    PageHandler::$messages[]=__("Sorry, but this activation code is no longer valid. If you already have an account, you could enter your name and use the <b>forgot password link</b> below.");
    PageHandler::show('loginForm');
}





/**
* Display license @ingroup pages
*/
function helpLicense()
{
    ### create from handle ###

    ### set up page and write header ####
    {
        $page= new Page(array());

        global $g_tabs_login;
        $page->tabs=$g_tabs_login;

        $page->cur_tab='license';
        $page->type="";
        $page->title=__('License','page title');

        echo(new PageHeader);
    }
    echo (new PageContentOpen);

    echo "<div class=license>";
    require_once(confGet('DIR_LANG') . 'license.html');
    echo "</div>";

    echo (new PageContentClose);
    echo (new PageHtmlEnd);
}

?>
