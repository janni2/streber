<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html

/**
 * classes related to user authentication
 *
 *
 * @author Thomas Mann
 * @uses
 * @usedby
 *
 */


/**
* who uses streber at the moment
*
* Auth::user() is the current user, on pages which can also be opened without login use Auth::userOrNull().
*/
class Auth
{
    private static ?Person $user= NULL;             # NOTE: this object must not be used for data-manipulation
    public static bool $is_login_blocked= false;    # set by tryLogin...() after too many failures


    /**
    * the current user, which can be the anonymous user, see isAnonymousUser()
    */
    public static function user(): Person
    {
        return self::$user ?? throw new LogicException('Nobody is logged in');
    }


    /**
    * NULL if nobody is logged in and there is no anonymous user
    */
    public static function userOrNull(): ?Person
    {
        return self::$user;
    }


    public static function setUser(?Person $user): void
    {
        self::$user= $user;
    }


    /**
    * check if valid cookie is set for a user
    *
    * returns false, if no valid cookie found (invalid, unknown user, etc.)
    */
    public static function setCurUserByCookie(?string $cookie_string= NULL): Person|false
    {
        #log_message("setCurUserByCookie()", LOG_MESSAGE_DEBUG);


        if(!$cookie_string) {
            if(!$cookie_string= Request::$login_cookie) {
                #log_message(" Failed: no cookie", LOG_MESSAGE_DEBUG);
                return false;
            }
        }

        if(!$user=Person::getByCookieString(asKey($cookie_string))) {
            log_message(" Failed: Person::getByCookieString() without result", LOG_MESSAGE_DEBUG);
            self::removeUserCookie();
            return false;
        }

        if(confGet('CHECK_IP_ADDRESS') && asCleanString(getServerVar('REMOTE_ADDR')) != $user->ip_address) {
            new FeedbackMessage( __("Your IP-Address changed. Please relogin."));
            log_message(" Failed: IP-Adress changed", LOG_MESSAGE_DEBUG);
            self::removeUserCookie();
            return false;
        }

        if(!$user->can_login || $user->state != ITEM_STATE_OK) {
            new FeedbackWarning( __("Your account has been disabled. "));
            log_message(" Failed: User disabled", LOG_MESSAGE_DEBUG);
            self::removeUserCookie();
            return false;
        }

        ### success ###
        self::$user= $user;

        $user->last_login= getGMTString();
        self::$user->update(array('last_login'),false);

        return $user;
    }


    public static function setCurUserAsAnonymous(?string $cookie_string= NULL): ?Person
    {
        if(!$au= confGet('ANONYMOUS_USER')) {
            return NULL;
        }

        if(!$user=Person::getById($au)) {
            new FeedbackMessage( __("Invalid anonymous user"));
            log_message(" Failed: setCurUserAsAnonymous::getById() without result", LOG_MESSAGE_DEBUG);
            return NULL;
        }

        if(!$user->can_login) {
            new FeedbackWarning( __("Anonymous account has been disabled. "));
            log_message(" Failed: Anonymous account disabled", LOG_MESSAGE_DEBUG);
            return NULL;
        }

        ### disable rendering for traffic exhaustive browsers ###
        if(self::isUglyCrawler()) {
            exit();
        }

        ### success ###
        self::$user= $user;

        $user->last_login= getGMTString();
        self::$user->update(array('last_login'),false);

        return $user;
    }


    /**
    * check if valid cookie is set for a user
    *
    * returns false, if no valid cookie found (invalid, unknown user, etc.)
    */
    public static function setCurUserByIdentifier(?string $identifier_string): Person|false
    {
        log_message("setCurUserByIdentifier()", LOG_MESSAGE_DEBUG);

        if(!$user=Person::getByIdentifierString(asKey($identifier_string))) {
            return false;
        }

        if(!$user->can_login || $user->state != ITEM_STATE_OK) {
            return false;
        }

        ### success ###
        self::$user= $user;

        self::$user->last_login= getGMTString();
        self::$user->ip_address= asCleanString(getServerVar('REMOTE_ADDR'));

        /**
        * create new cookie
        */
        if(confGet('CHECK_IP_ADDRESS') || !isSecretToken(self::$user->cookie_string)) {
            self::$user->cookie_string= self::$user->calcCookieString();
        }

        self::$user->update(array('last_login','cookie_string','ip_address'), false);

        log_message("setCurUserByIdentifier()->success", LOG_MESSAGE_DEBUG);
        return $user;
    }

