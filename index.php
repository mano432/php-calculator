<?php
declare(strict_types=1);

/**
 * PHP Calculator — web UI and CLI in one file.
 *
 * Run the web app:   php -S localhost:8000   ->  http://localhost:8000
 * Run the CLI:       php index.php "2 + 3 * 4"
 *                    php index.php           (interactive mode)
 */

final class ExpressionParser
{
    private string $src;
    private int $pos = 0;

    public function __construct(string $expression)
    {
        $this->src = $expression;
    }

    public function evaluate(): float
    {
        $this->pos = 0;
        $this->skipSpaces();
        if ($this->pos >= strlen($this->src)) {
            throw new InvalidArgumentException('empty expression');
        }
        $value = $this->expression();
        $this->skipSpaces();
        if ($this->pos < strlen($this->src)) {
            $ch = $this->src[$this->pos];
            throw new InvalidArgumentException("unexpected character '$ch' at position " . ($this->pos + 1));
        }
        return $value;
    }

    private function expression(): float
    {
        $value = $this->term();
        while (true) {
            $this->skipSpaces();
            if ($this->match('+')) {
                $value += $this->term();
            } elseif ($this->match('-')) {
                $value -= $this->term();
            } else {
                return $value;
            }
        }
    }

    private function term(): float
    {
        $value = $this->unary();
        while (true) {
            $this->skipSpaces();
            if ($this->match('*')) {
                $value *= $this->unary();
            } elseif ($this->match('/')) {
                $divisor = $this->unary();
                if ($divisor == 0.0) {
                    throw new InvalidArgumentException('division by zero');
                }
                $value /= $divisor;
            } elseif ($this->match('%')) {
                $divisor = $this->unary();
                if ($divisor == 0.0) {
                    throw new InvalidArgumentException('modulo by zero');
                }
                $value = fmod($value, $divisor);
            } else {
                return $value;
            }
        }
    }

    private function unary(): float
    {
        $this->skipSpaces();
        if ($this->match('-')) {
            return -$this->unary();
        }
        if ($this->match('+')) {
            return $this->unary();
        }
        return $this->power();
    }

    private function power(): float
    {
        $base = $this->primary();
        $this->skipSpaces();
        if ($this->match('^')) {
            return $base ** $this->unary();
        }
        return $base;
    }

    private function primary(): float
    {
        $this->skipSpaces();
        if ($this->match('(')) {
            $value = $this->expression();
            $this->skipSpaces();
            if (!$this->match(')')) {
                throw new InvalidArgumentException("missing ')'");
            }
            return $value;
        }
        return $this->number();
    }

    private function number(): float
    {
        $this->skipSpaces();
        $start = $this->pos;
        $len = strlen($this->src);
        $hasDigit = false;
        while ($this->pos < $len && ctype_digit($this->src[$this->pos])) {
            $this->pos++;
            $hasDigit = true;
        }
        if ($this->pos < $len && $this->src[$this->pos] === '.') {
            $this->pos++;
            while ($this->pos < $len && ctype_digit($this->src[$this->pos])) {
                $this->pos++;
                $hasDigit = true;
            }
        }
        if (!$hasDigit) {
            if ($this->pos >= $len) {
                throw new InvalidArgumentException('unexpected end of expression');
            }
            throw new InvalidArgumentException('expected a number at position ' . ($start + 1));
        }
        return (float) substr($this->src, $start, $this->pos - $start);
    }

    private function match(string $char): bool
    {
        $this->skipSpaces();
        if ($this->pos < strlen($this->src) && $this->src[$this->pos] === $char) {
            $this->pos++;
            return true;
        }
        return false;
    }

    private function skipSpaces(): void
    {
        $len = strlen($this->src);
        while ($this->pos < $len && ctype_space($this->src[$this->pos])) {
            $this->pos++;
        }
    }
}

function formatNumber(float $value): string
{
    if (is_nan($value) || is_infinite($value)) {
        return 'Error';
    }
    if ($value == floor($value) && abs($value) < 1e15) {
        return (string) (int) $value;
    }
    return rtrim(rtrim(number_format($value, 12, '.', ''), '0'), '.');
}

function calculate(string $expression): string
{
    return formatNumber((new ExpressionParser($expression))->evaluate());
}

if (PHP_SAPI === 'cli') {
    $args = array_slice($argv, 1);
    if ($args !== []) {
        try {
            echo calculate(implode(' ', $args)) . PHP_EOL;
            exit(0);
        } catch (Throwable $e) {
            fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
            exit(1);
        }
    }
    echo "PHP Calculator\nOperators: + - * / % ^ and parentheses. Type 'exit' to quit.\n";
    while (($line = fgets(STDIN)) !== false) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        if (strcasecmp($line, 'exit') === 0) {
            break;
        }
        try {
            echo calculate($line) . PHP_EOL;
        } catch (Throwable $e) {
            echo 'Error: ' . $e->getMessage() . PHP_EOL;
        }
    }
    exit(0);
}

