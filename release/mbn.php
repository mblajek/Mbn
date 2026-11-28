<?php /* Mbn v1.53.0 / 28.11.2026 | https://mbn.li | Copyright (c) 2016-2026 Mikołaj Błajek | https://mbn.li/LICENSE */
class MbnErr extends \Exception {
    /* Common error message object */
    private static $messages = [
       'invalid_argument' => 'invalid argument: %v%',
       'invalid_format' => 'invalid format: %v%',
       'limit_exceeded' => 'value exceeded %v% digits limit',
       'operations_limit' => 'calculation exceeded %v% operations limit',
       'calc' => [
          'undefined' => 'undefined: %v%',
          'unexpected' => 'unexpected: %v%'
       ],
       'cmp' => [
          'negative_diff' => 'negative maximal difference: %v%'
       ],
       'def' => [
          'undefined' => 'undefined constant: %v%',
          'already_set' => 'constant already set: %v% = %w%',
          'invalid_name' => 'invalid name for constant: %v%'
       ],
       'div' => [
          'zero_divisor' => 'division by zero'
       ],
       'extend' => [
          'invalid_precision' => 'invalid precision (non-negative integer): %v%',
          'invalid_separator' => 'invalid separator (dot, comma): %v%',
          'invalid_truncation' => 'invalid truncation (bool): %v%',
          'invalid_evaluating' => 'invalid evaluating (bool, null): %v%',
          'invalid_formatting' => 'invalid formatting (bool): %v%',
          'invalid_limit' => 'invalid digit limit (positive int): %v%',
          'invalid_operations' => 'invalid operations limit (positive int): %v%'
       ],
       'fact' => [
          'invalid_value' => 'factorial of invalid value (non-negative integer): %v%'
       ],
       'format' => ['_' => 'extend'],
       'pow' => [
          'unsupported_exponent' => 'only integer exponents supported: %v%'
       ],
       'reduce' => [
          'invalid_function' => 'invalid function name: %v%',
          'no_array' => 'no array given',
          'invalid_argument_count' => 'two arguments can be used only with two-argument functions',
          'different_lengths' => 'arrays have different lengths: %v%, %w%',
          'different_keys' => 'arrays have different keys: [%v%], [%w%]'
       ],
       'split' => [
          'invalid_part_count' => 'only positive integer number of parts supported: %v%',
          'zero_part_sum' => 'cannot split value when sum of parts is zero'
       ],
       'sqrt' => [
          'negative_value' => 'square root of negative value: %v%'
       ]
    ];

    public $errorKey;
    public $errorValues;
    private static $errTranslation = null;

    public static function translate($translation) {
        static::$errTranslation = $translation;
    }

    /**
     * Convert value to readable string
     * @param mixed $val value to stringify
     * @param bool $implodeArr implode array (first level) or replace contents with '..'
     * @return string
     */
    private static function valToMsgString($val, $implodeArr = true) {
        if ($val === null) {
            return 'null';
        }
        if (is_string($val)) {
            return '"' . $val . '"';
        }
        if (is_float($val) && is_nan($val)) {
            return 'NAN';
        }
        if (is_scalar($val)) {
            return is_bool($val) ? ($val ? 'true' : 'false') : (string)$val;
        }
        if (is_array($val)) {
            return '[' . ($implodeArr ? implode(',', array_map('MbnErr::valToMsgString', $val, [false])) : '..') . ']';
        }
        if (is_object($val) && method_exists($val, '__toString')) {
            return (string)$val;
        }
        return '(' . gettype($val) . (is_object($val) ? (' ' . get_class($val)) : '') . ')';
    }

    /**
     * @export
     * @constructor
     * @param string $key key error code
     * @param mixed $values incorrect value to message
     * @param bool $multi passing array with multiple values
     */
    public function __construct($key, $values = null, $multi = false) {
        $valArr = [];
        if (func_num_args() !== 1) {
            if (!is_array($values) || $multi !== true) {
                $values = ['v' => $values];
            }
            foreach ($values as $name => $val) {
                $val = static::valToMsgString($val);
                $valArr[$name] = ((strlen($val) > 20) ? (substr($val, 0, 18) . '..') : $val);
            }
        }
        $this->errorKey = 'mbn.' . $key;
        $this->errorValues = $valArr;

        $msg = null;
        $translation = static::$errTranslation;
        if (is_callable($translation)) {
            try {
                $msg = $translation($this->errorKey, $valArr);
            } catch (\Exception $e) {
            }
        }
        if (!is_string($msg)) {
            $keyArr = explode('.', $key);
            $keyArrLength = count($keyArr);
            $msg = 'Mbn';
            if ($keyArrLength > 1) {
                $msg .= '.' . $keyArr[0];
            }
            $subMessages = &static::$messages;
            foreach ($keyArr as $word) {
                $nextSubMessages = &$subMessages[$word];
                if (is_array($nextSubMessages) && isset($nextSubMessages['_'])) {
                    $nextSubMessages = &$subMessages[$nextSubMessages['_']];
                }
                $subMessages = &$nextSubMessages;
            }
            $msg .= ' error: ' . $subMessages;
        }
        foreach ($valArr as $name => &$val) {
            $msg = str_replace('%' . $name . '%', $val, $msg);
        }
        unset($val);
        parent::__construct($msg);
    }

}

class Mbn implements \JsonSerializable {
    //version of Mbn library
    protected static $MbnV = '1.53.0';
    //default precision
    protected static $MbnP = 2;
    //default separator
    protected static $MbnS = '.';
    //default truncation
    protected static $MbnT = false;
    //default evaluating
    protected static $MbnE = null;
    //default formatting
    protected static $MbnF = false;
    //default digit limit
    protected static $MbnL = 1000;
    //default operations limit
    protected static $MbnO = 1000000;
    private $d = [];
    private $s = 1;
    //operation counter, common for all classes
    private static $oc = 0;
    //empty objects, source for clone, by class name
    private static $mbnM = [];

