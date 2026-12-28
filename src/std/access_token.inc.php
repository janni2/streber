<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**\file
* Access tokens let programs like agents act as a person, without knowing a password.
*
* - A token is sent as "Authorization: Bearer streber_..." and only opens pages with 'valid_for_token'
* - It has exactly the rights of its person, and stops working if the account is disabled
* - Only a hash is stored, so a token can be shown once, when it is created
*/

/**
* create the table when it is needed for the first time, so existing installations don't have to be upgraded
*/
function getAccessTokenTable(): string
{
    static $table= NULL;
    if(!$table) {
        $table= confGet('DB_TABLE_PREFIX') . 'accesstoken';
        $dbh= new DB_Mysql;
        $dbh->prepare(
            "CREATE TABLE IF NOT EXISTS `$table` (
                id VARCHAR(12) NOT NULL PRIMARY KEY,
                person INT NOT NULL,
                name VARCHAR(255) NOT NULL,
                hash VARCHAR(64) NOT NULL,
                created_by INT NOT NULL,
                created BIGINT NOT NULL,
                expires BIGINT NOT NULL,
                last_used BIGINT NOT NULL
            )"
        )->execute();
    }
    return $table;
}


/**
* returns the token. It can't be read again later.
*
* @param $days     0 for a token that does not expire
*/
function createAccessTokenForPerson(int $person_id, string $name, int $days): string
{
    global $auth;
    $table= getAccessTokenTable();
    $id= substr(createSecretToken(), 0, 12);
    $secret= createSecretToken();
    $dbh= new DB_Mysql;
    $dbh->prepare(
        "INSERT INTO `$table` (id, person, name, hash, created_by, created, expires, last_used)
            VALUES (:id, :person, :name, :hash, :created_by, :created, :expires, 0)"
    )->execute(array(
        'id'            => $id,
        'person'        => $person_id,
        'name'          => mb_substr($name, 0, 100),
        'hash'          => hash('sha256', $secret),
        'created_by'    => $auth->cur_user->id,
        'created'       => time(),
        'expires'       => $days ? time() + $days * 86400 : 0,
    ));
    return 'streber_' . $id . $secret;
}


function getAccessTokensOfPerson(int $person_id): array
{
    $table= getAccessTokenTable();
    $dbh= new DB_Mysql;
    $sth= $dbh->prepare("SELECT * from `$table` WHERE person = :person ORDER BY created DESC, id");
    $sth->execute(array('person' => intval($person_id)));
    return $sth->fetchall_assoc();
}


function revokeAccessToken(int $person_id, ?string $id): void
{
    $table= getAccessTokenTable();
    $dbh= new DB_Mysql;
    $dbh->prepare("DELETE FROM `$table` WHERE person = :person AND id = :id")->execute(array('person' => intval($person_id), 'id' => $id));
}


/**
* returns the person a token belongs to, or NULL if the token is not valid
*/
function getPersonByAccessToken(mixed $token): ?Person
{
    if(!is_string($token) || !preg_match('/^streber_([0-9a-f]{12})([0-9a-f]{32})$/D', $token, $matches)) {
        return NULL;
    }
    $table= getAccessTokenTable();
    $dbh= new DB_Mysql;
    $sth= $dbh->prepare("SELECT * from `$table` WHERE id = :id");
    $sth->execute(array('id' => $matches[1]));
    $rows= $sth->fetchall_assoc();
    if(!$rows || !hash_equals($rows[0]['hash'], hash('sha256', $matches[2])) || ($rows[0]['expires'] && $rows[0]['expires'] < time())) {
        return NULL;
    }
    $person= Person::getById($rows[0]['person']);
    if(!$person || !$person->can_login || $person->state != ITEM_STATE_OK) {
        return NULL;
    }
    $dbh->prepare("UPDATE `$table` SET last_used = :now WHERE id = :id")->execute(array('now' => time(), 'id' => $matches[1]));
    return $person;
}


/**
* the token sent with this request. NULL if there is none, '' if it is malformed.
*/
function getBearerToken(): ?string
{
    $header= $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? NULL;
    if($header === NULL && function_exists('getallheaders')) {
        foreach(getallheaders() as $name => $value) {
            if(strcasecmp($name, 'Authorization') === 0) {
                $header= $value;
            }
        }
    }
    if(!is_string($header) || !preg_match('/^Bearer(\s|$)/i', $header)) {
        return NULL;
    }
    return trim(substr($header, 6));
}


function sendJson(mixed $data, int $status= 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}
