<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}

# streber - a php based project management system
# Copyright (c) 2005 Thomas Mann - thomas@pixtur.de
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt


/**
* \file  pages related to comments  
* 
* itemperson is a join table between each person and all other items. This
* table can be used for listing, how often a page is been used by whom.
* It is also used for handling bookmarks and notification on items.
*
**/


/**
 * The members are created from the definitions of the fields. Numbers from the database are strings.
 * @property int|string $person
 * @property int|string $item
 * @property int|string $viewed
 * @property string $viewed_last
 * @property int|string $view_count
 * @property int|string $is_bookmark
 * @property int|string $notify_on_change
 * @property int|string $notify_if_unchanged
 * @property string $comment
 * @property string $notify_date
 * @property string $created
 * @property int|string $feedback_requested_by
 */
class ItemPerson extends DbItem
{

    public $fields_itemperson;
    public $children = array();

    /** @var array<string, Field> */
    private static array $field_list= array();

    public static function initFields(): void
    {
        self::$field_list=array();
        foreach(array(
                    ### internal fields ###
                    new FieldInternal(array('name'=>'id',
                        'default'=>0,
                    )),
                    new FieldInternal(array('name'=>'person',
                        'default'=>0,
                    )),
                    new FieldInternal(array('name'=>'item',
                        'default'=>0,
                    )),
                    new FieldInternal(array('name'=>'viewed',
                        'view_in_forms'=>false,
                    )),
                    new FieldDatetime(array('name'=>'viewed_last',
                        'default'=>FINIT_NEVER,
                        'view_in_forms'=>false,
                    )),
                    new FieldInternal(array('name'=>'view_count',
                        'view_in_forms'=>false,
                        'default'       => 1,
                    )),
                    new FieldInternal(array('name'=>'is_bookmark',
                        'default'=>0,
                        'view_in_forms'=>false,
                    )),
                    new FieldInternal(array('name'=>'notify_on_change',
                        'default'=>0,
                        'view_in_forms'=>false,
                    )),
                    new FieldInternal(array('name'=>'notify_if_unchanged',  # time
                        'default'=>0,
                        'view_in_forms'=>false,
                    )),
                    new FieldText(array(
                        'name'=>'comment',
                        'title'=>__('Comment','form label for items'),
                        'tooltip'=>__('Optional'),
                        'log_changes'=>true,
                    )),
                    new FieldDatetime(array('name'=>'notify_date',
                        'default'=>FINIT_NEVER,
                        'view_in_forms'=>false,
                    )),
                    new FieldDatetime(array('name'=>'created',
                        'default'=>FINIT_NEVER,
                        'view_in_forms'=>false,
                    )),
                    new FieldInternal(array('name'=>'feedback_requested_by',
                        'default'=>0,
                        'view_in_forms'=>false,
                    )),
        ) as $f) {
            self::$field_list[$f->name]=$f;
        }
    }

    public function __construct($id_or_array=NULL)
    {
        $this->fields = &self::$field_list;
        /**
        *  this->_type holds a string for the current type
        *  which is used for accessing db-tables and
        *  form-parameter-passing (therefore it has to be lowercase)
        */
        $this->_type = strtolower(get_class($this));

        /**
        * if array is passed, create a new empty object with default-values
        */
        parent::__construct();

        if(is_array($id_or_array)) {
            parent::__construct();
            foreach($id_or_array as $key => $value) {
                checkMember($this, $key);
                $this->$key=$value;
            }
        }

        /**
        * if int is passed, it's assumed to be ITEM-ID
        * - query item-tables
        * - query table with name of object-type
        */
        else if(is_int($id_or_array)) {
            parent::__construct($id_or_array);
        }
        #--- just empty ----
        else {
            trigger_error("can't construct zero-id item",E_USER_WARNING);
            parent::__construct();
        }
    }

    /**
    * query from db
    *
    * - returns NULL if failed
    */
    static function getById(int|string|null $id): ?ItemPerson
    {
        $i = new ItemPerson( intval($id));
        if($i->id) {
            return $i;
        }
        return NULL;
    }