	public static function checkLdapOption($name)
	{
		if(!$user=Person::getByNickname($name)) {
            log_message("login failed, unknown person '$name' from ". getServerVar('REMOTE_ADDR', true) , LOG_MESSAGE_LOGIN_FAILURE);
            return false;
        }
		
		if(!$user->ldap){
			return false;
		}
		
		return true;
	}
	
	public static function tryLoginUserByLdap($name, $password)
	{
		return self::limitLogin($name, function() use ($name, $password) {
			return self::checkLoginByLdap($name, $password);
		});
	}


    /**
    * refuse to check passwords after too many failures
    */
    private static function limitLogin(?string $name, callable $check_login): Person|false
    {
        $limit= new LoginLimit(confGet('DIR_TEMP'), confGet('LOGIN_LIMIT_MINUTES') * 60, confGet('LOGIN_LIMIT_PER_NAME'), confGet('LOGIN_LIMIT_PER_ADDRESS'));
        $address= getServerVar('REMOTE_ADDR', true);

        if(self::$is_login_blocked= $limit->isBlocked($name, $address)) {
            log_message("login refused after too many failures, person '$name' from $address", LOG_MESSAGE_LOGIN_FAILURE);
            return false;
        }
        if($user= $check_login()) {
            $limit->clear($name, $address);
        }
        else {
            $limit->addFailure($name, $address);
        }
        return $user;
    }


	private static function checkLoginByLdap($name, $password)
	{
		$user = Person::getByNickname($name);
		
		if($user->state != ITEM_STATE_OK) {
            log_message("login failed,  deleted person '$name'/ from ". getServerVar('REMOTE_ADDR', true), LOG_MESSAGE_LOGIN_FAILURE);
            return false;
        }
		
        if(!$user->can_login) {
            log_message("login failed,  person '$name' without account / from ". getServerVar('REMOTE_ADDR') , LOG_MESSAGE_LOGIN_FAILURE);
            return false;
        }
		
        if(!$user instanceof Person) {
            return false;
        }
		
		if(!$ldapconn = ldap_connect(confGet('LDAP_SERVER'))){
			log_message("login failed, connection to ldap server failed.", LOG_MESSAGE_LOGIN_FAILURE);
			return false;
		}
		
		if(!$ldapbind = ldap_bind($ldapconn, confGet('LDAP_USERNAME_PREFIX').$name, $password)){
			log_message("login failed, bind to ldap server failed.", LOG_MESSAGE_LOGIN_FAILURE);
			return false;
		}
		
		self::$user= $user;

        /**
        * if cookie-string is empty add appropriate setting
        * - actually this is only good for providing the first admin-user
        *   a valid cookie setting. This can not be done in install because
        *   we can't use Person->calcCookieString() from there.
        *
        * If users should keep login across sessions (on different computers
        * or IP-Adresses), calcCookieString must NOT be called here, because
        * it uses Time and Random.
        *
        * However, when the user is loggin out, the cookieString should be randomized.
        * This make all stored cookies invalid.
        */
        if(
            confGet('CHECK_IP_ADDRESS')
            ||
            !isSecretToken(self::$user->cookie_string)
        ) {
            log_message("tryLoginUser()->calcCookieString()", LOG_MESSAGE_DEBUG);

            self::$user->cookie_string= self::$user->calcCookieString();

        }

        self::$user->ip_address= asCleanString(getServerVar('REMOTE_ADDR'));

        self::updateTimeOffset();

        /**
        * update user
        */
        log_message("tryLoginUser()->update cur_user", LOG_MESSAGE_DEBUG);
        self::$user->last_login= getGMTString();
        self::$user->update(array('last_login','cookie_string','ip_address','time_offset'),false);

        log_message("tryLoginUser()->success", LOG_MESSAGE_DEBUG);
        log_message("'$name' logged in from ". getServerVar('REMOTE_ADDR', true), LOG_MESSAGE_LOGIN_SUCCESS);
		
        return $user;
		
	}
	