$expression = '';
$result = null;
$error = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $expression = trim((string) ($_POST['expr'] ?? ''));
    if ($expression !== '') {
        if (strlen($expression) > 200) {
            $error = 'Expression is too long.';
        } else {
            try {
                $result = calculate($expression);
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>PHP Calculator</title>
<style>
  :root { color-scheme: dark; }
  * { box-sizing: border-box; }
  body {
    margin: 0; min-height: 100vh; display: grid; place-items: center;
    background: radial-gradient(circle at 30% 20%, #1e293b, #0f172a 60%);
    font-family: "Segoe UI", system-ui, sans-serif; color: #e2e8f0;
  }
  .calc {
    width: min(420px, 92vw); padding: 22px; border-radius: 20px;
    background: rgba(30, 41, 59, 0.9); border: 1px solid #334155;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
  }
  h1 { margin: 0 0 14px; font-size: 18px; font-weight: 600; color: #94a3b8; letter-spacing: .04em; }
  .display { margin-bottom: 14px; }
  input.expr {
    width: 100%; padding: 14px 16px; font-size: 26px; text-align: right;
    border-radius: 12px; border: 1px solid #475569; background: #0f172a; color: #f8fafc;
    font-family: "Cascadia Mono", Consolas, monospace; outline: none;
  }
  input.expr:focus { border-color: #38bdf8; box-shadow: 0 0 0 3px rgba(56, 189, 248, .25); }
  .result {
    min-height: 34px; margin-top: 10px; text-align: right; font-size: 24px;
    font-weight: 600; color: #38bdf8; font-family: "Cascadia Mono", Consolas, monospace;
    word-break: break-all;
  }
  .result.error { color: #f87171; font-size: 15px; font-weight: 500; }
  .keys { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; }
  button {
    padding: 16px 0; font-size: 19px; border-radius: 12px; cursor: pointer;
    border: 1px solid #334155; background: #273449; color: #e2e8f0;
    transition: transform .05s ease, background .15s ease;
  }
  button:hover { background: #31415a; }
  button:active { transform: scale(0.96); }
  button.op { background: #1e3a5f; color: #7dd3fc; border-color: #2b4d78; }
  button.fn { background: #3b2233; color: #fda4af; border-color: #552c40; }
  button.equals {
    grid-column: span 3; border: none; font-weight: 700; color: #fff;
    background: linear-gradient(135deg, #0ea5e9, #2563eb);
  }
  button.equals:hover { background: linear-gradient(135deg, #38bdf8, #3b82f6); }
  .hint { margin-top: 14px; font-size: 12px; color: #64748b; text-align: center; }
</style>
</head>
<body>
<main class="calc">
  <h1>PHP CALCULATOR</h1>
  <form method="post" autocomplete="off">
    <div class="display">
      <input class="expr" id="expr" name="expr" value="<?= htmlspecialchars($expression, ENT_QUOTES) ?>"
             placeholder="0" inputmode="text" autofocus>
      <?php if ($error !== null): ?>
        <div class="result error"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
      <?php elseif ($result !== null): ?>
        <div class="result"><?= htmlspecialchars($result, ENT_QUOTES) ?></div>
      <?php else: ?>
        <div class="result">&nbsp;</div>
      <?php endif; ?>
    </div>
    <div class="keys">
      <button type="button" class="fn" onclick="clearAll()">C</button>
      <button type="button" class="fn" onclick="backspace()">&#9003;</button>
      <button type="button" class="op" onclick="press('(')">(</button>
      <button type="button" class="op" onclick="press(')')">)</button>

      <button type="button" onclick="press('7')">7</button>
      <button type="button" onclick="press('8')">8</button>
      <button type="button" onclick="press('9')">9</button>
      <button type="button" class="op" onclick="press('/')">&divide;</button>

      <button type="button" onclick="press('4')">4</button>
      <button type="button" onclick="press('5')">5</button>
      <button type="button" onclick="press('6')">6</button>
      <button type="button" class="op" onclick="press('*')">&times;</button>

      <button type="button" onclick="press('1')">1</button>
      <button type="button" onclick="press('2')">2</button>
      <button type="button" onclick="press('3')">3</button>
      <button type="button" class="op" onclick="press('-')">&minus;</button>

      <button type="button" onclick="press('0')">0</button>
      <button type="button" onclick="press('.')">.</button>
      <button type="button" class="op" onclick="press('^')">^</button>
      <button type="button" class="op" onclick="press('+')">+</button>

      <button type="button" class="op" onclick="press('%')">%</button>
      <button type="submit" class="equals">=</button>
    </div>
  </form>
  <p class="hint">Evaluated server-side in PHP &middot; + &minus; &times; &divide; % ^ ( )</p>
</main>
<script>
  var input = document.getElementById('expr');
  function press(ch) { input.value += ch; input.focus(); }
  function clearAll() { input.value = ''; input.focus(); }
  function backspace() { input.value = input.value.slice(0, -1); input.focus(); }
</script>
</body>
</html>
