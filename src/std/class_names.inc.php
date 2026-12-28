<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html


/**
* translated names of the constants in config/defines.inc.php
*/
class Names
{
    /** @return array<int, string> */
    public static function status(): array
    {
        return array(
            STATUS_TEMPLATE  => __('template', 'status name'),
            STATUS_UNDEFINED => __('undefined','status_name'),
            STATUS_UPCOMING  => __('upcoming', 'status_name'),
            STATUS_NEW       => __('new',      'status_name'),
            STATUS_OPEN      => __('open',     'status_name'),
            STATUS_BLOCKED   => __('blocked',   'status_name'),
            STATUS_COMPLETED => __('done?',    'status_name'),
            STATUS_APPROVED  => __('approved', 'status_name'),
            STATUS_CLOSED    => __('closed',   'status_name'),
        );
    }

    /** @return array<int, string> */
    public static function userProfiles(): array
    {
        return array(
            PROFILE_USER            => __('Member', 'profile name'),
            PROFILE_ADMIN           => __('Admin', 'profile name'),
            PROFILE_PM              => __('Project manager', 'profile name'),
            PROFILE_DEVELOPER       => __('Developer', 'profile name'),
            PROFILE_ARTIST          => __('Artist', 'profile name'),
            PROFILE_TESTER          => __('Tester', 'profile name'),
            PROFILE_CLIENT          => __('Client', 'profile name'),
            PROFILE_CLIENT_TRUSTED  => __('Client trusted', 'profile name'),
            PROFILE_GUEST           => __('Guest', 'profile name'),
            PROFILE_AGENT           => __('Agent', 'profile name'),
            PROFILE_AGENT_PLANNER   => __('Agent: Planner', 'profile name'),
            PROFILE_AGENT_DEVELOPER => __('Agent: Developer', 'profile name'),
            PROFILE_AGENT_USER      => __('Agent: User', 'profile name'),
            PROFILE_EXTERNAL        => __('External', 'profile name'),
        );
    }

    /** @return array<int, string> */
    public static function pubLevels(): array
    {
        return array(
            PUB_LEVEL_NONE       => __('undefined', 'pub_level_name'),
            PUB_LEVEL_PRIVATE    => __('private', 'pub_level_name'),
            PUB_LEVEL_SUGGESTED  => __('suggested', 'pub_level_name'),
            PUB_LEVEL_INTERNAL   => __('internal', 'pub_level_name'),
            PUB_LEVEL_OPEN       => __('open', 'pub_level_name'),
            PUB_LEVEL_CLIENT     => __('client', 'pub_level_name'),
            PUB_LEVEL_CLIENTEDIT => __('client_edit', 'pub_level_name'),
            PUB_LEVEL_ASSIGNED   => __('assigned', 'pub_level_name'),
            PUB_LEVEL_OWNED      => __('owned', 'pub_level_name'),
        );
    }

    /** @return array<int, string> */
    public static function projectSettings(): array
    {
        return array(
            PROJECT_SETTING_ENABLE_TASKS      => __('Enable tasks','Project setting'),
            PROJECT_SETTING_ENABLE_FILES      => __('Enable files','Project setting'),
            PROJECT_SETTING_ENABLE_EFFORTS    => __('Enable efforts','Project setting'),
            PROJECT_SETTING_ENABLE_MILESTONES => __('Enable milestones','Project setting'),
            PROJECT_SETTING_ENABLE_VERSIONS   => __('Enable versions','Project setting'),
            PROJECT_SETTING_ENABLE_BUGS       => __('Enable bugreports','Project setting'),
            PROJECT_SETTING_ENABLE_NEWS       => __('Enable news','Project setting'),
            PROJECT_SETTING_ONLY_PM_MAY_CLOSE => __('Only PM may close tasks','Project setting'),
        );
    }

