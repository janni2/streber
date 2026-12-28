<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}

/**
* Defines basic interface to mysql
* - core functionality
* - required for querying requests to the database
*/

class MysqlException extends Exception {
  public $backtrace;

  public function __construct($message=false, $code=false) {
    $connection= DB_Mysql::getConnection();
    $this->message="";
    if($message) {
        $this->message="<pre>".$message;
    }

    ### define local variables for error.log ###

    $this->message .= $connection->error;

    if(!$code) {
      $this->code = $connection->errno;
    }

    ### keep the details for the administrator, users only see a general message ###
    error_log('streber database error: ' . $connection->error);

    /**
    * triggering error will cause the $message-variable to be added to errors-log.
    * So we just put out an SQL-Warning without revealing details here.
    */
    trigger_error(sprintf(__("Database exception. Please read %s next steps on database errors.%s") , "<a href=http://streber.pixtur.de/index.php?go=taskView&tsk=1272'>", "</a>"),E_USER_ERROR);
  }
}

interface DB_Connection {
  public function prepare(string $query): DB_Statement;
  public function execute(string $query, array $values= array()): DB_Statement|bool;
}

interface DB_Statement {
  public function execute(array $values= array()): DB_Statement;
  public function fetch_row(): array|false;
  public function fetch_assoc(): array;
  public function fetchall_assoc(): array;
}

class DB_Mysql implements DB_Connection
{
    private static ?sql_class $connection= NULL;            # all queries of a page use the same

    /**
    * connects when the first query needs it
    */
    public static function getConnection(): sql_class
    {
        if(!self::$connection) {
            self::$connection= new sql_class(confGet('HOSTNAME'), confGet('DB_USERNAME'), confGet('DB_PASSWORD'), confGet('DB_NAME'));
        }
        return self::$connection;
    }

    /**
    * tries to connect to database
    */
    public function connect(): sql_class 
    {
        $sql_obj= self::getConnection();

        if(!$sql_obj->connect()) {
          throw new MysqlException;
        }
        if(!$sql_obj->selectdb()) {
          throw new MysqlException;
        }

        ### enable utf8 encoding
        if(confGet('DB_USE_UTF8_ENCODING')) {
            $sql_obj->execute('SET NAMES utf8;');
            $sql_obj->execute('SET CHARACTER SET utf8;');
        }
        return $sql_obj;
    }

	public function prepare(string $query): DB_Statement
	{
		if(!self::$connection) {
			$this->connect();
		}
		return new DB_MysqlStatement(self::getConnection(), $query);
	}


    public function execute(string $query, array $values= array()): DB_Statement|bool
    {
        $sql_obj= self::getConnection();
        if(!$sql_obj->connect()) {
          throw new MysqlException;
        }
        $ret = $sql_obj->execute($query, $values);
        if(!$ret) {
            throw new MysqlException;
        }
        else if(!is_resource($ret)) {
            return TRUE;
        }
        else {
            $stmt = new DB_MysqlStatement($sql_obj, $query);
            $stmt->result = $ret;
            return $stmt;
        }
    }


	public function lastId(): int|string
	{
		return self::getConnection()->lastId();
	}


    /**
    * check if database is online and return current version
    *
    * this should be, if user-id is not set (checking always might
    * be too performance intensive)
    */
	public   function getVersion(): array|false|null
	{
        $sql_obj= self::getConnection();

        if(!$sql_obj->connect()) {
            ### can't connect db... ###
            log_message("Can't connect database");
            return NULL;
        }
        if(!$sql_obj->selectdb()) {

            ### can't select... ###
            log_message("Can't select database");
            return NULL;
        }

        ### get version ###
		$prefix= confGet('DB_TABLE_PREFIX');

        $sql_command = "select * from {$prefix}db where updated is NULL";
        if($sql_obj->execute($sql_command)) {
            $row = $sql_obj->fetchArray();
            return $row;
        }
        else {
            trigger_error("Can't selection version row from db: $sql_command");
            return NULL;
        }
	}
}

class DB_MysqlStatement implements DB_Statement
{
	public $result;
	public $query;
	public sql_class $dbh;
	public static int $count_fields= 0;         # shown in the footer

	public function __construct(sql_class $dbh, string $query) {
		$this->query = $query;
		$this->dbh = $dbh;
	}
	
  /**
  * execute the prepared query
  *
  * Never put text into a query. Use a placeholder like :name and pass the value here: execute(array('name' => $name)).
  * Values without a placeholder are ignored, because many conditions are optional.
  */
  public function execute(array $values= array()): DB_MysqlStatement {
        $query = $this->query;

        if(!$this->dbh->execute($query, $values)) {
            throw new MysqlException("Querry=".$query."\n");
        }

        return $this;
    }

    public function fetch_row(): array|false
    {
        return $this->dbh->fetchRow() ?: false;
    }

    public function fetch_assoc(): array
    {
        $row=array();

        if($res=$this->dbh->fetchArray()) {
            foreach($res as $key=>$value) {
                $row[$key]= $this->dbh->strip_slashes ? stripslashes((string)$value) : (string)$value;
            }
        }
        return $row;
    }

    public function fetchall_assoc(): array
    {
        $retval = array();

        /**
        * We do not have to strip slashes here, because this is done by fetch_assoc
        */
        while($row = $this->fetch_assoc()) {
            $retval[] = $row;

            #--- cound traffic for debug-output ----
            self::$count_fields+= count($row);
        }
        return $retval;
    }
}

class _DB_Result {
  protected $stmt;
  protected $result = array();
  private $rowIndex = 0;
  private $currIndex = 0;
  private $done = false;

  public function __construct(DB_Statement $stmt)
  {
    $this->stmt = $stmt;

  }
  public function first()
  {
    if(!$this->result) {
      $this->result[$this->rowIndex++] = $this->stmt->fetch_assoc();
    }
    $this->currIndex = 0;
    return $this;
  }
  public function last()
  {
    if(!$this->done) {
      array_push($this->result, $this->stmt->fetchall_assoc());
    }
    $this->done = true;
    $this->currIndex = $this->rowIndex = count($this->result) - 1;
    return $this;
  }
  public function next()
  {
    if($this->done) {
      return false;
    }
    $offset = $this->currIndex + 1;
    if(!$this->result[$offset]) {
      $row = $this->stmt->fetch_assoc();
      if(!$row) {
        $this->done = true;
        return false;
      }
      $this->result[$offset] = $row;
      ++$this->rowIndex;
      ++$this->currIndex;
      return $this;
    }
    else {
      ++$this->currIndex;
      return $this;
    }
  }
  public function prev()
  {
    if($this->currIndex == 0) {
      return false;
    }
    --$this->currIndex;
    return $this;
  }
  public function __get($value)
  {
    if(array_key_exists($value, $this->result[$this->currIndex])) {
      return $this->result[$this->currIndex][$value];
    }
  }
}

require_once(confGet('DIR_SETTINGS').confGet('FILE_DB_SETTINGS'));


?>
