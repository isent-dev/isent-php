<?php

/*
 * The live smoke test: sends one email with an is_test_ key and reads it back, with this SDK.
 *
 *   export ISENT_API_KEY=is_test_... ISENT_SMOKE_FROM="Smoke <smoke@your-verified-domain>"
 *   php examples/smoke.php
 *
 * Sends one email, replays the send with the same Idempotency-Key, then reads the email back. Exits non-zero on any
 * failure; skips (exit 0) when ISENT_API_KEY is not set. Only is_test_ keys are accepted. ISENT_BASE_URL points it at
 * another API; with ISENT_SMOKE_MOCK=1 (a mock such as Prism, which answers with example data) it checks only that
 * every call succeeds. ISENT_SMOKE_AUTOLOAD is the Composer autoloader to use (default: this package's vendor/), for
 * a run against the package installed from Packagist.
 */

declare(strict_types=1);

use Isent\Client;
use Isent\Exception\ErrorName;
use Isent\Exception\IsentException;
use Isent\Model\EmailDetail;

function smokeFail(string $message): never
{
    fwrite(STDERR, "smoke: FAIL {$message}\n");
    exit(1);
}

function smokeEnv(string $name): string
{
    $value = getenv($name);

    return is_string($value) ? $value : '';
}

function smokeStripMailboxComments(string $raw): ?string
{
    $len = strlen($raw);
    $depth = 0;
    $inQuotes = false;
    $inLiteral = false;
    $out = '';
    for ($i = 0; $i < $len; ++$i) {
        $ch = $raw[$i];
        if ($depth > 0) {
            if ($ch === '\\') {
                if ($i + 1 >= $len) {
                    return null;
                }
                ++$i;
            } elseif ($ch === '(') {
                ++$depth;
            } elseif ($ch === ')') {
                --$depth;
                if ($depth === 0) {
                    $out .= ' ';
                }
            }
        } elseif ($inQuotes) {
            $out .= $ch;
            if ($ch === '\\') {
                if ($i + 1 >= $len) {
                    return null;
                }
                $out .= $raw[++$i];
            } elseif ($ch === '"') {
                $inQuotes = false;
            }
        } elseif ($inLiteral) {
            if ($ch === '[') {
                return null;
            }
            $out .= $ch;
            if ($ch === '\\') {
                if ($i + 1 >= $len) {
                    return null;
                }
                $out .= $raw[++$i];
            } elseif ($ch === ']') {
                $inLiteral = false;
            }
        } elseif ($ch === '(') {
            $depth = 1;
        } elseif ($ch === ')' || $ch === ']') {
            return null;
        } else {
            if ($ch === '"') {
                $inQuotes = true;
            } elseif ($ch === '[') {
                $inLiteral = true;
            }
            $out .= $ch;
        }
    }

    return ($depth === 0 && !$inQuotes && !$inLiteral) ? trim($out, " \t") : null;
}

function smokeUnfoldMailboxFws(string $raw): ?string
{
    $len = strlen($raw);
    if ($len === 0) {
        return null;
    }
    $out = '';
    $escaped = false;
    for ($i = 0; $i < $len; ++$i) {
        $ch = $raw[$i];
        $code = ord($ch);
        if ($ch === "\r") {
            if ($escaped || $i + 2 >= $len || $raw[$i + 1] !== "\n" || ($raw[$i + 2] !== ' ' && $raw[$i + 2] !== "\t")) {
                return null;
            }
            ++$i;

            continue;
        }
        if ($ch === "\n" || ($code < 0x20 && $ch !== "\t") || $code >= 0x7F) {
            return null;
        }
        $out .= $ch;
        $escaped = !$escaped && $ch === '\\';
    }

    return $out;
}

function smokeNormalizeDomainLiteral(string $rawDomain): ?string
{
    $out = '';
    $end = strlen($rawDomain) - 1;
    for ($i = 1; $i < $end; ++$i) {
        $ch = $rawDomain[$i];
        if ($ch === '[' || $ch === ']') {
            return null;
        }
        if ($ch === '\\') {
            if ($i + 1 >= $end) {
                return null;
            }
            $esc = $rawDomain[++$i];
            $code = ord($esc);
            if ($esc !== "\t" && ($code < 0x20 || $code > 0x7E)) {
                return null;
            }
            if ($esc === ' ' || $esc === "\t" || $esc === '[' || $esc === ']' || $esc === '\\') {
                $out .= '\\';
            }
            $out .= $esc;
        } elseif ($ch !== ' ' && $ch !== "\t") {
            $code = ord($ch);
            if ($code < 0x21 || $code > 0x7E) {
                return null;
            }
            $out .= $ch;
        }
    }

    return $out === '' ? null : '[' . $out . ']';
}