    /**
     * fill options with default parameters and check
     * @param array $opt params by reference
     * @param int $MbnDP default precision
     * @param string $MbnDS default separator
     * @param boolean $MbnDT default truncation
     * @param boolean|null $MbnDE default evaluating
     * @param boolean $MbnDF default formatting
     * @param int $MbnDL default digit limit
     * @param int $MbnDO default operations limit
     * @param string $fname name of function for exception
     * @return array checked ad filled class options
     * @throws MbnErr invalid options
     */
    private static function prepareOpt($opt, $MbnDP, $MbnDS, $MbnDT, $MbnDE, $MbnDF, $MbnDL, $MbnDO, $fname) {
        $MbnP = $MbnDP;
        $MbnS = $MbnDS;
        $MbnT = $MbnDT;
        $MbnE = $MbnDE;
        $MbnF = $MbnDF;
        $MbnL = $MbnDL;
        $MbnO = $MbnDO;
        if (array_key_exists('MbnP', $opt)) {
            $MbnP = $opt['MbnP'];
            if (!(is_int($MbnP) || is_float($MbnP)) || $MbnP < 0 || is_infinite($MbnP) || (float)(int)$MbnP !== (float)$MbnP) {
                throw new MbnErr($fname . 'invalid_precision', $MbnP);
            }
        }
        if (array_key_exists('MbnS', $opt)) {
            $MbnS = $opt['MbnS'];
            if ($MbnS !== '.' && $MbnS !== ',') {
                throw new MbnErr($fname . 'invalid_separator', $MbnS);
            }
        }
        if (array_key_exists('MbnT', $opt)) {
            $MbnT = $opt['MbnT'];
            if ($MbnT !== true && $MbnT !== false) {
                throw new MbnErr($fname . 'invalid_truncation', $MbnT);
            }
        }
        if (array_key_exists('MbnE', $opt)) {
            $MbnE = $opt['MbnE'];
            if ($MbnE !== true && $MbnE !== false && $MbnE !== null) {
                throw new MbnErr($fname . 'invalid_evaluating', $MbnE);
            }
        }
        if (array_key_exists('MbnF', $opt)) {
            $MbnF = $opt['MbnF'];
            if ($MbnF !== true && $MbnF !== false) {
                throw new MbnErr($fname . 'invalid_formatting', $MbnF);
            }
        }
        if (array_key_exists('MbnL', $opt)) {
            $MbnL = $opt['MbnL'];
            if (!(is_int($MbnL) || is_float($MbnL)) || $MbnL <= 0 || is_infinite($MbnL) || (float)(int)$MbnL !== (float)$MbnL) {
                throw new MbnErr($fname . 'invalid_limit', $MbnL);
            }
        }
        if (array_key_exists('MbnO', $opt)) {
            $MbnO = $opt['MbnO'];
            if (!(is_int($MbnO) || is_float($MbnO)) || $MbnO <= 0 || is_infinite($MbnO) || (float)(int)$MbnO !== (float)$MbnO) {
                throw new MbnErr($fname . 'invalid_operations', $MbnO);
            }
        }
        return ['MbnV' => static::$MbnV, 'MbnP' => $MbnP, 'MbnS' => $MbnS, 'MbnT' => $MbnT, 'MbnE' => $MbnE, 'MbnF' => $MbnF, 'MbnL' => $MbnL, 'MbnO' => $MbnO];
    }


    /**
     * Private function, counts operations, throws exception when limit is exceeded
     * @param int $n number of operations, default 1
     * @throws MbnErr exceeded MbnO operations limit
     */
    private static function oi($n = 1) {
        self::$oc += $n ?: 1;
        if (self::$oc > static::$MbnO) {
            throw new MbnErr('operations_limit', static::$MbnO);
        }
    }

    /**
     * Private function, carries digits bigger than 9, and removes leading zeros
     * @throws MbnErr exceeded MbnL digits limit, exceeded MbnO operations limit
     */
    private static function mbnCarry($a) {
        $ad = &$a->d;
        $adlm1 = count($ad) - 1;
        $i = $adlm1;
        static::oi(2 * $adlm1);
        while ($i >= 0) {
            $adi = $ad[$i];
            while ($adi < 0) {
                $adi += 10;
                $ad[$i - 1]--;
            }
            $adid = $adi % 10;
            $adic = ($adi - $adid) / 10;
            $ad[$i] = $adid;
            if ($adic !== 0) {
                if ($i !== 0) {
                    $ad[--$i] += $adic;
                } else {
                    array_unshift($ad, $adic);
                    $adlm1++;
                }
            } else {
                $i--;
            }
        }
        while ($adlm1 > static::$MbnP && $ad[0] === 0) {
            array_shift($ad);
            $adlm1--;
        }
        while ($adlm1 < static::$MbnP) {
            array_unshift($ad, 0);
            $adlm1++;
        }
        if ($adlm1 === static::$MbnP) {
            for ($i = 0; $i <= $adlm1 && $ad[$i] === 0; $i++) {
            }
            $a->s *= ($i <= $adlm1) ? 1 : 0;
        } elseif ($adlm1 - static::$MbnP > static::$MbnL) {
            throw new MbnErr('limit_exceeded', static::$MbnL);
        }

    }

    /**
     * Private function, if m is true, sets value to b and return value, otherwise returns b
     * @param Mbn $b
     * @param boolean $m
     * @return Mbn
     */
    private static function mbnSetReturn($a, $b, $m) {
        if ($m === true) {
            $a->d = &$b->d;
            $a->s = $b->s;
            return $a;
        }
        return $b;
    }

    /**
     * Private function, removes last digit and rounds next-to-last depending on it
     * @throws MbnErr exceeded MbnL digits limit
     */
    private static function mbnRoundLast($a) {
        $ad = &$a->d;
        $adl = count($ad);
        if ($adl < 2) {
            array_unshift($ad, 0);
            $adl++;
        }
        if (array_pop($ad) >= 5) {
            $ad[$adl - 2]++;
        }
        static::mbnCarry($a);
    }

    /**
     * Private function, sets value from string
     * @param string $ns String or formula
     * @param array|boolean|null $v Variables, default null
     * @throws MbnErr invalid format, calc error
     */
    private static function fromString($a, $ns, $v = null) {
        $np = [];
        preg_match('/^\\s*(=)?[\\s=]*([-+])?\\s*((?:[\\s\\S]*\\S)?)/', $ns, $np);
        $n = $np[3];
        if ($np[2] === '-') {
            $a->s = -1;
        }
        $ln = strpos($n, '.');
        if ($ln === false) {
            $ln = strpos($n, ',');
        }
        $nl = strlen($n);
        $al = $nl;
        if ($ln === false) {
            $ln = $nl;
        } else {
            $al = $ln + 1;
        }
        $l = max($al + static::$MbnP, $nl);
        $cs = 0;
        for ($i = 0; $i <= $l; $i++) {
            $c = ($i < $nl) ? (ord($n[$i]) - 48) : 0;
            if ($c >= 0 && $c <= 9) {
                if ($i <= $al + static::$MbnP) {
                    $a->d[] = $c;
                }
            } elseif (!(($i === $ln && $nl !== 1) || ($c === -16 && $i > $cs && ($i + 1) < $ln))) {
                if ($v === true || is_array($v) || ($v !== false && (static::$MbnE === true || (static::$MbnE === null && $np[1] === '=')))) {
                    static::mbnSet($a, static::mbnCalc($ns, $v, null));
                    return;
                }
                throw new MbnErr('invalid_format', $ns);
            } else if ($c === -16) {
                $cs = $i + 1;
            }
        }
        static::mbnRoundLast($a);
    }