    /**
    * perform login for user/password
    *
    * - on success:
    *    - sets current_user
    *    - set cookie
    *    - return current user
    *
    * @return       false if login wasn't successfull
    */
    public static function tryLoginUser(?string $name, ?string $password): Person|false
    {
        return self::limitLogin($name, function() use ($name, $password) {
            return self::checkLogin($name, $password);
        });
    }


    private static function checkLogin(?string $name, ?string $password): Person|false
    {
        log_message("tryLoginUser()", LOG_MESSAGE_DEBUG);
        if(!$user=Person::getByNickname($name)) {
            log_message("login failed, unknown person '$name' from ". getServerVar('REMOTE_ADDR', true) , LOG_MESSAGE_LOGIN_FAILURE);
            verifyPassword('', '');
            return false;
        }
        if( $user->state != ITEM_STATE_OK) {
            log_message("login failed,  deleted person '$name'/ from ". getServerVar('REMOTE_ADDR', true), LOG_MESSAGE_LOGIN_FAILURE);
            return false;
        }
        if( !$user->can_login) {
            log_message("login failed,  person '$name' without account / from ". getServerVar('REMOTE_ADDR', true) , LOG_MESSAGE_LOGIN_FAILURE);
            return false;
        }

        if (!verifyPassword($password, $user->password)) {
            log_message("login failed, wrong password for person '$name' / from ". getServerVar('REMOTE_ADDR', true) , LOG_MESSAGE_LOGIN_FAILURE);
            return false;
        }

        self::$user= $user;

        ### replace hashes of former versions, and the cookies created with them ###
        if(passwordNeedsRehash($user->password)) {
            if(isLegacyPasswordHash($user->password)) {
                $user->cookie_string= $user->calcCookieString();
            }
            $user->password= hashPassword($password);
            $user->update(array('password'), false);
        }

        /**
        * if cookie-string is empty add appropriate setting
        * - actually this is only good for providing the first admin-user
        *   a valid cookie setting. This can not be done in install because
        *   we can't use Person->calcCookieString() from there.
        *
        * If users should keep login across sessions (on different computers
        * or IP-Adresses), calcCookieString must NOT be called here, because
        * it uses Time and Random.
        *
        * However, when the user is loggin out, the cookieString should be randomized.
        * This make all stored cookies invalid.
        */
        if(
            confGet('CHECK_IP_ADDRESS')
            ||
            !isSecretToken(self::$user->cookie_string)
        ) {
            log_message("tryLoginUser()->calcCookieString()", LOG_MESSAGE_DEBUG);

            self::$user->cookie_string= self::$user->calcCookieString();

        }

        self::$user->ip_address= asCleanString(getServerVar('REMOTE_ADDR', true));





        self::updateTimeOffset();

        /**
        * update user
        */
        log_message("tryLoginUser()->update cur_user", LOG_MESSAGE_DEBUG);
        self::$user->last_login= getGMTString();
        self::$user->update(array('last_login','cookie_string','ip_address','time_offset'),false);

        log_message("tryLoginUser()->success", LOG_MESSAGE_DEBUG);
        log_message("'$name' logged in from ". getServerVar('REMOTE_ADDR', true), LOG_MESSAGE_LOGIN_SUCCESS);
        return $user;
    }

    /**
    * set the offset of the user's time to gmt in seconds. The browser sends its time when logging in.
    */
    private static function updateTimeOffset(): void
    {
        if(self::$user->time_zone != TIME_OFFSET_AUTO) {
            self::$user->time_offset = intval((float)self::$user->time_zone * 60 * 60);
            return;
        }
        if(!preg_match('/^(\d+):(\d+):(\d+)$/D', (string)get('user_timeoffset'), $matches)) {
            new FeedbackWarning(__("Unable to automatically detect client time zone"));
            return;
        }
        $client_day_seconds= intval($matches[1])*60*60 + intval($matches[2])*60 + intval($matches[3]);
        $server_day_seconds= (intval(get('edit_request_time')) ?: time()) % (24*60*60);

        $offset= $client_day_seconds - $server_day_seconds;
        if($offset > 12*60*60) {
            $offset-= 24*60*60;
        }
        else if($offset < -12*60*60) {
            $offset+= 24*60*60;
        }
        if(confGet('ROUND_AUTO_DETECTED_TIME_OFFSET')) {
            $offset= intval(($offset + 30*60) / 60 / 60) *60 * 60;
        }
        self::$user->time_offset = $offset;
        log_message("usertime offset = $offset sec", LOG_MESSAGE_LOGIN_SUCCESS);
    }