function smokeStripObsRoute(string $angleInner, string $domainName): string
{
    $len = strlen($angleInner);
    $i = 0;
    while ($i < $len && ($angleInner[$i] === ' ' || $angleInner[$i] === "\t" || $angleInner[$i] === ',')) {
        ++$i;
    }
    if ($i >= $len || $angleInner[$i] !== '@') {
        return $angleInner;
    }
    $inQuotes = false;
    $inLit = false;
    $colonIdx = -1;
    for ($j = $i; $j < $len; ++$j) {
        $ch = $angleInner[$j];
        if ($inQuotes) {
            if ($ch === '\\') {
                ++$j;
            } elseif ($ch === '"') {
                $inQuotes = false;
            }
        } elseif ($inLit) {
            if ($ch === '\\') {
                ++$j;
            } elseif ($ch === ']') {
                $inLit = false;
            }
        } elseif ($ch === '"') {
            $inQuotes = true;
        } elseif ($ch === '[') {
            $inLit = true;
        } elseif ($ch === ':') {
            $colonIdx = $j;

            break;
        }
    }
    if ($colonIdx < 0) {
        return '';
    }
    $routeBody = substr($angleInner, 0, $colonIdx);
    $rlen = strlen($routeBody);
    $hops = [];
    $start = 0;
    $inLit = false;
    for ($k = 0; $k < $rlen; ++$k) {
        $ch = $routeBody[$k];
        if ($inLit) {
            if ($ch === '\\') {
                ++$k;
            } elseif ($ch === ']') {
                $inLit = false;
            }
        } elseif ($ch === '[') {
            $inLit = true;
        } elseif ($ch === ',') {
            $hops[] = substr($routeBody, $start, $k - $start);
            $start = $k + 1;
        }
    }
    if ($inLit) {
        return '';
    }
    $hops[] = substr($routeBody, $start);
    $sawHop = false;
    $domainOnlyRe = '/\A' . $domainName . '\z/';
    foreach ($hops as $rawHop) {
        $hop = trim($rawHop, " \t");
        if ($hop === '') {
            continue;
        }
        if (!str_starts_with($hop, '@')) {
            return '';
        }
        $dom = trim(substr($hop, 1), " \t");
        if (str_starts_with($dom, '[') && str_ends_with($dom, ']')) {
            if (smokeNormalizeDomainLiteral($dom) === null) {
                return '';
            }
        } elseif (preg_match($domainOnlyRe, $dom) !== 1) {
            return '';
        }
        $sawHop = true;
    }

    return $sawHop ? substr($angleInner, $colonIdx + 1) : '';
}

function smokeExtractMailbox(string $raw): string
{
    $unfolded = smokeUnfoldMailboxFws($raw);
    if ($unfolded === null) {
        return '';
    }
    $cleaned = smokeStripMailboxComments($unfolded);
    if ($cleaned === null || $cleaned === '') {
        return '';
    }
    $quoted = '"(?:\\\\.|[^"\\\\])*+"';
    $literal = '\[(?:\\\\.|[^\[\]\\\\])++\]';
    $atom = '[A-Za-z0-9!#$%&\'*+\/=?^_`{|}~-]++';
    $localWord = '(?:' . $quoted . '|' . $atom . ')';
    $localPart = $localWord . '(?:[ \t]*+\.[ \t]*+' . $localWord . ')*+';
    $domainName = '[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?(?:[ \t]*+\.[ \t]*+[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?)*+';
    $obsPhrase = '[ \t]*+(?:' . $localWord . '(?:' . $localWord . '|\.|[ \t])*+)?';
    $angleRe = '/\A' . $obsPhrase . '<((?:' . $quoted . '|' . $literal . '|[^";<>\[])++)>\z/';
    $bareRe = '/\A(?:' . $quoted . '|' . $literal . '|[^",;<>\[])++\z/';
    $addrRe = '/\A[ \t]*+(' . $localPart . ')[ \t]*+@[ \t]*+(' . $domainName . '|' . $literal . ')[ \t]*+\z/';

    $addrSpec = '';
    if (preg_match($angleRe, $cleaned, $am) === 1) {
        $addrSpec = smokeStripObsRoute($am[1], $domainName);
    } elseif (preg_match($bareRe, $cleaned) === 1) {
        $addrSpec = $cleaned;
    }
    if ($addrSpec === '' || preg_match($addrRe, $addrSpec, $pm) !== 1) {
        return '';
    }
    $rawLocal = $pm[1];
    $rawDomain = $pm[2];
    preg_match_all('/' . $localWord . '/', $rawLocal, $wm);
    $words = array_map(
        static fn(string $word): string => str_starts_with($word, '"')
            ? (string) preg_replace('/\\\\(.)/', '$1', substr($word, 1, -1))
            : $word,
        $wm[0],
    );
    $localVal = implode('.', $words);
    if (str_starts_with($rawDomain, '[')) {
        $lit = smokeNormalizeDomainLiteral($rawDomain);
        if ($lit === null) {
            return '';
        }
        $domainVal = $lit;
    } else {
        $domainVal = (string) preg_replace('/[ \t]+/', '', $rawDomain);
    }

    return strtolower($localVal) . '@' . strtolower($domainVal);
}