    /**
     * Private function, sets value from number
     * @param int $ni
     * @throws MbnErr exceeded MbnO operations limit
     */
    private static function mbnFromInt($a, $ni) {
        if ($ni > 0) {
            $ni = -$ni;
        } else {
            $a->s = ($ni < 0) ? -1 : 0;
        }
        do {
            $c = -($ni % 10);
            $ni = ($ni + $c) / 10;
            array_unshift($a->d, $c);
        } while ($ni !== 0);
        for ($n = 0; $n < static::$MbnP; $n++) {
            $a->d[] = 0;
        }
        static::oi(count($a->d));
    }

    /**
     * Private function, sets value from number
     * @param float $nn
     * @throws MbnErr infinite value
     */
    private static function mbnFromNumber($a, $nn) {
        if (!is_finite($nn)) {
            if (is_nan($nn)) {
                throw new MbnErr('invalid_argument', $nn);
            }
            throw new MbnErr('limit_exceeded', static::$MbnL);
        }
        if ($nn < 0) {
            $nn = -$nn;
            $a->s = -1;
        }
        $ni = floor($nn);
        $nf = $nn - $ni;
        do {
            $c = round(fmod($ni, 10));
            $ni = round(($ni - $c) / 10);
            array_unshift($a->d, (int)$c);
        } while ($ni > 0);
        for ($n = 0; $n <= static::$MbnP; $n++) {
            $nf *= 10;
            $c = min((int)$nf, 9);
            $a->d[] = $c;
            $nf -= $c;
        }
        static::mbnRoundLast($a);
    }

    /**
     * Private function, returns string value
     * @param int $p target precision
     * @param string $s target separator
     * @param boolean $t truncation
     * @param boolean $f formatting
     * @return string
     */
    private static function mbnToString($a, $p, $s, $t = false, $f = false) {
        $v = $a;
        $li = count($a->d) - static::$MbnP;
        if ($p < static::$MbnP) {
            $b = static::mbnNew($a);
            $bl = count($b->d);
            if ($p < static::$MbnP - 1) {
                $b->d = array_slice($b->d, 0, $bl - static::$MbnP + $p + 1);
            }
            static::mbnRoundLast($b);
            while (count($b->d) - $p > 1 && $b->d[0] === 0) {
                array_shift($b->d);
            }
            $li = count($b->d) - $p;
            $v = $b;
        }
        $di = array_slice($v->d, 0, $li);
        if ($f) {
            $dl = count($di);
            for ($i = 0; 3 * $i < $dl - 3; $i++) {
                array_splice($di, -3 - 4 * $i, 0, ' ');
            }
        }
        $df = array_slice($v->d, $li);
        if ($p > static::$MbnP && !$t) {
            for ($i = 0; $i < $p - static::$MbnP; $i++) {
                $df[] = 0;
            }
        }
        if ($t) {
            for ($i = count($df) - 1; $i >= 0; $i--) {
                if ($df[$i] !== 0) {
                    break;
                }
            }
            $df = array_slice($df, 0, $i + 1);
        }
        $r = (($a->s < 0) ? '-' : '') . implode('', $di);
        if (!empty($df)) {
            $r .= $s . implode('', $df);
        }
        return $r;
    }

    /**
     * Constructor of Mbn object
     * @export
     * @constructor
     * @param mixed $n Value, default 0
     * @param array|boolean $v Array with vars for evaluation, default null
     * @throws MbnErr invalid argument, invalid format, calc error
     * @throws MbnErr exceeded MbnO operations limit
     */
    public function __construct($n = 0, $v = null) {
        self::$oc = 0;
        static::mbnInit($this, $n, $v);
    }

    /**
     * Private function, empty object of called class, source for clone
     * @return Mbn
     */
    private static function mbnM() {
        $k = get_called_class();
        if (!isset(self::$mbnM[$k])) {
            $oc = self::$oc;
            $m = new static();
            self::$oc = $oc;
            $m->d = [];
            $m->s = 1;
            self::$mbnM[$k] = $m;
        }
        return self::$mbnM[$k];
    }

    /**
     * Private function, creates object without calling public constructor,
     * so operation counter is not reset
     * @param mixed $n Value, default 0
     * @param array|boolean $v Array with vars for evaluation, default null
     * @return Mbn
     * @throws MbnErr invalid argument, invalid format, calc error
     * @throws MbnErr exceeded MbnO operations limit
     */
    private static function mbnNew($n = 0, $v = null) {
        $r = clone static::mbnM();
        if ($n instanceof static && $n::$MbnP === static::$MbnP) {
            //shortcut for copying, clone of $n is not used, it could share referenced digits
            $r->d = $n->d;
            $r->s = $n->s;
            static::oi(static::$MbnP);
            static::oi(count($r->d));
            return $r;
        }
        static::mbnInit($r, $n, $v);
        return $r;
    }

    /**
     * Private function, sets value of new object
     * @param mixed $n Value
     * @param array|boolean $v Array with vars for evaluation
     * @throws MbnErr invalid argument, invalid format, calc error
     * @throws MbnErr exceeded MbnO operations limit
     */
    private static function mbnInit($a, $n, $v) {
        static::oi(static::$MbnP);
        if (is_int($n)) {
            static::mbnFromInt($a, $n);
        } elseif (is_float($n)) {
            static::mbnFromNumber($a, $n);
        } elseif (is_string($n) || (is_object($n) && method_exists($n, '__toString'))) {
            if ($n instanceof static && $n::$MbnP === static::$MbnP) {
                static::mbnSet($a, $n);
                return;
            }
            static::fromString($a, (string)$n, $v);
        } elseif (is_bool($n) || $n === null) {
            static::mbnFromNumber($a, (int)$n);
        } else {
            throw new MbnErr('invalid_argument', $n);
        }
    }

    /**
     * Returns properties of Mbn class
     * @return array properties
     * @throws MbnErr invalid options
     */
    public static function prop() {
        return static::prepareOpt(['MbnV' => static::$MbnV, 'MbnP' => static::$MbnP, 'MbnS' => static::$MbnS, 'MbnT' => static::$MbnT,
           'MbnE' => static::$MbnE, 'MbnF' => static::$MbnF, 'MbnL' => static::$MbnL, 'MbnO' => static::$MbnO], 0, 0, 0, 0, 0, 0, 0, 'extend.');
    }

    /**
     * Sets value from b
     * @param mixed $b
     * @return Mbn
     * @throws MbnErr invalid argument format
     */
    public function set($b) {
        self::$oc = 0;
        return static::mbnSet($this, $b);
    }

