<?php
// vim: foldmethod=marker
/**
 *  Ethna_DB_PDO.php
 *
 *  @license    http://www.opensource.org/licenses/bsd-license.php The BSD License
 *  @package    Ethna
 */

// PEAR DBが読み込まれていない環境でもEthna_AppObject等が
// DB_FETCHMODE_*定数を参照できるように、未定義の場合のみ定義する
// (値はPEAR DBの定義と同じ)
if (!defined('DB_FETCHMODE_DEFAULT')) {
    define('DB_FETCHMODE_DEFAULT', 0);
}
if (!defined('DB_FETCHMODE_ORDERED')) {
    define('DB_FETCHMODE_ORDERED', 1);
}
if (!defined('DB_FETCHMODE_ASSOC')) {
    define('DB_FETCHMODE_ASSOC', 2);
}
if (!defined('DB_FETCHMODE_OBJECT')) {
    define('DB_FETCHMODE_OBJECT', 3);
}
if (!defined('DB_FETCHMODE_FLIPPED')) {
    define('DB_FETCHMODE_FLIPPED', 4);
}

// {{{ Ethna_DB_PDO_Result
/**
 *  クエリ結果オブジェクト(PEAR DBのDB_Result互換)
 *
 *  PDOStatementは前方参照しかできないため、結果行は
 *  クエリ実行時に全件バッファリングする。
 *
 *  @access     public
 *  @package    Ethna
 */
class Ethna_DB_PDO_Result
{
    /** @var    array   結果行(PDO::FETCH_BOTH形式) */
    var $rows;

    /** @var    int     現在の行位置 */
    var $rownum = 0;

    /** @var    int     更新行数(INSERT/UPDATE/DELETE時) */
    var $affected = 0;

    /** @var    int     カラム数 */
    var $cols = 0;

    /**
     *  コンストラクタ
     *
     *  @access public
     *  @param  object  PDOStatement    $stmt   実行済みステートメント
     */
    function __construct($stmt)
    {
        $this->cols = $stmt->columnCount();
        $this->affected = $stmt->rowCount();
        if ($this->cols > 0) {
            $this->rows = $stmt->fetchAll(PDO::FETCH_BOTH);
            if (!is_array($this->rows)) {
                $this->rows = array();
            }
        } else {
            $this->rows = array();
        }
        $stmt->closeCursor();
    }

    /** PHP 4 style constructor alias for backward compatibility */
    function Ethna_DB_PDO_Result($stmt)
    {
        $this->__construct($stmt);
    }

    /**
     *  1行取得する(DB_Result::fetchRow互換)
     *
     *  @access public
     *  @param  int     $fetchmode  取得形式(DB_FETCHMODE_*)
     *  @param  int     $rownum     行番号(null:次の行)
     *  @return mixed   array/object:行データ null:行なし
     */
    function fetchRow($fetchmode = DB_FETCHMODE_DEFAULT, $rownum = null)
    {
        if ($rownum !== null) {
            $this->rownum = $rownum;
        }
        if (!isset($this->rows[$this->rownum])) {
            return null;
        }
        $row = $this->rows[$this->rownum];
        $this->rownum++;

        switch ($fetchmode) {
        case DB_FETCHMODE_ASSOC:
            foreach (array_keys($row) as $k) {
                if (is_int($k)) {
                    unset($row[$k]);
                }
            }
            return $row;
        case DB_FETCHMODE_OBJECT:
            $obj = new stdClass();
            foreach ($row as $k => $v) {
                if (!is_int($k)) {
                    $obj->$k = $v;
                }
            }
            return $obj;
        case DB_FETCHMODE_ORDERED:
        case DB_FETCHMODE_DEFAULT:
        default:
            // PEAR DBのデフォルトはDB_FETCHMODE_ORDERED
            foreach (array_keys($row) as $k) {
                if (!is_int($k)) {
                    unset($row[$k]);
                }
            }
            return array_values($row);
        }
    }

