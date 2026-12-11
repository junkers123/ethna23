<?php
// {{{ Ethna_Plugin_Validator_Mbegexp
/**
 *  マルチバイト対応正規表現によるバリデータプラグイン
 *
 *  @author     Yoshinari Takaoka <takaoka@beatcraft.com>
 *  @access     public
 *  @package    Ethna
 */
class Ethna_Plugin_Validator_Mbregexp extends Ethna_Plugin_Validator
{
    /** @var    bool    配列を受け取るかフラグ */
    var $accept_array = false;

    /**
     *  正規表現によるフォーム値のチェックを行う(マルチバイト対応）
     *
     *  @access public
     *  @param  string  $name       フォームの名前
     *  @param  mixed   $var        フォームの値
     *  @param  array   $params     プラグインのパラメータ
     */
    function &validate($name, $var, $params)
    {
        $true = true;
        $type = $this->getFormType($name);
        if (isset($params['mbregexp']) == false
            || $type == VAR_TYPE_FILE || $this->isEmpty($var, $type)) {
            return $true;
        }

        $encoding = (isset($params['encoding']))
                  ? $params['encoding']
                  : 'EUC-JP';
        // mb_ereg() is deprecated since PHP 7.3; use preg_match() instead.
        $pattern = $params['mbregexp'];
        $subject = $var;
        if (strcasecmp($encoding, 'UTF-8') !== 0) {
            $pattern = mb_convert_encoding($pattern, 'UTF-8', $encoding);
            $subject = mb_convert_encoding($subject, 'UTF-8', $encoding);
        }
        $delimiter = chr(1);
        if (@preg_match($delimiter . $pattern . $delimiter . 'u', $subject) !== 1) {
            if (isset($params['error'])) {
                $msg = $params['error'];
            } else {
                $msg = "{form}を正しく入力してください";
            }
            return Ethna::raiseNotice($msg, E_FORM_REGEXP);
        }

        return $true;
    }
}
// }}}
?>