    private static function mbnSet($a, $b) {
        if (!($b instanceof static && $b::$MbnP === static::$MbnP)) {
            static::mbnSetReturn($a, static::mbnNew($b), true);
        } else {
            $a->d = $b->d;
            $a->s = $b->s;
            static::oi(count($a->d));
        }
        return $a;
    }

    /**
     * Returns string value
     * @return string
     */
    public function toString() {
        self::$oc = 0;
        return static::mbnToString($this, static::$MbnP, static::$MbnS, static::$MbnT, static::$MbnF);
    }

    /**
     * Returns reformatted string value
     * @param bool|array $opt thousand grouping or object with params, default true
     * @return string
     * @throws MbnErr invalid options
     */
    public function format($opt = true) {
        self::$oc = 0;
        if (!is_array($opt)) {
            $opt = ['MbnF' => $opt];
        }
        $opt = static::prepareOpt($opt, static::$MbnP, static::$MbnS, static::$MbnT, static::$MbnE, static::$MbnF, static::$MbnL, static::$MbnO, 'format.');
        return static::mbnToString($this, $opt['MbnP'], $opt['MbnS'], $opt['MbnT'], $opt['MbnF']);
    }

    /**
     * Returns string value
     * @return string
     */
    public function __toString() {
        return static::mbnToString($this, static::$MbnP, static::$MbnS, static::$MbnT, static::$MbnF);
    }

    /**
     * Returns string value, used by json_encode
     * @return string
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize() {
        return static::mbnToString($this, static::$MbnP, static::$MbnS, static::$MbnT, static::$MbnF);
    }

    /**
     * Returns int value for MbnP = 0, otherwise float value
     * @return int|float
     */
    public function toNumber() {
        self::$oc = 0;
        return static::mbnToNumber($this);
    }

    private static function mbnToNumber($a) {
        $v = static::mbnToString($a, static::$MbnP, '.');
        return (static::$MbnP === 0) ? (int)$v : (float)$v;
    }

    /**
     * Compare value with b, a.cmp(b)<=0 means a<=b
     * @param mixed $b
     * @param mixed $d Maximum difference treated as equality, default 0
     * @return int 1 if value > b, -1 if value < b, otherwise 0
     * @throws MbnErr negative maximal difference
     * @throws MbnErr invalid argument format
     */
    public function cmp($b, $d = 0) {
        self::$oc = 0;
        return static::mbnCmp($this, $b, $d);
    }

    private static function mbnCmp($a, $b, $d = 0) {
        if ($d !== 0) {
            $dm = static::mbnNew($d);
        }
        if (!($b instanceof static && $b::$MbnP === static::$MbnP)) {
            $b = static::mbnNew($b);
        }
        if ($d === 0 || $dm->s === 0) {
            if ($a->s !== $b->s) {
                return ($a->s > $b->s) ? 1 : -1;
            }
            if ($a->s === 0) {
                return 0;
            }
            $bl = count($b->d);
            $ld = count($a->d) - $bl;
            if ($ld !== 0) {
                return ($ld > 0) ? $a->s : -$a->s;
            }
            static::oi($bl);
            for ($i = 0; $i < $bl; $i++) {
                if ($a->d[$i] !== $b->d[$i]) {
                    return ($a->d[$i] > $b->d[$i]) ? $a->s : -$a->s;
                }
            }
            return 0;
        }
        if ($dm->s === -1) {
            throw new MbnErr('cmp.negative_diff', $dm);
        }
        if (static::mbnCmp(static::mbnAbs(static::mbnSub($a, $b)), $dm) <= 0) {
            return 0;
        }
        return static::mbnCmp($a, $b);
    }