    /**
     *  1行取得して参照引数に入れる(DB_Result::fetchInto互換)
     *
     *  @access public
     *  @param  mixed   &$row       行データの格納先
     *  @param  int     $fetchmode  取得形式(DB_FETCHMODE_*)
     *  @param  int     $rownum     行番号(null:次の行)
     *  @return mixed   int(DB_OK相当の1):成功 null:行なし
     */
    function fetchInto(&$row, $fetchmode = DB_FETCHMODE_DEFAULT, $rownum = null)
    {
        $row = $this->fetchRow($fetchmode, $rownum);
        if ($row === null) {
            return null;
        }
        return 1;
    }

    /**
     *  全行取得する(DB_Result::fetchAll互換)
     *
     *  @access public
     *  @param  int     $fetchmode  取得形式(DB_FETCHMODE_*)
     *  @return array   全行データ
     */
    function fetchAll($fetchmode = DB_FETCHMODE_DEFAULT)
    {
        $all = array();
        $this->rownum = 0;
        while (($row = $this->fetchRow($fetchmode)) !== null) {
            $all[] = $row;
        }
        return $all;
    }

    /**
     *  結果行数を返す(DB_Result::numRows互換)
     *
     *  @access public
     *  @return int     行数(SELECT以外は更新行数)
     */
    function numRows()
    {
        if ($this->cols > 0) {
            return count($this->rows);
        }
        return $this->affected;
    }

    /**
     *  カラム数を返す(DB_Result::numCols互換)
     *
     *  @access public
     *  @return int     カラム数
     */
    function numCols()
    {
        return $this->cols;
    }

    /**
     *  結果を解放する(DB_Result::free互換)
     *
     *  @access public
     *  @return bool    true
     */
    function free()
    {
        $this->rows = array();
        return true;
    }
}
// }}}

// {{{ Ethna_DB_PDO
/**
 *  Ethna_DBクラスの実装(PDO版)
 *
 *  Ethna_DB_PEARと同じインターフェースをPDOで実装する。
 *  DSNはPEAR DB形式(pgsql://user:pass@host:port/dbname等)を
 *  そのまま受け付け、内部でPDO形式に変換する。
 *
 *  使い方: アプリケーションコントローラのクラス定義で
 *  'db' => 'Ethna_DB_PDO' と指定する。
 *
 *  @access     public
 *  @package    Ethna
 */
class Ethna_DB_PDO extends Ethna_DB
{
    // {{{ properties
    /**#@+
     *  @access private
     */

    /** @var    object  PDO             PDOオブジェクト */
    var $db;

    /** @var    array   トランザクション管理スタック */
    var $transaction = array();

    /** @var    object  Ethna_Logger    ログオブジェクト */
    var $logger;

    /** @var    object  Ethna_AppSQL    SQLオブジェクト */
    var $sql;

    /** @var    string  DBタイプ(mysql, pgsql...) */
    var $type;

    /** @var    string  DSN */
    var $dsn;

    /** @var    array   DSN解析結果 */
    var $dsninfo;

    /** @var    bool    持続接続フラグ */
    var $persistent;

    /** @var    int     直近のクエリによる更新行数 */
    var $affected_rows = 0;

    /**#@-*/
    // }}}

    // {{{ Ethna_DBクラスの実装
    // {{{ Ethna_DB_PDO
    /**
     *  Ethna_DB_PDOクラスのコンストラクタ
     *
     *  @access public
     *  @param  object  Ethna_Controller    &$controller    コントローラオブジェクト
     *  @param  string  $dsn                                DSN(PEAR DB形式)
     *  @param  bool    $persistent                         持続接続設定
     */
    function __construct(&$controller, $dsn, $persistent)
    {
        parent::__construct($controller, $dsn, $persistent);

        $this->db = null;
        $this->logger = $controller->getLogger();
        $this->sql = $controller->getSQL();

        $this->dsninfo = $this->_parseDSN($dsn);
        $this->type = $this->dsninfo['phptype'];
    }