    static function getAll(?array $args=NULL): array{


        $prefix = confGet('DB_TABLE_PREFIX');
        $dbh = new DB_Mysql;

        ## default parameter ##
        $id               = NULL;
        $person           = Auth::user()->id;
        $item             = NULL;
        $items            = NULL;       # several ids
        $viewed           = NULL;
        $is_bookmark      = NULL;
        $feedback_requested_by = NULL;
        $notify_on_change = NULL;
        $notify_if_unchanged_min = NULL;
        $notify_if_unchanged_max = NULL;
        $order_by         = "ip.created DESC";
        
        ### filter params ###
        if($args) {
            foreach($args as $key=>$value) {
                if(!array_key_exists($key, get_defined_vars())) {
                    trigger_error("unknown parameter",E_USER_NOTICE);
                }
                else {
                    $$key = $value;
                }
            }
        }

        $str_id = $id
            ? "AND ip.id = " . intval($id)
            : "";

        $str_item = $item
            ? "AND ip.item = " . intval($item)
            : "";
        if($items) {
            $str_item.= " AND ip.item IN (" . join(',', array_map('intval', $items)) . ")";
        }

       if(is_null($is_bookmark)){
            $str_bookmark = "";
       }
       else{
           if($is_bookmark){
               $str_bookmark = "AND ip.is_bookmark = 1";
           }
           else{
               $str_bookmark = "AND ip.is_bookmark = 0";
           }
       }

       if(is_null($feedback_requested_by)){
            $str_feedback = "";
       }
       else{
           
           if( is_int($feedback_requested_by) || is_string($feedback_requested_by)){
               $str_feedback = "AND ip.feedback_requested_by = " . intval($feedback_requested_by);
           }
           else{
               $str_feedback = "AND ip.feedback_requested_by != 0";
           }
       }

        
        if(!is_null($notify_on_change)){
            $str_notify_on_change = 'AND ip.notify_on_change = ' . intval($notify_on_change);
        }
        else{
            $str_notify_on_change = '';
        }
        
        if(!is_null($notify_if_unchanged_min)){
            $str_notify_if_unchanged_min = 'AND ip.notify_if_unchanged >= ' . intval($notify_if_unchanged_min);
        }
        else{
            $str_notify_if_unchanged_min = '';
        }
        
        if(!is_null($notify_if_unchanged_max)){
            $str_notify_if_unchanged_max = 'AND ip.notify_if_unchanged <= ' . intval($notify_if_unchanged_max);
        }
        else{
            $str_notify_if_unchanged_max = '';
        }
        
        if(!is_null($person)){
            $str_query = "SELECT ip.* FROM {$prefix}itemperson ip,  {$prefix}item i
                          WHERE ip.person = " . intval($person) . "
                          AND i.id = ip.item
                          $str_item
                          $str_bookmark
                          $str_id
                          $str_feedback
                          $str_notify_on_change
                          $str_notify_if_unchanged_min
                          $str_notify_if_unchanged_max"
                          . getOrderByString($order_by);

            $sth = $dbh->prepare($str_query);
            $sth->execute();
            $tmp = $sth->fetchall_assoc();
            $itempeople = array();
            foreach($tmp as $t){
                $itemperson = new ItemPerson($t);
                $itempeople[] = $itemperson;
            }

            return $itempeople;
        }
        return array();
    }

    
    /**
    * seconds until somebody is reminded of an unchanged item
    */
    private function getNotifyPeriod(): int
    {
        $days= array(
            NOTIFY_1DAY   => 1,
            NOTIFY_2DAYS  => 2,
            NOTIFY_3DAYS  => 3,
            NOTIFY_4DAYS  => 4,
            NOTIFY_5DAYS  => 5,
            NOTIFY_1WEEK  => 7,
            NOTIFY_2WEEKS => 14,
            NOTIFY_3WEEKS => 21,
            NOTIFY_1MONTH => 28,
            NOTIFY_2MONTH => 56,
        );
        return ($days[$this->notify_if_unchanged] ?? 0) * 24*60*60;
    }

    /**
    * since when the item is unchanged, at the earliest since the bookmark has been created or its period has been chosen
    */
    public function getUnchangedSince(DbProjectItem $item): int
    {
        return max(strToGMTime($item->modified), strToGMTime($this->created), strToGMTime($this->notify_date));
    }

    /**
    * time of the reminder of an unchanged item, NULL without reminder
    */
    public function getReminderTime(DbProjectItem $item): ?int
    {
        $period= $this->getNotifyPeriod();
        return $period ? $this->getUnchangedSince($item) + $period : NULL;
    }


    static function getPeople(int|string|null $item=NULL, int|string|null $notify_on_change=NULL): ?array
    {

        $prefix = confGet('DB_TABLE_PREFIX');
        $dbh = new DB_Mysql;
        
        if(!is_null($item) && !is_null($notify_on_change)){
            $str_query = "SELECT ip.person, p.office_email, p.personal_email 
                          FROM {$prefix}itemperson ip, {$prefix}person p
                          WHERE ip.item = " . intval($item) . "
                          AND ip.notify_on_change = " . intval($notify_on_change) . "
                          AND ip.person = p.id;";
            $sth = $dbh->prepare($str_query);
            $sth->execute();
            $tmp = $sth->fetchall_assoc();
            if($tmp){
                return $tmp;
            }
        }
        else{
            return NULL;
        }
        
        return NULL;
    }
    
    public function update(?array $args=NULL, bool $update_modifier=true): bool
    {
        $dbh = new DB_Mysql;

        $prefix= confGet('DB_TABLE_PREFIX');

        $update_fields = NULL;

        ### build hash to fast access ##
        if($args) {
            $update_fields = array();
            foreach($args as $a) {
                $update_fields[$a] = true;
            }
        }

        if(!$this->id) {
          trigger_error("User object without id can't be updated", E_USER_WARNING);
        }
        if(!sizeof($this->field_states)) {
            trigger_error("need members to update to database. e.g. 'firstname,lastname,data'", E_USER_WARNING);
        }

        $t_pairs=array();          # the 'id' field is skipped later, because it's defined as project-item-field. so we have to add it here
        $values=array();
        foreach($this->fields as $f) {
            $name= $f->name;

            ### selective updates ###
            if($update_fields && !isset($update_fields[$name])) {
                continue;
            }

            if(!isset($this->$name) && $this->$name!=NULL) {
                trigger_error("$name is not a member of $this->_type and can't be passed to db", E_USER_WARNING);
                continue;
            }
            $t_pairs[]= "$name = :$name";
            $values[$name]= $this->$name;
        }
        if(count($t_pairs)) {
            $str_query= 'UPDATE '
                        .$prefix.$this->_type
                        .' SET ' . join(', ', $t_pairs)
                        .' WHERE id='.intval($this->id);
            $sth= $dbh->prepare($str_query);
            $sth->execute($values);
        }
        return true;
    }
}

ItemPerson::initFields();