    public static function storeUserCookie(): void
    {
        if(self::$user) {

            /**
            * since the user might have been edited, the current user might no longer
            * be up to date. So first get it fresh from db...
            */
            if(!self::$user= Person::getVisibleById(self::$user->id, false)) {
                trigger_error("storeUserCookie() could not get current person from db?", E_USER_ERROR);
            }
            if(!setcookie(
                'NORD_UID',
                self::$user->cookie_string,
                getCookieOptions(confGet('COOKIE_LIFETIME')))
            ) {
                new FeedbackError(__('Could not set cookie.'));
                log_message("storeUserCookie() Failed", LOG_MESSAGE_DEBUG);
            }
        }
    }


    /**
    * remove cookie
    *
    * @usedby       pages/login.inc >> logout()
    */
    public static function removeUserCookie(): void
    {
        if(Request::$login_cookie) {
            log_message("removeUserCookie()", LOG_MESSAGE_DEBUG);
            setcookie('NORD_UID', '', getCookieOptions(-60*60*24));
        }
        else {
            log_message("removeUserCookie(was not set)", LOG_MESSAGE_DEBUG);
        }
    }


    /**
    * salaries and costs of projects are only shown to people who may see and edit everything
    */
    public static function canSeeCosts(): bool
    {
        return confGet('INTERNAL_COST_FEATURE') && self::$user
            && self::$user->user_rights & RIGHT_VIEWALL && self::$user->user_rights & RIGHT_EDITALL;
    }


    public static function isAnonymousUser(): bool
    {
        return !self::$user || confGet('ANONYMOUS_USER') == self::$user->id;
    }
    
    
    /**
    * returns user by http_auth
    * 
    * returns NULL of authorition failed
    *
    * Note: There are some weird things about http auth if Apache is running
    *       PHP in CGI-mode. Read more at http://www.streber-pm.org/3733
    *    
    */
    public static function getUserByHttpAuth(): Person|false
    {
        log_message("setCurUserByHttpAuth()", LOG_MESSAGE_DEBUG);
        $tmp_auth = '';
        foreach(array('REMOTE_USER','REDIRECT_REMOTE_USER', 'REDIRECT_REDIRECT_REMOTE_USER') as $t) {
            if(isset($_SERVER[$t]) && $_SERVER[$t]) {
                $tmp_auth= $_SERVER[$t];
            }
        }

        ### request authentification ###
        if(
            !$tmp_auth
            &&
            !isset($_SERVER['PHP_AUTH_USER']) 
            &&
            !get('HTTP_AUTHORIZATION')
        ){
           header('WWW-Authenticate: Basic realm="blabl"');
           header('HTTP/1.0 401 Unauthorized');
           echo __('Sorry. Authentication failed');
           exit();
        }

        $username= '';
        $password= '';
        if(isset($_SERVER['PHP_AUTH_USER'])) {
            $username=asCleanString($_SERVER['PHP_AUTH_USER']);        
            if(isset($_SERVER['PHP_AUTH_PW'])) {
                $password=$_SERVER['PHP_AUTH_PW'];        
            }
        }
    
        /**
        * if php runs in CGI-mode we need mod_rewrite to enable HTTP-auth:
        * read more at http://www.php.net/manual/en/features.http-auth.php#70864
        */
        else  {
            $tmp= base64_decode( substr($tmp_auth,6));
            list($username, $password) = explode(':', $tmp . ':', 2);
            $password= substr($password, 0, -1);
        }
        
        ### try to login with nickname / password ###
        return self::tryLoginUser($username, $password);
    }