    /** PHP 4 style constructor alias for backward compatibility */
    function Ethna_DB_PDO(&$controller, $dsn, $persistent)
    {
        $this->__construct($controller, $dsn, $persistent);
    }
    // }}}

    // {{{ connect
    /**
     *  DBに接続する
     *
     *  @access public
     *  @return mixed   0:正常終了 Ethna_Error:エラー
     */
    function connect()
    {
        $pdo_dsn = $this->_buildPdoDSN($this->dsninfo);
        $options = array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            // 本物のプリペアドステートメントを使う
            PDO::ATTR_EMULATE_PREPARES => false,
        );
        if ($this->persistent) {
            $options[PDO::ATTR_PERSISTENT] = true;
        }

        try {
            $this->db = new PDO($pdo_dsn,
                                $this->dsninfo['username'],
                                $this->dsninfo['password'],
                                $options);
        } catch (PDOException $e) {
            $error = Ethna::raiseError('DB接続エラー: %s',
                E_DB_CONNECT,
                $e->getMessage());
            $error->addUserInfo($e);
            $this->db = null;
            return $error;
        }

        return 0;
    }
    // }}}

    // {{{ disconnect
    /**
     *  DB接続を切断する
     *
     *  @access public
     */
    function disconnect()
    {
        $this->db = null;
    }
    // }}}

    // {{{ isValid
    /**
     *  DB接続状態を返す
     *
     *  @access public
     *  @return bool    true:正常 false:エラー
     */
    function isValid()
    {
        return ($this->db instanceof PDO);
    }
    // }}}

    // {{{ begin
    /**
     *  DBトランザクションを開始する
     *
     *  @access public
     *  @return mixed   0:正常終了 Ethna_Error:エラー
     */
    function begin()
    {
        if (count($this->transaction) > 0) {
            $this->transaction[] = true;
            return 0;
        }

        $r = $this->query('BEGIN;');
        if (Ethna::isError($r)) {
            return $r;
        }
        $this->transaction[] = true;

        return 0;
    }
    // }}}

    // {{{ rollback
    /**
     *  DBトランザクションを中断する
     *
     *  @access public
     *  @return mixed   0:正常終了 Ethna_Error:エラー
     */
    function rollback()
    {
        if (count($this->transaction) == 0) {
            return 0;
        }

        // ロールバック時はスタック数に関わらずトランザクションをクリアする
        $r = $this->query('ROLLBACK;');
        if (Ethna::isError($r)) {
            return $r;
        }
        $this->transaction = array();

        return 0;
    }
    // }}}

    // {{{ commit
    /**
     *  DBトランザクションを終了する
     *
     *  @access public
     *  @return mixed   0:正常終了 Ethna_Error:エラー
     */
    function commit()
    {
        if (count($this->transaction) == 0) {
            return 0;
        } else if (count($this->transaction) > 1) {
            array_pop($this->transaction);
            return 0;
        }

        $r = $this->query('COMMIT;');
        if (Ethna::isError($r)) {
            return $r;
        }
        array_pop($this->transaction);

        return 0;
    }
    // }}}

    // {{{ getMetaData
    /**
     *  テーブル定義情報を取得する
     *
     *  @access public
     *  @param  string  $table  テーブル名
     *  @return mixed   array: PEAR::DBに準じたメタデータ Ethna_Error::エラー
     */
    function &getMetaData($table)
    {
        switch ($this->type) {
        case 'pgsql':
            $def = $this->_getMetaDataPgsql($table);
            break;
        case 'sqlite':
        case 'sqlite3':
            $def = $this->_getMetaDataSqlite($table);
            break;
        case 'mysql':
        case 'mysqli':
            $def = $this->_getMetaDataMysql($table);
            break;
        default:
            $def = Ethna::raiseError('未対応のDBタイプです: %s',
                E_DB_INVALIDTYPE, $this->type);
            break;
        }
        if (Ethna::isError($def) || !is_array($def)) {
            return $def;
        }

        // Ethna_DB_PEAR::getMetaData()と同じ型変換を行う
        foreach (array_keys($def) as $k) {
            $type_map = array(
                'int'       => array(
                    'int', 'integer', '^int\(?[0-9]+', '^serial', '[a-z]+int$',
                ),
                'boolean'   => array(
                    'bit', 'bool', 'boolean',
                ),
                'datetime'  => array(
                    'timestamp', 'datetime',
                ),
            );
            foreach ($type_map as $convert_to => $regex) {
                foreach ($regex as $r) {
                    if (preg_match('/'.$r.'/', $def[$k]['type'])) {
                        $def[$k]['type'] = $convert_to;
                        break 2;
                    }
                }
            }

            // sqlite: integer, primary key ならば sequence
            if (($this->type == 'sqlite' || $this->type == 'sqlite3')
                && $def[$k]['type'] == 'int'
                && in_array('primary_key', $def[$k]['flags'])) {
                $def[$k]['flags'][] = 'sequence';
            }
        }

        return $def;
    }
    // }}}
    // }}}

    // {{{ Ethna_AppObject連携のための実装
    // {{{ getType
    /**
     *  DBタイプを返す
     *
     *  @access public
     *  @return string  DBタイプ
     */
    function getType()
    {
        return $this->type;
    }
    // }}}

    // {{{ query
    /**
     *  クエリを発行する
     *
     *  $paramsを指定した場合はプリペアドステートメントとして
     *  実行する。プレースホルダはPEAR DB形式に対応する:
     *    ?  値をバインドする
     *    !  値をそのまま埋め込む(テーブル名等)
     *    &  値をバインドする(PEAR DBではファイル内容だが本実装では?と同じ)
     *  $paramsがnullの場合は従来通り完成済みSQLとして実行する
     *  (Ethna_AppObject/Ethna_AppSQL経由のクエリはこちら)。
     *
     *  @access public
     *  @param  string  $query  SQL文
     *  @param  array   $params プレースホルダに渡す値(null:なし)
     *  @return mixed   Ethna_DB_PDO_Result:結果オブジェクト Ethna_Error:エラー
     */
    function &query($query, $params = null)
    {
        return $this->_query($query, $params);
    }
    // }}}

    // {{{ getNextId
    /**
     *  直後のINSERTに使うIDを取得する
     *  (pgsqlのみ対応)
     *
     *  @access public
     *  @return mixed   int
     */
    function getNextId($table_name, $field_name)
    {
        if ($this->isValid() == false) {
            return null;
        } else if ($this->type == 'pgsql') {
            $seq_name = sprintf('%s_%s', $table_name, $field_name);
            $r = $this->_query(
                'SELECT nextval(?) AS next_id', array($seq_name));
            if (Ethna::isError($r)) {
                // PEAR DB::nextId()と同様、シーケンスが無ければ作成する
                $c = $this->_query(
                    'CREATE SEQUENCE ' . $this->quoteIdentifier($seq_name));
                if (Ethna::isError($c)) {
                    return null;
                }
                $r = $this->_query(
                    'SELECT nextval(?) AS next_id', array($seq_name));
                if (Ethna::isError($r)) {
                    return null;
                }
            }
            $row = $r->fetchRow(DB_FETCHMODE_ASSOC);
            return (int)$row['next_id'];
        }

        return null;
    }
    // }}}

    // {{{ getInsertId
    /**
     *  直前のINSERTによるIDを取得する
     *  (mysql, sqliteのみ対応。pgsqlはgetNextIdを使う)
     *
     *  @access public
     *  @return mixed   int:直近のINSERTにより生成されたID null:未サポート
     */
    function getInsertId()
    {
        if ($this->isValid() == false) {
            return null;
        } else if ($this->type == 'mysql' || $this->type == 'mysqli'
                   || $this->type == 'sqlite' || $this->type == 'sqlite3') {
            return (int)$this->db->lastInsertId();
        }

        return null;
    }
    // }}}

    // {{{ fetchRow
    /**
     *  結果オブジェクトから1行取得して整形して返す
     *
     *  @access public
     *  @return mixed   array/object:行データ null:行なし
     */
    function &fetchRow(&$res, $fetchmode = DB_FETCHMODE_DEFAULT, $rownum = null)
    {
        $row = $res->fetchRow($fetchmode, $rownum);
        if (is_array($row) === false) {
            return $row;
        }

        if ($this->type === 'sqlite' || $this->type === 'sqlite3') {
            // "table"."column" -> column
            foreach ($row as $k => $v) {
                if (!is_string($k)) {
                    continue;
                }
                unset($row[$k]);
                if (($f = strstr($k, '.')) !== false) {
                    $k = substr($f, 1);
                }
                if (strlen($k) >= 2 && $k[0] === '"' && $k[strlen($k)-1] === '"') {
                    $k = substr($k, 1, -1);
                }
                $row[$k] = $v;
            }
        }

        return $row;
    }
    // }}}

    // {{{ affectedRows
    /**
     *  直近のクエリによる更新行数を取得する
     *
     *  @access public
     *  @return int     更新行数
     */
    function affectedRows()
    {
        return $this->affected_rows;
    }
    // }}}

    // {{{ quoteIdentifier
    /**
     *  dbのtypeに応じて識別子をquoteする
     *  (配列の場合は各要素をquote)
     *
     *  @access protected
     *  @param  mixed   $identifier array or string
     */
    function quoteIdentifier($identifier)
    {
        if (is_array($identifier)) {
            foreach (array_keys($identifier) as $key) {
                $identifier[$key] = $this->quoteIdentifier($identifier[$key]);
            }
            return $identifier;
        }

        switch ($this->type) {
        case 'mysql':
        case 'mysqli':
            $ret = '`' . str_replace('`', '``', $identifier) . '`';
            break;
        case 'pgsql':
        case 'sqlite':
        case 'sqlite3':
        default:
            $ret = '"' . str_replace('"', '""', $identifier) . '"';
            break;
        }
        return $ret;
    }
    // }}}
    // }}}

    // {{{ Ethna_DB_PEAR互換の独自実装
    // {{{ sqlquery
    /**
     *  SQL文指定クエリを発行する
     *
     *  @access public
     *  @param  string  $sqlid      SQL-ID(+引数)
     *  @return mixed   Ethna_DB_PDO_Result:結果オブジェクト Ethna_Error:エラー
     */
    function &sqlquery($sqlid)
    {
        $args = func_get_args();
        array_shift($args);
        $query = $this->sql->get($sqlid, $args);

        return $this->_query($query);
    }
    // }}}

    // {{{ sql
    /**
     *  SQL文を取得する
     *
     *  @access public
     *  @param  string  $sqlid      SQL-ID
     *  @return string  SQL文
     */
    function sql($sqlid)
    {
        $args = func_get_args();
        array_shift($args);
        $query = $this->sql->get($sqlid, $args);

        return $query;
    }
    // }}}

    // {{{ lock
    /**
     *  テーブルをロックする(MySQL形式。pgsqlでは使えない)
     *
     *  @access public
     *  @param  mixed   ロック対象テーブル名
     *  @return mixed   Ethna_DB_PDO_Result:結果オブジェクト Ethna_Error:エラー
     */
    function lock($tables)
    {
        $this->message = null;

        $sql = "";
        foreach (to_array($tables) as $table) {
            if ($sql != "") {
                $sql .= ", ";
            }
            $sql .= "$table WRITE";
        }

        return $this->query("LOCK TABLES $sql");
    }
    // }}}

    // {{{ unlock
    /**
     *  テーブルのロックを解放する(MySQL形式。pgsqlでは使えない)
     *
     *  @access public
     *  @return mixed   Ethna_DB_PDO_Result:結果オブジェクト Ethna_Error:エラー
     */
    function unlock()
    {
        $this->message = null;
        return $this->query("UNLOCK TABLES");
    }
    // }}}

    // {{{ _query
    /**
     *  クエリを発行する
     *
     *  @access private
     *  @param  string  $query  SQL文
     *  @param  array   $params プレースホルダに渡す値(null:なし)
     *  @return mixed   Ethna_DB_PDO_Result:結果オブジェクト Ethna_Error:エラー
     */
    function &_query($query, $params = null)
    {
        $this->logger->log(LOG_DEBUG, "$query");

        $bind = array();
        if ($params !== null) {
            $query = $this->_convertPlaceholders($query, $params, $bind);
        }

        try {
            $stmt = $this->db->prepare($query);
            $stmt->execute($bind);
        } catch (PDOException $e) {
            $info = $e->errorInfo;
            $sqlstate = isset($info[0]) ? $info[0] : $e->getCode();
            $native = isset($info[1]) ? $info[1] : 0;
            // ユニーク制約違反(pgsql:23505, mysql/sqlite:23000)
            if ($sqlstate == '23505' || $sqlstate == '23000') {
                $error = Ethna::raiseNotice('ユニーク制約エラー SQL[%s]',
                    E_DB_DUPENT,
                    $query,
                    $native,
                    $e->getMessage());
            } else {
                $error = Ethna::raiseError('クエリエラー SQL[%s] CODE[%d] MESSAGE[%s]',
                    E_DB_QUERY,
                    $query,
                    $native,
                    $e->getMessage());
            }
            return $error;
        }

        $this->affected_rows = $stmt->rowCount();
        $result = new Ethna_DB_PDO_Result($stmt);
        return $result;
    }
    // }}}

    // {{{ _convertPlaceholders
    /**
     *  PEAR DB形式プレースホルダをPDO形式に変換する
     *  (?と&はバインド、!はそのまま埋め込む。
     *   文字列リテラル内の?/!/&は変換しない)
     *
     *  @access private
     *  @param  string  $query  SQL文
     *  @param  array   $params 値一覧
     *  @param  array   &$bind  バインド値の格納先
     *  @return string  変換後SQL文
     */
    function _convertPlaceholders($query, $params, &$bind)
    {
        $params = array_values(to_array($params));
        $bind = array();
        $out = '';
        $len = strlen($query);
        $in_quote = false;
        $idx = 0;

        for ($i = 0; $i < $len; $i++) {
            $c = $query[$i];
            if ($in_quote) {
                $out .= $c;
                if ($c === "'") {
                    if ($i + 1 < $len && $query[$i + 1] === "'") {
                        $out .= $query[++$i];
                    } else {
                        $in_quote = false;
                    }
                } else if ($c === '\\' && $i + 1 < $len) {
                    $out .= $query[++$i];
                }
                continue;
            }
            if ($c === "'") {
                $in_quote = true;
                $out .= $c;
            } else if (($c === '?' || $c === '!' || $c === '&')
                       && $idx < count($params)) {
                $value = $params[$idx++];
                if ($c === '!') {
                    $out .= $value;
                } else {
                    $out .= '?';
                    $bind[] = $value;
                }
            } else {
                $out .= $c;
            }
        }

        return $out;
    }
    // }}}

    // {{{ _parseDSN
    /**
     *  PEAR DB形式DSNを解析する(DB::parseDSNの必要部分のみ)
     *
     *  @access private
     *  @param  mixed   $dsn    DSN文字列または配列
     *  @return array   解析結果
     */
    function _parseDSN($dsn)
    {
        $info = array(
            'phptype'  => null,
            'username' => null,
            'password' => null,
            'hostspec' => null,
            'port'     => null,
            'database' => null,
            'options'  => array(),
        );
        if (is_array($dsn)) {
            return array_merge($info, $dsn);
        }

        // phptype://username:password@hostspec:port/database?options
        if (preg_match('#^(\w+)://#', $dsn, $m)) {
            $info['phptype'] = $m[1];
            $rest = substr($dsn, strlen($m[0]));
        } else {
            $rest = $dsn;
        }

        // options
        if (($pos = strpos($rest, '?')) !== false) {
            parse_str(substr($rest, $pos + 1), $info['options']);
            $rest = substr($rest, 0, $pos);
        }

        // username:password@
        if (($pos = strrpos($rest, '@')) !== false) {
            $auth = substr($rest, 0, $pos);
            $rest = substr($rest, $pos + 1);
            if (($cpos = strpos($auth, ':')) !== false) {
                $info['username'] = urldecode(substr($auth, 0, $cpos));
                $info['password'] = urldecode(substr($auth, $cpos + 1));
            } else {
                $info['username'] = urldecode($auth);
            }
        }

        // hostspec:port/database
        if (($pos = strpos($rest, '/')) !== false) {
            $host = substr($rest, 0, $pos);
            $info['database'] = urldecode(substr($rest, $pos + 1));
        } else {
            $host = $rest;
        }
        if ($host !== '') {
            if (($cpos = strrpos($host, ':')) !== false) {
                $info['hostspec'] = urldecode(substr($host, 0, $cpos));
                $info['port'] = substr($host, $cpos + 1);
            } else {
                $info['hostspec'] = urldecode($host);
            }
        }
        // sqlite:////path/to/file.db 形式の補正
        if (($info['phptype'] == 'sqlite' || $info['phptype'] == 'sqlite3')
            && $info['hostspec'] === null && $info['database'] !== null) {
            $info['database'] = '/' . $info['database'];
        }

        return $info;
    }
    // }}}

    // {{{ _buildPdoDSN
    /**
     *  解析済みDSNからPDO形式DSNを組み立てる
     *
     *  @access private
     *  @param  array   $info   _parseDSN()の返り値
     *  @return string  PDO形式DSN
     */
    function _buildPdoDSN($info)
    {
        switch ($info['phptype']) {
        case 'pgsql':
            $parts = array();
            if ($info['hostspec'] !== null) {
                $parts[] = 'host=' . $info['hostspec'];
            }
            if ($info['port'] !== null) {
                $parts[] = 'port=' . $info['port'];
            }
            if ($info['database'] !== null) {
                $parts[] = 'dbname=' . $info['database'];
            }
            return 'pgsql:' . implode(';', $parts);
        case 'mysql':
        case 'mysqli':
            $parts = array();
            if ($info['hostspec'] !== null) {
                $parts[] = 'host=' . $info['hostspec'];
            }
            if ($info['port'] !== null) {
                $parts[] = 'port=' . $info['port'];
            }
            if ($info['database'] !== null) {
                $parts[] = 'dbname=' . $info['database'];
            }
            return 'mysql:' . implode(';', $parts);
        case 'sqlite':
        case 'sqlite3':
            return 'sqlite:' . $info['database'];
        default:
            // 未知のタイプはそのままPDOドライバ名として扱う
            return $info['phptype'] . ':' . $info['database'];
        }
    }
    // }}}

    // {{{ _getMetaDataPgsql
    /**
     *  テーブル定義情報を取得する(pgsql)
     *
     *  @access private
     *  @param  string  $table  テーブル名
     *  @return mixed   array:メタデータ Ethna_Error:エラー
     */
    function _getMetaDataPgsql($table)
    {
        $sql = 'SELECT c.column_name AS name, c.data_type AS type, '
             . 'c.character_maximum_length AS char_len, '
             . 'c.numeric_precision AS num_len, '
             . 'c.is_nullable AS is_nullable, '
             . 'c.column_default AS col_default '
             . 'FROM information_schema.columns c '
             . 'WHERE c.table_name = ? '
             . 'ORDER BY c.ordinal_position';
        $r = $this->_query($sql, array($table));
        if (Ethna::isError($r)) {
            return $r;
        }

        // 主キー・ユニークキー
        $sql = 'SELECT kcu.column_name AS name, tc.constraint_type AS ctype '
             . 'FROM information_schema.table_constraints tc '
             . 'JOIN information_schema.key_column_usage kcu '
             . 'ON tc.constraint_name = kcu.constraint_name '
             . 'AND tc.table_name = kcu.table_name '
             . 'WHERE tc.table_name = ? '
             . "AND tc.constraint_type IN ('PRIMARY KEY', 'UNIQUE')";
        $kr = $this->_query($sql, array($table));
        $keys = array();
        if (!Ethna::isError($kr)) {
            while (($row = $kr->fetchRow(DB_FETCHMODE_ASSOC)) !== null) {
                $keys[$row['name']][] = $row['ctype'];
            }
        }

        $def = array();
        while (($row = $r->fetchRow(DB_FETCHMODE_ASSOC)) !== null) {
            $flags = array();
            if ($row['is_nullable'] == 'NO') {
                $flags[] = 'not_null';
            }
            if (isset($keys[$row['name']])) {
                foreach ($keys[$row['name']] as $ctype) {
                    if ($ctype == 'PRIMARY KEY') {
                        $flags[] = 'primary_key';
                    } else if ($ctype == 'UNIQUE') {
                        $flags[] = 'unique_key';
                    }
                }
            }
            if ($row['col_default'] !== null
                && strpos($row['col_default'], 'nextval') !== false) {
                $flags[] = 'sequence';
            }
            $len = $row['char_len'] !== null ? $row['char_len']
                 : $row['num_len'];
            $def[] = array(
                'table' => $table,
                'name'  => $row['name'],
                'type'  => strtolower($row['type']),
                'len'   => $len !== null ? (int)$len : null,
                'flags' => $flags,
            );
        }
        return $def;
    }
    // }}}

    // {{{ _getMetaDataSqlite
    /**
     *  テーブル定義情報を取得する(sqlite)
     *
     *  @access private
     *  @param  string  $table  テーブル名
     *  @return mixed   array:メタデータ Ethna_Error:エラー
     */
    function _getMetaDataSqlite($table)
    {
        $r = $this->_query(
            'PRAGMA table_info(' . $this->quoteIdentifier($table) . ')');
        if (Ethna::isError($r)) {
            return $r;
        }

        $def = array();
        while (($row = $r->fetchRow(DB_FETCHMODE_ASSOC)) !== null) {
            $flags = array();
            if ($row['notnull']) {
                $flags[] = 'not_null';
            }
            if ($row['pk']) {
                $flags[] = 'primary_key';
            }
            $type = strtolower($row['type']);
            $len = null;
            if (preg_match('/\((\d+)\)/', $type, $m)) {
                $len = (int)$m[1];
            }
            $def[] = array(
                'table' => $table,
                'name'  => $row['name'],
                'type'  => $type,
                'len'   => $len,
                'flags' => $flags,
            );
        }
        return $def;
    }
    // }}}

    // {{{ _getMetaDataMysql
    /**
     *  テーブル定義情報を取得する(mysql)
     *
     *  @access private
     *  @param  string  $table  テーブル名
     *  @return mixed   array:メタデータ Ethna_Error:エラー
     */
    function _getMetaDataMysql($table)
    {
        $r = $this->_query(
            'SHOW FULL COLUMNS FROM ' . $this->quoteIdentifier($table));
        if (Ethna::isError($r)) {
            return $r;
        }

        $def = array();
        while (($row = $r->fetchRow(DB_FETCHMODE_ASSOC)) !== null) {
            $flags = array();
            if ($row['Null'] == 'NO') {
                $flags[] = 'not_null';
            }
            if ($row['Key'] == 'PRI') {
                $flags[] = 'primary_key';
            } else if ($row['Key'] == 'UNI') {
                $flags[] = 'unique_key';
            } else if ($row['Key'] == 'MUL') {
                $flags[] = 'multiple_key';
            }
            if (strpos($row['Extra'], 'auto_increment') !== false) {
                $flags[] = 'sequence';
            }
            $type = strtolower($row['Type']);
            $len = null;
            if (preg_match('/\((\d+)\)/', $type, $m)) {
                $len = (int)$m[1];
            }
            $def[] = array(
                'table' => $table,
                'name'  => $row['Field'],
                'type'  => $type,
                'len'   => $len,
                'flags' => $flags,
            );
        }
        return $def;
    }
    // }}}
    // }}}
}
// }}}
?>