    /** @return array<int, string> */
    public static function userRights(): array
    {
        return array(
            RIGHT_PROJECT_CREATE     => __('Create projects', 'a user right'),
            RIGHT_PROJECT_EDIT       => __('Edit projects', 'a user right'),
            RIGHT_PROJECT_DELETE     => __('Delete projects', 'a user right'),
            RIGHT_PROJECT_ASSIGN     => __('Edit project teams', 'a user right'),
            RIGHT_VIEWALL            => __('View anything', 'a user right'),
            RIGHT_EDITALL            => __('Edit anything', 'a user right'),
            RIGHT_PERSON_EDIT        => __('Create & Edit People', 'a user right'),
            RIGHT_PERSON_DELETE      => __('Delete People', 'a user right'),
            RIGHT_PERSON_VIEWALL     => __('View all People', 'a user right'),
            RIGHT_PERSON_EDIT_RIGHTS => __('Edit user rights', 'a user right'),
            RIGHT_PERSON_EDIT_SELF   => __('Edit own profile', 'a user right'),
            RIGHT_COMPANY_CREATE     => __('Create Companies', 'a user right'),
            RIGHT_COMPANY_EDIT       => __('Edit Companies', 'a user right'),
            RIGHT_COMPANY_DELETE     => __('Delete Companies', 'a user right'),
            RIGHT_COMPANY_VIEWALL    => __('View all Companies', 'a user right'),
        );
    }

    /** @return array<int, string> */
    public static function priorities(): array
    {
        return array(
            PRIO_UNDEFINED => __('undefined','priority'),
            PRIO_URGENT    => __('urgent','priority'),
            PRIO_HIGH      => __('high','priority'),
            PRIO_NORMAL    => __('normal','priority'),
            PRIO_LOWER     => __('lower','priority'),
            PRIO_LOWEST    => __('lowest','priority'),
        );
    }

    /** @return array<int, string> */
    public static function itemTypes(): array
    {
        return array(
            ITEM_PROJECT       => __('Project'),
            ITEM_TASK          => __('Task'),
            ITEM_PERSON        => __('Person'),
            ITEM_PROJECTPERSON => __('Team Member'),
            ITEM_COMPANY       => __('Company'),
            ITEM_EMPLOYMENT    => __('Employment'),
            ITEM_ISSUE         => __('Issue'),
            ITEM_EFFORT        => __('Effort'),
            ITEM_TASK_EFFORT   => __('Effort'),
            ITEM_COMMENT       => __('Comment'),
            ITEM_FILE          => __('File'),
            ITEM_TASKPERSON    => __('Task assignment'),
        );
    }

    /** @return array<int, string> */
    public static function severities(): array
    {
        return array(
            SEVERITY_UNDEFINED => __('undefined'),
            SEVERITY_NITPICKY  => __('Nitpicky','severity'),
            SEVERITY_FEATURE   => __('Feature','severity'),
            SEVERITY_TRIVIAL   => __('Trivial','severity'),
            SEVERITY_TEXT      => __('Text','severity'),
            SEVERITY_TWEAK     => __('Tweak','severity'),
            SEVERITY_MINOR     => __('Minor','severity'),
            SEVERITY_MAJOR     => __('Major','severity'),
            SEVERITY_CRASH     => __('Crash','severity'),
            SEVERITY_BLOCK     => __('Block','severity'),
        );
    }

    /** @return array<int, string> */
    public static function reproducibilities(): array
    {
        return array(
            REPRODUCIBILITY_UNDEFINED           => __('Not available','reproducabilty'),
            REPRODUCIBILITY_ALWAYS              => __('Always','reproducabilty'),
            REPRODUCIBILITY_SOMETIMES           => __('Sometimes','reproducabilty'),
            REPRODUCIBILITY_HAVE_NOT_TRIED      => __('Have not tried','reproducabilty'),
            REPRODUCIBILITY_UNABLE_TO_REPRODUCE => __('Unable to reproduce','reproducabilty'),
        );
    }

