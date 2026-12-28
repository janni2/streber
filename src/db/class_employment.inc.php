<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php5 based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html



/**\file
* employments / jointable between company and person
*
* linking people to companies is not required with work with projects. It's only
* purpose now, is to display additional information in personView and projView.
*
*
* @includedby:     *
*
* @author         Thomas Mann
* @uses:           DbProjectList
* @usedby:
*
 *
 * The members are created from the definitions of the fields. Numbers from the database are strings.
 * @property int|string $person
 * @property int|string $company
 * @property string $comment
 */
class Employment extends DbProjectItem {
    public $name;
    public $project;

    /** @var array<string, Field> */
    private static array $field_list= array();

    /**
    * constructor
    */
    function __construct ($id_or_array=NULL)
    {
        $this->fields= &self::$field_list;

        parent::__construct($id_or_array);
        if(!$this->type) {
            $this->type= ITEM_EMPLOYMENT;
        }
    }


    static function initFields(): void
    {
        
        self::$field_list=array();
        
        
        addProjectItemFields(self::$field_list);
        
        foreach(array(
            new FieldInternal(array(    'name'=>'id',
                'default'=>0,
                'in_db_object'=>1,
                'in_db_item'=>1,
            )),
            new FieldInternal(array(    'name'=>'person',
            )),
            new FieldInternal(array(    'name'=>'company',
            )),
            new FieldString(array(      'name'=>'comment',
            )),
        ) as $f) {
            self::$field_list[$f->name]=$f;
        }
    }
    
     /**
    * query from db
    *
    * - returns NULL if failed
    */
    static function getById(int|string|null $id): ?Employment
    {
        $e= new Employment(intval($id));
        if($e->id) {
            return $e;
        }
        return NULL;
    }
    
    /**
    * query if editable for current user
    */
    static function getEditableById(int|string|null $id): ?Employment
    {
        if(Auth::user()->user_rights & RIGHT_COMPANY_EDIT) {
            return Employment::getById(intval($id));
        }
        return NULL;
    }
}

Employment::initFields();


?>