    /**
     * Add b to value
     * @param mixed $b
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     * @throws MbnErr invalid argument format
     */
    public function add($b, $m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnAdd($this, $b), $m);
    }

    private static function mbnAdd($a, $b) {
        if (!($b instanceof static && $b::$MbnP === static::$MbnP)) {
            $b = static::mbnNew($b);
        }
        $r = static::mbnNew($b);
        if ($a->s !== 0) {
            if ($b->s === 0) {
                static::mbnSet($r, $a);
            } else if ($b->s === $a->s) {
                $ld = count($a->d) - count($b->d);
                if ($ld < 0) {
                    $b = $a;
                    $ld = -$ld;
                } else {
                    static::mbnSet($r, $a);
                }
                foreach ($r->d as $i => &$di) {
                    if ($i >= $ld) {
                        $di += $b->d[$i - $ld];
                    }
                }
                unset($di);
                static::mbnCarry($r);
            } else {
                $r->s = -$r->s;
                $r = static::mbnSub($r, $a);
                $r->s = -$r->s;
            }
        }
        return $r;
    }

    /**
     * Subtract b from value
     * @param mixed $b
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     * @throws MbnErr invalid argument format
     */
    public function sub($b, $m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnSub($this, $b), $m);
    }

    private static function mbnSub($a, $b) {
        if (!($b instanceof static && $b::$MbnP === static::$MbnP)) {
            $b = static::mbnNew($b);
        }
        $r = static::mbnNew($b);
        if ($a->s === 0) {
            $r->s = -$r->s;
        } else if ($b->s === 0) {
            static::mbnSet($r, $a);
        } else if ($b->s === $a->s) {
            $ld = count($a->d) - count($b->d);
            $cmp = static::mbnCmp($a, $b) * $a->s;
            if ($cmp === 0) {
                $r = static::mbnNew(0);
            } else {
                if ($cmp === -1) {
                    $b = $a;
                    $ld = -$ld;
                } else {
                    static::mbnSet($r, $a);
                }
                foreach ($r->d as $i => &$di) {
                    if ($i >= $ld) {
                        $di -= $b->d[$i - $ld];
                    }
                }
                unset($di);
                $r->s = $cmp * $a->s;
                static::mbnCarry($r);
            }
        } else {
            $r->s = -$r->s;
            $r = static::mbnAdd($r, $a);
        }
        return $r;
    }

    /**
     * Multiple value by b
     * @param mixed $b
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     * @throws MbnErr invalid argument format
     */
    public function mul($b, $m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnMul($this, $b), $m);
    }

    private static function mbnMul($a, $b) {
        if (!($b instanceof static && $b::$MbnP === static::$MbnP)) {
            $b = static::mbnNew($b);
        }
        $r = static::mbnNew($b);
        $r->d = [];
        static::oi(count($a->d) * count($b->d));
        foreach ($a->d as $i => $tdi) {
            foreach ($b->d as $j => $bdi) {
                $ipj = $i + $j;
                $r->d[$ipj] = $tdi * $bdi + (isset($r->d[$ipj]) ? $r->d[$ipj] : 0);
            }
        }
        $r->s = $a->s * $b->s;
        static::mbnCarry($r);
        if (static::$MbnP >= 1) {
            if (static::$MbnP > 1) {
                $r->d = array_slice($r->d, 0, 1 - static::$MbnP);
            }
            static::mbnRoundLast($r);
        }
        return $r;
    }

    /**
     * Divide value by b
     * @param mixed $b
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     * @throws MbnErr division by zero
     * @throws MbnErr invalid argument format
     */
    public function div($b, $m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnDiv($this, $b), $m);
    }

    private static function mbnDiv($a, $b) {
        if (!($b instanceof static && $b::$MbnP === static::$MbnP)) {
            $b = static::mbnNew($b);
        }
        if ($b->s === 0) {
            throw new MbnErr('div.zero_divisor');
        }
        if ($a->s === 0) {
            return static::mbnNew($a);
        }
        $x = $a->d;
        $y = $b->d;
        $p = 0;
        $ra = [0];
        while ($y[0] === 0) {
            array_shift($y);
        }
        while ($x[0] === 0) {
            array_shift($x);
        }
        $mp = static::$MbnP + 1;
        while (count($y) < count($x)) {
            $y[] = 0;
            $mp++;
        }
        do {
            while ($x[($xl = count($x)) - 1] + $y[($yl = count($y)) - 1] === 0) {
                array_pop($x);
                array_pop($y);
            }
            $xge = $xl >= $yl;
            if ($xl === $yl) {
                static::oi($xl);
                for ($i = 0; $i < $xl; $i++) {
                    if ($x[$i] !== $y[$i]) {
                        $xge = $x[$i] > $y[$i];
                        break;
                    }
                }
            }
            if ($xge) {
                $ra[$p] = 1 + (isset($ra[$p]) ? $ra[$p] : 0);
                $ld = $xl - $yl;
                static::oi($yl);
                for ($i = $yl - 1; $i >= 0; $i--) {
                    if ($x[$i + $ld] < $y[$i]) {
                        $x[$i + $ld - 1]--;
                        $x[$i + $ld] += 10 - $y[$i];
                    } else {
                        $x[$i + $ld] -= $y[$i];
                    }
                }
            } else {
                $x[] = 0;
                $p++;
                $ra[$p] = 0;
            }
            while (isset($x[0]) && $x[0] === 0) {
                array_shift($x);
            }
        } while (count($x) !== 0 && $p <= $mp);
        while ($p <= $mp) {
            $ra[++$p] = 0;
        }
        array_pop($ra);
        $r = static::mbnNew($b);
        $r->s *= $a->s;
        $r->d = $ra;
        static::mbnRoundLast($r);
        return $r;
    }

    /**
     * Modulo, remainder of division value by b, keep sign of value
     * @param mixed $b
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     * @throws MbnErr division by zero
     * @throws MbnErr invalid argument format
     */
    public function mod($b, $m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnMod($this, $b), $m);
    }

    private static function mbnMod($a, $b) {
        $ba = ($b instanceof static && $b::$MbnP === static::$MbnP) ? static::mbnAbs($b) : static::mbnAbs(static::mbnNew($b));
        $r = static::mbnSub($a, static::mbnMul(static::mbnIntp(static::mbnDiv($a, $ba)), $ba));
        if (($r->s * $a->s) === -1) {
            $r = static::mbnSub($ba, static::mbnAbs($r));
            $r->s = $a->s;
        }
        return $r;
    }

    /**
     * Split value to array of values, with same ratios as in given array, or to given number of parts, default 2
     * @param array|mixed $ar Ratios array or number of parts, default 2
     * @return Mbn[]
     * @throws MbnErr negative ratio, non-positive or not integer number of parts
     * @throws MbnErr invalid argument format
     */
    public function split($ar = 2) {
        self::$oc = 0;
        $arr = [];
        if (!is_array($ar)) {
            $mbn1 = static::mbnNew(1);
            $asum = static::mbnNew($ar);
            if (!static::mbnIsInt($asum)) {
                throw new MbnErr('split.invalid_part_count', $ar);
            }
            $n = (int)static::mbnToNumber($asum);
            for ($i = 0; $i < $n; $i++) {
                $arr[] = [$i, $mbn1];
            }
            $brr = $arr;
        } else {
            $mulp = static::mbnPow(static::mbnNew(10), static::$MbnP);
            $asum = static::mbnNew(0);
            $n = count($ar);
            $sgns = [false, false, false];
            foreach ($ar as $k => &$v) {
                $ai = static::mbnMul(static::mbnNew($v), $mulp);
                $sgns[$ai->s + 1] = true;
                $asum = static::mbnAdd($asum, $ai);
                $arr[$k] = [$k, $ai];
            }
            unset($v);
            $brr = $arr;
            if ($sgns[0] && $sgns[2]) {
                usort($arr, function ($a, $b) use ($asum) {
                    return $asum->s * static::mbnCmp($a[1], $b[1]);
                });
            }
        }
        if ($n <= 0) {
            throw new MbnErr('split.invalid_part_count', $n);
        }
        if ($asum->s === 0) {
            throw new MbnErr('split.zero_part_sum');
        }
        $a = static::mbnNew($this);
        foreach ($arr as $va) {
            list($idx, $v) = $va;
            if ($v->s === 0) {
                $brr[$idx] = $v;
            } else {
                $b = static::mbnDiv(static::mbnMul($a, $v), $asum);
                $asum = static::mbnSub($asum, $v);
                $a = static::mbnSub($a, $b);
                $brr[$idx] = $b;
            }
        }
        return $brr;
    }

    /**
     * Returns if the number is integer
     * @return boolean
     * @throws MbnErr exceeded MbnO operations limit
     */
    public function isInt() {
        self::$oc = 0;
        return static::mbnIsInt($this);
    }

    private static function mbnIsInt($a) {
        static::oi(static::$MbnP);
        $ct = count($a->d);
        for ($l = $ct - static::$MbnP; $l < $ct; $l++) {
            if ($a->d[$l] !== 0) {
                return false;
            }
        }
        return true;
    }

    /**
     * Returns greatest integer value not greater than number
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     */
    public function floor($m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnFloor($this), $m);
    }

    private static function mbnFloor($a) {
        $r = static::mbnNew($a);
        if (static::$MbnP !== 0) {
            $ds = 0;
            $ct = count($r->d);
            for ($l = $ct - static::$MbnP; $l < $ct; $l++) {
                $ds += $r->d[$l];
                $r->d[$l] = 0;
            }
            if ($r->s === -1 && $ds > 0) {
                $r->d[$ct - static::$MbnP - 1]++;
            }
            static::mbnCarry($r);
        }
        return $r;
    }

    /**
     * Rounds number to the closest integer value (half-up/away-from-zero)
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     */
    public function round($m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnRound($this), $m);
    }

    private static function mbnRound($a) {
        $r = static::mbnNew($a);
        if (static::$MbnP !== 0) {
            $ct = count($r->d);
            $l = $ct - static::$MbnP;
            $r->d[$l - 1] += ($r->d[$l] >= 5) ? 1 : 0;
            while ($l < $ct) {
                $r->d[$l++] = 0;
            }
            static::mbnCarry($r);
        }
        return $r;
    }

    /**
     * Returns absolute value
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     */
    public function abs($m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnAbs($this), $m);
    }

    private static function mbnAbs($a) {
        $r = static::mbnNew($a);
        $r->s *= $r->s;
        return $r;
    }

    /**
     * Returns additive inverse of value
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     */
    public function inva($m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnInva($this), $m);
    }

    private static function mbnInva($a) {
        $r = static::mbnNew($a);
        $r->s = -$r->s;
        return $r;
    }

    /**
     * Returns multiplicative inverse of value
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     * @throws MbnErr division by zero
     */
    public function invm($m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnInvm($this), $m);
    }

    private static function mbnInvm($a) {
        $r = static::mbnDiv(static::mbnNew(1), $a);
        return $r;
    }

    /**
     * Returns lowest integer value not lower than number
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     */
    public function ceil($m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnCeil($this), $m);
    }

    private static function mbnCeil($a) {
        return static::mbnInva(static::mbnFloor(static::mbnInva($a)));
    }

    /**
     * Returns integer part of number
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     */
    public function intp($m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnIntp($this), $m);
    }

    private static function mbnIntp($a) {
        return ($a->s >= 0) ? static::mbnFloor($a) : static::mbnCeil($a);
    }

    /**
     * Returns if value equals b
     * @param mixed $b
     * @param mixed $d Maximum difference treated as equality, default 0
     * @return boolean
     * @throws MbnErr negative maximal difference
     * @throws MbnErr invalid argument format
     */
    public function eq($b, $d = 0) {
        self::$oc = 0;
        return static::mbnCmp($this, $b, $d) === 0;
    }

    /**
     * Returns minimum from value and b
     * @param mixed $b
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     * @throws MbnErr invalid argument format
     */
    public function min($b, $m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnMin($this, $b), $m);
    }

    private static function mbnMin($a, $b) {
        return static::mbnNew((static::mbnCmp($a, $b) <= 0) ? $a : $b);
    }

    /**
     * Returns maximum from value and b
     * @param mixed $b
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     * @throws MbnErr invalid argument format
     */
    public function max($b, $m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnMax($this, $b), $m);
    }

    private static function mbnMax($a, $b) {
        return static::mbnNew((static::mbnCmp($a, $b) >= 0) ? $a : $b);
    }

    /**
     * Returns square root of value
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     * @throws MbnErr square root of negative number
     */
    public function sqrt($m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnSqrt($this), $m);
    }

    private static function mbnSqrt($a) {
        $t = static::mbnMul($a, 100);
        $r = static::mbnNew($t);

        if ($r->s === -1) {
            throw new MbnErr('sqrt.negative_value', $a);
        }
        if ($r->s === 1) {
            $mbn2 = static::mbnNew(2);
            $cmp = 0;
            $cnt = 0;
            do {
                $lastR = $r;
                $lastCmp = $cmp;
                $r = static::mbnDiv(static::mbnAdd($r, static::mbnDiv($t, $r)), $mbn2);
                $cmp = static::mbnCmp($lastR, $r);
                $cnt += ($cmp * $lastCmp === -1) ? 1 : 0;
            } while ($cmp === 1 || ($cmp === -1 && $cnt < 4));
            static::mbnRoundLast($r);
        }
        return $r;
    }

    /**
     * Returns sign from value, 1 - positive, -1 - negative, otherwise 0
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     */
    public function sgn($m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnSgn($this), $m);
    }

    private static function mbnSgn($a) {
        return static::mbnNew($a->s);
    }

    /**
     * Returns value to the power of b, b must be integer
     * @param mixed $b
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     * @throws MbnErr not integer exponent
     * @throws MbnErr invalid argument format
     */
    public function pow($b, $m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnPow($this, $b), $m);
    }

    private static function mbnPow($a, $b) {
        $n = static::mbnNew($b);
        if (!static::mbnIsInt($n)) {
            throw new MbnErr('pow.unsupported_exponent', $n);
        }
        $ns = $n->s;
        $n->s *= $n->s;
        $ni = (int)static::mbnToNumber($n);
        $mbn1 = static::mbnNew(1);
        $rx = static::mbnNew($a);
        if ($ns === -1 && static::mbnCmp(static::mbnAbs($a), $mbn1) === -1) {
            $rx = static::mbnInvm($rx);
            $ns = -$ns;
        }
        $dd = 0;
        $cdd = 0;
        $r = static::mbnNew($mbn1);
        while (!static::mbnIsInt($rx)) {
            $rx->d[] = 0;
            static::mbnCarry($rx);
            $dd++;
        }
        while (true) {
            if ($ni % 2 === 1) {
                $r = static::mbnMul($r, $rx);
                $cdd += $dd;
            }
            $ni = (int)($ni / 2);
            if ($ni === 0) {
                break;
            }
            $rx = static::mbnMul($rx, $rx);
            $dd *= 2;
        }
        if ($cdd >= 1) {
            if ($cdd > 1) {
                $r->d = array_slice($r->d, 0, 1 - $cdd);
            }
            static::mbnRoundLast($r);
        }
        if ($ns === -1) {
            $r = static::mbnInvm($r);
        }
        return $r;
    }

    /**
     * Returns factorial, value must be non-negative integer
     * @param boolean= m Modify original variable, default false
     * @return Mbn
     * @throws {MbnErr} value is not non-negative integer
     */
    public function fact($m = false) {
        self::$oc = 0;
        return static::mbnSetReturn($this, static::mbnFact($this), $m);
    }

    private static function mbnFact($a) {
        if (!static::mbnIsInt($a) || static::mbnCmp($a, 0) === -1) {
            throw new MbnErr('fact.invalid_value', $a);
        }
        $n = static::mbnSub($a, 1);
        $r = static::mbnMax($a, 1);
        while ($n->s === 1) {
            $r = static::mbnMul($r, $n);
            $n = static::mbnSub($n, 1);
        }
        return $r;
    }

    protected static $fnReduce = ['set' => 0, 'abs' => 1, 'inva' => 1, 'invm' => 1, 'ceil' => 1, 'floor' => 1,
       'sqrt' => 1, 'round' => 1, 'sgn' => 1, 'intp' => 1, 'fact' => 1,
       'min' => 2, 'max' => 2, 'add' => 2, 'sub' => 2, 'mul' => 2, 'div' => 2, 'mod' => 2, 'pow' => 2];

    /**
     * Runs function on each element, returns:
     * single value for 2 argument function (arr[0].fn(arr[1]).fn(arr[2]), ..)
     * array of products for 1 argument function [arr[0].fn(), arr[1].fn(), ..]
     * array of products for 2 argument function and when b is same size array or single value
     * [arr[0].fn(b[0]), arr[1].fn(b[1]), ..] or [arr[0].fn(b), arr[1].fn(b), ..]
     * @param string $fn
     * @param array|mixed $arr first argument
     * @param array|mixed $b second argument, defauult null
     * @return Mbn|Mbn[]
     * @throws MbnErr invalid function name, wrong number of arguments, different array sizes
     * @throws MbnErr invalid argument format
     */
    public static function reduce($fn, $arr, $b = null) {
        self::$oc = 0;
        $inv = false;
        if (!is_string($fn) || !isset(static::$fnReduce[$fn])) {
            throw new MbnErr('reduce.invalid_function', $fn);
        }
        if (!is_array($arr)) {
            if (!is_array($b)) {
                throw new MbnErr('reduce.no_array', $arr);
            }
            $inv = $b;
            $b = $arr;
            $arr = $inv;
        }
        $mode = static::$fnReduce[$fn];
        $fn = 'mbn' . ucfirst($fn);
        $bmode = (func_num_args() === 3) ? (is_array($b) ? 2 : 1) : 0;
        if ($mode !== 2 && $bmode !== 0) {
            throw new MbnErr('reduce.invalid_argument_count');
        }
        if ($mode === 2 && $bmode === 0) {
            $r = static::mbnNew(0);
            $fst = true;
            foreach ($arr as $k => &$v) {
                if ($fst) {
                    static::mbnSet($r, $v);
                    $fst = false;
                } else {
                    $r = static::$fn($r, $v);
                }
            }
            unset($v);
        } else {
            $r = [];
            if ($bmode === 2 && array_keys($arr) !== array_keys($b)) {
                if (count($arr) !== count($b)) {
                    throw new MbnErr('reduce.different_lengths', ['v' => count($arr), 'w' => count($b)], true);
                }
                throw new MbnErr('reduce.different_keys', ['v' => implode(',', array_keys($arr)), 'w' => implode(',', array_keys($b))], true);
            }
            $bv = ($bmode === 1) ? (static::mbnNew($b)) : null;
            foreach ($arr as $k => &$v) {
                $e = static::mbnNew($v);
                if ($bmode !== 0) {
                    $bi = ($bmode === 2) ? (static::mbnNew($b[$k])) : $bv;
                    $e = ($inv === false) ? static::$fn($e, $bi) : static::$fn($bi, $e);
                }
                $r[$k] = ($mode === 1) ? static::$fn($e) : $e;
            }
            unset($v);
        }
        return $r;
    }

    protected static $MbnConst = [
       '' => ['PI' => '3.1415926535897932384626433832795028841972',
          'E' => '2.7182818284590452353602874713526624977573',
          'eps' => true]
    ];

    /**
     * Sets and reads constant
     * @param string|null $n Constant name, must start with letter or _
     * @param mixed v$ Constant value to set
     * @return Mbn|boolean
     * @throws MbnErr undefined constant, constant already set, incorrect name
     * @throws MbnErr invalid argument format
     */
    public static function def($n, $v = null) {
        self::$oc = 0;
        return static::mbnDef($n, $v);
    }

    private static function mbnDef($n, $v = null) {
        $check = ($n === null);
        if (preg_match('/^[A-Za-z_]\\w*/', $check ? $v : $n) !== 1) {
            throw new MbnErr('def.invalid_name', $check ? $v : $n);
        }
        $res = static::mbnNew();
        $mc = &static::$MbnConst;
        $mx = get_class($res);
        if ($check) {
            return (isset($mc[$mx][$v]) || isset($mc[''][$v]));
        }
        if ($v === null) {
            if (!isset($mc[$mx])) {
                $mc[$mx] = [];
            }
            if (!isset($mc[$mx][$n])) {
                if (!isset($mc[''][$n])) {
                    throw new MbnErr('def.undefined', $n);
                }
                $mc[$mx][$n] = ($n === 'eps') ? static::mbnPow(static::mbnNew(10), -static::$MbnP) : (static::mbnNew($mc[''][$n]));
            }
            return static::mbnSet($res, $mc[$mx][$n]);
        }
        if (isset($mc[$mx][$n]) || isset($mc[''][$n])) {
            throw new MbnErr('def.already_set', ['v' => $n, 'w' => static::mbnDef($n)], true);
        }
        $mc[$mx][$n] = static::mbnAdd(static::mbnSet($res, $v), 0);
        return $res;
    }

    protected static $fnEval = [
       'abs' => true, 'inva' => false, 'ceil' => true, 'floor' => true, 'fact' => true,
       'sqrt' => true, 'round' => true, 'sgn' => true, 'int' => 'intp', '%' => 'div_100'];
    protected static $states = [
       'endBop' => ['bop', 'pc', 'fs'],
       'uopVal' => ['num', 'name', 'uop', 'po'],
       'fn' => ['po']
    ];
    protected static $ops = [
       '|' => [1, true, 'max'],
       '&' => [2, true, 'min'],
       '+' => [3, true, 'add'],
       '-' => [3, true, 'sub'],
       '*' => [4, true, 'mul'],
       '#' => [4, true, 'mod'],
       '/' => [4, true, 'div'],
       '^' => [5, false, 'pow'],
       '%' => [7, true, '%'],
       '!' => [7, true, 'fact'],
       'inva' => [5, true, 'inva'],
       'fn' => [7, true]
    ];
    protected static $rxs = [
       'num' => ['rx' => '/^([0-9\., ]+)\\s*/', 'next' => 'endBop'],
       'name' => ['rx' => '/^([A-Za-z_]\\w*)\\s*/'],
       'fn' => ['next' => 'fn'],
       'vr' => ['next' => 'endBop'],
       'bop' => ['rx' => '/^([-+\\*\\/#^&|])\\s*/', 'next' => 'uopVal'],
       'uop' => ['rx' => '/^([-+])\s*/', 'next' => 'uopVal'],
       'po' => ['rx' => '/^(\\()\\s*/', 'next' => 'uopVal'],
       'pc' => ['rx' => '/^(\\))\\s*/', 'next' => 'endBop'],
       'fs' => ['rx' => '/^([%!])\\s*/', 'next' => 'endBop']
    ];

    /**
     * Evaluate expression
     * @param string $exp Expression
     * @param array|bool $vars Array with vars for evaluation, default null
     * @return Mbn
     * @throws MbnErr syntax error, operation error
     * @throws MbnErr invalid argument format
     */
    public static function calc($exp, $vars = null) {
        self::$oc = 0;
        return static::mbnNew($exp, is_array($vars) ? $vars : true);
    }

    /**
     * Check expression, get names of used vars
     * @param string $exp Expression
     * @param bool $omitOptional Omit vars available as constans or results
     * @return array|boolean
     */
    public static function check($exp, $omitOptional = false) {
        self::$oc = 0;
        try {
            return array_keys(static::mbnCalc($exp, false, $omitOptional === true));
        } catch (MbnErr $e) {
            return false;
        }
    }

    /**
     * Evaluate expression
     * @param string $exp Expression
     * @param array|boolean|null $vars Array with vars for evaluation
     * @param bool|null $checkOmitOptional Omit vars available as constans or results
     * @return Mbn|string[]
     * @throws MbnErr syntax error, operation error
     * @throws MbnErr invalid argument format
     * @throws MbnErr exceeded MbnO operations limit
     */
    private static function mbnCalc($exp, $vars, $checkOmitOptional) {
        $expr = (string)$exp;
        $varsUsed = [];
        if (!is_array($vars)) {
            $vars = [];
        }
        $results = ['r0' => static::mbnNew()];
        while (preg_match('/{+/', $expr, $mtch) === 1) {
            $mtch = $mtch[0];
            $comStart = strpos($expr, $mtch);
            $comEnd = strpos($expr, str_replace('{', '}', $mtch), $comStart);
            $expr = substr($expr, 0, $comStart) . (($comEnd === false)
                  ? '' : ("\t" . substr($expr, $comEnd + strlen($mtch))));
        }
        foreach (explode(';', $expr) as $i => $expr) {
            $expr = preg_replace('/^[\\s=]+/', '', $expr);
            $results['r' . ($i + 1)] = $results['r0'] = (($expr === "") ? $results['r0']
               : static::mbnCalcSingle($expr, $vars, $results, $varsUsed, $checkOmitOptional));
            for ($j = 0; $j <= $i; $j++) {
                $results['r0' . ($j + 1)] = $results['r' . ($i - $j + 1)];
            }
        }
        return ($checkOmitOptional === null) ? $results['r0'] : $varsUsed;
    }

    /**
     * Evaluate expression
     * @param string $expr Expression
     * @param array $vars Array with vars for evaluation
     * @param array $results Array with vars for evaluation
     * @param bool|null $checkOmitOptional Omit vars available as constans or results
     * @return Mbn|string[]
     * @throws MbnErr syntax error, operation error
     * @throws MbnErr invalid argument format
     */
    private static function mbnCalcSingle($expr, $vars, $results, &$varsUsed, $checkOmitOptional) {
        $state = 'uopVal';
        $rpns = [];
        $rpno = [];
        $t = null;

        while ($expr !== '') {
            $mtch = [];
            static::oi(count(static::$states[$state]));
            foreach (static::$states[$state] as $t) {
                if (preg_match(static::$rxs[$t]['rx'], $expr, $mtch)) {
                    break;
                }
            }
            if (count($mtch)) {
                $tok = $mtch[1];
                $expr = substr($expr, strlen($mtch[0]));
                $expr = ($expr === false) ? '' : $expr;
            } elseif ($state === 'endBop' && !preg_match(static::$rxs['num']['rx'], $expr)) {
                $tok = '*';
                $t = 'bop';
            } else {
                throw new MbnErr('calc.unexpected', $expr);
            }
            switch ($t) {
                case 'num':
                    $rpns[] = static::mbnNew($tok, false);
                    break;
                case 'name':
                    $t = 'vr';
                    if (isset(static::$fnEval[$tok]) && static::$fnEval[$tok] !== false) {
                        $t = 'fn';
                        $rpno [] = array_merge(static::$ops['fn'], [$tok]);
                    } elseif ($checkOmitOptional !== null) {
                        if (empty($varsUsed[$tok]) && (!$checkOmitOptional || (!array_key_exists($tok, $results) && !static::mbnDef(null, $tok)))) {
                            $varsUsed[$tok] = true;
                        }
                    } elseif (array_key_exists($tok, $vars)) {
                        if (!isset($varsUsed[$tok])) {
                            $varsUsed[$tok] = static::mbnNew($vars[$tok]);
                        }
                        $rpns [] = static::mbnNew($varsUsed[$tok]);
                    } elseif (array_key_exists($tok, $results)) {
                        $rpns [] = static::mbnNew($results[$tok]);
                    } elseif (static::mbnDef(null, $tok)) {
                        $rpns [] = static::mbnDef($tok);
                    } else {
                        throw new MbnErr('calc.undefined', $tok);
                    }
                    break;
                case 'fs':
                case 'bop':
                    $op = static::$ops[$tok];
                    while (($rolp = array_pop($rpno)) !== null) {
                        if ($rolp === '(' || ($rolp[0] <= $op[0] - ($op[1] ? 1 : 0))) {
                            $rpno[] = $rolp;
                            break;
                        }
                        $rpns[] = $rolp[2];
                    }
                    $rpno[] = $op;
                    break;
                case 'uop':
                    if ($tok === '-') {
                        $rpno [] = static::$ops['inva'];
                    }
                    break;
                case 'po':
                    $rpno [] = $tok;
                    break;
                case 'pc':
                    while (($rolp = array_pop($rpno)) !== '(') {
                        if ($rolp === null) {
                            throw new MbnErr('calc.unexpected', ')');
                        }
                        $rpns[] = $rolp[2];
                    }
                    break;
                default:
            }
            $state = static::$rxs[$t]['next'];
        }
        while (($rolp = array_pop($rpno)) !== null) {
            if ($rolp === '(') {
                throw new MbnErr('calc.unexpected', '(');
            }
            $rpns[] = $rolp[2];
        }
        if ($state !== 'endBop') {
            throw new MbnErr('calc.unexpected', 'END');
        }

        if ($checkOmitOptional !== null) {
            return $varsUsed;
        }

        $rpn = [];
        foreach ($rpns as &$tn) {
            if ($tn instanceof static && $tn::$MbnP === static::$MbnP) {
                $rpn[] = &$tn;
            } elseif (isset(static::$fnEval[$tn])) {
                if (is_string(static::$fnEval[$tn])) {
                    $tn = static::$fnEval[$tn];
                    if (strpos($tn, '_') !== false) {
                        $tn = explode('_', $tn);
                        $fn = 'mbn' . ucfirst($tn[0]);
                        $rpn[count($rpn) - 1] = static::$fn($rpn[count($rpn) - 1], $tn[1]);
                        continue;
                    }
                }
                $fn = 'mbn' . ucfirst($tn);
                $rpn[count($rpn) - 1] = static::$fn($rpn[count($rpn) - 1]);
            } else {
                $fn = 'mbn' . ucfirst($tn);
                $rb = array_pop($rpn);
                $rpn[count($rpn) - 1] = static::$fn($rpn[count($rpn) - 1], $rb);
            }
        }
        return $rpn[0];
    }
}