    /** @return array<int, string> */
    public static function resolveReasons(): array
    {
        return array(
            RESOLVED_UNDEFINED    => __('undefined'),
            RESOLVED_DONE         => __('done', 'Resolve reason'),
            RESOLVED_FIXED        => __('fixed','Resolve reason'),
            RESOLVED_WORKS_FOR_ME => __('works_for_me','Resolve reason'),
            RESOLVED_DUPLICATE    => __('duplicate','Resolve reason'),
            RESOLVED_BOGUS        => __('bogus','Resolve reason'),
            RESOLVED_REJECTED     => __('rejected','Resolve reason'),
            RESOLVED_DEFERRED     => __('deferred','Resolve reason'),
        );
    }

    /** @return array<int, string> */
    public static function releases(): array
    {
        return array(
            RELEASED_UNDEFINED           => __('Not defined', 'release type'),
            RELEASED_NOT_PLANNED         => __('Not planned',    'release type'),
            RELEASED_UPCOMMING           => __('Upcomming',     'release type'),
            RELEASED_INTERNAL            => __('Internal',      'release type'),
            RELEASED_PUBLIC              => __('Public',        'release type'),
            RELEASED_WITHOUT_SUPPORT     => __('Without support',  'release type'),
            RELEASED_NO_LONGER_SUPPORTED => __('No longer supported',  'release type'),
        );
    }

    /** @return array<int, string> */
    public static function companyCategories(): array
    {
        return array(
            CCATEGORY_UNDEFINED  => __('undefined', 'company category'),
            CCATEGORY_CLIENT     => __('client', 'company category'),
            CCATEGORY_PROSCLIENT => __('prospective client', 'company category'),
            CCATEGORY_SUPPLIER   => __('supplier', 'company category'),
            CCATEGORY_PARTNER    => __('partner', 'company category'),
        );
    }

    /** @return array<int, string> */
    public static function personCategories(): array
    {
        return array(
            CCATEGORY_UNDEFINED  => __('undefined', 'person category'),
            PCATEGORY_EMPLOYEE   => __('- employee -', 'person category'),
            PCATEGORY_STAFF      => __('staff', 'person category'),
            PCATEGORY_FREELANCER => __('freelancer', 'person category'),
            PCATEGORY_STUDENT    => __('working student', 'person category'),
            PCATEGORY_APPRENTICE => __('apprentice', 'person category'),
            PCATEGORY_INTERN     => __('intern', 'person category'),
            PCATEGORY_EXEMPLOYEE => __('ex-employee', 'person category'),
            PCATEGORY_CONTACT    => __('- contact person -', 'person category'),
            PCATEGORY_CLIENT     => __('client', 'person category'),
            PCATEGORY_PROSCLIENT => __('prospective client', 'person category'),
            PCATEGORY_SUPPLIER   => __('supplier', 'person category'),
            PCATEGORY_PARTNER    => __('partner', 'person category'),
        );
    }

    /** @return array<int, string> */
    public static function taskCategories(): array
    {
        return array(
            TCATEGORY_TASK      => __('Task','Task Category'),
            TCATEGORY_BUG       => __('Bug','Task Category'),
            TCATEGORY_DOCU      => __('Topic','Task Category'),
            TCATEGORY_EVENT     => __('Event','Task Category'),
            TCATEGORY_FOLDER    => __('Folder','Task Category'),
            TCATEGORY_MILESTONE => __('Milestone','Task Category'),
            TCATEGORY_VERSION   => __('Version','Task Category'),
        );
    }

    /** @return array<int, string> */
    public static function notifyPeriods(): array
    {
        return array(
            NOTIFY_NEVER  => __('never','notification period'),
            NOTIFY_ASAP   => __('ASAP','notification period'),
            NOTIFY_1DAY   => __('one day','notification period'),
            NOTIFY_2DAYS  => __('two days','notification period'),
            NOTIFY_3DAYS  => __('three days','notification period'),
            NOTIFY_4DAYS  => __('four days','notification period'),
            NOTIFY_5DAYS  => __('five days','notification period'),
            NOTIFY_1WEEK  => __('one week','notification period'),
            NOTIFY_2WEEKS => __('two weeks','notification period'),
            NOTIFY_3WEEKS => __('three weeks','notification period'),
            NOTIFY_1MONTH => __('one month','notification period'),
            NOTIFY_2MONTH => __('two months','notification period'),
        );
    }

