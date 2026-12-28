<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system  (c) 2005-2007  / www.streber-pm.org
# Distributed under the terms and conditions of the GPL as stated in lang/license.html

/**
* PostgreSQL driver
*
* The queries in db/class_*.inc.php are written in the MySQL dialect. This driver
* translates them, so that both databases can be used with the same queries.
*
* What is translated:
* - string literals ("..." and '...' with backslash escapes) and `identifiers`
* - LIMIT offset,count / WHERE 1 / INSERT IGNORE / MATCH ... AGAINST
* - values written by INSERT and UPDATE are converted to the type of their column the
*   way a non-strict MySQL does it (e.g. '' becomes 0 for an integer column)
* - the "zero date" 0000-00-00, which is not valid in PostgreSQL, is stored as -infinity
*   and converted back when fetching. This keeps comparing and sorting intact.
* - placeholders like :name. Their values are sent separately and never become part of the query
*/
class sql_class
{
    const ZERO_DATE = '0000-00-00';

    const TOKEN_PATTERN = '~
          (?<str>\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.|"")*")
        | (?<ident>`[^`]*`)
        | (?<param>:[A-Za-z_][A-Za-z0-9_]*)
        | (?<space>\s+|/\*.*?\*/|--[ \t][^\n]*)
        | (?<word>[A-Za-z_][A-Za-z0-9_]*)
        | (?<num>\d+(?:\.\d+)?)
        | (?<op><=|>=|<>|!=|\|\||&&|.)
        ~xs';

    public int $count_statements = 0;
    public $error = false;                  # last status or error message
    public $errno = false;
    public $strip_slashes = false;          # values are not stored with additional slashes

    private $server;
    private $user;
    private $pwd;
    private $database;
    private $connect = false;
    private $database_selected = false;
    private $result = false;
    private $last_id = 0;
    private $columns = array();             # cached column types by table
    private $params = array();              # values of the last translated query for $1, $2...

    public function __construct(?string $server='', ?string $user='', ?string $pwd='', ?string $database='')
    {
        $this->server   = $server;
        $this->user     = $user;
        $this->pwd      = $pwd;
        $this->database = $database;
        if(!function_exists('pg_connect')) {
            $this->error = 'The php extension "pgsql" is not enabled.';
        }
    }

    public function getConnect(): PgSql\Connection|false|null
    {
        return $this->connect;
    }

    /**
    * PostgreSQL selects the database when connecting. If it does not exist (while installing),
    * connect to the maintenance database, so that it can be created.
    */
    public function connect(): bool
    {
        if($this->connect) {
            return true;
        }
        if($this->open($this->database)) {
            $this->database_selected = true;
        }
        else if(!$this->open('postgres')) {
            return false;
        }
        $this->error = 'Connection to PostgreSQL successful';
        return true;
    }

    /** @phpstan-impure */
    public function selectdb(): bool
    {
        if(!$this->database_selected && $this->open($this->database)) {
            $this->database_selected = true;
        }
        $this->error = $this->database_selected
            ? "Database {$this->database} exists"
            : "Database {$this->database} does NOT exist";
        return $this->database_selected;
    }

    private function open(?string $database): bool
    {
        $host = $this->server;
        $port = '5432';
        if(preg_match('/^([^:]+):(\d+)$/', $host, $matches)) {
            list(, $host, $port) = $matches;
        }
        $parts = array();
        foreach(array(
            'host'              => $host,
            'port'              => $port,
            'dbname'            => $database,
            'user'              => $this->user,
            'password'          => $this->pwd,
            'connect_timeout'   => '5',
        ) as $key => $value) {
            $parts[] = $key . "='" . addcslashes((string)$value, "'\\") . "'";
        }
        $connection = @pg_connect(implode(' ', $parts), PGSQL_CONNECT_FORCE_NEW);
        if(!$connection) {
            $this->error = 'Connection to PostgreSQL failed';
            return false;
        }
        pg_set_client_encoding($connection, 'UTF8');
        pg_query($connection, "SET TIME ZONE 'UTC'; SET standard_conforming_strings = on; SET client_min_messages = warning");
        $this->connect = $connection;
        $this->columns = array();
        return true;
    }

    /**
    * execute a query written in MySQL dialect
    *
    * $values are the values of its placeholders by name, e.g. array('name' => "it's") for :name
    */
    public function execute(string $query, array $values = array()): bool
    {
        $this->count_statements++;

        ### session settings of mysql ###
        if(preg_match('/^\s*SET\s+(NAMES|CHARACTER\s+SET|(SESSION\s+)?sql_mode)\b/i', $query)) {
            return true;
        }
        $sql = $this->translate($query, $values);
        return $this->run($sql, preg_match('/^\s*INSERT\b/i', $query) === 1, $this->params);
    }

    /**
    * execute one or many statements in native PostgreSQL dialect
    */
    public function executeNative(string $sql): bool
    {
        $this->columns = array();
        return $this->run($sql, false);
    }

    private function run(string $sql, bool $is_insert, array $params = array()): bool
    {
        if(!$this->connect && !$this->connect()) {
            return false;
        }
        $this->result = $params
            ? @pg_query_params($this->connect, $sql, $params)
            : @pg_query($this->connect, $sql);
        if($this->result === false) {
            $this->error = pg_last_error($this->connect) . "\nQuery: " . $sql;
            $this->errno = 1;
            return false;
        }
        $this->error = 'Query successful';
        $this->errno = false;
        if($is_insert && pg_num_fields($this->result) && ($row = pg_fetch_row($this->result))) {
            $this->last_id = $row[0];
        }
        return true;
    }

    /**
    * fetch assoc. array. If columns have the same name, the last one is returned (like mysql)
    */
    public function fetchArray(string $type = "PGSQL_ASSOC"): array|false
    {
        return $this->fetch(PGSQL_ASSOC);
    }

    /**
    * fetch array with numerical and associative keys
    */
    public function fetchRow(): array|false
    {
        return $this->fetch(PGSQL_BOTH);
    }

    private function fetch(int $mode): array|false
    {
        if(!$this->result) {
            return false;
        }
        $row = pg_fetch_array($this->result, NULL, $mode);
        if(!$row) {
            return false;
        }
        for($i = 0, $count = pg_num_fields($this->result); $i < $count; $i++) {
            $oid = pg_field_type_oid($this->result, $i);
            if($oid != 1082 && $oid != 1114 && $oid != 1184) {      # date, timestamp, timestamptz
                continue;
            }
            $zero = $oid == 1082 ? self::ZERO_DATE : self::ZERO_DATE . ' 00:00:00';
            foreach(array($i, pg_field_name($this->result, $i)) as $key) {
                if(isset($row[$key]) && $row[$key] === '-infinity') {
                    $row[$key] = $zero;
                }
            }
        }
        return $row;
    }

    public function lastId(): int|string
    {
        return $this->last_id;
    }

    #--- translation ------------------------------------------------------------

    /**
    * returns the query for PostgreSQL, getParams() returns the values for its $1, $2...
    */
    public function translate(string $query, array $values = array()): string
    {
        $this->params = array();
        $tokens = $this->tokenize($query, $values);
        $words = array();
        foreach($tokens as $token) {
            if($token['type'] == 'word') {
                $words[] = strtoupper($token['text']);
                if(count($words) == 2) {
                    break;
                }
            }
        }
        $command = $words ? $words[0] : '';

        if($command == 'CREATE' && isset($words[1]) && $words[1] == 'DATABASE') {
            preg_match('/DATABASE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"]?([^\s`"]+)/i', $query, $matches);
            return 'CREATE DATABASE ' . $this->quoteIdentifier($matches[1]);
        }
        if($command == 'INSERT') {
            return $this->translateInsert($tokens);
        }
        if($command == 'UPDATE') {
            $tokens = $this->convertUpdateValues($tokens);
        }
        return $this->render($tokens);
    }

    public function getParams(): array
    {
        return $this->params;
    }

    private function bind(string $value): string
    {
        $this->params[] = $this->clean($value);
        return '$' . count($this->params);
    }

    /**
    * split query into tokens. Strings are decoded, white space and comments are reduced to a blank.
    * The text of a placeholder is its value.
    */
    private function tokenize(string $query, array $values): array
    {
        ### /s without /u works on bytes, which is fine because all delimiters are ascii
        preg_match_all(self::TOKEN_PATTERN, $query, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $tokens = array();
        foreach($matches as $match) {
            foreach(array('str','ident','param','space','word','num','op') as $type) {
                if($match[$type] !== NULL) {
                    break;
                }
            }
            $text = $match[0];
            if($type == 'space') {
                if($tokens) {
                    $tokens[count($tokens) - 1]['space'] = true;
                }
                continue;
            }
            if($type == 'str') {
                $text = $this->decodeString($text);
            }
            else if($type == 'ident') {
                $text = trim($text, '`');
            }
            else if($type == 'param') {
                $name = substr($text, 1);
                if(!array_key_exists($name, $values)) {
                    throw new InvalidArgumentException("No value for :$name in the query");
                }
                $text = (string)$values[$name];
            }
            $tokens[] = array('type' => $type, 'text' => $text, 'space' => false);
        }
        while($tokens && $tokens[count($tokens) - 1]['type'] == 'op' && $tokens[count($tokens) - 1]['text'] == ';') {
            array_pop($tokens);
        }
        return $tokens;
    }

    private function decodeString(string $literal): string
    {
        $quote = $literal[0];
        return preg_replace_callback(
            '/\\\\(.)|' . $quote . $quote . '/s',
            function($m) use ($quote) {
                if(!isset($m[1])) {
                    return $quote;
                }
                $special = array('n' => "\n", 'r' => "\r", 't' => "\t", '0' => '', 'Z' => "\x1a", 'b' => "\x08");
                return isset($special[$m[1]]) ? $special[$m[1]] : $m[1];
            },
            substr($literal, 1, -1)
        );
    }

    /**
    * cutting long values bytewise can leave incomplete characters, which PostgreSQL refuses
    */
    private function clean(string $value): string
    {
        return str_replace("\0", '', mb_scrub((string)$value, 'UTF-8'));
    }

    private function quote(string $value): string
    {
        return "'" . str_replace("'", "''", $this->clean($value)) . "'";
    }

    private function quoteIdentifier(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }

    private function renderToken(array $token): string
    {
        switch($token['type']) {
            case 'raw':
                return $token['text'];
            case 'bound':                           # a value which has already been converted
                return $this->bind($token['text']);
            case 'str':
            case 'param':
                $value = preg_match('/^0000-00-00( 00[:-]00[:-]00)?$/', $token['text']) ? '-infinity' : $token['text'];
                return $token['type'] == 'param' ? $this->bind($value) : $this->quote($value);
            case 'ident':
                return $this->quoteIdentifier($token['text']);
        }
        return $token['text'] == '&&' ? 'AND' : $token['text'];
    }

    private function isWord(?array $token, string $word): bool
    {
        return $token !== NULL && $token['type'] == 'word' && strcasecmp($token['text'], $word) == 0;
    }

    private function isOp(?array $token, string $op): bool
    {
        return $token !== NULL && $token['type'] == 'op' && $token['text'] === $op;
    }

    private function render(array $tokens): string
    {
        $sql = '';
        $count = count($tokens);
        for($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            $next = $i + 1 < $count ? $tokens[$i + 1] : NULL;
            $next2 = $i + 2 < $count ? $tokens[$i + 2] : NULL;
            $next3 = $i + 3 < $count ? $tokens[$i + 3] : NULL;

            ### LIMIT offset,count ###
            if($this->isWord($token, 'LIMIT') && $this->isOp($next2, ',') && $next3) {
                $sql .= ' LIMIT ' . $this->renderToken($next3) . ' OFFSET ' . $this->renderToken($next) . ' ';
                $i += 3;
                continue;
            }

            ### WHERE 1 ###
            if($this->isWord($token, 'WHERE') && $next && $next['type'] == 'num'
                && ($next2 === NULL || $next2['type'] == 'word' || $this->isOp($next2, ')'))
            ) {
                $sql .= $next['text'] ? ' WHERE TRUE ' : ' WHERE FALSE ';
                $i++;
                continue;
            }

            ### MATCH (a,b) AGAINST ('text' IN BOOLEAN MODE) ###
            if($this->isWord($token, 'MATCH') && $this->isOp($next, '(')) {
                $columns = '';
                for($i += 2; $i < $count && !$this->isOp($tokens[$i], ')'); $i++) {
                    $columns .= $this->renderToken($tokens[$i]);
                }
                $search = "''";
                for($i++; $i < $count && !$this->isOp($tokens[$i], ')'); $i++) {
                    if(in_array($tokens[$i]['type'], array('str', 'param'))) {
                        $search = $this->renderToken($tokens[$i]);
                    }
                }
                $sql .= ' streber_match(' . $search . ',' . $columns . ') ';
                continue;
            }

            $sql .= $this->renderToken($token) . ($token['space'] ? ' ' : '');
        }
        return $sql;
    }

    /**
    * INSERT [IGNORE] INTO table (columns) VALUES (values) [, (values)]
    */
    private function translateInsert(array $tokens): string
    {
        $count = count($tokens);
        $ignore = false;
        $i = 1;
        if($this->isWord($tokens[$i], 'IGNORE')) {
            $ignore = true;
            $i++;
        }
        if($this->isWord($tokens[$i], 'INTO')) {
            $i++;
        }
        $table = $tokens[$i++]['text'];
        $types = $this->getColumns($table);

        $names = array();
        if($i < $count && $this->isOp($tokens[$i], '(')) {
            for($i++; $i < $count && !$this->isOp($tokens[$i], ')'); $i++) {
                if(!$this->isOp($tokens[$i], ',')) {
                    $names[] = strtolower($tokens[$i]['text']);
                }
            }
            $i++;
        }
        else {
            $names = array_keys($types);
        }
        if($i >= $count || !$this->isWord($tokens[$i], 'VALUES')) {
            return $this->render($tokens);
        }

        $rows = array();
        $explicit_id = 0;
        for($i++; $i < $count; $i++) {
            if(!$this->isOp($tokens[$i], '(')) {
                continue;
            }
            $values = array();
            $value = array();
            $depth = 0;
            for($i++; $i < $count; $i++) {
                if($depth == 0 && ($this->isOp($tokens[$i], ',') || $this->isOp($tokens[$i], ')'))) {
                    $name = isset($names[count($values)]) ? $names[count($values)] : '';
                    $column = isset($types[$name]) ? $types[$name] : NULL;
                    if(count($value) == 1 && $column) {
                        if($column['serial'] && in_array($value[0]['type'], array('str','num','param'))) {
                            if(intval($value[0]['text']) == 0) {
                                $value = array(array('type' => 'raw', 'text' => 'DEFAULT', 'space' => false));
                            }
                            else {
                                $explicit_id = max($explicit_id, intval($value[0]['text']));
                            }
                        }
                        $value[0] = $this->convertValue($value[0], $column);
                    }
                    $values[] = trim($this->render($value));
                    $value = array();
                    if($this->isOp($tokens[$i], ')')) {
                        break;
                    }
                    continue;
                }
                $depth += $this->isOp($tokens[$i], '(') ? 1 : ($this->isOp($tokens[$i], ')') ? -1 : 0);
                $value[] = $tokens[$i];
            }
            $rows[] = '(' . implode(', ', $values) . ')';
        }

        ### like AUTO_INCREMENT, continue counting after ids which have been set explicitly ###
        if($explicit_id) {
            $table_literal = $this->quote($this->quoteIdentifier($table));
            pg_query($this->connect, "SELECT setval(pg_get_serial_sequence($table_literal, 'id'),"
                . " GREATEST($explicit_id, (SELECT COALESCE(MAX(id), 0) FROM " . $this->quoteIdentifier($table) . ')))');
        }

        return 'INSERT INTO ' . $this->quoteIdentifier($table)
            . ' (' . implode(', ', array_map(array($this, 'quoteIdentifier'), $names)) . ')'
            . ' VALUES ' . implode(', ', $rows)
            . ($ignore ? ' ON CONFLICT DO NOTHING' : '')
            . (isset($types['id']) ? ' RETURNING id' : '');
    }

    /**
    * UPDATE table SET column='value', ... WHERE ...
    */
    private function convertUpdateValues(array $tokens): array
    {
        $types = $this->getColumns($tokens[1]['text']);
        $count = count($tokens);
        for($i = 3; $i < $count && !$this->isWord($tokens[$i], 'WHERE'); $i++) {
            if(!$this->isOp($tokens[$i], '=') || $i + 1 >= $count) {
                continue;
            }
            $end = $i + 2 >= $count || $this->isOp($tokens[$i + 2], ',') || $this->isWord($tokens[$i + 2], 'WHERE');
            $name = strtolower($tokens[$i - 1]['text']);
            if($end && isset($types[$name])) {
                $tokens[$i + 1] = $this->convertValue($tokens[$i + 1], $types[$name]);
            }
        }
        return $tokens;
    }

    /**
    * convert a value to the type of its column, like mysql does without strict mode
    */
    private function convertValue(array $token, array $column): array
    {
        if(!in_array($token['type'], array('str', 'num', 'param'))) {
            return $token;
        }
        $value = $token['text'];
        $is_number = false;
        switch($column['type']) {
            case 'smallint':
            case 'integer':
            case 'bigint':
                $limits = array('smallint' => 32767, 'integer' => 2147483647, 'bigint' => PHP_INT_MAX);
                $limit = $limits[$column['type']];
                $number = is_numeric($value) ? round((float)$value) : intval($value);
                $value = (string)(int)max(-$limit, min($limit, $number));
                $is_number = true;
                break;

            case 'real':
            case 'double precision':
                $value = (string)floatval($value);
                break;

            case 'date':
            case 'timestamp without time zone':
                if(!preg_match('/^\d{4}-\d{1,2}-\d{1,2}/', $value)
                    || strncmp($value, self::ZERO_DATE, 10) == 0
                    || strtotime($value) === false
                ) {
                    $value = '-infinity';
                }
                break;
        }
        return $token['type'] == 'param'
            ? array('type' => 'bound', 'text' => $value, 'space' => $token['space'])
            : array('type' => 'raw', 'text' => $is_number ? $value : $this->quote($value), 'space' => $token['space']);
    }

    private function getColumns(string $table): array
    {
        if(isset($this->columns[$table])) {
            return $this->columns[$table];
        }
        if(!$this->connect) {
            $this->connect();
        }
        $columns = array();
        $result = @pg_query_params($this->connect,
            "SELECT column_name, data_type, column_default FROM information_schema.columns
              WHERE table_schema = current_schema() AND table_name = $1 ORDER BY ordinal_position",
            array($table)
        );
        while($result && ($row = pg_fetch_assoc($result))) {
            $columns[$row['column_name']] = array(
                'type'      => $row['data_type'],
                'serial'    => strpos((string)$row['column_default'], 'nextval(') === 0,
            );
        }
        if($columns) {
            $this->columns[$table] = $columns;
        }
        return $columns;
    }
}