function smokeHasExpectedRecipient(mixed $recipients, string $to): bool
{
    $expectedMailbox = smokeExtractMailbox($to);
    if ($expectedMailbox === '' || !is_array($recipients) || $recipients === []) {
        return false;
    }
    $matched = false;
    foreach ($recipients as $address) {
        if (!is_string($address)) {
            return false;
        }
        $parsed = smokeExtractMailbox($address);
        if ($parsed === '') {
            return false;
        }
        if ($parsed === $expectedMailbox) {
            $matched = true;
        }
    }

    return $matched;
}

if (getenv('ISENT_SMOKE_LOAD_ONLY') !== '1') {
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        $autoload = getenv('ISENT_SMOKE_AUTOLOAD');
        $autoloadPath = is_string($autoload) && $autoload !== '' ? $autoload : __DIR__ . '/../vendor/autoload.php';
        if (!is_file($autoloadPath) || !is_readable($autoloadPath)) {
            smokeFail('autoloader not found.');
        }
        require $autoloadPath;

        $key = smokeEnv('ISENT_API_KEY');
        if ($key === '') {
            echo "smoke: ISENT_API_KEY is not set; skipping the live smoke test.\n";
            exit(0);
        }
        if (!str_starts_with($key, 'is_test_')) {
            smokeFail('ISENT_API_KEY must be an is_test_ key; the smoke test never uses live keys.');
        }
        $from = smokeEnv('ISENT_SMOKE_FROM');
        if ($from === '') {
            smokeFail('ISENT_SMOKE_FROM is not set: a sender on a verified domain, e.g. Smoke <smoke@mail.example.com>.');
        }
        $to = smokeEnv('ISENT_SMOKE_TO') !== '' ? smokeEnv('ISENT_SMOKE_TO') : $from;
        $mock = smokeEnv('ISENT_SMOKE_MOCK') === '1';

        $isent = new Client($key);
        $stamp = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
        $subject = "isent SDK smoke {$stamp}";
        $params = [
            'from' => $from,
            'to' => [$to],
            'subject' => $subject,
            'text' => "Sent by the isent PHP SDK smoke test at {$stamp}.",
            'tags' => [['name' => 'source', 'value' => 'sdk-smoke']],
        ];
        $options = ['idempotency_key' => "smoke-php-{$stamp}"];

        $sent = $isent->emails->send($params, $options);
        if ($sent->id === '') {
            smokeFail('emails.send returned no id.');
        }
        echo "smoke: sent email\n";

        $replay = $isent->emails->send($params, $options);
        if (!$mock && $replay->id !== $sent->id) {
            smokeFail('the replay returned a different email id.');
        }
        if (!$mock && $replay->getLastResponse()?->idempotentReplayed() !== true) {
            smokeFail('the replay did not answer idempotent-replayed: true.');
        }
        echo "smoke: replay returned the same email\n";

        $email = null;
        for ($attempt = 0; !$email instanceof EmailDetail; $attempt++) {
            try {
                $email = $isent->emails->get($sent->id);
            } catch (IsentException $error) {
                if ($error->getName() !== ErrorName::NOT_FOUND || $attempt >= 9) {
                    throw $error;
                }
                sleep(1);
            }
        }
        if (!$mock && $email->id !== $sent->id) {
            smokeFail('emails.get returned a different email id.');
        }
        if (!$mock && $email->subject !== $subject) {
            smokeFail('emails.get returned a different subject.');
        }
        if (!$mock && !smokeHasExpectedRecipient($email->to, $to)) {
            smokeFail('emails.get did not include the expected recipient.');
        }
        echo "smoke: read back email\n";
        echo "smoke: ok\n";
    } catch (Throwable) {
        smokeFail('smoke API call failed.');
    }
}