    /** @return array<int, string> */
    public static function effortStatus(): array
    {
        return array(
            EFFORT_STATUS_NEW           => __('new','effort status'),
            EFFORT_STATUS_OPEN          => __('open','effort status'),
            EFFORT_STATUS_DISCOUNTED    => __('discounted','effort status'),
            EFFORT_STATUS_NOTCHARGEABLE => __('not chargeable','effort status'),
            EFFORT_STATUS_BALANCED      => __('balanced','effort status'),
        );
    }

    /** @return array<int, string> */
    public static function effortBilling(): array
    {
        return array(
            EFFORT_IS_BILLABLE     => __('billable','effort billing'),
            EFFORT_IS_NOT_BILLABLE => __('not billable','effort billing'),
            EFFORT_IS_REDUCED      => __('reduced','effort billing'),
            EFFORT_IS_TRAVEL       => __('travel','effort billing'),
            EFFORT_IS_CHARGE_EXTRA => __('charged extra','effort billing'),
        );
    }

    /** @return array<string, int|float> */
    public static function timeZones(): array
    {
        return array(
            "-- ".__("autodetect"). " --"                                               => TIME_OFFSET_AUTO,
            'GMT -12 : Dateline Standard'                                               => -12,
            'GMT -11 : Samoa'                                                           => -11,
            'GMT -10 : Hawaiian'                                                        => -10,
            'GMT -8 : Pacific'                                                          => -8,
            'GMT -7 : Mexican, Mountain'                                                => -7,
            'GMT -6 : Central, Mexico'                                                  => -6,
            'GMT -5 : Eastern  Eastern Time, SA Pacific'                                => -5,
            'GMT -4 : Atlantic, SA Western , Pacific SA'                                => -4,
            'GMT -3.5 : Newfoundland'                                                   => -3.5,
            'GMT -3 : SA Eastern, E. South America'                                     => -3,
            'GMT -2 : Mid:Atlantic'                                                     => -2,
            'GMT -1 : Azores, Cape Verde'                                               => -1,
            'GMT : Universal Coordinated Time, Greenwich Mean Time'                     => 0,
            'GMT +1 : Central European, Romance, Central Africa'                        => 1,
            'GMT +2 : Egypt, South Africa, E. Europe , FLE , GTB'                       => 2,
            'GMT +3 : Arab, E. Africa, Arabic, Russian'                                 => 3,
            'GMT +3.5 : Iran '                                                          => 3.5,
            'GMT +4 : Arabian, Caucasus, Afghanistan'                                   => 4,
            'GMT +5 : West Asia'                                                        => 5,
            'GMT +5.5 : India'                                                          => 5.5,
            'GMT +5.75 : Nepal'                                                         => 5.75,
            'GMT +6 : Central Asia'                                                     => 6,
            'GMT +6.5 : Myanmar'                                                        => 6.5,
            'GMT +7 : SE Asia, North Asia'                                              => 7,
            'GMT +8 : China, W. Australia, Singapore, Taipei, North Asia East'          => 8,
            'GMT +9 : Tokyo, Korea , Yakutsk'                                           => 9,
            'GMT +9.5 : AUS Central, Cen. Australia'                                    => 9.5,
            'GMT +10 : AUS Eastern, E. Australia . West Pacific, Tasmania, Vladivostok' => 10,
            'GMT +11 : Central Pacific'                                                 => 11,
            'GMT +12 : Fiji, New Zealand'                                               => 12,
            'GMT +13 : Tonga'                                                           => 13,
        );
    }
}