    /**
    * detects if current user is a web-crawler
    *
    * If ANONYMOUS_USER is allowed, web crawlers will cause heavy traffic
    * because for testing all availble links on the page, include history,
    * difference-pages, view toggles, etc.
    *
    * To avoid this Page handles can be disabled for crawlers.
    */
    public static function isCrawler(): bool
    {
        if(!Auth::isAnonymousUser()) {
            return false;
        }
        return Auth::agentStringMatchesCrawler( getServerVar('HTTP_USER_AGENT') );
    }

    /**
    * checks if a string matches a known crawler agent-string.
    */
    public static function agentStringMatchesCrawler(?string $agent): bool {
        $crawlers= array(
            "/Googlebot/",
            "/Yahoo! Slurp;/",
            "/msnbot/",                 # msnbot/1.1 (+http://search.msn.com/msnbot.htm)) 
            "/Mediapartners-Google/",
            "/Scooter/",
            "/Yahoo-MMCrawler/",
            "/FAST-WebCrawler/",
            "/Yahoo-MMCrawler/",
            "/Yahoo! Slurp/",
            "/FAST-WebCrawler/",
            "/FAST Enterprise Crawler/",
            "/grub-client-/",
            "/MSIECrawler/",
            "/NPBot/",
            "/NameProtect/",
            "/ZyBorg/",
            "/worio bot heritrix/",
            "/Ask Jeeves/",
            "/libwww-perl/",
            "/Gigabot/",
            "/bot@bot.bot/",
            "/SeznamBot/",
            "/MetaWeb Crawler/", #(FAST MetaWeb Crawler (helpdesk at fastsearch dot com)) 
            "/ia_archiver/", #(ia_archiver)
            "/SeznamBot/", #(SeznamBot/1.0 (+http://fulltext2.seznam.cz/))
            "/Speedy Spider/", #(Speedy Spider (Entireweb; Beta/1.1; http://www.entireweb.com/about/search_tech/speedyspider/)) 
            "/MJ12bot/", #(MJ12bot/v1.2.0 (http://majestic12.co.uk/bot.php?+))
            "/Gigabot/", #(Gigabot/2.0)
            '/ Charlotte\/?.?/',  #Mozilla/5.0 (compatible; Charlotte/1.1; http://www.searchme.com/support/)
            "/http:\/\/discoveryengine.com\/discobot.html/", #Mozilla/5.0 (compatible; discobot/1.0; +http://discoveryengine.com/discobot.html)
            "/Twiceler/",
            "/DotBot/",
            "/crawler/",
            "/Crawler/",
            "/robot/",
            "/Spider/",
            "/spider/",
            "/Yandex/",
            "/\.NET CL/",#(Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 5.2; SV1; .NET CLR 2.0.50727; .NET CLR 3.0.4506.2152; .NET CLR 3.5.30729;  SLCC1;  .NET CLR 1.1.4325;  .NET CLR 2.0.40607;  .NET CLR 3.0.30729;  .NET CLR 3.5.30707;  MS-RTC LM 8)) 
            "/Yeti/",
            "/VoilaBot BETA/",
            "/Exabot-Thumbnails/",
            "/HappyFunBot/",
            "/MLBot/",
            "/seoprofiler/",
            "/Purebot/",
            "/bingbot/",
            "/archive.org_bot/"
        );
        foreach($crawlers as $c) {
            if(preg_match($c, $agent)) {
                return true;
            }
        }
        return false;
    }
    /**
    * there are some web crawlers which only cause traffic
    *
    * those are provided with empty page
    */
    public static function isUglyCrawler(): bool
    {
        if($agent= getServerVar('HTTP_USER_AGENT')){
            $crawlers= array(
                "/HTTrack/",
                "/Mozilla\/4.0 \(compatible; MSIE 6.0; Windows NT 5.1; SV1\)/",  #'', #(Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 5.1; SV1)) 
                "/Mail\.Ru\/1.0/",
            );
            foreach($crawlers as $c) {
                if(preg_match($c, $agent)) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function hideOtherPeoplesDetails(): bool {
        return self::isAnonymousUser()
            || confGet('HIDE_OTHER_PEOPLES_DETAILS') && !(self::user()->user_rights & RIGHT_VIEWALL);
    }
}
