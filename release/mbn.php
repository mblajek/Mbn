<?php /* Mbn v1.53.0 / 04.12.2026 | https://mbn.li | Copyright (c) 2016-2026 Mikołaj Błajek | https://mbn.li/LICENSE */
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
          'limit_exceeded' => 'number of parts exceeded %v% limit',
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
        if (\is_string($val)) {
            return '"' . $val . '"';
        }
        if (\is_float($val) && \is_nan($val)) {
            return 'NAN';
        }
        if (\is_scalar($val)) {
            return \is_bool($val) ? ($val ? 'true' : 'false') : (string)$val;
        }
        if (\is_array($val)) {
            //array_map pads [false] with nulls (falsy, so nested arrays are '..'), but it would also turn [] into [null]
            return '[' . ($implodeArr ? (empty($val) ? '' : \implode(',', \array_map([__CLASS__, 'valToMsgString'], $val, [false]))) : '..') . ']';
        }
        if (\is_object($val) && \method_exists($val, '__toString')) {
            return (string)$val;
        }
        return '(' . \gettype($val) . (\is_object($val) ? (' ' . \get_class($val)) : '') . ')';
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
        if (\func_num_args() !== 1) {
            if (!\is_array($values) || $multi !== true) {
                $values = ['v' => $values];
            }
            foreach ($values as $name => $val) {
                $val = static::valToMsgString($val);
                $valArr[$name] = ((\strlen($val) > 20) ? (\substr($val, 0, 18) . '..') : $val);
            }
        }
        $this->errorKey = 'mbn.' . $key;
        $this->errorValues = $valArr;

        $msg = null;
        $translation = static::$errTranslation;
        if (\is_callable($translation)) {
            try {
                $msg = $translation($this->errorKey, $valArr);
            } catch (\Exception $e) {
            } catch (\Throwable $e) {
            }
        }
        if (!\is_string($msg)) {
            $keyArr = \explode('.', $key);
            $keyArrLength = \count($keyArr);
            $msg = 'Mbn';
            if ($keyArrLength > 1) {
                $msg .= '.' . $keyArr[0];
            }
            $subMessages = &static::$messages;
            foreach ($keyArr as $word) {
                $nextSubMessages = &$subMessages[$word];
                if (\is_array($nextSubMessages) && isset($nextSubMessages['_'])) {
                    $nextSubMessages = &$subMessages[$nextSubMessages['_']];
                }
                $subMessages = &$nextSubMessages;
            }
            $msg .= ' error: ' . $subMessages;
        }
        foreach ($valArr as $name => &$val) {
            $msg = \str_replace('%' . $name . '%', $val, $msg);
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
    //operations limit of evaluated expression, there is no limit outside expressions
    private static $ol = \INF;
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
        if (\array_key_exists('MbnP', $opt)) {
            $MbnP = $opt['MbnP'];
            if (!(\is_int($MbnP) || \is_float($MbnP)) || $MbnP < 0 || \is_infinite($MbnP) || (float)(int)$MbnP !== (float)$MbnP) {
                throw new MbnErr($fname . 'invalid_precision', $MbnP);
            }
        }
        if (\array_key_exists('MbnS', $opt)) {
            $MbnS = $opt['MbnS'];
            if ($MbnS !== '.' && $MbnS !== ',') {
                throw new MbnErr($fname . 'invalid_separator', $MbnS);
            }
        }
        if (\array_key_exists('MbnT', $opt)) {
            $MbnT = $opt['MbnT'];
            if ($MbnT !== true && $MbnT !== false) {
                throw new MbnErr($fname . 'invalid_truncation', $MbnT);
            }
        }
        if (\array_key_exists('MbnE', $opt)) {
            $MbnE = $opt['MbnE'];
            if ($MbnE !== true && $MbnE !== false && $MbnE !== null) {
                throw new MbnErr($fname . 'invalid_evaluating', $MbnE);
            }
        }
        if (\array_key_exists('MbnF', $opt)) {
            $MbnF = $opt['MbnF'];
            if ($MbnF !== true && $MbnF !== false) {
                throw new MbnErr($fname . 'invalid_formatting', $MbnF);
            }
        }
        if (\array_key_exists('MbnL', $opt)) {
            $MbnL = $opt['MbnL'];
            if (!(\is_int($MbnL) || \is_float($MbnL)) || $MbnL <= 0 || \is_infinite($MbnL) || (float)(int)$MbnL !== (float)$MbnL) {
                throw new MbnErr($fname . 'invalid_limit', $MbnL);
            }
        }
        if (\array_key_exists('MbnO', $opt)) {
            $MbnO = $opt['MbnO'];
            if (!(\is_int($MbnO) || \is_float($MbnO)) || $MbnO <= 0 || \is_infinite($MbnO) || (float)(int)$MbnO !== (float)$MbnO) {
                throw new MbnErr($fname . 'invalid_operations', $MbnO);
            }
        }
        return ['MbnV' => static::$MbnV, 'MbnP' => $MbnP, 'MbnS' => $MbnS, 'MbnT' => $MbnT, 'MbnE' => $MbnE, 'MbnF' => $MbnF, 'MbnL' => $MbnL, 'MbnO' => $MbnO];
    }

    /**
     * Private function, precision as int; MbnP can be an integral float like 2.0, which would break strict
     * comparisons (=== 2), array indexes and int parameters in strict mode
     * @return int
     */
    private static function intMbnP() {
        return (int)static::$MbnP;
    }


    /**
     * Private function, counts operations, throws exception when limit of evaluated expression is exceeded
     * @param int $n number of operations on digits, fixed cost of the counted step itself is added
     * @throws MbnErr exceeded MbnO operations limit
     */
    private static function oi($n = 0) {
        //step overhead (calls, new objects, loop iteration) costs about as much as 8 digit operations
        self::$oc += $n + 8;
        if (self::$oc > self::$ol) {
            //expression ends here, an expression evaluated while the error is created (translation) is a new one,
            //otherwise it would exceed the limit again, creating next error, endlessly
            self::$ol = \INF;
            throw new MbnErr('operations_limit', static::$MbnO);
        }
    }

    /**
     * Private function, carries digits bigger than 9, and removes leading zeros
     * @param Mbn $a
     * @param int $fd number of fraction digits above MbnP, not counted for digit limit, default 0
     * @throws MbnErr exceeded MbnL digits limit, exceeded MbnO operations limit
     */
    private static function mbnCarry($a, $fd = 0) {
        $mbnP = static::intMbnP();
        $ad = &$a->d;
        $adlm1 = \count($ad) - 1;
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
                    \array_unshift($ad, $adic);
                    $adlm1++;
                }
            } else {
                $i--;
            }
        }
        //leading zeros removed at once, shifting them one by one is quadratic
        for ($i = 0; $adlm1 - $i > $mbnP && $ad[$i] === 0; $i++) {
        }
        if ($i !== 0) {
            \array_splice($ad, 0, $i);
            $adlm1 -= $i;
        }
        while ($adlm1 < $mbnP) {
            \array_unshift($ad, 0);
            $adlm1++;
        }
        //integer part has adlm1 - MbnP + 1 digits, at most MbnL (plus fd) are allowed
        if ($adlm1 === $mbnP) {
            for ($i = 0; $i <= $adlm1 && $ad[$i] === 0; $i++) {
            }
            $a->s *= ($i <= $adlm1) ? 1 : 0;
        } elseif ($adlm1 - $mbnP - $fd >= static::$MbnL) {
            throw new MbnErr('limit_exceeded', static::$MbnL);
        }

    }

    /**
     * Private function, argument of public function, object of called class is used without copying
     * @param mixed $b
     * @return Mbn
     * @throws MbnErr invalid argument, invalid format, calc error
     */
    private static function mbnArg($b) {
        return ($b instanceof static && $b::intMbnP() === static::intMbnP()) ? $b : static::mbnNew($b);
    }

    /**
     * Private function, result of public function, copied to a when m is true
     * @param Mbn $a
     * @param Mbn $r
     * @param boolean $m
     * @return Mbn
     */
    private static function mbnSetReturn($a, $r, $m) {
        if ($m === true) {
            //by value, arrays are copied on write, reference would be shared by clone
            $a->d = $r->d;
            $a->s = $r->s;
            return $a;
        }
        return $r;
    }

    /**
     * Private function, removes last digit and rounds next-to-last depending on it
     * @throws MbnErr exceeded MbnL digits limit
     */
    private static function mbnRoundLast($a) {
        $ad = &$a->d;
        $adl = \count($ad);
        if ($adl < 2) {
            \array_unshift($ad, 0);
            $adl++;
        }
        if (\array_pop($ad) >= 5) {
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
        $mbnP = static::intMbnP();
        $np = [];
        \preg_match('/^\\s*(=)?[\\s=]*([-+])?\\s*((?:[\\s\\S]*\\S)?)/', $ns, $np);
        $n = $np[3];
        if ($np[2] === '-') {
            $a->s = -1;
        }
        $ln = \strpos($n, '.');
        if ($ln === false) {
            $ln = \strpos($n, ',');
        }
        $nl = \strlen($n);
        $al = $nl;
        if ($ln === false) {
            $ln = $nl;
        } else {
            $al = $ln + 1;
        }
        $l = \max($al + $mbnP, $nl);
        $cs = 0;
        static::oi($l);
        for ($i = 0; $i <= $l; $i++) {
            $c = ($i < $nl) ? (\ord($n[$i]) - 48) : 0;
            if ($c >= 0 && $c <= 9) {
                if ($i <= $al + $mbnP) {
                    $a->d[] = $c;
                }
            } elseif (!(($i === $ln && $nl !== 1) || ($c === -16 && $i > $cs && ($i + 1) < $ln))) {
                if ($v === true || \is_array($v) || ($v !== false && (static::$MbnE === true || (static::$MbnE === null && $np[1] === '=')))) {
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
        $mbnP = static::intMbnP();
        if ($ni > 0) {
            $ni = -$ni;
        } else {
            $a->s = ($ni < 0) ? -1 : 0;
        }
        do {
            $c = -($ni % 10);
            $ni = ($ni + $c) / 10;
            \array_unshift($a->d, $c);
        } while ($ni !== 0);
        for ($n = 0; $n < $mbnP; $n++) {
            $a->d[] = 0;
        }
        static::oi(\count($a->d));
    }

    /**
     * Private function, sets value from number
     * @param float $nn
     * @throws MbnErr infinite value
     */
    private static function mbnFromNumber($a, $nn) {
        $mbnP = static::intMbnP();
        if (!\is_finite($nn)) {
            if (\is_nan($nn)) {
                throw new MbnErr('invalid_argument', $nn);
            }
            throw new MbnErr('limit_exceeded', static::$MbnL);
        }
        if ($nn < 0) {
            $nn = -$nn;
            $a->s = -1;
        }
        $ni = \floor($nn);
        $nf = $nn - $ni;
        do {
            $c = \round(\fmod($ni, 10));
            $ni = \round(($ni - $c) / 10);
            \array_unshift($a->d, (int)$c);
        } while ($ni > 0);
        for ($n = 0; $n <= $mbnP; $n++) {
            $nf *= 10;
            $c = \min((int)$nf, 9);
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
        $mbnP = static::intMbnP();
        //precision from format options can be an integral float, array_slice needs int in strict mode
        $p = (int)$p;
        $v = $a;
        $li = \count($a->d) - $mbnP;
        if ($p < $mbnP) {
            $b = static::mbnNew($a);
            $bl = \count($b->d);
            if ($p < $mbnP - 1) {
                $b->d = \array_slice($b->d, 0, $bl - $mbnP + $p + 1);
            }
            static::mbnRoundLast($b);
            while (\count($b->d) - $p > 1 && $b->d[0] === 0) {
                \array_shift($b->d);
            }
            $li = \count($b->d) - $p;
            $v = $b;
        }
        $di = \array_slice($v->d, 0, $li);
        if ($f) {
            $dl = \count($di);
            for ($i = 0; 3 * $i < $dl - 3; $i++) {
                \array_splice($di, -3 - 4 * $i, 0, ' ');
            }
        }
        $df = \array_slice($v->d, $li);
        if ($p > $mbnP && !$t) {
            for ($i = 0; $i < $p - $mbnP; $i++) {
                $df[] = 0;
            }
        }
        if ($t) {
            for ($i = \count($df) - 1; $i >= 0; $i--) {
                if ($df[$i] !== 0) {
                    break;
                }
            }
            $df = \array_slice($df, 0, $i + 1);
        }
        $r = (($v->s < 0) ? '-' : '') . \implode('', $di);
        if (!empty($df)) {
            $r .= $s . \implode('', $df);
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
        static::mbnInit($this, $n, $v);
    }

    /**
     * Private function, empty object of called class, source for clone
     * @return Mbn
     */
    private static function mbnM() {
        $k = \get_called_class();
        if (!isset(self::$mbnM[$k])) {
            //first use of a class inside an expression is not counted
            $oc = self::$oc;
            $ol = self::$ol;
            self::$ol = \INF;
            $m = new static();
            self::$oc = $oc;
            self::$ol = $ol;
            $m->d = [];
            $m->s = 1;
            self::$mbnM[$k] = $m;
        }
        return self::$mbnM[$k];
    }

    /**
     * Private function, creates object without calling public constructor
     * @param mixed $n Value, default 0
     * @param array|boolean $v Array with vars for evaluation, default null
     * @return Mbn
     * @throws MbnErr invalid argument, invalid format, calc error
     * @throws MbnErr exceeded MbnO operations limit
     */
    private static function mbnNew($n = 0, $v = null) {
        $mbnP = static::intMbnP();
        $r = clone static::mbnM();
        if ($n instanceof static && $n::intMbnP() === $mbnP) {
            //shortcut for copying, clone of $n is not used, it could share referenced digits
            $r->d = $n->d;
            $r->s = $n->s;
            static::oi($mbnP);
            static::oi(\count($r->d));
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
        $mbnP = static::intMbnP();
        static::oi($mbnP);
        if (\is_int($n)) {
            static::mbnFromInt($a, $n);
        } elseif (\is_float($n)) {
            static::mbnFromNumber($a, $n);
        } elseif (\is_string($n) || (\is_object($n) && \method_exists($n, '__toString'))) {
            if ($n instanceof static && $n::intMbnP() === $mbnP) {
                static::mbnSet($a, $n);
                return;
            }
            static::fromString($a, (string)$n, $v);
        } elseif (\is_bool($n) || $n === null) {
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
        return static::mbnSetReturn($this, static::mbnArg($b), true);
    }

    /**
     * Private function, copies value of b to a, like ppNewMbn(b, a) in JS
     * @param Mbn $a
     * @param Mbn $b
     * @return Mbn
     */
    private static function mbnSet($a, $b) {
        $a->d = $b->d;
        $a->s = $b->s;
        static::oi(\count($a->d));
        return $a;
    }

    /**
     * Returns string value
     * @return string
     */
    public function toString() {
        return static::mbnToString($this, static::intMbnP(), static::$MbnS, static::$MbnT, static::$MbnF);
    }

    /**
     * Returns reformatted string value
     * @param bool|array $opt thousand grouping or object with params, default true
     * @return string
     * @throws MbnErr invalid options
     */
    public function format($opt = true) {
        if (!\is_array($opt)) {
            $opt = ['MbnF' => $opt];
        }
        $opt = static::prepareOpt($opt, static::intMbnP(), static::$MbnS, static::$MbnT, static::$MbnE, static::$MbnF, static::$MbnL, static::$MbnO, 'format.');
        return static::mbnToString($this, $opt['MbnP'], $opt['MbnS'], $opt['MbnT'], $opt['MbnF']);
    }

    /**
     * Returns string value
     * @return string
     */
    public function __toString() {
        return static::mbnToString($this, static::intMbnP(), static::$MbnS, static::$MbnT, static::$MbnF);
    }

    /**
     * Returns string value, used by json_encode
     * @return string
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize() {
        return static::mbnToString($this, static::intMbnP(), static::$MbnS, static::$MbnT, static::$MbnF);
    }

    /**
     * Returns int value for MbnP = 0, otherwise float value
     * @return int|float
     */
    public function toNumber() {
        return static::mbnToNumber($this);
    }

    private static function mbnToNumber($a) {
        $mbnP = static::intMbnP();
        $v = static::mbnToString($a, $mbnP, '.');
        return ($mbnP === 0) ? (int)$v : (float)$v;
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
        return static::mbnCmp($this, static::mbnArg($b), ($d === 0) ? null : static::mbnArg($d));
    }

    private static function mbnCmp($a, $b, $d = null) {
        //null is zero difference, like mbn0 in JS
        if ($d === null || $d->s === 0) {
            if ($a->s !== $b->s) {
                return ($a->s > $b->s) ? 1 : -1;
            }
            if ($a->s === 0) {
                return 0;
            }
            $bl = \count($b->d);
            $ld = \count($a->d) - $bl;
            if ($ld !== 0) {
                return ($ld > 0) ? $a->s : -$a->s;
            }
            for ($i = 0; $i < $bl && $a->d[$i] === $b->d[$i]; $i++) {
            }
            //counts compared digits, comparison usually ends at first ones
            static::oi($i + 1);
            if ($i < $bl) {
                return ($a->d[$i] > $b->d[$i]) ? $a->s : -$a->s;
            }
            return 0;
        }
        if ($d->s === -1) {
            throw new MbnErr('cmp.negative_diff', $d);
        }
        if (static::mbnCmp(static::mbnAbs(static::mbnSub($a, $b)), $d) <= 0) {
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
        return static::mbnSetReturn($this, static::mbnAdd($this, static::mbnArg($b)), $m);
    }

    private static function mbnAdd($a, $b) {
        $r = static::mbnNew($b);
        if ($a->s !== 0) {
            if ($b->s === 0) {
                static::mbnSet($r, $a);
            } else if ($b->s === $a->s) {
                $ld = \count($a->d) - \count($b->d);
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
        return static::mbnSetReturn($this, static::mbnSub($this, static::mbnArg($b)), $m);
    }

    private static function mbnSub($a, $b) {
        $r = static::mbnNew($b);
        if ($a->s === 0) {
            $r->s = -$r->s;
        } else if ($b->s === 0) {
            static::mbnSet($r, $a);
        } else if ($b->s === $a->s) {
            $ld = \count($a->d) - \count($b->d);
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
        return static::mbnSetReturn($this, static::mbnMul($this, static::mbnArg($b)), $m);
    }

    private static function mbnMul($a, $b) {
        $mbnP = static::intMbnP();
        $r = static::mbnMulExact($a, $b);
        if ($mbnP >= 1) {
            if ($mbnP > 1) {
                $r->d = \array_slice($r->d, 0, 1 - $mbnP);
            }
            static::mbnRoundLast($r);
        }
        return $r;
    }

    /**
     * Private function, exact product with 2 * MbnP fraction digits, not rounded
     * @param Mbn $a
     * @param mixed $b
     * @param int $ld number of integer digits above MbnL allowed in result, default 0
     * @return Mbn
     */
    private static function mbnMulExact($a, $b, $ld = 0) {
        $mbnP = static::intMbnP();
        $r = clone static::mbnM();
        //counted like a new object in JS
        static::oi($mbnP);
        $bd = $b->d;
        $rd = \array_fill(0, \count($a->d) + \count($bd) - 1, 0);
        static::oi(\count($a->d) * \count($bd));
        foreach ($a->d as $i => $tdi) {
            if ($tdi !== 0) {
                foreach ($bd as $j => $bdi) {
                    $rd[$i + $j] += $tdi * $bdi;
                }
            }
        }
        $r->d = $rd;
        $r->s = $a->s * $b->s;
        static::mbnCarry($r, $mbnP + $ld);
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
        return static::mbnSetReturn($this, static::mbnDiv($this, static::mbnArg($b)), $m);
    }

    private static function mbnDiv($a, $b) {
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
            \array_shift($y);
        }
        //last non-zero digit of divisor; zeros after it, also those added below, don't change subtraction
        $yz = \count($y) - 1;
        while ($y[$yz] === 0) {
            $yz--;
        }
        //remainder is x from index xo, leading zeros are skipped by moving xo, shifting x would be quadratic
        for ($xo = 0; $x[$xo] === 0; $xo++) {
        }
        $mp = static::intMbnP() + 1;
        while (\count($y) < \count($x) - $xo) {
            $y[] = 0;
            $mp++;
        }
        do {
            while ($x[\count($x) - 1] + $y[($yl = \count($y)) - 1] === 0) {
                \array_pop($x);
                \array_pop($y);
            }
            $xl = \count($x) - $xo;
            $xge = $xl >= $yl;
            if ($xl === $yl) {
                for ($i = 0; $i < $xl; $i++) {
                    if ($x[$xo + $i] !== $y[$i]) {
                        $xge = $x[$xo + $i] > $y[$i];
                        break;
                    }
                }
                //counts compared digits, comparison usually ends at first ones
                static::oi($i + 1);
            }
            if ($xge) {
                $ra[$p] = 1 + (isset($ra[$p]) ? $ra[$p] : 0);
                $ld = $xo + $xl - $yl;
                static::oi($yz + 1);
                for ($i = $yz; $i >= 0; $i--) {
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
            while (isset($x[$xo]) && $x[$xo] === 0) {
                $xo++;
            }
        } while (\count($x) !== $xo && $p <= $mp);
        while ($p <= $mp) {
            $ra[++$p] = 0;
        }
        \array_pop($ra);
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
        return static::mbnSetReturn($this, static::mbnMod($this, static::mbnArg($b)), $m);
    }

    private static function mbnMod($a, $b) {
        $ba = static::mbnAbs($b);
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
     * @throws MbnErr number of parts exceeded MbnL
     * @throws MbnErr invalid argument format
     */
    public function split($ar = 2) {
        return static::mbnSplit($this, $ar);
    }

    /**
     * Private function, splits value to array of values
     * @param Mbn $a
     * @param array|mixed $ar Ratios array or number of parts
     * @return Mbn[]
     * @throws MbnErr negative ratio, non-positive or not integer number of parts
     * @throws MbnErr number of parts exceeded MbnL
     * @throws MbnErr invalid argument format
     */
    private static function mbnSplit($a, $ar) {
        $arr = [];
        if (!\is_array($ar)) {
            $mbn1 = static::mbnNew(1);
            $asum = static::mbnNew($ar);
            if (!static::mbnIsInt($asum)) {
                throw new MbnErr('split.invalid_part_count', $ar);
            }
            //float like in JS, (int) would wrap huge counts before the limit check
            $n = (float)static::mbnToString($asum, static::intMbnP(), '.');
            if ($n > static::$MbnL) {
                throw new MbnErr('split.limit_exceeded', static::$MbnL);
            }
            static::oi($n);
            for ($i = 0; $i < $n; $i++) {
                $arr[] = [$i, $mbn1];
            }
            $brr = $arr;
        } else {
            $mulp = static::mbnPow(static::mbnNew(10), static::mbnNew(static::intMbnP()));
            $asum = static::mbnNew(0);
            $n = \count($ar);
            $sgns = [false, false, false];
            foreach ($ar as $k => &$v) {
                $ai = static::mbnMul(static::mbnNew($v), $mulp);
                $sgns[$ai->s + 1] = true;
                $asum = static::mbnAdd($asum, $ai);
                $arr[$k] = [$k, $ai, \count($arr)];
            }
            unset($v);
            $brr = $arr;
            if ($sgns[0] && $sgns[2]) {
                //private methods, not a closure: on PHP 5.x a closure created in a static method gets
                //the scope of a derived class and cannot call private methods of Mbn
                \usort($arr, [\get_called_class(), ($asum->s === 1) ? 'mbnSplitAsc' : 'mbnSplitDesc']);
            }
        }
        if ($n <= 0) {
            throw new MbnErr('split.invalid_part_count', $n);
        }
        if ($asum->s === 0) {
            throw new MbnErr('split.zero_part_sum');
        }
        $r = static::mbnNew($a);
        foreach ($arr as $va) {
            list($idx, $v) = $va;
            if ($v->s === 0) {
                $brr[$idx] = $v;
            } else {
                $b = static::mbnDiv(static::mbnMul($r, $v), $asum);
                $asum = static::mbnSub($asum, $v);
                $r = static::mbnSub($r, $b);
                $brr[$idx] = $b;
            }
        }
        return $brr;
    }

    /**
     * Private function, order of ratios for positive sum in split, ties keep input order (usort is not stable
     * before PHP 8)
     * @param array $a [key, ratio, position]
     * @param array $b [key, ratio, position]
     * @return int
     */
    private static function mbnSplitAsc($a, $b) {
        return static::mbnCmp($a[1], $b[1]) ?: ($a[2] - $b[2]);
    }

    /**
     * Private function, order of ratios for negative sum in split, ties keep input order
     * @param array $a [key, ratio, position]
     * @param array $b [key, ratio, position]
     * @return int
     */
    private static function mbnSplitDesc($a, $b) {
        return static::mbnCmp($b[1], $a[1]) ?: ($a[2] - $b[2]);
    }

    /**
     * Returns if the number is integer
     * @return boolean
     */
    public function isInt() {
        return static::mbnIsInt($this);
    }

    private static function mbnIsInt($a) {
        $mbnP = static::intMbnP();
        static::oi($mbnP);
        $ct = \count($a->d);
        for ($l = $ct - $mbnP; $l < $ct; $l++) {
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
        return static::mbnSetReturn($this, static::mbnFloor($this), $m);
    }

    private static function mbnFloor($a) {
        $mbnP = static::intMbnP();
        $r = static::mbnNew($a);
        if ($mbnP !== 0) {
            $ds = 0;
            $ct = \count($r->d);
            for ($l = $ct - $mbnP; $l < $ct; $l++) {
                $ds += $r->d[$l];
                $r->d[$l] = 0;
            }
            if ($r->s === -1 && $ds > 0) {
                $r->d[$ct - $mbnP - 1]++;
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
        return static::mbnSetReturn($this, static::mbnRound($this), $m);
    }

    private static function mbnRound($a) {
        $mbnP = static::intMbnP();
        $r = static::mbnNew($a);
        if ($mbnP !== 0) {
            $ct = \count($r->d);
            $l = $ct - $mbnP;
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
        return static::mbnCmp($this, static::mbnArg($b), ($d === 0) ? null : static::mbnArg($d)) === 0;
    }

    /**
     * Returns minimum from value and b
     * @param mixed $b
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     * @throws MbnErr invalid argument format
     */
    public function min($b, $m = false) {
        return static::mbnSetReturn($this, static::mbnMin($this, static::mbnArg($b)), $m);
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
        return static::mbnSetReturn($this, static::mbnMax($this, static::mbnArg($b)), $m);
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
        return static::mbnSetReturn($this, static::mbnSqrt($this), $m);
    }

    private static function mbnSqrt($a) {
        $mbnP = static::intMbnP();
        if ($a->s === -1) {
            throw new MbnErr('sqrt.negative_value', $a);
        }
        $t = static::mbnNew($a);
        if ($t->s === 0) {
            return $t;
        }
        //t = 100a gives one more digit of the result, shifted, not multiplied: it may have MbnL + 2 integer digits
        \array_push($t->d, 0, 0);
        static::mbnCarry($t, 2);
        //start from s * 10^(c - 1) >= sqrt(t), where 10^(e-1) <= t < 10^e and c = floor(e/2), also for t < 1:
        //for two leading digits d, t < (d + 1) * 10^(e - 2), so s = ceil(sqrt(d + 1)), or ceil(sqrt(10 * (d + 1)))
        //for odd e; t = 100a ends with two zeros, so the second digit exists; mbnCarry splits s into digits
        for ($f = 0; $t->d[$f] === 0; $f++) {
        }
        $e = \count($t->d) - $mbnP - $f;
        $c = $e >> 1;
        $d = ($t->d[$f] * 10 + $t->d[$f + 1] + 1) * ((($e & 1) === 1) ? 10 : 1);
        for ($s = 0; $s * $s < $d; $s++) {
        }
        $r = static::mbnNew(1); //for s = 1, mbnCarry can only clear it
        $r->d[0] = 0;
        for ($i = $c; $i > 0; $i--) {
            $r->d[] = 0;
        }
        $r->d[($c > 0) ? 1 : 1 - $c] = $s;
        static::mbnCarry($r);
        $mbn5 = static::mbnNew(5);
        //in units of the last digit a step is r' = round((r + round(t / r)) / 2); it is never below
        //floor(sqrt(t)), and from r >= sqrt(t) it never increases, so r strictly decreases to a fixed point,
        //floor(sqrt(t)) or one more; a start below sqrt(t) would need one step before this loop
        do {
            $lastR = $r;
            //division by 2 as multiplication by 5 and removing the last digit, which is cheaper
            $r = static::mbnMul($mbn5, static::mbnAdd($r, static::mbnDiv($t, $r)));
            static::mbnRoundLast($r);
        } while (static::mbnCmp($lastR, $r) === 1);
        //rounding the fixed point one unit above floor again would give a wrong last digit; floor with one more
        //digit rounded half-up is exact, so go down to floor, comparing exact squares with 2 * MbnP fraction digits
        $t2 = static::mbnNew($t);
        for ($i = 0; $i < $mbnP; $i++) {
            $t2->d[] = 0;
        }
        static::mbnCarry($t2, $mbnP + 2);
        $ulp = static::mbnNew(0);
        $ulp->d[\count($ulp->d) - 1] = 1;
        $ulp->s = 1;
        //square of the fixed point may have one integer digit more than t, e.g. 100^2 for t = 9900, so MbnL + 3
        while (static::mbnCmp(static::mbnMulExact($r, $r, 3), $t2) === 1) {
            $r = static::mbnSub($r, $ulp);
        }
        static::mbnRoundLast($r);
        return $r;
    }

    /**
     * Returns sign from value, 1 - positive, -1 - negative, otherwise 0
     * @param boolean $m Modify original variable, default false
     * @return Mbn
     */
    public function sgn($m = false) {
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
        return static::mbnSetReturn($this, static::mbnPow($this, static::mbnArg($b)), $m);
    }

    private static function mbnPow($a, $b) {
        $mbnP = static::intMbnP();
        $n = static::mbnNew($b);
        if (!static::mbnIsInt($n)) {
            throw new MbnErr('pow.unsupported_exponent', $n);
        }
        $ns = $n->s;
        $n->s *= $n->s;
        $rx = static::mbnNew($a);
        //for a equal to its sign (-1, 0, 1) result depends only on sign and parity of n, which may have any number
        //of digits: 0^n is 0 for positive n, 0^0 is 1
        if (static::mbnCmp($rx, static::mbnSgn($rx)) === 0) {
            if ($rx->s === 0 && $ns !== 0) {
                if ($ns === -1) {
                    throw new MbnErr('div.zero_divisor');
                }
                return $rx;
            }
            return static::mbnNew(($rx->s === -1 && $n->d[\count($n->d) - $mbnP - 1] % 2 === 1) ? -1 : 1);
        }
        //local, as in JS, it becomes the result
        $mbn1 = static::mbnNew(1);
        if ($ns === -1 && static::mbnCmp(static::mbnAbs($rx), $mbn1) === -1) {
            //for |a| < 1 with exact 1/a (0.5, 0.25, 0.1) power of 1/a is exact and much cheaper than (a * 10^dd)^n
            $inv = static::mbnDiv($mbn1, $rx);
            $one = static::mbnNew($mbn1);
            for ($i = 0; $i < $mbnP; $i++) {
                $one->d[] = 0;
            }
            if (static::mbnCmp(static::mbnMulExact($inv, $rx), $one) === 0) {
                $rx = $inv;
                $ns = 1;
            }
        }
        $dd = 0;
        $cdd = 0;
        $r = $mbn1;
        while (!static::mbnIsInt($rx)) {
            $rx->d[] = 0;
            static::mbnCarry($rx);
            $dd++;
        }
        //n is halved as Mbn, of any size: for huge n the loop ends earlier, when the result is 0 or rx exceeds MbnL
        $mbn5 = static::mbnNew(5);
        while (true) {
            if ($n->d[\count($n->d) - $mbnP - 1] % 2 === 1) {
                $r = static::mbnMul($r, $rx);
                $cdd += $dd;
                //n becomes even, so halving below is exact
                $n = static::mbnSub($n, $mbn1);
            }
            //division by 2 as multiplication by 5 and removing the last digit, exact for even n
            $n = static::mbnMul($n, $mbn5);
            static::mbnRoundLast($n);
            if ($n->s === 0) {
                break;
            }
            $rx = static::mbnMul($rx, $rx);
            $dd *= 2;
            //next bits multiply r by this or higher power of a, so when the power (rx * 10^-dd, or its inverse
            //for negative n) is below 10^-(MbnP + 1), the result is 0
            $rl = \count($rx->d) - $mbnP;
            if (($ns === 1) ? ($dd - $rl > $mbnP) : ($rl - $dd > $mbnP + 1)) {
                return static::mbnNew(0);
            }
        }
        if ($ns === -1) {
            //r is exactly a^n * 10^cdd, so a^-n = 10^cdd / r is rounded only once;
            //for r with k integer digits the quotient has at least cdd - k + 1 of them, at most MbnL are allowed
            if ($cdd - \count($r->d) + $mbnP >= static::$MbnL) {
                throw new MbnErr('limit_exceeded', static::$MbnL);
            }
            static::oi($cdd);
            $t = static::mbnNew(1);
            for ($i = 0; $i < $cdd; $i++) {
                $t->d[] = 0;
            }
            return static::mbnDiv($t, $r);
        }
        if ($cdd >= 1) {
            if ($cdd > 1) {
                $r->d = \array_slice($r->d, 0, 1 - $cdd);
            }
            static::mbnRoundLast($r);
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
        return static::mbnSetReturn($this, static::mbnFact($this), $m);
    }

    private static function mbnFact($a) {
        if (!static::mbnIsInt($a) || $a->s === -1) {
            throw new MbnErr('fact.invalid_value', $a);
        }
        //not shared with other functions, nothing modifies it here
        $mbn1 = static::mbnNew(1);
        $n = static::mbnSub($a, $mbn1);
        $r = static::mbnMax($a, $mbn1);
        while ($n->s === 1) {
            $r = static::mbnMul($r, $n);
            $n = static::mbnSub($n, $mbn1);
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
        return static::mbnReduce($fn, $arr, $b, \func_num_args() >= 3);
    }

    /**
     * Private function, runs function on each element
     * @param string $fn
     * @param array|mixed $arr first argument
     * @param array|mixed $b second argument
     * @param boolean $bset b is given, even as null
     * @return Mbn|Mbn[]
     * @throws MbnErr invalid function name, wrong number of arguments, different array sizes
     * @throws MbnErr invalid argument format
     */
    private static function mbnReduce($fn, $arr, $b, $bset) {
        $inv = false;
        if (!\is_string($fn) || !isset(static::$fnReduce[$fn])) {
            throw new MbnErr('reduce.invalid_function', $fn);
        }
        if (!\is_array($arr)) {
            if (!\is_array($b)) {
                throw new MbnErr('reduce.no_array', $arr);
            }
            $inv = $b;
            $b = $arr;
            $arr = $inv;
        }
        $mode = static::$fnReduce[$fn];
        $fn = 'mbn' . \ucfirst($fn);
        $bmode = $bset ? (\is_array($b) ? 2 : 1) : 0;
        if ($mode !== 2 && $bmode !== 0) {
            throw new MbnErr('reduce.invalid_argument_count');
        }
        if ($mode === 2 && $bmode === 0) {
            $r = null;
            foreach ($arr as &$v) {
                $r = ($r === null) ? static::mbnNew($v) : static::$fn($r, static::mbnNew($v));
            }
            unset($v);
            if ($r === null) {
                $r = static::mbnNew(0);
            }
        } else {
            $r = [];
            if ($bmode === 2 && \array_keys($arr) !== \array_keys($b)) {
                if (\count($arr) !== \count($b)) {
                    throw new MbnErr('reduce.different_lengths', ['v' => \count($arr), 'w' => \count($b)], true);
                }
                throw new MbnErr('reduce.different_keys', ['v' => \implode(',', \array_keys($arr)), 'w' => \implode(',', \array_keys($b))], true);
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
        return static::mbnDef($n, $v);
    }

    private static function mbnDef($n, $v = null) {
        $check = ($n === null);
        if (!\is_string($check ? $v : $n) || \preg_match('/^[A-Za-z_]\\w*$/D', $check ? $v : $n) !== 1) {
            throw new MbnErr('def.invalid_name', $check ? $v : $n);
        }
        $mc = &static::$MbnConst;
        $mx = \get_called_class();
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
                $mc[$mx][$n] = ($n === 'eps') ? static::mbnPow(static::mbnNew(10), static::mbnNew(-static::intMbnP()))
                   : (static::mbnNew($mc[''][$n]));
            }
            return static::mbnNew($mc[$mx][$n]);
        }
        if (isset($mc[$mx][$n]) || isset($mc[''][$n])) {
            throw new MbnErr('def.already_set', ['v' => $n, 'w' => static::mbnDef($n)], true);
        }
        //stored value and returned value are separate objects
        $mc[$mx][$n] = static::mbnNew($v);
        return static::mbnNew($mc[$mx][$n]);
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
        return static::mbnNew($exp, \is_array($vars) ? $vars : true);
    }

    /**
     * Check expression, get names of used vars
     * @param string $exp Expression
     * @param bool $omitOptional Omit vars available as constans or results
     * @return array|boolean
     */
    public static function check($exp, $omitOptional = false) {
        try {
            return \array_keys(static::mbnCalc($exp, false, $omitOptional === true));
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
        //MbnO limits only expressions, an expression in vars shares the limit of the outer one
        if (self::$ol !== \INF) {
            return static::mbnCalcParts($exp, $vars, $checkOmitOptional);
        }
        self::$oc = 0;
        self::$ol = static::$MbnO;
        try {
            $r = static::mbnCalcParts($exp, $vars, $checkOmitOptional);
        } catch (\Exception $e) {
            self::$ol = \INF;
            throw $e;
        } catch (\Throwable $e) {
            self::$ol = \INF;
            throw $e;
        }
        self::$ol = \INF;
        return $r;
    }

    /**
     * Private function, evaluates expression, which may consist of parts separated with ";"
     * @param string $exp Expression
     * @param array|boolean|null $vars Array with vars for evaluation
     * @param bool|null $checkOmitOptional Omit vars available as constans or results
     * @return Mbn|string[]
     * @throws MbnErr syntax error, operation error
     * @throws MbnErr invalid argument format
     * @throws MbnErr exceeded MbnO operations limit
     */
    private static function mbnCalcParts($exp, $vars, $checkOmitOptional) {
        $expr = (string)$exp;
        $varsUsed = [];
        if (!\is_array($vars)) {
            $vars = [];
        }
        $results = ['r0' => static::mbnNew()];
        while (\preg_match('/{+/', $expr, $mtch) === 1) {
            $mtch = $mtch[0];
            $comStart = \strpos($expr, $mtch);
            $comEnd = \strpos($expr, \str_replace('{', '}', $mtch), $comStart);
            $expr = \substr($expr, 0, $comStart) . (($comEnd === false)
                  ? '' : ("\t" . \substr($expr, $comEnd + \strlen($mtch))));
        }
        foreach (\explode(';', $expr) as $i => $expr) {
            $expr = \preg_replace('/^[\\s=]+/', '', $expr);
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
            static::oi(\count(static::$states[$state]));
            foreach (static::$states[$state] as $t) {
                if (\preg_match(static::$rxs[$t]['rx'], $expr, $mtch)) {
                    break;
                }
            }
            if (\count($mtch)) {
                $tok = $mtch[1];
                $expr = \substr($expr, \strlen($mtch[0]));
                $expr = ($expr === false) ? '' : $expr;
            } elseif ($state === 'endBop' && !\preg_match(static::$rxs['num']['rx'], $expr)) {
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
                        $rpno [] = \array_merge(static::$ops['fn'], [$tok]);
                    } elseif ($checkOmitOptional !== null) {
                        if (empty($varsUsed[$tok]) && (!$checkOmitOptional || (!\array_key_exists($tok, $results) && !static::mbnDef(null, $tok)))) {
                            $varsUsed[$tok] = true;
                        }
                    } elseif (\array_key_exists($tok, $vars)) {
                        if (!isset($varsUsed[$tok])) {
                            $varsUsed[$tok] = static::mbnNew($vars[$tok]);
                        }
                        $rpns [] = static::mbnNew($varsUsed[$tok]);
                    } elseif (\array_key_exists($tok, $results)) {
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
                    while (($rolp = \array_pop($rpno)) !== null) {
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
                    while (($rolp = \array_pop($rpno)) !== '(') {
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
        while (($rolp = \array_pop($rpno)) !== null) {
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
            if ($tn instanceof static && $tn::intMbnP() === static::intMbnP()) {
                $rpn[] = &$tn;
            } elseif (isset(static::$fnEval[$tn])) {
                if (\is_string(static::$fnEval[$tn])) {
                    $tn = static::$fnEval[$tn];
                    if (\strpos($tn, '_') !== false) {
                        $tn = \explode('_', $tn);
                        $fn = 'mbn' . \ucfirst($tn[0]);
                        $rpn[\count($rpn) - 1] = static::$fn($rpn[\count($rpn) - 1], static::mbnNew((int)$tn[1]));
                        continue;
                    }
                }
                $fn = 'mbn' . \ucfirst($tn);
                $rpn[\count($rpn) - 1] = static::$fn($rpn[\count($rpn) - 1]);
            } else {
                $fn = 'mbn' . \ucfirst($tn);
                $rb = \array_pop($rpn);
                $rpn[\count($rpn) - 1] = static::$fn($rpn[\count($rpn) - 1], $rb);
            }
        }
        return $rpn[0];
    }
}
